<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Hosting\HostingRuntimeAdapter;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use App\Services\AuditService;
use App\Services\BuilderService;
use App\Services\EmailService;
use App\Services\JobQueue;
use App\Services\NotificationService;
use App\Services\ServiceQueryService;
use PDO;
use RuntimeException;

/** Synthetic stateful backend: no processes, sockets, credentials or host changes. */
class FixtureHostingRuntime implements HostingRuntimeAdapter
{
    public bool $fail = false;
    public ?\Closure $duringReconcile = null;
    public string $failureMessage = 'Synthetic runtime unavailable';
    public string $badReceipt = '';
    public array $calls = [];
    public RuntimeCapabilities $support;

    public function __construct(private ?PDO $pdo = null)
    {
        $this->support = new RuntimeCapabilities(true, true, true, true);
        $this->pdo?->exec('CREATE TABLE IF NOT EXISTS fixture_runtime (service_id INTEGER PRIMARY KEY, customer_id INTEGER, target TEXT, state TEXT, operation_id TEXT)');
    }

    public function capabilities(): RuntimeCapabilities { return $this->support; }

    public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?\App\Hosting\ClaimedJobAttempt $attempt = null): RuntimeReceipt
    {
        $this->calls[] = [$target->serviceId, $state, $operationId, $attempt];
        if ($this->duringReconcile !== null) { ($this->duringReconcile)(); }
        if ($this->fail) { throw new RuntimeException($this->failureMessage); }
        if ($this->pdo !== null) {
            $query = $this->pdo->prepare('SELECT * FROM fixture_runtime WHERE service_id=:id');
            $query->execute(['id' => $target->serviceId]);
            $existing = $query->fetch(PDO::FETCH_ASSOC);
            if ($existing && ((int) $existing['customer_id'] !== $target->customerId || $existing['target'] !== $target->fingerprint())) {
                throw new RuntimeException('Synthetic runtime tenant binding mismatch');
            }
            $upsert = $this->pdo->prepare('INSERT OR REPLACE INTO fixture_runtime VALUES (:id,:customer,:target,:state,:operation)');
            $upsert->execute(['id' => $target->serviceId, 'customer' => $target->customerId, 'target' => $target->fingerprint(), 'state' => $state, 'operation' => $operationId]);
        }
        return new RuntimeReceipt(
            $this->badReceipt === 'tenant' ? 'foreign' : $target->fingerprint(),
            $this->badReceipt === 'operation' ? 'foreign' : $operationId,
            $this->badReceipt === 'state' ? 'unknown' : $state,
            $this->badReceipt !== 'isolation',
        );
    }
}

