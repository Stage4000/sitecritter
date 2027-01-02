<?php

declare(strict_types=1);

use App\Services\WebsiteSetupProgress as Progress;
use Tests\Support\HostingRuntimeApplication;

require_once dirname(__DIR__) . '/Support/HostingRuntimeFixture.php';

return [
    'Setup progress reads only a current customer binding and never looks behind a superseding intent' => static function (): void {
        $app = new HostingRuntimeApplication(sys_get_temp_dir(), false);
        $pdo = $app->db()->pdo();
        $service = $pdo->query('SELECT * FROM services WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $read = static fn() => Progress::forOwner($pdo, $service, 1);
        $pdo->exec("UPDATE jobs SET status='failed', attempts=5, last_error='PRIVATE'");
        test_assert_same(Progress::Stopped, $read());
        test_assert_same(null, Progress::forOwner($pdo, $service, 2));
        foreach ([['status' => 'active'], ['status' => 'runtime_ready'], ['status' => 'reactivating'],
            ['status' => 'awaiting_payment'], ['service_type' => 'email_service'], ['suspension_reason' => 'PRIVATE'],
            ['parent_hold_service_id' => 7], ['recorded_website_hold' => true]] as $change) {
            test_assert_same(null, Progress::forOwner($pdo, $change + $service, 1));
        }
        $bound = ['service_id' => 1, 'expected_customer_id' => 1];
        $app->queue()->dispatch('service.provision', ['service_id' => 2, 'expected_customer_id' => 2]);
        test_assert_same(Progress::Stopped, $read());
        foreach ([['service.suspend', $bound], ['service.reactivate', $bound],
            ['service.provision', ['service_id' => 1]], ['service.provision', ['expected_customer_id' => 2] + $bound]] as [$type, $payload]) {
            $pdo->beginTransaction();
            $app->queue()->dispatch($type, $payload);
            test_assert_same(Progress::Unconfirmed, $read());
            $pdo->rollBack();
        }
        $pdo->exec("UPDATE services SET customer_id=2 WHERE id=1");
        test_assert_same(Progress::Unconfirmed, $read());
        test_assert_same(Progress::Unconfirmed, Progress::forOwner($pdo, ['customer_id' => 2] + $service, 2));
    },
    'Setup distinguishes available retries from exhausted work and missing observations' => static function (): void {
        $app = new HostingRuntimeApplication(sys_get_temp_dir(), false);
        $pdo = $app->db()->pdo();
        $service = $pdo->query('SELECT * FROM services WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $read = static fn() => Progress::forOwner($pdo, $service, 1);
        foreach ([
            ['queued', 0, Progress::Waiting], ['queued', 1, Progress::Retry],
            ['queued', 5, Progress::Stopped], ['running', 5, Progress::Running],
            ['completed', 5, Progress::Unconfirmed], ['failed', 1, Progress::Stopped],
        ] as [$status, $attempts, $expected]) {
            $pdo->prepare('UPDATE jobs SET status=?, attempts=? WHERE id=10')->execute([$status, $attempts]);
            test_assert_same($expected, $read());
        }
        $pdo->exec("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i+1 FROM n WHERE i<512)
            INSERT INTO jobs(type,status,payload_json) SELECT 'backup.create','queued','{}' FROM n");
        test_assert_same(Progress::Unconfirmed, $read());
        $pdo->exec('DROP TABLE jobs');
        test_assert_same(Progress::Unconfirmed, $read());
    },
];
