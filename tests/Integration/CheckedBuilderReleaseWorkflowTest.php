<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Services\BackupRecoveryScope;
use App\Services\BackupSnapshotIntegrity;
use App\Services\BuilderRedirectPublication;
use App\Services\CheckedBuilderReleaseBackup;
use App\Services\WebsiteDirectory;

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderPricingExample.php';

$dsn = getenv('SITECRITTER_CHECKED_RELEASE_TEST_DSN');
if (getenv('SITECRITTER_CHECKED_RELEASE_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || preg_match('~\Amysql:host=127\.0\.0\.1;port=[1-9][0-9]{0,4};charset=utf8mb4\z~D', $dsn) !== 1) {
    fwrite(STDERR, "Explicit disposable loopback MariaDB configuration is required for checked release recovery.\n");
    exit(1);
}

$user = (string) getenv('SITECRITTER_CHECKED_RELEASE_TEST_USER');
$password = (string) getenv('SITECRITTER_CHECKED_RELEASE_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, $user, $password, $options);
$database = 'sitecritter_checked_release_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$root = sys_get_temp_dir() . '/' . $database;
$storage = $root . '/backups/service-10';
try {
    test_assert_true(mkdir($root, 0700));
    $config = [
        'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password, 'options' => $options],
        'paths' => ['backups' => $root . '/backups', 'uploads' => $root . '/uploads'],
        'backup' => ['offsite_enabled' => false],
        'builder' => ['release_bindings' => [10 => ['website_id' => 20, 'customer_id' => 1, 'origin' => 'https://site.customer-1.invalid']]],
    ];
    $app = new Application($config);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $rule = $pdo->query("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'website_form_submissions'
        AND REFERENCED_TABLE_NAME = 'website_pages'");
    test_assert_same('SET NULL', $rule->fetchColumn());
    $pdo->exec(<<<'SQL'
        INSERT INTO customers (id, name, billing_email, created_at, updated_at)
            VALUES (1, 'Fixture', 'fixture@example.invalid', NOW(), NOW());
        INSERT INTO users (id, customer_id, name, email, password_hash, created_at, updated_at)
            VALUES (1, 1, 'Sample owner', 'owner@example.invalid', 'fixture-unused', NOW(), NOW()),
                   (2, NULL, 'Sample administrator', 'admin@example.invalid', 'fixture-unused', NOW(), NOW());
        INSERT INTO roles (id, name) VALUES (1, 'customer'), (2, 'admin');
        INSERT INTO user_roles (user_id, role_id, created_at) VALUES (1, 1, NOW()), (2, 2, NOW());
        INSERT INTO products (id, name, service_type, created_at, updated_at)
            VALUES (1, 'Fixture hosting', 'website_hosting', NOW(), NOW());
        INSERT INTO plans (id, product_id, name, price_monthly, builder_enabled, created_at, updated_at)
            VALUES (1, 1, 'Fixture plan', 0, 1, NOW(), NOW());
        INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
            VALUES (10, 1, 1, 'Sample site', 'website_hosting', 'active', 'paid', NOW(), NOW());
        INSERT INTO websites (id, service_id, name, site_path, publish_status, theme_json, builder_enrolled, created_at, updated_at)
            VALUES (20, 10, 'Sample site', '/synthetic-not-served', 'draft', '{}', 1, NOW(), NOW());
        INSERT INTO domains (id, customer_id, service_id, domain_name, is_primary, status, created_at, updated_at)
            VALUES (1, 1, 10, 'site.customer-1.invalid', 1, 'dns_ready', NOW(), NOW());
        SQL);
    $claim = static function (int $id, string $type) use ($app, $pdo): array {
        // The backup workers create notices. Leave email delivery dormant in the test database.
        $pdo->exec("UPDATE jobs SET available_at = '2099-01-01 00:00:00' WHERE type = 'notification.deliver'");
        $job = $app->queue()->claimNext('checked-release-mariadb-fixture');
        test_assert_true(is_array($job));
        test_assert_same($id, (int) $job['id']);
        test_assert_same($type, $job['type']);
        return $job;
    };
    $retry = static function (array $job) use ($app, $pdo, $claim): array {
        $id = (int) $job['id'];
        test_assert_true($app->queue()->fail($id, 'Rehearsed worker failure', true, (int) $job['attempt_id']));
        $due = $pdo->prepare('UPDATE jobs SET available_at = NOW() WHERE id = :id');
        $due->execute(['id' => $id]);
        return $claim($id, $job['type']);
    };

    $builder = $app->builder();
    $home = $builder->createPage(1, 10, ['title' => 'Home', 'slug' => '/', 'is_homepage' => 1,
        'hero_heading' => 'Home', 'hero_body' => 'Public sample homepage.'], null);
    $page = $builder->createPage(1, 10, ['title' => 'Contact', 'slug' => '/contact'], null);
    $builder->saveDraft(1, 10, $page, ['title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Contact',
        'hero_body' => 'Send a note to this sample site.', 'form_enabled' => '1', 'form_heading' => 'Contact the team',
        'form_intro' => 'Use this form.', 'form_submit_label' => 'Send message', 'form_success_message' => 'Original receipt accepted.'], null);
    $savePricing = static function(string $price) use ($builder, $home): void {
        $builder->saveDraft(1,10,$home,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks',
            'block_stack_json'=>json_encode([['type'=>'hero','heading'=>'Home','body'=>'Public sample homepage.'],Tests\Support\BuilderPricingExample::block($price)],JSON_THROW_ON_ERROR)],null);
    };
    $savePricing('$49');
    $publication = new BuilderRedirectPublication($app);
    $revision = static fn (): int => (int) $publication->context(1, 10)['redirect_state']['revision'];
    $publish = static fn (): string => $publication->publish(1, 10, 1, $revision(), $publication->review(1, 10)['candidate']['id']);
    $first = $publish();
    $originalArtifact = $publication->selected(1, 10);
    test_assert_true(str_contains($originalArtifact['files']['index.html'], '$49'));
    test_assert_true(str_contains($originalArtifact['files']['index.html'], 'builder-pricing'));
    $releaseCount=$pdo->query('SELECT COUNT(*) FROM website_builder_releases')->fetchColumn();
    $staleCandidate=$publication->review(1,10)['candidate']['id'];
    $flag=$pdo->prepare('UPDATE website_pages SET is_homepage=:flag WHERE id=:page AND website_id=20');
    $flag->execute(['flag'=>1,'page'=>$page]);
    $badHome=$publication->review(1,10);
    test_assert_same(null,$badHome['candidate']);
    test_assert_true(str_contains((string)$badHome['release_error'],'exactly one saved homepage'));
    test_assert_throws(fn () => $publication->publish(1,10,1,$revision(),$staleCandidate), RuntimeException::class,
        'exactly one saved homepage');
    test_assert_same($releaseCount,$pdo->query('SELECT COUNT(*) FROM website_builder_releases')->fetchColumn());
    test_assert_same($originalArtifact,$publication->selected(1,10));
    $flag->execute(['flag'=>0,'page'=>$page]);
    test_assert_same($staleCandidate,$publication->review(1,10)['candidate']['id']);
    echo "[PASS] MariaDB ambiguous homepage blocks reviewed selection and preserves the last accepted release.\n";
    $revisionRow = $pdo->query('SELECT r.* FROM website_page_revisions r JOIN website_pages p
        ON p.published_revision_id = r.id WHERE p.id = ' . $page)->fetch();
    $visitor = static fn (string $message): Request => new Request('POST', '/forms/submit/20/' . $page, [],
        ['name' => 'Sample visitor', 'email' => 'visitor@example.invalid', 'message' => $message], '', []);
    test_assert_same('Original receipt accepted.', $app->forms()->submit(20, $page, $visitor('Archived receipt, never backed up.')));
    $receipts = static fn (): array => $pdo->query('SELECT * FROM website_form_submissions WHERE website_id = 20 ORDER BY id')->fetchAll();
    $delivery = static fn (): array => $pdo->query('SELECT * FROM form_delivery_intents WHERE website_id = 20 ORDER BY id')->fetchAll();
    $originalReceipt = $receipts()[0];
    test_assert_same('saved', $app->forms()->changeInboxStatus(1, 10, (int) $originalReceipt['id'], 1, (int) $originalReceipt['inbox_revision'], true));
    $beforeDetach = $receipts();
    $beforeDelivery = $delivery();
    test_assert_true(is_string($beforeDetach[0]['inbox_archived_at']));
    test_assert_same('disabled', $beforeDelivery[0]['state']);
    test_assert_same($page, (int) $beforeDetach[0]['page_id']);
    test_assert_same($page, (int) $beforeDetach[0]['source_page_id']);

    $backups = $app->backups();
    $job = $claim($backups->queueManualBackupForCustomer(1, 10, 1), 'backup.create');
    $backups->handle($job);
    test_assert_true($app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    $backupId = (int) $job['payload']['backup_id'];
    $backup = $pdo->query('SELECT * FROM backups WHERE id = ' . $backupId)->fetch();
    $summary = json_decode($backup['content_summary_json'], true, 512, JSON_THROW_ON_ERROR);
    test_assert_same('completed', $backup['status']);
    test_assert_same($first, BackupRecoveryScope::checkedReleaseId($summary));
    $saved = BackupSnapshotIntegrity::read($backup['storage_path'], $summary['integrity']);
    test_assert_true(!str_contains($saved, 'Archived receipt, never backed up.'));
    $scope = CheckedBuilderReleaseBackup::SCOPE;
    test_assert_throws(fn () => $backups->queueRestore(10, $backupId, 2, $scope), DomainException::class, 'withdraw');

    $publication->save(1, 10, 1, $revision(), '/contact/ -> /', [$page]);
    $savePricing('$79');
    $directory = static fn (array $options = []): array => WebsiteDirectory::find($pdo, 1,
        new Request('GET', '/websites', ['view' => 'pages', 'version' => 'changed', 'site' => '10'] + $options, [], '', []), 1
    )['page_library'];
    $edited = $directory()['pages'];
    test_assert_same([$home], array_column($edited, 'id'));
    $compare = ['compare' => (string) $home, 'saved' => (string) $edited[0]['revision'], 'published' => (string) $edited[0]['published']];
    $priceChanges = [['path' => 'plans.0.price', 'label' => 'Package 1 · Price', 'published' => '$49', 'saved' => '$79']];
    $report = $directory($compare)['comparison'];
    test_assert_same([2], array_column($report['changes'], 'saved'));
    test_assert_same($priceChanges, $report['changes'][0]['fields']);
    test_assert_same($originalArtifact, $publication->selected(1,10));
    $second = $publish();
    test_assert_same(null, $directory($compare)['comparison']);
    test_assert_true(str_contains($publication->selected(1,10)['files']['index.html'], '$79'));
    $selectedArtifact = $publication->selected(1, 10);
    $beforeRepair = $pdo->query('SELECT * FROM website_redirect_drafts WHERE website_id = 20')->fetch();
    $liveHome = $pdo->query('SELECT * FROM website_pages WHERE id = ' . $home)->fetch();
    $pdo->exec('DELETE FROM website_pages WHERE id = ' . $page);
    $delete = $pdo->prepare('DELETE FROM website_builder_releases WHERE website_id = 20 AND id = :id');
    $delete->execute(['id' => $first]);
    $detached = $beforeDetach;
    $detached[0]['page_id'] = null;
    test_assert_same($detached, $receipts());
    test_assert_same($beforeDelivery, $delivery());
    test_assert_throws(fn () => $publication->rollback(1, 10, 1, $revision(), $first), RuntimeException::class, 'unavailable');
    $assertMissing = static function () use ($pdo, $page, $revisionRow): void {
        test_assert_same(false, $pdo->query('SELECT id FROM website_pages WHERE id = ' . $page)->fetchColumn());
        test_assert_same(false, $pdo->query('SELECT id FROM website_page_revisions WHERE id = ' . (int) $revisionRow['id'])->fetchColumn());
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_builder_releases WHERE website_id = 20')->fetchColumn());
    };
    $assertMissing();

    $pdo->exec("INSERT INTO backups (service_id, backup_type, status, storage_path, created_at)
        VALUES (10, 'manual', 'completed', '/fixture/admission-does-not-read-files', NOW())");
    $legacyBackupId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO backup_restores (service_id, backup_id, status, created_at)
        VALUES (10, $legacyBackupId, 'completed', NOW())");
    $legacyRestoreId = (int) $pdo->lastInsertId();

    // The administrator may still have an old form open when the primary domain changes.
    $pdo->exec('UPDATE domains SET is_primary = 0 WHERE id = 1');
    $jobCount = $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
    test_assert_throws(fn () => $backups->queueRestore(10, $backupId, 2, $scope), DomainException::class, 'not queued');
    test_assert_same($jobCount, $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM backup_restores WHERE backup_id = $backupId")->fetchColumn());
    $assertMissing();
    $pdo->exec('UPDATE domains SET is_primary = 1 WHERE id = 1');

    $restoreJob = $claim($backups->queueRestore(10, $backupId, 2, $scope), 'backup.restore');
    $restoreId = (int) $restoreJob['payload']['backup_restore_id'];
    $restoreStatus = static fn (): string => (string) $pdo->query('SELECT status FROM backup_restores WHERE id = ' . $restoreId)->fetchColumn();
    $otherApp = new Application($config);
    $other = $otherApp->db()->pdo();
    // Model overlapping old queue submissions, then admit the older legacy request through the normal SQL gate.
    $other->exec("UPDATE backup_restores SET status = 'queued' WHERE id = $legacyRestoreId");
    $legacyClaims = new App\Services\RestoreExecutionClaims($otherApp);
    $legacyExecution = $legacyClaims->claim($legacyRestoreId, $legacyBackupId);
    test_assert_true(is_array($legacyExecution));
    test_assert_throws(fn () => $backups->handleRestore($restoreJob), App\Services\RestoreExecutionDeferred::class, 'running or unresolved');
    test_assert_same('queued', $restoreStatus());
    $assertMissing();
    $legacyClaims->finish($legacyExecution, new RuntimeException('synthetic preflight stopped'));
    echo "[PASS] MariaDB checked repair waits while a committed legacy claim remains running.\n";

    $other->beginTransaction();
    $other->query('SELECT id FROM domains WHERE id = 1 FOR UPDATE')->fetchColumn();
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
    try {
        test_assert_throws(fn () => $backups->handleRestore($restoreJob), RuntimeException::class);
        test_assert_same('failed', $restoreStatus());
        $assertMissing();
    } finally {
        $other->rollBack();
    }
    $restoreJob = $retry($restoreJob);
    $pdo->exec("CREATE TRIGGER reject_checked_completion BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action = 'backup.restore_completed' THEN SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Rehearsed checked release audit failure'; END IF; END");
    test_assert_throws(fn () => $backups->handleRestore($restoreJob), RuntimeException::class);
    test_assert_same('failed', $restoreStatus());
    $assertMissing();
    $pdo->exec('DROP TRIGGER reject_checked_completion');
    $restoreJob = $retry($restoreJob);

    $backups->handleRestore($restoreJob);
    test_assert_true($app->queue()->complete((int) $restoreJob['id'], (int) $restoreJob['attempt_id']));
    $backups->handleRestore($restoreJob);
    test_assert_same('completed', $restoreStatus());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type = 'backup_restore_completed'")->fetchColumn());
    test_assert_same($second, $backups->selectedCheckedRelease(10));
    test_assert_same($selectedArtifact, $publication->selected(1, 10));
    test_assert_same($beforeRepair, $pdo->query('SELECT * FROM website_redirect_drafts WHERE website_id = 20')->fetch());
    test_assert_same($liveHome, $pdo->query('SELECT * FROM website_pages WHERE id = ' . $home)->fetch());
    test_assert_same($detached, $receipts());
    test_assert_same($beforeDelivery, $delivery());
    $restoredPage = $pdo->query('SELECT current_revision_id, published_revision_id, is_published FROM website_pages WHERE id = ' . $page)->fetch();
    test_assert_same(null, $restoredPage['current_revision_id']);
    test_assert_same(null, $restoredPage['published_revision_id']);
    test_assert_same(0, (int) $restoredPage['is_published']);
    test_assert_same($revisionRow, $pdo->query('SELECT * FROM website_page_revisions WHERE id = ' . (int) $revisionRow['id'])->fetch());
    test_assert_throws(fn () => $app->forms()->submit(20, $page, $visitor('Still held.')), RuntimeException::class, 'not found');

    $publication->rollback(1, 10, 1, $revision(), $first);
    test_assert_same($originalArtifact, $publication->selected(1, 10));
    test_assert_same($detached, $receipts());
    test_assert_same($beforeDelivery, $delivery());
    test_assert_same($priceChanges, $directory($compare)['comparison']['changes'][0]['fields']);
    echo "[PASS] Changed page comparison follows publication and rollback without altering the draft or selected bytes.\n";
    test_assert_same('Original receipt accepted.', $app->forms()->submit(20, $page, $visitor('New receipt after owner rollback.')));
    test_assert_same($detached[0], $receipts()[0]);
    test_assert_true(str_contains($publication->selected(1,10)['files']['index.html'], '$49'));
    test_assert_same('$79', $builder->pageForCustomerService(1,10,$home)['page']['current_content']['sections'][1]['plans'][0]['price']);
    $acceptedReceipts = $receipts();
    $acceptedDelivery = $delivery();
    test_assert_same(2, count($acceptedReceipts));
    test_assert_same(2, count($acceptedDelivery));
    test_assert_same($beforeDelivery[0], $acceptedDelivery[0]);

    // Reviewing a newer draft after rollback must leave the selected visitor artifact alone.
    $pdo->exec("INSERT INTO website_assets(id,website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at)
        VALUES(100,20,'Photo','project.png','image/png',350,'/uploads/service-10/project.png','Private library description',NOW(),NOW())");
    $source = '/uploads/service-10/project.png';
    $builder->saveDraft(1, 10, $home, [
        'title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
        'block_stack_json' => json_encode([
            ['type' => 'hero', 'heading' => 'Workshop', 'image_url' => $source],
            ['type' => 'gallery', 'heading' => 'Recent projects', 'items' => [$source, $source],
                'photo_settings' => [['alt' => 'Detail'], ['alt' => '']]],
        ], JSON_THROW_ON_ERROR),
    ], 1);
    $draft = $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $home)->fetchColumn();
    $review = new App\Services\BuilderSavedPhotos($app);
    $photos = $review->review(1, 1, 10, '1:1:10:20', 'all', byPhoto: true);
    test_assert_same(['/services/10/media/100/image'], array_column($photos['groups'], 'preview'));
    test_assert_same(['default', 'custom', 'blank'], array_column($photos['pages'][0]['hits'], 'description'));
    test_assert_same("#design-2-review-$draft-photo-2", $review->review(1, 1, 10, '1:1:10:20', 'blank')['pages'][0]['hits'][0]['target']);
    $text = (new App\Services\BuilderSavedText($app))->search(1, 1, 10, '1:1:10:20', 'Workshop');
    test_assert_same([$home], array_column($text['pages'], 'id'));
    test_assert_same($originalArtifact, $publication->selected(1, 10));
    test_assert_same($draft, $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $home)->fetchColumn());
    test_assert_same($acceptedReceipts, $receipts());
    test_assert_same($acceptedDelivery, $delivery());
    echo "[PASS] MariaDB photo review and saved text address the new draft while preserving selected bytes after rollback.\n";
    echo "[PASS] MariaDB pricing cards preserve exact selected bytes through later draft edits checked recovery and explicit rollback.\n";
    echo "[PASS] MariaDB captures checked releases, preserves detached receipts and stages repair before explicit rollback.\n";
    echo "[PASS] Native row contention and late audit failure leave no staged rows; retry and replay complete once.\n";
} finally {
    if (isset($other) && $other->inTransaction()) { $other->rollBack(); }
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
    foreach (glob($storage . '/backup-*.json') ?: [] as $file) {
        unlink($file);
    }
    foreach ([$storage, $root . '/backups', $root] as $directory) {
        if (is_dir($directory)) { rmdir($directory); }
    }
}
