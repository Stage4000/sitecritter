<?php
declare(strict_types=1);
namespace Tests\Support;
use App\Application;
use App\Database\Database;
use App\Services\AuditService;
use App\Services\JobQueue;
use App\Services\NotificationService;
use App\Services\ServiceQueryService;
use App\Services\BuilderService;

class BackupSnapshotApplication extends Application
{
    private Database $database;
    public FakeQueue $jobs;
    public BackupSnapshotBuilder $output;
    private FakeServiceQueryService $query;
    /** @param array<int, array{website_id: int, customer_id: int, origin: string}> $releaseBindings */
    public function __construct(string $root, array $releaseBindings = [])
    {
        parent::__construct([
            'paths' => ['sites' => $root, 'backups' => $root . '/backups'],
            'backup' => ['offsite_enabled' => false],
            'builder' => ['release_bindings' => $releaseBindings],
        ]);
        $this->database=new Database(['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]]);
        $this->database->pdo()->sqliteCreateFunction('NOW',static fn()=>date('Y-m-d H:i:s'));
        $this->database->pdo()->exec('CREATE TABLE backups (id INTEGER PRIMARY KEY,service_id INTEGER,status TEXT,storage_path TEXT,content_summary_json TEXT,size_bytes INTEGER,completed_at TEXT,last_error TEXT);
            CREATE TABLE backup_restores (id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,status TEXT,notes TEXT,requested_by_user_id INTEGER,created_at TEXT,started_at TEXT,completed_at TEXT,last_error TEXT,execution_claim TEXT);
            CREATE TABLE service_events (service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            CREATE TABLE notifications (id INTEGER PRIMARY KEY);
            CREATE TABLE users (id INTEGER PRIMARY KEY);
            CREATE TABLE audit_logs (id INTEGER PRIMARY KEY);
            CREATE TABLE jobs (id INTEGER PRIMARY KEY);
            CREATE TABLE website_pages (id INTEGER PRIMARY KEY,website_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,is_published INTEGER,current_revision_id INTEGER,published_revision_id INTEGER,created_at TEXT,updated_at TEXT);
            CREATE TABLE website_page_revisions (id INTEGER PRIMARY KEY,page_id INTEGER,revision_number INTEGER,content_json TEXT,created_at TEXT);
            CREATE TABLE customers (id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE services (id INTEGER PRIMARY KEY,customer_id INTEGER);
            CREATE TABLE websites (id INTEGER PRIMARY KEY,service_id INTEGER,name TEXT,site_path TEXT,publish_status TEXT NOT NULL DEFAULT \'draft\',theme_json TEXT,published_at TEXT,created_at TEXT,updated_at TEXT,builder_enrolled INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE website_redirect_drafts (website_id INTEGER PRIMARY KEY, selected_release_id TEXT);
            CREATE TABLE website_builder_releases (website_id INTEGER, id TEXT);
            INSERT INTO customers VALUES (1,"Fixture"); INSERT INTO services VALUES (1,1)');
        $insert=$this->database->pdo()->prepare('INSERT INTO websites (id,service_id,name,site_path) VALUES (1,1,"Fixture",:path)');
        $insert->execute(['path'=>$root.'/service-1/public']);
        $this->query=new FakeServiceQueryService();
        $this->query->servicesById[1]=['id'=>1,'name'=>'Fixture','service_type'=>'website_hosting','customer_name'=>'Fixture',
            'website'=>['id'=>1,'name'=>'Fixture','site_path'=>$root.'/service-1/public','publish_status'=>'draft','theme_json'=>'{}']];
        $this->jobs=new FakeQueue();
        $this->output=new BackupSnapshotBuilder();
    }
    public function db(): Database { return $this->database; }
    public function services(): ServiceQueryService { return $this->query; }
    public function notifications(): NotificationService { return new FakeNotificationService(); }
    public function audit(): AuditService { return new FakeAuditService(); }
    public function queue(): JobQueue { return $this->jobs; }
    public function builder(): BuilderService { return $this->output; }
}
class BackupSnapshotBuilder extends FakeBuilderService
{
    public array $synced=[];
    public function syncPublishedOutputForService(int $serviceId):void { $this->synced[]=$serviceId; }
}
