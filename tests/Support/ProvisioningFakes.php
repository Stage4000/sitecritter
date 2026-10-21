<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Database\Database;
use App\Services\AuditService;
use App\Services\ProvisioningStepService;
use App\Services\ServiceLifecycleService;
use PDO;
use PDOStatement;

require_once __DIR__ . '/HostingRuntimeFixture.php';

class ProvisioningPdo extends PDO
{
    public bool $transaction = false;
    public int $websiteId = 0;
    public array $executed = [];
    public array $websiteRecord = [];
    public function __construct(public int $builderEnabled) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ProvisioningStatement($this, $query);
    }
    public function getAttribute(int $attribute): mixed { return $attribute === PDO::ATTR_DRIVER_NAME ? 'sqlite' : null; }
    public function beginTransaction(): bool { return $this->transaction = true; }
    public function commit(): bool { $this->transaction = false; return true; }
    public function rollBack(): bool { $this->transaction = false; return true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function lastInsertId(?string $name = null): string|false { return '10'; }
}

class ProvisioningStatement extends PDOStatement
{
    public function __construct(private ProvisioningPdo $pdo, private string $query) {}
    public function execute(?array $params = null): bool
    {
        $this->pdo->executed[] = $this->query;
        if (str_contains($this->query, 'INSERT INTO websites')) {
            $this->pdo->websiteId = 10;
            $this->pdo->websiteRecord = array_merge($params ?? [], ['id' => 10, 'builder_enrolled' => 0, 'published_at' => null]);
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->query, 'FROM websites')) {
            return $this->pdo->websiteRecord === [] ? false : $this->pdo->websiteRecord;
        }
        return ['id' => 1, 'customer_id' => 1, 'status' => 'queued', 'customer_name' => 'Fixture', 'product_name' => 'Hosting', 'plan_name' => 'Basic', 'builder_enabled' => $this->pdo->builderEnabled, 'service_type' => 'website_hosting'];
    }
    public function fetchColumn(int $column = 0): mixed { return $this->pdo->websiteId; }
}

class ProvisioningDatabase extends Database
{
    public function __construct(private ProvisioningPdo $connection) {}
    public function pdo(): PDO { return $this->connection; }
}

class ProvisioningLifecycle extends FakeServiceLifecycleService
{
    public function markProvisioning(int $serviceId): void { $this->calls[] = ['method' => 'markProvisioning']; }
    public function markActive(int $serviceId): void { $this->calls[] = ['method' => 'markActive']; }
}

class ProvisioningSteps extends ProvisioningStepService
{
    public array $messages = [];
    public function __construct() {}
    public function start(int $serviceId, ?int $jobId, string $stepKey, string $message = '', array $context = []): int { return 1; }
    public function complete(int $stepId, string $message = '', array $context = []): void { $this->messages[] = $message; }
    public function fail(int $stepId, string $message, array $context = []): void { $this->messages[] = $message; }
}

class ProvisioningApplication extends Application
{
    public ProvisioningDatabase $database;
    public ProvisioningLifecycle $lifecycle;
    public ProvisioningSteps $steps;
    public FakeAuditService $auditLog;
    public function __construct(string $sites, int $builderEnabled)
    {
        parent::__construct(['paths' => ['sites' => str_replace('\\', '/', (string) realpath($sites))]], new FixtureHostingRuntime());
        $this->database = new ProvisioningDatabase(new ProvisioningPdo($builderEnabled));
        $this->lifecycle = new ProvisioningLifecycle();
        $this->steps = new ProvisioningSteps();
        $this->auditLog = new FakeAuditService();
    }
    public function db(): Database { return $this->database; }
    public function serviceLifecycle(): ServiceLifecycleService { return $this->lifecycle; }
    public function provisioningSteps(): ProvisioningStepService { return $this->steps; }
    public function audit(): AuditService { return $this->auditLog; }
}
