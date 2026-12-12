<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Services\RawCaptureReceiptLedger;
use App\Services\RawRestoreCurrentIntent;
use App\Services\RawSiteRestoreReview;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || !str_starts_with($dsn, 'mysql:') || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false];
$server = new PDO($dsn, $user, $password, $options);
$db = 'sitecritter_raw_restore_intent_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $db . '`');
$reader = 'restore_reader_' . bin2hex(random_bytes(6));
try {
    $pdo = new PDO($dsn . ';dbname=' . $db, $user, $password, $options);
    // The real CLI opens its own connection and sees the live database clock.
    // Anchor this fixture to that clock, then freeze the fixture connections
    // for the exact one-second admission boundaries below.
    $fixtureEpoch = (int) $pdo->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    test_assert_true($fixtureEpoch > 0);
    $pdo->exec('SET timestamp=' . $fixtureEpoch);
    foreach (glob(dirname(__DIR__, 2).'/migrations/*.sql') ?: [] as $migration) {
        $contents = file_get_contents($migration);
        if (!is_string($contents)) { throw new RuntimeException('Fixture migration unavailable.'); }
        $pdo->exec($contents);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at)
        VALUES(1,'Owner','one@example.invalid','active',NOW(),NOW()),(2,'Other','two@example.invalid','active',NOW(),NOW());
        INSERT INTO users(id,name,email,password_hash,is_active,created_at,updated_at)
        VALUES(1,'Fixture owner','owner@example.invalid','synthetic',1,NOW(),NOW()),
        (2,'Fixture delegate','delegate@example.invalid','synthetic',1,NOW(),NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO platform_super_admin_grants(user_id,granted_at) VALUES(2,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,builder_enabled,raw_hosting_pilot,created_at,updated_at)
        VALUES(1,1,'Raw',10,'USD',0,1,NOW(),NOW()),(2,1,'Builder',10,'USD',1,0,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(11,1,1,'Source','website_hosting','active','current',NOW(),NOW()),
        (12,1,1,'Destination','website_hosting','runtime_ready','paid',NOW(),NOW()),
        (13,2,1,'Other scope','website_hosting','runtime_ready','paid',NOW(),NOW());");
    $capture = json_encode(['service_id'=>11,'expected_customer_id'=>1],JSON_THROW_ON_ERROR);
    $restore = json_encode(['raw_restore_intent_id'=>81],JSON_THROW_ON_ERROR);
    $job = $pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,attempts,reserved_by,reserved_at,completed_at,available_at,created_at,updated_at)
        VALUES (?,?,?, ?,1,?,NOW(),IF(?=1,NOW(),NULL),NOW(),NOW(),NOW())");
    $job->execute([20,RawCaptureReceiptLedger::JOB_TYPE,'running',$capture,'capture-fixture-worker',0]);
    $job->execute([21,RawRestoreCurrentIntent::JOB_TYPE,'running',$restore,'raw-fixture-worker',0]);
    $attempt = $pdo->prepare("INSERT INTO job_attempts(id,job_id,attempt_number,status,worker_name,payload_json,started_at,finished_at)
        VALUES (?,?,?, ?,?,?,NOW(),IF(?=1,NOW(),NULL))");
    $attempt->execute([30,20,1,'running','capture-fixture-worker',$capture,0]);
    $attempt->execute([31,21,1,'running','raw-fixture-worker',$restore,0]);
    $record = $pdo->prepare("INSERT INTO native_raw_restore_intents(id,customer_id,source_service_id,source_capture_job_id,
        source_capture_attempt_id,source_receipt_sha256,destination_service_id,destination_intent_epoch,destination_authority_sha256,
        reviewed_sha256,approved_by_user_id,approved_at_utc,expires_at_utc,restore_job_id,restore_attempt_id,status)
        SELECT 81,1,11,20,30,?,12,intent_epoch,?,?,1,UTC_TIMESTAMP(),
               DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE),21,31,'held' FROM hosting_admission_fences WHERE service_id=12");
    $a = str_repeat('a',64); $b = str_repeat('b',64);
    $c = RawSiteRestoreReview::fingerprint([
        'backup'=>['customer_id'=>1,'service_id'=>11,'job_id'=>20,'attempt_id'=>30],
        'backup_receipt_sha256'=>$a,
        'destination'=>['customer_id'=>1,'service_id'=>12,'authority_sha256'=>$b],
        'restore_request_id'=>81,
    ]);
    $receipt = ['receipt_sha256'=>$a,'payload_sha256'=>str_repeat('d',64),'size_bytes'=>8192];
    (new RawCaptureReceiptLedger($pdo))->record(1,11,20,30,'capture-fixture-worker',$receipt);
    $pdo->exec("UPDATE jobs SET status='completed',completed_at=NOW(),reserved_by=NULL WHERE id=20;
        UPDATE job_attempts SET status='completed',finished_at=NOW() WHERE id=30");
    $record->execute([$a,$b,$c]);
    $authority = new RawRestoreCurrentIntent($pdo);
    $expected = ['restore_request_id'=>81,'job_id'=>21,'attempt_id'=>31,'customer_id'=>1,
        'source_service_id'=>11,'source_capture_job_id'=>20,'source_capture_attempt_id'=>30,'source_receipt_sha256'=>$a,
        'destination_service_id'=>12,'destination_intent_epoch'=>1,'destination_authority_sha256'=>$b,'reviewed_sha256'=>$c,
        'restore_authorized'=>false];
    test_assert_same($expected,$authority->read(21,31));

    foreach (['localhost','%'] as $host) {
        $server->exec("CREATE USER '$reader'@'$host' IDENTIFIED BY 'synthetic-read-only'");
        $server->exec("GRANT SELECT ON `$db`.* TO '$reader'@'$host'");
    }
    $cli = static function (array $arguments, array $overrides = []) use ($reader,$dsn,$db): array {
        $environment = array_replace([
            'SITECRITTER_PRIVATE_RAW_RESTORE_INTENT_READ'=>'1',
            'SITECRITTER_RAW_RESTORE_READ_DSN'=>$dsn . ';dbname=' . $db,
            'SITECRITTER_RAW_RESTORE_READ_USER'=>$reader,
            'SITECRITTER_RAW_RESTORE_READ_PASSWORD'=>'synthetic-read-only',
        ],$overrides);
        $process = proc_open(array_merge([PHP_BINARY,dirname(__DIR__,2).'/bin/raw-site-current-restore-intent.php'],$arguments),
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$environment);
        if (!is_resource($process)) { throw new RuntimeException('Unable to run private restore inspection fixture.'); }
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($process),$out,$error];
    };
    [$exit,$out,$error] = $cli(['21','31']);
    test_assert_same(0,$exit,$error);
    test_assert_same(['mode'=>'observation_only','restore_request_id'=>81,'job_id'=>21,'attempt_id'=>31,'restore_authorized'=>false],
        json_decode($out,true,8,JSON_THROW_ON_ERROR));
    foreach ([
        [65, ['21','99'], []],
        [64, ['021','31'], []],
        [78, ['21','31'], ['SITECRITTER_PRIVATE_RAW_RESTORE_INTENT_READ'=>'0']],
        [78, ['21','31'], ['SITECRITTER_RAW_RESTORE_READ_USER'=>'root']],
    ] as [$expectedExit,$arguments,$overrides]) {
        [$exit,$out,$error] = $cli($arguments,$overrides);
        test_assert_same($expectedExit,$exit,$error);
        test_assert_same('',$out);
        test_assert_true(!str_contains($error,$db) && !str_contains($error,'synthetic-read-only'));
    }
    test_assert_same($expected,$authority->read(21,31));
    echo "PASS: actual local CLI uses a SELECT-only user, validates current attempt, and never authorizes restore.
";

    foreach ([[20,30],[21,30],[21,32],[0,31]] as [$jobId,$attemptId]) {
        test_assert_throws(fn()=>$authority->read($jobId,$attemptId),RuntimeException::class,'could not be confirmed');
    }

    foreach ([
        "UPDATE native_raw_restore_intents SET expires_at_utc=UTC_TIMESTAMP()",
        "UPDATE native_raw_restore_intents SET expires_at_utc=DATE_ADD(approved_at_utc,INTERVAL 901 SECOND)",
        "UPDATE native_raw_restore_intents SET approved_at_utc=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 SECOND)",
        "UPDATE native_raw_restore_intents SET approved_by_user_id=2",
        "UPDATE native_raw_restore_intents SET status='revoked'",
        "UPDATE native_raw_restore_intents SET reviewed_sha256=REPEAT('f',64)",
        "UPDATE native_raw_restore_intents SET destination_authority_sha256=REPEAT('e',64)",
        "UPDATE native_raw_restore_intents SET source_receipt_sha256=REPEAT('0',64)",
        "UPDATE native_raw_restore_intents SET destination_service_id=13",
        "UPDATE native_raw_restore_intents SET source_capture_attempt_id=31",
        "UPDATE services SET status='active' WHERE id=12",
        "UPDATE services SET billing_status='unpaid' WHERE id=12",
        "UPDATE services SET plan_id=2 WHERE id=12",
        "UPDATE services SET customer_id=2 WHERE id=11",
        "UPDATE customers SET status='inactive' WHERE id=1",
        "UPDATE users SET is_active=0 WHERE id=1",
        "UPDATE jobs SET type='backup.restore' WHERE id=21",
        "UPDATE jobs SET reserved_by='other-worker' WHERE id=21",
        "UPDATE jobs SET completed_at=NOW() WHERE id=21",
        "UPDATE job_attempts SET status='failed' WHERE id=31",
        "UPDATE job_attempts SET finished_at=NOW() WHERE id=30 AND status='completed'; UPDATE jobs SET completed_at=NULL WHERE id=20",
        "UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1 WHERE service_id=12",
    ] as $change) {
        // A second connection must commit the change first. The reader uses
        // fresh primary state rather than an old surrounding transaction.
        $second = new PDO($dsn.';dbname='.$db,$user,$password,$options);
        $second->exec('SET timestamp=' . $fixtureEpoch);
        $second->exec($change);
        test_assert_throws(fn()=>$authority->read(21,31),RuntimeException::class,'could not be confirmed');
        // Exercise each denial without approximating the exact preflight state.
        $second->exec("UPDATE users SET is_active=1 WHERE id=1; UPDATE customers SET status='active' WHERE id=1;
            UPDATE services SET customer_id=1 WHERE id=11;
            UPDATE services SET status='runtime_ready',billing_status='paid',plan_id=1 WHERE id=12;
            UPDATE hosting_admission_fences SET intent_epoch=1 WHERE service_id=12;
            UPDATE jobs SET type='backup.restore_native_raw',reserved_by='raw-fixture-worker',completed_at=NULL WHERE id=21;
            UPDATE jobs SET completed_at=NOW() WHERE id=20;
            UPDATE job_attempts SET status='running' WHERE id=31; DELETE FROM native_raw_restore_intents;");
        $record->execute([$a,$b,$c]);
        test_assert_same($expected,$authority->read(21,31));
    }
    // A committed capture's job, owner, site and backup receipt must all
    // agree. Inspect only synthetic records through independent connections.
    $receiptWriter = new PDO($dsn.';dbname='.$db,$user,$password,$options);
    foreach ([
        "UPDATE raw_capture_receipts SET receipt_sha256=REPEAT('e',64) WHERE job_id=20",
        "UPDATE raw_capture_receipts SET payload_sha256=REPEAT('0',64) WHERE job_id=20",
        "UPDATE raw_capture_receipts SET size_bytes=0 WHERE job_id=20",
        "UPDATE raw_capture_receipts SET size_bytes=29360129 WHERE job_id=20",
        "UPDATE raw_capture_receipts SET customer_id=2 WHERE job_id=20",
        "UPDATE raw_capture_receipts SET service_id=12 WHERE job_id=20",
        "UPDATE raw_capture_receipts SET attempt_id=31 WHERE job_id=20",
        "DELETE FROM raw_capture_receipts WHERE job_id=20",
    ] as $change) {
        $receiptWriter->exec($change);
        test_assert_throws(fn()=>$authority->read(21,31),RuntimeException::class,'could not be confirmed');
        $receiptWriter->exec("DELETE FROM raw_capture_receipts WHERE job_id=20");
        $reset = $receiptWriter->prepare("INSERT INTO raw_capture_receipts
            (job_id,attempt_id,customer_id,service_id,receipt_sha256,payload_sha256,size_bytes,recorded_at)
            VALUES(20,30,1,11,?,?,?,UTC_TIMESTAMP())");
        $reset->execute([$receipt['receipt_sha256'],$receipt['payload_sha256'],$receipt['size_bytes']]);
        test_assert_same($expected,$authority->read(21,31));
    }

    // Byte-equivalent JSON is not the same approved queue payload.
    $mutated = str_replace(':', ': ', $restore);
    $setPayload = $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=21');
    $setPayload->execute([$mutated]);
    $setAttempt = $pdo->prepare('UPDATE job_attempts SET payload_json=? WHERE id=31');
    $setAttempt->execute([$mutated]);
    test_assert_throws(fn()=>$authority->read(21,31),RuntimeException::class,'could not be confirmed');
    $setPayload->execute([$restore]);$setAttempt->execute([$restore]);
    $attempt->execute([32,21,2,'running','raw-fixture-worker',$restore,0]);
    test_assert_throws(fn()=>$authority->read(21,31),RuntimeException::class,'could not be confirmed');
    $pdo->exec("UPDATE jobs SET attempts=2 WHERE id=21; UPDATE native_raw_restore_intents SET restore_attempt_id=32 WHERE id=81");
    test_assert_throws(fn()=>$authority->read(21,32),RuntimeException::class,'could not be confirmed');
    $pdo->exec("UPDATE job_attempts SET status='failed',finished_at=NOW() WHERE id=31;
        UPDATE native_raw_restore_intents SET restore_attempt_id=31 WHERE id=81;");
    // The new queue worker cannot adopt the old attempt's approved intent.
    test_assert_throws(fn()=>$authority->read(21,32),RuntimeException::class,'could not be confirmed');
    $pdo->exec('UPDATE native_raw_restore_intents SET restore_attempt_id=32 WHERE id=81');
    test_assert_same(array_replace($expected,['attempt_id'=>32]),$authority->read(21,32));

    $pdo->beginTransaction();
    try {
        test_assert_throws(fn()=>$authority->read(21,32),RuntimeException::class,'could not be confirmed');
    } finally { $pdo->rollBack(); }
    echo "PASS: exact held raw restore scope, current job attempt, prior capture, owner and immutable epoch; no effect authorized.\n";
} finally {
    $server->exec("DROP USER IF EXISTS '$reader'@'localhost', '$reader'@'%'");
    $server->exec('DROP DATABASE `' . $db . '`');
}
