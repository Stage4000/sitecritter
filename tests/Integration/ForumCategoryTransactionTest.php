<?php

declare(strict_types=1);

use App\Application;
use App\Services\ForumCategoryConflict;
use App\Services\ForumWritePermissionChanged;

require dirname(__DIR__) . '/bootstrap.php';
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER'); $password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_forum_category_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`'); $passed = 0;
try {
    $app = new Application(['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) { $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql); }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic customer','fixture@example.invalid',NOW(),NOW()),(2,'Other customer','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Second site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'First','/synthetic-unused','draft','{}',1,NOW(),NOW()),(21,11,'Second','/synthetic-unused-second','draft','{}',1,NOW(),NOW())");
    $categories = $app->forumCategories(); $second = new Application($app->config()); $other = $second->forumCategories();
    $created = $categories->save(1, 10, 1, null, null, 'First', ''); $id = $created['id'];
    test_assert_same(['id' => $id, 'revision' => 1, 'name' => 'First', 'description' => ''], $created);
    $receipt = $categories->save(1, 10, 1, $id, 1, '  Updated  ', " First\r\nSecond ");
    test_assert_same(['id' => $id, 'revision' => 2, 'name' => 'Updated', 'description' => "First\nSecond"], $receipt);
    test_assert_same($receipt['revision'], $other->workspace(1, 10, $id)['category']['revision']);
    echo "[PASS] MariaDB category receipts describe committed canonical fields visible to a second connection\n"; ++$passed;

    $rows = static fn (): array => $pdo->query('SELECT * FROM forum_categories ORDER BY id')->fetchAll(); $before = $rows();
    test_assert_throws(fn () => $other->save(1, 10, 1, $id, 1, 'Lost update', ''), ForumCategoryConflict::class);
    test_assert_same($before, $rows());
    echo "[PASS] MariaDB strict stale revisions cannot repeat or overwrite the category\n"; ++$passed;

    $pdo->exec("CREATE TRIGGER deny_category_update BEFORE UPDATE ON forum_categories FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic category failure'");
    try { test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Not saved', ''), PDOException::class); }
    finally { $pdo->exec('DROP TRIGGER deny_category_update'); }
    test_assert_same($before, $rows()); test_assert_true(!$second->db()->pdo()->inTransaction());
    echo "[PASS] MariaDB category storage failure emits no receipt and rolls back the transaction\n"; ++$passed;

    $second->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach (['SELECT id FROM users WHERE id=1 FOR UPDATE', 'SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE', 'SELECT id FROM forum_categories WHERE id=' . $id . ' FOR UPDATE'] as $lock) {
        $pdo->beginTransaction();
        try { $pdo->query($lock)->fetchAll(); test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Blocked write', ''), PDOException::class); }
        finally { $pdo->rollBack(); }
        test_assert_same($before, $rows());
    }
    echo "[PASS] MariaDB actor role and category contention refuse unconfirmed writes\n"; ++$passed;

    foreach (['UPDATE users SET is_active=0 WHERE id=1', 'UPDATE users SET customer_id=2 WHERE id=1', 'DELETE FROM user_roles WHERE user_id=1', 'INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())'] as $change) {
        $pdo->exec($change); test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Denied write', ''), ForumWritePermissionChanged::class);
        $pdo->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW())');
    }
    test_assert_same($before, $rows());
    echo "[PASS] MariaDB committed authority changes preserve category data\n"; ++$passed;

    test_assert_throws(fn () => $other->save(1, 11, 1, $id, 2, 'Wrong site', ''), ForumCategoryConflict::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
    test_assert_throws(fn () => $other->save(1, 10, 1, $id, 2, 'Revoked site', ''), ForumCategoryConflict::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20'); test_assert_same($before, $rows());
    echo "[PASS] MariaDB website and enrollment scope remain enforced by the category update\n"; ++$passed;

    $other->setArchived(1, 10, 1, $id, 2, true);
    $archivedReceipt = $categories->save(1, 10, 1, $id, 3, 'Archived details', 'Still archived');
    test_assert_same(4, $archivedReceipt['revision']); test_assert_same(true, $other->workspace(1, 10, $id)['category']['archived']);
    $other->setArchived(1, 10, 1, $id, 4, false); test_assert_same(false, $categories->workspace(1, 10, $id)['category']['archived']);
    echo "[PASS] MariaDB edit receipts advance the separate archive and restore revisions correctly\n"; ++$passed;

    foreach (['forum_threads', 'jobs'] as $table) { test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn()); }
    test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    echo "[PASS] MariaDB category saves do not create threads jobs or publication\n"; ++$passed;
    echo 'Passed: ' . $passed . "; Failed: 0\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
