<?php
declare(strict_types=1);

use App\Application;
use App\Services\AcmeDnsCertificateService;
use App\Services\SslService;

require $argv[1] . '/tests/bootstrap.php';
$root = getcwd();
$leaf = openssl_x509_parse((string) file_get_contents("$root/config/live/pilot.example/cert.pem"));
test_assert_true(is_array($leaf));

$app = new Application([
    'db' => ['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'', 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
    'ssl' => ['provider'=>'acme_dns01', 'wildcard_enabled'=>true],
]);
$pdo = $app->db()->pdo();
$clock = static fn (): string => gmdate('Y-m-d H:i:s');
if ($pdo instanceof \Pdo\Sqlite) { $pdo->createFunction('NOW', $clock); }
else { $pdo->sqliteCreateFunction('NOW', $clock); }
$pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,
        parent_hold_service_id INTEGER,suspension_reason TEXT);
    CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,status TEXT);
    CREATE TABLE certificates(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,common_name TEXT,status TEXT,
        provider TEXT,issued_at TEXT,expires_at TEXT,last_error TEXT);
    CREATE TABLE service_events(service_id INTEGER,event_type TEXT);
    CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
    INSERT INTO services VALUES(1,2,'website_hosting','active',NULL,NULL);
    INSERT INTO domains VALUES(3,1,2,'pilot.example','ssl_active');");
$pdo->prepare("INSERT INTO certificates VALUES(4,1,3,'pilot.example','active','acme-dns01-certbot',?,?,NULL)")
    ->execute([gmdate('Y-m-d H:i:s', $leaf['validFrom_time_t']), gmdate('Y-m-d H:i:s', $leaf['validTo_time_t'])]);
$receipt = $pdo->query('SELECT * FROM certificates WHERE id=4')->fetch(PDO::FETCH_ASSOC);
$issuerCalls = 0;
$issuer = new AcmeDnsCertificateService([
    'certbot_bin'=>"$root/fixture-certbot", 'acme_email'=>'operator@pilot.example',
    'dns_credentials_file'=>"$root/credentials.ini", 'acme_server'=>'https://127.0.0.1:15443/dir',
    'dns_propagation_seconds'=>1,
], static function (string $command) use ($pdo, &$issuerCalls): array {
    ++$issuerCalls;
    test_assert_same(false, $pdo->inTransaction());
    exec($command . ' 2>&1', $output, $exit);
    test_assert_same(0, $exit, 'The isolated Certbot process must finish before the fixture records the hold.');
    $pdo->exec("UPDATE services SET suspension_reason='Synthetic hold before publication' WHERE id=1");
    return ['exit_code'=>$exit, 'stdout'=>implode("\n", $output)];
}, "$root/config/live");

$ssl = new SslService($app, $issuer);
test_assert_throws(static fn () => $ssl->handleRenewCertificate([
    'payload'=>['service_id'=>1,'domain_id'=>3,'certificate_id'=>4],
]), RuntimeException::class, 'changed during renewal');
test_assert_same(1, $issuerCalls);
test_assert_same($receipt, $pdo->query('SELECT * FROM certificates WHERE id=4')->fetch(PDO::FETCH_ASSOC));
test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.renewed'")->fetchColumn());
echo "REJECTED_RENEWAL_LEFT_SAVED_RECEIPT_UNCHANGED\n";
