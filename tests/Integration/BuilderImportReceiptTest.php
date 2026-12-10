<?php

declare(strict_types=1);

use App\Application;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn) !== 0) {
    fwrite(STDERR, "Explicit disposable MariaDB configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$child = $argv[1] ?? null;
$database = $child ?? ('sitecritter_import_test_' . bin2hex(random_bytes(8)));
if (preg_match('/\Asitecritter_import_test_[a-f0-9]{16}\z/D', $database) !== 1) {
    throw new RuntimeException('Invalid disposable import fixture database.');
}
$dir = sys_get_temp_dir() . '/sc-import-db-' . substr($database,-16);
$base = ['paths'=>['imports'=>$dir . '/imports'],'db'=>['dsn'=>$dsn . ';dbname=' . $database,'user'=>$user,'pass'=>$password,'options'=>$options]];
$job = ['payload'=>['import_job_id'=>1]];
if ($child !== null) {
    (new Application($base))->imports()->handle($job);
    exit(0);
}
mkdir($dir . '/imports/service-10', 0700, true);
$server = new PDO($dsn, $user, $password, $options);
$server->exec('CREATE DATABASE ' . $database);
$children = [];
try {
    $app = new Application($base);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Fixture','fixture@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Fixture',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
            VALUES(10,1,1,'Fixture','website_hosting','active','paid',NOW(),NOW());");
    $pdo->prepare("INSERT INTO websites(id,service_id,name,site_path,builder_enrolled,created_at,updated_at)
        VALUES(20,10,'Fixture',?,1,NOW(),NOW())")->execute([$dir]);
    $source = $dir . '/imports/service-10/20261209230000-0123abcd.json';
    file_put_contents($source, '{"pages":[{"title":"Imported fixture","slug":"/","content":"Synthetic body"}]}');
    $pdo->prepare("INSERT INTO import_jobs(id,service_id,website_id,original_filename,storage_path,created_at,updated_at)
        VALUES(1,10,20,'draft.json',?,NOW(),NOW())")->execute([$source]);
    $counts = static fn (): array => [
        (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn(),
        (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),
        (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='site_import_completed'")->fetchColumn(),
        (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE event_type='site_import.completed'")->fetchColumn(),
    ];
    $pdo->exec("CREATE TRIGGER reject_import_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action='site_import.completed' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic late import failure';
        END IF; END");
    test_assert_throws(static fn () => $app->imports()->handle($job), PDOException::class, 'Synthetic late import failure');
    test_assert_same([0,0,0,0], $counts());
    test_assert_same('failed', $pdo->query('SELECT status FROM import_jobs WHERE id=1')->fetchColumn());
    test_assert_same(null, $pdo->query('SELECT report_json FROM import_jobs WHERE id=1')->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_import_audit');
    echo "[PASS] Late native failure rolls back draft, report, event and queued mail\n";

    $pdo->exec('CREATE TRIGGER slow_import_page BEFORE INSERT ON website_pages FOR EACH ROW DO SLEEP(0.8)');
    for ($i=0; $i<3; $i++) {
        $process = proc_open([PHP_BINARY,__FILE__,$database], [0=>['file','/dev/null','r'],1=>['file',$dir . "/child-$i",'a'],2=>['file',$dir . "/child-$i",'a']], $pipes);
        test_assert_true(is_resource($process));
        $children[$i] = $process;
    }
    foreach ($children as $i=>$process) {
        $exit = proc_close($process);
        unset($children[$i]);
        test_assert_same(0,$exit,(string) file_get_contents($dir . "/child-$i"));
    }
    test_assert_same([1,1,1,1], $counts());
    $receipt = $pdo->query('SELECT status,completed_at,report_json FROM import_jobs WHERE id=1')->fetch();
    test_assert_same('completed', $receipt['status']);
    $pdo->exec("UPDATE website_pages SET title='Owner edit after original save' WHERE website_id=20");
    $app->imports()->handle($job);
    test_assert_same($receipt, $pdo->query('SELECT status,completed_at,report_json FROM import_jobs WHERE id=1')->fetch());
    test_assert_same('Owner edit after original save', $pdo->query('SELECT title FROM website_pages WHERE website_id=20')->fetchColumn());
    test_assert_same([1,1,1,1], $counts());
    echo "[PASS] Three overlapping retries finalize one receipt; replay preserves later owner edits\n";
} finally {
    foreach ($children as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    $server->exec('DROP DATABASE ' . $database);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($dir);
}
