<?php
declare(strict_types=1);
namespace Tests\Support;

use App\Application;
use App\Controllers\SiteConnectionController;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\SiteConnectionObserver;
use App\Services\SiteConnectionObservation;
use App\Services\SiteConnectionService;
use Closure;
use DateTimeImmutable;
use PDO;
use RuntimeException;

trait SiteConnectionTransactionFaults
{
    public ?string $commitFault=null;
    public ?int $commitFaultAt=null;
    public int $commitCalls=0;
    public bool $beginFault=false;
    public bool $rollbackFault=false;
    public function beginTransaction():bool {return $this->beginFault?false:parent::beginTransaction();}
    public function commit():bool
    {
        ++$this->commitCalls;
        $fault=($this->commitFaultAt===null || $this->commitFaultAt===$this->commitCalls)?$this->commitFault:null;
        if($fault!==null) {$this->commitFault=null;}
        if($fault==='before') {return false;}
        $result=parent::commit();
        if($fault==='after') {throw new RuntimeException('Synthetic unconfirmed SQL outcome.');}
        return $result;
    }
    public function rollBack():bool {return $this->rollbackFault?false:parent::rollBack();}
}
if(class_exists(\Pdo\Sqlite::class)) {
    final class SiteConnectionPdo extends \Pdo\Sqlite {use SiteConnectionTransactionFaults;}
} else {
    final class SiteConnectionPdo extends PDO {use SiteConnectionTransactionFaults;}
}
final class SiteConnectionNativePdo extends PDO {use SiteConnectionTransactionFaults;}

final class SiteConnectionFixtureObserver implements SiteConnectionObserver
{
    public int $calls=0;
    public ?Closure $callback=null;
    public bool $throw=false;
    public array $result=['dns'=>['state'=>'passed','reason'=>'public_addresses'],'tls'=>['state'=>'passed','reason'=>'verified'],
        'content'=>['state'=>'passed','reason'=>'matched'],'addressCount'=>1,'httpStatus'=>200];
    public function observe(string $hostname,string $challengeId,string $expectedBytes):array
    {
        ++$this->calls;
        if($this->callback!==null) {($this->callback)($hostname,$challengeId,$expectedBytes);}
        if($this->throw) {throw new RuntimeException('SYNTHETIC_PRIVATE_TRANSPORT_MESSAGE');}
        return $this->result;
    }
    public function mode(string $mode):void
    {
        $this->throw=false;
        $this->result=match($mode) {
            'passed'=>['dns'=>['state'=>'passed','reason'=>'public_addresses'],'tls'=>['state'=>'passed','reason'=>'verified'],'content'=>['state'=>'passed','reason'=>'matched'],'addressCount'=>1,'httpStatus'=>200],
            'mismatch'=>['dns'=>['state'=>'passed','reason'=>'public_addresses'],'tls'=>['state'=>'passed','reason'=>'verified'],'content'=>['state'=>'failed','reason'=>'challenge_mismatch'],'addressCount'=>1,'httpStatus'=>200],
            'unavailable'=>SiteConnectionObservation::unavailable(),
            default=>throw new RuntimeException('Unexpected synthetic observation mode.'),
        };
    }
}

/** Disposable real application/SQL/session. No external transport or environment config is loaded. */
final class SiteConnectionFixture
{
    public readonly Application $app;
    public readonly PDO $pdo;
    public SiteConnectionObserver $observer;
    public DateTimeImmutable $now;
    public ?int $actor=1;
    public ?\App\Services\WebmailReader $webmailReader = null;
    private readonly bool $hadSession;
    private readonly mixed $priorSession;
    private readonly bool $hadUri;
    private readonly mixed $priorUri;

