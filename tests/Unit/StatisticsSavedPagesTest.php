<?php
declare(strict_types=1);

use App\Services\StatisticsPeriod;
use App\Services\StatisticsSavedPages;

function statistics_page_fixture():PDO
{
    $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT);
        CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER,publish_status TEXT,builder_enrolled INTEGER);
        CREATE TABLE website_pages(id INTEGER PRIMARY KEY,website_id INTEGER,is_published INTEGER,published_revision_id INTEGER);
        CREATE TABLE website_page_revisions(id INTEGER PRIMARY KEY,page_id INTEGER,content_json TEXT);
        CREATE TABLE website_statistics_pilot_days(service_id INTEGER,customer_id INTEGER,website_binding INTEGER,reporting_zone TEXT,local_date TEXT,views INTEGER,visitor_days INTEGER,finalized_at_utc TEXT);
        CREATE TABLE website_statistics_pilot_page_days(service_id INTEGER,customer_id INTEGER,website_binding INTEGER,reporting_zone TEXT,
            local_date TEXT,page_counts_json TEXT,PRIMARY KEY(service_id,customer_id,website_binding,reporting_zone,local_date));
        INSERT INTO services VALUES(10,1,'website_hosting','active'),(11,2,'website_hosting','active');
        INSERT INTO websites VALUES(20,10,'published',1),(21,11,'published',1);
        INSERT INTO website_pages VALUES(31,20,1,41),(32,20,1,42),(33,20,1,43),(34,21,1,44);
        INSERT INTO website_page_revisions VALUES(41,31,'{}'),(42,32,'{}'),(43,33,'{}'),(44,34,'{}');
        INSERT INTO website_statistics_pilot_days VALUES
            (10,1,20,'UTC','2026-12-01',8,0,'2026-12-02 00:00:00'),
            (10,1,20,'UTC','2026-12-02',7,3,'2026-12-03 00:00:00');");
    $p=$pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
    foreach ([41,42,44] as $id) {$p->execute(['{"sections":[{"type":"content"}]}',$id]);}
    $p->execute(['{"sections":[],"page_access":{"mode":"members","offer_id":1,"offer_revision":1,"visitor_copy":"Private"}}',43]);
    return $pdo;
}

function statistics_page_json(array $days):string
{
    return json_encode([1,10,1,20,'UTC',$days],JSON_THROW_ON_ERROR);
}

