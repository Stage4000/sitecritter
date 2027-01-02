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

    // Run the shipped worker against this disposable database. Keep any real
    // configuration and the parent process environment out of the child.
    $worker = static function (string ...$flags) use ($db): Closure {
        $process = proc_open(
            [PHP_BINARY, '-d', 'session.save_path=' . sys_get_temp_dir(), dirname(__DIR__, 2) . '/bin/worker.php', ...$flags],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__, 2),
            ['DB_DSN' => $db['dsn'], 'DB_USER' => $db['user'], 'DB_PASS' => $db['pass'],
             'NOTIFICATION_EMAIL_TRANSPORT' => 'log', 'REGISTRAR_PROVIDER' => 'simulated']
        );
        test_assert_true(is_resource($process));
        fclose($pipes[0]);
        return static function () use ($process, $pipes): array {
            $deadline = microtime(true) + 15;
            do {
                $state = proc_get_status($process);
                if (!$state['running']) { break; }
                usleep(10000);
            } while (microtime(true) < $deadline);
            if ($state['running']) { proc_terminate($process); }
            $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            test_assert_true(!$state['running'], 'A bounded worker must stop.');
            return [$state['exitcode'], $output];
        };
    };
    $snapshot = static fn (): array => [
        $pdo->query('SELECT * FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        $pdo->query('SELECT * FROM job_attempts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        $pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    ];
    $first = $queued[1];
    $later = $queued[2];
    $expected = '--expect-job=' . $first['id'] . ':' . $first['type'];
    $secondJob = '--expect-job=' . $later['id'] . ':' . $later['type'];
    $before = $snapshot();
    foreach ([
        [64, [$expected]],
        [64, ['--once', '--expect-jo=1:billing.collections_sweep']],
        [64, ['--once', '--expect-job=01:billing.collections_sweep']],
        [64, ['--once', '--expect-job=99999999999999999999999:billing.collections_sweep']],
        [64, ['--once', $expected, $secondJob]],
        [78, ['--once', '--expect-job=1:private.unsupported']],
        [75, ['--once', $secondJob]],
        [75, ['--once', '--expect-job=' . $first['id'] . ':' . $later['type']]],
    ] as [$exit, $flags]) {
        [$code, $output] = $worker(...$flags)();
        test_assert_same($exit, $code, $output);
        test_assert_true(!str_contains($output, 'private.unsupported'));
        test_assert_same($before, $snapshot());
    }
    echo "[PASS] Invalid review options, mismatched types and out-of-order selections leave every attempt untouched\n";

    $left = $worker('--once', $expected);
    $right = $worker('--once', $expected);
    $results = [$left(), $right()];
    sort($results);
    test_assert_same([0, 75], array_column($results, 0));
    test_assert_true(str_contains($results[0][1], 'Completed job #' . $first['id'] . ' '));
    test_assert_true(str_contains($results[1][1], 'No attempt was claimed.'));
    [$jobs, $attempts] = $snapshot();
    test_assert_same(1, count($attempts));
    test_assert_same($first['id'], (int) $attempts[0]['job_id']);
    test_assert_same('completed', $attempts[0]['status']);
    foreach ($jobs as $key => $row) {
        if ((int) $row['id'] === $first['id']) {
            test_assert_same('completed', $row['status']);
            test_assert_same(1, (int) $row['attempts']);
        } else {
            test_assert_same($before[0][$key], $row);
        }
    }
    echo "[PASS] Two workers reviewing the same job complete one attempt and leave the next job queued\n";

    $pdo->prepare('UPDATE jobs SET attempts=1 WHERE id=?')->execute([$later['id']]);
    $after = $snapshot();
    test_assert_same(75, $worker('--once', $secondJob)()[0]);
    test_assert_same($after, $snapshot());
    echo "[PASS] A first-attempt review cannot authorize a retry\n";
} finally {
    $server->exec('DROP DATABASE ' . $database);
}
