<?php

declare(strict_types=1);

require_once __DIR__ . '/RestoreExecutionClaimsTest.php';

function restore_job_exhaustion_fixture(?PDO $connection = null): App\Application
{
    $app = $connection === null ? restore_execution_fixture() : restore_execution_injected_app($connection);
    $pdo = $app->db()->pdo();
    foreach (['reserved_at', 'reserved_by', 'completed_at', 'last_error'] as $column) {
        $pdo->exec('ALTER TABLE jobs ADD COLUMN ' . $column . ' TEXT');
    }
    $pdo->exec('CREATE TABLE job_attempts(id INTEGER PRIMARY KEY, job_id INTEGER, attempt_number INTEGER,
        status TEXT, worker_name TEXT, payload_json TEXT, error_message TEXT, started_at TEXT, finished_at TEXT)');
    return $app;
}

/** @return array<mixed> */
function restore_job_exhaustion_claim(App\Application $app, array $payload, int $budget = 2): array
{
    $id = $app->queue()->dispatch('backup.restore', $payload);
    $statement = $app->db()->pdo()->prepare('UPDATE jobs SET max_attempts=:budget WHERE id=:id');
    $statement->execute(['budget' => $budget, 'id' => $id]);
    $job = $app->queue()->claimNext('restore-exhaustion-fixture');
    test_assert_true(is_array($job));
    return $job;
}

