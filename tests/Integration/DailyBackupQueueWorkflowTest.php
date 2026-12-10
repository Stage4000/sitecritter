<?php
declare(strict_types=1);

use App\Application;

require dirname(__DIR__) . '/bootstrap.php';
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$child = $argv[1] ?? null;
if ($child !== null && preg_match('/^sitecritter_daily_backup_test_[a-f0-9]{16}$/D', $child) !== 1) {
    throw new RuntimeException('Invalid disposable child database.');
}
$database = $child ?? ('sitecritter_daily_backup_test_' . bin2hex(random_bytes(8)));
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$app = new Application(['db' => ['dsn'=>$dsn . ';dbname=' . $database, 'user'=>$user, 'pass'=>$password, 'options'=>$options]]);
if ($child !== null) {
    echo "READY\n";
    fflush(STDOUT);
    $app->backups()->handleDailySweep([]);
    echo "DONE\n";
    exit(0);
}
$server = new PDO($dsn, $user, $password, $options);
$server->exec('CREATE DATABASE ' . $database);
$workers = [];
try {
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Fixture','fixture@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Fixture',0,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (10,1,1,'Fixture','website_hosting','active','paid',NOW(),NOW()),
        (11,1,1,'Suspended','website_hosting','suspended','paid',NOW(),NOW());");
    $counts = static fn (): array => [
        (int) $pdo->query("SELECT COUNT(*) FROM backups WHERE backup_type='daily'")->fetchColumn(),
        (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='backup.create'")->fetchColumn(),
    ];
    $pdo->exec("CREATE TRIGGER reject_daily_job BEFORE INSERT ON jobs FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic daily queue fault'");
    test_assert_throws(fn () => $app->backups()->handleDailySweep([]), RuntimeException::class);
    test_assert_same([0,0], $counts());
    $pdo->exec('DROP TRIGGER reject_daily_job');
    echo "[PASS] MariaDB daily queue fault leaves no orphan backup receipt\n";
    $pdo->exec('CREATE TRIGGER slow_daily_request BEFORE INSERT ON backups FOR EACH ROW DO SLEEP(1)');
    for ($i = 0; $i < 3; ++$i) {
        $process = proc_open([PHP_BINARY,__FILE__,$database], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        test_assert_true(is_resource($process));
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 12);
        stream_set_timeout($pipes[2], 12);
        $workers[$i] = [$process,$pipes];
        test_assert_same("READY\n", fgets($pipes[1]));
    }
    foreach ($workers as $index => [$process,$pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        unset($workers[$index]);
        test_assert_same(0, $exit, (string) $stderr);
        test_assert_same("DONE\n", $stdout);
    }
    $pdo->exec('DROP TRIGGER slow_daily_request');
    test_assert_same([1,1], $counts());
    $daily = (int) $pdo->query("SELECT id FROM backups WHERE service_id=10 AND backup_type='daily'")->fetchColumn();
    test_assert_true($daily > 0);
    $payload = $pdo->query("SELECT payload_json FROM jobs WHERE type='backup.create'")->fetchColumn();
    test_assert_same(['service_id'=>10,'backup_id'=>$daily], json_decode($payload,true));
    test_assert_same(0,(int) $pdo->query('SELECT COUNT(*) FROM backups WHERE service_id=11')->fetchColumn());
    echo "[PASS] Three overlapping sweeps save one exact job and skip suspended sites\n";

    // A retry can cross midnight with its receipt marked failed by the previous attempt.
    $pdo->exec("UPDATE backups SET status='failed', created_at=DATE_SUB(NOW(),INTERVAL 1 DAY) WHERE id=" . $daily);
    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(),INTERVAL 1 MINUTE) WHERE type='backup.create'");
    $app->backups()->handleDailySweep([]);
    test_assert_same([1,1], $counts());
    $pdo->exec("UPDATE jobs SET status='running' WHERE type='backup.create'");
    $app->backups()->handleDailySweep([]);
    test_assert_same([1,1], $counts());
    $pdo->exec("UPDATE jobs SET status='completed' WHERE type='backup.create'");
    $pdo->exec("UPDATE backups SET status='completed', completed_at=NOW() WHERE id=" . $daily);
    $app->backups()->handleDailySweep([]);
    test_assert_same([1,1], $counts());
    echo "[PASS] Cross-midnight retries and completed-today recovery points block a second daily job\n";

    $pdo->exec("UPDATE backups SET status='queued', completed_at=NULL, created_at=NOW() WHERE id=" . $daily);
    $pdo->exec("UPDATE jobs SET status='failed' WHERE type='backup.create'");
    $app->backups()->handleDailySweep([]);
    test_assert_same([2,2], $counts());
    echo "[PASS] Terminal work with a stale receipt can be replaced without a false pending state\n";
} finally {
    foreach ($workers as [$process,$pipes]) {
        proc_terminate($process);
        fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
    }
    $server->exec('DROP DATABASE ' . $database);
}
