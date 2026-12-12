<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use App\Services\StatisticsPeriod;
use App\Services\StatisticsRetentionPreview;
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
$readerUser='stats_reader_'.bin2hex(random_bytes(6));
$readerPassword=bin2hex(random_bytes(18));
$readerAccount="'".$readerUser."'@'%'";
$readerCreated=false;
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
    // Use enough ordinary published content to distinguish an unbuffered
    // MariaDB result from merely calling fetch() on a buffered result.
    $pageInsert=$pdo->prepare("INSERT INTO website_pages(id,website_id,title,slug,is_published,created_at,updated_at)
        VALUES(?,20,'Synthetic page',?,1,NOW(),NOW())");
    $pins=[];
    $large=json_encode(['sections'=>[['type'=>'content','body'=>str_repeat('x',256*1024)]]],JSON_THROW_ON_ERROR);
    for ($page=100; $page<100+\App\Services\StatisticsPublicPageInventory::MAX_PAGES; ++$page) {
        $pageInsert->execute([$page,'/synthetic-'.$page]);
        $revision->execute([$page+200,$page,$large]);
        $bind->execute([$page+200,$page+200,$page]);
        $pins[$page]=$page+200;
    }
    unset($large);
    memory_reset_peak_usage();
    $before=memory_get_usage();
    test_assert_same($pins,\App\Services\StatisticsPublicPageInventory::eligible($outside,10,1,20,$pins));
    test_assert_true(memory_get_peak_usage()-$before<12*1024*1024,'MariaDB must not buffer the 25 MiB page inventory.');
    $modern='Pdo\Mysql::ATTR_USE_BUFFERED_QUERY';
    $attribute=constant(defined($modern) ? $modern : 'PDO::MYSQL_ATTR_USE_BUFFERED_QUERY');
    test_assert_true(is_int($attribute) && (bool)$outside->getAttribute($attribute));
    $outside->setAttribute($attribute,false);
    test_assert_same([100=>300],\App\Services\StatisticsPublicPageInventory::eligible($outside,10,1,20,[100=>300]));
    test_assert_same(false,(bool)$outside->getAttribute($attribute));
    $outside->setAttribute($attribute,true);
    $period=new StatisticsPeriod(['period'=>'custom','start'=>'2026-12-01','end'=>'2026-12-02','timezone'=>'UTC'],new DateTimeImmutable('2026-12-10T14:00:00Z'));
    $totals=StatisticsSavedDays::report($pdo,10,1,20,$period,new DateTimeImmutable('2026-12-10T14:00:00Z'));
    test_assert_same(15,$totals['views']); test_assert_same(7,$totals['visitors']);
    $ranking=static fn():?array=>StatisticsSavedPages::breakdown($outside,10,1,20,$period,$totals['daily']);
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
    // CI uses native prepared statements on a separate account with no
    // ability to write, not just a read-only transaction on the root account.
    $server->exec('CREATE USER '.$readerAccount.' IDENTIFIED BY '.$server->quote($readerPassword));
    $readerCreated=true;
    $server->exec('GRANT SELECT ON `'.$db.'`.* TO '.$readerAccount);
    $reader=new PDO($dsn.';dbname='.$db,$readerUser,$readerPassword,$opts);
    $preview=StatisticsSavedPages::import($reader,$raw,10,'UTC',null,$importClock);
    test_assert_same(2,$preview['new']);
    test_assert_same(hash('sha256',$raw),$preview['batch_sha256']);
    test_assert_same(null,$ranking());
    test_assert_throws(fn()=>StatisticsSavedPages::import($reader,$raw,10,'UTC',$preview['batch_sha256'],$importClock),PDOException::class);
    test_assert_same(false,$reader->inTransaction());
    test_assert_same(0,(int)$outside->query('SELECT COUNT(*) FROM website_statistics_pilot_page_days')->fetchColumn());
    echo "PASS: native MariaDB preview works with SELECT only, and that account cannot apply.\n";
    // Socket fixtures exercise the standalone CLI too; hosted CI also tests
    // the identical service on its disposable TCP-connected MariaDB instance.
    if (preg_match('~^mysql:unix_socket=(/[a-zA-Z0-9_./-]+);charset=utf8mb4$~D',$dsn,$socket)===1) {
        $cli=[PHP_BINARY,dirname(__DIR__,2).'/bin/statistics-page-import.php','--preview'];
        $env=[
            'SITECRITTER_PRIVATE_STATISTICS_PAGE_IMPORT'=>'1',
            'SITECRITTER_PILOT_STATISTICS_DSN'=>'mysql:unix_socket='.$socket[1].';dbname='.$db.';charset=utf8mb4',
            'SITECRITTER_PILOT_STATISTICS_DB_USER'=>$readerUser,
            'SITECRITTER_PILOT_STATISTICS_DB_PASSWORD'=>$readerPassword,
            'STATISTICS_PILOT_SERVICE'=>'10',
            'STATISTICS_PILOT_TIMEZONE'=>'UTC',
        ];
        $process=proc_open($cli,[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,$env);
        test_assert_true(is_resource($process));
        fwrite($pipes[0],$raw);fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
        test_assert_same('', $stderr);
        test_assert_same(0,proc_close($process));
        test_assert_same(['mode'=>'preview']+$preview,json_decode((string)$stdout,true,8,JSON_THROW_ON_ERROR));
        test_assert_same(0,(int)$outside->query('SELECT COUNT(*) FROM website_statistics_pilot_page_days')->fetchColumn());
        echo "PASS: the standalone CLI previews the exact batch through a SELECT-only socket account.\n";
    }
    $bad=json_encode([1,10,1,20,'UTC',[['2026-12-01',2,[[31,41,6]]],['2026-12-02',0,[[33,43,7]]]]],JSON_THROW_ON_ERROR);
    test_assert_throws(fn()=>StatisticsSavedPages::import($pdo,$bad,10,'UTC',hash('sha256',$bad)),DomainException::class);
    test_assert_same(0,(int)$outside->query('SELECT COUNT(*) FROM website_statistics_pilot_page_days')->fetchColumn());
    StatisticsSavedPages::import($pdo,$raw,10,'UTC',$preview['batch_sha256']);
    test_assert_same(['pages'=>[['page'=>31,'views'=>6],['page'=>32,'views'=>6]],'listedViews'=>12,
        'otherPublicViews'=>0,'unassignedViews'=>3],$ranking());
    test_assert_same(2,StatisticsSavedPages::import($pdo,$raw,10,'UTC',$preview['batch_sha256'])['unchanged']);
    $outside->exec('UPDATE website_pages SET is_published=0 WHERE id=32');
    test_assert_same(null,$ranking());
    test_assert_same(15,StatisticsSavedDays::report($outside,10,1,20,$period,new DateTimeImmutable('2026-12-10T14:00:00Z'))['views']);
    $outside->exec('SET SESSION TRANSACTION READ ONLY');
    $retentionDate=new DateTimeImmutable('2026-12-10T14:00:00Z');
    $dailyOnly=StatisticsRetentionPreview::inspect($outside,10,1,20,'UTC','2026-12-02',$retentionDate);
    test_assert_true(!array_key_exists('page_breakdown',$dailyOnly));
    $detail=StatisticsRetentionPreview::inspect($outside,10,1,20,'UTC','2026-12-02',$retentionDate,true);
    test_assert_same(['eligible_days'=>1,'days_at_or_after_cutoff'=>1],$detail['page_breakdown']);
    test_assert_same($dailyOnly,array_diff_key($detail,['page_breakdown'=>true]));
    test_assert_same(2,(int)$outside->query('SELECT COUNT(*) FROM website_statistics_pilot_page_days')->fetchColumn());
    test_assert_throws(fn()=>StatisticsRetentionPreview::inspect($outside,10,2,20,'UTC','2026-12-02',$retentionDate,true),DomainException::class);
    echo "PASS: reviewed page ranking matches finalized totals, refuses private or stale pages, and leaves totals intact.\n";
    // The next check creates a temporary shadow table; end the read-only
    // preview session before performing that deliberate fixture write.
    $outside->exec('SET SESSION TRANSACTION READ WRITE');
    // The normal schema prevents duplicates. Shadow it only in this disposable
    // connection to test a restored database missing its uniqueness constraint.
    $outside->exec("CREATE TEMPORARY TABLE websites (id BIGINT PRIMARY KEY,service_id BIGINT);
        INSERT INTO websites VALUES (20,10),(22,10)");
    test_assert_same('noSavedDays',StatisticsSavedDays::report($outside,10,1,20,$period,
        new DateTimeImmutable('2026-12-10T14:00:00Z'))['state']);
    $outside->exec('DROP TEMPORARY TABLE websites');
    test_assert_same(15,StatisticsSavedDays::report($outside,10,1,20,$period,
        new DateTimeImmutable('2026-12-10T14:00:00Z'))['views']);
    echo "PASS: ambiguous restored website binding suppresses saved totals until an exact binding returns.\n";

} finally {
    if ($readerCreated) { $server->exec('DROP USER '.$readerAccount); }
    $server->exec('DROP DATABASE `'.$db.'`');
}
