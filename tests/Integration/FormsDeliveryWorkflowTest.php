<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';

use App\Application;
use App\Http\Request;
use App\Http\Response;

require dirname(__DIR__) . '/bootstrap.php';

/** @return array{payload:array<mixed>} */
function forms_fixture_backup_job(PDO $pdo, int $jobId, string $type): array
{
    $query = $pdo->prepare('SELECT payload_json FROM jobs WHERE id = :id AND type = :type');
    $query->execute(['id' => $jobId, 'type' => $type]);
    $payload = $query->fetchColumn();
    test_assert_true(is_string($payload));
    return ['payload' => json_decode($payload, true, 32, JSON_THROW_ON_ERROR)];
}

function forms_fixture_restore_preserves_receipts(Application $app, Application $secondApp, string $root): void
{
    $pdo = $app->db()->pdo();
    $fkRule = $pdo->query("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='website_form_submissions' AND REFERENCED_TABLE_NAME='website_pages'");
    test_assert_same('SET NULL', $fkRule->fetchColumn());

    $sites = str_replace('\\', '/', (string) realpath($root)) . '/sites';
    $public = $sites . '/service-10/public';
    test_assert_true(mkdir($public . '/contact', 0700, true));
    $output = $public . '/contact/index.html';
    $oldHtml = '<p>Current synthetic public page</p>';
    test_assert_same(strlen($oldHtml), file_put_contents($output, $oldHtml));
    $pdo->prepare('UPDATE websites SET site_path = :path WHERE id = 20')->execute(['path' => $public]);
    $pdo->exec("UPDATE website_pages SET title='Restored contact page' WHERE id=30;
        INSERT INTO customers (id,name,billing_email,created_at,updated_at)
        VALUES (2,'Neighboring customer','neighbor@example.invalid',NOW(),NOW());
        INSERT INTO users (id,customer_id,name,email,password_hash,created_at,updated_at)
        VALUES (2,2,'Neighboring owner','neighbor-owner@example.invalid','fixture-unused',NOW(),NOW());
        INSERT INTO user_roles (user_id,role_id,created_at) VALUES (2,1,NOW());
        INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES (11,1,1,'Sibling site','website_hosting','active','paid',NOW(),NOW()),
               (12,2,1,'Neighboring site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites (id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at)
        VALUES (21,11,'Sibling site','/synthetic-unused-sibling','draft','{}',1,NOW(),NOW()),
               (22,12,'Neighboring site','/synthetic-unused-neighbor','draft','{}',1,NOW(),NOW());");

    $received = static fn (): array => $pdo->query('SELECT * FROM website_form_submissions ORDER BY id')->fetchAll();
    $delivery = static fn (): array => $pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll();
    $original = $received();
    $archivedId = (int) $original[0]['id'];
    $archiveRevision = (int) $original[0]['inbox_revision'];
    test_assert_same('saved', $app->forms()->changeInboxStatus(1, 10, $archivedId, 1, $archiveRevision, true));
    $beforeReceipts = $received();
    $beforeIntents = $delivery();
    test_assert_same('accepted', $beforeIntents[0]['state']);
    $ownerView = $app->forms()->workspace(1, 10, submissionId: $archivedId, archiveView: true, includeSavedAlertRecipient: true);
    $ordinaryDetail = $app->forms()->workspace(1, 10, submissionId: $archivedId, archiveView: true);
    $ordinaryList = $app->forms()->workspace(1, 10, archiveView: true, includeSavedAlertRecipient: true);
    test_assert_same($beforeIntents[0]['recipient'], $ownerView['message']['email_saved_recipient'] ?? null);
    test_assert_true(!isset($ordinaryDetail['message']['email_saved_recipient']) && !isset($ordinaryDetail['message']['recipient']));
    test_assert_true(!isset($ordinaryList['messages'][0]['email_saved_recipient']) && !isset($ordinaryList['messages'][0]['recipient']));
    test_assert_same($beforeIntents, $delivery());
    test_assert_true(count($beforeReceipts) >= 2);
    foreach ($beforeReceipts as $receipt) {
        test_assert_same(30, (int) $receipt['source_page_id']);
        test_assert_same('Contact', $receipt['source_page_title']);
    }

    $backupJob = forms_fixture_backup_job($pdo, $app->backups()->queueManualBackupForCustomer(1, 10, 1), 'backup.create');
    $app->backups()->handle($backupJob);
    $backupId = (int) $backupJob['payload']['backup_id'];
    $backupRow = $pdo->query("SELECT status, storage_path, content_summary_json FROM backups WHERE id=$backupId")->fetch();
    test_assert_same('completed', $backupRow['status']);
    $originalBytes = file_get_contents($backupRow['storage_path']);
    test_assert_true(is_string($originalBytes));
    $snapshot = json_decode($originalBytes, true, 32, JSON_THROW_ON_ERROR);
    $summary = json_decode($backupRow['content_summary_json'], true, 32, JSON_THROW_ON_ERROR);
    test_assert_same(1, $snapshot['version']);
    test_assert_same(hash('sha256', $originalBytes), $summary['integrity']['sha256']);
    test_assert_same(['Restored contact page'], array_column($snapshot['website']['pages'], 'title'));
    test_assert_true(!str_contains($originalBytes, 'Synthetic receipt only'));
    test_assert_true(!str_contains($originalBytes, '"submissions"') && !str_contains($originalBytes, '"delivery_intents"'));

    $assertUnchanged = static function () use ($pdo, $received, $delivery, $beforeReceipts, $beforeIntents, $output, $oldHtml): void {
        test_assert_same($beforeReceipts, $received());
        test_assert_same($beforeIntents, $delivery());
        test_assert_same(30, (int) $pdo->query("SELECT id FROM website_pages WHERE website_id=20 AND slug='/contact'")->fetchColumn());
        test_assert_same($oldHtml, file_get_contents($output));
    };
    $queue = static fn (): array => forms_fixture_backup_job($pdo, $app->backups()->queueRestore(10, $backupId, 1), 'backup.restore');
    $restoreStatus = static function (array $job) use ($pdo): string {
        $find = $pdo->prepare('SELECT status FROM backup_restores WHERE id = :id');
        $find->execute(['id' => $job['payload']['backup_restore_id']]);
        return (string) $find->fetchColumn();
    };
    test_assert_throws(fn () => $app->backups()->queueRestore(11, $backupId, 1), RuntimeException::class, 'Backup not found');
    $assertUnchanged();

    $damaged = $queue();
    test_assert_same(1, file_put_contents($backupRow['storage_path'], ' ', FILE_APPEND));
    test_assert_throws(fn () => $app->backups()->handleRestore($damaged), RuntimeException::class);
    test_assert_same('failed', $restoreStatus($damaged));
    $assertUnchanged();
    test_assert_same(strlen($originalBytes), file_put_contents($backupRow['storage_path'], $originalBytes));

    echo "[PASS] MariaDB denied and corrupt restores leave receipts, delivery intents and public output unchanged\n";

    $restored = $queue();
    $app->backups()->handleRestore($restored);
    test_assert_same('completed', $restoreStatus($restored));
    $replacement = (int) $pdo->query("SELECT id FROM website_pages WHERE website_id=20 AND slug='/contact'")->fetchColumn();
    test_assert_true($replacement > 0 && $replacement !== 30);
    $restoredHtml = file_get_contents($output);
    test_assert_true(is_string($restoredHtml) && str_contains($restoredHtml, 'Restored contact page'));
    test_assert_true(str_contains($restoredHtml, 'action="https://platform.example.test/forms/submit/20/' . $replacement . '"'));
    test_assert_true(str_contains($restoredHtml, 'src="https://platform.example.test/assets/builder-form-attempt.js"'));
    test_assert_true(!str_contains($restoredHtml, 'Synthetic receipt only'));

    $detached = array_map(static fn (array $receipt): array => array_replace($receipt, ['page_id' => null]), $beforeReceipts);
    test_assert_same($detached, $received());
    test_assert_same($beforeIntents, $delivery());
    $inbox = $app->forms()->workspace(1, 10)['messages'];
    $archive = $app->forms()->workspace(1, 10, null, null, true)['messages'];
    test_assert_same(count($beforeReceipts) - 1, count($inbox));
    $dashboard = App\Services\DashboardWorkQueues::forCustomer(
        $pdo, ['id'=>1,'customer_id'=>1,'roles'=>['customer']], [$app->services()->forCustomer(1, 10)], '', ''
    );
    test_assert_same(false, $dashboard['partial']);
    test_assert_same(['messages' => count($app->forms()->workspace(1, 10, review: 'needs')['messages'])],
        $dashboard['sites'][0]['counts']);
    test_assert_same($detached, $received());
    test_assert_same($beforeIntents, $delivery());
    test_assert_same([$archivedId], array_map('intval', array_column($archive, 'id')));
    test_assert_same('Contact', $inbox[0]['page_title']);
    test_assert_same('Contact', $archive[0]['page_title']);
    test_assert_same('accepted', $archive[0]['email_state']);
    test_assert_same('Contact', $app->forms()->workspace(1, 10, null, $archivedId)['message']['page_title']);
    $overview = $app->forms()->recentForWebsite(20, 25, true);
    test_assert_same(array_column($inbox, 'id'), array_column($overview, 'id'));
    test_assert_same('Contact', $overview[0]['page_title']);
    test_assert_same([], $app->forms()->recentForWebsite(21));
    foreach ([[1, 11], [2, 10], [2, 12]] as [$customer, $service]) {
        test_assert_throws(fn () => $app->forms()->workspace($customer, $service, null, $archivedId), RuntimeException::class);
        test_assert_same('unavailable', $app->forms()->changeInboxStatus($customer, $service, $archivedId, $customer, $archiveRevision + 1, false));
    }
    test_assert_same('stale', $app->forms()->changeInboxStatus(1, 10, $archivedId, 1, $archiveRevision, false));
    test_assert_same('saved', $app->forms()->changeInboxStatus(1, 10, $archivedId, 1, $archiveRevision + 1, false));
    test_assert_same([], $app->forms()->workspace(1, 10, null, null, true)['messages']);
    test_assert_same($beforeIntents, $delivery());

    $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
    $post = static function (int $pageId) use ($router, $app): Response {
        return $router->dispatch(new Request('POST', '/forms/submit/20/' . $pageId, [], [
            'name' => 'Replacement visitor', 'email' => 'replacement@example.invalid', 'message' => 'New synthetic message',
        ], '', []), $app);
    };
    $counts = static function () use ($pdo): array {
        $count = [];
        foreach (['website_form_submissions', 'form_delivery_intents', 'jobs', 'audit_logs', 'service_events'] as $table) {
            $count[$table] = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        }
        return $count;
    };
    $status = new ReflectionProperty(Response::class, 'status');
    $body = new ReflectionProperty(Response::class, 'body');
    $beforePost = $counts();
    $denied = $post(30);
    test_assert_same(503, $status->getValue($denied));
    test_assert_true(!str_contains((string) $body->getValue($denied), 'Synthetic receipt only'));
    test_assert_same($beforePost, $counts());
    test_assert_same($restoredHtml, file_get_contents($output));
    test_assert_same(200, $status->getValue($post($replacement)));
    $newReceipt = $pdo->query('SELECT id, page_id, source_page_id, source_page_title FROM website_form_submissions ORDER BY id DESC LIMIT 1')->fetch();
    test_assert_same([$replacement, $replacement, 'Restored contact page'], [
        (int) $newReceipt['page_id'], (int) $newReceipt['source_page_id'], $newReceipt['source_page_title'],
    ]);
    echo "[PASS] MariaDB Builder v1 restore detaches receipts and preserves both inbox folders, their access and original delivery state\n";

    // A competing transaction prevents detachment of the new receipt from the replacement page.
    $busy = $queue();
    $second = $secondApp->db()->pdo();
    $timeout = (int) $pdo->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
    $postRestoreReceipts = $received();
    $postRestoreIntents = $delivery();
    $second->beginTransaction();
    try {
        $lock = $second->prepare('SELECT id FROM website_form_submissions WHERE id = :id FOR UPDATE');
        $lock->execute(['id' => $newReceipt['id']]);
        test_assert_same((int) $newReceipt['id'], (int) $lock->fetchColumn());
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
        test_assert_throws(fn () => $app->backups()->handleRestore($busy), RuntimeException::class, 'outcome is unconfirmed');
        test_assert_same('running', $restoreStatus($busy));
    } finally {
        $second->rollBack();
        $pdo->exec("SET SESSION innodb_lock_wait_timeout = $timeout");
    }
    test_assert_throws(fn () => $app->backups()->handleRestore($busy), App\Services\RestoreExecutionRejected::class, 'running or unresolved');
    test_assert_throws($queue, RuntimeException::class, 'already queued or running');
    test_assert_same('running', $restoreStatus($busy));
    test_assert_same($postRestoreReceipts, $received());
    test_assert_same($postRestoreIntents, $delivery());
    test_assert_same($replacement, (int) $pdo->query("SELECT id FROM website_pages WHERE website_id=20 AND slug='/contact'")->fetchColumn());
    test_assert_same($restoredHtml, file_get_contents($output));
    echo "[PASS] MariaDB contended restore preserves receipts and output and refuses replay once the lock is released\n";
}

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_forms_delivery_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$root = sys_get_temp_dir() . '/' . $database;
$passed = 0;
try {
    test_assert_true(mkdir($root, 0700));
    $app = new Application(['url' => 'https://platform.example.test', 'forms_delivery'=>['enabled'=>true,'transport'=>'mail','from_address'=>'sender@example.test',
        'outbound' => ['domain' => 'example.test', 'ipv4' => '192.0.2.36']],'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'paths' => ['uploads' => $root . '/uploads', 'backups' => $root . '/backups', 'sites' => $root . '/sites']]);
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
    $pdo->exec("UPDATE websites SET publish_status='published' WHERE id=20;
        INSERT INTO website_pages(id,website_id,title,slug,is_published,created_at,updated_at) VALUES(30,20,'Contact','/contact',1,NOW(),NOW());");
    $pdo->prepare('INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) VALUES(40,30,1,:content,NOW())')->execute(['content'=>'{"sections":[{"type":"form","enabled":true,"success_message":"Stored receipt"}]}']);
    $pdo->exec('UPDATE website_pages SET current_revision_id=40,published_revision_id=40 WHERE id=30');
    $queryFields = ['name'=>'Sample URL visitor','email'=>'url@example.invalid','phone'=>'555-0198','message'=>'Sample URL message',
        'contact_extra'=>'ignored URL value'];
    $queryOnly = new Request('POST','/forms/submit/20/30',$queryFields,[],'',[]);
    test_assert_throws(fn () => $app->forms()->submit(20,30,$queryOnly), RuntimeException::class, 'Name, email, and message are required.');
    foreach (['website_form_submissions','form_delivery_intents','jobs'] as $table) {
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
    }
    $request=new Request('POST','/forms/submit/20/30',$queryFields,['name'=>'Synthetic visitor','email'=>'fixture@example.invalid','message'=>'Synthetic receipt only'],'',[]);
    $app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);
    $app->forms()->submit(20,30,$request);
    $contact = $pdo->query('SELECT submitted_name,submitted_email,submitted_phone,submitted_message FROM website_form_submissions')->fetch();
    test_assert_same(['submitted_name'=>'Synthetic visitor','submitted_email'=>'fixture@example.invalid','submitted_phone'=>null,
        'submitted_message'=>'Synthetic receipt only'],$contact);
    echo "[PASS] MariaDB receives contact fields only from the POST body and ignores URL metadata\n";$passed++;
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_intents')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $job=$app->queue()->claimNext('synthetic-mail-worker');$calls=0;
    $worker=new App\Services\FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));
    $worker->handle($job);$worker->handle($job);test_assert_same(1,$calls);test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
    $app->queue()->complete((int)$job['id'],(int)$job['attempt_id']);
    echo "[PASS] MariaDB atomic intent/job and fake transport claimed once without real email\n";$passed++;
    $pdo->exec("INSERT INTO users (id,customer_id,name,email,password_hash,created_at,updated_at)
        VALUES (1,1,'Synthetic inbox owner','inbox@example.invalid','fixture-unused',NOW(),NOW());
        INSERT INTO roles (id,name) VALUES (1,'customer'),(2,'admin');
        INSERT INTO user_roles (user_id,role_id,created_at) VALUES (1,1,NOW());");
    test_assert_same('saved', $app->forms()->changeInboxStatus(1,10,1,1,0,true));
    test_assert_same([], $app->forms()->workspace(1,10)['messages']);
    test_assert_same('accepted', $app->forms()->workspace(1,10,null,null,true)['messages'][0]['email_state']);
    test_assert_same('stale', $app->forms()->changeInboxStatus(1,10,1,1,0,false));
    $pdo->exec('INSERT INTO user_roles (user_id,role_id,created_at) VALUES (1,2,NOW())');
    test_assert_same('unavailable', $app->forms()->changeInboxStatus(1,10,1,1,1,false));
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=2');
    test_assert_same('saved', $app->forms()->changeInboxStatus(1,10,1,1,1,false));
    test_assert_same([], $app->forms()->workspace(1,10,null,null,true)['messages']);
    echo "[PASS] MariaDB archive/restore checks current owner and preserves delivery state\n";$passed++;
    $reviewWorker = new Application($app->config());
    test_assert_true($reviewWorker->db()->pdo() !== $pdo);
    $oldJobs = $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
    test_assert_same('saved', $app->forms()->changeReviewStatus(1,10,1,1,2,true));
    test_assert_same('stale', $reviewWorker->forms()->changeReviewStatus(1,10,1,1,2,false));
    test_assert_same('stale', $reviewWorker->forms()->changeInboxStatus(1,10,1,1,2,true));
    $reviewed = $reviewWorker->forms()->workspace(1,10,review:'reviewed')['messages'];
    test_assert_same([1], array_map('intval', array_column($reviewed,'id')));
    test_assert_same('accepted', $reviewed[0]['email_state']);
    test_assert_same(null, $reviewed[0]['inbox_archived_at']);
    $pdo->exec("CREATE TRIGGER reject_review_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic review audit failure'");
    try {
        test_assert_throws(fn()=>$app->forms()->changeReviewStatus(1,10,1,1,3,false), RuntimeException::class);
        test_assert_same(3,(int)$reviewWorker->forms()->workspace(1,10,submissionId:1)['message']['inbox_revision']);
        test_assert_true($reviewWorker->forms()->workspace(1,10,submissionId:1)['message']['inbox_reviewed_at']!==null);
    } finally { $pdo->exec('DROP TRIGGER reject_review_audit'); }
    test_assert_same('saved', $reviewWorker->forms()->changeReviewStatus(1,10,1,1,3,false));
    test_assert_same([1], array_map('intval', array_column($app->forms()->workspace(1,10,review:'needs')['messages'],'id')));
    test_assert_same($oldJobs,$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    echo "[PASS] MariaDB review filters and shared revision prevent stale changes; failed audit rolls back without mail or folder changes\n"; $passed++;
    $builder = $app->builder();
    $gatedPage = $builder->createPage(1, 10, ['title' => 'Workshop draft', 'slug' => '/workshop-draft'], 1);
    $offerId = $app->paidAccessOffers()->save(1, 10, null, 0, ['name' => 'Workshop offer', 'price' => '5.00',
        'term' => 'once', 'pages' => [(string) $gatedPage], 'create_key' => str_repeat('f', 32)], 1);
    $draftId = $builder->pageForCustomerService(1, 10, $gatedPage)['page']['current_revision_id'];
    $gateInput = ['title' => 'Private workshop title', 'slug' => '/workshop-draft', 'hero_heading' => 'Member heading',
        'hero_body' => 'Protected draft text', 'access_visibility' => 'members', 'access_offer' => (string) $offerId,
        'access_visitor_copy' => 'Workshop enquiries are welcome.', 'access_revision' => (string) $draftId];
    $builder->saveDraft(1, 10, $gatedPage, $gateInput, 1);
    $blockedPreview = $builder->previewHtml(1, 10, $gatedPage, 'visitor', true);
    test_assert_true(str_contains($blockedPreview, 'Workshop enquiries are welcome.') && !str_contains($blockedPreview, 'Private workshop title')
        && !str_contains($blockedPreview, 'Protected draft text'));
    test_assert_throws(fn () => $builder->saveDraft(1, 10, $gatedPage, ['access_visibility' => 'everyone'] + $gateInput, 1),
        App\Services\BuilderPageValidationException::class);
    $previous = $pdo->query('SELECT id, published_revision_id FROM website_pages ORDER BY id')->fetchAll();
    $eventsBeforeBlock = (int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
    test_assert_throws(fn () => $builder->publishWebsite(1, 10, 1), RuntimeException::class, 'Protected publishing');
    test_assert_same($previous, $pdo->query('SELECT id, published_revision_id FROM website_pages ORDER BY id')->fetchAll());
    test_assert_same($eventsBeforeBlock, (int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    echo "[PASS] MariaDB locked Builder publication refuses a private draft without changing release state\n";$passed++;
    // End this fixture before the later receipt-retention test backs up and
    // restores public pages. A protected draft must continue to block recovery.
    $pdo->prepare('DELETE FROM paid_access_offers WHERE id = :offer AND website_id = 20')->execute(['offer' => $offerId]);
    $pdo->prepare('DELETE FROM website_pages WHERE id = :page AND website_id = 20')->execute(['page' => $gatedPage]);
    $app->forms()->submit(20,30,$request);$overlapJob=$app->queue()->claimNext('overlap-worker');
    $secondApp=new Application($app->config());test_assert_true($secondApp->db()->pdo() !== $pdo);$firstCalls=0;$secondCalls=0;
    $secondWorker=new App\Services\FormsDeliveryService($secondApp,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$secondCalls){$secondCalls++;return true;}));
    $firstWorker=new App\Services\FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$firstCalls,$secondWorker,$overlapJob){$firstCalls++;$secondWorker->handle($overlapJob);return true;}));
    $firstWorker->handle($overlapJob);test_assert_same(1,$firstCalls);test_assert_same(0,$secondCalls);
    $query=$pdo->prepare('SELECT state FROM form_delivery_intents WHERE job_id=:job');$query->execute(['job'=>$overlapJob['id']]);test_assert_same('unknown',$query->fetchColumn());
    $app->queue()->complete((int)$overlapJob['id'],(int)$overlapJob['attempt_id']);
    echo "[PASS] MariaDB two-connection handoff interleaving preserves unknown fence with one fake send\n";$passed++;
    foreach(['form_delivery_intents','jobs','audit_logs'] as $fail) {
        $tables=['website_form_submissions','service_events','audit_logs','form_delivery_intents','jobs'];$before=[];foreach($tables as $table){$before[$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();}
        $pdo->exec("CREATE TRIGGER reject_delivery BEFORE INSERT ON $fail FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic outbox failure'");
        test_assert_throws(static fn()=>$app->forms()->submit(20,30,$request),RuntimeException::class);
        foreach($tables as $table){test_assert_same($before[$table],(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());}
        $pdo->exec('DROP TRIGGER reject_delivery');echo "[PASS] MariaDB $fail rollback includes outbox and queue\n";$passed++;
    }
    test_assert_throws(static fn()=>$pdo->exec("INSERT INTO form_delivery_intents(submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at) SELECT submission_id,website_id,service_id,customer_id,recipient,config_revision,state,NOW(),NOW() FROM form_delivery_intents LIMIT 1"),PDOException::class);
    echo "[PASS] MariaDB unique submission intent enforced\n";$passed++;
    $app->forms()->submit(20,30,$request);$job=$app->queue()->claimNext('synthetic-mail-worker');
    $unknown=new App\Services\FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function(){throw new RuntimeException('synthetic ambiguous handoff');}));
    $unknown->handle($job);$unknown->handle($job);$query=$pdo->prepare("SELECT submission_id FROM form_delivery_intents WHERE state='unknown' AND job_id=:job");$query->execute(['job'=>$job['id']]);$submission=(int)$query->fetchColumn();
    test_assert_true($submission>0);test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,$submission,1),DomainException::class);
    echo "[PASS] MariaDB ambiguous handoff persists unknown and refuses resend\n";$passed++;
    $app->forms()->submit(20,30,$request);
    $stopped=$pdo->query("SELECT id,submission_id,job_id FROM form_delivery_intents WHERE state='queued' ORDER BY id DESC LIMIT 1")->fetch();
    $jobId=(int)$stopped['job_id']; $receiptId=(int)$stopped['submission_id'];
    $pdo->prepare("UPDATE jobs SET status='failed',last_error='fixture-private-forms-alert' WHERE id=?")->execute([$jobId]);
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $detail=$app->forms()->workspace(1,10,submissionId:$receiptId)['message'];
        test_assert_same('queue_stopped',$detail['email_state']);
        test_assert_true(!(bool)$detail['email_can_retry']);
        test_assert_true(!str_contains(json_encode($detail,JSON_THROW_ON_ERROR),'fixture-private-forms-alert'));
        $review=$app->forms()->workspace(1,10,alertAttention:true);
        test_assert_true(in_array($receiptId,array_map('intval',array_column($review['messages'],'id')),true));
        test_assert_same('queued',$pdo->query('SELECT state FROM form_delivery_intents WHERE job_id='.$jobId)->fetchColumn());
    } finally { $pdo->rollBack(); }
    echo "[PASS] MariaDB stopped queued alert appears in private review with no write or resend\n";$passed++;
    $queue = new App\Services\FormReviewQueue(false, true, $receiptId + 1, 30,
        App\Services\FormInboxDateRange::fromInput(null, null), 'Synthetic visitor');
    $intentsBeforeReview = $pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll();
    $jobsBeforeReview = $pdo->query('SELECT * FROM jobs ORDER BY id')->fetchAll();
    test_assert_same(['status'=>'outside'], $app->forms()->reviewAndContinue(1, 10, 1, 1, 4, $queue));
    test_assert_same(['status'=>'saved', 'next'=>$submission], $app->forms()->reviewAndContinue(1, 10, $receiptId, 1, 0, $queue));
    test_assert_same(['status'=>'stale'], $reviewWorker->forms()->reviewAndContinue(1, 10, $receiptId, 1, 0, $queue));
    test_assert_same(null, $reviewWorker->forms()->workspace(1, 10, submissionId:$submission)['message']['inbox_reviewed_at']);
    test_assert_same($intentsBeforeReview, $pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll());
    test_assert_same($jobsBeforeReview, $pdo->query('SELECT * FROM jobs ORDER BY id')->fetchAll());
    echo "[PASS] MariaDB review stays within matching alert receipts without changing any intent or delivery job\n";$passed++;
    $app->forms()->submit(20,30,$request);
    $reservation = $app->queue()->claimNext('fixture-unstarted-worker');
    test_assert_true(is_array($reservation));
    $reservedId = (int) $reservation['id'];
    $reservedReceipt = $pdo->prepare("SELECT submission_id FROM form_delivery_intents WHERE job_id=? AND state='queued' AND claim_token IS NULL");
    $reservedReceipt->execute([$reservedId]);
    $reservedMessage = (int) $reservedReceipt->fetchColumn();
    test_assert_true($reservedMessage > 0);
    $getReserved = static fn (): array => $app->forms()->workspace(1,10,submissionId:$reservedMessage)['message'];
    test_assert_same('queued',$getReserved()['email_state']);
    $pdo->prepare('UPDATE jobs SET reserved_at=DATE_SUB(NOW(), INTERVAL 16 MINUTE) WHERE id=?')->execute([$reservedId]);
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $delayed = $getReserved();
        test_assert_same('queue_delayed',$delayed['email_state']);
        test_assert_true(!(bool)$delayed['email_can_retry']);
        test_assert_true(!str_contains(json_encode($delayed, JSON_THROW_ON_ERROR),'fixture-unstarted-worker'));
        $review = $app->forms()->workspace(1,10,alertAttention:true);
        test_assert_true(in_array($reservedMessage,array_map('intval',array_column($review['messages'],'id')),true));
        $reservedReceipt->execute([$reservedId]);
        test_assert_same($reservedMessage,(int)$reservedReceipt->fetchColumn());
    } finally { $pdo->rollBack(); }
    test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,$reservedMessage,1),DomainException::class);
    $beforeCalls = $calls;
    $worker->handle($reservation); $worker->handle($reservation);
    test_assert_same($beforeCalls+1,$calls);
    test_assert_true($app->queue()->complete($reservedId,(int)$reservation['attempt_id']));
    test_assert_same('accepted',$getReserved()['email_state']);
    echo "[PASS] MariaDB old unstarted reservation needs review; original handler can still send once to the fake transport\n";$passed++;

    $app->formDelivery()->saveSettings(1,10,'recipient@example.test',false,1);
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM form_delivery_intents WHERE state='queued'")->fetchColumn());
    echo "[PASS] MariaDB disable cancels unclaimed without clearing uncertain outcome\n";$passed++;
    foreach(['form_delivery_settings'=>['fk_form_delivery_settings_website','website_id','websites'], 'form_delivery_intents'=>['fk_form_delivery_intent_submission','submission_id','website_form_submissions']] as $table=>$foreign) {
        $pdo->exec('ALTER TABLE '.$table.' DROP FOREIGN KEY '.$foreign[0]);$pdo->exec('ALTER TABLE '.$table.' ENGINE=MyISAM');
        $before=(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn();test_assert_throws(static fn()=>$app->forms()->submit(20,30,$request),RuntimeException::class);
        test_assert_same($before,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
        $pdo->exec('ALTER TABLE '.$table.' ENGINE=InnoDB');$pdo->exec('ALTER TABLE '.$table.' ADD CONSTRAINT '.$foreign[0].' FOREIGN KEY ('.$foreign[1].') REFERENCES '.$foreign[2].'(id) ON DELETE CASCADE');
        echo "[PASS] MariaDB nontransactional $table refused before receipt writes\n";$passed++;
    }
    // Scoped HTTP saves acknowledge repeats without cancelling alerts created after the first save.
    $receipt=$app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,2,1,20);
    test_assert_same('3',$receipt['revision']);
    $app->forms()->submit(20,30,$request);
    $pendingBefore=$pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll();
    $auditsBefore=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    test_assert_same($receipt,$app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,2,1,20));
    test_assert_same($pendingBefore,$pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll());
    test_assert_same($auditsBefore,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_throws(fn()=>$secondApp->formDelivery()->saveSettings(1,10,'competing@example.invalid',false,2,1,20),App\Services\FormsSettingsConflict::class);
    echo "[PASS] MariaDB scoped receipt and stale repeat preserve newer alert while different stale edits conflict\n";$passed++;
    $pdo->exec("CREATE TRIGGER reject_settings_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic settings audit failure'");
    try { test_assert_throws(fn()=>$app->formDelivery()->saveSettings(1,10,'changed@example.invalid',false,3,1,20),RuntimeException::class); }
    finally { $pdo->exec('DROP TRIGGER reject_settings_audit'); }
    test_assert_same(3,(int)$pdo->query('SELECT revision FROM form_delivery_settings WHERE website_id=20')->fetchColumn());
    test_assert_same($pendingBefore,$pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll());
    echo "[PASS] MariaDB scoped audit failure rolls back settings and pending-alert cancellation\n";$passed++;
    $second=$secondApp->db()->pdo();$second->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach (["SELECT id FROM users WHERE id=1 FOR UPDATE","SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE","SELECT website_id FROM form_delivery_settings WHERE website_id=20 FOR UPDATE"] as $lockSql) {
        $pdo->beginTransaction();
        try { $pdo->query($lockSql)->fetchAll();test_assert_throws(fn()=>$secondApp->formDelivery()->saveSettings(1,10,'blocked@example.invalid',false,3,1,20),RuntimeException::class); }
        finally { $pdo->rollBack(); }
        test_assert_same($pendingBefore,$pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll());
        test_assert_same(3,(int)$pdo->query('SELECT revision FROM form_delivery_settings WHERE website_id=20')->fetchColumn());
    }
    echo "[PASS] MariaDB actor role and preference contention refuse writes on an independent connection\n";$passed++;
    foreach (["UPDATE users SET is_active=0 WHERE id=1","UPDATE users SET customer_id=NULL WHERE id=1","DELETE FROM user_roles WHERE user_id=1","INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())"] as $change) {
        $pdo->exec($change);
        try { test_assert_throws(fn()=>$secondApp->formDelivery()->saveSettings(1,10,'denied@example.invalid',false,3,1,20),App\Services\FormsSettingsAccessDenied::class); }
        finally { $pdo->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1; DELETE FROM user_roles WHERE user_id=1; INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW())'); }
    }
    test_assert_throws(fn()=>$secondApp->formDelivery()->saveSettings(1,10,'denied@example.invalid',false,3,1,21),App\Services\FormsSettingsAccessDenied::class);
    test_assert_same($pendingBefore,$pdo->query('SELECT * FROM form_delivery_intents ORDER BY id')->fetchAll());
    echo "[PASS] MariaDB current actor active role customer and website bindings are required before settings writes\n";$passed++;
    $heldJob = $app->queue()->claimNext('claimed-before-website-hold');
    test_assert_true(is_array($heldJob));
    $heldId = (int) $heldJob['payload']['intent_id'];
    $currentReceipt = $pdo->prepare('SELECT submission_id FROM form_delivery_intents WHERE id=? AND job_id=?');
    $currentReceipt->execute([$heldId, (int)$heldJob['id']]);
    $heldReceipt = (int) $currentReceipt->fetchColumn();
    test_assert_true($heldReceipt > 0);
    $second->exec("UPDATE services SET suspension_reason='synthetic hosting hold' WHERE id=10");
    $beforeCalls = $calls;
    $worker->handle($heldJob);
    test_assert_same($beforeCalls,$calls);
    test_assert_same('held',$pdo->query('SELECT state FROM form_delivery_intents WHERE id='.$heldId)->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT attempts FROM form_delivery_intents WHERE id='.$heldId)->fetchColumn());
    test_assert_same(false,$app->forms()->workspace(1,10,submissionId:$heldReceipt)['message']['email_can_retry']);
    test_assert_throws(fn()=>$app->formDelivery()->retryForCustomer(1,10,$heldReceipt,3),DomainException::class);
    test_assert_true($app->queue()->complete((int)$heldJob['id'],(int)$heldJob['attempt_id']));
    $second->exec('UPDATE services SET suspension_reason=NULL WHERE id=10');
    test_assert_same(null,$app->queue()->claimNext('no-automatic-replay-after-hold'));
    $app->formDelivery()->retryForCustomer(1,10,$heldReceipt,3);
    $reopened = $app->queue()->claimNext('deliberate-synthetic-retry-after-hold');
    test_assert_true(is_array($reopened));
    $worker->handle($reopened); $worker->handle($reopened);
    test_assert_same($beforeCalls+1,$calls);
    test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents WHERE id='.$heldId)->fetchColumn());
    test_assert_true($app->queue()->complete((int)$reopened['id'],(int)$reopened['attempt_id']));
    echo "[PASS] MariaDB committed hold suppresses a claimed alert and permits only deliberate current retry\n";$passed++;
    $app->formDelivery()->saveSettings(1,10,'recipient@example.test',false,3,1,20);
    forms_fixture_restore_preserves_receipts($app, $secondApp, $root);
    $passed += 2;
    $pdo->exec('DELETE FROM website_form_submissions');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_intents')->fetchColumn());
    $pdo->exec('DELETE FROM websites WHERE id=20');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
    echo "[PASS] MariaDB deletion lifecycle removes dependent recipient snapshots and settings\n";$passed++;
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    if (is_dir($root)) {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($root);
    }
    $server->exec('DROP DATABASE `' . $database . '`');
}
echo 'Passed: ' . $passed . '; Failed: 0' . PHP_EOL;
