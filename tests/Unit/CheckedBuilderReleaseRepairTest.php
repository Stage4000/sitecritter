<?php

declare(strict_types=1);

use App\Services\CheckedBuilderReleaseBackup;
use App\Services\CheckedBuilderReleaseRepair;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$withRepair = static function (callable $test): void {
    $fixture = new BuilderPublicationFixture();
    try {
        $before = $fixture->publish();
        $backup = (new CheckedBuilderReleaseBackup($fixture->app))->capture(10);
        $fixture->publication->save(1, 10, 1, $fixture->revision(), '/contact/ -> /', [$fixture->source->contactPageId]);
        $current = $fixture->publish();
        $test($fixture, $backup, $before, $current);
    } finally {
        $fixture->cleanup();
    }
};

$stage = static function (BuilderPublicationFixture $fixture, array $snapshot): void {
    $pdo = $fixture->app->db()->pdo();
    $pdo->beginTransaction();
    try {
        (new CheckedBuilderReleaseRepair($fixture->app))->repair(10, $snapshot);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
};

return [
    'the checked repair worker gives one safe notice when an earlier backup is no longer available' => static function (): void {
        require_once dirname(__DIR__) . '/Support/Fakes.php';
        $fixture = new BuilderPublicationFixture();
        try {
            $selected = $fixture->publish();
            $db = $fixture->app->db();
            $pdo = $db->pdo();
            $pdo->exec("ALTER TABLE backup_restores ADD COLUMN backup_id INTEGER;
                ALTER TABLE backup_restores ADD COLUMN status TEXT;
                ALTER TABLE backup_restores ADD COLUMN started_at TEXT;
                ALTER TABLE backup_restores ADD COLUMN last_error TEXT;
                CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY);
                CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY);
                INSERT INTO user_roles VALUES (1,2);
                INSERT INTO backup_restores(id,service_id,requested_by_user_id,backup_id,status) VALUES (9,10,1,55,'queued')");
            $notifications = new Tests\Support\FakeNotificationService();
            $app = new class($fixture->app->config(), $db, $notifications) extends App\Application {
                public function __construct(array $config, private App\Database\Database $database, private App\Services\NotificationService $messages)
                { parent::__construct($config); }
                public function db(): App\Database\Database { return $this->database; }
                public function notifications(): App\Services\NotificationService { return $this->messages; }
            };
            $job = ['payload' => ['recovery_scope' => CheckedBuilderReleaseBackup::SCOPE,
                'service_id' => 10, 'backup_id' => 55, 'backup_restore_id' => 9]];
            for ($i = 0; $i < 2; $i++) {
                test_assert_throws(fn () => $app->backups()->handleRestore($job), DomainException::class, 'Backup not found for this service.');
            }
            $notice = 'Backup not found for this service.';
            test_assert_same($notice, $pdo->query("SELECT last_error FROM backup_restores WHERE id=9 AND status='failed'")->fetchColumn());
            test_assert_same([$notice], $pdo->query("SELECT message FROM service_events WHERE event_type='backup_restore_failed'")->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same([$notice], array_column($notifications->notifications, 'message'));
            test_assert_same($selected, $fixture->publication->selected(1, 10)['id']);
        } finally {
            $fixture->cleanup();
        }
    },
    'checked release repair stages stable missing rows until an explicit owner rollback' => static function () use ($withRepair, $stage): void {
        $withRepair(static function (BuilderPublicationFixture $fixture, array $backup, string $before, string $current) use ($stage): void {
            $pdo = $fixture->app->db()->pdo();
            $page = $fixture->source->contactPageId;
            $home = $fixture->source->homePageId;
            $source = array_column($backup['checked_release']['source'], null, 'page_id')[$page];
            $draft = $pdo->query('SELECT * FROM website_redirect_drafts')->fetch(PDO::FETCH_ASSOC);
            $liveHome = $pdo->query('SELECT * FROM website_pages WHERE id = ' . $home)->fetch(PDO::FETCH_ASSOC);
            $pdo->exec('INSERT INTO website_form_submissions (id, website_id, page_id) VALUES (1, 20, ' . $home . ')');
            $receipts = $pdo->query('SELECT * FROM website_form_submissions')->fetchAll(PDO::FETCH_ASSOC);
            $pdo->exec('DELETE FROM website_page_revisions WHERE page_id = ' . $page);
            $pdo->exec('DELETE FROM website_pages WHERE id = ' . $page);
            $removeArtifact = $pdo->prepare('DELETE FROM website_builder_releases WHERE website_id = 20 AND id = :id');
            $removeArtifact->execute(['id' => $before]);
            $service = new CheckedBuilderReleaseRepair($fixture->app);
            test_assert_throws(fn () => $service->repair(10, $backup), RuntimeException::class, 'transaction');
            test_assert_throws(fn () => $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $before), RuntimeException::class, 'unavailable');

            $pdo->exec("CREATE TRIGGER fail_checked_release_insert BEFORE INSERT ON website_builder_releases
                BEGIN SELECT RAISE(ABORT, 'rehearsed checked-repair insert failure'); END");
            test_assert_throws(fn () => $stage($fixture, $backup), PDOException::class, 'rehearsed checked-repair insert failure');
            test_assert_same(false, $pdo->query('SELECT id FROM website_pages WHERE id = ' . $page)->fetchColumn());
            test_assert_same(false, $pdo->query('SELECT id FROM website_page_revisions WHERE id = ' . $source['revision_id'])->fetchColumn());
            $pdo->exec('DROP TRIGGER fail_checked_release_insert');

            $stage($fixture, $backup);
            $staged = $pdo->query('SELECT * FROM website_pages WHERE id = ' . $page)->fetch(PDO::FETCH_ASSOC);
            test_assert_same($source['page_created_at'], $staged['created_at']);
            test_assert_same('/contact', $staged['slug']);
            test_assert_same(null, $staged['current_revision_id']);
            test_assert_same(null, $staged['published_revision_id']);
            test_assert_same(0, (int) $staged['is_published']);
            $revision = $pdo->query('SELECT * FROM website_page_revisions WHERE id = ' . $source['revision_id'])->fetch(PDO::FETCH_ASSOC);
            test_assert_same($page, (int) $revision['page_id']);
            test_assert_same($source['content_json'], $revision['content_json']);
            $stage($fixture, $backup);
            test_assert_same($staged, $pdo->query('SELECT * FROM website_pages WHERE id = ' . $page)->fetch(PDO::FETCH_ASSOC));
            test_assert_same($current, $fixture->publication->selected(1, 10)['id']);
            test_assert_same($draft, $pdo->query('SELECT * FROM website_redirect_drafts')->fetch(PDO::FETCH_ASSOC));
            test_assert_same($liveHome, $pdo->query('SELECT * FROM website_pages WHERE id = ' . $home)->fetch(PDO::FETCH_ASSOC));
            test_assert_same($receipts, $pdo->query('SELECT * FROM website_form_submissions')->fetchAll(PDO::FETCH_ASSOC));

            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $before);
            test_assert_same($before, $fixture->publication->selected(1, 10)['id']);
            $published = $pdo->query('SELECT current_revision_id, published_revision_id FROM website_pages WHERE id = ' . $page)->fetch(PDO::FETCH_ASSOC);
            test_assert_same(null, $published['current_revision_id']);
            test_assert_same($source['revision_id'], (int) $published['published_revision_id']);
            test_assert_throws(fn () => $stage($fixture, $backup), RuntimeException::class, 'withdraw');
        });
    },
    'checked release repair keeps an existing edited page and unset links intact' => static function () use ($withRepair, $stage): void {
        $withRepair(static function (BuilderPublicationFixture $fixture, array $backup, string $before, string $current) use ($stage): void {
            $pdo = $fixture->app->db()->pdo();
            $page = $fixture->source->contactPageId;
            $source = array_column($backup['checked_release']['source'], null, 'page_id')[$page];
            $archiveRevision = $source['revision_id'];
            $pdo->exec("UPDATE website_pages SET title = 'Current draft title', slug = '/editor-draft',
                current_revision_id = NULL, published_revision_id = NULL WHERE id = " . $page);
            $pdo->exec('DELETE FROM website_page_revisions WHERE id = ' . $archiveRevision);
            $row = $pdo->query('SELECT * FROM website_pages WHERE id = ' . $page)->fetch(PDO::FETCH_ASSOC);

            $stage($fixture, $backup);

            test_assert_same($row, $pdo->query('SELECT * FROM website_pages WHERE id = ' . $page)->fetch(PDO::FETCH_ASSOC));
            test_assert_same($archiveRevision, (int) $pdo->query('SELECT id FROM website_page_revisions WHERE id = ' . $archiveRevision)->fetchColumn());
            test_assert_same($current, $fixture->publication->selected(1, 10)['id']);
        });
    },
    'checked release repair rejects conflicts and leftover authority without writing source rows' => static function () use ($withRepair, $stage): void {
        $withRepair(static function (BuilderPublicationFixture $fixture, array $backup, string $before, string $current) use ($stage): void {
            $pdo = $fixture->app->db()->pdo();
            $page = $fixture->source->contactPageId;
            $source = array_column($backup['checked_release']['source'], null, 'page_id')[$page];
            $archiveRevision = $source['revision_id'];
            $pdo->exec('DELETE FROM website_page_revisions WHERE page_id = ' . $page);
            $pdo->exec('DELETE FROM website_pages WHERE id = ' . $page);
            $pdo->exec('INSERT INTO website_form_submissions (id, website_id, page_id) VALUES (1, 20, ' . $page . ')');
            test_assert_throws(fn () => $stage($fixture, $backup), RuntimeException::class, 'linked revisions or receipts');
            $pdo->exec('DELETE FROM website_form_submissions WHERE id = 1');

            $pdo->exec('UPDATE website_pages SET published_revision_id = ' . $archiveRevision . ' WHERE id = ' . $fixture->source->homePageId);
            test_assert_throws(fn () => $stage($fixture, $backup), RuntimeException::class, 'linked by a live page');
            $pdo->exec('UPDATE website_pages SET published_revision_id = current_revision_id WHERE id = ' . $fixture->source->homePageId);

            $insertConflict = $pdo->prepare('INSERT INTO website_page_revisions (id, page_id, revision_number, content_json, created_at)
                VALUES (:id, :page, 99, :content, :created_at)');
            $insertConflict->execute(['id' => $archiveRevision, 'page' => $fixture->source->homePageId, 'content' => $source['content_json'],
                'created_at' => $source['revision_created_at']]);
            test_assert_throws(fn () => $stage($fixture, $backup), RuntimeException::class, 'revision identifier conflicts');
            $pdo->exec('DELETE FROM website_page_revisions WHERE id = ' . $archiveRevision);
            $pdo->exec("INSERT INTO website_pages (id, website_id, title, slug, is_homepage, is_published, created_at, updated_at)
                VALUES (9001, 20, 'Other contact', '/contact', 0, 0, NOW(), NOW())");
            test_assert_throws(fn () => $stage($fixture, $backup), RuntimeException::class, 'address or homepage conflicts');
            test_assert_same(false, $pdo->query('SELECT id FROM website_pages WHERE id = ' . $page)->fetchColumn());
            test_assert_same(false, $pdo->query('SELECT id FROM website_page_revisions WHERE id = ' . $archiveRevision)->fetchColumn());
            test_assert_same($current, $fixture->publication->selected(1, 10)['id']);
        });
    },
];
