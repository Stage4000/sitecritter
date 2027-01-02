<?php

declare(strict_types=1);

use App\Services\WorkerQueueCompatibility;

return [
    'Current dispatch names come only from the actual worker switch' => static function (): void {
        $worker = file_get_contents(dirname(__DIR__, 2) . '/bin/worker.php');
        test_assert_true(is_string($worker));
        $names = WorkerQueueCompatibility::jobTypes($worker);
        test_assert_true(in_array('dns.sync_zone', $names, true));
        test_assert_true(in_array('ssl.request', $names, true));
        test_assert_same(count($names), count(array_unique($names)));
    },
    'Dynamic and missing dispatches are unverified' => static function (): void {
        test_assert_throws(static fn () => WorkerQueueCompatibility::jobTypes(
            '<?php switch ($job[\'type\']) { case $name: break; default: break; }'), RuntimeException::class);
        test_assert_throws(static fn () => WorkerQueueCompatibility::jobTypes(
            '<?php switch ($another[\'type\']) { case \'dns.sync_zone\': break; default: break; }'), RuntimeException::class);
    },
    'Older targets cannot accept newly queued DNS publication and no work is modified' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE jobs (type TEXT, status TEXT, attempts INTEGER, payload_json TEXT);
            INSERT INTO jobs VALUES ('dns.sync_zone','queued',0,'secret fixture'),
                ('ssl.request','queued',2,'secret fixture'),
                ('ssl.request','running',1,'secret fixture'),
                ('foreign.secret','queued',0,'secret fixture'),
                ('irrelevant.secret','completed',1,'secret fixture')");
        $current = ['dns.sync_zone','ssl.request'];
        $before = $pdo->query('SELECT * FROM jobs')->fetchAll(PDO::FETCH_ASSOC);
        $report = WorkerQueueCompatibility::inspect($pdo, $current, ['ssl.request']);
        test_assert_same(['compatible'=>false,'running'=>1,'unsupported_queued'=>2,'unknown_queued'=>1,
            'invalid_queued_payloads'=>3, 'types'=>['dns.sync_zone'=>1]], $report);
        test_assert_same($before, $pdo->query('SELECT * FROM jobs')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_true(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'secret'));
        $pdo->exec("UPDATE jobs SET status='completed' WHERE type='foreign.secret' OR status='running'");
        test_assert_same(false, WorkerQueueCompatibility::inspect($pdo, $current, ['ssl.request'])['compatible']);
        test_assert_same(false, WorkerQueueCompatibility::inspect($pdo, $current, $current)['compatible']);
        $pdo->exec("UPDATE jobs SET payload_json='[]' WHERE status='queued'");
        test_assert_same(2, WorkerQueueCompatibility::inspect($pdo, $current, $current)['invalid_queued_payloads']);
        $repair = $pdo->prepare("UPDATE jobs SET payload_json = ? WHERE type = ? AND status = 'queued'");
        $repair->execute(['{"zone_id":2,"domain_id":3,"service_id":1,"domain_name":"site.example"}', 'dns.sync_zone']);
        $repair->execute(['{"certificate_id":4,"domain_id":3,"service_id":1}', 'ssl.request']);
        test_assert_same(true, WorkerQueueCompatibility::inspect($pdo, $current, $current)['compatible']);
    },
    'Queue inspection accepts both worker containers and holds unreadable delayed or exhausted work' => static function (): void {
        $db = new PDO('sqlite::memory:');
        $db->exec("CREATE TABLE jobs(type TEXT, status TEXT COLLATE NOCASE, payload_json TEXT, attempts INT, available_at TEXT)");
        $add = $db->prepare("INSERT INTO jobs VALUES ('billing.renewal_sweep', 'queued', ?, 5, '2099-12-31')");
        $inspect = static fn (): array => WorkerQueueCompatibility::inspect($db, ['billing.renewal_sweep'], ['billing.renewal_sweep']);
        foreach (['[]', '{}', '{"private":"fixture"}', '[0,false,null]'] as $payload) {
            $add->execute([$payload]);
        }
        test_assert_same(true, $inspect()['compatible']);
        $bad = [null, '', '{', 'null', '0', 'false', '"fixture"', '"[]"', '{"fixture":}'];
        foreach ($bad as $payload) {
            $add->execute([$payload]);
        }
        $report = $inspect();
        test_assert_same(false, $report['compatible']);
        test_assert_same(count($bad), $report['invalid_queued_payloads']);
        test_assert_same(0, $report['unsupported_queued']);
        test_assert_true(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'fixture'));
        $db->exec("UPDATE jobs SET status='completed'");
        test_assert_same(true, $inspect()['compatible']);
        $db->exec("INSERT INTO jobs VALUES ('billing.renewal_sweep','RUNNING','{}',1,NULL)");
        test_assert_throws($inspect, RuntimeException::class);
    },
    'Every dispatched job has a reviewed rollback example and unusable targets count once' => static function (): void {
        $cases = (static fn () => require __DIR__ . '/../Fixtures/WorkerQueueTargets.php')();
        $worker = file_get_contents(dirname(__DIR__, 2) . '/bin/worker.php');
        test_assert_true(is_string($worker));
        $types = WorkerQueueCompatibility::jobTypes($worker);
        $covered = array_unique(array_column($cases['valid'], 0));
        sort($types);
        sort($covered);
        test_assert_same($types, $covered);

        $db = new PDO('sqlite::memory:');
        $db->exec("CREATE TABLE jobs(type TEXT, status TEXT, payload_json TEXT)");
        $add = $db->prepare("INSERT INTO jobs VALUES (?, 'queued', ?)");
        $check = static fn (): array => WorkerQueueCompatibility::inspect($db, $types, $types);
        foreach ($cases['valid'] as $job) {
            $add->execute($job);
            test_assert_same(true, $check()['compatible'], $job[0]);
        }
        foreach ($cases['invalid'] as $index => $job) {
            $add->execute($job);
            test_assert_same($index + 1, $check()['invalid_queued_payloads'], $job[0]);
        }
        $report = $check();
        test_assert_same(false, $report['compatible']);
        test_assert_same(0, $report['unsupported_queued']);
        test_assert_true(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'private-queue-value'));
        $db->exec("UPDATE jobs SET status = 'completed'");
        test_assert_same(true, $check()['compatible']);
    },
    'Rollback checks service targets without requiring a legacy owner binding' => static function (): void {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE jobs(type TEXT, status TEXT, payload_json TEXT)');
        $insert = $db->prepare("INSERT INTO jobs VALUES (?, 'queued', ?)");
        $types = ['service.provision', 'service.suspend', 'service.reactivate', 'billing.renewal_sweep'];
        $check = static fn (): array => WorkerQueueCompatibility::inspect($db, $types, $types);
        $insert->execute(['billing.renewal_sweep', '[]']);
        $insert->execute(['service.provision', '{"service_id":1}']);
        $insert->execute(['service.provision', '{"service_id":"9223372036854775807"}']);
        $insert->execute(['service.suspend', '{"service_id":"2","expected_customer_id":3}']);
        $insert->execute(['service.reactivate', '{"service_id":4,"expected_customer_id":"5"}']);
        test_assert_same(true, $check()['compatible']);

        $invalid = ['[]', '{}', '{"service_id":null}', '{"service_id":true}', '{"service_id":0}',
            '{"service_id":-1}', '{"service_id":1.5}', '{"service_id":[]}', '{"service_id":"1private"}',
            '{"service_id":9223372036854775808}', '{"service_id":1,"expected_customer_id":null}',
            '{"service_id":1,"expected_customer_id":"0"}', '{"service_id":1,"expected_customer_id":{}}'];
        foreach ($invalid as $i => $payload) {
            $insert->execute([$types[$i % 3], $payload]);
        }
        $observed = $check();
        test_assert_same(false, $observed['compatible']);
        test_assert_same(count($invalid), $observed['invalid_queued_payloads']);
        test_assert_true(!str_contains(json_encode($observed, JSON_THROW_ON_ERROR), 'private'));
    },
    'Rollback checks backup and repair targets while preserving older metadata jobs' => static function (): void {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE jobs(type TEXT, status TEXT, payload_json TEXT)');
        $insert = $db->prepare("INSERT INTO jobs VALUES (?, 'queued', ?)");
        $types = ['backup.create', 'backup.restore', 'backup.offsite_replicate', 'backup.daily_sweep'];
        $check = static fn (): array => WorkerQueueCompatibility::inspect($db, $types, $types);
        $insert->execute(['backup.daily_sweep', '[]']);
        $insert->execute(['backup.create', '{"backup_id":"9"}']);
        $insert->execute(['backup.create', '{"backup_id":9,"service_id":"1"}']);
        $insert->execute(['backup.restore', '{"backup_id":9,"backup_restore_id":"3"}']);
        $insert->execute(['backup.restore', '{"backup_id":"9","backup_restore_id":3,"recovery_scope":"builder_metadata"}']);
        $insert->execute(['backup.restore', '{"backup_id":9,"backup_restore_id":3,"service_id":1,"recovery_scope":"checked_builder_release"}']);
        $insert->execute(['backup.offsite_replicate', '{"backup_id":9,"replication_id":"4"}']);
        $db->exec("INSERT INTO jobs VALUES ('backup.restore','completed','{}')");
        test_assert_same(true, $check()['compatible']);

        $invalid = [
            ['backup.create', '{"service_id":1}'],
            ['backup.create', '{"backup_id":false}'],
            ['backup.create', '{"backup_id":4,"service_id":"3private"}'],
            ['backup.restore', '{"backup_id":4}'],
            ['backup.restore', '{"backup_restore_id":3}'],
            ['backup.restore', '{"backup_id":4,"backup_restore_id":5.1}'],
            ['backup.restore', '{"backup_id":4,"backup_restore_id":3,"recovery_scope":"checked_builder_release"}'],
            ['backup.restore', '{"backup_id":4,"backup_restore_id":3,"recovery_scope":"BUILDER_METADATA"}'],
            ['backup.restore', '{"backup_id":4,"backup_restore_id":3,"recovery_scope":[]}'],
            ['backup.offsite_replicate', '{"backup_id":4,"replication_id":"04"}'],
            ['backup.offsite_replicate', '{"replication_id":4}'],
        ];
        foreach ($invalid as $i => $params) {
            $insert->execute($params);
            test_assert_same($i + 1, $check()['invalid_queued_payloads']);
        }
        test_assert_same(false, $check()['compatible']);
        test_assert_true(!str_contains(json_encode($check(), JSON_THROW_ON_ERROR), 'private'));
    },
    'Rollback CLI validates the approved bytes before inspecting the queue' => static function (): void {
        $source = dirname(__DIR__, 2);
        $fixture = sys_get_temp_dir() . '/sc-rollback-cli-' . bin2hex(random_bytes(6));
        $files = [
            '/bin/worker-queue-compatibility.php' => '/bin/worker-queue-compatibility.php',
            '/bin/worker.php' => '/bin/worker.php',
            '/src/Services/WorkerQueueCompatibility.php' => '/src/Services/WorkerQueueCompatibility.php',
        ];
        $dirs = ['/bin', '/bootstrap', '/src/Services'];
        mkdir($fixture, 0700);
        try {
            foreach ($dirs as $dir) {
                mkdir($fixture . $dir, 0700, true);
            }
            foreach ($files as $dest => $original) {
                test_assert_true(copy($source . $original, $fixture . $dest));
            }
            file_put_contents($fixture . '/bootstrap/app.php', <<<'BOOT'
<?php
file_put_contents(__DIR__ . '/queried', 'local fixture only');
$db = new PDO('sqlite::memory:');
$db->exec("CREATE TABLE jobs(type TEXT, status TEXT, payload_json TEXT)");
return new class($db) {
    public function __construct(private PDO $pdo) {}
    public function db(): self { return $this; }
    public function pdo(): PDO { return $this->pdo; }
};
BOOT);
            $worker = $fixture . '/bin/worker.php';
            $approved = hash_file('sha256', $worker);
            test_assert_true(is_string($approved));
            $run = static function (array $args) use ($fixture, $worker): array {
                $process = proc_open([PHP_BINARY, $fixture . '/bin/worker-queue-compatibility.php', $worker, ...$args],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                test_assert_true(is_resource($process));
                fclose($pipes[0]);
                $stdout = (string) stream_get_contents($pipes[1]);
                $stderr = (string) stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);

                return [proc_close($process), $stdout, $stderr];
            };
            test_assert_same(64, $run([])[0]);
            test_assert_same(64, $run(['--expect-sha256=not-approved'])[0]);
            test_assert_same(false, is_file($fixture . '/bootstrap/queried'));
            file_put_contents($worker, "\n// A different valid file with the same dispatch.\n", FILE_APPEND);
            [$exit, $stdout, $stderr] = $run(['--expect-sha256=' . $approved]);
            test_assert_same(75, $exit);
            test_assert_same('', $stdout);
            test_assert_true(str_contains($stderr, 'does not match the approved checksum'));
            test_assert_same(false, is_file($fixture . '/bootstrap/queried'));
            $newHash = hash_file('sha256', $worker);
            [$exit, $stdout, $stderr] = $run(['--expect-sha256=' . strtoupper((string) $newHash)]);
            test_assert_same(0, $exit);
            test_assert_same('', $stderr);
            test_assert_true(is_file($fixture . '/bootstrap/queried'));
            $report = json_decode($stdout, true, 16, JSON_THROW_ON_ERROR);
            test_assert_same($newHash, $report['target_worker_sha256']);
            test_assert_same(true, $report['compatible']);
        } finally {
            foreach (array_merge(array_keys($files), ['/bootstrap/app.php', '/bootstrap/queried']) as $path) {
                if (is_file($fixture . $path)) {
                    unlink($fixture . $path);
                }
            }
            foreach (['/src/Services', '/src', '/bootstrap', '/bin', ''] as $path) {
                if (is_dir($fixture . $path)) {
                    rmdir($fixture . $path);
                }
            }
        }
    },
];
