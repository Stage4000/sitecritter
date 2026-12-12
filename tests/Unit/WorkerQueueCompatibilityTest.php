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
            'types'=>['dns.sync_zone'=>1]], $report);
        test_assert_same($before, $pdo->query('SELECT * FROM jobs')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_true(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'secret'));
        $pdo->exec("UPDATE jobs SET status='completed' WHERE type='foreign.secret' OR status='running'");
        test_assert_same(false, WorkerQueueCompatibility::inspect($pdo, $current, ['ssl.request'])['compatible']);
        test_assert_same(true, WorkerQueueCompatibility::inspect($pdo, $current, $current)['compatible']);
    },
];
