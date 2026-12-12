<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Unit/DnsZoneCommittedPublicationTest.php';

use App\Application;
use App\Services\DnsService;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn) === 1) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$server = new PDO($dsn,$user,$password,$options);
$db = 'sc_dns_commit_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE `$db`");
$pdo = null;
try {
    $fixtureDsn = $dsn . ';dbname=' . $db;
    $app = new Application([
        'db'=>['dsn'=>$fixtureDsn,'user'=>$user,'pass'=>$password,'options'=>$options],
        'mail'=>['host'=>'mail.fixture.invalid','ip'=>'203.0.113.14','dkim_public_key'=>'fixture-key'],
    ]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__,2) . '/migrations/*.sql') ?: [] as $file) {
        $sql = file_get_contents($file);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Synthetic A','a@example.invalid',NOW(),NOW()),(2,'Synthetic B','b@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at)
        VALUES(1,1,'Fixture plan',5,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (12,1,1,'First site','website_hosting','active','paid',NOW(),NOW()),
        (22,2,1,'Second site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at)
        VALUES(7,1,12,'owned.fixture.invalid','pending_dns',NOW(),NOW())");
    $witness = new PDO($fixtureDsn,$user,$password,$options);
    $provider = new CommittedDnsPublicationFixture(true,$pdo);
    $dns = new DnsService($app,$provider);
    $queueCount = static fn (PDO $connection): int => (int)$connection->query("SELECT COUNT(*) FROM jobs WHERE type='dns.sync_zone'")->fetchColumn();

    $pdo->beginTransaction();
    $dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
    test_assert_same(1,$queueCount($pdo));
    test_assert_same(0,$queueCount($witness));
    test_assert_same([], $provider->published);
    $pdo->rollBack();
    test_assert_same(0,$queueCount($witness));
    test_assert_same(0,(int)$witness->query('SELECT COUNT(*) FROM dns_zones')->fetchColumn());
    test_assert_same([], $provider->published);

    $pdo->beginTransaction();
    $zone = $dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
    test_assert_same($zone,$dns->provisionMailRecordsForDomain(1,12,7,'owned.fixture.invalid'));
    test_assert_same(1,$queueCount($pdo));
    test_assert_same(0,$queueCount($witness));
    test_assert_same([], $provider->published);
    $pdo->exec("UPDATE dns_records SET ttl=150 WHERE zone_id=$zone AND type='A'");
    $pdo->exec("UPDATE dns_records SET ttl=450 WHERE zone_id=$zone AND type='MX'");
    $pdo->commit();
    test_assert_same(1,$queueCount($witness));
    $payload = json_decode((string)$witness->query("SELECT payload_json FROM jobs WHERE type='dns.sync_zone'")->fetchColumn(),true,8,JSON_THROW_ON_ERROR);
    $provider->confirm=false;
    $dns->handleZonePublication(['payload'=>$payload]);
    test_assert_same(0,(int)$witness->query("SELECT COUNT(*) FROM service_events WHERE event_type='dns_authoritative_synced'")->fetchColumn());
    test_assert_same(1,(int)$witness->query("SELECT COUNT(*) FROM audit_logs WHERE action='dns.authoritative_unconfirmed'")->fetchColumn());
    $provider->confirm=true;
    $dns->handleZonePublication(['payload'=>$payload]);
    test_assert_count(2,$provider->published);
    test_assert_count(8,$provider->published[0]['records']);
    $rendered = (new App\Services\BindZoneRenderer())->render('owned.fixture.invalid',$provider->published[0]['records'],
        ['ns1.fixture.invalid','ns2.fixture.invalid'],3600,901);
    test_assert_true(str_contains($rendered,'@ 150 IN A 203.0.113.12'));
    test_assert_true(str_contains($rendered,'@ 450 IN MX 10 mail.fixture.invalid.'));
    test_assert_true(!str_contains($rendered,'@ 3600 IN A '));
    echo "[PASS] The real MariaDB record reader supplies distinct saved TTLs to the BIND renderer.\n";
    echo "[PASS] MariaDB exposes one authoritative job only after both DNS record sets commit. Rollback exposes nothing.\n";

    $witness->exec('UPDATE domains SET service_id=22,customer_id=2 WHERE id=7');
    $dns->handleZonePublication(['payload'=>$payload]);
    $dns->handleReconciliationSweep([]);
    test_assert_count(2,$provider->published);
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='dns_authoritative_synced'")->fetchColumn());
    echo "[PASS] A stale queued zone does not publish after ownership moves to another site.\n";
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec("DROP DATABASE `$db`");
}
