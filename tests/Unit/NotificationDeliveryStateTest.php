<?php

declare(strict_types=1);

use App\Application;
use App\Services\NotificationService;
use App\Services\TransactionalEmailService;

/** @return array{Application, PDO} */
function notification_delivery_state_fixture(string $directory): array
{
    $app = new Application([
        'db' => [
            'dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null,
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        ],
        'paths' => ['storage' => $directory],
        'notifications' => ['email_transport' => 'log'],
    ]);
    $pdo = $app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-11-16 12:00:00');
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, billing_email TEXT);
        CREATE TABLE notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT,
            subject TEXT, message TEXT, status TEXT, delivered_at TEXT);
        CREATE TABLE notification_deliveries (id INTEGER PRIMARY KEY, notification_id INTEGER,
            channel TEXT, status TEXT, provider TEXT, provider_reference TEXT, error_message TEXT,
            attempted_at TEXT);
        INSERT INTO customers VALUES (1, \'owner@example.test\');
        INSERT INTO notifications VALUES (1, 1, \'email\', \'Synthetic notice\', \'Fixture message\', \'queued\', NULL);');
    return [$app, $pdo];
}

return [
    'notification log transport is recorded locally without claiming email delivery or replaying' => static function (): void {
        $directory = sys_get_temp_dir() . '/notification-state-' . bin2hex(random_bytes(8));
        try {
            [$app, $pdo] = notification_delivery_state_fixture($directory);
            $job = ['payload' => ['notification_id' => 1], 'attempts' => 1, 'max_attempts' => 5];
            $app->notifications()->handleDelivery($job);
            $record = $pdo->query('SELECT * FROM notifications WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
            test_assert_same('logged', $record['status']);
            test_assert_same(null, $record['delivered_at']);
            $attempt = $pdo->query('SELECT * FROM notification_deliveries')->fetch(PDO::FETCH_ASSOC);
            test_assert_same('logged', $attempt['status']);
            test_assert_same('log', $attempt['provider']);
            $app->notifications()->handleDelivery($job);
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
            test_assert_count(1, file($directory . '/transactional-email.log', FILE_IGNORE_NEW_LINES) ?: []);
        } finally {
            if (is_file($directory . '/transactional-email.log')) { unlink($directory . '/transactional-email.log'); }
            if (is_dir($directory)) { rmdir($directory); }
        }
    },
    'notification mail acceptance is submitted rather than delivered and does not send twice' => static function (): void {
        [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
        $calls = 0;
        $email = new TransactionalEmailService('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
            $calls++;
            return true;
        });
        $notifications = new NotificationService($app, $email);
        $job = ['payload' => ['notification_id' => 1], 'attempts' => 1, 'max_attempts' => 5];
        $notifications->handleDelivery($job);
        $record = $pdo->query('SELECT * FROM notifications WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('submitted', $record['status']);
        test_assert_same(null, $record['delivered_at']);
        $attempt = $pdo->query('SELECT * FROM notification_deliveries')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('submitted', $attempt['status']);
        test_assert_same('php-mail', $attempt['provider']);
        $notifications->handleDelivery($job);
        test_assert_same(1, $calls);
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
    },
    'notification mail failure retains bounded retry states' => static function (): void {
        [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
        $calls = 0;
        $email = new TransactionalEmailService('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
            $calls++;
            return false;
        });
        $notifications = new NotificationService($app, $email);
        foreach ([1 => 'queued', 5 => 'failed'] as $attempt => $expected) {
            test_assert_throws(static fn () => $notifications->handleDelivery([
                'payload' => ['notification_id' => 1], 'attempts' => $attempt, 'max_attempts' => 5,
            ]), RuntimeException::class, 'failed to send');
            test_assert_same($expected, $pdo->query('SELECT status FROM notifications WHERE id = 1')->fetchColumn());
        }
        test_assert_same(2, $calls);
        test_assert_same(2, (int) $pdo->query("SELECT COUNT(*) FROM notification_deliveries WHERE status = 'failed'")->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT delivered_at FROM notifications WHERE id = 1')->fetchColumn());
        $notifications->handleDelivery(['payload' => ['notification_id' => 1]]);
        test_assert_same(2, $calls);
    },
    'an overlapping notification invocation cannot claim an in-flight transport' => static function (): void {
        [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
        $job = ['payload' => ['notification_id' => 1], 'attempts' => 1, 'max_attempts' => 5];
        $calls = 0;
        $service = null;
        $email = new TransactionalEmailService('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls, &$service, $pdo, $job): bool {
            ++$calls;
            test_assert_same('submitting', $pdo->query('SELECT status FROM notifications WHERE id = 1')->fetchColumn());
            if ($calls === 1) { $service->handleDelivery($job); }
            return true;
        });
        $service = new NotificationService($app, $email);
        $service->handleDelivery($job);
        test_assert_same(1, $calls);
        test_assert_same('submitted', $pdo->query('SELECT status FROM notifications WHERE id = 1')->fetchColumn());
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
    },
    'a result write failure rolls back history and leaves a notification send fenced during replay' => static function (): void {
        [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
        $job = ['payload' => ['notification_id' => 1], 'attempts' => 1, 'max_attempts' => 5];
        $calls = 0;
        $email = new TransactionalEmailService('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
            ++$calls;
            return true;
        });
        $pdo->exec("CREATE TRIGGER reject_delivery_history BEFORE INSERT ON notification_deliveries
            BEGIN SELECT RAISE(ABORT, 'fixture result persistence failed'); END");
        $service = new NotificationService($app, $email);
        test_assert_throws(static fn () => $service->handleDelivery($job), RuntimeException::class, 'storage could not be confirmed');
        test_assert_same('submitting', $pdo->query('SELECT status FROM notifications WHERE id = 1')->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT delivered_at FROM notifications WHERE id = 1')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
        $pdo->exec('DROP TRIGGER reject_delivery_history');
        $service->handleDelivery(array_replace($job, ['attempts' => 2]));
        test_assert_same(1, $calls);
        test_assert_same('submitting', $pdo->query('SELECT status FROM notifications WHERE id = 1')->fetchColumn());
    },
    'an ambiguous transport result is recorded generically and kept out of retries' => static function (): void {
        [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
        $job = ['payload' => ['notification_id' => 1], 'attempts' => 1, 'max_attempts' => 5];
        $calls = 0;
        $email = new TransactionalEmailService('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): never {
            ++$calls;
            throw new RuntimeException('Synthetic private callback detail');
        });
        $service = new NotificationService($app, $email);
        $service->handleDelivery($job);
        $service->handleDelivery(array_replace($job, ['attempts' => 2]));
        test_assert_same(1, $calls);
        test_assert_same('unknown', $pdo->query('SELECT status FROM notifications WHERE id = 1')->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT delivered_at FROM notifications WHERE id = 1')->fetchColumn());
        $attempt = $pdo->query('SELECT * FROM notification_deliveries')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('unknown', $attempt['status']);
        test_assert_same('The notification transport outcome could not be confirmed.', $attempt['error_message']);
    },
    'notification replay preserves historical delivered records and in-app logged records' => static function (): void {
        foreach (['delivered', 'logged', 'submitted'] as $status) {
            [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
            $pdo->prepare('UPDATE notifications SET status = :status, delivered_at = :time')->execute([
                'status' => $status, 'time' => $status === 'delivered' ? '2026-01-01 00:00:00' : null,
            ]);
            if ($status === 'logged') { $pdo->exec("UPDATE notifications SET channel = 'in_app'"); }
            $pdo->exec('DELETE FROM customers');
            $app->notifications()->handleDelivery(['payload' => ['notification_id' => 1]]);
            test_assert_same($status, $pdo->query('SELECT status FROM notifications')->fetchColumn());
            test_assert_same($status === 'delivered' ? '2026-01-01 00:00:00' : null,
                $pdo->query('SELECT delivered_at FROM notifications')->fetchColumn());
            test_assert_same($status, $app->notifications()->recentForCustomer(1)[0]['status']);
            test_assert_count(0, $app->notifications()->recentForCustomer(2));
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
        }
    },
];
