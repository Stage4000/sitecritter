<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/native/current-authority.php';

// This exercises the read-only PDO class, never its root entry or real credentials.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), $options);
$database = 'sitecritter_authority_test_' . bin2hex(random_bytes(8)); $server->exec('CREATE DATABASE `' . $database . '`');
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
    $authority = new SiteCritter\Native\CurrentPreparationAuthority($pdo);
    $request = ['version' => 1, 'operation' => 'prepare', 'job_id' => 10, 'attempt_id' => 20];
    $expected = ['job_id' => 10, 'attempt_id' => 20, 'service_id' => 1, 'customer_id' => 1, 'website_path' => null];
    $snapshot = static function() use($pdo): array {
        $result=[]; foreach (['customers','services','websites','jobs','job_attempts'] as $table) { $result[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(); } return $result;
    };
    $before = $snapshot(); test_assert_same($expected, $authority->current($request)); test_assert_same($before, $snapshot());
    echo "[PASS] Real primary MariaDB authority binds current running provision attempt customer and paid service without writes\n";

    foreach (['services' => ['customer_id' => 2, 'service_type' => 'email_service', 'status' => 'active', 'billing_status' => 'overdue',
        'parent_hold_service_id' => 2, 'suspension_reason' => 'manual'],
        'customers' => ['status' => 'suspended'], 'jobs' => ['status' => 'failed', 'type' => 'service.reactivate', 'attempts' => 2, 'reserved_by' => 'other-worker'],
        'job_attempts' => ['status' => 'failed', 'worker_name' => 'other-worker', 'attempt_number' => 2, 'payload_json' => '{}']] as $table => $fields) {
        $id = $table === 'jobs' ? 10 : ($table === 'job_attempts' ? 20 : 1);
        foreach ($fields as $field => $value) {
            $original = $pdo->query("SELECT $field FROM $table WHERE id=$id")->fetchColumn();
            $update = $pdo->prepare("UPDATE $table SET $field=:value WHERE id=$id"); $update->execute(['value' => $value]);
            $before = $snapshot(); test_assert_throws(static fn() => $authority->current($request), Throwable::class); test_assert_same($before,$snapshot());
            $update->execute(['value' => $original]); test_assert_same($expected,$authority->current($request));
        }
    }
    echo "[PASS] Fresh repeated reads reject ownership billing manual holds job attempt and worker revocation without cache or writes\n";

    foreach (['{"service_id":1}', '{"service_id":1,"expected_customer_id":2}', '{"service_id":true,"expected_customer_id":1}',
        '{"service_id":1,"expected_customer_id":1,"expected_customer_id":1}', '{"service_id":1,"expected_customer_id":9223372036854775808}',
        '{"service_id":1, "expected_customer_id":1}', '{"service_id":"01","expected_customer_id":1}'] as $bad) {
        foreach (['jobs' => 10, 'job_attempts' => 20] as $table => $id) { $s=$pdo->prepare("UPDATE $table SET payload_json=:payload WHERE id=$id"); $s->execute(['payload' => $bad]); }
        test_assert_throws(static fn() => $authority->current($request), Throwable::class);
    }
    foreach (['jobs' => 10, 'job_attempts' => 20] as $table => $id) { $s=$pdo->prepare("UPDATE $table SET payload_json=:payload WHERE id=$id"); $s->execute(['payload' => $payload]); }
    foreach ([array_replace($request,['job_id' => '10']), array_replace($request,['attempt_id' => 21]), array_replace($request,['customer_id' => 1]), array_replace($request,['operation' => 'activate'])] as $bad) {
        test_assert_throws(static fn() => $authority->current($bad), Throwable::class);
    }
    echo "[PASS] Mandatory customer binding duplicate malformed overflow and expanded protocol inputs fail closed\n";

    $pdo->exec("INSERT INTO job_attempts(id,job_id,attempt_number,status,worker_name,payload_json,started_at) SELECT 21,job_id,2,'failed',worker_name,payload_json,NOW() FROM job_attempts WHERE id=20");
    test_assert_throws(static fn() => $authority->current($request),Throwable::class); $pdo->exec('DELETE FROM job_attempts WHERE id=21');
    foreach (['service.provision','service.suspend','service.reactivate'] as $type) {
        // Newer cancelled intent still fences the old job, even numeric-string IDs.
        $s=$pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,available_at,created_at,updated_at) VALUES(11,:type,'failed',:payload,NOW(),NOW(),NOW())");
        $s->execute(['type' => $type, 'payload' => '{"service_id":"01","expected_customer_id":1}']);
        test_assert_throws(static fn() => $authority->current($request),Throwable::class); $pdo->exec('DELETE FROM jobs WHERE id=11');
    }
    $pdo->exec("INSERT INTO websites(service_id,name,site_path,created_at,updated_at) VALUES(1,'Synthetic one','/var/lib/sitecritter/tenants/service-1/public',NOW(),NOW())");
    test_assert_same(array_replace($expected,['website_path' => '/var/lib/sitecritter/tenants/service-1/public']),$authority->current($request));
    // The SQL reader returns metadata only; the broker independently rejects a
    // foreign path, rather than accepting a caller-supplied filesystem target.
    $pdo->exec("UPDATE websites SET site_path='/var/lib/sitecritter/tenants/service-2/public' WHERE service_id=1");
    test_assert_same('/var/lib/sitecritter/tenants/service-2/public',$authority->current($request)['website_path']);
    $pdo->exec('DELETE FROM websites WHERE service_id=1');
    test_assert_same($expected,$authority->current($request));
    echo "[PASS] Latest lifecycle intent and attempt fences reject stale preparation; website metadata stays explicit for broker path validation\n";

    $pdo->beginTransaction();
    test_assert_throws(static fn() => $authority->current($request),RuntimeException::class,'fresh'); test_assert_same(true,$pdo->inTransaction()); $pdo->rollBack();
    test_assert_same($expected,$authority->current($request));
    echo "[PASS] Ambient snapshots refused; source reader never holds a transaction across system effects\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
