<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/InterruptedRecoveryFixture.php';

function interrupted_job_fixture(callable $test): void
{
    $app = new App\Application(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
    $pdo = $app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn() => date('Y-m-d H:i:s'));
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT);
        INSERT INTO services VALUES(1,1,'website_hosting','provisioning'),(2,2,'website_hosting','queued');
        CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INTEGER,max_attempts INTEGER,available_at TEXT,reserved_at TEXT,reserved_by TEXT,completed_at TEXT,last_error TEXT,created_at TEXT,updated_at TEXT);
        CREATE TABLE job_attempts(id INTEGER PRIMARY KEY,job_id INTEGER,attempt_number INTEGER,status TEXT,worker_name TEXT,payload_json TEXT,error_message TEXT,started_at TEXT,finished_at TEXT);
        CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT)");
    $test($app, $pdo);
}

function interrupted_claim(App\Application $app, array $payload = ['service_id' => 1, 'expected_customer_id' => 1]): array
{
    $app->queue()->dispatch('service.provision', $payload);
    $job = $app->queue()->claimNext('synthetic-stopped-worker');
    test_assert_true(is_array($job));
    return $job;
}

$tests = [
    'Interrupted newest lifecycle attempt requeues with preserved budget and fences stale results' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            test_assert_same('queued', recover_fixture_attempt($app, (int) $job['id'], (int) $job['attempt_id'], true));
            test_assert_same(1, (int) $pdo->query('SELECT attempts FROM jobs')->fetchColumn());
            test_assert_same('interrupted', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
            test_assert_same(false, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
            test_assert_same(false, $app->queue()->fail((int) $job['id'], 'stale failure', false, (int) $job['attempt_id']));
            $next = $app->queue()->claimNext('synthetic-replacement-worker');
            test_assert_true(is_array($next));
            test_assert_same(2, (int) $next['attempts']);
            test_assert_same(false, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
            test_assert_same(false, $app->queue()->fail((int) $job['id'], 'stale failure', true, (int) $job['attempt_id']));
            test_assert_same(true, $app->queue()->complete((int) $next['id'], (int) $next['attempt_id']));
            test_assert_same('completed', $pdo->query('SELECT status FROM jobs')->fetchColumn());
            test_assert_same(['interrupted', 'completed'], $pdo->query('SELECT status FROM job_attempts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        });
    },
    'Interrupted recovery requires explicit quiescence and leaves uncertain job unchanged' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            $before = $pdo->query('SELECT * FROM jobs')->fetchAll();
            test_assert_throws(static fn() => recover_fixture_attempt($app, (int) $job['id'], (int) $job['attempt_id'], false), RuntimeException::class);
            test_assert_same($before, $pdo->query('SELECT * FROM jobs')->fetchAll());
        });
    },
    'Interrupted recovery refuses legacy unbound intent and tenant rebinding' => static function (): void {
        foreach ([false, true] as $rebind) {
            interrupted_job_fixture(static function ($app, $pdo) use ($rebind): void {
                $job = interrupted_claim($app, $rebind ? ['service_id' => 1, 'expected_customer_id' => 1] : ['service_id' => 1]);
                if ($rebind) { $pdo->exec('UPDATE services SET customer_id=2 WHERE id=1'); }
                $before = $pdo->query('SELECT * FROM jobs')->fetchAll();
                test_assert_throws(static fn() => recover_fixture_attempt($app, (int) $job['id'], (int) $job['attempt_id'], true), RuntimeException::class);
                test_assert_same($before, $pdo->query('SELECT * FROM jobs')->fetchAll());
                test_assert_same('running', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
            });
        }
    },
    'Interrupted superseded intent closes without replay or touching newest request' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            $new = $app->queue()->dispatch('service.suspend', ['service_id' => 1, 'expected_customer_id' => 1]);
            test_assert_same('failed', recover_fixture_attempt($app, (int) $job['id'], (int) $job['attempt_id'], true));
            test_assert_same('failed', $pdo->query('SELECT status FROM jobs WHERE id=' . (int) $job['id'])->fetchColumn());
            test_assert_same('queued', $pdo->query('SELECT status FROM jobs WHERE id=' . $new)->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT attempts FROM jobs WHERE id=' . (int) $job['id'])->fetchColumn());
        });
    },
    'Interrupted exhausted attempt is closed without resetting retry budget' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            $pdo->exec('UPDATE jobs SET max_attempts=1');
            test_assert_same('failed', recover_fixture_attempt($app, (int) $job['id'], (int) $job['attempt_id'], true));
            test_assert_same('failed', $pdo->query('SELECT status FROM jobs')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT attempts FROM jobs')->fetchColumn());
            test_assert_same(null, $app->queue()->claimNext('synthetic-worker'));
        });
    },
    'Interrupted attempt cannot be repointed to another tenant payload' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            $query = $pdo->prepare('UPDATE jobs SET payload_json=:payload WHERE id=:id');
            $query->execute(['payload' => json_encode(['service_id' => 2, 'expected_customer_id' => 2], JSON_THROW_ON_ERROR), 'id' => $job['id']]);
            test_assert_throws(static fn() => recover_fixture_attempt($app, (int) $job['id'], (int) $job['attempt_id'], true), RuntimeException::class);
            test_assert_same(false, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
            test_assert_same(false, $app->queue()->fail((int) $job['id'], 'stale payload', false, (int) $job['attempt_id']));
            test_assert_same('running', $pdo->query('SELECT status FROM jobs')->fetchColumn());
            test_assert_same('running', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
        });
    },
    'Recovery audit failure rolls back job and interrupted attempt together' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            $pdo->exec("CREATE TRIGGER fixture_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'Synthetic audit failure'); END");
            test_assert_throws(static fn() => recover_fixture_attempt($app, (int) $job['id'], (int) $job['attempt_id'], true), RuntimeException::class);
            test_assert_same('running', $pdo->query('SELECT status FROM jobs')->fetchColumn());
            test_assert_same('running', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
            test_assert_same(false, $pdo->inTransaction());
        });
    },
    'Recovery rejects another jobs attempt without changing either job' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            $other = interrupted_claim($app, ['service_id' => 2, 'expected_customer_id' => 2]);
            test_assert_throws(static fn() => recover_fixture_attempt($app, (int) $job['id'], (int) $other['attempt_id'], true), RuntimeException::class);
            test_assert_same(['running','running'], $pdo->query('SELECT status FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        });
    },
    'Attempt result without exact ownership cannot complete or fail a running job' => static function (): void {
        interrupted_job_fixture(static function ($app, $pdo): void {
            $job = interrupted_claim($app);
            test_assert_same(false, $app->queue()->complete((int) $job['id']));
            test_assert_same(false, $app->queue()->fail((int) $job['id'], 'no ownership', false));
            test_assert_same(false, $app->queue()->complete((int) $job['id'], 999));
            test_assert_same('running', $pdo->query('SELECT status FROM jobs')->fetchColumn());
        });
    },
];
require_once dirname(__DIR__) . '/Support/HostingRuntimeFixture.php';
$tests['Recovered partial reactivation converges synthetic runtime and child mail through actual handlers'] = static function (): void {
    $root = str_replace('\\', '/', sys_get_temp_dir()) . '/sitecritter-replay-' . bin2hex(random_bytes(6));
    mkdir($root . '/service-1/public', 0700, true);
    try {
        $app = new Tests\Support\HostingRuntimeApplication($root); $pdo = $app->db()->pdo();
        test_assert_throws(static fn() => $app->provisioning()->handle($app->claimedJob(10, ['service_id' => 1, 'expected_customer_id' => 2])), App\Hosting\HostingIntentChanged::class);
        test_assert_same([], $app->backend->calls);
        $app->provisioning()->handle($app->claimedJob(10, ['service_id' => 1]));
        $pdo->exec("UPDATE jobs SET status='completed'");
        $hold = $app->operations()->queueSuspend(1, 'Synthetic parent hold', null);
        $app->operations()->handleSuspend($app->claimedJob($hold, ['service_id' => 1]));
        $pdo->exec("UPDATE jobs SET status='completed'");
        $id = $app->operations()->queueReactivate(1, null);
        $calls = $app->backend->calls;
        test_assert_throws(static fn() => $app->operations()->handleReactivate($app->claimedJob($id, ['service_id' => 1, 'expected_customer_id' => 2])), App\Hosting\HostingIntentChanged::class);
        test_assert_same($calls, $app->backend->calls);
        // The malformed-payload check above already claimed this queued job.
        $job = $app->claimedJob($id); test_assert_true(is_array($job));
        $service = $app->services()->forAdmin(1); test_assert_true(is_array($service));
        // Simulate death after confirmed external effects but before DB publication.
        $target = $app->hostingRuntime()->preflight($service, 'reactivate');
        $app->hostingRuntime()->reconcile($target, 'reactivate', $id, \App\Hosting\ClaimedJobAttempt::fromJob($job));
        $app->mail->applyServiceHold(1, false); $app->mail->applyServiceHold(3, false);
        test_assert_same('reactivating', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
        test_assert_same('suspended', $pdo->query('SELECT status FROM services WHERE id=3')->fetchColumn());
        test_assert_same('queued', recover_fixture_attempt($app, $id, (int) $job['attempt_id'], true));
        $retry = $app->queue()->claimNext('synthetic-replacement-worker'); test_assert_true(is_array($retry));
        $app->operations()->handleReactivate($retry);
        test_assert_same(true, $app->queue()->complete($id, (int) $retry['attempt_id']));
        test_assert_same('active', $pdo->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
        test_assert_same('active', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
        test_assert_same('active', $pdo->query('SELECT status FROM services WHERE id=3')->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT parent_hold_service_id FROM services WHERE id=3')->fetchColumn());
        test_assert_same(['service_id' => 3, 'held' => false], end($app->mail->holds));
        test_assert_same(false, $app->queue()->complete($id, (int) $job['attempt_id']));
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
};
$tests['Unknown effects fence late workers and require a new review before a safe retry'] = static function (): void {
    interrupted_job_fixture(static function ($app, $pdo): void {
        $job = interrupted_claim($app, ['service_id'=>1, 'expected_customer_id'=>1, 'detail'=>'PRIVATE_FIELD']);
        $id = (int) $job['id'];
        $attempt = (int) $job['attempt_id'];
        $review = App\Services\InterruptedLifecycleReview::read($app, $id, $attempt);
        test_assert_same(true, $review['current']);
        test_assert_same(false, $review['held']);
        test_assert_same(4, $review['remaining']);
        test_assert_same(false, str_contains(json_encode($review, JSON_THROW_ON_ERROR), 'PRIVATE_FIELD'));
        $evidence = hash('sha256', 'incomplete runtime log');
        $queue = $app->queue();
        test_assert_same('held', $queue->recoverInterrupted($id, $attempt, true, 'unknown', $evidence, $review['review_sha256']));
        test_assert_same(null, $queue->claimNext('another-worker'));
        test_assert_same(false, $queue->complete($id, $attempt));
        test_assert_same(false, $queue->fail($id, 'late error', false, $attempt));
        test_assert_same('running', $pdo->query('SELECT status FROM jobs')->fetchColumn());
        test_assert_same('held', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
        test_assert_same(1, (int) $pdo->query('SELECT attempts FROM jobs')->fetchColumn());
        $audit = $pdo->query("SELECT context_json FROM audit_logs WHERE action='job.interrupted_held'")->fetchColumn();
        test_assert_same($evidence, json_decode($audit, true, 512, JSON_THROW_ON_ERROR)['evidence_sha256']);
        test_assert_same(false, str_contains($audit, 'PRIVATE_FIELD'));
        $service = $pdo->query('SELECT * FROM services WHERE id=1')->fetch();
        test_assert_throws(static fn() => $app->hostingRuntime()->assertCurrentIntent($service, 'provision', $id, false,
            new App\Hosting\ClaimedJobAttempt($id, $attempt)), App\Hosting\HostingIntentChanged::class);
        test_assert_throws(static fn() => $queue->recoverInterrupted($id, $attempt, true, 'none', $evidence,
            $review['review_sha256']), RuntimeException::class, 'changed');
        $held = App\Services\InterruptedLifecycleReview::read($app, $id, $attempt);
        test_assert_same(true, $held['held']);
        test_assert_same(true, $held['current']);
        test_assert_same('queued', $queue->recoverInterrupted($id, $attempt, true, 'reconciled',
            hash('sha256', 'verified external state'), $held['review_sha256']));
        test_assert_same(2, $queue->claimNext('new-worker')['attempts']);
        test_assert_same('interrupted', $pdo->query('SELECT status FROM job_attempts WHERE id=' . $attempt)->fetchColumn());
    });
};

$tests['Lifecycle decisions reject ambiguous evidence, a changed worker and a superseded review'] = static function (): void {
    interrupted_job_fixture(static function ($app, $pdo): void {
        $job = interrupted_claim($app);
        $id = (int) $job['id'];
        $attempt = (int) $job['attempt_id'];
        $pin = App\Services\InterruptedLifecycleReview::read($app, $id)['review_sha256'];
        $proof = hash('sha256', 'fixture record');
        foreach ([['none',''], ['none','raw private evidence'], ['guess',$proof]] as [$effect,$evidence]) {
            test_assert_throws(static fn() => $app->queue()->recoverInterrupted($id, $attempt, true, $effect,
                $evidence, $pin), RuntimeException::class);
        }
        $pdo->exec("UPDATE jobs SET reserved_by='other'");
        test_assert_throws(static fn() => $app->queue()->recoverInterrupted($id, $attempt, true, 'none',
            $proof, $pin), RuntimeException::class);
        $pdo->exec("UPDATE jobs SET reserved_by='synthetic-stopped-worker'");
        $app->queue()->dispatch('service.suspend', ['service_id'=>1,'expected_customer_id'=>1]);
        test_assert_throws(static fn() => $app->queue()->recoverInterrupted($id, $attempt, true, 'none',
            $proof, $pin), RuntimeException::class, 'changed');
        test_assert_same(['running','queued'], $pdo->query('SELECT status FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    });
};

$tests['An unsuccessful reconciliation audit cannot leave a partial hold'] = static function (): void {
    interrupted_job_fixture(static function ($app, $pdo): void {
        $job = interrupted_claim($app);
        $id = (int) $job['id'];
        $review = App\Services\InterruptedLifecycleReview::read($app, $id);
        $pdo->exec('DROP TABLE audit_logs');
        test_assert_throws(static fn() => $app->queue()->recoverInterrupted($id, (int) $job['attempt_id'], true,
            'unknown', hash('sha256','record'), $review['review_sha256']), PDOException::class);
        test_assert_same('running', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
        test_assert_same('running', $pdo->query('SELECT status FROM jobs')->fetchColumn());
    });
};

return $tests;
