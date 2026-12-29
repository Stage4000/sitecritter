<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';

use App\Application;
use App\Services\NotificationService;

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
    'missing notification recipients record retries and final failure without sending' => static function (): void {
        foreach ([null, '', '   '] as $address) {
            [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
            if ($address === null) {
                $pdo->exec('DELETE FROM customers');
            } else {
                $pdo->prepare('UPDATE customers SET billing_email = ?')->execute([$address]);
            }
            $calls = 0;
            $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
                $calls++;
                return true;
            });
            $notifications = new NotificationService($app, $email);
            foreach ([1 => 'queued', 5 => 'failed'] as $attempt => $expected) {
                test_assert_throws(static fn () => $notifications->handleDelivery([
                    'payload' => ['notification_id' => 1], 'attempts' => $attempt, 'max_attempts' => 5,
                ]), RuntimeException::class, 'requires a customer billing email');
                test_assert_same($expected, $pdo->query('SELECT status FROM notifications')->fetchColumn());
            }
            test_assert_same(0, $calls);
            $records = $pdo->query('SELECT * FROM notification_deliveries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_count(2, $records);
            foreach ($records as $record) {
                test_assert_same('failed', $record['status']);
                test_assert_same(null, $record['provider']);
                test_assert_same('Notification delivery requires a customer billing email.', $record['error_message']);
            }
            test_assert_same(null, $pdo->query('SELECT delivered_at FROM notifications')->fetchColumn());
            $pdo->exec("INSERT OR REPLACE INTO customers VALUES (1, 'corrected@example.test')");
            $notifications->handleDelivery(['payload' => ['notification_id' => 1], 'attempts' => 1]);
            test_assert_same('submitted', $pdo->query('SELECT status FROM notifications')->fetchColumn());
            test_assert_same(1, $calls);
            test_assert_same(3, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
        }
    },
    'Queued mailbox setup failures are sent only while the exact mailbox still needs setup review' => static function (): void {
        foreach ([
            ['active','2026-11-16 11:59:00',1,9,'2026-11-16 11:00:00','queued','superseded'],
            ['failed',null,2,9,'2026-11-16 11:00:00','queued','superseded'],
            ['failed',null,1,99,'2026-11-16 11:00:00','queued','superseded'],
            ['failed',null,1,null,'2026-11-16 12:00:01','queued','superseded'],
            ['failed','2026-11-16 11:59:00',1,9,'2026-11-16 11:00:00','queued','superseded'],
            ['failed',null,1,9,'2026-11-16 11:00:00','queued','submitted'],
            ['failed',null,1,null,'2026-11-16 11:00:00','queued','submitted'],
            ['active','2026-11-16 11:59:00',1,9,'2026-11-16 11:00:00','unknown','unknown'],
        ] as [$mailboxStatus,$provisioned,$owner,$boundId,$created,$initial,$expected]) {
            [$app,$pdo]=notification_delivery_state_fixture(sys_get_temp_dir());
            $pdo->exec("ALTER TABLE notifications ADD COLUMN event_type TEXT; ALTER TABLE notifications ADD COLUMN context_json TEXT;
                ALTER TABLE notifications ADD COLUMN created_at TEXT;
                CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,parent_hold_service_id INTEGER,parent_service_id INTEGER,suspension_reason TEXT);
                CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT);
                CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,email_address TEXT,status TEXT,created_at TEXT,provisioned_at TEXT,service_hold INTEGER NOT NULL DEFAULT 0);");
            $pdo->prepare("INSERT INTO services VALUES(17,?,'email_service','active',NULL,NULL,NULL)")->execute([$owner]);
            $pdo->prepare("INSERT INTO domains VALUES(18,17,?,'example.invalid')")->execute([$owner]);
            $pdo->prepare("INSERT INTO mailboxes VALUES(9,17,18,'confirmed@example.invalid',?,?,?,0)")->execute([$mailboxStatus,$created,$provisioned]);
            $context=['service_id'=>17,'email_address'=>'confirmed@example.invalid'];
            if($boundId!==null)$context['mailbox_id']=$boundId;
            $pdo->prepare("UPDATE notifications SET status=?,event_type='email.mailbox_failed',created_at='2026-11-16 12:00:00',context_json=?")
                ->execute([$initial,json_encode($context,JSON_THROW_ON_ERROR)]);
            $calls=0;
            $transport=\Tests\Support\SyntheticMail::notices('mail','sender@example.test','Fixture','',static function () use (&$calls):bool {++$calls;return true;});
            $service=new NotificationService($app,$transport);
            $job=['payload'=>['notification_id'=>1],'attempts'=>1];
            $service->handleDelivery($job); $service->handleDelivery($job);
            test_assert_same($expected,$pdo->query('SELECT status FROM notifications')->fetchColumn());
            test_assert_same($expected==='submitted'?1:0,$calls);
            test_assert_same($expected==='unknown'?0:1,(int)$pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
            if($expected==='superseded') {
                test_assert_same('superseded',$pdo->query('SELECT status FROM notification_deliveries')->fetchColumn());
                test_assert_same(null,$pdo->query('SELECT provider FROM notification_deliveries')->fetchColumn());
            }
        }
    },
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
    'failed recipient preflight needs a fresh first attempt and a valid corrected address' => static function (): void {
        foreach ([[null, 'corrected@example.test'], [2, 'corrected@example.test'], [1, ''], [1, 'invalid']] as [$attempt, $address]) {
            [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
            $pdo->exec("UPDATE customers SET billing_email = ''");
            $calls = 0;
            $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
                ++$calls;
                return true;
            });
            $service = new NotificationService($app, $email);
            test_assert_throws(static fn () => $service->handleDelivery([
                'payload' => ['notification_id' => 1], 'attempts' => 5, 'max_attempts' => 5,
            ]), RuntimeException::class);
            $pdo->prepare('UPDATE customers SET billing_email = ?')->execute([$address]);
            $job = ['payload' => ['notification_id' => 1]];
            if ($attempt !== null) { $job['attempts'] = $attempt; }
            $service->handleDelivery($job);
            test_assert_same(0, $calls);
            test_assert_same('failed', $pdo->query('SELECT status FROM notifications')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
        }
    },
    'recipient correction never reopens terminal uncertain or unsupported delivery history' => static function (): void {
        foreach (['no-history', 'unknown', 'submitted', 'logged', 'provider', 'reference', 'different-error', 'channel', 'earlier-unknown', 'submitting-state', 'unknown-state', 'submitted-state'] as $case) {
            [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
            $pdo->exec("UPDATE customers SET billing_email = ''");
            $calls = 0;
            $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
                ++$calls;
                return true;
            });
            $service = new NotificationService($app, $email);
            test_assert_throws(static fn () => $service->handleDelivery([
                'payload' => ['notification_id' => 1], 'attempts' => 5,
            ]), RuntimeException::class);
            $pdo->exec("UPDATE customers SET billing_email = 'corrected@example.test'");
            match ($case) {
                'no-history' => $pdo->exec('DELETE FROM notification_deliveries'),
                'unknown', 'submitted', 'logged' => $pdo->prepare('UPDATE notification_deliveries SET status = ?')->execute([$case]),
                'provider' => $pdo->exec("UPDATE notification_deliveries SET provider = 'php-mail'"),
                'reference' => $pdo->exec("UPDATE notification_deliveries SET provider_reference = 'prior-send'"),
                'different-error' => $pdo->exec("UPDATE notification_deliveries SET error_message = 'Other failure'"),
                'channel' => $pdo->exec("UPDATE notification_deliveries SET channel = 'in_app'"),
                'earlier-unknown' => $pdo->exec("INSERT INTO notification_deliveries
                    (notification_id, channel, status, error_message) VALUES (1, 'email', 'unknown', 'Unconfirmed')"),
                default => $pdo->prepare('UPDATE notifications SET status = ?')->execute([substr($case, 0, -6)]),
            };
            $state = $pdo->query('SELECT status FROM notifications')->fetchColumn();
            $count = (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn();
            $service->handleDelivery(['payload' => ['notification_id' => 1], 'attempts' => 1]);
            test_assert_same(0, $calls, $case);
            test_assert_same($state, $pdo->query('SELECT status FROM notifications')->fetchColumn(), $case);
            test_assert_same($count, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn(), $case);
        }
    },
    'overlapping explicit corrected-recipient retries share one committed send claim' => static function (): void {
        [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
        $pdo->exec("UPDATE customers SET billing_email = ''");
        $calls = 0;
        $service = null;
        $retry = ['payload' => ['notification_id' => 1], 'attempts' => 1];
        $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls, &$service, $retry): bool {
            ++$calls;
            $service->handleDelivery($retry);
            return true;
        });
        $service = new NotificationService($app, $email);
        test_assert_throws(static fn () => $service->handleDelivery([
            'payload' => ['notification_id' => 1], 'attempts' => 5,
        ]), RuntimeException::class);
        $pdo->exec("UPDATE customers SET billing_email = 'corrected@example.test'");
        $service->handleDelivery($retry);
        test_assert_same(1, $calls);
        test_assert_same('submitted', $pdo->query('SELECT status FROM notifications')->fetchColumn());
        test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries')->fetchColumn());
    },
    'notification mail acceptance is submitted rather than delivered and does not send twice' => static function (): void {
        [$app, $pdo] = notification_delivery_state_fixture(sys_get_temp_dir());
        $calls = 0;
        $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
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
        $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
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
        $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls, &$service, $pdo, $job): bool {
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
        $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): bool {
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
        $email = \Tests\Support\SyntheticMail::notices('mail', 'sender@example.test', 'Fixture', '', static function () use (&$calls): never {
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
