<?php
declare(strict_types=1);
use App\Services\BlogApprovalInbox;
use App\Services\BlogApprovalQuery;
use Tests\Support\BlogApprovalFixture;
require_once dirname(__DIR__).'/Support/BlogApprovalFixture.php';

return [
    'approval query validates native states exact labels literal titles and canonical cursor boundaries' => static function ():void {
        $query=BlogApprovalQuery::fromInput(['state'=>'needs_review','q'=>' 0 ','topic'=>'Café & Garden']);
        test_assert_same('0',$query->title);test_assert_same('Café & Garden',$query->topic);
        $cursor=BlogApprovalQuery::cursor('2030-04-20 09:00:00',123);
        test_assert_same(['2030-04-20 09:00:00',123],BlogApprovalQuery::decodeCursor($cursor));
        test_assert_true(str_contains($query->url(10,['after'=>$cursor]),'topic=Caf%C3%A9%20%26%20Garden'));
        foreach([['state'=>'published'],['state'=>['pending']],['q'=>"two\nlines"],['topic'=>' Garden'],['topic'=>str_repeat('é',41)],['after'=>['cursor']],['after'=>'invalid'],['after'=>BlogApprovalQuery::cursor('2030-02-31 09:00:00',1)]] as $bad)
            test_assert_throws(fn()=>BlogApprovalQuery::fromInput($bad),DomainException::class);
        test_assert_throws(fn()=>$query->url(10,['return'=>'https://foreign.invalid']),DomainException::class);
    },
    'approval inbox derives known record states without promising live delivery or writing any state' => static function ():void {
        $f=new BlogApprovalFixture();
        try{
            $pending=$f->record('Pending article');$due=$f->record('Due article','2030-04-10T09:00');
            $stale=$f->record('Old article');$f->app->blog()->saveDraft(1,10,$stale,['title'=>'Newer <article>','category'=>'Garden'],1,1);
            $held=$f->record('Held article','2030-04-21T09:00','Garden','needs_review');
            $cancelled=$f->record('Cancelled plan');$f->app->blog()->cancelPublicationPlan(1,10,$cancelled,1,1);
            $selected=$f->record('Selected record','2030-04-22T09:00','Garden','selected');
            $f->pdo->exec("UPDATE website_blog_scheduled_releases SET resolved_at_utc='2030-04-09 09:00:00' WHERE article_id=$selected");
            $before=$f->state();$model=new BlogApprovalInbox($f->app);
            $page=$model->overview(1,10,BlogApprovalQuery::fromInput([]),$f->clock);
            test_assert_same(['pending'=>2,'needs_review'=>2,'cancelled'=>1,'selected'=>1],$page['counts']);
            $byId=array_column($page['entries'],null,'id');test_assert_same(true,$byId[$due]['due']);test_assert_same(false,$byId[$pending]['due']);
            test_assert_true(in_array('A newer draft version is saved.',$byId[$stale]['reasons'],true));
            test_assert_true(in_array('This approval was held for a fresh review.',$byId[$held]['reasons'],true));
            $html=$f->get('/services/10/articles?view=approvals')['body'];
            test_assert_true(str_contains($html,'Newer &lt;article&gt;'));test_assert_true(!str_contains($html,'Private approval body'));
            test_assert_true(str_contains($html,'not proof of live publication'));test_assert_true(str_contains($html,'Processing and live publication are not confirmed'));
            preg_match_all('/<form\b[^>]*>/i',$html,$forms);
            foreach($forms[0] as $form)if(str_contains($form,'/articles'))test_assert_true(!str_contains(strtolower($form),'method="post"'));
            test_assert_true(!str_contains($html,'name="approval"'));
            test_assert_same($before,$f->state());test_assert_true(!isset($_SESSION['blog_checked_release_reviews']));
        }finally{$f->close();}
    },
    'approval filters apply before stable UTC and article paging with exact current topics and literal searches' => static function ():void {
        $f=new BlogApprovalFixture();
        try{
            for($n=1;$n<=53;$n++)$f->record('Record '.$n,'2030-04-20T09:00',$n===53?'garden':'Garden');
            $literal=$f->record('Literal %_! title','2030-04-19T09:00','Garden');
            $model=new BlogApprovalInbox($f->app);$first=$model->overview(1,10,BlogApprovalQuery::fromInput(['topic'=>'Garden']),$f->clock);
            test_assert_same(53,$first['total']);test_assert_count(50,$first['entries']);
            $next=$model->overview(1,10,BlogApprovalQuery::fromInput(['topic'=>'Garden','after'=>$first['nextAfter']]),$f->clock);
            test_assert_count(3,$next['entries']);test_assert_same(null,$next['nextAfter']);
            test_assert_same([],array_intersect(array_column($first['entries'],'id'),array_column($next['entries'],'id')));
            $searched=$model->overview(1,10,BlogApprovalQuery::fromInput(['q'=>'%_!']),$f->clock);
            test_assert_same([$literal],array_column($searched['entries'],'id'));
            $lower=$model->overview(1,10,BlogApprovalQuery::fromInput(['topic'=>'garden']),$f->clock);test_assert_same(1,$lower['total']);
        }finally{$f->close();}
    },
    'time reached isolates exact due pending records without counting stale approval states twice' => static function (): void {
        $f = new BlogApprovalFixture();
        try {
            $reached = $f->record('Garden boundary', '2030-04-11T12:00');
            $f->record('Garden future', '2030-04-11T12:01');
            $f->record('Garden held', '2030-04-11T11:59', 'Garden', 'needs_review');
            $cancelled = $f->record('Garden cancelled', '2030-04-11T11:59');
            $f->app->blog()->cancelPublicationPlan(1, 10, $cancelled, 1, 1);
            $f->record('Garden selected', '2030-04-11T11:59', 'Garden', 'selected');
            $f->record('Other topic', '2030-04-11T11:59', 'Archive');
            $before = $f->state();
            $model = new BlogApprovalInbox($f->app);
            $query = BlogApprovalQuery::fromInput(['state'=>'due','q'=>'Garden','topic'=>'Garden']);
            $page = $model->overview(1, 10, $query, new DateTimeImmutable('2030-04-11T07:00:00-05:00'));
            test_assert_same(1, $page['dueCount']);
            test_assert_same(1, $page['total']);
            test_assert_same(5, array_sum($page['counts']));
            test_assert_same([$reached], array_column($page['entries'], 'id'));
            test_assert_same(0, $model->overview(1, 10, $query, new DateTimeImmutable('2030-04-11T11:59:59Z'))['total']);
            $response = $f->get('/services/10/articles?view=approvals&state=due&q=Garden&topic=Garden');
            test_assert_same(200, $response['status']);
            test_assert_true(str_contains($response['body'], 'Time reached (1)'));
            test_assert_true(!str_contains($response['body'], 'Garden future'));
            test_assert_same($before, $f->state());
        } finally { $f->close(); }
    },
    'approval inbox detects plan and Blog selection mismatches and excludes inconsistent owner records' => static function ():void {
        $f=new BlogApprovalFixture();
        try{
            $plan=$f->record('Changed time plan');$foreign=$f->record('Foreign recorded customer');
            $f->pdo->exec("UPDATE website_blog_publication_plans SET plan_version=2 WHERE article_id=$plan;UPDATE website_blog_scheduled_releases SET customer_id=2 WHERE article_id=$foreign");
            $model=new BlogApprovalInbox($f->app);$page=$model->overview(1,10,BlogApprovalQuery::fromInput(['state'=>'needs_review']),$f->clock);
            test_assert_same([$plan],array_column($page['entries'],'id'));
            test_assert_true(in_array('The saved time plan no longer matches this approval.',$page['entries'][0]['reasons'],true));
            $f->pdo->exec("INSERT INTO website_blog_checked_releases VALUES(20,'".str_repeat('c',64)."','{}',1,NOW());INSERT INTO website_blog_release_heads VALUES(20,1,'".str_repeat('c',64)."')");
            $page=$model->overview(1,10,BlogApprovalQuery::fromInput([]),$f->clock);
            test_assert_true(in_array('Another Blog release was selected after this approval.',$page['entries'][0]['reasons'],true));
            test_assert_throws(fn()=>$model->overview(2,10,BlogApprovalQuery::fromInput([]),$f->clock),DomainException::class);
        }finally{$f->close();}
    },
    'approval controller recovers invalid navigation and refuses changed authority or unavailable records without leaks' => static function ():void {
        $f=new BlogApprovalFixture();
        try{
            $f->record('Private recorded title');$before=$f->state();
            $invalid=$f->get('/services/10/articles?view=approvals&state=published');test_assert_same(422,$invalid['status']);
            test_assert_same('private, no-store',$invalid['headers']['Cache-Control']);test_assert_same($before,$f->state());
            $f->base->identity->next=['id'=>2,'customer_id'=>2,'name'=>'Other','roles'=>['customer']];
            $result=$f->get('/services/10/articles?view=approvals');test_assert_same(404,$result['status']);test_assert_true(!str_contains($result['body'],'Private recorded title'));
            $f->base->identity->current=['id'=>1,'customer_id'=>1,'name'=>'Owner','roles'=>['customer']];
            $f->pdo->exec('UPDATE websites SET builder_enrolled=0');test_assert_same(404,$f->get('/services/10/articles?view=approvals')['status']);
            $f->pdo->exec("UPDATE websites SET builder_enrolled=1;UPDATE website_blog_scheduled_releases SET status='unknown'");
            $result=$f->get('/services/10/articles?view=approvals');test_assert_same(503,$result['status']);test_assert_true(!str_contains($result['body'],'Private recorded title'));
            $f->pdo->exec('DROP TABLE website_blog_scheduled_releases');
            $result=$f->get('/services/10/articles?view=approvals');test_assert_same(503,$result['status']);test_assert_true(!str_contains($result['body'],'Private recorded title'));
        }finally{$f->close();}
    },
];
