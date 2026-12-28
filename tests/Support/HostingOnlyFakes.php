<?php
declare(strict_types=1);
namespace Tests\Support;

use App\Database\Database;

class HostingOnlyQuery extends FakeServiceQueryService
{
    public function forCustomer(int $customerId, int $serviceId): ?array
    {
        $service = $this->servicesById[$serviceId] ?? null;
        return $service && $service['customer_id'] === $customerId ? $service : null;
    }
}

class HostingOnlyApplication extends FakeApplication
{
    public HostingOnlyQuery $query;
    public FakeServiceLifecycleService $lifecycle;
    public FakeQueue $jobs;
    public FakeEmailService $mail;
    private Database $database;

    public function __construct(int $builderEnabled, string $path)
    {
        $this->query = new HostingOnlyQuery();
        $this->query->servicesById[1] = ['id'=>1,'customer_id'=>1,'service_type'=>'website_hosting',
            'builder_enabled'=>$builderEnabled,'status'=>'active','customer_name'=>'Fixture','suspension_reason'=>null,
            'website'=>['id'=>1,'site_path'=>$path,'publish_status'=>'draft']];
        $this->lifecycle = new FakeServiceLifecycleService();
        $this->jobs = new FakeQueue();
        $this->mail = new FakeEmailService();
        parent::__construct($this->query, $this->lifecycle, $this->jobs, $this->mail,
            new FakeBuilderService(), new FakeNotificationService(), new FakeAuditService());
        $this->database = new Database(['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[]]);
        $this->database->pdo()->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER); INSERT INTO services VALUES(1,1); CREATE TABLE website_pages (id INTEGER,website_id INTEGER,current_revision_id INTEGER,published_revision_id INTEGER,is_published INTEGER,is_homepage INTEGER); CREATE TABLE website_page_revisions (id INTEGER,page_id INTEGER,content_json TEXT)');
        $this->database->pdo()->exec("ALTER TABLE services ADD COLUMN service_type TEXT DEFAULT 'website_hosting';
            ALTER TABLE services ADD COLUMN plan_id INTEGER DEFAULT 1;
            CREATE TABLE plans (id INTEGER PRIMARY KEY, builder_enabled INTEGER);
            CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER, builder_enrolled INTEGER, publish_status TEXT, updated_at TEXT);
            INSERT INTO websites VALUES (1, 1, 0, 'draft', NULL);
            CREATE TABLE website_redirect_drafts (website_id INTEGER PRIMARY KEY, selected_release_id TEXT);
            CREATE TABLE website_builder_releases (website_id INTEGER, id TEXT)");
        $this->database->pdo()->prepare('INSERT INTO plans VALUES (1, ?)')->execute([$builderEnabled]);
        $this->database->pdo()->sqliteCreateFunction('NOW', static fn()=>date('Y-m-d H:i:s'));
        $this->database->pdo()->exec('CREATE TABLE import_jobs (id INTEGER,service_id INTEGER,website_id INTEGER,storage_path TEXT,original_filename TEXT,status TEXT,stage TEXT,started_at TEXT,last_error TEXT,updated_at TEXT)');
    }
    public function db(): Database { return $this->database; }
    public function managedContentPaths(): \App\Services\ManagedContentPaths
    { return new \App\Services\ManagedContentPaths($this, new \App\Services\NoManagedPathEnrollment()); }
}

class MixedBillingStatement extends \PDOStatement
{
    public function __construct() {}
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return [
            ['invoice_id'=>1,'service_id'=>1,'service_type'=>'website_hosting','builder_enabled'=>0],
            ['invoice_id'=>2,'service_id'=>2,'service_type'=>'website_hosting','builder_enabled'=>1],
            ['invoice_id'=>3,'service_id'=>3,'service_type'=>'email_service','builder_enabled'=>0],
        ];
    }
}
class MixedBillingDatabase extends Database
{
    public function __construct() {}
    public function query(string $sql): \PDOStatement { return new MixedBillingStatement(); }
}
class MixedBillingApplication extends HostingOnlyApplication
{
    public function db(): Database { return new MixedBillingDatabase(); }
    public function config(?string $key = null, mixed $default = null): mixed { return $default; }
}
