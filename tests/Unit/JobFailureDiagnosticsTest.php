<?php

declare(strict_types=1);

use App\Application;
use App\Services\ProvisioningService;
use App\Services\RegistrarOperationHeld;

function jobDiagnosticsFixture(): Application
{
    $app = new class(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]]]) extends Application {
        public function provisioning(): ProvisioningService
        {
            return new class($this) extends ProvisioningService {
                public function handle(array $job): void
                {
                    throw new PDOException('SQLSTATE[HY000] synthetic SQL body ' . $job['payload']['private_value']);
                }
            };
        }
    };
    $pdo = $app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn (): string => gmdate('Y-m-d H:i:s'));
    $pdo->exec('CREATE TABLE jobs(id INTEGER PRIMARY KEY, type TEXT, status TEXT, payload_json TEXT, attempts INTEGER,
        max_attempts INTEGER, available_at TEXT, reserved_at TEXT, reserved_by TEXT, completed_at TEXT, last_error TEXT, created_at TEXT, updated_at TEXT);
        CREATE TABLE job_attempts(id INTEGER PRIMARY KEY, job_id INTEGER, attempt_number INTEGER, status TEXT,
        worker_name TEXT, payload_json TEXT, error_message TEXT, started_at TEXT, finished_at TEXT);
        CREATE TABLE operator_alerts(id INTEGER PRIMARY KEY, severity TEXT, status TEXT, source TEXT, title TEXT,
        message TEXT, job_id INTEGER, context_json TEXT, created_at TEXT);
        CREATE TABLE audit_logs(actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT)');
    $app->queue()->dispatch('service.provision', ['service_id' => 17, 'private_value' => 'SYNTHETIC_PAYLOAD_SECRET']);
    return $app;
}

