<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderFooterEdit;
use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteHeader;
use App\Services\BuilderSiteStyles;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderSavedText;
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

function builder_fixture_app(string $database, string $dsn, string $user, string $password): Application
{
    return new Application(['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'paths' => ['uploads' => '/synthetic-unused-uploads']]);
}

// Boot and connect each actual worker before holding the row. This excludes
// interpreter/connection startup contention from the database race barrier.
function await_builder_race_start(PDO $pdo): void
{
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 30');
    echo 'ready:' . $pdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    fflush(STDOUT);
    test_assert_same("GO\n", fgets(STDIN), 'Missing explicit race-start signal.');
}

if (($argv[1] ?? '') === '--draft-race-worker') {
    [$database, $action, $page, $version, $slug] = array_slice($argv, 2);
    test_assert_true(preg_match('/\Asitecritter_settings_test_[a-f0-9]{16}\z/D', $database) === 1);
    $app = builder_fixture_app($database, $dsn, $user, $password);
    await_builder_race_start($app->db()->pdo());
    $input = ['title' => 'Competing ' . $action, 'slug' => $slug, 'access_revision' => $version];
    try {
        if ($action === 'create') {
            $app->builder()->createPage(1, 10, $input, null);
        } elseif ($action === 'restore') {
            $app->builder()->restoreDraftDesign(1, 10, (int) $page, (int) $slug, (int) $version, 1);
        } else {
            $receipt = $app->builder()->saveDraft(1, 10, (int) $page, $input, null);
            test_assert_same('10', $receipt['service_id']); test_assert_same($page, $receipt['page_id']);
            test_assert_same($version, $receipt['previous_revision']);
            test_assert_true(preg_match('/\A[1-9][0-9]{0,18}\z/D', $receipt['revision']) === 1 && $receipt['revision'] !== $version);
        }
        echo "saved\n";
    } catch (BuilderPageValidationException $error) {
        $field = array_key_first($error->errors);
        test_assert_same(false, $app->db()->pdo()->inTransaction());
        echo 'conflict:' . $field . "\n";
    }
    exit(0);
}

if (($argv[1] ?? '') === '--listing-race-worker') {
    [$database, $author, $page, $version] = array_slice($argv, 2);
    test_assert_true(preg_match('/\Asitecritter_settings_test_[a-f0-9]{16}\z/D', $database) === 1);
    $app = builder_fixture_app($database, $dsn, $user, $password);
    await_builder_race_start($app->db()->pdo());
    $result = (new App\Services\BuilderListingDrafts($app))->listing((int) $author, 1, 10, 20, (int) $page, [
        'version' => $version, 'seo_title' => 'Studio ' . $author, 'seo_description' => 'Seasonal projects',
    ]);
    test_assert_same(false, $app->db()->pdo()->inTransaction());
    echo $result['outcome'] . "\n";
    exit(0);
}

if (($argv[1] ?? '') === '--settings-race-worker') {
    [$database, $version, $name] = array_slice($argv, 2);
    test_assert_true(preg_match('/\Asitecritter_settings_test_[a-f0-9]{16}\z/D', $database) === 1);
    $app = builder_fixture_app($database, $dsn, $user, $password);
    await_builder_race_start($app->db()->pdo());
    try {
        $receipt = $app->builder()->updateWebsiteSettings(1, 10, ['website_name'=>$name], null, $version);
        test_assert_same($name, $receipt['values']['website_name']);
        echo 'saved:' . $name . "\n";
    } catch (App\Services\BuilderSettingsConflict) { echo "conflict\n"; }
    exit(0);
}

if (in_array($argv[1] ?? '', ['--header-race-worker', '--footer-race-worker', '--styles-race-worker'], true)) {
    [$database, $version, $design] = array_slice($argv, 2);
    test_assert_true(preg_match('/\Asitecritter_settings_test_[a-f0-9]{16}\z/D', $database) === 1);
    $app = builder_fixture_app($database, $dsn, $user, $password);
    await_builder_race_start($app->db()->pdo());
    $result = (new BuilderSiteDesignEditor($app))->save(1, 1, 10, '1:1:10:20', $version,
        match ($argv[1]) {
            '--footer-race-worker' => BuilderFooterEdit::fromRequest($design),
            '--styles-race-worker' => BuilderSiteStyles::fromRequest($design),
            default => BuilderSiteHeader::fromRequest($design),
        },
        static function (): void {});
    echo $result['conflict'] ? "conflict\n" : "saved\n";
    exit(0);
}

/** @param list<list<string>> $requests */
function run_builder_draft_race(PDO $pdo, PDO $observer, string $database, array $requests, string $mode = 'draft'): array
{
    $waitingFor = match ($mode) {
        'draft' => 'SELECT w.id FROM websites w INNER JOIN services s%FOR UPDATE',
        'settings' => 'SELECT w.id, w.name, w.theme_json FROM websites w JOIN services s%FOR UPDATE',
        'listing' => 'SELECT w.id, w.theme_json FROM websites w%JOIN services s%FOR UPDATE',
        'header', 'footer', 'styles' => 'SELECT w.id, w.service_id, w.name, w.theme_json%FROM websites w JOIN services s%FOR UPDATE',
    };
    $workers = [];
    try {
        foreach ($requests as $request) {
            $process = proc_open([PHP_BINARY, __FILE__, '--' . $mode . '-race-worker', $database, ...$request],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            test_assert_true(is_resource($process), 'Could not start builder race worker.');
            $workers[] = [$process, $pipes[0], $pipes[1], $pipes[2]];
        }
        $ids = [];
        foreach ($workers as [$process, $input, $output, $error]) {
            stream_set_timeout($output, 20);
            $ready = fgets($output);
            test_assert_true(is_string($ready) && preg_match('/\Aready:([1-9]\d*)\n\z/D', $ready, $match) === 1,
                'Race worker did not report a database connection before the barrier.');
            $ids[] = (int) $match[1];
        }
        test_assert_same(count($requests), count(array_unique($ids)), 'Each worker must use its own database connection.');
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM websites WHERE id = 20 FOR UPDATE')->closeCursor();
        if ($mode === 'listing') {
            // A reader of the common role catalog must not block unrelated authors.
            $pdo->query("SELECT id FROM roles WHERE name IN ('customer','support','support_agent') LOCK IN SHARE MODE")->closeCursor();
        }
        foreach ($workers as $index => [$process, $input, $output, $error]) {
            test_assert_same(3, fwrite($input, "GO\n"), 'Could not start a connected race worker.');
            fclose($input);
            $workers[$index][1] = null;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $check = $observer->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB = ? AND INFO LIKE ? AND ID IN ($placeholders)");
        $deadline = microtime(true) + 20;
        do {
            $check->execute([$database, $waitingFor, ...$ids]);
            $waiting = (int) $check->fetchColumn();
            $check->closeCursor();
            if ($waiting === count($requests)) { break; }
            usleep(20_000);
        } while (microtime(true) < $deadline);
        test_assert_same(count($requests), $waiting, 'Each connected ' . $mode . ' worker must reach the held website row before release.');
        $pdo->commit();

        $outcomes = [];
        foreach ($workers as $index => [$process, $input, $output, $error]) {
            $result = trim((string) stream_get_contents($output));
            $details = (string) stream_get_contents($error);
            fclose($output);
            fclose($error);
            unset($workers[$index]);
            test_assert_same(0, proc_close($process), 'Builder race worker failed: ' . $details);
            $outcomes[] = $result;
        }
        sort($outcomes);
        return $outcomes;
    } finally {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        foreach ($workers as [$process, $input, $output, $error]) {
            proc_terminate($process);
            if (is_resource($input)) fclose($input);
            fclose($output);
            fclose($error);
            proc_close($process);
        }
    }
}

$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_settings_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$passed = 0;
try {
    $app = builder_fixture_app($database, $dsn, $user, $password);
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
    $input = ['website_name' => 'Committed name', 'footer_text' => 'Committed footer', 'font_pair' => 'editorial'];
    $app->builder()->updateWebsiteSettings(1, 10, $input, null);
    test_assert_same('Committed name', $pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='website_settings_updated'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.website_settings_updated'")->fetchColumn());
    test_assert_same(false, $pdo->inTransaction());
    echo "[PASS] MariaDB settings metadata event and audit commit together\n"; $passed++;

    $fontSnapshot = App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
    test_assert_same('editorial', $fontSnapshot['values']['font_pair']);
    $fontReceipt = $app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Committed name','footer_text'=>'Retained font'],null,$fontSnapshot['version']);
    test_assert_same('editorial', $fontReceipt['values']['font_pair']);
    $fontEvents = (int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
    test_assert_same($fontReceipt, $app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Committed name','footer_text'=>'Retained font'],null,$fontSnapshot['version']));
    test_assert_same($fontEvents, (int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_throws(static fn()=>$app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Refused','font_pair'=>'url(https://font.invalid)'],null,$fontReceipt['version']), RuntimeException::class);
    test_assert_same($fontReceipt, App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10));
    test_assert_same(false, $pdo->inTransaction());
    echo "[PASS] MariaDB Builder typography receipts preserve omitted fonts refuse invalid tokens and retry without duplicate writes\n"; $passed++;

    foreach (['websites' => 'UPDATE', 'service_events' => 'INSERT', 'audit_logs' => 'INSERT'] as $table => $operation) {
        $pdo->exec("DELETE FROM service_events; DELETE FROM audit_logs; UPDATE websites SET name='Initial',theme_json='{}' WHERE id=20");
        $pdo->exec('CREATE TRIGGER reject_settings BEFORE ' . $operation . ' ON ' . $table . " FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic settings failure'");
        test_assert_throws(static fn () => $app->builder()->updateWebsiteSettings(1, 10, $input, null), PDOException::class);
        $siteEditor = new BuilderSiteDesignEditor($app);
        $styles = $siteEditor->read(1, 1, 10, '1:1:10:20', 'styles');
        $look = BuilderSiteStyles::fromRequest(json_encode(['palette' => 'iris'] + $styles['design'], JSON_THROW_ON_ERROR));
        test_assert_throws(static fn () => $siteEditor->save(1, 1, 10, '1:1:10:20', $styles['version'], $look,
            static function (): void {}), PDOException::class);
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

    $snapshot = App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
    $outcomes = run_builder_draft_race($pdo, $server, $database, [[$snapshot['version'],'First concurrent site'],[$snapshot['version'],'Second concurrent site']], 'settings');
    test_assert_same(1, count(array_filter($outcomes, static fn($s)=>str_starts_with($s,'saved:'))));
    test_assert_same(1, count(array_filter($outcomes, static fn($s)=>$s==='conflict')));
    test_assert_same(1, (int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='website_settings_updated'")->fetchColumn());
    test_assert_same(1, (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.website_settings_updated'")->fetchColumn());
    $savedName = $pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn();
    $receipt = $app->builder()->updateWebsiteSettings(1,10,['website_name'=>$savedName],null,$snapshot['version']);
    test_assert_same($savedName,$receipt['values']['website_name']);
    $current = App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
    test_assert_same($current['version'],$receipt['version']);
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_throws(static fn()=>$app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Refused callback'],null,$current['version'],static function():void{throw new App\Services\BuilderSettingsAccessChanged();}),App\Services\BuilderSettingsAccessChanged::class);
    test_assert_same($savedName,$pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn());test_assert_same(false,$pdo->inTransaction());
    $pdo->exec("DELETE FROM service_events; DELETE FROM audit_logs; UPDATE websites SET name='Initial',theme_json='{}' WHERE id=20");
    echo "[PASS] Concurrent settings saves serialize their revisions; identical uncertain retries are event-free and authorization failure rolls back\n"; $passed++;

    $page = $app->builder()->createPage(1, 10, ['title' => 'Original draft', 'slug' => '/original'], null);
    $version = (string) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $page)->fetchColumn();
    $draftReceipt = $app->builder()->saveDraft(1, 10, $page, ['title' => 'Committed draft', 'slug' => '/original', 'access_revision' => $version], null);
    test_assert_same(['service_id' => '10', 'page_id' => (string) $page, 'previous_revision' => $version,
        'revision' => (string) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $page)->fetchColumn(),
        'metadata' => ['title' => 'Committed draft', 'slug' => '/original', 'seo_title' => 'Committed draft', 'seo_description' => '']], $draftReceipt);
    test_assert_same(false, $pdo->inTransaction());
    $version = $draftReceipt['revision'];
    echo "[PASS] MariaDB draft receipt identifies the committed write and its prior revision\n"; $passed++;
    $draftWrites = static function () use ($pdo): array {
        return [(int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),
            (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn(),
            (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()];
    };
    $before = $draftWrites();
    test_assert_same(['conflict:slug', 'saved'], run_builder_draft_race($pdo, $server, $database, [
        ['create', '0', '0', '/contested'], ['edit', (string) $page, $version, '/contested'],
    ]));
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM website_pages WHERE website_id=20 AND slug='/contested'")->fetchColumn());
    test_assert_same(array_map(static fn (int $count): int => $count + 1, $before), $draftWrites());
    echo "[PASS] Concurrent page creation and editing cannot claim the same address\n"; $passed++;

    $before = $draftWrites();
    $version = (string) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $page)->fetchColumn();
    test_assert_same(['conflict:access_visibility', 'saved'], run_builder_draft_race($pdo, $server, $database, [
        ['edit', (string) $page, $version, '/concurrent-a'], ['edit', (string) $page, $version, '/concurrent-b'],
    ]));
    test_assert_same(array_map(static fn (int $count): int => $count + 1, $before), $draftWrites());
    echo "[PASS] Concurrent edits with the same revision record exactly one save\n"; $passed++;

    $pdo->exec("INSERT INTO users (id, customer_id, name, email, password_hash, created_at, updated_at)
        VALUES (1, 1, 'Synthetic draft author', 'author@example.invalid', 'fixture', NOW(), NOW())");
    $older = (string) $pdo->query('SELECT MIN(id) FROM website_page_revisions WHERE page_id = ' . $page)->fetchColumn();
    $version = (string) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $page)->fetchColumn();
    $before = $draftWrites();
    $request = ['restore', (string) $page, $version, $older];
    test_assert_same(['conflict:revision', 'saved'], run_builder_draft_race($pdo, $server, $database, [$request, $request]));
    test_assert_same(array_map(static fn (int $count): int => $count + 1, $before), $draftWrites());
    test_assert_same($pdo->query('SELECT content_json FROM website_page_revisions WHERE id = ' . $older)->fetchColumn(),
        $pdo->query('SELECT r.content_json FROM website_pages p JOIN website_page_revisions r ON r.id = p.current_revision_id WHERE p.id = ' . $page)->fetchColumn());
    echo "[PASS] Two simultaneous draft restores append exactly one new design revision and one audit record\n"; $passed++;

    $pdo->exec("INSERT INTO users (id, customer_id, name, email, password_hash, created_at, updated_at)
        VALUES (2, 1, 'Second draft author', 'second@example.invalid', 'fixture', NOW(), NOW());
        INSERT IGNORE INTO roles (name) VALUES ('customer'),('support'),('support_agent');
        INSERT INTO user_roles (user_id,role_id,created_at) SELECT u.id,r.id,NOW() FROM users u JOIN roles r ON r.name='customer' WHERE u.id IN (1,2)");
    $listings = new App\Services\BuilderListingDrafts($app);
    $staffMapping = $pdo->prepare('INSERT INTO user_roles (user_id, role_id, created_at)
        SELECT 2, id, NOW() FROM roles WHERE name = ?');
    $removeMapping = $pdo->prepare('DELETE FROM user_roles WHERE user_id = 2 AND role_id IN
        (SELECT id FROM roles WHERE name = ?)');
    foreach (['support', 'support_agent'] as $staffRole) {
        $staffMapping->execute([$staffRole]);
        test_assert_throws(static fn () => $listings->listing(2, 1, 10, 20, $page, null), DomainException::class);
        test_assert_same(false, $pdo->inTransaction());
        $removeMapping->execute([$staffRole]);
    }
    $listing = $listings->listing(1, 1, 10, 20, $page, null)['listing'];
    $before = $draftWrites();
    $content = static fn () => $pdo->query('SELECT p.slug,p.title,p.published_revision_id,r.content_json
        FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id WHERE p.id=' . $page)->fetch(PDO::FETCH_ASSOC);
    $originalContent = $content();
    test_assert_same(['conflict', 'saved'], run_builder_draft_race($pdo, $server, $database, [
        ['1', (string) $page, $listing['version']], ['2', (string) $page, $listing['version']],
    ], 'listing'));
    test_assert_same(array_map(static fn (int $count): int => $count + 1, $before), $draftWrites());
    test_assert_same($originalContent, $content());
    $winner = $listings->listing(1, 1, 10, 20, $page, null)['listing'];
    test_assert_true(in_array($winner['title'], ['Studio 1', 'Studio 2'], true));
    test_assert_true($winner['revision'] !== $listing['revision']);
    test_assert_throws(static fn () => $app->builder()->saveDraft(1, 10, $page, [
        'title' => $winner['name'], 'slug' => $winner['path'], 'access_revision' => $listing['revision'],
    ], 1), BuilderPageValidationException::class);
    echo "[PASS] Concurrent listing edits allow one writer, preserve blocks and invalidate stale full editors\n"; $passed++;

    $before = $draftWrites();
    $pdo->exec("CREATE TRIGGER reject_listing BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic listing failure'");
    try {
        test_assert_throws(static fn () => $listings->listing(1, 1, 10, 20, $page, [
            'version' => $winner['version'], 'seo_title' => 'No partial write', 'seo_description' => '',
        ]), PDOException::class, 'Synthetic listing failure');
        test_assert_same(false, $pdo->inTransaction());
    } finally {
        $pdo->exec('DROP TRIGGER reject_listing');
    }
    test_assert_same($winner, $listings->listing(1, 1, 10, 20, $page, null)['listing']);
    test_assert_same($before, $draftWrites());
    echo "[PASS] Listing audit failure rolls back search text, revision and service event together\n"; $passed++;

    $pdo->exec("DELETE FROM service_events; DELETE FROM audit_logs");
    $headers = new BuilderSiteDesignEditor($app);
    $styles = $headers->read(1, 1, 10, '1:1:10:20', 'styles');
    $initial = $headers->read(1, 1, 10, '1:1:10:20');
    $design = $initial['design'];
    $revisions = $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn();
    test_assert_same(['conflict', 'saved'], run_builder_draft_race($pdo, $server, $database, [
        [$initial['version'], json_encode(['layout' => 'studio'] + $design, JSON_THROW_ON_ERROR)],
        [$initial['version'], json_encode(['layout' => 'journal'] + $design, JSON_THROW_ON_ERROR)],
    ], 'header'));
    $winner = $headers->read(1, 1, 10, '1:1:10:20');
    test_assert_true(in_array($winner['design']['layout'], ['studio', 'journal'], true));
    $retry = $headers->save(1, 1, 10, '1:1:10:20', $initial['version'],
        BuilderSiteHeader::fromRequest(json_encode($winner['design'], JSON_THROW_ON_ERROR)), static function (): void {});
    test_assert_same(['conflict' => false, 'snapshot' => $winner], $retry);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_same($revisions, $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
    echo "[PASS] Concurrent site headers commit once and retry without changing a page revision\n"; $passed++;

    $footer = $headers->read(1, 1, 10, '1:1:10:20', 'footer');
    test_assert_same(['conflict', 'saved'], run_builder_draft_race($pdo, $server, $database, [
        [$footer['version'], json_encode(['layout' => 'card'] + $footer['design'], JSON_THROW_ON_ERROR)],
        [$footer['version'], json_encode(['layout' => 'columns'] + $footer['design'], JSON_THROW_ON_ERROR)],
    ], 'footer'));
    $latest = $headers->read(1, 1, 10, '1:1:10:20', 'footer');
    test_assert_true(in_array($latest['design']['layout'], ['card', 'columns'], true));
    test_assert_same($winner, $headers->read(1, 1, 10, '1:1:10:20'));
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_same($revisions, $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
    echo "[PASS] Concurrent site footers save once and preserve the header and page revisions\n"; $passed++;

    // Both style editors opened before the header and footer changes.
    test_assert_same(['conflict', 'saved'], run_builder_draft_race($pdo, $server, $database, [
        [$styles['version'], json_encode(['palette' => 'clay'] + $styles['design'], JSON_THROW_ON_ERROR)],
        [$styles['version'], json_encode(['palette' => 'coast'] + $styles['design'], JSON_THROW_ON_ERROR)],
    ], 'styles'));
    $look = $headers->read(1, 1, 10, '1:1:10:20', 'styles');
    test_assert_true(in_array($look['design']['palette'], ['clay', 'coast'], true));
    test_assert_same($winner, $headers->read(1, 1, 10, '1:1:10:20'));
    test_assert_same($latest, $headers->read(1, 1, 10, '1:1:10:20', 'footer'));
    test_assert_same(3, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_same(3, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_same($revisions, $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
    $pdo->exec("UPDATE websites SET theme_json='{}' WHERE id=20");
    echo "[PASS] Concurrent site styles save once and preserve header, footer and page revisions\n"; $passed++;

    $textPage = ['title' => 'Studio hours', 'slug' => '/studio-hours', 'content_mode' => 'blocks'];
    $textId = $app->builder()->createPage(1, 10, $textPage + [
        'block_stack_json' => json_encode([['type' => 'content', 'body' => 'Initial booking closes on Friday.']], JSON_THROW_ON_ERROR),
    ], 1);
    $revision = (string) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id=' . $textId)->fetchColumn();
    $search = new BuilderSavedText($app);
    $find = static fn (string $term): array => $search->search(1, 1, 10, '1:1:10:20', $term);
    $before = $draftWrites();
    $found = $find('initial');
    test_assert_same(['#settings-website_name'], array_column($found['settings'], 'target'));
    test_assert_same([$textId], array_column($found['pages'], 'id'));
    test_assert_same('#design-1-find-' . $revision . '-body-0-7', $found['pages'][0]['hits'][0]['target']);
    test_assert_same($before, $draftWrites());
    $app->builder()->saveDraft(1, 10, $textId, $textPage + [
        'access_revision' => $revision,
        'block_stack_json' => json_encode([['type' => 'content', 'body' => 'Booking closes on Monday.']], JSON_THROW_ON_ERROR),
    ], 1);
    $before = $draftWrites();
    test_assert_same([], $find('Friday')['pages']);
    test_assert_same([$textId], array_column($find('Monday')['pages'], 'id'));
    $pdo->beginTransaction();
    try {
        $pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
        test_assert_throws(static fn () => $find('Monday'), DomainException::class);
    } finally {
        $pdo->rollBack();
    }
    test_assert_same($before, $draftWrites());
    echo "[PASS] Saved text searches read only current revisions and recheck active owners on MariaDB\n"; $passed++;

    $pdo->exec("DELETE FROM service_events; DELETE FROM audit_logs");

    $draftPeer = new PDO($dsn . ';dbname=' . $database, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $draftPeer->exec('SET SESSION lock_wait_timeout = 1');
    $draftProbe = 'ALTER TABLE website_page_revisions ADD COLUMN draft_mdl_probe INT NULL';
    BuilderDraftTransaction::run($pdo, static function () use ($draftPeer, $draftProbe): void {
        test_assert_throws(static fn () => $draftPeer->exec($draftProbe), PDOException::class, 'Lock wait timeout');
    });
    $draftPeer->exec($draftProbe);
    echo "[PASS] Builder draft schema remains pinned until the transaction completes\n"; $passed++;

    // The stock-history read index can exceed MyISAM's smaller key limit. Remove it
    // only in this disposable fixture, so the engine guard is what this test exercises.
    $pdo->exec('ALTER TABLE audit_logs DROP INDEX idx_audit_store_variant_history,
        DROP FOREIGN KEY fk_audit_logs_actor; ALTER TABLE audit_logs ENGINE=MyISAM');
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
