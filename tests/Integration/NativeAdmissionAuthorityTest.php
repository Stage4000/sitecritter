<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/native/current-admission.php';

// This exercises the read-only PDO class, never its root entry or real credentials.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), $options);
$database = 'sitecritter_admission_test_' . bin2hex(random_bytes(8)); $server->exec('CREATE DATABASE `' . $database . '`');
try {
    $pdo = new PDO($dsn . ';dbname=' . $database, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), $options);
    foreach (glob(dirname(__DIR__,2) . '/migrations/*.sql') ?: [] as $migration) { $pdo->exec((string) file_get_contents($migration)); }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at) VALUES(1,'Synthetic one','one@example.invalid','active',NOW(),NOW()),(2,'Synthetic two','two@example.invalid','active',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Synthetic plan',19.99,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(1,1,1,'Synthetic hosting','website_hosting','queued','paid',NOW(),NOW()),(2,2,1,'Other hosting','website_hosting','queued','paid',NOW(),NOW())");
    $payload = json_encode(['service_id' => 1, 'expected_customer_id' => 1], JSON_THROW_ON_ERROR);
    $job = $pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,attempts,reserved_by,available_at,created_at,updated_at) VALUES(10,'service.provision','completed',:payload,1,'synthetic-worker',NOW(),NOW(),NOW())");
    $job->execute(['payload' => $payload]);
    $attempt = $pdo->prepare("INSERT INTO job_attempts(id,job_id,attempt_number,status,worker_name,payload_json,started_at) VALUES(20,10,1,'completed','synthetic-worker',:payload,NOW())");
    $attempt->execute(['payload' => $payload]);
    $pdo->exec("UPDATE services SET status='active' WHERE id=1;
        INSERT INTO websites(service_id,name,site_path,created_at,updated_at) VALUES(1,'Synthetic','/var/lib/sitecritter/tenants/service-1/public',NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(1,1,1,'site.customer-1.invalid',1,'dns_ready',NOW(),NOW()),(2,2,2,'site.customer-2.invalid',1,'dns_ready',NOW(),NOW())");
    $authority=new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid');
    $request=['version'=>1,'operation'=>'admit','service_id'=>1,'customer_id'=>1,'host'=>'site.customer-1.invalid'];
    test_assert_throws(static fn()=>$authority->current($request),Throwable::class);
    $fingerprint=hash('sha256',json_encode([1,1,'/var/lib/sitecritter/tenants/service-1/public','/var/lib/sitecritter/tenants/service-1/data'],JSON_THROW_ON_ERROR));
    $hosts=hash('sha256',json_encode(['site.customer-1.invalid'],JSON_THROW_ON_ERROR));
    $s=$pdo->prepare('INSERT INTO hosting_admission_acceptance VALUES(1,1,10,20,30,:fingerprint,:hosts,0)');$s->execute(['fingerprint'=>$fingerprint,'hosts'=>$hosts]);
    $reaccept=static function() use($pdo): void { $pdo->exec('UPDATE hosting_admission_acceptance h JOIN hosting_admission_fences f ON f.service_id=h.service_id SET h.intent_epoch=f.intent_epoch,f.generation_floor=h.generation'); };
    $current=static function(array $request) use($authority): array { $v=$authority->current($request);unset($v['intent_epoch']);return $v; };
    $reaccept();
    $expected=['host'=>'site.customer-1.invalid','service_id'=>1,'customer_id'=>1,'job_id'=>10,'attempt_id'=>20,'generation'=>30,'target_fingerprint'=>$fingerprint,'hosts_sha256'=>$hosts];
     $reaccept();test_assert_same($expected,$current($request));
    echo "[PASS] Empty acceptance denies; real primary admission binds exact completed intent tenant path and accepted generation\n";
    $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(3,1,1,'alias.customer-1.invalid',-1,'dns_ready',NOW(),NOW()); UPDATE domains SET is_primary=2 WHERE id=1");
    $s=$pdo->prepare('UPDATE hosting_admission_acceptance SET hosts_sha256=:hash WHERE service_id=1');
    $s->execute(['hash'=>hash('sha256',json_encode(['alias.customer-1.invalid','site.customer-1.invalid'],JSON_THROW_ON_ERROR))]);
    test_assert_throws(static fn()=>$authority->current($request),Throwable::class);
    $pdo->exec('DELETE FROM domains WHERE id=3; UPDATE domains SET is_primary=1 WHERE id=1');$s->execute(['hash'=>$hosts]);
     $reaccept();test_assert_same($expected,$current($request));

    foreach (['services'=>['customer_id'=>2,'status'=>'suspended','billing_status'=>'overdue','parent_hold_service_id'=>2,'suspension_reason'=>'manual','service_type'=>'email_service'],
        'customers'=>['status'=>'suspended'],'jobs'=>['status'=>'running','type'=>'service.suspend'],
        'job_attempts'=>['status'=>'failed','attempt_number'=>2,'payload_json'=>'{}'],
        'websites'=>['site_path'=>'/var/lib/sitecritter/tenants/service-2/public'],
        'domains'=>['customer_id'=>2,'status'=>'pending_dns','domain_name'=>'changed.customer-1.invalid','is_primary'=>0],
        'hosting_admission_acceptance'=>['customer_id'=>2,'generation'=>0,'target_fingerprint'=>str_repeat('f',64),'hosts_sha256'=>str_repeat('f',64)]] as $table=>$fields) {
        $key=$table==='hosting_admission_acceptance'?'service_id':'id';$id=$table==='jobs'?10:($table==='job_attempts'?20:1);
        foreach ($fields as $field=>$value) {
            $old=$pdo->query("SELECT $field FROM $table WHERE $key=$id")->fetchColumn();$s=$pdo->prepare("UPDATE $table SET $field=:value WHERE $key=$id");$s->execute(['value'=>$value]);
            test_assert_throws(static fn()=>$authority->current($request),Throwable::class);
            $s->execute(['value'=>$old]); $reaccept();test_assert_same($expected,$current($request));
        }
    }
    echo "[PASS] Fresh repeated reads immediately reject lifecycle holds billing ownership domain path and acceptance changes\n";
    foreach (['service.provision','service.suspend','service.reactivate'] as $type) {
        $s=$pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,available_at,created_at,updated_at) VALUES(11,:type,'failed',:payload,NOW(),NOW(),NOW())");$s->execute(['type'=>$type,'payload'=>$payload]);
        test_assert_throws(static fn()=>$authority->current($request),Throwable::class);$pdo->exec('DELETE FROM jobs WHERE id=11');
    }
    $pdo->exec("INSERT INTO job_attempts(id,job_id,attempt_number,status,payload_json,started_at) SELECT 21,10,2,'failed',payload_json,NOW() FROM jobs WHERE id=10");
    test_assert_throws(static fn()=>$authority->current($request),Throwable::class);$pdo->exec('DELETE FROM job_attempts WHERE id=21');
    foreach (['{"service_id":1}','{"service_id":1,"expected_customer_id":2}','{"service_id":1,"expected_customer_id":1,"expected_customer_id":1}',str_repeat(' ',4097).'{}'] as $bad) {
        $s=$pdo->prepare('UPDATE jobs SET payload_json=:payload WHERE id=10');$s->execute(['payload'=>$bad]);test_assert_throws(static fn()=>$authority->current($request),Throwable::class);
    }
    $s=$pdo->prepare('UPDATE jobs SET payload_json=:payload WHERE id=10');$s->execute(['payload'=>$payload]);
    echo "[PASS] Superseding suspend or reactivation intents newer attempts malformed unbound and oversized payloads deny\n";

    foreach (['site.customer-2.invalid','SITE.CUSTOMER-1.INVALID','site.customer-1.invalid:80','site.customer-1.invalid.','127.0.0.1'] as $host) {
        test_assert_throws(static fn()=>$authority->current(array_replace($request,['host'=>$host])),Throwable::class);
    }
    test_assert_throws(static fn()=>$authority->current(array_replace($request,['customer_id'=>2])),Throwable::class);
    test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.customer-1.invalid'))->current($request),Throwable::class);
    $pdo->exec("UPDATE domains SET domain_name='other.customer-1.invalid' WHERE id=2");test_assert_throws(static fn()=>$authority->current($request),Throwable::class);
    $pdo->exec("UPDATE domains SET domain_name='site.customer-2.invalid' WHERE id=2");
    $pdo->beginTransaction();test_assert_throws(static fn()=>$authority->current($request),Throwable::class);test_assert_same(true,$pdo->inTransaction());$pdo->rollBack();
     $reaccept();test_assert_same($expected,$current($request));
    echo "[PASS] Wrong exact Host tenant cookie-origin overlap control plane and ambient snapshots deny without positive cache\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