    /** @param array<string,mixed> $config */
    public function __construct(?PDO $pdo=null,bool $createSchema=true,array $config=[])
    {
        $this->hadSession=array_key_exists('_SESSION',$GLOBALS);$this->priorSession=$GLOBALS['_SESSION']??null;
        $this->hadUri=array_key_exists('REQUEST_URI',$_SERVER);$this->priorUri=$_SERVER['REQUEST_URI']??null;
        $_SESSION=['_csrf_token'=>'site-connection-fixture-token'];
        $this->now=new DateTimeImmutable('2030-04-10T10:00:00Z');
        $this->observer=new SiteConnectionFixtureObserver();
        $this->pdo=$pdo??new SiteConnectionPdo('sqlite::memory:','','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        if($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $now=fn():string=>$this->now->format('Y-m-d H:i:s');
            if($this->pdo instanceof \Pdo\Sqlite) {$this->pdo->createFunction('NOW',$now);} else {$this->pdo->sqliteCreateFunction('NOW',$now);}
        }
        $this->app=new class($this,$config) extends Application {
            private readonly Database $fixtureDatabase;
            private readonly AuthService $fixtureAuth;
            public function __construct(private readonly SiteConnectionFixture $fixture,array $config)
            {
                parent::__construct($config+['name'=>'SiteCritter','url'=>'https://panel.example.invalid','paths'=>['views'=>dirname(__DIR__,2).'/views']]);
                $this->fixtureDatabase=new class($fixture->pdo) extends Database {
                    public function __construct(private readonly PDO $connection) {parent::__construct([]);}
                    public function pdo():PDO {return $this->connection;}
                };
                $this->fixtureAuth=new class($this,$fixture) extends AuthService {
                    public function __construct(private readonly Application $fixtureApp,private readonly SiteConnectionFixture $fixture) {parent::__construct($fixtureApp);}
                    public function user():?array
                    {
                        if($this->fixture->actor===null) {return null;}
                        $q=$this->fixtureApp->db()->pdo()->prepare('SELECT id,customer_id,name,email,is_active FROM users WHERE id=? AND is_active=1');$q->execute([$this->fixture->actor]);$user=$q->fetch(PDO::FETCH_ASSOC);
                        if($user===false) {return null;}
                        $q=$this->fixtureApp->db()->pdo()->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=? ORDER BY r.name');$q->execute([$this->fixture->actor]);
                        return $user+['roles'=>$q->fetchAll(PDO::FETCH_COLUMN)];
                    }
                    public function refreshUser():?array {return $this->user();}
                    public function refreshRealUser():?array {return $this->user();}
                };
            }
            public function db():Database {return $this->fixtureDatabase;}
            public function auth():AuthService {return $this->fixtureAuth;}
            public function resolve(string $class):object
            {
                if ($class === \App\Controllers\WebmailController::class && $this->fixture->webmailReader !== null) {
                    return new \App\Controllers\WebmailController($this, $this->fixture->webmailReader);
                }
                if($class===SiteConnectionController::class) {return new SiteConnectionController($this,$this->fixture->service());}
                return parent::resolve($class);
            }
        };
        if($createSchema) {$this->schema();}
    }
    public function service():SiteConnectionService {return new SiteConnectionService($this->app,$this->observer,$this->now);}
    public function advance(int $seconds):void {$this->now=$this->now->modify(($seconds<0?'':'+').$seconds.' seconds');}
    public function dispatch(string $method,string $path,array $body=[],array $query=[],array $server=[]):array
    {
        static $router=null;$router??=(require dirname(__DIR__,2).'/bootstrap/app.php')->router();
        $_SERVER['REQUEST_URI']=$path.($query===[]?'':'?'.http_build_query($query));
        $response=$router->dispatch(new Request($method,$path,$query,$body,'',$server),$this->app);
        $field=static fn(string $name):mixed=>(new \ReflectionProperty(Response::class,$name))->getValue($response);
        return [$field('status'),$field('headers'),$field('body')];
    }
    public function rows(string $table):array
    {
        if(!in_array($table,['site_connection_heads','site_connection_operations','audit_logs','domains','services','certificates','jobs'],true)) {throw new RuntimeException('Unexpected connection fixture table.');}
        return $this->pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    public function workspace():array {return $this->service()->workspace(1,10,1);}
    public function prepare(?string $key=null):array
    {
        $w=$this->workspace();return $this->service()->prepare(1,10,1,$w['revision'],$w['targetBinding'],$key??bin2hex(random_bytes(16)));
    }
    public function check(?string $key=null):array
    {
        $w=$this->workspace();return $this->service()->check(1,10,1,$w['revision'],$w['targetBinding'],$w['challenge']['id'],$key??bin2hex(random_bytes(16)));
    }
    public function close():void
    {
        if($this->hadSession) {$_SESSION=$this->priorSession;} else {unset($GLOBALS['_SESSION']);}
        if($this->hadUri) {$_SERVER['REQUEST_URI']=$this->priorUri;} else {unset($_SERVER['REQUEST_URI']);}
    }
    private function schema():void
    {
        $this->pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT,email TEXT,is_active INTEGER);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
            CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT,status TEXT,service_type TEXT,parent_hold_service_id INTEGER NULL,suspension_reason TEXT NULL);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_name TEXT,is_primary INTEGER,status TEXT,dns_target TEXT);
            CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER,name TEXT);
            CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            CREATE TABLE certificates(id INTEGER PRIMARY KEY,service_id INTEGER,status TEXT);CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,payload_json TEXT);
            INSERT INTO customers VALUES(1,'Synthetic customer'),(2,'Foreign customer');
            INSERT INTO users VALUES(1,1,'Owner','owner@example.invalid',1),(2,2,'Foreign','foreign@example.invalid',1),(3,1,'Inactive','inactive@example.invalid',0),(4,1,'Admin','admin@example.invalid',1),(5,1,'Support','support@example.invalid',1);
            INSERT INTO roles VALUES(1,'customer'),(2,'admin'),(3,'support');INSERT INTO user_roles VALUES(1,1),(2,1),(3,1),(4,1),(4,2),(5,1),(5,3);
            INSERT INTO services VALUES(10,1,'Custom PHP site','active','website_hosting',NULL,NULL),(11,1,'Other custom site','active','website_hosting',NULL,NULL),(12,2,'Foreign site','active','website_hosting',NULL,NULL);
            INSERT INTO domains VALUES(30,1,10,'example.com',1,'pending_dns','PRIVATE_SAVED_DNS_TARGET'),(31,1,11,'example.org',1,'pending_dns','PRIVATE_OTHER_DNS_TARGET'),(32,2,12,'example.net',1,'pending_dns','PRIVATE_FOREIGN_TARGET');
            INSERT INTO certificates VALUES(1,10,'simulated');INSERT INTO jobs VALUES(1,'synthetic.existing','PRIVATE_EXISTING_JOB');");
        $sql=file_get_contents(dirname(__DIR__,2).'/migrations/085_site_connection_checks.sql');
        if(!is_string($sql)) {throw new RuntimeException('Connection fixture migration missing.');}
        $sql=preg_replace('/ CHARACTER SET ascii COLLATE ascii_bin/','',$sql);
        $sql=preg_replace('/\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;/',' );',$sql);
        $sql=preg_replace('/id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY/','id INTEGER PRIMARY KEY AUTOINCREMENT',$sql);
        $sql=preg_replace('/UNIQUE KEY [a-z_]+ \(/','UNIQUE (',$sql);
        $sql=preg_replace('/^    KEY [^\n]+\n/m','',$sql);
        if(!is_string($sql)) {throw new RuntimeException('Connection fixture migration conversion failed.');}
        $this->pdo->exec($sql);
    }
}
