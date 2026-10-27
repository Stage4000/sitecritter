<?php

declare(strict_types=1);

final class RegistrarLedgerDatabase extends App\Database\Database
{
    public function __construct(private readonly PDO $fixture) {}
    public function pdo(): PDO { return $this->fixture; }
}
final class RegistrarLedgerServices extends App\Services\ServiceQueryService
{
    public function __construct(private readonly PDO $fixture) {}
    public function forAdmin(int $serviceId): ?array
    {
        $q = $this->fixture->prepare('SELECT * FROM services WHERE id=:id');$q->execute(['id' => $serviceId]);return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public function forCustomer(int $customerId, int $serviceId): ?array
    {
        $service = $this->forAdmin($serviceId);return $service && (int) $service['customer_id'] === $customerId ? $service : null;
    }
}
final class RegistrarLedgerApplication extends App\Application
{
    public readonly Tests\Support\FakeNotificationService $messages;
    private readonly RegistrarLedgerDatabase $database;
    private readonly RegistrarLedgerServices $queries;
    private readonly Tests\Support\FakeAuditService $log;
    public function __construct(PDO $pdo)
    {
        parent::__construct(['registrar' => ['provider' => 'namesilo', 'api_key' => 'FIXTURE-ONLY-NO-API-CALLS']]);
        $this->database = new RegistrarLedgerDatabase($pdo);$this->queries = new RegistrarLedgerServices($pdo);
        $this->messages = new Tests\Support\FakeNotificationService();$this->log = new Tests\Support\FakeAuditService();
    }
    public function db(): App\Database\Database { return $this->database; }
    public function services(): App\Services\ServiceQueryService { return $this->queries; }
    public function audit(): App\Services\AuditService { return $this->log; }
    public function notifications(): App\Services\NotificationService { return $this->messages; }
}

function registrar_ledger_fixture_schema(PDO $pdo): void
{
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $id = $mysql ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY';
    $pdo->exec("CREATE TABLE customers(id $id,status VARCHAR(32));
        CREATE TABLE services(id $id,customer_id BIGINT,service_type VARCHAR(64),status VARCHAR(32),billing_status VARCHAR(32));
        CREATE TABLE domains(id $id,service_id BIGINT,customer_id BIGINT,domain_name VARCHAR(253),registrar_provider VARCHAR(32),registrar_status VARCHAR(32),registrar_domain_id VARCHAR(191),expires_at VARCHAR(32));
        CREATE TABLE jobs(id $id,type VARCHAR(64),status VARCHAR(32),payload_json TEXT,attempts INT,max_attempts INT,available_at DATETIME,created_at DATETIME,updated_at DATETIME,reserved_at DATETIME,reserved_by VARCHAR(255),completed_at DATETIME,last_error TEXT);
        CREATE TABLE job_attempts(id $id,job_id BIGINT,attempt_number INT,status VARCHAR(32),worker_name VARCHAR(255),payload_json TEXT,started_at DATETIME,finished_at DATETIME,error_message TEXT);
        CREATE TABLE users(id $id,is_active INT);
        CREATE TABLE roles(id $id,name VARCHAR(64));
        CREATE TABLE user_roles(user_id BIGINT,role_id BIGINT);");
    // Explicit engines for every fixture table. No server defaults are changed.
    if ($mysql) { foreach (['customers','services','domains','jobs','job_attempts','users','roles','user_roles'] as $table) { $pdo->exec('ALTER TABLE `' . $table . '` ENGINE=InnoDB'); } }
    $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/023_registrar_operation_holds.sql');
    if (!$mysql) {
        // Fixture-only dialect spelling; production migration is exercised unmodified in CI MariaDB.
        $sql = str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','BIGINT UNSIGNED','INT UNSIGNED',' ENGINE=InnoDB',' CHARACTER SET ascii COLLATE ascii_bin'], ['INTEGER PRIMARY KEY','INTEGER','INTEGER','',''], $sql);
        $sql = preg_replace('/,\s*INDEX idx_registrar_operation_service \(service_id\)/', '', $sql);
        $sql = preg_replace('/UNIQUE KEY [a-z_]+ /', 'UNIQUE ', $sql);
    }
    $pdo->exec($sql);
    $pdo->exec("INSERT INTO customers VALUES(2,'active'),(3,'active');
        INSERT INTO services VALUES(1,2,'website_hosting','active','paid'),(2,3,'website_hosting','active','paid');
        INSERT INTO users VALUES(10,1),(11,1),(12,0); INSERT INTO roles VALUES(1,'admin'),(2,'customer');
        INSERT INTO user_roles VALUES(10,1),(11,2),(12,1);");
}

function registrar_ledger_fixture(): array
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->sqliteCreateFunction('NOW', static fn (): string => date('Y-m-d H:i:s'));
    registrar_ledger_fixture_schema($pdo);return [new RegistrarLedgerApplication($pdo), $pdo];
}

function registrar_ledger_payload(string $type = 'domain.register', string $name = 'synthetic-example.invalid', int $service = 1): array
{
    $p = ['service_id' => $service, 'years' => 1, 'expected_customer_id' => $service === 1 ? 2 : 3, 'expected_provider' => 'namesilo'];
    if ($type === 'domain.register') { $p['domain_name'] = $name; }
    else { $p += ['domain_id' => 1, 'expected_domain_name' => $name, 'expected_expires_at' => '2099-01-01']; }
    return $p;
}
function registrar_ledger_claim(RegistrarLedgerApplication $app, array $payload = [], string $type = 'domain.register'): array
{
    $id = $app->queue()->dispatch($type, $payload ?: registrar_ledger_payload(), null);
    $job = $app->queue()->claimNext('synthetic-registrar-worker');test_assert_true(is_array($job));test_assert_same($id, (int) $job['id']);return $job;
}
