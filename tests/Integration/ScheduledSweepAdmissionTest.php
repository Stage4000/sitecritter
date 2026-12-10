<?php

declare(strict_types=1);

use App\Application;
use App\Services\ScheduledSweepAdmission;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn) !== 0) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$database = 'sitecritter_scheduler_test_' . bin2hex(random_bytes(8));
$server = new PDO($dsn, $user, $password, $options);
$server->exec('CREATE DATABASE ' . $database);

try {
    $db = ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password, 'options' => $options];
    $app = new Application(['db' => $db]);
    $second = new Application(['db' => $db]);
    $pdo = $app->db()->pdo();
    $other = $second->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $admission = new ScheduledSweepAdmission($app);
    $competing = new ScheduledSweepAdmission($second);
    $lock = 'sc:sweeps:' . substr(hash('sha256', $database), 0, 48);
    $claim = $other->prepare('SELECT GET_LOCK(?, 0)');
    $claim->execute([$lock]);
    test_assert_same(1, (int) $claim->fetchColumn());
    test_assert_same(null, $admission->queueMissing());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $release = $other->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lock]);
    test_assert_same(1, (int) $release->fetchColumn());
    echo "[PASS] Overlapping scheduler cannot enter the same queue admission window\n";

    $pdo->exec("CREATE TRIGGER reject_one_schedule_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN
            IF JSON_UNQUOTE(JSON_EXTRACT(NEW.context_json, '$.type')) = 'domain.delegation_sweep' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic scheduler audit fault';
            END IF;
        END");
    test_assert_throws(static fn () => $admission->queueMissing(), PDOException::class, 'Synthetic scheduler audit fault');
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_one_schedule_audit');
    echo "[PASS] Failed audit rolls back the entire batch, including earlier sweep jobs\n";

    $queued = $competing->queueMissing();
    test_assert_true(is_array($queued));
    test_assert_same(8, count($queued));
    test_assert_same(8, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='job.queued'")->fetchColumn());
    $pdo->exec("UPDATE jobs SET status='running' WHERE type='billing.renewal_sweep'");
    test_assert_same([], $admission->queueMissing());
    test_assert_same(8, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $pdo->exec("UPDATE jobs SET status='completed' WHERE type='billing.renewal_sweep'");
    $next = $admission->queueMissing();
    test_assert_true(is_array($next));
    test_assert_same(['billing.renewal_sweep'], array_column($next, 'type'));
    echo "[PASS] The next scheduler admits only completed or missing sweep types\n";
} finally {
    $server->exec('DROP DATABASE ' . $database);
}
