<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use App\Services\StatisticsPeriod;
use App\Services\StatisticsSavedDays;
use App\Services\StatisticsSavedPages;

$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn) || !str_starts_with($dsn,'mysql:')
    || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) { throw new RuntimeException('An explicitly disposable MariaDB fixture is required.'); }
$user=(string)getenv('MIGRATION_TEST_USER'); $pass=(string)getenv('MIGRATION_TEST_PASSWORD');
$opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$server=new PDO($dsn,$user,$pass,$opts);
$db='sitecritter_statistics_pages_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo=new PDO($dsn.';dbname='.$db,$user,$pass,$opts);
    $outside=new PDO($dsn.';dbname='.$db,$user,$pass,$opts);
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $path) {
        $sql=file_get_contents($path); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Sample owner','one@example.invalid',NOW(),NOW()),(2,'Other owner','two@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES (1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES (1,1,'Site',6,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (10,1,1,'Synthetic pilot','website_hosting','active','current',NOW(),NOW()),
        (11,2,1,'Foreign site','website_hosting','active','current',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,builder_enrolled,created_at,updated_at) VALUES
        (20,10,'Pilot','/not-mounted/pilot','published',1,NOW(),NOW()),(21,11,'Other','/not-mounted/other','published',1,NOW(),NOW());
        INSERT INTO website_pages(id,website_id,title,slug,is_published,created_at,updated_at) VALUES
        (31,20,'First','/',1,NOW(),NOW()),(32,20,'Second','/second',1,NOW(),NOW()),(33,20,'Protected','/not-exposed',1,NOW(),NOW()),
        (34,21,'Foreign','/foreign',1,NOW(),NOW());
        INSERT INTO website_statistics_pilot_days (service_id,customer_id,website_binding,reporting_zone,local_date,views,visitor_days,finalized_at_utc) VALUES
        (10,1,20,'UTC','2026-12-01',8,4,'2026-12-02 00:01:00'),(10,1,20,'UTC','2026-12-02',7,3,'2026-12-03 00:01:00');");
    $revision=$pdo->prepare('INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) VALUES(?,?,1,?,NOW())');
    $bind=$pdo->prepare('UPDATE website_pages SET published_revision_id=?,current_revision_id=? WHERE id=?');
    foreach ([31,32,33,34] as $page) {
        $schema=$page===33?'{"sections":[],"page_access":{"mode":"members","offer_id":1,"offer_revision":1,"visitor_copy":"PRIVATE"}}'
            :'{"sections":[{"type":"content"}]}';
        $revision->execute([$page+10,$page,$schema]);$bind->execute([$page+10,$page+10,$page]);
    }
    $period=new StatisticsPeriod(['period'=>'custom','start'=>'2026-12-01','end'=>'2026-12-02','timezone'=>'UTC'],new DateTimeImmutable('2026-12-10T14:00:00Z'));
    $totals=StatisticsSavedDays::report($pdo,10,1,20,$period,new DateTimeImmutable('2026-12-10T14:00:00Z'));
    test_assert_same(15,$totals['views']); test_assert_same(7,$totals['visitors']);
    $ranking=static fn():?array=>StatisticsSavedPages::ranking($outside,10,1,20,$period,$totals['daily']);
    $raw=json_encode([1,10,1,20,'UTC',[['2026-12-01',2,[[31,41,4],[32,42,2]]],['2026-12-02',1,[[31,41,2],[32,42,4]]]]],JSON_THROW_ON_ERROR);
    $importClock=new DateTimeImmutable('2026-12-10T14:00:00Z');
    // A page breakdown cannot make an unfinalized aggregate into evidence.
    foreach (['2026-12-02 23:59:59','2099-01-01 00:00:00'] as $invalid) {
        $outside->prepare("UPDATE website_statistics_pilot_days SET finalized_at_utc=? WHERE local_date='2026-12-02'")->execute([$invalid]);
        test_assert_throws(fn()=>StatisticsSavedPages::import($pdo,$raw,10,'UTC',null,$importClock),DomainException::class);
        test_assert_throws(fn()=>StatisticsSavedPages::import($pdo,$raw,10,'UTC',hash('sha256',$raw),$importClock),DomainException::class);
        test_assert_same(0,(int)$outside->query('SELECT COUNT(*) FROM website_statistics_pilot_page_days')->fetchColumn());
        test_assert_same(false,$pdo->inTransaction());
    }
    $outside->exec("UPDATE website_statistics_pilot_days SET finalized_at_utc='2026-12-03 00:01:00' WHERE local_date='2026-12-02'");
    echo "PASS: preview and apply refuse future or premature finalization and leave every page breakdown unchanged.\n";
    $preview=StatisticsSavedPages::import($pdo,$raw,10,'UTC');
    test_assert_same(2,$preview['new']);test_assert_same(null,$ranking());
    $bad=json_encode([1,10,1,20,'UTC',[['2026-12-01',2,[[31,41,6]]],['2026-12-02',0,[[33,43,7]]]]],JSON_THROW_ON_ERROR);
    test_assert_throws(fn()=>StatisticsSavedPages::import($pdo,$bad,10,'UTC',hash('sha256',$bad)),DomainException::class);
    test_assert_same(0,(int)$outside->query('SELECT COUNT(*) FROM website_statistics_pilot_page_days')->fetchColumn());
    StatisticsSavedPages::import($pdo,$raw,10,'UTC',$preview['batch_sha256']);
    test_assert_same([['page'=>31,'views'=>6],['page'=>32,'views'=>6]],$ranking());
    test_assert_same(2,StatisticsSavedPages::import($pdo,$raw,10,'UTC',$preview['batch_sha256'])['unchanged']);
    $outside->exec('UPDATE website_pages SET is_published=0 WHERE id=32');
    test_assert_same(null,$ranking());
    test_assert_same(15,StatisticsSavedDays::report($outside,10,1,20,$period,new DateTimeImmutable('2026-12-10T14:00:00Z'))['views']);
    echo "PASS: reviewed page ranking matches finalized totals, refuses private or stale pages, and leaves totals intact.\n";
} finally {
    $server->exec('DROP DATABASE `'.$db.'`');
}
