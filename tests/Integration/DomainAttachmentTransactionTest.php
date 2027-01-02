<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$server = new PDO($dsn,$user,$password,$options);
require __DIR__ . '/domain-website-order-cases.php';
test_domain_and_website($server, $dsn, $user, $password, $options);
$db = 'sc_domain_attach_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE ' . $db);
try {
    $fixtureDsn = $dsn . ';dbname=' . $db;
    $app = new Application([
        'url'=>'https://example.invalid',
        'db'=>['dsn'=>$fixtureDsn,'user'=>$user,'pass'=>$password,'options'=>$options],
        'dns'=>['authoritative_mode'=>'disabled'],
    ]);
    $pdo = $app->db()->pdo();
    require __DIR__ . '/domain-upgrade-cases.php';
    $legacy = null;
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $migration) {
        if (basename($migration) === '117_annual_domain_offers.sql') {
            $legacy = seed_managed_domain_before_upgrade($pdo);
        }
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Synthetic owner','one@example.invalid',NOW(),NOW()),(2,'Second owner','two@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,email_accounts,created_at,updated_at)
            VALUES(1,1,'Synthetic hosting',5,0,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (1,1,1,'First site','website_hosting','active','paid',NOW(),NOW()),
        (2,2,1,'Second site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES
        (1,1,1,'old.example.invalid',1,'dns_ready',NOW(),NOW()),
        (2,2,2,'second.example.invalid',1,'dns_ready',NOW(),NOW())");
    $read = new PDO($fixtureDsn,$user,$password,$options);
    $snapshot = static function () use ($read): array {
        $all = [];
        foreach (['domains','dns_zones','dns_records','jobs','service_events','audit_logs'] as $table) {
            $all[$table] = $read->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();
        }
        return $all;
    };
    test_assert_true(is_array($legacy));
    test_managed_domain_upgrade($read, $legacy);
    $initial = $snapshot();
    test_assert_throws(static fn()=>$app->domains()->attachPrimaryDomain(2,1,'wrong-owner.example.invalid',null),
        RuntimeException::class,'Service not found.');
    test_assert_throws(static fn()=>$app->domains()->attachPrimaryDomain(1,1,'second.example.invalid',null),
        RuntimeException::class,'already attached');
    test_assert_same($initial,$snapshot());
    echo "[PASS] Invalid attachment leaves the existing primary and all DNS records unchanged.\n";

    $pdo->exec("CREATE TRIGGER reject_initial_dns_job BEFORE INSERT ON jobs FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture-private-queue-failure'");
    try {
        test_assert_throws(static fn()=>$app->domains()->attachPrimaryDomain(1,1,'new.example.invalid',null),
            RuntimeException::class,'The initial DNS check could not be queued. No domain was attached.');
        test_assert_same($initial,$snapshot());
    } finally { $pdo->exec('DROP TRIGGER reject_initial_dns_job'); }
    echo "[PASS] A failed job write preserves the old primary and never publishes a database DNS zone.\n";

    $pdo->exec("CREATE TRIGGER reject_domain_attachment_receipt BEFORE INSERT ON service_events FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture-private-receipt-failure'");
    try {
        test_assert_throws(static fn()=>$app->domains()->attachPrimaryDomain(1,1,'new.example.invalid',null), PDOException::class);
        test_assert_same($initial,$snapshot());
    } finally { $pdo->exec('DROP TRIGGER reject_domain_attachment_receipt'); }
    echo "[PASS] A later receipt failure also rolls back the queued job and all DNS rows.\n";

    $locker = new PDO($fixtureDsn,$user,$password,$options);
    $locker->beginTransaction();
    try {
        $locker->query('SELECT id FROM customers WHERE id=1 FOR UPDATE')->fetchColumn();
        $pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
        test_assert_throws(static fn()=>$app->domains()->attachPrimaryDomain(1,1,'new.example.invalid',null),
            PDOException::class,'Lock wait timeout');
        test_assert_same($initial,$snapshot());
        $other = $app->domains()->attachPrimaryDomain(2,2,'other-new.example.invalid',null);
        test_assert_true($other>2);
    } finally { $locker->rollBack(); }
    $id = $app->domains()->attachPrimaryDomain(1,1,'new.example.invalid',null);
    $primaries = $read->query('SELECT domain_name FROM domains WHERE is_primary=1 ORDER BY service_id')->fetchAll(PDO::FETCH_COLUMN);
    test_assert_same(['new.example.invalid','other-new.example.invalid'],$primaries);
    $jobs = $read->query("SELECT id,payload_json FROM jobs WHERE type='domain.verify_delegation' ORDER BY id")->fetchAll();
    test_assert_count(2,$jobs);
    test_assert_same(['domain_id'=>$id,'service_id'=>1],json_decode($jobs[1]['payload_json'],true,512,JSON_THROW_ON_ERROR));
    test_assert_same((int)$jobs[1]['id'],$app->domains()->queueDelegationCheck(1,$id,null));
    test_assert_same(2,(int)$read->query("SELECT COUNT(*) FROM jobs WHERE type='domain.verify_delegation'")->fetchColumn());
    test_assert_same(1,(int)$read->query('SELECT COUNT(*) FROM dns_zones WHERE domain_id='.$id)->fetchColumn());
    echo "[PASS] Attachments serialize for one customer while another customer proceeds; an immediate recheck reuses the exact queued job.\n";

    $bindApp = new Application([
        'url'=>'https://example.invalid',
        'db'=>['dsn'=>$fixtureDsn,'user'=>$user,'pass'=>$password,'options'=>$options],
        // No zone directory or reload command is configured. A synchronous
        // provider write would fail; this scenario only exercises the queue.
        'dns'=>['runtime_mode'=>'bind','web_ipv4'=>'198.18.0.15'],
    ]);
    $beforeManaged = $snapshot();
    $pdo->exec("CREATE TRIGGER reject_managed_delegation BEFORE INSERT ON jobs FOR EACH ROW
        BEGIN IF NEW.type='domain.verify_delegation' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture-private-delegation-failure';
        END IF; END");
    try {
        test_assert_throws(static fn () => $bindApp->domains()->attachPrimaryDomain(1,1,'managed.example.invalid',null),
            RuntimeException::class,'The initial DNS check could not be queued. No domain was attached.');
        test_assert_same($beforeManaged,$snapshot());
    } finally { $pdo->exec('DROP TRIGGER reject_managed_delegation'); }
    echo "[PASS] A managed attachment loses both the new DNS rows and the earlier publication job if saving delegation fails.\n";

    $managedId=$bindApp->domains()->attachPrimaryDomain(1,1,'managed.example.invalid',null);
    $domain = $read->query('SELECT id,service_id,status FROM domains WHERE id='.$managedId)->fetch();
    $newJobs=array_slice($read->query('SELECT id,type,status,payload_json FROM jobs ORDER BY id')->fetchAll(),count($beforeManaged['jobs']));
    test_assert_same(['dns.sync_zone','domain.verify_delegation'],array_column($newJobs,'type'));
    test_assert_same(['queued','queued'],array_column($newJobs,'status'));
    $publication=json_decode($newJobs[0]['payload_json'],true,8,JSON_THROW_ON_ERROR);
    $check=json_decode($newJobs[1]['payload_json'],true,8,JSON_THROW_ON_ERROR);
    test_assert_same(['domain_id'=>$managedId,'service_id'=>1],$check);
    test_assert_same($managedId,$publication['domain_id']);
    test_assert_same(1,$publication['service_id']);
    test_assert_same('managed.example.invalid',$publication['domain_name']);
    test_assert_same('pending_dns',$domain['status']);
    test_assert_same((int)$newJobs[1]['id'],$bindApp->domains()->queueDelegationCheck(1,$managedId,null));
    echo "[PASS] Managed attachment queues publication before its exact first delegation check without claiming DNS readiness.\n";

    // Check the owner's date directory against the actual migrated column types.
    $pdo->exec("UPDATE domains SET registrar_provider='namesilo', registrar_status='active',
        expires_at='2028-03-30 23:59:59' WHERE id IN (1,2);
        UPDATE domains SET registrar_provider='namesilo', registrar_status='active',
        expires_at='2028-03-01', registrar_last_error='PRIVATE_REFRESH' WHERE id=$managedId");
    $beforeDates = $snapshot();
    $now = new DateTimeImmutable('2028-02-29T00:00:00Z');
    $window = App\Services\CustomerDomainDirectory::listing($read, 1, $now, 'eXamPle', 'soon');
    test_assert_same([1], array_column($window['records'], 'id'));
    test_assert_same(1, $window['counts']['review']);
    test_assert_same(1, $window['counts']['soon']);
    test_assert_same(0, App\Services\CustomerDomainDirectory::listing($read, 1, $now, '%')['counts']['all']);
    test_assert_same([2], array_column(App\Services\CustomerDomainDirectory::listing($read, 2, $now, '', 'soon')['records'], 'id'));
    test_assert_same($beforeDates, $snapshot());
    echo "[PASS] Customer date filters isolate owners and preserve saved records and queue state.\n";

    require __DIR__ . '/domain-order-cases.php';
    test_annual_registration($app, $read);
    test_assert_same($legacy, managed_domain_snapshot($read));
    test_assert_throws(static fn()=>$app->domains()->attachPrimaryDomain(1,1,'evergreen.com',null),
        RuntimeException::class,'already attached');
    test_assert_same($legacy, managed_domain_snapshot($read));
} finally {
    $server->exec('DROP DATABASE ' . $db);
}
