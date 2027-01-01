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
    $source = $dir . '/initial.json';
    file_put_contents($source, '{"pages":[{"title":"Imported fixture","slug":"/","content":"Synthetic body"}]}');
    test_assert_same(1, $app->imports()->queueSiteImport(1, 10, [
        'name'=>'draft.json', 'type'=>'application/json', 'error'=>UPLOAD_ERR_OK,
        'tmp_name'=>$source, 'size'=>filesize($source),
    ], null));
    $counts = static fn (): array => [
        (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn(),
        (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),
        (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='site_import_completed'")->fetchColumn(),
        (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE event_type='site_import.completed'")->fetchColumn(),
    ];
    $pdo->beginTransaction();
    try {
        test_assert_throws(static fn () => App\Services\BuilderImportTarget::verify($app, 10, 20, null),
            RuntimeException::class, App\Services\BuilderImportTarget::CHANGED);
        test_assert_same([0,0,0,0], $counts());
    } finally {
        $pdo->rollBack();
    }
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

    $pdo->exec('DROP TRIGGER slow_import_page');
    $version = static function () use ($pdo): string {
        $website = $pdo->query('SELECT * FROM websites WHERE id=20')->fetch();
        $website['pages'] = $pdo->query('SELECT * FROM website_pages WHERE website_id=20')->fetchAll();
        return App\Services\BuilderReplacementReview::version($website);
    };
    $queue = static function (string $title, string $approval) use ($app, $dir): int {
        $source = $dir . '/new.json';
        $data = json_encode(['pages'=>[['title'=>$title,'slug'=>'/','content'=>'Visitor copy for ' . $title]]], JSON_THROW_ON_ERROR);
        file_put_contents($source, $data);
        return $app->imports()->queueSiteImport(1, 10, [
            'name'=>'next.json', 'type'=>'application/json', 'error'=>UPLOAD_ERR_OK,
            'tmp_name'=>$source, 'size'=>strlen($data),
        ], null, $approval);
    };
    $apply = static function (int $id) use ($app): void {
        $app->imports()->handle(['payload'=>['import_job_id'=>$id]]);
    };
    $assertHeld = static function (int $id, string $reason) use ($apply, $version, $counts, $pdo): void {
        $before = [$version(), $counts()];
        test_assert_throws(static fn () => $apply($id), RuntimeException::class, $reason);
        test_assert_same($before, [$version(), $counts()]);
        $record = $pdo->query('SELECT status,last_error,report_json,storage_path FROM import_jobs WHERE id=' . $id)->fetch();
        test_assert_same('failed', $record['status']);
        test_assert_same($reason, $record['last_error']);
        test_assert_same(null, $record['report_json']);
        test_assert_true(is_file($record['storage_path']));
        test_assert_true(!$pdo->inTransaction());
    };
    $approval = $version();
    $missing = App\Services\BuilderImportTarget::REVIEW;
    $changed = App\Services\BuilderImportTarget::CHANGED;
    $published = App\Services\BuilderImportTarget::PUBLISHED;
    test_assert_throws(static fn () => $queue('Unconfirmed', ''), RuntimeException::class, $missing);
    test_assert_throws(static fn () => $queue('Stale', str_repeat('0', 64)), RuntimeException::class, $changed);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM import_jobs')->fetchColumn());
    test_assert_true(is_file($dir . '/new.json'));
    $reference = (new App\Services\BuilderContentExport($app))->download(1, 10);
    foreach (['json', 'zip'] as $format) {
        $source = $dir . '/original.' . $format;
        if ($format === 'zip') {
            $zip = new ZipArchive();
            test_assert_same(true, $zip->open($source, ZipArchive::CREATE | ZipArchive::EXCL));
            test_assert_true($zip->addFromString('good.json', '{"pages":[{"title":"New page","text":"Keep me out"}]}'));
            test_assert_true($zip->addFromString('copy.json', $reference));
            test_assert_true($zip->close());
        } else {
            file_put_contents($source, $reference);
        }
        $id = $app->imports()->queueSiteImport(1, 10, [
            'name'=>'renamed.' . $format, 'error'=>UPLOAD_ERR_OK, 'tmp_name'=>$source, 'size'=>filesize($source),
        ], null, $approval);
        $assertHeld($id, App\Services\BuilderImportFailureMessage::CONTENT_COPY);
    }
    echo "[PASS] Direct and zipped saved-content downloads preserve the previous revisions and event totals\n";
    $pending = $queue('Proposed hours', $approval);
    $pdo->exec("UPDATE website_pages SET title='Owner revised the hours' WHERE website_id=20");
    $assertHeld($pending, $changed);
    test_assert_throws(static fn () => $queue('Stale browser tab', $approval), RuntimeException::class, $changed);
    $unreviewed = $queue('Older queue entry', $version());
    $pdo->exec('UPDATE import_jobs SET parsed_summary_json=NULL WHERE id=' . $unreviewed);
    $assertHeld($unreviewed, $changed);
    $reassigned = $queue('Original account', $version());
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at)
        VALUES(2,'Other fixture','other@example.invalid',NOW(),NOW())");
    $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
    $assertHeld($reassigned, $changed);
    $pdo->exec('UPDATE services SET customer_id=1 WHERE id=10');
    echo "[PASS] Nonempty sites reject unreviewed pending jobs and ownership changes\n";
    $approved = $version();
    $first = $queue('Weekly opening hours', $approved);
    $second = $queue('Another pending upload', $approved);
    $apply($first);
    $apply($first);
    test_assert_same('Weekly opening hours', $pdo->query('SELECT title FROM website_pages WHERE website_id=20')->fetchColumn());
    $assertHeld($second, $changed);
    echo "[PASS] Missing confirmation, stale upload, post-queue edit and a competing import preserve the current draft\n";

    $later = $queue('Not approved for the new publication', $version());
    $app->builder()->publishWebsite(1, 10, null);
    $selected = (int) $pdo->query('SELECT published_revision_id FROM website_pages WHERE website_id=20')->fetchColumn();
    test_assert_true($selected > 0);
    $html = file_get_contents($dir . '/index.html');
    test_assert_true(is_string($html) && str_contains($html, 'Weekly opening hours'));
    $assertHeld($later, $published);
    test_assert_throws(static fn () => $queue('Later upload', $version()), RuntimeException::class, $published);
    test_assert_same($html, file_get_contents($dir . '/index.html'));
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions WHERE id=' . $selected)->fetchColumn());
    test_assert_same($selected, (int) $pdo->query('SELECT published_revision_id FROM website_pages WHERE website_id=20')->fetchColumn());
    echo "[PASS] Publication while a replacement waits preserves the selected page, revision and exact visitor HTML\n";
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
