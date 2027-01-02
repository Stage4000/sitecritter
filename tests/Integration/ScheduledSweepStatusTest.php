<?php

declare(strict_types=1);

use App\Services\ScheduledSweepStatus;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn) !== 0) {
    fwrite(STDERR, "Explicit disposable MariaDB configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$suffix = bin2hex(random_bytes(8));
$database = 'sitecritter_sweep_view_' . $suffix;
$reader = 'sweep_read_' . $suffix;
$readerPassword = bin2hex(random_bytes(24));
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false];
$server = new PDO($dsn,$user,$password,$options);
$server->exec('CREATE DATABASE ' . $database);
try {
    $pdo = new PDO($dsn . ';dbname=' . $database,$user,$password,$options);
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $indexed = $pdo->query("SHOW INDEX FROM jobs WHERE Key_name='idx_jobs_type_id'")->fetchAll(PDO::FETCH_ASSOC);
    test_assert_same(['type','id'],array_column($indexed,'Column_name'));
    $put = $pdo->prepare("INSERT INTO jobs(type,status,payload_json,available_at,created_at,updated_at)
        VALUES('backup.daily_sweep',?,?,?,NOW(),NOW())");
    $put->execute(['queued','{"trigger":"system-scheduler","hidden":"PRIVATE_FIXTURE"}','2026-12-07 09:30:00']);
    $expectedId = (int) $pdo->lastInsertId();
    $put->execute(['completed','{"trigger":"staff-manual"}','2026-12-07 09:30:00']);
    $put->execute(['running','{"trigger":"SYSTEM-SCHEDULER"}','2026-12-07 09:30:00']);
    $put->execute(['running','{"status":"historical unbound fixture"}','2026-12-07 09:30:00']);
    $quotedUser = $pdo->quote($reader);
    $account = $quotedUser . "@'%'";
    $server->exec('CREATE USER ' . $account . ' IDENTIFIED BY ' . $server->quote($readerPassword));
    try {
        $server->exec('GRANT SELECT ON ' . $database . '.jobs TO ' . $account);
        $read = new PDO($dsn . ';dbname=' . $database,$reader,$readerPassword,$options);
        $result = (new ScheduledSweepStatus())->recent($read,new DateTimeImmutable('2026-12-07T10:00:00Z'));
        $map = array_column($result,null,'label');
        test_assert_same($expectedId,$map['Daily backups']['id']);
        test_assert_same('Queued',$map['Daily backups']['status']);
        test_assert_true(str_contains((string) $map['Daily backups']['note'],'Eligible for at least 15 minutes'));
        test_assert_same('Not recorded',$map['DNS reconciliation']['status']);
        test_assert_true(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'PRIVATE_FIXTURE'));
        $pdo->exec("UPDATE jobs SET attempts=max_attempts WHERE id=" . $expectedId);
        $blocked = (new ScheduledSweepStatus())->recent($read);
        test_assert_same($expectedId, $blocked[0]['id']);
        test_assert_same('Queued', $blocked[0]['status']);
        test_assert_same(true, $blocked[0]['review']);
        test_assert_true(str_contains((string) $blocked[0]['note'], 'Attempt limit reached'));
        test_assert_true(!str_contains((string) $blocked[0]['note'], 'Eligible'));
        test_assert_same(0, (int) $read->query("SELECT COUNT(*) FROM jobs WHERE id=" . $expectedId
            . " AND status='queued' AND available_at <= NOW() AND attempts < max_attempts")->fetchColumn());
        test_assert_true(!str_contains(json_encode($blocked, JSON_THROW_ON_ERROR), 'PRIVATE_FIXTURE'));
        test_assert_throws(static fn () => $read->exec("UPDATE jobs SET status='failed'"),PDOException::class);
        echo "[PASS] Native read-only maintenance evidence ignores manual and malformed rows\n";
    } finally {
        $server->exec('DROP USER ' . $account);
    }
} finally {
    $server->exec('DROP DATABASE ' . $database);
}
