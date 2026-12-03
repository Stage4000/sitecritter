<?php

declare(strict_types=1);

use App\Application;
use App\Services\ForumCategoryFilters;

require dirname(__DIR__) . '/bootstrap.php';
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_forum_directory_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $app = new Application(['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]]]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic customer','fixture@example.invalid',NOW(),NOW()),(2,'Other customer','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'); INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Second site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'First','/synthetic-unused','draft','{}',1,NOW(),NOW()),(21,11,'Second','/synthetic-unused-second','draft','{}',1,NOW(),NOW())");
    $service = $app->forumCategories();
    for ($n = 1; $n <= 55; ++$n) {
        $saved = $service->save(1, 10, 1, null, null, 'Guide ' . $n, '');
        if ($n % 2 === 1) { $service->setArchived(1, 10, 1, $saved['id'], 1, true); }
    }
    foreach (['100% exact', 'under_score', 'Bang! exact', 'Path\\part', 'Été 東京'] as $name) {
        $service->save(1, 10, 1, null, null, $name, '');
    }
    $service->save(1, 11, 1, null, null, 'Guide foreign site', '');
    $rows = static fn (): array => $pdo->query('SELECT * FROM forum_categories ORDER BY id')->fetchAll();
    $before = $rows();
    $sqlMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    foreach (array_unique([$sqlMode, trim($sqlMode . ',NO_BACKSLASH_ESCAPES', ',')]) as $mode) {
        $pdo->exec('SET SESSION sql_mode=' . $pdo->quote($mode));
        foreach (['%' => '100% exact', '_' => 'under_score', '!' => 'Bang! exact', '\\' => 'Path\\part', '東京' => 'Été 東京'] as $query => $name) {
            test_assert_same([$name], array_column($service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput($query))['categories'], 'name'));
        }
        test_assert_same([], $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput("%' OR 1=1 --"))['categories']);
        $first = $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'active'));
        test_assert_same(range(54, 6, -2), array_column($first['categories'], 'id'));
        test_assert_same(6, $first['nextBefore']);
        $older = $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'active', 6));
        test_assert_same([4, 2], array_column($older['categories'], 'id'));
        test_assert_same(null, $older['nextBefore']);
        test_assert_same(range(55, 7, -2), array_column($service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'archived'))['categories'], 'id'));
        test_assert_same([], $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('foreign'))['categories']);
        test_assert_same([], $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput(['invalid']))['categories']);
    }
    test_assert_throws(fn () => $service->workspace(2, 10, null, null, ForumCategoryFilters::fromInput('Guide')), DomainException::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
    test_assert_throws(fn () => $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput(['invalid'])), DomainException::class);
    test_assert_same($before, $rows(), 'Directory reads never change saved category data');
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    echo "[PASS] MariaDB literal Unicode name and status filters run before scoped pagination in both SQL escape modes\n";
    echo "[PASS] Invalid input and foreign or unenrolled sites expose no broad category records\n";
    echo "[PASS] Directory reads preserve all saved categories and never queue or publish\n";
    echo "Passed: 3; Failed: 0\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
