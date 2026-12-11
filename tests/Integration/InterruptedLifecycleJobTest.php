<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '') {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER'); $password = (string) getenv('MIGRATION_TEST_PASSWORD');
function interrupted_app(string $dsn, string $user, string $password): App\Application
{
    return new App\Application(['db' => ['dsn' => $dsn, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
}
if (($argv[1] ?? '') === '--worker') {
    $input = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $app = interrupted_app($input['dsn'], $user, $password);
    $app->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=1');
    try {
        $app->queue()->recoverInterrupted((int) $input['job'], (int) $input['attempt'], true);
        echo "RECOVERED\n";
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) !== 1205) { throw $error; }
        test_assert_same(false, $app->db()->pdo()->inTransaction());
        echo "LOCKED\n";
    }
    exit(0);
}
function interrupted_competitor(string $dsn, int $job, int $attempt): string
{
    $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    test_assert_true(is_resource($process));
    fwrite($pipes[0], json_encode(['dsn' => $dsn, 'job' => $job, 'attempt' => $attempt], JSON_THROW_ON_ERROR)); fclose($pipes[0]);
    stream_set_timeout($pipes[1], 10); stream_set_timeout($pipes[2], 10);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    $timedOut = stream_get_meta_data($pipes[1])['timed_out'];
    fclose($pipes[1]); fclose($pipes[2]);
    if ($timedOut) { proc_terminate($process); }
    test_assert_same(0, proc_close($process), 'Competing recovery failed: ' . $error);
    return trim($output);
}
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_interruption_test_' . bin2hex(random_bytes(6));
$server->exec('CREATE DATABASE `' . $database . '`');
try {
    $fixtureDsn = $dsn . ';dbname=' . $database;
    $app = interrupted_app($fixtureDsn, $user, $password); $pdo = $app->db()->pdo();
    $pdo->exec("CREATE TABLE services(id BIGINT UNSIGNED PRIMARY KEY,customer_id BIGINT UNSIGNED,service_type VARCHAR(40),status VARCHAR(40)) ENGINE=InnoDB;
        INSERT INTO services VALUES(1,1,'website_hosting','provisioning');
        CREATE TABLE jobs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,type VARCHAR(150),status VARCHAR(50),payload_json LONGTEXT,attempts INT,max_attempts INT,available_at DATETIME,reserved_at DATETIME,reserved_by VARCHAR(255),completed_at DATETIME,last_error TEXT,created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB;
        CREATE TABLE job_attempts(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,job_id BIGINT UNSIGNED,attempt_number INT,status VARCHAR(50),worker_name VARCHAR(255),payload_json LONGTEXT,error_message TEXT,started_at DATETIME,finished_at DATETIME) ENGINE=InnoDB;
        CREATE TABLE audit_logs(actor_user_id BIGINT NULL,action VARCHAR(80),entity_type VARCHAR(40),entity_id BIGINT,context_json LONGTEXT,created_at DATETIME) ENGINE=InnoDB");
    $id = $app->queue()->dispatch('service.provision', ['service_id' => 1, 'expected_customer_id' => 1]);
    $job = $app->queue()->claimNext('synthetic-stopped-worker'); test_assert_true(is_array($job));
    // A concurrent recovery must wait for the exact job result transaction.
    $pdo->beginTransaction();
    $pdo->query('SELECT id FROM jobs WHERE id=' . $id . ' FOR UPDATE')->fetchColumn();
    test_assert_same('LOCKED', interrupted_competitor($fixtureDsn, $id, (int) $job['attempt_id']));
    $pdo->rollBack();
    test_assert_same('running', $pdo->query('SELECT status FROM jobs')->fetchColumn());
    test_assert_same('queued', $app->queue()->recoverInterrupted($id, (int) $job['attempt_id'], true));
    test_assert_same(false, $app->queue()->complete($id, (int) $job['attempt_id']));
    test_assert_same(false, $app->queue()->fail($id, 'stale synthetic failure', false, (int) $job['attempt_id']));
    $next = $app->queue()->claimNext('synthetic-replacement-worker'); test_assert_true(is_array($next));
    test_assert_same(2, (int) $next['attempts']);
    test_assert_same(true, $app->queue()->complete($id, (int) $next['attempt_id']));
    test_assert_same(['interrupted','completed'], $pdo->query('SELECT status FROM job_attempts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    echo "[PASS] Concurrent recovery respects result lock, reclaims exact stopped attempt and fences stale results\n";

    $id = $app->queue()->dispatch('service.suspend', ['service_id' => 1, 'expected_customer_id' => 1]);
    $job = $app->queue()->claimNext('synthetic-stopped-worker'); test_assert_true(is_array($job));
    $new = $app->queue()->dispatch('service.reactivate', ['service_id' => 1, 'expected_customer_id' => 1]);
    test_assert_same('failed', $app->queue()->recoverInterrupted($id, (int) $job['attempt_id'], true));
    test_assert_same('queued', $pdo->query('SELECT status FROM jobs WHERE id=' . $new)->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT attempts FROM jobs WHERE id=' . $id)->fetchColumn());
    echo "[PASS] Superseded stopped intent closes without replay or budget reset\n";
    $oldQueue = $app->queue();
    $peer = interrupted_app($fixtureDsn, $user, $password);
    $newQueue = $peer->queue();

    // Model a newer producer and a rolled-back consumer, both using the claim fence.
    // Move the earlier lifecycle job out of the ready window without executing it.
    $pdo->exec("UPDATE jobs SET available_at='2099-12-31 00:00:00' WHERE id=" . $new);
    $publication = $newQueue->dispatch('dns.sync_zone', ['synthetic' => 'publication']);
    $following = $newQueue->dispatch('domain.verify_delegation', ['synthetic' => 'follow-up']);
    $attemptCount = (int) $pdo->query('SELECT COUNT(*) FROM job_attempts')->fetchColumn();
    $before = $pdo->query("SELECT * FROM jobs WHERE id IN ($publication, $following) ORDER BY id")->fetchAll();
    for ($retry = 0; $retry < 2; ++$retry) {
        try {
            $oldQueue->claimNext('synthetic-rollback-worker', ['domain.verify_delegation']);
            throw new LogicException('An incompatible worker must not reserve or skip the publication.');
        } catch (App\Services\UnsupportedWorkerJob $blocked) {
            test_assert_same($publication, $blocked->jobId());
        }
        test_assert_same(false, $pdo->inTransaction());
        test_assert_same($before, $pdo->query("SELECT * FROM jobs WHERE id IN ($publication, $following) ORDER BY id")->fetchAll());
        test_assert_same($attemptCount, (int) $pdo->query('SELECT COUNT(*) FROM job_attempts')->fetchColumn());
    }
    $publicationClaim = $newQueue->claimNext('synthetic-matching-worker', ['dns.sync_zone', 'domain.verify_delegation']);
    test_assert_same($publication, (int) $publicationClaim['id']);
    test_assert_same(1, $publicationClaim['attempts']);
    test_assert_same(true, $newQueue->complete($publication, (int) $publicationClaim['attempt_id']));
    $followingClaim = $oldQueue->claimNext('synthetic-rollback-worker', ['domain.verify_delegation']);
    test_assert_same($following, (int) $followingClaim['id']);
    test_assert_same(1, $followingClaim['attempts']);
    echo "[PASS] An incompatible worker preserves both jobs; a matching worker claims publication first\nPassed: 3; Failed: 0\n";
} finally {
    $server->exec('DROP DATABASE `' . $database . '`');
}