return [
    'Checked repairs require an explicit pre-effect deferral before terminal cleanup' => static function (): void {
        foreach ([false, true] as $deferred) {
            $app = restore_job_exhaustion_fixture();
            $pdo = $app->db()->pdo();
            $job = restore_job_exhaustion_claim($app, ['backup_restore_id' => 1, 'backup_id' => 1,
                'service_id' => 10, 'recovery_scope' => App\Services\CheckedBuilderReleaseBackup::SCOPE], 1);
            $error = $deferred ? new App\Services\RestoreExecutionDeferred('refused before effects') : new RuntimeException('unknown repair outcome');
            test_assert_same(true, $app->queue()->fail((int) $job['id'], $error, false, (int) $job['attempt_id']));
            test_assert_same($deferred ? 'failed' : 'queued', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
        }
    },
    'Restore failure ignores stale attempts malformed identities and foreign bindings' => static function (): void {
        foreach ([
            ['backup_restore_id' => true, 'backup_id' => 1],
            ['backup_restore_id' => 1, 'backup_id' => 3],
            ['backup_restore_id' => 1, 'backup_id' => 1, 'service_id' => 20],
            ['backup_restore_id' => 1, 'backup_id' => 1, 'service_id' => null],
        ] as $payload) {
            $app = restore_job_exhaustion_fixture();
            $pdo = $app->db()->pdo();
            $before = $pdo->query('SELECT * FROM backup_restores')->fetchAll(PDO::FETCH_ASSOC);
            $job = restore_job_exhaustion_claim($app, $payload, 1);
            test_assert_same(true, $app->queue()->fail((int) $job['id'], 'failure', false, (int) $job['attempt_id']));
            test_assert_same($before, $pdo->query('SELECT * FROM backup_restores')->fetchAll(PDO::FETCH_ASSOC));
        }
        $app = restore_job_exhaustion_fixture();
        $pdo = $app->db()->pdo();
        $old = restore_job_exhaustion_claim($app, ['backup_restore_id' => 1, 'backup_id' => 1]);
        $app->queue()->fail((int) $old['id'], 'retry', true, (int) $old['attempt_id']);
        $pdo->exec("UPDATE jobs SET available_at='2000-01-01 00:00:00'");
        $current = $app->queue()->claimNext('retry-fixture');
        test_assert_true(is_array($current));
        test_assert_same(false, $app->queue()->fail((int) $old['id'], 'late', false, (int) $old['attempt_id']));
        test_assert_same('queued', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
        test_assert_same(true, $app->queue()->fail((int) $current['id'], 'final', false, (int) $current['attempt_id']));
        test_assert_same('failed', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
    },
    'Queued records with any prior execution evidence are never cleared by terminal jobs' => static function (): void {
        foreach (["execution_claim='existing-claim'", "started_at='2000-01-01 00:00:00'"] as $evidence) {
            $app = restore_job_exhaustion_fixture();
            $pdo = $app->db()->pdo();
            $pdo->exec('UPDATE backup_restores SET ' . $evidence);
            $before = $pdo->query('SELECT * FROM backup_restores')->fetchAll(PDO::FETCH_ASSOC);
            $job = restore_job_exhaustion_claim($app, ['backup_restore_id' => 1, 'backup_id' => 1], 1);
            $app->queue()->fail((int) $job['id'], 'final', false, (int) $job['attempt_id']);
            test_assert_same($before, $pdo->query('SELECT * FROM backup_restores')->fetchAll(PDO::FETCH_ASSOC));
        }
    },
    'Unknown terminal commits report uncertainty and retain one consistent queued-or-failed pair' => static function (): void {
        foreach ([false, true] as $committed) {
            $connection = new class('sqlite::memory:', $committed) extends PDO {
                public int $commits = 0;
                public function __construct(string $dsn, private bool $committed) { parent::__construct($dsn); }
                public function commit(): bool {
                    if (++$this->commits === 2) {
                        if ($this->committed) { parent::commit(); }
                        return false;
                    }
                    return parent::commit();
                }
            };
            $app = restore_job_exhaustion_fixture($connection);
            $job = restore_job_exhaustion_claim($app, ['backup_restore_id' => 1, 'backup_id' => 1], 1);
            test_assert_throws(fn () => $app->queue()->fail((int) $job['id'], 'final', false, (int) $job['attempt_id']), RuntimeException::class, 'commit could not be confirmed');
            test_assert_same($committed ? 'failed' : 'running', $connection->query('SELECT status FROM jobs')->fetchColumn());
            test_assert_same($committed ? 'failed' : 'running', $connection->query('SELECT status FROM job_attempts')->fetchColumn());
            test_assert_same($committed ? 'failed' : 'queued', $connection->query('SELECT status FROM backup_restores')->fetchColumn());
            test_assert_same($committed ? 1 : 0, (int) $connection->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_restore_not_started'")->fetchColumn());
        }
    },
    'Restore job exhaustion closes only the never-started sibling and preserves the running claim' => static function (): void {
        $app = restore_job_exhaustion_fixture();
        $pdo = $app->db()->pdo();
        $claims = new App\Services\RestoreExecutionClaims($app);
        $running = $claims->claim(1, 1);
        $pdo->exec("INSERT INTO backup_restores(id,service_id,backup_id,status) VALUES(2,10,2,'queued')");
        $before = $pdo->query('SELECT * FROM backup_restores WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $job = restore_job_exhaustion_claim($app, ['backup_restore_id' => 2, 'backup_id' => 2]);
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            test_assert_throws(fn () => $app->backups()->handleRestore($job), App\Services\RestoreExecutionRejected::class);
            test_assert_same(true, $app->queue()->fail((int) $job['id'], new RuntimeException('private SQL body'), true, (int) $job['attempt_id']));
            test_assert_same($attempt === 1 ? 'queued' : 'failed', $pdo->query('SELECT status FROM backup_restores WHERE id=2')->fetchColumn());
            test_assert_same($before, $pdo->query('SELECT * FROM backup_restores WHERE id=1')->fetch(PDO::FETCH_ASSOC));
            if ($attempt === 1) {
                $pdo->exec("UPDATE jobs SET available_at='2000-01-01 00:00:00'");
                $job = $app->queue()->claimNext('restore-exhaustion-fixture');
                test_assert_true(is_array($job));
            }
        }
        test_assert_same('failed', $pdo->query('SELECT status FROM jobs')->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT execution_claim FROM backup_restores WHERE id=2')->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT started_at FROM backup_restores WHERE id=2')->fetchColumn());
        test_assert_true(!str_contains((string) $pdo->query('SELECT last_error FROM backup_restores WHERE id=2')->fetchColumn(), 'private SQL'));
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_restore_not_started'")->fetchColumn());
        $claims->finish($running, null);
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM backup_restores WHERE service_id=10 AND status IN ('queued','running')")->fetchColumn());
        test_assert_same(false, $app->queue()->fail((int) $job['id'], 'stale', false, (int) $job['attempt_id']));
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_restore_not_started'")->fetchColumn());
    },
    'Restore terminal failures never clear an admitted running or completed restore' => static function (): void {
        foreach (['running', 'completed'] as $status) {
            $app = restore_job_exhaustion_fixture();
            $pdo = $app->db()->pdo();
            $claims = new App\Services\RestoreExecutionClaims($app);
            $execution = $claims->claim(1, 1);
            if ($status === 'completed') { $claims->finish($execution, null); }
            $before = $pdo->query('SELECT * FROM backup_restores')->fetchAll(PDO::FETCH_ASSOC);
            $job = restore_job_exhaustion_claim($app, ['backup_restore_id' => 1, 'backup_id' => 1], 1);
            test_assert_same(true, $app->queue()->fail((int) $job['id'], 'failure', false, (int) $job['attempt_id']));
            test_assert_same($before, $pdo->query('SELECT * FROM backup_restores')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_restore_not_started'")->fetchColumn());
        }
    },
    'Restore terminal recording rolls back job attempt and never-started state together' => static function (): void {
        $app = restore_job_exhaustion_fixture();
        $pdo = $app->db()->pdo();
        $job = restore_job_exhaustion_claim($app, ['backup_restore_id' => 1, 'backup_id' => 1], 1);
        $pdo->exec("CREATE TRIGGER fail_restore_terminal BEFORE INSERT ON service_events WHEN NEW.event_type='backup_restore_not_started'
            BEGIN SELECT RAISE(ABORT,'terminal recording failed'); END");
        test_assert_throws(fn () => $app->queue()->fail((int) $job['id'], 'failure', false, (int) $job['attempt_id']), RuntimeException::class);
        test_assert_same('running', $pdo->query('SELECT status FROM jobs')->fetchColumn());
        test_assert_same('running', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
        test_assert_same('queued', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
        $pdo->exec('DROP TRIGGER fail_restore_terminal');
        test_assert_same(true, $app->queue()->fail((int) $job['id'], 'failure', false, (int) $job['attempt_id']));
        test_assert_same('failed', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
    },
];
