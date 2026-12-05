<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Controllers\AdminController;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\CatalogService;
use App\Services\TemplateService;
use PDO;

/** Production controllers/views and real create transactions on disposable SQLite; edit storage is explicitly simulated. */
final class AdminCatalogFixture
{
    public readonly Application $app;
    public readonly PDO $pdo;
    public readonly AuthService $identity;
    private mixed $priorSession;
    private mixed $priorUri;

    public function __construct()
    {
        $this->priorSession = $_SESSION ?? null;
        $this->priorUri = $_SERVER['REQUEST_URI'] ?? null;
        $_SESSION = ['_csrf_token'=>'catalog-fixture-token'];
        $database = new \App\Database\Database(['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]);
        $this->pdo = $database->pdo();
        $now = static fn (): string => '2026-12-03 12:00:00';
        if ($this->pdo instanceof \Pdo\Sqlite) {
            $this->pdo->createFunction('NOW', $now);
        } else {
            $this->pdo->sqliteCreateFunction('NOW', $now);
        }
        $this->pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
            CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER);
            CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY);
            CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT,description TEXT,service_type TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
            CREATE TABLE plans(id INTEGER PRIMARY KEY,product_id INTEGER,name TEXT,price_monthly TEXT,currency TEXT,storage_gb INTEGER,email_accounts INTEGER,builder_enabled INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT,billing_model TEXT,billing_unit_amount TEXT,free_website_signup INTEGER DEFAULT 0,raw_hosting_pilot INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE templates(id INTEGER PRIMARY KEY,name TEXT,category TEXT,description TEXT,theme_json TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
            CREATE TABLE template_pages(id INTEGER PRIMARY KEY,template_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,sort_order INTEGER,content_json TEXT,created_at TEXT,updated_at TEXT);
            CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            INSERT INTO users VALUES(1,'Synthetic owner',1),(2,'Synthetic customer',1),(3,'Other admin',1);
            INSERT INTO roles VALUES(1,'admin'),(2,'customer');
            INSERT INTO user_roles VALUES(1,1),(2,2),(3,1);
            INSERT INTO platform_owner VALUES(1,1)");
        $this->identity = new class($this->pdo) extends AuthService {
            public ?int $actorId = 1;
            public mixed $onRefresh = null;
            public function __construct(private readonly PDO $pdo) {}
            public function user(): ?array {
                if ($this->actorId === null) return null;
                $q=$this->pdo->prepare('SELECT id,name,is_active FROM users WHERE id=?');$q->execute([$this->actorId]);$u=$q->fetch();
                if (!is_array($u) || !$u['is_active']) return null;
                $r=$this->pdo->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?');$r->execute([$u['id']]);
                return $u+['customer_id'=>null,'roles'=>$r->fetchAll(PDO::FETCH_COLUMN)];
            }
            public function refreshUser(): ?array { if ($this->onRefresh !== null) { ($this->onRefresh)(); } return $this->user(); }
        };
        $db = new class($this->pdo) extends Database {
            public function __construct(private readonly PDO $fixture) {}
            public function pdo(): PDO { return $this->fixture; }
        };
        $this->app = new class($db, $this->identity) extends Application {
            public string $fault = '';
            public int $createCalls = 0;
            public int $editCalls = 0;
            public function __construct(private readonly Database $fixtureDb, private readonly AuthService $identity) {
                parent::__construct(['name'=>'Synthetic catalog','url'=>'https://admin-catalog.example.test','paths'=>['views'=>dirname(__DIR__,2).'/views']]);
            }
            public function db(): Database { return $this->fixtureDb; }
            public function auth(): AuthService { return $this->identity; }
            public function catalog(): CatalogService {
                return new class($this) extends CatalogService {
                    public function __construct(private readonly Application $fixture) { parent::__construct($fixture); }
                    public function createProductWithPlan(array $input, ?int $actorUserId): void {
                        ++$this->fixture->createCalls;
                        if ($this->fixture->fault==='unknown') throw new \PDOException('PRIVATE storage failure and credential must not be shown');
                        parent::createProductWithPlan($input,$actorUserId);
                    }
                    public function updateProductPlan(int $planId, array $input, int $actorId): bool {
                        ++$this->fixture->editCalls;
                        if ($this->fixture->fault==='stale') throw new \RuntimeException('This plan changed or is no longer available. Reload before editing.');
                        if ($this->fixture->fault==='unknown') throw new \PDOException('PRIVATE edit failure');
                        // Production MySQL transaction/edit behavior is covered separately by native SQL acceptance.
                        \App\Services\UsdAmount::decimal($input['price'] ?? null);
                        throw new \RuntimeException('Product editing requires transactional catalog storage.');
                    }
                };
            }
            public function templates(): TemplateService {
                return new class($this) extends TemplateService {
                    public function __construct(private readonly Application $fixture) { parent::__construct($fixture); }
                    public function createTemplate(array $input, ?int $actorUserId): int {
                        if ($this->fixture->fault==='unknown') throw new \PDOException('PRIVATE template failure');
                        return parent::createTemplate($input,$actorUserId);
                    }
                };
            }
        };
        $this->app->router()->get('/admin/products',[AdminController::class,'products']);
        $this->app->router()->post('/admin/products',[AdminController::class,'storeProduct']);
        $this->app->router()->post('/admin/products/{id}/edit',[AdminController::class,'updateProduct']);
        $this->app->router()->get('/admin/templates',[AdminController::class,'templates']);
        $this->app->router()->post('/admin/templates',[AdminController::class,'storeTemplate']);
        $this->app->catalog()->createProductWithPlan(self::product()+['service_type'=>'website_hosting','price_monthly'=>'19.00'],1);
        $this->app->templates()->createTemplate(self::template(),1);
        $this->app->createCalls = 0;
    }

    public static function product(): array { return ['_csrf'=>'catalog-fixture-token','service_type'=>'website_hosting','product_name'=>'Saved hosting','plan_name'=>'Starter','description'=>'Existing offer','price_monthly'=>'19.00','storage_gb'=>'10','email_accounts'=>'1','builder_enabled'=>'1']; }
    public static function template(): array { return ['_csrf'=>'catalog-fixture-token','name'=>'Saved template','category'=>'Business','description'=>'Existing starter','accent_color'=>'#0d6efd','is_active'=>'1','template_pages_json'=>'[{"title":"Home","slug":"/","is_homepage":true,"content":{"version":1,"sections":[]}}]']; }
    public function state(): array {
        $result=[];foreach (['products','plans','templates','template_pages','audit_logs'] as $table) $result[$table]=$this->pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();return $result;
    }
    public function send(string $method,string $url,array $input=[]): array {
        $path=(string)parse_url($url,PHP_URL_PATH);parse_str((string)parse_url($url,PHP_URL_QUERY),$query);$_SERVER['REQUEST_URI']=$url;
        $response=$this->app->router()->dispatch(new Request($method,$path,$query,$input,'',[]),$this->app);
        $field=static fn(string $name):mixed=>(new \ReflectionProperty(Response::class,$name))->getValue($response);
        return ['status'=>$field('status'),'body'=>$field('body'),'headers'=>$field('headers'),'state'=>$this->state()];
    }
    public function close(): void { if($this->priorSession===null)unset($_SESSION);else $_SESSION=$this->priorSession; if($this->priorUri===null)unset($_SERVER['REQUEST_URI']);else $_SERVER['REQUEST_URI']=$this->priorUri; }
}
