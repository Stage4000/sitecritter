<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Services\RawCaptureReceiptLedger;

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
$db = 'sitecritter_receipt_proof_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $db . '`');
try {
    $pdo = new PDO($dsn . ';dbname=' . $db, $user, $password, $options);
    foreach (glob(dirname(__DIR__, 2).'/migrations/*.sql') ?: [] as $migration) {
        $contents = file_get_contents($migration);
        if (!is_string($contents)) { throw new RuntimeException("Fixture migration could not be read."); }
        $pdo->exec($contents);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at) VALUES
        (1,'Owner','one@example.invalid','active',NOW(),NOW()),(2,'Other','two@example.invalid','active',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,builder_enabled,raw_hosting_pilot,created_at,updated_at)
        VALUES(1,1,'Raw',10,'USD',0,1,NOW(),NOW()),(2,1,'Builder',10,'USD',1,0,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(11,1,1,'Source','website_hosting','active','current',NOW(),NOW()),
        (12,2,1,'Other source','website_hosting','active','current',NOW(),NOW());");
    $payload = json_encode(['service_id'=>11,'expected_customer_id'=>1], JSON_THROW_ON_ERROR);
    $job = $pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,attempts,reserved_by,reserved_at,available_at,created_at,updated_at)
        VALUES (:id,:type,'running',:payload,:attempts,'backup.worker:1',NOW(),NOW(),NOW(),NOW())");
    $attempt = $pdo->prepare("INSERT INTO job_attempts(id,job_id,attempt_number,status,worker_name,payload_json,started_at)
        VALUES (:id,:job,:number,:status,'backup.worker:1',:payload,NOW())");
    $create = static function(int $jobId,int $attemptId,string $type=RawCaptureReceiptLedger::JOB_TYPE) use ($job,$attempt,$payload): void {
        $job->execute(['id'=>$jobId,'type'=>$type,'payload'=>$payload,'attempts'=>1]);
        $attempt->execute(['id'=>$attemptId,'job'=>$jobId,'number'=>1,'status'=>'running','payload'=>$payload]);
    };
    $create(21,31);
    $create(22,32,'backup.create');
    $create(23,33);
    $create(24,34);
    $receipt = ['receipt_sha256'=>str_repeat('a',64),'payload_sha256'=>str_repeat('b',64),'size_bytes'=>1234];
    $new = ['receipt_sha256'=>str_repeat('c',64),'payload_sha256'=>str_repeat('d',64),'size_bytes'=>4321];
    $ledger = new RawCaptureReceiptLedger($pdo);
    $ledger->record(1,11,21,31,'backup.worker:1',$receipt);
    test_assert_same($receipt,$ledger->read(1,11,21,31));
    foreach ([[2,11,21,31],[1,12,21,31],[1,11,21,32],[1,11,24,34]] as $ids) {
        test_assert_same(null,$ledger->read(...$ids));
    }
    /** @var list<array{int,int,int,int,string}> $rejected */
    $rejected = [[1,11,21,31,'backup.worker:1'],[1,11,22,32,'backup.worker:1'],[1,11,23,33,'Backup.worker:1'],
              [2,11,23,33,'backup.worker:1'],[1,11,23,32,'backup.worker:1']];
    foreach ($rejected as [$candidateOwner,$candidateService,$candidateJob,$candidateAttempt,$candidateWorker]) {
        test_assert_throws(fn()=>$ledger->record($candidateOwner,$candidateService,$candidateJob,$candidateAttempt,$candidateWorker,$new),
            RuntimeException::class);
    }
    test_assert_same($receipt,$ledger->read(1,11,21,31));
    test_assert_same(null,$ledger->read(1,11,22,32));

    $pdo->exec("UPDATE services SET plan_id=2 WHERE id=11");
    test_assert_throws(fn()=>$ledger->record(1,11,23,33,'backup.worker:1',$new),RuntimeException::class);
    $pdo->exec("UPDATE services SET plan_id=1,suspension_reason='fixture hold' WHERE id=11");
    test_assert_throws(fn()=>$ledger->record(1,11,23,33,'backup.worker:1',$new),RuntimeException::class);
    $pdo->exec("UPDATE services SET suspension_reason=NULL WHERE id=11");
    $pdo->exec("UPDATE job_attempts SET status='failed',finished_at=NOW() WHERE id=33; UPDATE jobs SET attempts=2 WHERE id=23");
    $attempt->execute(['id'=>35,'job'=>23,'number'=>2,'status'=>'running','payload'=>$payload]);
    test_assert_throws(fn()=>$ledger->record(1,11,23,33,'backup.worker:1',$new),RuntimeException::class);
    test_assert_throws(fn()=>$ledger->record(1,11,23,35,'backup.worker:1',$new+['path'=>'private']),RuntimeException::class);
    $ledger->record(1,11,23,35,'backup.worker:1',$new);
    test_assert_same($new,$ledger->read(1,11,23,35));
    test_assert_same(null,$ledger->read(1,11,23,33));
    $pdo->exec("UPDATE services SET customer_id=2 WHERE id=11");
    test_assert_same(null,$ledger->read(1,11,21,31));
    test_assert_same(null,$ledger->read(2,11,21,31));
    $recorded = $pdo->query("SELECT COUNT(*) FROM raw_capture_receipts");
    if (!$recorded instanceof PDOStatement) { throw new RuntimeException("Fixture ledger could not be counted."); }
    test_assert_same(2,(int)$recorded->fetchColumn());
    echo "PASS: exact native capture receipt, no overwrite, current source/worker checks, and transfer isolation\n";
} finally {
    $server->exec('DROP DATABASE `' . $db . '`');
}
