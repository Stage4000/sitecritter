<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/InterruptedRecoveryFixture.php';

use App\Hosting\ClaimedJobAttempt;
use App\Hosting\HostingIntentChanged;
use Tests\Support\HostingRuntimeApplication;

require_once dirname(__DIR__) . '/Support/HostingRuntimeFixture.php';

function claimed_hosting_fixture(callable $test, bool $available = true): void
{
    $root = sys_get_temp_dir() . '/sitecritter-claimed-' . bin2hex(random_bytes(6));
    mkdir($root . '/service-1/public', 0700, true);
    file_put_contents($root . '/service-1/public/index.php', '<?php echo "Customer content";');
    try { $test(new HostingRuntimeApplication($root, $available), $root); }
    finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

$tests = [
    'Claimed hosting identity is immutable and rejects partial or lossy identifiers' => static function (): void {
        test_assert_same(null, ClaimedJobAttempt::fromJob(['payload' => ['service_id' => 1]]));
        foreach ([['id' => 1], ['attempt_id' => 1], ['id' => null], ['id' => 0, 'attempt_id' => 1],
            ['id' => '1x', 'attempt_id' => 1], ['id' => true, 'attempt_id' => 1],
            ['id' => 1, 'attempt_id' => 1.5], ['id' => 1, 'attempt_id' => '999999999999999999999999']] as $bad) {
            test_assert_throws(static fn() => ClaimedJobAttempt::fromJob($bad), HostingIntentChanged::class);
        }
        $identity = ClaimedJobAttempt::fromJob(['id' => '12', 'attempt_id' => '34']);
        test_assert_true($identity instanceof ClaimedJobAttempt);
        test_assert_same(12, $identity->jobId); test_assert_same(34, $identity->attemptId);
        test_assert_throws(static function () use ($identity): void { $identity->attemptId = 99; }, Error::class);
    },
    'Actual handlers propagate exact claimed job and attempt pairs for every custom lifecycle operation' => static function (): void {
        claimed_hosting_fixture(static function ($app): void {
            $jobs = [];
            $job = $app->claimedJob(10); $jobs[] = $job;
            $app->provisioning()->handle($job);
            test_assert_same(true, $app->queue()->complete(10, (int) $job['attempt_id']));
            $id = $app->operations()->queueSuspend(1, 'Fixture hold', null);
            $job = $app->claimedJob($id); $jobs[] = $job; $app->operations()->handleSuspend($job);
            test_assert_same(true, $app->queue()->complete($id, (int) $job['attempt_id']));
            $id = $app->operations()->queueReactivate(1, null);
            $job = $app->claimedJob($id); $jobs[] = $job; $app->operations()->handleReactivate($job);
            foreach (['provision', 'suspend', 'reactivate'] as $index => $operation) {
                $call = $app->backend->calls[$index]; $claimed = $jobs[$index];
                test_assert_same('hosting:1:' . $operation . ':job-' . $claimed['id'], $call[2]);
                test_assert_true($call[3] instanceof ClaimedJobAttempt);
                test_assert_same((int) $claimed['id'], $call[3]->jobId);
                test_assert_same((int) $claimed['attempt_id'], $call[3]->attemptId);
            }
        });
    },
    'Runtime service passes the same immutable context object to the adapter' => static function (): void {
        claimed_hosting_fixture(static function ($app): void {
            $job = $app->claimedJob(10); $attempt = ClaimedJobAttempt::fromJob($job);
            $service = $app->services()->forAdmin(1);
            $target = $app->hostingRuntime()->preflight($service, 'provision');
            $app->hostingRuntime()->reconcile($target, 'provision', 10, $attempt);
            test_assert_true($app->backend->calls[0][3] === $attempt);
        });
    },
    'A real queue retry changes attempt identity while preserving stable runtime operation identity' => static function (): void {
        claimed_hosting_fixture(static function ($app): void {
            $job = $app->claimedJob(10); $app->backend->fail = true;
            test_assert_throws(static fn() => $app->provisioning()->handle($job), RuntimeException::class, 'not confirmed');
            test_assert_same(true, $app->queue()->fail(10, 'Fixture retry', true, (int) $job['attempt_id']));
            $app->db()->pdo()->exec('UPDATE jobs SET available_at=NOW() WHERE id=10');
            $retry = $app->claimedJob(10); $app->backend->fail = false; $app->provisioning()->handle($retry);
            [$first, $second] = $app->backend->calls;
            test_assert_same($first[2], $second[2]);
            test_assert_same(10, $first[3]->jobId); test_assert_same(10, $second[3]->jobId);
            test_assert_true($first[3]->attemptId !== $second[3]->attemptId);
            test_assert_same((int) $retry['attempt_id'], $second[3]->attemptId);
            $calls = $app->backend->calls;
            test_assert_throws(static fn() => $app->provisioning()->handle($job), HostingIntentChanged::class);
            test_assert_same($calls, $app->backend->calls);
        });
    },
    'Direct manual suspension and reactivation preserve their prior state-independent runtime semantics' => static function (): void {
        claimed_hosting_fixture(static function ($app): void {
            $pdo = $app->db()->pdo();
            $pdo->exec("UPDATE services SET status='active' WHERE id=1");
            $service = $app->services()->forAdmin(1);
            $target = $app->hostingRuntime()->preflight($service, 'suspend');
            $app->hostingRuntime()->reconcile($target, 'suspend', null);
            test_assert_same('suspended', $pdo->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
            test_assert_same('active', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same('hosting:1:suspend:manual', $app->backend->calls[0][2]);
            test_assert_same(null, $app->backend->calls[0][3]);
            $pdo->exec("UPDATE services SET status='suspended' WHERE id=1");
            $app->hostingRuntime()->reconcile($target, 'reactivate', null);
            test_assert_same('active', $pdo->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
            test_assert_same('suspended', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same('hosting:1:reactivate:manual', $app->backend->calls[1][2]);
            test_assert_same(null, $app->backend->calls[1][3]);
        });
    },
    'Manual reconciliation retains its explicit null context and unavailable remains the default' => static function (): void {
        claimed_hosting_fixture(static function ($app): void {
            $app->provisioning()->handle(['payload' => ['service_id' => 1]]);
            test_assert_same('hosting:1:provision:manual', $app->backend->calls[0][2]);
            test_assert_same(null, $app->backend->calls[0][3]);
        });
        claimed_hosting_fixture(static function ($app): void {
            test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('provision'));
            test_assert_throws(static fn() => $app->provisioning()->handle(['payload' => ['service_id' => 1]]), RuntimeException::class, 'hosting runtime adapter');
            test_assert_same([], $app->backend->calls);
            test_assert_same('queued', $app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
        }, false);
    },
];

foreach (['missing', 'foreign', 'interrupted', 'replacement', 'completed', 'payload', 'number', 'type', 'tenant'] as $invalid) {
    $tests['Invalid claimed attempt is rejected before provisioning effects: ' . $invalid] = static function () use ($invalid): void {
        claimed_hosting_fixture(static function ($app, $root) use ($invalid): void {
            $pdo = $app->db()->pdo(); $job = $app->claimedJob(10);
            if ($invalid === 'missing') { unset($job['attempt_id']); }
            if ($invalid === 'foreign') {
                $app->queue()->dispatch('service.provision', ['service_id' => 2, 'expected_customer_id' => 2]);
                $other = $app->queue()->claimNext('synthetic-foreign-worker');
                $job['attempt_id'] = $other['attempt_id'];
            }
            if (in_array($invalid, ['interrupted', 'replacement'], true)) {
                recover_fixture_attempt($app, 10, (int) $job['attempt_id'], true);
                if ($invalid === 'replacement') { $app->queue()->claimNext('synthetic-new-worker'); }
            }
            if ($invalid === 'completed') { $app->queue()->complete(10, (int) $job['attempt_id']); }
            if ($invalid === 'payload') { $pdo->exec("UPDATE job_attempts SET payload_json='{}'"); }
            if ($invalid === 'number') { $pdo->exec('UPDATE job_attempts SET attempt_number=99'); }
            if ($invalid === 'type') { $pdo->exec("UPDATE jobs SET type='service.suspend'"); }
            if ($invalid === 'tenant') {
                $payload = json_encode(['service_id' => 1, 'expected_customer_id' => 2], JSON_THROW_ON_ERROR);
                foreach (['jobs', 'job_attempts'] as $table) {
                    $query = $pdo->prepare('UPDATE ' . $table . ' SET payload_json=:payload'); $query->execute(['payload' => $payload]);
                }
            }
            $before = $pdo->query('SELECT * FROM services ORDER BY id')->fetchAll();
            $contents = file_get_contents($root . '/service-1/public/index.php');
            test_assert_throws(static fn() => $app->provisioning()->handle($job), HostingIntentChanged::class);
            test_assert_same($before, $pdo->query('SELECT * FROM services ORDER BY id')->fetchAll());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM provisioning_steps')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_same([], $app->backend->calls); test_assert_same([], $app->mail->holds);
            test_assert_same($contents, file_get_contents($root . '/service-1/public/index.php'));
            test_assert_same(false, is_dir($root . '/service-1/data'));
        });
    };
}
foreach ([false, true] as $backendFailure) {
    $tests['Interruption during runtime cannot publish success or failure, backend failure=' . (int) $backendFailure] = static function () use ($backendFailure): void {
        claimed_hosting_fixture(static function ($app) use ($backendFailure): void {
            $job = $app->claimedJob(10); $app->backend->fail = $backendFailure;
            $app->backend->duringReconcile = static function () use ($app, $job): void {
                $app->backend->duringReconcile = null;
                recover_fixture_attempt($app, 10, (int) $job['attempt_id'], true);
                $app->queue()->claimNext('synthetic-replacement');
            };
            test_assert_throws(static fn() => $app->provisioning()->handle($job), HostingIntentChanged::class);
            $pdo = $app->db()->pdo();
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type IN ('active','failed')")->fetchColumn());
            test_assert_true(!in_array('hosting.runtime_confirmed', array_column($app->auditLog->logs, 'action'), true));
            $service = $app->services()->forAdmin(1); $called = false;
            test_assert_throws(static function () use ($app, $service, $job, &$called): void {
                $app->hostingRuntime()->publishResult($service, 'provision', 10,
                    static function () use (&$called): void { $called = true; }, ClaimedJobAttempt::fromJob($job));
            }, HostingIntentChanged::class);
            test_assert_same(false, $called);
            test_assert_same(false, $pdo->inTransaction());
        });
    };
}

foreach (['suspend', 'reactivate'] as $operation) {
    foreach (['missing', 'foreign', 'interrupted', 'replacement'] as $invalid) {
        $tests['Custom ' . $operation . ' rejects ' . $invalid . ' attempt before runtime or mail'] = static function () use ($operation, $invalid): void {
            claimed_hosting_fixture(static function ($app) use ($operation, $invalid): void {
                $pdo = $app->db()->pdo(); $provision = $app->claimedJob(10);
                $app->provisioning()->handle($provision); $app->queue()->complete(10, (int) $provision['attempt_id']);
                $id = $app->operations()->queueSuspend(1, 'Fixture hold', null); $job = $app->claimedJob($id);
                if ($operation === 'reactivate') {
                    $app->operations()->handleSuspend($job); $app->queue()->complete($id, (int) $job['attempt_id']);
                    $id = $app->operations()->queueReactivate(1, null); $job = $app->claimedJob($id);
                }
                if ($invalid === 'missing') { unset($job['attempt_id']); }
                if ($invalid === 'foreign') { $job['attempt_id'] = $provision['attempt_id']; }
                if (in_array($invalid, ['interrupted', 'replacement'], true)) {
                    recover_fixture_attempt($app, $id, (int) $job['attempt_id'], true);
                    if ($invalid === 'replacement') { $app->queue()->claimNext('synthetic-replacement'); }
                }
                $before = $pdo->query('SELECT * FROM services ORDER BY id')->fetchAll();
                $calls = $app->backend->calls; $mail = $app->mail->holds; $notices = $app->messages->notifications;
                test_assert_throws(static function () use ($app, $operation, $job): void {
                    if ($operation === 'suspend') { $app->operations()->handleSuspend($job); }
                    else { $app->operations()->handleReactivate($job); }
                }, HostingIntentChanged::class);
                test_assert_same($before, $pdo->query('SELECT * FROM services ORDER BY id')->fetchAll());
                test_assert_same($calls, $app->backend->calls); test_assert_same($mail, $app->mail->holds);
                test_assert_same($notices, $app->messages->notifications);
            });
        };
    }
}
$tests['Child publication rejects a recovered parent attempt without calling the writer'] = static function (): void {
    claimed_hosting_fixture(static function ($app): void {
        $pdo = $app->db()->pdo(); $job = $app->claimedJob(10); $app->provisioning()->handle($job);
        $app->queue()->complete(10, (int) $job['attempt_id']);
        $id = $app->operations()->queueSuspend(1, 'Fixture hold', null); $job = $app->claimedJob($id);
        recover_fixture_attempt($app, $id, (int) $job['attempt_id'], true);
        $app->queue()->claimNext('synthetic-replacement');
        $parent = $app->services()->forAdmin(1); $child = $app->services()->forAdmin(3); $called = false;
        test_assert_throws(static function () use ($app, $parent, $id, $child, $job, &$called): void {
            $app->hostingRuntime()->publishChildResult($parent, 'suspend', $id, $child,
                static function () use (&$called): void { $called = true; }, ClaimedJobAttempt::fromJob($job));
        }, HostingIntentChanged::class);
        test_assert_same(false, $called);
        test_assert_same('active', $pdo->query('SELECT status FROM services WHERE id=3')->fetchColumn());
        test_assert_same(false, $pdo->inTransaction());
    });
};


foreach ([false, true] as $backendFailure) {
    $tests['Website metadata, step telemetry and result audits publish inside the attempt fence, failure=' . (int) $backendFailure] = static function () use ($backendFailure): void {
        claimed_hosting_fixture(static function ($app) use ($backendFailure): void {
            $pdo = $app->db()->pdo(); $observed = [];
            $pdo->sqliteCreateFunction('fixture_write_fenced', static function (string $kind) use ($pdo, &$observed): int {
                $observed[$kind][] = $pdo->inTransaction();
                return $pdo->inTransaction() ? 1 : 0;
            }, 1);
            foreach (['metadata' => ['websites', 'INSERT'], 'step_start' => ['provisioning_steps', 'INSERT'], 'step_result' => ['provisioning_steps', 'UPDATE']] as $kind => [$table, $event]) {
                $pdo->exec("CREATE TRIGGER fixture_fence_$kind BEFORE $event ON $table BEGIN
                    SELECT CASE WHEN fixture_write_fenced('$kind')=0 THEN RAISE(ABORT,'Unfenced fixture publication') END; END");
            }
            $app->auditLog = new class($pdo) extends Tests\Support\FakeAuditService {
                public array $fences = [];
                public function __construct(private PDO $pdo) {}
                public function log(?int $actorUserId, string $action, string $entityType, ?int $entityId = null, array $context = []): void
                {
                    if (in_array($action, ['hosting.runtime_confirmed', 'hosting.runtime_failed', 'provisioning.completed'], true)) {
                        $this->fences[$action] = $this->pdo->inTransaction();
                    }
                    parent::log($actorUserId, $action, $entityType, $entityId, $context);
                }
            };
            $app->backend->duringReconcile = static function () use ($pdo): void { test_assert_same(false, $pdo->inTransaction()); };
            $app->backend->fail = $backendFailure; $job = $app->claimedJob(10);
            if ($backendFailure) { test_assert_throws(static fn() => $app->provisioning()->handle($job), RuntimeException::class, 'not confirmed'); }
            else { $app->provisioning()->handle($job); }
            test_assert_same([true], $observed['metadata']);
            test_assert_same(array_fill(0, $backendFailure ? 5 : 6, true), $observed['step_start']);
            test_assert_same(array_fill(0, $backendFailure ? 5 : 6, true), $observed['step_result']);
            test_assert_same(true, $app->auditLog->fences[$backendFailure ? 'hosting.runtime_failed' : 'hosting.runtime_confirmed']);
            if (!$backendFailure) { test_assert_same(true, $app->auditLog->fences['provisioning.completed']); }
            test_assert_same(false, $pdo->inTransaction());
        });
    };
}

return $tests;
