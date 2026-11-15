<?php

declare(strict_types=1);

use App\Application;

require dirname(__DIR__) . '/bootstrap.php';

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
$passed = 0;
try {
    $app = new Application(['forms_delivery'=>['enabled'=>true,'transport'=>'mail','from_address'=>'sender@example.test'],'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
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
    $pdo->exec("UPDATE websites SET publish_status='published' WHERE id=20;
        INSERT INTO website_pages(id,website_id,title,slug,is_published,created_at,updated_at) VALUES(30,20,'Contact','/contact',1,NOW(),NOW());");
    $pdo->prepare('INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) VALUES(40,30,1,:content,NOW())')->execute(['content'=>'{"sections":[{"type":"form","enabled":true,"success_message":"Stored receipt"}]}']);
    $pdo->exec('UPDATE website_pages SET current_revision_id=40,published_revision_id=40 WHERE id=30');
    $request=new App\Http\Request('POST','/forms/submit/20/30',[],['name'=>'Synthetic visitor','email'=>'fixture@example.invalid','message'=>'Synthetic receipt only'],'',[]);
    $app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);
    $app->forms()->submit(20,30,$request);
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_intents')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $job=$app->queue()->claimNext('synthetic-mail-worker');$calls=0;
    $worker=new App\Services\FormsDeliveryService($app,new App\Services\FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));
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
    $app->forms()->submit(20,30,$request);$overlapJob=$app->queue()->claimNext('overlap-worker');
    $secondApp=new Application($app->config());test_assert_true($secondApp->db()->pdo() !== $pdo);$firstCalls=0;$secondCalls=0;
    $secondWorker=new App\Services\FormsDeliveryService($secondApp,new App\Services\FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$secondCalls){$secondCalls++;return true;}));
    $firstWorker=new App\Services\FormsDeliveryService($app,new App\Services\FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$firstCalls,$secondWorker,$overlapJob){$firstCalls++;$secondWorker->handle($overlapJob);return true;}));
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
    $unknown=new App\Services\FormsDeliveryService($app,new App\Services\FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function(){throw new RuntimeException('synthetic ambiguous handoff');}));
    $unknown->handle($job);$unknown->handle($job);$query=$pdo->prepare("SELECT submission_id FROM form_delivery_intents WHERE state='unknown' AND job_id=:job");$query->execute(['job'=>$job['id']]);$submission=(int)$query->fetchColumn();
    test_assert_true($submission>0);test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,$submission,1),DomainException::class);
    echo "[PASS] MariaDB ambiguous handoff persists unknown and refuses resend\n";$passed++;
    $app->forms()->submit(20,30,$request);$app->formDelivery()->saveSettings(1,10,'recipient@example.test',false,1);
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM form_delivery_intents WHERE state='queued'")->fetchColumn());
    echo "[PASS] MariaDB disable cancels unclaimed without clearing uncertain outcome\n";$passed++;
    foreach(['form_delivery_settings'=>['fk_form_delivery_settings_website','website_id','websites'], 'form_delivery_intents'=>['fk_form_delivery_intent_submission','submission_id','website_form_submissions']] as $table=>$foreign) {
        $pdo->exec('ALTER TABLE '.$table.' DROP FOREIGN KEY '.$foreign[0]);$pdo->exec('ALTER TABLE '.$table.' ENGINE=MyISAM');
        $before=(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn();test_assert_throws(static fn()=>$app->forms()->submit(20,30,$request),RuntimeException::class);
        test_assert_same($before,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
        $pdo->exec('ALTER TABLE '.$table.' ENGINE=InnoDB');$pdo->exec('ALTER TABLE '.$table.' ADD CONSTRAINT '.$foreign[0].' FOREIGN KEY ('.$foreign[1].') REFERENCES '.$foreign[2].'(id) ON DELETE CASCADE');
        echo "[PASS] MariaDB nontransactional $table refused before receipt writes\n";$passed++;
    }
    $pdo->exec('DELETE FROM website_form_submissions');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_intents')->fetchColumn());
    $pdo->exec('DELETE FROM websites WHERE id=20');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
    echo "[PASS] MariaDB deletion lifecycle removes dependent recipient snapshots and settings\n";$passed++;
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
echo 'Passed: ' . $passed . '; Failed: 0' . PHP_EOL;
