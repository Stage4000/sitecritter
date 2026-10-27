<?php
declare(strict_types=1);
require_once __DIR__.'/NativePrimaryFactoryFixture.php';
require_once dirname(__DIR__,2).'/native/current-fpm.php';
require_once dirname(__DIR__,2).'/native/frontend-maintenance.php';
final class FrontendMaintenanceDatabase extends App\Database\Database
{
    public function __construct(private readonly PDO $fixture) {}
    public function pdo(): PDO { return $this->fixture; }
}
final class FrontendMaintenanceApplication extends App\Application
{
    public readonly Tests\Support\FakeAuditService $log;
    public readonly Tests\Support\FakeNotificationService $messages;
    private readonly FrontendMaintenanceDatabase $database;
    private readonly App\Services\JobQueue $jobs;
    public function __construct(PDO $pdo)
    {
        $this->database=new FrontendMaintenanceDatabase($pdo);$this->log=new Tests\Support\FakeAuditService();$this->messages=new Tests\Support\FakeNotificationService();$this->jobs=new App\Services\JobQueue($this);
    }
    public function db(): App\Database\Database { return $this->database; }
    public function queue(): App\Services\JobQueue { return $this->jobs; }
    public function audit(): App\Services\AuditService { return $this->log; }
    public function notifications(): App\Services\NotificationService { return $this->messages; }
}
function frontend_maintenance_fixture(): array
{
    $pdo=frontend_primary_fixture(native_factory_fixture_pdo());$pdo->sqliteCreateFunction('NOW',static fn()=>date('Y-m-d H:i:s'));
    $pdo->exec("ALTER TABLE jobs ADD COLUMN max_attempts INTEGER DEFAULT 5; ALTER TABLE jobs ADD COLUMN available_at TEXT DEFAULT '2000-01-01';
        ALTER TABLE jobs ADD COLUMN created_at TEXT; ALTER TABLE jobs ADD COLUMN updated_at TEXT; ALTER TABLE jobs ADD COLUMN reserved_at TEXT;
        ALTER TABLE jobs ADD COLUMN completed_at TEXT; ALTER TABLE jobs ADD COLUMN last_error TEXT;
        ALTER TABLE job_attempts ADD COLUMN started_at TEXT; ALTER TABLE job_attempts ADD COLUMN finished_at TEXT; ALTER TABLE job_attempts ADD COLUMN error_message TEXT;
        ALTER TABLE websites ADD COLUMN builder_enrolled INTEGER DEFAULT 0;
        UPDATE services SET status='runtime_ready'; UPDATE jobs SET status='completed',reserved_by=NULL; UPDATE job_attempts SET status='completed';
        INSERT INTO websites(service_id,site_path) VALUES(1,'/var/lib/sitecritter/tenants/service-1/public');");
    return [new FrontendMaintenanceApplication($pdo),$pdo];
}
