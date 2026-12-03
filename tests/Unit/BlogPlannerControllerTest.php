<?php
declare(strict_types=1);

use Tests\Support\BlogPlannerFixture;
require_once dirname(__DIR__).'/Support/BlogPlannerFixture.php';

/** @return array<string,string> */
function planner_test_fields(string $html): array
{
    preg_match_all('/<input type="hidden" name="([a-z_]+)" value="([^"]*)">/',$html,$matches,PREG_SET_ORDER);
    $fields=[];
    foreach($matches as$match)$fields[$match[1]]=html_entity_decode($match[2],ENT_QUOTES|ENT_HTML5,'UTF-8');
    return $fields;
}

return [
    'native planner review and explicit confirmation move private plans and retain navigation state' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $one=$f->planned('<First & saved>','2030-04-10T09:00');
            $two=$f->planned('Second saved','2030-04-11T09:00','America/New_York');
            $f->approval($one);
            $query=['month'=>'2030-04','timezone'=>'Asia/Kathmandu','view'=>'calendar','day'=>'2030-04-15'];
            $input=$query+['_csrf'=>'synthetic-planner-csrf','articles'=>[(string)$one,(string)$two],'shift_days'=>'7'];
            $before=$f->state();
            $get=$f->request('GET','/services/10/articles/planner?'.http_build_query($query));
            test_assert_same(200,$get['status']);test_assert_true(str_contains($get['headers']['Cache-Control'],'private, no-store'));
            test_assert_true(str_contains($get['body'],'&lt;First &amp; saved&gt;'));
            test_assert_true(!str_contains($get['body'],'<First & saved>'));
            $review=$f->request('POST','/services/10/articles/planner/review',$input);
            test_assert_same(200,$review['status']);test_assert_true(str_contains($review['body'],'No plan has moved yet.'));
            test_assert_same($before,$f->state());
            $fields=planner_test_fields($review['body']);
            test_assert_true(isset($fields['review_hash']));
            $done=$f->request('POST','/services/10/articles/planner/move',$input+['website_id'=>'20','review_hash'=>$fields['review_hash'],'confirm_move'=>'1']);
            test_assert_same(303,$done['status']);
            test_assert_true(str_starts_with($done['headers']['Location'],'/services/10/articles/planner?'));
            test_assert_true(str_contains($done['headers']['Location'],'timezone=Asia%2FKathmandu'));
            $after=$f->state();test_assert_same('needs_review',$after['website_blog_scheduled_releases'][0]['status']);
            test_assert_same(2,(int)$after['website_blog_publication_plans'][0]['plan_version']);
            test_assert_same('2030-04-17T09:00',$after['website_blog_publication_plans'][0]['local_time']);
            test_assert_same($before['published_sha256'],$after['published_sha256']);
            test_assert_same($before['website_article_revisions'],$after['website_article_revisions']);
            $page=$f->request('GET',$done['headers']['Location']);test_assert_same(200,$page['status']);
            test_assert_true(str_contains($page['body'],'2 private plans moved. 1 recorded release approvals'));
        } finally {$f->close();}
    },
    'planner writes require CSRF confirmation and a current reviewed fingerprint' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $id=$f->planned('Reviewed draft','2030-04-10T09:00');
            $input=['month'=>'2030-04','timezone'=>'UTC','_csrf'=>'synthetic-planner-csrf','articles'=>[(string)$id],'shift_days'=>'7'];
            $before=$f->state();
            foreach([array_replace($input,['_csrf'=>'bad']),array_replace($input,['articles'=>[]]),
                array_replace($input,['shift_days'=>'0']),array_replace($input,['articles'=>['bad']])]as$bad){
                test_assert_same(422,$f->request('POST','/services/10/articles/planner/review',$bad)['status']);
                test_assert_same($before,$f->state());
            }
            $review=$f->request('POST','/services/10/articles/planner/review',$input);
            $fields=planner_test_fields($review['body']);
            $confirm=$input+['website_id'=>'20','review_hash'=>$fields['review_hash']];
            test_assert_same(422,$f->request('POST','/services/10/articles/planner/move',$confirm)['status']);
            test_assert_same($before,$f->state());
            $f->app->blog()->saveDraft(1,10,$id,['title'=>'Newer current draft'],1,1);
            $before=$f->state();
            $conflict=$f->request('POST','/services/10/articles/planner/move',$confirm+['confirm_move'=>'1']);
            test_assert_same(409,$conflict['status']);test_assert_true(str_contains($conflict['body'],'Nothing was moved.'));
            test_assert_true(str_contains($conflict['body'],'Newer current draft'));test_assert_same($before,$f->state());
        } finally {$f->close();}
    },
    'unconfirmed batch outcomes preserve data and disable further confirmation until a fresh planner is opened' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $id=$f->planned('Failure retained draft','2030-04-10T09:00');
            $input=['month'=>'2030-04','timezone'=>'UTC','_csrf'=>'synthetic-planner-csrf','articles'=>[(string)$id],'shift_days'=>'7'];
            $review=$f->request('POST','/services/10/articles/planner/review',$input);$fields=planner_test_fields($review['body']);$before=$f->state();
            $f->pdo->exec("CREATE TRIGGER planner_audit_failure BEFORE INSERT ON audit_logs WHEN NEW.action='blog.publication_plans_shifted' BEGIN SELECT RAISE(ABORT,'PRIVATE-DB-FAILURE'); END");
            $failed=$f->request('POST','/services/10/articles/planner/move',$input+['website_id'=>'20','review_hash'=>$fields['review_hash'],'confirm_move'=>'1']);
            test_assert_same(503,$failed['status']);test_assert_same($before,$f->state());
            test_assert_true(str_contains($failed['body'],'We could not confirm the move.'));
            test_assert_true(str_contains($failed['body'],'<fieldset disabled class="planner-batch-selection">'));
            test_assert_true(!str_contains($failed['body'],'Confirm planned moves'));
            test_assert_true(!str_contains($failed['body'],'PRIVATE-DB-FAILURE'));
            test_assert_true(str_contains($failed['body'],'Open current planner in a new tab'));
        } finally {$f->close();}
    },
    'native saved-draft handoff retains explicit month zone filters through time check save and cancel' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $id=$f->draft('Unplanned handoff','Coast & Tools');
            $state=['planner_month'=>'2030-04','planner_timezone'=>'Asia/Kathmandu','planner_view'=>'calendar',
                'planner_q'=>'handoff','planner_topic'=>'Coast & Tools','planner_day'=>'2030-04-15','planner_cancelled'=>'1'];
            $query=['article'=>(string)$id,'local_time'=>'2030-04-15T09:00','timezone'=>'Asia/Kathmandu','check'=>'1']+$state;
            $checked=$f->request('GET','/services/10/articles/time-preview?'.http_build_query($query));
            test_assert_same(200,$checked['status']);
            test_assert_true(str_contains($checked['body'],'Back to editorial planner'));
            $fields=planner_test_fields($checked['body']);
            test_assert_same('2030-04-15T03:15:00Z',$fields['checked_utc']);
            $save=$f->request('POST','/services/10/articles/'.$id.'/publication-plan',
                $state+['_csrf'=>'synthetic-planner-csrf','action'=>'save','article_revision'=>'1','plan_version'=>'0',
                    'local_time'=>$query['local_time'],'timezone'=>$query['timezone'],'checked_utc'=>$fields['checked_utc']]);
            test_assert_same(303,$save['status']);test_assert_true(str_contains($save['headers']['Location'],'planner_topic=Coast%20%26%20Tools'));
            $saved=$f->request('GET',$save['headers']['Location']);test_assert_true(str_contains($saved['body'],'Back to editorial planner'));
            $cancel=$f->request('POST','/services/10/articles/'.$id.'/publication-plan',$state+['_csrf'=>'synthetic-planner-csrf','action'=>'cancel','plan_version'=>'1']);
            test_assert_same(303,$cancel['status']);
            test_assert_same(1,(int)$f->pdo->query('SELECT cancelled FROM website_blog_publication_plans')->fetchColumn());
            test_assert_true(str_contains($cancel['headers']['Location'],'planner_month=2030-04'));
            $invalid=$f->request('GET','/services/10/articles/time-preview?article='.$id.'&planner_month=bad&planner_timezone=UTC');
            test_assert_true(!str_contains($invalid['body'],'Back to editorial planner'));
        } finally {$f->close();}
    },
    'planner rejects foreign revoked and member-only authority and recovers invalid view controls without writes' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $f->planned('Private owned draft','2030-04-10T09:00');$before=$f->state();
            $invalid=$f->request('GET','/services/10/articles/planner?month=not-a-month&timezone=EST');
            test_assert_same(422,$invalid['status']);test_assert_true(str_contains($invalid['body'],'Showing this month in UTC'));
            test_assert_same($before,$f->state());
            $f->actor=2;test_assert_same(404,$f->request('GET','/services/10/articles/planner')['status']);
            $f->actor=null;test_assert_same('/login',$f->request('GET','/services/10/articles/planner')['headers']['Location']);
            $f->actor=1;$f->pdo->exec('UPDATE user_roles SET role_id=2 WHERE user_id=1');
            test_assert_same('/admin',$f->request('GET','/services/10/articles/planner')['headers']['Location']);
            $f->pdo->exec('UPDATE user_roles SET role_id=1 WHERE user_id=1');$f->pdo->exec('UPDATE websites SET builder_enrolled=0');
            test_assert_same(404,$f->request('GET','/services/10/articles/planner')['status']);
        } finally {$f->close();}
    },
];
