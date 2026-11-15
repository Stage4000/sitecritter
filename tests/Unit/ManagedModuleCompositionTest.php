<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BlogFixture.php';
require_once dirname(__DIR__) . '/Support/ManualBackupFixture.php';

/** Fixture-only enrollment: production remains explicitly unenrolled. */
function composed_managed_app(App\Application $base): App\Application
{
    $registry = new class implements App\Services\ManagedPathRegistry {
        public function rootsForService(int $serviceId, int $customerId): array
        {
            return $serviceId === 10 && $customerId === 1 ? ['/blog'] : [];
        }
    };
    $app = new App\Application($base->config(), null, $registry);
    $app->db()->pdo()->sqliteCreateFunction('NOW', static fn(): string => '2026-10-31 00:00:00');
    return $app;
}

return [
    'Composed managed policy preserves Blog draft history and pure rendering without publication' => static function(): void {
        [$fixture, $base, $db] = blog_fixture();
        try {
            $app = composed_managed_app($base);
            $id = $app->blog()->saveDraft(1, 10, null, ['title' => 'Original', 'body' => 'Saved original body'], 0);
            $app->blog()->saveDraft(1, 10, $id, ['title' => 'Edited', 'body' => 'Unselected newer body'], 1);
            test_assert_same(3, $app->blog()->restoreDraft(1, 10, $id, 1, 2));
            $view = $app->blog()->workspace(1, 10, $id);
            // Explicit test snapshot only: this is NOT an authoritative publication loader.
            $snapshot = [
                'website' => ['id' => 20, 'service_id' => 10, 'name' => 'Fixture'],
                'publication' => ['theme_revision' => 1, 'navigation_revision' => 1, 'theme' => [], 'navigation' => []],
                'selected' => $view['article'] + ['website_id' => 20],
                'published' => [],
            ];
            $before = $db->query('SELECT * FROM websites WHERE id=20')->fetch(PDO::FETCH_ASSOC);
            $artifact = (new App\Services\BlogReleaseRenderer())->render($snapshot);
            test_assert_true(str_contains($artifact['files']['original/index.html'], 'Saved original body'));
            test_assert_true(!str_contains($artifact['files']['original/index.html'], 'Unselected newer body'));
            test_assert_same(3, json_decode($artifact['manifestJson'], true)['selected_revision']);
            test_assert_throws(fn() => $app->builder()->createPage(1, 10, ['title' => 'Collision', 'slug' => '/blog/original'], null), RuntimeException::class, 'managed content');
            test_assert_throws(fn() => $app->blog()->workspace(2, 10, $id), DomainException::class);
            test_assert_same($before, $db->query('SELECT * FROM websites WHERE id=20')->fetch(PDO::FETCH_ASSOC));
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
            test_assert_same(3, (int) $db->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
        } finally {
            $fixture->cleanup();
        }
    },
    'Composed restore guard and atomic manual request retain independent safety boundaries' => static function(): void {
        [$fixture, $base, $db] = blog_fixture();
        try {
            $db->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER; ALTER TABLE users ADD COLUMN is_active INTEGER;
                INSERT INTO users(id,name,customer_id,is_active) VALUES(1,'Fixture',1,1);
                ALTER TABLE backups ADD COLUMN backup_type TEXT; ALTER TABLE backups ADD COLUMN status TEXT; ALTER TABLE backups ADD COLUMN created_at TEXT;
                CREATE TABLE notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT, event_type TEXT, subject TEXT, message TEXT, status TEXT, context_json TEXT, created_at TEXT);");
            $app = composed_managed_app($base);
            $job = $app->backups()->queueManualBackupForCustomer(1, 10, 1);
            test_assert_true($job > 0);
            $before = manual_backup_counts($db);
            test_assert_throws(fn() => (new ReflectionMethod(App\Services\BackupService::class, 'restoreWebsiteSnapshot'))->invoke(
                $app->backups(), 10, ['site_path' => $fixture->root . '/must-not-create', 'pages' => [['slug' => '/blog']]]
            ), RuntimeException::class, 'managed content');
            test_assert_throws(fn() => $app->backups()->queueManualBackupForCustomer(1, 10, 1), App\Services\ManualBackupPending::class);
            test_assert_same($before, manual_backup_counts($db));
            test_assert_same(1, $before['backups']);
            test_assert_true(!file_exists($fixture->root . '/must-not-create'));
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
            // End the fixture job, then inject a late queue failure: no partial request survives.
            $db->exec("UPDATE jobs SET status='completed' WHERE type='backup.create';
                CREATE TRIGGER reject_composed_job BEFORE INSERT ON jobs WHEN NEW.type='backup.create' BEGIN SELECT RAISE(ABORT,'fixture late failure'); END;");
            test_assert_throws(fn() => $app->backups()->queueManualBackupForCustomer(1, 10, 1), RuntimeException::class);
            test_assert_same($before, manual_backup_counts($db));
        } finally {
            $fixture->cleanup();
        }
    },
];
