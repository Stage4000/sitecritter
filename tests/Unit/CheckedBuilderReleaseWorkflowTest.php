<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Services\BackupRecoveryScope;
use App\Services\BackupSnapshotIntegrity;
use App\Services\CheckedBuilderReleaseBackup;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'backup request explains the selected release only for the matching website' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publish();
            $fixture->rename('/contact');
            $service = $fixture->app->services()->forCustomer(1, 10);
            $builderSelection = \App\Services\BuilderLaunchSelection::read($fixture->app, 1, $service);
            test_assert_same(1, $builderSelection->changed);
            $render = static function (array $service) use ($builderSelection): string {
                $service['backups'] = [];
                ob_start();
                try {
                    require dirname(__DIR__, 2) . '/views/customer/partials/service-backups.php';
                    return (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            };
            $html = $render($service);
            test_assert_true(str_contains($html, 'Back up selected release'));
            test_assert_true(str_contains($html, BackupRecoveryScope::CHECKED_DESCRIPTION));
            test_assert_true(str_contains($html, 'when the backup runs'));
            test_assert_true(!str_contains($html, 'Back up builder content and settings'));
            $service['website']['id'] = 21;
            $html = $render($service);
            test_assert_true(str_contains($html, 'Back up builder content and settings'));
            test_assert_true(!str_contains($html, BackupRecoveryScope::CHECKED_DESCRIPTION));
        } finally {
            $fixture->cleanup();
        }
    },
    'owner recovery points to the repaired release only for a matching completed request' => static function (): void {
        $release = str_repeat('a', 64);
        $record = ['service_id' => 10, 'status' => 'completed', 'created_at' => '2025-01-01 09:00:00',
            'completed_at' => '2025-01-01 09:01:00', 'id' => 1];
        $backup = $record + ['backup_type' => 'manual', 'size_bytes' => 128, 'last_error' => null, 'content_summary' => [
            'version' => 2, 'has_website' => true, 'release_id' => $release,
            'coverage' => ['scope' => CheckedBuilderReleaseBackup::SCOPE, 'checked_release' => true],
            'integrity' => ['sha256' => str_repeat('b', 64), 'size_bytes' => 128],
        ]];
        $newer = $backup;
        $newer['id'] = 2;
        $newer['content_summary']['release_id'] = str_repeat('c', 64);
        $service = ['id' => 10, 'status' => 'active', 'service_type' => 'website_hosting',
            'connection_workspace_available' => true, 'builder_enabled' => 1, 'website' => ['builder_enrolled' => 1],
            'backups' => [$newer, $backup], 'backup_restores' => [['backup_id' => 1] + $record]];
        $render = static function (array $service, bool $websiteHeld = false): string {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/service-backups.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $html = $render($service);
        $path = '/services/10/builder/releases#release-history';
        test_assert_true(str_contains($html, $path));
        test_assert_true(str_contains($html, substr($release, 0, 12)));
        test_assert_true(!str_contains($html, $release));
        test_assert_true(!str_contains($html, str_repeat('c', 12)));
        test_assert_true(!str_contains($render($service, true), $path));
        foreach ([
            ['connection_workspace_available' => false], ['status' => 'suspended'], ['builder_enabled' => 0],
            ['backup_restores' => [['status' => 'failed'] + $service['backup_restores'][0]]],
            ['backup_restores' => [['service_id' => 12] + $service['backup_restores'][0]]],
            ['backup_restores' => [['completed_at' => null] + $service['backup_restores'][0]]],
            ['backups' => [['service_id' => 12] + $backup]], ['backups' => [['content_summary' => []] + $backup]],
        ] as $override) {
            test_assert_true(!str_contains($render($override + $service), $path));
        }
    },
    'checked Builder backup worker stages a deleted prior release for a separate owner rollback' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $config = $fixture->app->config();
            $config['paths']['backups'] = $fixture->source->root . '/backups';
            $app = new class ($fixture->app, $config) extends Application {
                public function __construct(private readonly Application $source, array $config) { parent::__construct($config); }
                public function db(): Database { return $this->source->db(); }
            };
            $pdo = $app->db()->pdo();
            $pdo->exec(<<<'SQL'
                ALTER TABLE backups ADD COLUMN backup_type TEXT;
                ALTER TABLE backups ADD COLUMN status TEXT;
                ALTER TABLE backups ADD COLUMN storage_path TEXT;
                ALTER TABLE backups ADD COLUMN content_summary_json TEXT;
                ALTER TABLE backups ADD COLUMN size_bytes INTEGER;
                ALTER TABLE backups ADD COLUMN last_error TEXT;
                ALTER TABLE backups ADD COLUMN created_at TEXT;
                ALTER TABLE backups ADD COLUMN completed_at TEXT;
                ALTER TABLE backup_restores ADD COLUMN backup_id INTEGER;
                ALTER TABLE backup_restores ADD COLUMN status TEXT;
                ALTER TABLE backup_restores ADD COLUMN notes TEXT;
                ALTER TABLE backup_restores ADD COLUMN last_error TEXT;
                ALTER TABLE backup_restores ADD COLUMN created_at TEXT;
                ALTER TABLE backup_restores ADD COLUMN started_at TEXT;
                ALTER TABLE backup_restores ADD COLUMN completed_at TEXT;
                ALTER TABLE backup_restores ADD COLUMN execution_claim TEXT;
                CREATE TABLE notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT, event_type TEXT,
                    subject TEXT, message TEXT, status TEXT, context_json TEXT, created_at TEXT);
                INSERT INTO users (id, name, is_active) VALUES (2, 'Sample administrator', 1);
                INSERT INTO user_roles VALUES (2, 2);
                SQL);
            foreach (['submitted_name', 'submitted_email', 'submitted_phone', 'submitted_message', 'created_at'] as $column) {
                $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN ' . $column . ' TEXT');
            }
            $claim = static function (int $id, string $type) use ($app, $pdo): array {
                // Keep email delivery out of this disposable backup-worker fixture.
                $pdo->exec("UPDATE jobs SET available_at = '2099-01-01 00:00:00' WHERE type = 'notification.deliver'");
                $job = $app->queue()->claimNext('checked-release-fixture');
                test_assert_same($id, (int) $job['id']);
                test_assert_same($type, $job['type']);
                return $job;
            };
            $retry = static function (array $job) use ($app, $pdo, $claim): array {
                $id = (int) $job['id'];
                test_assert_true($app->queue()->fail($id, 'Rehearsed repair failure', true, (int) $job['attempt_id']));
                $makeDue = $pdo->prepare("UPDATE jobs SET available_at = NOW() WHERE id = :id AND status = 'queued'");
                $makeDue->execute(['id' => $id]);
                return $claim($id, $job['type']);
            };

            $pageId = $fixture->source->contactPageId;
            $homeId = $fixture->source->homePageId;
            $app->builder()->saveDraft(1, 10, $pageId, [
                'title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Contact',
                'hero_body' => 'Send the sample team a note.', 'form_enabled' => '1', 'form_heading' => 'Contact the team',
                'form_intro' => 'Use this form.', 'form_submit_label' => 'Send message',
                'form_success_message' => 'The original receipt was accepted.',
            ], null);
            $releaseA = $fixture->publish();
            $artifactA = $fixture->publication->selected(1, 10);
            $originalRevision = $pdo->query('SELECT r.* FROM website_page_revisions r JOIN website_pages p
                ON p.published_revision_id = r.id WHERE p.id = ' . $pageId)->fetch(PDO::FETCH_ASSOC);
            $pdo->exec("INSERT INTO website_form_submissions (website_id, page_id, submitted_message, inbox_revision)
                VALUES (20, " . $homeId . ", 'Existing homepage receipt', 1)");
            $receipts = $pdo->query('SELECT * FROM website_form_submissions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

            $backups = $app->backups();
            $backupJobId = $backups->queueManualBackupForCustomer(1, 10, 1);
            $backupJob = $claim($backupJobId, 'backup.create');
            $backups->handle($backupJob);
            test_assert_true($app->queue()->complete($backupJobId, (int) $backupJob['attempt_id']));
            $backupId = (int) $backupJob['payload']['backup_id'];
            $backupRow = $pdo->query('SELECT * FROM backups WHERE id = ' . $backupId)->fetch(PDO::FETCH_ASSOC);
            test_assert_same('completed', $backupRow['status']);
            $summary = json_decode($backupRow['content_summary_json'], true, 512, JSON_THROW_ON_ERROR);
            test_assert_same($releaseA, BackupRecoveryScope::checkedReleaseId($summary));
            $snapshot = json_decode(BackupSnapshotIntegrity::read($backupRow['storage_path'], $summary['integrity']), true, 512, JSON_THROW_ON_ERROR);
            $storedSources = array_column($snapshot['checked_release']['source'], null, 'page_id');
            test_assert_same($originalRevision['content_json'], $storedSources[$pageId]['content_json']);

            $scope = CheckedBuilderReleaseBackup::SCOPE;
            test_assert_throws(fn () => $backups->queueRestore(10, $backupId, 2, $scope), DomainException::class, 'withdraw');
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM backup_restores')->fetchColumn());

            $fixture->publication->save(1, 10, 1, $fixture->revision(), '/contact/ -> /', [$pageId]);
            $releaseB = $fixture->publish();
            $artifactB = $fixture->publication->selected(1, 10);
            $backups->handle($backupJob);
            test_assert_same($backupRow, $pdo->query('SELECT * FROM backups WHERE id = ' . $backupId)->fetch(PDO::FETCH_ASSOC));
            test_assert_same($snapshot, json_decode(BackupSnapshotIntegrity::read($backupRow['storage_path'], $summary['integrity']), true, 512, JSON_THROW_ON_ERROR));
            $editorState = $pdo->query('SELECT * FROM website_redirect_drafts')->fetch(PDO::FETCH_ASSOC);
            $pdo->exec('DELETE FROM website_page_revisions WHERE page_id = ' . $pageId);
            $pdo->exec('DELETE FROM website_pages WHERE id = ' . $pageId);
            $deleteRelease = $pdo->prepare('DELETE FROM website_builder_releases WHERE website_id = 20 AND id = :id');
            $deleteRelease->execute(['id' => $releaseA]);
            test_assert_throws(fn () => $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $releaseA), RuntimeException::class, 'unavailable');
            test_assert_throws(fn () => $backups->queueRestore(10, $backupId, 1, $scope), DomainException::class, 'administrator');

            // A valid backup and admin do not authorize repair at a changed destination.
            $destination = new CheckedBuilderReleaseBackup($app);
            test_assert_true($destination->canRequestRepair(10));
            $pdo->exec("UPDATE domains SET domain_name = 'moved.example.invalid' WHERE service_id = 10");
            $beforeRepair = $pdo->query('SELECT total_changes()')->fetchColumn();
            test_assert_true(!$destination->canRequestRepair(10));
            test_assert_throws(fn () => $backups->queueRestore(10, $backupId, 2, $scope), DomainException::class, 'not queued');
            test_assert_same($beforeRepair, $pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same($releaseB, $backups->selectedCheckedRelease(10));
            $pdo->exec("UPDATE domains SET domain_name = 'site.customer-1.invalid' WHERE service_id = 10");

            $restoreJobId = $backups->queueRestore(10, $backupId, 2, $scope);
            $restoreJob = $claim($restoreJobId, 'backup.restore');
            $restoreId = (int) $restoreJob['payload']['backup_restore_id'];
            test_assert_same($scope, $restoreJob['payload']['recovery_scope']);

            $legacyReplay = $restoreJob;
            unset($legacyReplay['payload']['recovery_scope']);
            $beforeScopeMismatch = $pdo->query('SELECT * FROM backup_restores WHERE id = ' . $restoreId)->fetch(PDO::FETCH_ASSOC);
            test_assert_throws(fn () => $backups->handleRestore($legacyReplay), RuntimeException::class, 'own recovery option');
            test_assert_same($beforeScopeMismatch, $pdo->query('SELECT * FROM backup_restores WHERE id = ' . $restoreId)->fetch(PDO::FETCH_ASSOC));

            $pdo->exec('UPDATE users SET is_active = 0 WHERE id = 2');
            test_assert_throws(fn () => $backups->handleRestore($restoreJob), DomainException::class, 'active administrator');
            test_assert_same('failed', $pdo->query('SELECT status FROM backup_restores WHERE id = ' . $restoreId)->fetchColumn());
            test_assert_same(false, $pdo->query('SELECT id FROM website_pages WHERE id = ' . $pageId)->fetchColumn());
            $pdo->exec('UPDATE users SET is_active = 1 WHERE id = 2');
            $restoreJob = $retry($restoreJob);

            $pdo->exec("CREATE TRIGGER fail_checked_repair_audit BEFORE INSERT ON audit_logs
                WHEN NEW.action = 'backup.restore_completed'
                BEGIN SELECT RAISE(ABORT, 'Rehearsed checked repair completion audit failure'); END");
            test_assert_throws(fn () => $backups->handleRestore($restoreJob), RuntimeException::class);
            $failedRestore = $pdo->query('SELECT status, completed_at, last_error FROM backup_restores WHERE id = ' . $restoreId)->fetch(PDO::FETCH_ASSOC);
            test_assert_same('failed', $failedRestore['status']);
            test_assert_same(null, $failedRestore['completed_at']);
            test_assert_true(is_string($failedRestore['last_error']) && $failedRestore['last_error'] !== '');
            test_assert_same(false, $pdo->query('SELECT id FROM website_pages WHERE id = ' . $pageId)->fetchColumn());
            test_assert_same(false, $pdo->query('SELECT id FROM website_page_revisions WHERE id = ' . (int) $originalRevision['id'])->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_builder_releases WHERE website_id = 20')->fetchColumn());
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type = 'backup_restore_completed'")->fetchColumn());
            test_assert_same($releaseB, $backups->selectedCheckedRelease(10));
            $pdo->exec('DROP TRIGGER fail_checked_repair_audit');
            $restoreJob = $retry($restoreJob);

            $backups->handleRestore($restoreJob);
            test_assert_true($app->queue()->complete($restoreJobId, (int) $restoreJob['attempt_id']));
            test_assert_same('completed', $pdo->query('SELECT status FROM backup_restores WHERE id = ' . $restoreId)->fetchColumn());
            test_assert_same(2, (int) $pdo->query("SELECT actor_user_id FROM audit_logs WHERE action = 'backup.restore_completed'
                AND entity_id = " . $restoreId)->fetchColumn());
            $backups->handleRestore($restoreJob);
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type = 'backup_restore_completed'")->fetchColumn());
            test_assert_same($releaseB, $backups->selectedCheckedRelease(10));
            test_assert_same($artifactB, $fixture->publication->selected(1, 10));
            test_assert_same($editorState, $pdo->query('SELECT * FROM website_redirect_drafts')->fetch(PDO::FETCH_ASSOC));
            test_assert_same($receipts, $pdo->query('SELECT * FROM website_form_submissions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            $restoredPage = $pdo->query('SELECT * FROM website_pages WHERE id = ' . $pageId)->fetch(PDO::FETCH_ASSOC);
            test_assert_same(null, $restoredPage['current_revision_id']);
            test_assert_same(null, $restoredPage['published_revision_id']);
            test_assert_same(0, (int) $restoredPage['is_published']);
            test_assert_same($originalRevision, $pdo->query('SELECT * FROM website_page_revisions WHERE id = '
                . (int) $originalRevision['id'])->fetch(PDO::FETCH_ASSOC));

            $visitorRequest = new Request('POST', '/forms/submit/20/' . $pageId, [], [
                'name' => 'Sample visitor', 'email' => 'visitor@example.invalid', 'message' => 'A synthetic message.',
            ], '', []);
            test_assert_throws(fn () => $app->forms()->submit(20, $pageId, $visitorRequest), RuntimeException::class, 'not found');
            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $releaseA);
            test_assert_same($releaseA, $backups->selectedCheckedRelease(10));
            test_assert_same($artifactA, $fixture->publication->selected(1, 10));
            test_assert_same('The original receipt was accepted.', $app->forms()->submit(20, $pageId, $visitorRequest));
        } finally {
            $source = $fixture->source;
            unset($app, $pdo, $claim, $retry, $backups, $deleteRelease, $fixture);
            gc_collect_cycles();
            $source->cleanup();
        }
    },
];
