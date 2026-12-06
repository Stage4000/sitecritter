<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/StatisticsFixture.php';
require_once dirname(__DIR__).'/Support/BuilderSocialLinksFixture.php';
use App\Services\StatisticsAggregate;
use App\Services\StatisticsPeriod;

return [
    'Statistics reconcile distinct daily estimates views rankings and canonical duplicates'=>static function (): void {
        $f = statistics_fixture(); $r=$f['report'];
        test_assert_same(40, $r['views']);
        test_assert_same(20,$r['visitors']);
        test_assert_same(7,$r['previousViews']);
        test_assert_same(40,array_sum(array_column($r['pages'],'views')));
        test_assert_same([21,19],array_column($r['pages'],'views'));
        $f['source']['events']=array_reverse($f['events']);
        test_assert_same($r,StatisticsAggregate::build($f['identity'],[1,2],$f['period'],$f['source'],$f['now']));
        $f['source']['events'][0]['page']=1;
        $f['source']['events'][]=$f['events'][0];
        $f['source']['events'][count($f['source']['events'])-1]['page']=2;
        test_assert_throws(fn()=>StatisticsAggregate::build($f['identity'],[1,2],$f['period'],$f['source'],$f['now']),DomainException::class,'duplicate');
    },
    'Statistics preserve unavailable partial empty stale and missing previous coverage'=>static function (): void {
        foreach (['unavailable','partial','empty','stale'] as $state) {
            $r=statistics_fixture($state)['report'];
            test_assert_same($state === 'empty' ? 'ready' : $state,$r['state']);
            if (in_array($state,['unavailable','partial'],true)) { test_assert_same(null,$r['views']); test_assert_same([],$r['pages']); }
            if ($state === 'empty') { test_assert_same(0,$r['views']); test_assert_same(0,$r['visitors']); }
            if ($state === 'partial') { test_assert_same(null,$r['daily'][2]['views']); }
        }
        $f=statistics_fixture();$f['source']['completeDates']=$f['period']->dates();
        $r=StatisticsAggregate::build($f['identity'],[1,2],$f['period'],$f['source'],$f['now']);
        test_assert_same(40,$r['views']);test_assert_same(null,$r['previousViews']);
        test_assert_same($f['period']->dates(true), array_column($r['previousDaily'], 'date'));
        test_assert_true(in_array(null, array_column($r['previousDaily'], 'views'), true));
    },
    'Statistics reject foreign identity sensitive fields oversized batches and ambiguous duplicates'=>static function (): void {
        foreach (['identity','timezone','foreignEvent','sensitive','limit'] as $case) {
            $f=statistics_fixture();
            if ($case === 'identity') { $f['source']['identity']['website']=999; }
            if ($case === 'timezone') { $f['source']['timezone']='Europe/London'; }
            if ($case === 'foreignEvent') { $f['source']['events'][0]['identity']['customer']=2; }
            if ($case === 'sensitive') { $f['source']['events'][0]['url']='/private?secret=1'; }
            if ($case === 'limit') { $f['source']['events']=array_fill(0,10001,$f['events'][0]); }
            test_assert_throws(fn()=>StatisticsAggregate::build($f['identity'],[1,2],$f['period'],$f['source'],$f['now']),DomainException::class);
        }
    },
    'Statistics use completed local days through DST and reject invalid filters'=>static function (): void {
        $now=new DateTimeImmutable('2026-11-03T12:00:00Z');
        $period=new StatisticsPeriod(['period'=>'custom','start'=>'2026-11-01','end'=>'2026-11-02','timezone'=>'America/New_York'],$now);
        test_assert_same(49*3600,$period->end->modify('+1 day')->getTimestamp()-$period->start->getTimestamp());
        $identity=['customer'=>1,'service'=>10,'website'=>20];$events=[];
        foreach (['2026-11-01T03:59:59Z','2026-11-01T04:00:00Z','2026-11-02T04:59:59Z','2026-11-02T05:00:00Z'] as $i=>$at) {
            $events[]=['identity'=>$identity,'id'=>'edge'.$i,'visitorDay'=>'a','at'=>$at,'page'=>1,'bot'=>false,'internal'=>false];
        }
        $source=['identity'=>$identity,'timezone'=>$period->timezone,'events'=>$events,'completeDates'=>array_merge($period->dates(true),$period->dates()),'updated'=>'2026-11-03T11:00:00Z'];
        $r=StatisticsAggregate::build($identity,[1],$period,$source,$now);
        test_assert_same([2,1],array_column($r['daily'],'views'));test_assert_same(1,$r['previousViews']);
        foreach ([['timezone'=>[]],['period'=>'x'],['period'=>'custom','start'=>'2026-02-30','end'=>'2026-03-01'],['period'=>'custom','start'=>'2026-09-01','end'=>'2026-11-01'],['period'=>'custom','start'=>'2026-11-03','end'=>'2026-11-03']] as $input) {
            test_assert_throws(fn()=>new StatisticsPeriod($input,$now),DomainException::class);
        }
        $preset=new StatisticsPeriod(['timezone'=>'Asia/Tokyo'],new DateTimeImmutable('2026-11-02T16:00:00Z'));
        test_assert_same('2026-11-02',$preset->end->format('Y-m-d'));
    },
    'Statistics controller refreshes role tenant and service boundaries and never serves fixture traffic'=>static function (): void {
        $fixture=new Tests\Support\BuilderSocialLinksFixture();
        try {
            $real=$fixture->application();$pdo=$real->db()->pdo();
            $auth=new class extends App\Services\AuthService { public ?array $fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']]; public int $calls=0; public function __construct() {} public function refreshUser():?array { $this->calls++;return $this->fresh; } };
            $app=new class($auth,$real->db()) extends App\Application {
                public array $captured=[];
                public function __construct(private App\Services\AuthService $fake,private App\Database\Database $database) {parent::__construct([]);}
                public function auth():App\Services\AuthService{return $this->fake;}
                public function db():App\Database\Database{return $this->database;}
                public function render(string $template,array $data=[],int $status=200):App\Http\Response {$this->captured=[$template,$data,$status];return new App\Http\Response('', $status);}
            };
            $controller=new App\Controllers\StatisticsController($app);
            $request=static fn(string $id='10',array $query=[])=>new App\Http\Request('GET','/services/'.$id.'/statistics',$query,[],'',[],[],['id'=>$id]);
            $controller->index($request('10',['preview'=>'ready','source'=>'synthetic']));test_assert_same(200,$app->captured[2]);test_assert_same('unavailable',$app->captured[1]['report']['state']);
            $pdo->exec('UPDATE websites SET builder_enrolled=0');$controller->index($request());test_assert_same(200,$app->captured[2]);
            $controller->index($request('10',['timezone'=>['bad']]));test_assert_same(422,$app->captured[2]);
            $controller->index($request('999'));test_assert_same(404,$app->captured[2]);
            $auth->fresh['customer_id']=2;$controller->index($request());test_assert_same(404,$app->captured[2]);
            $auth->fresh['customer_id']=1;$auth->fresh['roles']=['member'];$controller->index($request());test_assert_same(404,$app->captured[2]);
            $auth->fresh['roles']=['customer'];$pdo->exec("UPDATE services SET service_type='mailbox'");$controller->index($request());test_assert_same(404,$app->captured[2]);
            $pdo->exec('DROP TABLE websites');$controller->index($request());test_assert_same(503,$app->captured[2]);
            $auth->fresh=null; $response=$controller->index($request());$reflection=new ReflectionProperty($response,'headers');test_assert_same('/login',$reflection->getValue($response)['Location']);
            test_assert_same(9,$auth->calls);
        } finally { $fixture->cleanup(); }
    },
];
