<?php
declare(strict_types=1);

use App\Services\BlogConflict;
use App\Services\BlogEditorialPlanner;
use App\Services\BlogPlannerQuery;
use Tests\Support\BlogPlannerFixture;

require_once dirname(__DIR__).'/Support/BlogPlannerFixture.php';

return [
    'Planner time filters share the same UTC cutoff in agenda and complete calendar downloads' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            $cutoff = $f->planned('Exactly now', '2030-04-05T12:00');
            $future = $f->planned('One minute later', '2030-04-05T12:01');
            $cancelled = $f->planned('Old cancelled plan','2030-04-05T11:00');
            $f->app->blog()->cancelPublicationPlan(1,10,$cancelled,1,1);
            $f->draft('Keep draft picker');
            $clock = new DateTimeImmutable('2030-04-05T05:00:00-07:00');
            $before = $f->state();
            $planner = new BlogEditorialPlanner($f->app);
            $query = BlogPlannerQuery::fromInput(['month'=>'2030-04','timezone'=>'Asia/Kathmandu','timing'=>'past'],$clock);
            $past = $planner->overview(1,10,$query,$clock);
            test_assert_same(1,$past['total']);test_assert_same([$cutoff],array_column($past['plans'],'id'));
            test_assert_same('17:45',$past['plans'][0]['displayTime']);
            test_assert_same('Keep draft picker',$past['drafts'][0]['title']);
            test_assert_same([$cutoff],array_column($planner->calendar(1,10,$query,$clock)['plans'],'id'));
            test_assert_same('past',BlogPlannerQuery::returnContext($query->handoff(),$clock)?->timing);
            $upcoming = BlogPlannerQuery::fromInput(['month'=>'2030-04','timing'=>'upcoming','cancelled'=>'1'],$clock);
            test_assert_same([$future],array_column($planner->overview(1,10,$upcoming,$clock)['plans'],'id'));
            test_assert_throws(fn()=>BlogPlannerQuery::fromInput(['timing'=>['past']],$clock),DomainException::class);
            test_assert_same($before,$f->state());
        } finally { $f->close(); }
    },
    'editorial calendar projects owned current labels and converts stored UTC into the chosen display month' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $a=$f->planned('Late UTC','2030-04-30T23:45','UTC','Case');
            $b=$f->planned('Earlier UTC','2030-04-02T09:00','UTC','case');
            $f->draft('Unplanned draft','Case');
            $planner=new BlogEditorialPlanner($f->app);
            $before=$f->state();
            $query=BlogPlannerQuery::fromInput(['month'=>'2030-05','timezone'=>'Asia/Kathmandu'],$f->clock);
            $page=$planner->overview(1,10,$query,$f->clock);
            test_assert_same(1,$page['total']);test_assert_same($a,$page['plans'][0]['id']);
            test_assert_same('2030-05-01',$page['plans'][0]['displayDate']);
            test_assert_same('05:30',$page['plans'][0]['displayTime']);
            test_assert_same('2030-04-30T23:45',$page['plans'][0]['localTime']);
            test_assert_same('UTC',$page['plans'][0]['timezone']);
            test_assert_same('Unplanned draft',$page['drafts'][0]['title']);
            $exact=$planner->overview(1,10,BlogPlannerQuery::fromInput(['month'=>'2030-04','topic'=>'Case'],$f->clock),$f->clock);
            test_assert_same([$a],array_column($exact['plans'],'id'));
            test_assert_true(!in_array($b,array_column($exact['plans'],'id'),true));
            test_assert_same($before,$f->state());
        } finally {$f->close();}
    },
    'calendar and unplanned cursors are bounded and literal title filters do not expand wildcards' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $id=$f->planned('100%_literal','2030-04-03T09:00');
            $template=$f->pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id)->fetchColumn();
            $insert=$f->pdo->prepare('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(?,1,?,NOW())');
            $plan=$f->pdo->prepare("INSERT INTO website_blog_publication_plans VALUES(?,1,1,'2030-04-03T09:00','UTC','2030-04-03 09:00:00',0)");
            $f->pdo->beginTransaction();
            for($n=2;$n<=103;$n++){
                $f->pdo->exec('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(20,1,NOW(),NOW())');
                $next=(int)$f->pdo->lastInsertId();$content=json_decode($template,true);$content['title']='Article '.$n;
                $insert->execute([$next,json_encode($content,JSON_THROW_ON_ERROR)]);$plan->execute([$next]);
            }
            for($n=0;$n<27;$n++){
                $f->pdo->exec('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(20,1,NOW(),NOW())');
                $insert->execute([(int)$f->pdo->lastInsertId(),$template]);
            }
            $f->pdo->commit();
            $service=new BlogEditorialPlanner($f->app);
            $first=$service->overview(1,10,BlogPlannerQuery::fromInput(['month'=>'2030-04'],$f->clock),$f->clock);
            test_assert_same(103,$first['total']);test_assert_count(100,$first['plans']);test_assert_count(25,$first['drafts']);
            $last=$service->overview(1,10,BlogPlannerQuery::fromInput(['month'=>'2030-04','after'=>$first['nextAfter'],
                'draft_before'=>(string)$first['nextDraftBefore']],$f->clock),$f->clock);
            test_assert_count(3,$last['plans']);test_assert_count(2,$last['drafts']);
            test_assert_same([],array_intersect(array_column($first['plans'],'id'),array_column($last['plans'],'id')));
            test_assert_same(null,$last['nextAfter']);
            $literal=$service->overview(1,10,BlogPlannerQuery::fromInput(['month'=>'2030-04','q'=>'%_'],$f->clock),$f->clock);
            test_assert_same([$id],array_column($literal['plans'],'id'));
        } finally {$f->close();}
    },
    'stale elapsed and cancelled plans remain understandable without becoming movable' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $stale=$f->planned('Changed draft','2030-04-02T09:00');
            $f->app->blog()->saveDraft(1,10,$stale,['title'=>'New saved title'],1,1);
            $cancelled=$f->planned('Cancelled draft','2030-04-03T09:00');
            $f->app->blog()->cancelPublicationPlan(1,10,$cancelled,1,1);
            $past=$f->planned('Elapsed draft','2030-04-04T09:00');
            $f->clock=new DateTimeImmutable('2030-04-05T00:00:00Z');
            $service=new BlogEditorialPlanner($f->app);
            $page=$service->overview(1,10,BlogPlannerQuery::fromInput(['month'=>'2030-04','cancelled'=>'1'],$f->clock),$f->clock);
            $rows=array_column($page['plans'],null,'id');
            test_assert_same('New saved title',$rows[$stale]['title']);test_assert_same(true,$rows[$stale]['stale']);
            test_assert_same(true,$rows[$past]['past']);test_assert_same(true,$rows[$cancelled]['cancelled']);
            foreach($rows as$row)test_assert_same(false,$row['movable']);
            $filtered=$service->overview(1,10,BlogPlannerQuery::fromInput(['month'=>'2030-04'],$f->clock),$f->clock);
            test_assert_same(2,$filtered['total']);
            foreach([$stale,$cancelled,$past]as$id)test_assert_throws(fn()=>$service->reviewShift(1,10,[$id],7,$f->clock),DomainException::class);
        } finally {$f->close();}
    },
    'reviewed batch shifts preserve local clocks zones article snapshots and atomic audit while holding approvals' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $f->clock=new DateTimeImmutable('2030-03-01T00:00:00Z');
            $ny=$f->planned('New York week','2030-03-03T09:00','America/New_York');
            $utc=$f->planned('UTC week','2030-03-03T09:00');
            $f->approval($ny);
            $service=new BlogEditorialPlanner($f->app);
            $before=$f->state();
            $review=$service->reviewShift(1,10,[$utc,$ny],14,$f->clock);
            test_assert_same($before,$f->state());
            $changes=array_column($review['changes'],null,'id');
            test_assert_same('2030-03-03T14:00:00Z',$changes[$ny]['oldUtc']);
            test_assert_same('2030-03-17T13:00:00Z',$changes[$ny]['newUtc']);
            test_assert_same('2030-03-17T09:00',$changes[$ny]['newLocal']);
            test_assert_same(['moved'=>2,'held'=>1],$service->confirmShift(1,10,1,20,[$ny,$utc],14,$review['hash'],$f->clock));
            $after=$f->state();
            test_assert_same($before['website_articles'],$after['website_articles']);
            test_assert_same($before['website_article_revisions'],$after['website_article_revisions']);
            test_assert_same($before['published_sha256'],$after['published_sha256']);
            test_assert_same('needs_review',$after['website_blog_scheduled_releases'][0]['status']);
            foreach($after['website_blog_publication_plans']as$plan){test_assert_same(2,(int)$plan['plan_version']);test_assert_same(1,(int)$plan['article_revision']);}
            test_assert_same('America/New_York',$after['website_blog_publication_plans'][0]['timezone']);
            $audit=$f->pdo->query("SELECT context_json FROM audit_logs WHERE action='blog.publication_plans_shifted'")->fetchColumn();
            test_assert_same(1,json_decode($audit,true)['approvals_held']);
            $stable=$f->state();test_assert_throws(fn()=>$service->confirmShift(1,10,1,20,[$ny,$utc],14,$review['hash'],$f->clock),BlogConflict::class);
            test_assert_same($stable,$f->state());
        } finally {$f->close();}
    },
    'a scheduled approval without a stored reference prevents a plan move' => static function (): void {
        $f = new BlogPlannerFixture();
        try {
            $id = $f->planned('Scheduled article', '2030-04-10T09:00');
            $f->approval($id);
            $planner = new BlogEditorialPlanner($f->app);
            $review = $planner->reviewShift(1, 10, [$id], 7, $f->clock);

            // Exercise a legacy incomplete approval record using only disposable data.
            $f->pdo->prepare("UPDATE website_blog_scheduled_releases SET approval_id='' WHERE article_id=?")->execute([$id]);
            $before = $f->state();
            test_assert_throws(fn () => $planner->reviewShift(1, 10, [$id], 7, $f->clock), RuntimeException::class);
            test_assert_throws(
                fn () => $planner->confirmShift(1, 10, 1, 20, [$id], 7, $review['hash'], $f->clock),
                RuntimeException::class,
            );
            test_assert_same($before, $f->state());
            test_assert_same(false, $f->pdo->inTransaction());
        } finally {
            $f->close();
        }
    },
    'a clock gap fold or elapsed replacement blocks the entire reviewed move without partial changes' => static function (): void {
        foreach([['2030-03-03T02:30',7],['2030-10-27T01:30',7],['2030-04-02T09:00',-10]]as[$local,$days]){
            $f=new BlogPlannerFixture();
            try {
                $f->clock=new DateTimeImmutable('2030-01-01T00:00:00Z');
                $first=$f->planned('Ordinary plan','2030-04-15T10:00');
                $bad=$f->planned('Clock-sensitive plan',$local,'America/New_York');
                if($days<0)$f->clock=new DateTimeImmutable('2030-04-01T00:00:00Z');
                $before=$f->state();$service=new BlogEditorialPlanner($f->app);
                test_assert_throws(fn()=>$service->reviewShift(1,10,[$first,$bad],$days,$f->clock),DomainException::class);
                test_assert_same($before,$f->state());
            } finally {$f->close();}
        }
    },
    'late second-plan and final-audit failures roll back every plan approval and audit' => static function (): void {
        foreach(['second-plan','final-audit']as$failure){
            $f=new BlogPlannerFixture();
            try {
                $one=$f->planned('First plan','2030-04-02T09:00');$two=$f->planned('Second plan','2030-04-03T09:00');$f->approval($one);
                $service=new BlogEditorialPlanner($f->app);$review=$service->reviewShift(1,10,[$one,$two],7,$f->clock);$before=$f->state();
                $sql=$failure==='second-plan'
                    ? "CREATE TRIGGER fail_planner BEFORE UPDATE ON website_blog_publication_plans WHEN OLD.article_id=$two BEGIN SELECT RAISE(ABORT,'PRIVATE batch failure'); END"
                    : "CREATE TRIGGER fail_planner BEFORE INSERT ON audit_logs WHEN NEW.action='blog.publication_plans_shifted' BEGIN SELECT RAISE(ABORT,'PRIVATE batch failure'); END";
                $f->pdo->exec($sql);
                test_assert_throws(fn()=>$service->confirmShift(1,10,1,20,[$one,$two],7,$review['hash'],$f->clock),RuntimeException::class);
                test_assert_same($before,$f->state());test_assert_same(false,$f->pdo->inTransaction());
            } finally {$f->close();}
        }
    },
    'review fingerprints reject changed plans approvals drafts sites and invalid selection boundaries' => static function (): void {
        $f=new BlogPlannerFixture();
        try {
            $id=$f->planned('Reviewed plan','2030-04-10T09:00');$f->approval($id);
            $service=new BlogEditorialPlanner($f->app);$review=$service->reviewShift(1,10,[$id],7,$f->clock);
            $f->pdo->exec("UPDATE website_blog_scheduled_releases SET approval_id='".str_repeat('c',32)."'");
            $before=$f->state();test_assert_throws(fn()=>$service->confirmShift(1,10,1,20,[$id],7,$review['hash'],$f->clock),BlogConflict::class);
            test_assert_same($before,$f->state());
            test_assert_throws(fn()=>$service->confirmShift(1,10,1,21,[$id],7,$review['hash'],$f->clock),DomainException::class);
            test_assert_throws(fn()=>$service->reviewShift(2,10,[$id],7,$f->clock),DomainException::class);
            foreach([[],[0],['bad'],[$id,$id],range(1,21)]as$selection)test_assert_throws(fn()=>BlogEditorialPlanner::selection($selection),DomainException::class);
            foreach([0,'0','01','+7',366,-366,[],true]as$days)test_assert_throws(fn()=>BlogEditorialPlanner::shiftDays($days),DomainException::class);
            $f->app->blog()->saveDraft(1,10,$id,['title'=>'Newer draft'],1,1);
            test_assert_throws(fn()=>$service->confirmShift(1,10,1,20,[$id],7,$review['hash'],$f->clock),BlogConflict::class);
        } finally {$f->close();}
    },
];
