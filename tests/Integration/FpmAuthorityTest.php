<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/native/current-fpm.php';

// This exercises the read-only PDO class, never its root entry or real credentials.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), $options);
$database = 'sitecritter_fpm_authority_test_' . bin2hex(random_bytes(8)); $server->exec('CREATE DATABASE `' . $database . '`');
try {
    $pdo = new PDO($dsn . ';dbname=' . $database, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), $options);
    foreach (glob(dirname(__DIR__,2) . '/migrations/*.sql') ?: [] as $migration) { $pdo->exec((string) file_get_contents($migration)); }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at) VALUES(1,'Synthetic one','one@example.invalid','active',NOW(),NOW()),(2,'Synthetic two','two@example.invalid','active',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Synthetic plan',19.99,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(1,1,1,'Synthetic hosting','website_hosting','queued','paid',NOW(),NOW()),(2,2,1,'Other hosting','website_hosting','queued','paid',NOW(),NOW())");
    $payload = json_encode(['service_id' => 1, 'expected_customer_id' => 1], JSON_THROW_ON_ERROR);
    $job = $pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,attempts,reserved_by,available_at,created_at,updated_at) VALUES(10,'service.provision','running',:payload,1,'synthetic-worker',NOW(),NOW(),NOW())");
    $job->execute(['payload' => $payload]);
    $attempt = $pdo->prepare("INSERT INTO job_attempts(id,job_id,attempt_number,status,worker_name,payload_json,started_at) VALUES(20,10,1,'running','synthetic-worker',:payload,NOW())");
    $attempt->execute(['payload' => $payload]);
    $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(1,1,1,'site.customer-1.invalid',1,'dns_ready',NOW(),NOW())");
    $authority=new SiteCritter\Native\CurrentFpmAuthority($pdo);
    $current=static function(int $job,int $attempt,string $operation) use($authority): array { $value=$authority->current($job,$attempt,$operation);test_assert_same(true,$value['intent_epoch']>0);unset($value['intent_epoch']);return $value; };
    $expected=['service_id'=>1,'customer_id'=>1,'job_id'=>10,'attempt_id'=>20,'type'=>'service.provision','status'=>'running','website_path'=>null,
        'hosts_sha256'=>hash('sha256',json_encode(['site.customer-1.invalid'],JSON_THROW_ON_ERROR))];
    test_assert_same($expected,$current(10,20,'start'));test_assert_same($expected,$current(10,20,'refresh'));
    test_assert_throws(static fn()=>$current(10,20,'stop'),Throwable::class);
    echo "[PASS] Real primary FPM authority binds running paid provision job attempt customer and complete ready host set\n";
    foreach (['services'=>['customer_id'=>2,'billing_status'=>'overdue','parent_hold_service_id'=>2,'suspension_reason'=>'manual','service_type'=>'email_service'],
        'customers'=>['status'=>'suspended'],'jobs'=>['status'=>'failed','reserved_by'=>'other','payload_json'=>'{"service_id":1}'],
        'job_attempts'=>['status'=>'failed','attempt_number'=>2,'worker_name'=>'other','payload_json'=>'{}'],
        'domains'=>['customer_id'=>2,'status'=>'pending_dns','is_primary'=>2]] as $table=>$fields) {
        $id=$table==='jobs'?10:($table==='job_attempts'?20:1);
        foreach ($fields as $field=>$value) {
            $old=$pdo->query("SELECT $field FROM $table WHERE id=$id")->fetchColumn();$s=$pdo->prepare("UPDATE $table SET $field=:value WHERE id=$id");$s->execute(['value'=>$value]);
            test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
            $s->execute(['value'=>$old]);test_assert_same($expected,$current(10,20,'start'));
        }
    }
    echo "[PASS] Fresh FPM authorization rejects ownership billing holds customer domain worker and attempt changes\n";
    foreach (['service.provision','service.suspend','service.reactivate'] as $type) {
        $s=$pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,available_at,created_at,updated_at) VALUES(11,:type,'failed',:payload,NOW(),NOW(),NOW())");$s->execute(['type'=>$type,'payload'=>$payload]);
        test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);$pdo->exec('DELETE FROM jobs WHERE id=11');
    }
    $pdo->exec("INSERT INTO job_attempts(id,job_id,attempt_number,status,payload_json,started_at) VALUES(21,10,2,'failed','{}',NOW())");
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);$pdo->exec('DELETE FROM job_attempts WHERE id=21');
    // An explicit reactivation keeps the prior reason until backend success.
    // Bind only that intended release, never a hold changed after queuing.
    $reason='Synthetic existing suspension';
    $release=['service_id'=>1,'expected_customer_id'=>1,'release_suspension_reason_sha256'=>hash('sha256',$reason)];
    $setPayload=static function(array $value) use($pdo): void {
        $json=json_encode($value,JSON_THROW_ON_ERROR);
        foreach (['jobs'=>10,'job_attempts'=>20] as $table=>$id) {
            $q=$pdo->prepare("UPDATE $table SET payload_json=:payload WHERE id=$id");$q->execute(['payload'=>$json]);
        }
    };
    $setPayload($release);
    $q=$pdo->prepare("UPDATE services SET status='reactivating',suspension_reason=:reason WHERE id=1");$q->execute(['reason'=>$reason]);
    $pdo->exec("UPDATE jobs SET type='service.reactivate' WHERE id=10");
    $reactivating=array_replace($expected,['type'=>'service.reactivate']);
    test_assert_same($reactivating,$current(10,20,'start'));test_assert_same($reactivating,$current(10,20,'refresh'));
    test_assert_same($reason,$pdo->query('SELECT suspension_reason FROM services WHERE id=1')->fetchColumn());
    $pdo->exec("UPDATE services SET status='failed' WHERE id=1");test_assert_same($reactivating,$current(10,20,'start'));
    $pdo->exec("UPDATE services SET status='reactivating' WHERE id=1");
    foreach ([null,1,[],strtoupper(hash('sha256',$reason)),'short',str_repeat('0',64)] as $bad) {
        $setPayload(array_replace($release,['release_suspension_reason_sha256'=>$bad]));
        test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
    }
    $setPayload(['service_id'=>1,'expected_customer_id'=>1]);test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
    $setPayload($release);
    foreach (['Synthetic newer hold','',null] as $changed) {
        $q->execute(['reason'=>$changed]);test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
        test_assert_throws(static fn()=>$current(10,20,'refresh'),Throwable::class);
    }
    $q->execute(['reason'=>$reason]);
    foreach (['queued','provisioning','suspended','active'] as $status) {
        $s=$pdo->prepare('UPDATE services SET status=:status WHERE id=1');$s->execute(['status'=>$status]);
        test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
    }
    $pdo->exec("UPDATE services SET status='reactivating' WHERE id=1; UPDATE jobs SET type='service.provision' WHERE id=10");
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
    $pdo->exec("UPDATE jobs SET type='service.reactivate' WHERE id=10");
    foreach (['services'=>['customer_id'=>2,'billing_status'=>'overdue','parent_hold_service_id'=>2],
        'customers'=>['status'=>'suspended'],'domains'=>['status'=>'pending_dns','customer_id'=>2],
        'jobs'=>['reserved_by'=>'other'],'job_attempts'=>['worker_name'=>'other','payload_json'=>'{}']] as $table=>$fields) {
        $id=$table==='jobs'?10:($table==='job_attempts'?20:1);
        foreach ($fields as $field=>$value) {
            $old=$pdo->query("SELECT $field FROM $table WHERE id=$id")->fetchColumn();
            $s=$pdo->prepare("UPDATE $table SET $field=:value WHERE id=$id");$s->execute(['value'=>$value]);
            test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
            $s->execute(['value'=>$old]);test_assert_same($reactivating,$current(10,20,'start'));
        }
    }
    $pdo->exec("INSERT INTO jobs(id,type,status,payload_json,available_at,created_at,updated_at) VALUES(11,'service.suspend','queued','{\"service_id\":1}',NOW(),NOW(),NOW())");
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);$pdo->exec('DELETE FROM jobs WHERE id=11');
    $pdo->exec("INSERT INTO job_attempts(id,job_id,attempt_number,status,payload_json,started_at) VALUES(21,10,2,'failed','{}',NOW())");
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);$pdo->exec('DELETE FROM job_attempts WHERE id=21');
    $pdo->exec("UPDATE services SET status='active' WHERE id=1; UPDATE jobs SET status='completed',reserved_by=NULL WHERE id=10; UPDATE job_attempts SET status='completed' WHERE id=20");
    test_assert_throws(static fn()=>$current(10,20,'refresh'),Throwable::class);
    $pdo->exec("UPDATE services SET suspension_reason=NULL WHERE id=1");
    test_assert_same(array_replace($reactivating,['status'=>'completed']),$current(10,20,'refresh'));
    $pdo->exec("UPDATE services SET status='reactivating' WHERE id=1; UPDATE jobs SET status='running',reserved_by='synthetic-worker' WHERE id=10; UPDATE job_attempts SET status='running' WHERE id=20");
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
    $setPayload(['service_id'=>1,'expected_customer_id'=>1]);test_assert_same($reactivating,$current(10,20,'start'));
    $setPayload(array_replace($release,['release_suspension_reason_sha256'=>hash('sha256','')]));test_assert_same($reactivating,$current(10,20,'start'));
    $setPayload(array_replace($release,['release_suspension_reason_sha256'=>[]]));
    $pdo->exec("UPDATE services SET status='suspending',suspension_reason='manual' WHERE id=1; UPDATE jobs SET type='service.suspend' WHERE id=10");
    test_assert_same('service.suspend',$current(10,20,'stop')['type']);
    $setPayload(['service_id'=>1,'expected_customer_id'=>1]);
    $pdo->exec("UPDATE services SET suspension_reason=NULL WHERE id=1; UPDATE jobs SET type='service.provision' WHERE id=10");
    echo "[PASS] Bound reactivation releases only the unchanged intended reason; every independent authority fence remains required\n";
    $pdo->exec("UPDATE services SET status='active' WHERE id=1; UPDATE jobs SET status='completed',reserved_by=NULL WHERE id=10; UPDATE job_attempts SET status='completed' WHERE id=20");
    $completed=array_replace($expected,['status'=>'completed']);test_assert_same($completed,$current(10,20,'refresh'));
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);test_assert_throws(static fn()=>$current(10,20,'stop'),Throwable::class);
    echo "[PASS] Latest lifecycle and attempt fences deny stale starts; completed active intent allows health refresh only\n";
    $pdo->exec("UPDATE services SET status='suspending',billing_status='overdue',suspension_reason='manual',parent_hold_service_id=2 WHERE id=1;
        UPDATE customers SET status='suspended' WHERE id=1; UPDATE domains SET status='pending_dns' WHERE id=1;
        UPDATE jobs SET type='service.suspend',status='running',reserved_by='synthetic-worker' WHERE id=10; UPDATE job_attempts SET status='running' WHERE id=20");
    test_assert_same('service.suspend',$current(10,20,'stop')['type']);
    test_assert_same(hash('sha256','[]'),$current(10,20,'stop')['hosts_sha256']);
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);test_assert_throws(static fn()=>$current(10,20,'refresh'),Throwable::class);
    $extra=$pdo->prepare("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(1,1,:name,0,'dns_ready',NOW(),NOW())");
    for ($i=0;$i<101;$i++) { $extra->execute(['name'=>'extra-'.$i.'.customer.invalid']); }
    test_assert_same('service.suspend',$current(10,20,'stop')['type']);
    $pdo->exec("UPDATE services SET status='queued',billing_status='paid',suspension_reason=NULL,parent_hold_service_id=NULL WHERE id=1; UPDATE customers SET status='active' WHERE id=1; UPDATE domains SET status='dns_ready'; UPDATE jobs SET type='service.provision' WHERE id=10");
    test_assert_throws(static fn()=>$current(10,20,'start'),Throwable::class);
    $pdo->exec("UPDATE services SET status='suspending' WHERE id=1; UPDATE jobs SET type='service.suspend' WHERE id=10");
    test_assert_same('service.suspend',$current(10,20,'stop')['type']);
    $pdo->beginTransaction();test_assert_throws(static fn()=>$current(10,20,'stop'),Throwable::class);test_assert_same(true,$pdo->inTransaction());$pdo->rollBack();
    foreach ([[0,20,'stop'],[10,0,'stop'],[10,20,'restart'],[11,20,'stop']] as [$job,$attemptId,$operation]) { test_assert_throws(static fn()=>$current($job,$attemptId,$operation),Throwable::class); }
    echo "[PASS] Current suspend can stop overdue inactive held tenants without DNS readiness; wrong operations and ambient snapshots deny\n";
} finally {
    if (isset($pdo)&&$pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `'.$database.'`');
}