return [
    'Page coverage promotes a ranking only for the exact completed selected dates and current public revisions' => static function():void {
        $pdo=statistics_page_fixture();
        $period=new StatisticsPeriod(['period'=>'custom','start'=>'2026-12-01','end'=>'2026-12-02','timezone'=>'UTC'],new DateTimeImmutable('2026-12-10T14:00:00Z'));
        $daily=[['date'=>'2026-12-01','views'=>8],['date'=>'2026-12-02','views'=>7]];
        $read=static fn(int $customer=1):?array=>StatisticsSavedPages::breakdown($pdo,10,$customer,20,$period,$daily);
        $first=['2026-12-01',2,[[32,42,2],[31,41,4]]];
        $second=['2026-12-02',1,[[31,41,2],[32,42,4]]];
        $raw=statistics_page_json([$first,$second]);
        $preview=StatisticsSavedPages::import($pdo,$raw,10,'UTC');
        test_assert_same(['new'=>2,'unchanged'=>0,'batch_sha256'=>hash('sha256',$raw)],$preview);
        test_assert_same(null,$read());
        $part=statistics_page_json([$first]);
        StatisticsSavedPages::import($pdo,$part,10,'UTC',hash('sha256',$part));
        test_assert_same(null,$read());
        test_assert_same(['new'=>1,'unchanged'=>1,'batch_sha256'=>hash('sha256',$raw)],
            StatisticsSavedPages::import($pdo,$raw,10,'UTC',hash('sha256',$raw)));
        test_assert_same(['pages'=>[['page'=>31,'views'=>6],['page'=>32,'views'=>6]],'listedViews'=>12,
        'otherPublicViews'=>0,'unassignedViews'=>3],$read());
        test_assert_same(null,$read(2));
        $pdo->exec('UPDATE website_pages SET published_revision_id=42 WHERE id=31');
        test_assert_same(null,$read());
    },
    'A verified breakdown reconciles ranked, other public and unattributed views' => static function (): void {
        $pdo=statistics_page_fixture();
        $period=new StatisticsPeriod(['period'=>'custom','start'=>'2026-12-01','end'=>'2026-12-01','timezone'=>'UTC'],new DateTimeImmutable('2026-12-10T14:00:00Z'));
        $day=[['date'=>'2026-12-01','views'=>69]];
        $pdo->exec("UPDATE website_statistics_pilot_days SET views=69 WHERE local_date='2026-12-01'");
        $page=$pdo->prepare('INSERT INTO website_pages VALUES (?,20,1,?)');
        $revision=$pdo->prepare('INSERT INTO website_page_revisions VALUES (?,?,?)');
        $counts=[];
        for ($i=1;$i<=11;$i++){
            $pid=100+$i;$rev=200+$i;
            $page->execute([$pid,$rev]);$revision->execute([$rev,$pid,'{"sections":[{"type":"content"}]}']);
            $counts[]=[$pid,$rev,12-$i];
        }
        $batch=statistics_page_json([['2026-12-01',3,$counts]]);
        StatisticsSavedPages::import($pdo,$batch,10,'UTC',hash('sha256',$batch));
        $result=StatisticsSavedPages::breakdown($pdo,10,1,20,$period,$day);
        test_assert_true(is_array($result));
        test_assert_same(65,$result['listedViews']);
        test_assert_same(1,$result['otherPublicViews']);
        test_assert_same(3,$result['unassignedViews']);
        test_assert_same(range(101,110),array_column($result['pages'],'page'));
        test_assert_same(null,StatisticsSavedPages::breakdown($pdo,10,2,20,$period,$day));
        test_assert_same(null,StatisticsSavedPages::breakdown($pdo,10,1,20,$period,[['date'=>'2026-12-01','views'=>68]]));
    },
    'An unattributed-only or zero breakdown still requires an exact currently published pilot' => static function (): void {
        foreach ([8,0] as $total) {
            $pdo=statistics_page_fixture();
            $period=new StatisticsPeriod(['period'=>'custom','start'=>'2026-12-01','end'=>'2026-12-01','timezone'=>'UTC'],new DateTimeImmutable('2026-12-10T14:00:00Z'));
            $update=$pdo->prepare("UPDATE website_statistics_pilot_days SET views=? WHERE local_date='2026-12-01'");
            $update->execute([$total]);
            $batch=statistics_page_json([['2026-12-01',$total,[]]]);
            StatisticsSavedPages::import($pdo,$batch,10,'UTC',hash('sha256',$batch));
            $day=[['date'=>'2026-12-01','views'=>$total]];
            $read=static fn ():?array=>StatisticsSavedPages::breakdown($pdo,10,1,20,$period,$day);
            test_assert_same(['pages'=>[],'listedViews'=>0,'otherPublicViews'=>0,'unassignedViews'=>$total],$read());
            foreach ([
                ["UPDATE services SET status='suspended' WHERE id=10","UPDATE services SET status='active' WHERE id=10"],
                ['UPDATE services SET customer_id=2 WHERE id=10','UPDATE services SET customer_id=1 WHERE id=10'],
                ['UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE websites SET builder_enrolled=1 WHERE id=20'],
                ["UPDATE websites SET publish_status='draft' WHERE id=20","UPDATE websites SET publish_status='published' WHERE id=20"],
                ['INSERT INTO websites VALUES(22,10,\'published\',1)','DELETE FROM websites WHERE id=22'],
            ] as [$change,$revert]) {
                $pdo->exec($change);
                test_assert_same(null,$read());
                $pdo->exec($revert);
            }
        }
    },
    'Page breakdown rejects mismatch, ambiguity, private metadata or partial application' => static function():void {
        $pdo=statistics_page_fixture();
        $first=['2026-12-01',2,[[31,41,4],[32,42,2]]];
        foreach ([
            [$first,['2026-12-02',0,[[31,41,6]]]],
            [$first,['2026-12-02',0,[[33,43,7]]]],
            [$first,['2026-12-02',0,[[34,44,7]]]],
            [$first,['2026-12-02',0,[[31,41,1],[31,41,6]]]],
            [$first,['2026-12-02',0,[['path'=>'/password-reset?key=DO_NOT_STORE','views'=>7]]]],
        ] as $days) {
            $raw=statistics_page_json($days);
            test_assert_throws(fn()=>StatisticsSavedPages::import($pdo,$raw,10,'UTC',hash('sha256',$raw)),DomainException::class);
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_statistics_pilot_page_days')->fetchColumn());
            test_assert_same(false,$pdo->inTransaction());
        }
        $keyed='{"0":1,"1":10,"2":1,"3":20,"4":"UTC","5":[["2026-12-01",8,[]]]}';
        test_assert_throws(fn()=>StatisticsSavedPages::import($pdo,$keyed,10,'UTC'),DomainException::class);
        $valid=statistics_page_json([$first]);
        test_assert_throws(fn()=>StatisticsSavedPages::import($pdo,$valid,10,'UTC',str_repeat('0',64)),DomainException::class);
    },
    'Page view breakdown counts validated public pages beyond the ten shown and keeps unassigned views separate' => static function():void {
        $pdo=statistics_page_fixture();
        $pdo->exec("UPDATE website_statistics_pilot_days SET views=15 WHERE local_date='2026-12-01'");
        $page=$pdo->prepare('INSERT INTO website_pages VALUES(?,20,1,?)');
        $revision=$pdo->prepare('INSERT INTO website_page_revisions VALUES(?,?,?)');
        $counts=[];
        for ($id=100;$id<111;$id++) {
            $page->execute([$id,$id+100]);
            $revision->execute([$id+100,$id,'{"sections":[]}']);
            $counts[]=[$id,$id+100,1];
        }
        $raw=statistics_page_json([['2026-12-01',4,$counts]]);
        StatisticsSavedPages::import($pdo,$raw,10,'UTC',hash('sha256',$raw));
        $period=new StatisticsPeriod(['period'=>'custom','start'=>'2026-12-01','end'=>'2026-12-01','timezone'=>'UTC'],new DateTimeImmutable('2026-12-10T14:00:00Z'));
        $daily=[['date'=>'2026-12-01','views'=>15]];
        $read=static fn()=>StatisticsSavedPages::breakdown($pdo,10,1,20,$period,$daily);
        $shown=$read();
        test_assert_same(range(100,109),array_column($shown['pages'],'page'));
        test_assert_same([10,1,4],[$shown['listedViews'],$shown['otherPublicViews'],$shown['unassignedViews']]);
        $pdo->exec('UPDATE website_pages SET is_published=0 WHERE id=110');
        test_assert_same(null,$read());
    },
];
