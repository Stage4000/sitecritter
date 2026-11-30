<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderSettingsTransaction;
use App\Services\BuilderDraftTransaction;
use App\Services\CheckedBuilderReleaseBackup;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_settings_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$passed = 0;
try {
    $app = new Application(['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'paths' => ['uploads' => '/synthetic-unused-uploads']]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers (id,name,billing_email,created_at,updated_at) VALUES (1,'Synthetic customer','fixture@example.invalid',NOW(),NOW());
        INSERT INTO products (id,name,service_type,created_at,updated_at) VALUES (1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans (id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES (1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES (10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites (id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES (20,10,'Initial','/synthetic-no-files-written','draft','{}',1,NOW(),NOW())");
    $input = ['website_name' => 'Committed name', 'footer_text' => 'Committed footer'];
    $app->builder()->updateWebsiteSettings(1, 10, $input, null);
    test_assert_same('Committed name', $pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='website_settings_updated'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.website_settings_updated'")->fetchColumn());
    test_assert_same(false, $pdo->inTransaction());
    echo "[PASS] MariaDB settings metadata event and audit commit together\n"; $passed++;

    foreach (['websites' => 'UPDATE', 'service_events' => 'INSERT', 'audit_logs' => 'INSERT'] as $table => $operation) {
        $pdo->exec("DELETE FROM service_events; DELETE FROM audit_logs; UPDATE websites SET name='Initial',theme_json='{}' WHERE id=20");
        $pdo->exec('CREATE TRIGGER reject_settings BEFORE ' . $operation . ' ON ' . $table . " FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic settings failure'");
        test_assert_throws(static fn () => $app->builder()->updateWebsiteSettings(1, 10, $input, null), PDOException::class);
        test_assert_same('Initial', $pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn());
        test_assert_same('{}', $pdo->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        test_assert_same(false, $pdo->inTransaction());
        $pdo->exec('DROP TRIGGER reject_settings');
        echo '[PASS] MariaDB ' . $table . " fault rolls back every settings write\n"; $passed++;
    }

    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO service_events(service_id,event_type,message,created_at) VALUES (10,'caller_work','Unrelated caller work',NOW())");
    test_assert_throws(static fn () => $app->builder()->updateWebsiteSettings(1, 10, $input, null), RuntimeException::class);
    test_assert_true($pdo->inTransaction());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_same('Initial', $pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn());
    $pdo->rollBack();
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    echo "[PASS] MariaDB ambient transaction remains owned by its caller\n"; $passed++;

    $draftPeer = new PDO($dsn . ';dbname=' . $database, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $draftPeer->exec('SET SESSION lock_wait_timeout = 1');
    $draftProbe = 'ALTER TABLE website_page_revisions ADD COLUMN draft_mdl_probe INT NULL';
    BuilderDraftTransaction::run($pdo, static function () use ($draftPeer, $draftProbe): void {
        test_assert_throws(static fn () => $draftPeer->exec($draftProbe), PDOException::class, 'Lock wait timeout');
    });
    $draftPeer->exec($draftProbe);
    echo "[PASS] Builder draft schema remains pinned until the transaction completes\n"; $passed++;

    $pdo->exec('ALTER TABLE audit_logs DROP FOREIGN KEY fk_audit_logs_actor; ALTER TABLE audit_logs ENGINE=MyISAM');
    $draftCalled = false;
    test_assert_throws(static function () use ($pdo, &$draftCalled): void {
        BuilderDraftTransaction::run($pdo, static function () use (&$draftCalled): void {
            $draftCalled = true;
        });
    }, RuntimeException::class, 'require InnoDB');
    test_assert_same(false, $draftCalled);
    test_assert_same(false, $pdo->inTransaction());
    echo "[PASS] Nontransactional builder draft tables refuse the write callback\n"; $passed++;
    test_assert_throws(static fn () => $app->builder()->updateWebsiteSettings(1, 10, $input, null), RuntimeException::class);
    test_assert_same('Initial', $pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_same(false, $pdo->inTransaction());
    echo "[PASS] Nontransactional settings tables are refused before mutation\n"; $passed++;

    $pdo->exec("INSERT INTO domains (customer_id, service_id, domain_name, status, created_at, updated_at)
        VALUES (1, 10, 'backup.fixture.invalid', 'dns_ready', NOW(), NOW())");
    $config = $app->config();
    $config['builder']['release_bindings'][10] = ['website_id' => 20, 'customer_id' => 1, 'origin' => 'https://backup.fixture.invalid'];
    $backup = new CheckedBuilderReleaseBackup(new Application($config));
    test_assert_same(null, $backup->capture(10), 'Capture should not require the unrelated nontransactional audit table.');

    $peer = new PDO($dsn . ';dbname=' . $database, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $peer->exec('SET SESSION lock_wait_timeout = 1');
    $probe = 'ALTER TABLE website_builder_releases ADD COLUMN fixture_mdl_probe INT NULL';
    BuilderSettingsTransaction::run($pdo, static function () use ($pdo, $peer, $probe): void {
        test_assert_true($pdo->inTransaction());
        test_assert_throws(static fn () => $peer->exec($probe), PDOException::class, 'Lock wait timeout');
    }, releaseCapture: true);
    test_assert_same(false, $pdo->inTransaction());
    $peer->exec($probe);
    echo "[PASS] Checked release capture pins its schema until commit\n"; $passed++;

    $pdo->exec('ALTER TABLE website_builder_releases DROP FOREIGN KEY fk_builder_release_website');
    $pdo->exec('ALTER TABLE website_builder_releases ENGINE=MyISAM');
    test_assert_throws(static fn () => $backup->capture(10), RuntimeException::class, 'capture requires InnoDB');
    echo "[PASS] Checked release capture refuses nontransactional source tables before reading a selection\n"; $passed++;
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
echo 'Passed: ' . $passed . '; Failed: 0' . PHP_EOL;
