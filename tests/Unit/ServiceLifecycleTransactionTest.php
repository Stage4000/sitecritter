<?php
declare(strict_types=1);

use App\Services\ServiceLifecycleTransaction;

return [
    'Lifecycle transaction commits state and event together' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO services VALUES(1,'queued'); CREATE TABLE events(message TEXT)");
        $result = ServiceLifecycleTransaction::run($pdo, 1, static function (array $service) use ($pdo): int {
            test_assert_same('queued', $service['status']);
            $pdo->exec("UPDATE services SET status='active' WHERE id=1; INSERT INTO events VALUES('active')");
            return 42;
        });
        test_assert_same(42, $result);
        test_assert_same('active', $pdo->query('SELECT status FROM services')->fetchColumn());
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
        test_assert_same(false, $pdo->inTransaction());
    },
    'Lifecycle transaction rolls back partial result and remains retryable' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO services VALUES(1,'queued'); CREATE TABLE events(message TEXT)");
        test_assert_throws(static fn() => ServiceLifecycleTransaction::run($pdo, 1, static function () use ($pdo): void {
            $pdo->exec("UPDATE services SET status='active'; INSERT INTO events VALUES('active')");
            throw new RuntimeException('Synthetic publication failure');
        }), RuntimeException::class, 'Synthetic');
        test_assert_same('queued', $pdo->query('SELECT status FROM services')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
        ServiceLifecycleTransaction::run($pdo, 1, static fn() => $pdo->exec("UPDATE services SET status='active'"));
        test_assert_same('active', $pdo->query('SELECT status FROM services')->fetchColumn());
    },
    'Lifecycle transaction rejects missing service before callback' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE services(id INTEGER PRIMARY KEY,status TEXT)');
        $called = false;
        test_assert_throws(static fn() => ServiceLifecycleTransaction::run($pdo, 99, static function () use (&$called): void { $called = true; }), RuntimeException::class);
        test_assert_same(false, $called);
        test_assert_same(false, $pdo->inTransaction());
    },
    'Lifecycle transaction leaves explicit caller transaction ownership intact' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO services VALUES(1,'queued')");
        $pdo->beginTransaction();
        test_assert_throws(static fn() => ServiceLifecycleTransaction::run($pdo, 1, static function (): void {}), RuntimeException::class);
        test_assert_same(true, $pdo->inTransaction());
        ServiceLifecycleTransaction::run($pdo, 1, static fn() => $pdo->exec("UPDATE services SET status='active'"), true);
        test_assert_same(true, $pdo->inTransaction());
        $pdo->rollBack();
        test_assert_same('queued', $pdo->query('SELECT status FROM services')->fetchColumn());
    },
];