return [
    'Admin job details only project numeric references and fixed diagnostics without changing saved records' => static function (): void {
        $app = jobDiagnosticsFixture();
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TABLE provisioning_steps(id INTEGER PRIMARY KEY, job_id INTEGER, service_id INTEGER, step_key TEXT, status TEXT, message TEXT,
            context_json TEXT, started_at TEXT, completed_at TEXT)");
        $pdo->exec("INSERT INTO provisioning_steps VALUES(1,1,17,'prepare_files','failed','PRIVATE_STEP_TEXT','PRIVATE_STEP_CONTEXT','2026-12-08',NULL)");
        $pdo->exec("INSERT INTO job_attempts VALUES(1,1,1,'failed','worker-fixture','PRIVATE_ATTEMPT_PAYLOAD',
              'PRIVATE_PROVIDER_ERROR','2026-12-08','2026-12-08'),(2,1,2,'failed','worker-fixture','PRIVATE_ATTEMPT_PAYLOAD',
              'A database operation failed while processing this job.','2026-12-08','2026-12-08')");
        $payload = json_encode(['service_id'=>17,'backup_id'=>'41','domain_id'=>['id'=>5],
            'website_id'=>'012','mailbox_id'=>'<script>PRIVATE_BAD_ID</script>',
            'note'=>'PRIVATE_JOB_INPUT','nested'=>['password'=>'PRIVATE_JOB_NESTED']], JSON_THROW_ON_ERROR);
        $pdo->prepare('UPDATE jobs SET payload_json=:payload')->execute(['payload'=>$payload]);
        $before = $pdo->query('SELECT total_changes()')->fetchColumn();
        $job = $app->services()->jobDetail(1);
        test_assert_true(is_array($job));
        test_assert_same(['Service'=>17,'Backup'=>41], $job['saved_references']);
        test_assert_same('A database operation failed while processing this job.', $job['attempts_log'][0]['diagnostic']);
        test_assert_same('This attempt recorded an error. Private details are withheld.', $job['attempts_log'][1]['diagnostic']);
        test_assert_same('Other provisioning step', $job['provisioning_steps'][0]['label']);
        test_assert_true(!array_key_exists('step_key', $job['provisioning_steps'][0]));
        test_assert_true(!str_contains(json_encode($job, JSON_THROW_ON_ERROR), 'PRIVATE_'));
        ob_start();
        try { require dirname(__DIR__, 2) . '/views/admin/job-detail.php'; $view = (string) ob_get_contents(); }
        finally { ob_end_clean(); }
        test_assert_true(!str_contains($view, 'PRIVATE_'));
        test_assert_true(str_contains($view, '<dt>Service</dt><dd>#17</dd>'));
        test_assert_true(str_contains($view, 'A database operation failed while processing this job.'));
        test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
        test_assert_same($payload, $pdo->query('SELECT payload_json FROM jobs')->fetchColumn());
        test_assert_same(null, $app->services()->jobDetail(999));
    },
    'job failure diagnostics retain attempt fencing and use fixed descriptions' => static function (): void {
        $app = jobDiagnosticsFixture();
        $queue = $app->queue();
        $pdo = $app->db()->pdo();
        $attempt = $queue->claimNext('fixture');
        test_assert_same(true, $queue->fail((int) $attempt['id'], 'synthetic raw text', true, (int) $attempt['attempt_id']));
        test_assert_same('queued', $pdo->query('SELECT status FROM jobs')->fetchColumn());
        test_assert_same('requeued', $pdo->query('SELECT status FROM job_attempts')->fetchColumn());
        test_assert_same('An unexpected error stopped this job.', $pdo->query('SELECT last_error FROM jobs')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM operator_alerts')->fetchColumn());

        $pdo->exec("UPDATE jobs SET available_at = '2000-01-01 00:00:00'");
        $retry = $queue->claimNext('fixture');
        $held = new RegistrarOperationHeld();
        test_assert_same(false, $queue->fail((int) $attempt['id'], $held, false, (int) $attempt['attempt_id']));
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM operator_alerts')->fetchColumn());
        test_assert_same(true, $queue->fail((int) $retry['id'], $held, false, (int) $retry['attempt_id']));
        test_assert_same(RegistrarOperationHeld::DESCRIPTION, $pdo->query('SELECT last_error FROM jobs')->fetchColumn());
        test_assert_same(RegistrarOperationHeld::DESCRIPTION, $pdo->query('SELECT message FROM operator_alerts')->fetchColumn());
    },
    'worker failure stores and prints only safe diagnostics, with job and attempt correlation' => static function (): void {
        $root = sys_get_temp_dir() . '/sitecritter-job-diagnostics-' . bin2hex(random_bytes(6));
        test_assert_true(mkdir($root . '/bin', 0700, true));
        test_assert_true(mkdir($root . '/bootstrap', 0700));
        try {
            test_assert_true(copy(dirname(__DIR__, 2) . '/bin/worker.php', $root . '/bin/worker.php'));
            $fixtureBootstrap = '<?php require ' . var_export(dirname(__DIR__) . '/bootstrap.php', true)
                . '; require ' . var_export(__FILE__, true) . ';' . "\n" . <<<'PHP'
                $app = jobDiagnosticsFixture();
                $pdo = $app->db()->pdo();
                $pdo->exec('UPDATE jobs SET max_attempts = 1');
                if (getenv('JOB_DIAGNOSTIC_FIXTURE') === 'unsupported-fixture') {
                    $pdo->exec("UPDATE jobs SET type = 'PRIVATE_JOB_TYPE_NOT_SUPPORTED'");
                    $app->queue()->dispatch('service.provision', ['private_value' => 'LATER_PRIVATE_PAYLOAD']);
                }
                if (getenv('JOB_DIAGNOSTIC_FIXTURE') === 'invalid-fixture-payload') {
                    $pdo->exec("UPDATE jobs SET payload_json = 'SYNTHETIC_INVALID_PAYLOAD_SECRET'");
                }
                if (getenv('JOB_DIAGNOSTIC_FIXTURE') === 'fail-fixture-claim') {
                    $pdo->exec("CREATE TRIGGER deny_claim BEFORE INSERT ON job_attempts
                        BEGIN SELECT RAISE(ABORT, 'SYNTHETIC_CLAIM_SECRET'); END");
                }
                register_shutdown_function(static function () use ($pdo): void {
                    file_put_contents(dirname(__DIR__) . '/result.json', json_encode([
                        $pdo->query('SELECT status, last_error FROM jobs')->fetch(),
                        $pdo->query('SELECT status, error_message FROM job_attempts')->fetch(),
                        $pdo->query('SELECT title, message, job_id, context_json FROM operator_alerts')->fetch(),
                    ], JSON_THROW_ON_ERROR));
                });
                return $app;
                PHP;
            test_assert_true(file_put_contents($root . '/bootstrap/app.php', $fixtureBootstrap) !== false);
            $process = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $root, $root . '/bin/worker.php', '--once'],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            test_assert_true(is_resource($process));
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            test_assert_same(1, proc_close($process));
            test_assert_same('', $errors);
            test_assert_same(['Processing job #1 (attempt #1)', 'Failed job #1 (attempt #1).'], preg_split('/\R/', trim($output)));

            $raw = file_get_contents($root . '/result.json');
            test_assert_true(is_string($raw));
            test_assert_true(!str_contains($raw, 'SYNTHETIC_PAYLOAD_SECRET'));
            test_assert_true(!str_contains($raw, 'SQLSTATE'));
            [$job, $attempt, $alert] = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            $message = 'A database operation failed while processing this job.';
            test_assert_same(['status' => 'failed', 'last_error' => $message], $job);
            test_assert_same(['status' => 'failed', 'error_message' => $message], $attempt);
            test_assert_same('Job #1 failed permanently', $alert['title']);
            test_assert_same($message, $alert['message']);
            test_assert_same(1, (int) $alert['job_id']);
            test_assert_same(['job_id' => 1, 'attempt_id' => 1, 'attempts' => 1, 'max_attempts' => 1],
                json_decode($alert['context_json'], true, 16, JSON_THROW_ON_ERROR));

            $process = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $root, $root . '/bin/worker.php',
                '--once'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null,
                ['JOB_DIAGNOSTIC_FIXTURE' => 'invalid-fixture-payload']);
            test_assert_true(is_resource($process));
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            test_assert_same(1, proc_close($process));
            test_assert_same('', $errors);
            test_assert_same(['Processing job #1 (attempt #1)', 'Failed job #1 (attempt #1).'], preg_split('/\R/', trim($output)));
            $raw = (string) file_get_contents($root . '/result.json');
            test_assert_true(!str_contains($raw, 'SYNTHETIC_INVALID_PAYLOAD_SECRET'));
            [$job, $attempt, $alert] = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            $message = 'The saved job payload could not be read. No handler was run.';
            test_assert_same(['status' => 'failed', 'last_error' => $message], $job);
            test_assert_same(['status' => 'failed', 'error_message' => $message], $attempt);
            test_assert_same($message, $alert['message']);

            $process = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $root, $root . '/bin/worker.php',
                '--once'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null,
                ['JOB_DIAGNOSTIC_FIXTURE' => 'fail-fixture-claim']);
            test_assert_true(is_resource($process));
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            test_assert_same(1, proc_close($process));
            test_assert_same('', $output);
            test_assert_same('Could not confirm a job claim. Review the queue before restarting the worker.', trim($errors));
            [$job, $attempt, $alert] = json_decode((string) file_get_contents($root . '/result.json'), true, 16, JSON_THROW_ON_ERROR);
            test_assert_same(['status' => 'queued', 'last_error' => null], $job);
            test_assert_same(false, $attempt);
            test_assert_same(false, $alert);

            $process = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $root, $root . '/bin/worker.php',
                '--once'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null,
                ['JOB_DIAGNOSTIC_FIXTURE' => 'unsupported-fixture']);
            test_assert_true(is_resource($process));
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            test_assert_same(78, proc_close($process));
            test_assert_same('', $output);
            test_assert_same('Job #1 requires a compatible worker. No attempt was claimed.', trim($errors));
            [$job, $attempt, $alert] = json_decode((string) file_get_contents($root . '/result.json'), true, 16, JSON_THROW_ON_ERROR);
            test_assert_same(['status' => 'queued', 'last_error' => null], $job);
            test_assert_same(false, $attempt);
            test_assert_same(false, $alert);
        } finally {
            foreach (['/bootstrap/app.php', '/bin/worker.php', '/result.json'] as $file) {
                if (is_file($root . $file)) { unlink($root . $file); }
            }
            foreach (glob($root . '/sess_*') ?: [] as $session) {
                unlink($session);
            }
            rmdir($root . '/bootstrap');
            rmdir($root . '/bin');
            rmdir($root);
        }
    },
];
