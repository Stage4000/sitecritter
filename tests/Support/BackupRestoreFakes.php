<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Database\Database;
use App\Services\BuilderService;
use PDO;
use PDOStatement;

class RestoreBindingPdo extends PDO
{
    public array $mutations = [];
    public bool $committed = false;
    public function __construct() {}
    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) { return 'sqlite'; }
        throw new \RuntimeException('Unexpected fixture connection attribute.');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RestoreBindingStatement($this, $query);
    }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { $this->committed = true; return true; }
    public function rollBack(): bool { return true; }
}

class RestoreBindingStatement extends PDOStatement
{
    public function __construct(private RestoreBindingPdo $connection, private string $query) {}
    public function execute(?array $params = null): bool
    {
        if (!str_starts_with($this->query, 'SELECT')) { $this->connection->mutations[] = ['query' => $this->query, 'params' => $params]; }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->query === 'SELECT customer_id FROM services WHERE id=:id') { return 1; }
        if (str_contains($this->query, 'FROM website_builder_releases r')) { return false; }
        throw new \RuntimeException('Unexpected fixture scalar query.');
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->query, 'FROM website_pages p')) { return []; }
        throw new \RuntimeException('Unexpected fixture rowset query.');
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->query, 'FROM services')) { return ['id' => 1, 'customer_name' => 'Fixture']; }
        if (str_contains($this->query, 'FROM websites')) { return ['id' => 7]; }
        if (str_contains($this->query, 'FROM backup_restores')) {
            return ['id' => 10, 'backup_id' => 20, 'service_id' => 1];
        }
        return ['id' => 20, 'service_id' => 2, 'status' => 'completed', 'storage_path' => '/unused.json'];
    }
}

class RestoreBindingDatabase extends Database
{
    public function __construct(public RestoreBindingPdo $connection) {}
    public function pdo(): PDO { return $this->connection; }
}

class RestoreBindingApplication extends Application
{
    public RestoreBindingDatabase $database;
    public RestoreOutputBuilder $output;
    public function __construct(array $config = [])
    {
        parent::__construct($config);
        $this->database = new RestoreBindingDatabase(new RestoreBindingPdo());
        $this->output = new RestoreOutputBuilder();
    }
    public function db(): Database { return $this->database; }
    public function builder(): BuilderService { return $this->output; }
}

class RestoreOutputBuilder extends FakeBuilderService
{
    public array $synced = [];
    public function syncPublishedOutputForService(int $serviceId): void { $this->synced[] = $serviceId; }
}
