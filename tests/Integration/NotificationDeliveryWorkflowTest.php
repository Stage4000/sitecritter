<?php

declare(strict_types=1);

use App\Application;
use App\Services\NotificationService;
use App\Services\TransactionalEmailService;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    throw new RuntimeException('Notification fixture requires explicit disposable database creation authority.');
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, $user, $password, $options);
$database = 'sc_notification_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $config = ['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password, 'options' => $options]];
    $app = new Application($config);
    $secondApp = new Application($config);
    $pdo = $app->db()->pdo();
    $second = $secondApp->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers (id,name,billing_email,created_at,updated_at)
        VALUES (1,'Synthetic notification owner','',NOW(),NOW())");
    $calls = 0;
    $callback = null;
    $transport = new TransactionalEmailService('mail', 'fixture@example.invalid', 'Synthetic', '',
        static function () use (&$calls, &$callback): bool {
            ++$calls;
            if ($callback !== null) { return $callback(); }
            return true;
        });
    $service = new NotificationService($app, $transport);
    $secondService = new NotificationService($secondApp, $transport);
    $create = static fn (): int => $app->notifications()->notifyCustomer(1, 'fixture', 'Synthetic subject', 'Synthetic message');
    $retry = static function (int $id) use ($app): array {
        $app->queue()->dispatch('notification.deliver', ['notification_id' => $id]);
        $job = $app->queue()->claimNext('synthetic-retry');
        test_assert_true(is_array($job));
        return $job;
    };
    $state = static function (int $id) use ($pdo): string {
        return (string) $pdo->query('SELECT status FROM notifications WHERE id=' . $id)->fetchColumn();
    };
    $missing = static function () use ($pdo, $create, $app, $service, $state): int {
        $pdo->exec("UPDATE customers SET billing_email=''");
        $id = $create();
        $pdo->exec("UPDATE jobs SET max_attempts=1 WHERE status='queued'");
        $job = $app->queue()->claimNext('synthetic-missing-recipient');
        test_assert_true(is_array($job));
        try {
            $service->handleDelivery($job);
            throw new LogicException('Expected missing-recipient refusal.');
        } catch (App\Services\NotificationTransportRefused $error) {
            test_assert_same(true, $app->queue()->fail((int) $job['id'], $error, true, (int) $job['attempt_id']));
        }
        test_assert_same('failed', $state($id));
        $pdo->exec("UPDATE customers SET billing_email='corrected@example.invalid'");
        return $id;
    };

    $id = $missing();
    test_assert_same(0, $calls);
    $job = $retry($id);
    $callback = static function () use ($id, $app, $secondApp, $secondService): bool {
        $app->queue()->dispatch('notification.deliver', ['notification_id' => $id]);
        $overlap = $secondApp->queue()->claimNext('synthetic-overlap');
        test_assert_true(is_array($overlap));
        $secondService->handleDelivery($overlap);
        test_assert_same(true, $secondApp->queue()->complete((int) $overlap['id'], (int) $overlap['attempt_id']));
        return true;
    };
    $service->handleDelivery($job);
    $callback = null;
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    test_assert_same('submitted', $state($id));
    test_assert_same(1, $calls);
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries WHERE notification_id=' . $id)->fetchColumn());
    test_assert_same(null, $pdo->query('SELECT delivered_at FROM notifications WHERE id=' . $id)->fetchColumn());
    $service->handleDelivery($job);
    test_assert_same(1, $calls);
    echo "[PASS] Real queued recipient correction and overlapping second-connection retry submit once and preserve history\n";

    foreach (['no-history', 'different-case', 'prior-unknown'] as $case) {
        $id = $missing();
        if ($case === 'no-history') {
            $pdo->exec('DELETE FROM notification_deliveries WHERE notification_id=' . $id);
        } elseif ($case === 'different-case') {
            $pdo->exec('UPDATE notification_deliveries SET error_message=LOWER(error_message) WHERE notification_id=' . $id);
        } else {
            $pdo->exec("INSERT INTO notification_deliveries (notification_id,channel,status,error_message,attempted_at)
                VALUES ($id,'email','unknown','Unconfirmed',NOW())");
        }
        $job = $retry($id);
        $service->handleDelivery($job);
        test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
        test_assert_same('failed', $state($id));
        test_assert_same(1, $calls);
        echo "[PASS] MariaDB refuses corrected-recipient retry with $case evidence\n";
    }

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-ambiguous');
    test_assert_true(is_array($job));
    $callback = static function (): never { throw new RuntimeException('Synthetic private callback diagnostic'); };
    $service->handleDelivery($job);
    $callback = null;
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    test_assert_same('unknown', $state($id));
    $before = $calls;
    $job = $retry($id);
    $service->handleDelivery($job);
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    test_assert_same($before, $calls);
    test_assert_same('The notification transport outcome could not be confirmed.',
        $pdo->query('SELECT error_message FROM notification_deliveries WHERE notification_id=' . $id)->fetchColumn());
    echo "[PASS] Ambiguous transport remains unknown on an explicit fresh job without leaking diagnostics\n";

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-write-failure');
    test_assert_true(is_array($job));
    $pdo->exec("CREATE TRIGGER reject_notification_history BEFORE INSERT ON notification_deliveries
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic persistence fault'");
    test_assert_throws(static fn () => $service->handleDelivery($job), RuntimeException::class, 'storage could not be confirmed');
    test_assert_same('submitting', $state($id));
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries WHERE notification_id=' . $id)->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_notification_history');
    $before = $calls;
    $secondService->handleDelivery($job);
    test_assert_same($before, $calls);
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    echo "[PASS] Post-transport history fault rolls back result and retains the committed send fence across connections\n";

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-contended');
    test_assert_true(is_array($job));
    $second->beginTransaction();
    $second->query('SELECT id FROM notifications WHERE id=' . $id . ' FOR UPDATE')->fetchColumn();
    try {
        $pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
        test_assert_throws(static fn () => $service->handleDelivery($job), RuntimeException::class, 'storage could not be confirmed');
        test_assert_same($before, $calls);
        test_assert_same('queued', $state($id));
    } finally {
        $second->rollBack();
    }
    $service->handleDelivery($job);
    test_assert_same('submitted', $state($id));
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    echo "[PASS] A competing notification row lock denies transport before effects and permits a clean retry\n";

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-nontransactional');
    test_assert_true(is_array($job));
    $before = $calls;
    $pdo->exec('ALTER TABLE notification_deliveries DROP FOREIGN KEY fk_notification_deliveries_notification');
    $pdo->exec('ALTER TABLE notification_deliveries ENGINE=MyISAM');
    test_assert_throws(static fn () => $service->handleDelivery($job), RuntimeException::class, 'storage could not be confirmed');
    test_assert_same($before, $calls);
    test_assert_same('queued', $state($id));
    echo "[PASS] Nontransactional history storage refuses before a send claim or transport call\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    if (isset($second) && $second->inTransaction()) { $second->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
