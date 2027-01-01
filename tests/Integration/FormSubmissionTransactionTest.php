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
$database = 'sitecritter_form_receipt_test_' . bin2hex(random_bytes(8));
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
    $pdo->exec("UPDATE websites SET publish_status='published' WHERE id=20;
        INSERT INTO website_pages(id,website_id,title,slug,is_published,created_at,updated_at) VALUES(30,20,'Contact','/contact',1,NOW(),NOW());");
    $pdo->prepare('INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) VALUES(40,30,1,:content,NOW())')->execute(['content'=>'{"sections":[{"type":"form","enabled":true,"success_message":"Stored receipt"}]}']);
    $pdo->exec('UPDATE website_pages SET current_revision_id=40,published_revision_id=40 WHERE id=30');
    $request=new App\Http\Request('POST','/forms/submit/20/30',[],['name'=>'Synthetic visitor','email'=>'fixture@example.invalid','message'=>'Synthetic receipt only'],'',[]);
    $tables=['website_form_submissions','service_events','audit_logs'];
    test_assert_same('Stored receipt',$app->forms()->submit(20,30,$request));
    foreach($tables as $table){test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());}
    test_assert_same(false,$pdo->inTransaction());echo "[PASS] MariaDB receipt submission event audit commit together\n";$passed++;
    $pdo->beginTransaction();
    try {
        $anchor = (int)$pdo->query('SELECT id FROM website_form_submissions')->fetchColumn();
        $pdo->exec("INSERT INTO website_form_submissions
            (website_id,page_id,submitted_name,submitted_email,submitted_message,created_at)
            VALUES (20,30,'Exact','fixture@example.invalid','An earlier question',NOW()),
                (20,30,'Uppercase','Fixture@example.invalid','Different bytes',NOW()),
                (20,30,'Trailing space','fixture@example.invalid ','Padded address',NOW()),
                (20,30,'Earlier','fixture@example.invalid','Older question','2020-01-01 00:00:00')");
        $history = App\Services\FormInboxHistory::read($pdo, 1, 10, 20, $anchor, 'fixture@example.invalid', null);
        test_assert_same(['Exact', 'Earlier'], array_column($history->messages, 'name'));
        $older = App\Services\FormInboxHistory::read($pdo, 1, 10, 20, $anchor, 'fixture@example.invalid', $history->messages[0]['id']);
        test_assert_same(['Earlier'], array_column($older->messages, 'name'));
    } finally {
        $pdo->rollBack();
    }
    echo "[PASS] MariaDB message history keeps address matches exact under the website collation\n";
    $passed++;
    $pdo->exec("UPDATE form_delivery_intents SET state='unknown'");
    $problem=$app->forms()->workspace(1,10,alertAttention:true);
    test_assert_same(['inbox'=>1,'archive'=>0],$problem['alertAttentionCounts']);
    test_assert_same(1,count($problem['messages']));
    $pdo->exec("UPDATE form_delivery_intents SET customer_id=2");
    $mismatch=$app->forms()->workspace(1,10,alertAttention:true);
    test_assert_same(['inbox'=>0,'archive'=>0],$mismatch['alertAttentionCounts']);
    test_assert_same(['inbox'=>1,'archive'=>0],$mismatch['folderCounts']);
    test_assert_same([],$mismatch['messages']);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    echo "[PASS] MariaDB alert attention totals stay bound to the saved receipt and current account without enqueuing mail\n";$passed++;
    $pdo->beginTransaction();
    try {
        $intent=(int)$pdo->query('SELECT id FROM form_delivery_intents')->fetchColumn();
        $job=$app->queue()->dispatch('forms.deliver',['intent_id'=>$intent]);
        $pdo->prepare("UPDATE form_delivery_intents SET customer_id=1,state='queued',job_id=? WHERE id=?")->execute([$job,$intent]);
        $due=$pdo->prepare('UPDATE jobs SET available_at=? WHERE id=?');
        foreach (['2099-01-01 00:00:00'=>false,'2000-01-01 00:00:00'=>true] as $when=>$isOverdue) {
            $due->execute([$when,$job]);
            $beforeJobs=$pdo->query('SELECT * FROM jobs')->fetchAll(PDO::FETCH_ASSOC);
            $beforeIntents=$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll(PDO::FETCH_ASSOC);
            $beforeReceipts=$pdo->query('SELECT * FROM website_form_submissions')->fetchAll(PDO::FETCH_ASSOC);
            $workspace=$app->forms()->workspace(1,10,alertAttention:true);
            test_assert_same(['inbox'=>$isOverdue?1:0,'archive'=>0],$workspace['alertAttentionCounts']);
            test_assert_same($isOverdue?1:0,count($workspace['messages']));
            if ($isOverdue) {
                test_assert_same('queue_waiting',$workspace['messages'][0]['email_state']);
                test_assert_true(!(bool)$workspace['messages'][0]['email_can_retry']);
            }
            test_assert_same($beforeJobs,$pdo->query('SELECT * FROM jobs')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($beforeIntents,$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($beforeReceipts,$pdo->query('SELECT * FROM website_form_submissions')->fetchAll(PDO::FETCH_ASSOC));
        }
    } finally {
        $pdo->rollBack();
    }
    $pdo->exec("UPDATE form_delivery_intents SET customer_id=1,state='disabled'");
    echo "[PASS] MariaDB overdue unclaimed alert is visible without changing its queue job or saved receipt\n";$passed++;
    $otherConnection = new PDO($dsn . ';dbname=' . $database, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    App\Services\FormRequestLimit::reserve($pdo, 20, 2, 120);
    App\Services\FormRequestLimit::reserve($otherConnection, 20, 2, 124);
    test_assert_throws(static fn () => App\Services\FormRequestLimit::reserve($pdo, 20, 2, 125), App\Services\FormRequestLimitReached::class);
    App\Services\FormRequestLimit::reserve($otherConnection, 20, 2, 180);
    test_assert_same(1, (int) $pdo->query('SELECT attempts FROM website_form_request_windows WHERE website_id=20')->fetchColumn());
    foreach ($tables as $table) {
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
    }
    unset($otherConnection);
    echo "[PASS] MariaDB contact rate window is shared across connections and rotates without receipt side effects\n";
    $passed++;
    foreach(['service_events','audit_logs'] as $fail) {
        foreach($tables as $table){$pdo->exec('DELETE FROM '.$table);}
        $pdo->exec("CREATE TRIGGER reject_form_receipt BEFORE INSERT ON $fail FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic receipt failure'");
        test_assert_throws(static fn()=>$app->forms()->submit(20,30,$request),RuntimeException::class);
        foreach($tables as $table){test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());}
        test_assert_same(false,$pdo->inTransaction());$pdo->exec('DROP TRIGGER reject_form_receipt');
        echo "[PASS] MariaDB $fail trigger rolls back entire receipt\n";$passed++;
    }
    $pdo->beginTransaction();$pdo->exec("INSERT INTO service_events(service_id,event_type,message,created_at) VALUES(10,'caller','Unrelated caller work',NOW())");
    test_assert_throws(static fn()=>$app->forms()->submit(20,30,$request),RuntimeException::class);
    test_assert_same(true,$pdo->inTransaction());test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());$pdo->rollBack();
    echo "[PASS] MariaDB ambient transaction and caller work preserved\n";$passed++;
    $firstAttempt = ['name'=>'Synthetic visitor','email'=>'fixture@example.invalid','message'=>'Exact unconfirmed retry',
        'form_attempt'=>str_repeat('b',32)];
    $tokenPost = static fn (array $body): App\Http\Request => new App\Http\Request('POST','/forms/submit/20/30',[],$body,'',[]);
    $fault = new class($dsn . ';dbname=' . $database,$user,$password) extends PDO {
        public function __construct(string $dsn,string $user,string $password)
        { parent::__construct($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
        public function commit(): bool {
            $committed=parent::commit();
            if ($committed) { throw new PDOException('Synthetic lost MariaDB commit acknowledgment'); }
            return $committed;
        }
    };
    $faultDb = new class($fault) extends App\Database\Database {
        public function __construct(private readonly PDO $connection) { parent::__construct([]); }
        public function pdo():PDO { return $this->connection; }
    };
    $faultApp = new class($app->config(),$faultDb) extends Application {
        public function __construct(array $config,private readonly App\Database\Database $connection) { parent::__construct($config); }
        public function db():App\Database\Database { return $this->connection; }
    };
    test_assert_throws(fn()=>$faultApp->forms()->submit(20,30,$tokenPost($firstAttempt)),RuntimeException::class,'could not be confirmed');
    test_assert_same(false,$fault->inTransaction());
    test_assert_same('Stored receipt',$app->forms()->submit(20,30,$tokenPost($firstAttempt)));
    test_assert_throws(fn()=>$app->forms()->submit(20,30,$tokenPost(array_replace($firstAttempt,['message'=>'Other text']))),
        RuntimeException::class,App\Services\FormService::ATTEMPT_COLLISION_ERROR);
    foreach([...$tables,'form_delivery_intents'] as $table){
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
    }
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same('Exact unconfirmed retry',$pdo->query('SELECT submitted_message FROM website_form_submissions')->fetchColumn());
    foreach($tables as $table){$pdo->exec('DELETE FROM '.$table);}
    echo "[PASS] Lost commit acknowledgment permits the same keyed receipt without a duplicate submission, audit or delivery\n";
    $passed++;
    $multiline = ['form_attempt' => str_repeat('d', 32), 'message' => str_repeat("é\r\n", 2499) . '家屋'] + $firstAttempt;
    test_assert_same('Stored receipt', $app->forms()->submit(20, 30, $tokenPost($multiline)));
    test_assert_same('Stored receipt', $app->forms()->submit(20, 30, $tokenPost($multiline)));
    test_assert_throws(static fn () => $app->forms()->submit(20, 30, $tokenPost([
        'message' => $multiline['message'] . 'x',
    ] + $multiline)), RuntimeException::class, App\Services\FormService::INPUT_LENGTH_ERROR);
    test_assert_same([$multiline['message']], $pdo->query('SELECT submitted_message FROM website_form_submissions')->fetchAll(PDO::FETCH_COLUMN));
    foreach ($tables as $table) {
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        $pdo->exec('DELETE FROM ' . $table);
    }
    echo "[PASS] Full multiline message round-trips once with original line breaks and rejects one extra character\n";
    $passed++;
    $question = App\Services\FormChoiceQuestion::validate([
        'label' => 'Where is the job?', 'options' => ['Indoors', 'At the café', 'Outside'], 'required' => true,
    ]);
    test_assert_true($question instanceof App\Services\FormChoiceQuestion);
    $content = ['sections' => [['type' => 'form', 'enabled' => true, 'choice' => $question->schema()]]];
    $pdo->prepare('INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) VALUES(41,30,2,?,NOW())')
        ->execute([json_encode($content, JSON_THROW_ON_ERROR)]);
    $pdo->exec('UPDATE website_pages SET current_revision_id=41,published_revision_id=41 WHERE id=30');
    $withAnswer = $firstAttempt + ['choice_version' => $question->version(), 'choice_answer' => '1'];
    test_assert_throws(fn () => $app->forms()->submit(20, 30, $tokenPost($firstAttempt)),
        RuntimeException::class, App\Services\FormService::TARGET_CHANGED_ERROR);
    test_assert_throws(fn () => $faultApp->forms()->submit(20, 30, $tokenPost($withAnswer)),
        RuntimeException::class, 'could not be confirmed');
    $app->forms()->submit(20, 30, $tokenPost($withAnswer));
    $withAnswer['choice_answer'] = '2';
    test_assert_throws(fn () => $app->forms()->submit(20, 30, $tokenPost($withAnswer)),
        RuntimeException::class, App\Services\FormService::ATTEMPT_COLLISION_ERROR);
    test_assert_same([['choice_question' => 'Where is the job?', 'choice_answer' => 'At the café']],
        $pdo->query('SELECT choice_question,choice_answer FROM website_form_submissions')->fetchAll(PDO::FETCH_ASSOC));
    test_assert_count(1, $app->forms()->workspace(1, 10, messageSearch: 'café')['messages']);
    foreach ([...$tables, 'form_delivery_intents'] as $table) {
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
    }
    foreach ($tables as $table) $pdo->exec('DELETE FROM ' . $table);
    $pdo->exec('UPDATE website_pages SET current_revision_id=40,published_revision_id=40 WHERE id=30');
    echo "[PASS] Changed choice after a lost acknowledgment leaves the exact answer and one MariaDB receipt\n";
    $passed++;
    // Disposable fixture only: remove the new incoming outbox FK before testing MyISAM rejection.
    $pdo->exec('ALTER TABLE form_delivery_intents DROP FOREIGN KEY fk_form_delivery_intent_submission');
    // Only the disposable engine probe needs to fit MyISAM's smaller key limit.
    $pdo->exec('ALTER TABLE audit_logs DROP INDEX idx_audit_store_variant_history');
    $foreignKeys=['website_form_submissions'=>['fk_form_submissions_website','fk_form_submissions_page'],'service_events'=>['fk_service_events_service'],'audit_logs'=>['fk_audit_logs_actor']];
    foreach($foreignKeys as $table=>$keys) {
        foreach($keys as $key){$pdo->exec('ALTER TABLE '.$table.' DROP FOREIGN KEY '.$key);}
        $pdo->exec('ALTER TABLE '.$table.' ENGINE=MyISAM');
        test_assert_throws(static fn()=>$app->forms()->submit(20,30,$request),RuntimeException::class);
        foreach($tables as $writeTable){test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM '.$writeTable)->fetchColumn());}
        test_assert_same(false,$pdo->inTransaction());$pdo->exec('ALTER TABLE '.$table.' ENGINE=InnoDB');
        echo "[PASS] MariaDB nontransactional $table refused before writes\n";$passed++;
    }
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
echo 'Passed: ' . $passed . '; Failed: 0' . PHP_EOL;