class HostingRuntimeQuery extends ServiceQueryService
{
    public function __construct(private PDO $pdo) {}
    public function forAdmin(int $serviceId): ?array
    {
        $query = $this->pdo->prepare('SELECT s.*, pl.builder_enabled FROM services s INNER JOIN plans pl ON pl.id=s.plan_id WHERE s.id=:id');
        $query->execute(['id' => $serviceId]);
        $service = $query->fetch(PDO::FETCH_ASSOC);
        if (!$service) { return null; }
        $website = $this->pdo->prepare('SELECT * FROM websites WHERE service_id=:id');
        $website->execute(['id' => $serviceId]);
        $service['website'] = $website->fetch(PDO::FETCH_ASSOC) ?: null;
        $service['customer_name'] = 'Fixture';
        return $service;
    }
    public function childrenForParent(int $parentServiceId, ?string $serviceType = null): array
    {
        $query = $this->pdo->prepare('SELECT * FROM services WHERE parent_service_id=:id AND service_type=:type');
        $query->execute(['id' => $parentServiceId, 'type' => $serviceType]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
}

class HostingRuntimeApplication extends Application
{
    public FixtureHostingRuntime $backend;
    public FakeAuditService $auditLog;
    public FakeNotificationService $messages;
    public FakeEmailService $mail;
    public FakeBuilderService $output;
    public JobQueue $jobs;
    private HostingRuntimeQuery $query;

    public function __construct(string $root, bool $available = true)
    {
        $this->backend = new FixtureHostingRuntime();
        parent::__construct(['paths' => ['sites' => $root], 'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]], $available ? $this->backend : null);
        $pdo = $this->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn() => date('Y-m-d H:i:s'));
        $pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE plans (id INTEGER PRIMARY KEY,product_id INTEGER,name TEXT,builder_enabled INTEGER);
            CREATE TABLE customers (id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE services (parent_hold_service_id INTEGER NULL,id INTEGER PRIMARY KEY,customer_id INTEGER,plan_id INTEGER,parent_service_id INTEGER,service_type TEXT,status TEXT,billing_status TEXT,suspension_reason TEXT,suspended_at TEXT,updated_at TEXT);
            CREATE TABLE websites (id INTEGER PRIMARY KEY,service_id INTEGER UNIQUE,name TEXT,site_path TEXT,publish_status TEXT,theme_json TEXT,published_at TEXT,created_at TEXT,updated_at TEXT,builder_enrolled INTEGER DEFAULT 0);
            CREATE TABLE service_events (service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            CREATE TABLE provisioning_steps (id INTEGER PRIMARY KEY,service_id INTEGER,job_id INTEGER,step_key TEXT,status TEXT,message TEXT,context_json TEXT,started_at TEXT,completed_at TEXT,created_at TEXT,updated_at TEXT);
            CREATE TABLE jobs (id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INTEGER,max_attempts INTEGER,available_at TEXT,created_at TEXT,updated_at TEXT,reserved_at TEXT,reserved_by TEXT,completed_at TEXT,last_error TEXT);
            CREATE TABLE job_attempts (id INTEGER PRIMARY KEY,job_id INTEGER,attempt_number INTEGER,status TEXT,worker_name TEXT,payload_json TEXT,error_message TEXT,started_at TEXT,finished_at TEXT);
            INSERT INTO jobs (id,type,status,attempts,max_attempts,available_at,payload_json) VALUES (10,"service.provision","queued",0,5,NOW(),\'{"service_id":1,"expected_customer_id":1}\');
            INSERT INTO products VALUES (1,"Hosting"); INSERT INTO plans VALUES (1,1,"Basic",1);
            INSERT INTO customers VALUES (1,"Fixture"),(2,"Other tenant");
            INSERT INTO services (id,customer_id,plan_id,service_type,status) VALUES (1,1,1,"website_hosting","queued"),(2,2,1,"website_hosting","active"),(3,1,1,"email_service","active");
            UPDATE services SET parent_service_id=1 WHERE id=3');
        $this->backend = new FixtureHostingRuntime($pdo);
        // Wire the stateful fixture into the same production orchestration class.
        $this->runtime = new \App\Services\HostingRuntimeService($this, $available ? $this->backend : null);
        $this->auditLog = new FakeAuditService();
        $this->messages = new FakeNotificationService();
        $this->mail = new FakeEmailService();
        $this->output = new FakeBuilderService();
        $this->jobs = new JobQueue($this);
        $this->query = new HostingRuntimeQuery($pdo);
    }
    /** Use the real queue claim, preserving explicit malformed-payload test inputs. */
    public function claimedJob(int $id, ?array $payload = null): array
    {
        $pdo = $this->db()->pdo();
        $query = $pdo->prepare('SELECT * FROM jobs WHERE id=:id');
        $query->execute(['id' => $id]);
        $job = $query->fetch(PDO::FETCH_ASSOC);
        if (!$job) { throw new RuntimeException('Missing fixture job'); }
        if ($job['status'] === 'queued') {
            $job = $this->queue()->claimNext('synthetic-runtime-worker');
            if (!$job || (int) $job['id'] !== $id) { throw new RuntimeException('Unexpected fixture claim'); }
        } else {
            $query = $pdo->prepare('SELECT id FROM job_attempts WHERE job_id=:id ORDER BY id DESC LIMIT 1');
            $query->execute(['id' => $id]);
            $job['attempt_id'] = (int) $query->fetchColumn();
            $job['payload'] = json_decode((string) $job['payload_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        if ($payload !== null) { $job['payload'] = $payload; }
        return $job;
    }

    private \App\Services\HostingRuntimeService $runtime;
    public function hostingRuntime(): \App\Services\HostingRuntimeService { return $this->runtime; }
    public function services(): ServiceQueryService { return $this->query; }
    public function audit(): AuditService { return $this->auditLog; }
    public function notifications(): NotificationService { return $this->messages; }
    public function email(): EmailService { return $this->mail; }
    public function builder(): BuilderService { return $this->output; }
    public function queue(): JobQueue { return $this->jobs; }
}
