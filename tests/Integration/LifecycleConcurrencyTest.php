<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/InterruptedRecoveryFixture.php';
require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Services\ServiceLifecycleTransaction;

// Reuse CI's explicit disposable-database opt-in, never application credentials.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '') {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');

if (($argv[1] ?? '') === '--worker') {
    $input = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $childApp = new Application(['db' => ['dsn' => $input['dsn'], 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
    $pdo = $childApp->db()->pdo();
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
    try {
        if (($input['action'] ?? '') === 'recover') {
            recover_fixture_attempt($childApp, (int) $input['job_id'], (int) $input['attempt_id'], true);
        } elseif ((int) $input['service_id'] === 1) {
            $childApp->serviceLifecycle()->queueProvisioning(1);
        } else { ServiceLifecycleTransaction::run($pdo, (int) $input['service_id'], static function () use ($pdo, $input): void {
            $query = $pdo->prepare("UPDATE services SET status='suspending' WHERE id=:id");
            $query->execute(['id' => $input['service_id']]);
        }); }
        echo "COMMITTED\n";
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) !== 1205) { throw $error; }
        test_assert_same(false, $pdo->inTransaction());
        echo "LOCKED\n";
    }
    exit(0);
}

function fence_worker(string $dsn, int $serviceId, ?App\Hosting\ClaimedJobAttempt $attempt = null): string
{
    $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    test_assert_true(is_resource($process), 'Cannot start synthetic competing process.');
    fwrite($pipes[0], json_encode(['dsn' => $dsn, 'service_id' => $serviceId, 'action' => $attempt === null ? 'queue' : 'recover', 'job_id' => $attempt?->jobId, 'attempt_id' => $attempt?->attemptId], JSON_THROW_ON_ERROR)); fclose($pipes[0]);
    stream_set_timeout($pipes[1], 10); stream_set_timeout($pipes[2], 10);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    $timedOut = stream_get_meta_data($pipes[1])['timed_out'];
    fclose($pipes[1]); fclose($pipes[2]);
    if ($timedOut) { proc_terminate($process); }
    test_assert_same(0, proc_close($process), 'Competing fixture failed: ' . $error);
    return trim($output);
}

$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_lifecycle_test_' . bin2hex(random_bytes(6));
$server->exec('CREATE DATABASE `' . $database . '`');
try {
    $fixtureDsn = $dsn . ';dbname=' . $database;
    $app = new Application(['db' => ['dsn' => $fixtureDsn, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
    $pdo = $app->db()->pdo();
    $pdo->exec("CREATE TABLE services(id INT PRIMARY KEY, customer_id INT, service_type VARCHAR(40), status VARCHAR(40),billing_status VARCHAR(40),updated_at DATETIME,parent_service_id INT NULL,parent_hold_service_id BIGINT UNSIGNED NULL,suspension_reason TEXT,suspended_at DATETIME) ENGINE=InnoDB;
        CREATE TABLE jobs(id INT AUTO_INCREMENT PRIMARY KEY,type VARCHAR(40),payload_json JSON,status VARCHAR(40),attempts INT,max_attempts INT,available_at DATETIME,created_at DATETIME,updated_at DATETIME,reserved_at DATETIME,reserved_by VARCHAR(80),completed_at DATETIME,last_error TEXT) ENGINE=InnoDB;
        CREATE TABLE job_attempts(id INT AUTO_INCREMENT PRIMARY KEY,job_id INT,attempt_number INT,status VARCHAR(40),worker_name VARCHAR(80),payload_json JSON,started_at DATETIME,finished_at DATETIME,error_message TEXT) ENGINE=InnoDB;
        CREATE TABLE events(message VARCHAR(80)) ENGINE=InnoDB;
        CREATE TABLE service_events(service_id INT,event_type VARCHAR(40),message TEXT,created_at DATETIME) ENGINE=InnoDB;
        CREATE TABLE notifications(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT,channel VARCHAR(40),event_type VARCHAR(80),subject TEXT,message TEXT,status VARCHAR(40),context_json JSON,created_at DATETIME) ENGINE=InnoDB;
        CREATE TABLE audit_logs(actor_user_id INT NULL,action VARCHAR(80),entity_type VARCHAR(40),entity_id INT,context_json JSON,created_at DATETIME) ENGINE=InnoDB;
        INSERT INTO services(id,customer_id,service_type,status,parent_service_id) VALUES(1,1,'website_hosting','queued',NULL),(2,2,'website_hosting','queued',NULL),(3,1,'email_service','active',1);
        INSERT INTO jobs(id,type,payload_json,status,attempts,max_attempts,available_at) VALUES(10,'service.provision','{\"service_id\":1,\"expected_customer_id\":1}','queued',0,5,NOW())");
    $original = ['id' => 1, 'customer_id' => 1, 'service_type' => 'website_hosting', 'status' => 'queued'];
    $runtime = $app->hostingRuntime();
    $claim = $app->queue()->claimNext('synthetic-publication-worker');
    $attempt = App\Hosting\ClaimedJobAttempt::fromJob($claim);
    test_assert_true($attempt instanceof App\Hosting\ClaimedJobAttempt);
    // Parent holds production publication boundary while real child processes contend.
    $runtime->publishResult($original, 'provision', 10, static function () use ($pdo, $fixtureDsn, $attempt): void {
        test_assert_same('LOCKED', fence_worker($fixtureDsn, 1, $attempt));
        test_assert_same('LOCKED', fence_worker($fixtureDsn, 1));
        test_assert_same('COMMITTED', fence_worker($fixtureDsn, 2));
        $pdo->exec("UPDATE services SET status='active' WHERE id=1; INSERT INTO events VALUES('active')");
    }, $attempt);
    test_assert_same('active', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
    test_assert_same('suspending', $pdo->query('SELECT status FROM services WHERE id=2')->fetchColumn());
    echo "[PASS] Same-service concurrent writer blocked; different tenant proceeds\n";

    $pdo->exec("UPDATE services SET status='suspending' WHERE id=1; INSERT INTO jobs(id,type,payload_json,status,attempts,max_attempts,available_at) VALUES(11,'service.suspend','{\"service_id\":1,\"expected_customer_id\":1}','queued',0,5,NOW())");
    $childClaim = $app->queue()->claimNext('synthetic-child-worker');
    $childAttempt = App\Hosting\ClaimedJobAttempt::fromJob($childClaim);
    $child = ['id' => 3, 'customer_id' => 1, 'service_type' => 'email_service', 'parent_service_id' => 1, 'status' => 'active', 'parent_hold_service_id' => null];
    test_assert_same(true, $runtime->publishChildResult($original, 'suspend', 11, $child, static function () use ($pdo, $fixtureDsn): void {
        test_assert_same('LOCKED', fence_worker($fixtureDsn, 3));
        $pdo->exec("UPDATE services SET status='suspended',parent_hold_service_id=1 WHERE id=3; INSERT INTO events VALUES('child suspended')");
    }, $childAttempt));
    $child['status'] = 'suspended'; $child['parent_hold_service_id'] = 1;
    test_assert_throws(static fn() => $runtime->publishChildResult($original, 'suspend', 11, $child, static function () use ($pdo): void {
        $pdo->exec("UPDATE services SET parent_hold_service_id=NULL WHERE id=3; INSERT INTO events VALUES('partial child')");
        throw new RuntimeException('Synthetic child publication failure');
    }, $childAttempt), RuntimeException::class, 'Synthetic child');
    test_assert_same(1, (int) $pdo->query('SELECT parent_hold_service_id FROM services WHERE id=3')->fetchColumn());
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
    echo "[PASS] Child row excludes competing writer and rolls back partial provenance publication\n";

    // The next request uses the same lock, then older publication is rejected.
    $newJob = $app->serviceLifecycle()->queueProvisioning(1);
    test_assert_true($newJob > 10);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn());
    $called = false;
    test_assert_throws(static function () use ($runtime, $original, $attempt, &$called): void {
        $runtime->publishResult($original, 'provision', 10, static function () use (&$called): void { $called = true; }, $attempt);
    }, App\Hosting\HostingIntentChanged::class);
    test_assert_same(false, $called);
    test_assert_same('queued', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
    echo "[PASS] New committed intent rejects stale publication without writes\n";

    // queueProvisioning enqueues its notification first; acknowledge only the synthetic job, without delivery.
    $notificationClaim = $app->queue()->claimNext('synthetic-notification-worker');
    test_assert_true(is_array($notificationClaim));
    test_assert_same('notification.deliver', $notificationClaim['type']);
    test_assert_same(true, $app->queue()->complete((int) $notificationClaim['id'], (int) $notificationClaim['attempt_id']));
    $newClaim = $app->queue()->claimNext('synthetic-new-worker');
    test_assert_true(is_array($newClaim));
    test_assert_same($newJob, (int) $newClaim['id']);
    $newAttempt = App\Hosting\ClaimedJobAttempt::fromJob($newClaim);
    test_assert_throws(static fn() => $runtime->publishResult($original, 'provision', $newJob, static function () use ($pdo): void {
        $pdo->exec("UPDATE services SET status='suspended' WHERE id=1; INSERT INTO events VALUES('suspended')");
        throw new RuntimeException('Synthetic database publication failure');
    }, $newAttempt), RuntimeException::class, 'Synthetic');
    test_assert_same('queued', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
    test_assert_same(false, $pdo->inTransaction());
    test_assert_same('queued', recover_fixture_attempt($app, $newJob, $newAttempt->attemptId, true));
    $replacement = $app->queue()->claimNext('synthetic-replacement-worker');
    test_assert_true(is_array($replacement));
    test_assert_same($newJob, (int) $replacement['id']);
    test_assert_true((int) $replacement['attempt_id'] !== $newAttempt->attemptId);
    $called = false;
    test_assert_throws(static function () use ($runtime, $original, $newJob, $newAttempt, &$called): void {
        $runtime->publishResult($original, 'provision', $newJob,
            static function () use (&$called): void { $called = true; }, $newAttempt);
    }, App\Hosting\HostingIntentChanged::class);
    test_assert_same(false, $called);
    test_assert_same(false, $pdo->inTransaction());
    echo "[PASS] Partial publication rolls back; recovered attempt rejects stale publication\nPassed: 4; Failed: 0\n";
} finally {
    $server->exec('DROP DATABASE `' . $database . '`');
}
