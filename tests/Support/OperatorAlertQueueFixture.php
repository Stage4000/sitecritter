<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\OperatorAlertQueueService;
use PDO;
use RuntimeException;

/** Real PDO transactions with explicit before/after-commit outcome faults. */
trait OperatorAlertQueueTransactionFaults
{
    public ?string $commitFault = null;
    public bool $beginFault = false;
    public bool $rollbackFault = false;
    public function beginTransaction(): bool { return $this->beginFault ? false : parent::beginTransaction(); }
    public function commit(): bool
    {
        $fault=$this->commitFault;$this->commitFault=null;
        if ($fault==='before') {return false;}
        $result=parent::commit();
        if ($fault==='after') {throw new RuntimeException('Synthetic unconfirmed commit outcome.');}
        return $result;
    }
    public function rollBack(): bool {return $this->rollbackFault ? false : parent::rollBack();}
}

if (class_exists(\Pdo\Sqlite::class)) {
    final class OperatorAlertQueuePdo extends \Pdo\Sqlite { use OperatorAlertQueueTransactionFaults; }
} else {
    final class OperatorAlertQueuePdo extends PDO { use OperatorAlertQueueTransactionFaults; }
}
final class OperatorAlertQueueNativePdo extends PDO { use OperatorAlertQueueTransactionFaults; }

/** Real application and storage; portable identity SQL adapts SQLite's GROUP_CONCAT syntax only. */
final class OperatorAlertQueueFixture
{
    public readonly Application $app;
    public readonly PDO $pdo;
    public ?int $actor=1;
    public int $identityRefreshes=0;
    private readonly bool $hadSession;
    private readonly mixed $priorSession;
    private readonly bool $hadUri;
    private readonly mixed $priorUri;

    public function __construct(?PDO $pdo=null,bool $createSchema=true,private readonly ?string $requestJournalRoot=null,
        string $appUrl='https://panel.example.invalid')
    {
        $this->hadSession=array_key_exists('_SESSION',$GLOBALS);$this->priorSession=$GLOBALS['_SESSION']??null;
        $this->hadUri=array_key_exists('REQUEST_URI',$_SERVER);$this->priorUri=$_SERVER['REQUEST_URI']??null;
        $_SESSION=['_csrf_token'=>'operator-alert-queue-fixture'];
        $this->pdo=$pdo??new OperatorAlertQueuePdo('sqlite::memory:','','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $functions=['NOW'=>static fn():string=>gmdate('Y-m-d H:i:s'),
                'SHA2'=>static fn(?string $value,int $bits):string=>$bits===256?hash('sha256',$value??''):throw new RuntimeException('Unexpected fixture digest.')];
            foreach ($functions as $name=>$function) {
                if ($this->pdo instanceof \Pdo\Sqlite) {$this->pdo->createFunction($name,$function);}
                else {$this->pdo->sqliteCreateFunction($name,$function);}
            }
        }
        $this->app=new class($this,$this->requestJournalRoot,$appUrl) extends Application {
            private readonly Database $fixtureDatabase;
            private readonly AuthService $fixtureAuth;
            public function __construct(private readonly OperatorAlertQueueFixture $fixture,?string $requestJournalRoot,string $appUrl)
            {
                parent::__construct(['name'=>'SiteCritter','url'=>$appUrl,'platform_failure_capture'=>$requestJournalRoot!==null,'paths'=>['views'=>dirname(__DIR__,2).'/views','root'=>$requestJournalRoot??'']]);
                $this->fixtureDatabase=new class($fixture->pdo) extends Database {
                    public function __construct(private readonly PDO $connection) {parent::__construct([]);}
                    public function pdo():PDO {return $this->connection;}
                };
                $this->fixtureAuth=new class($this,$fixture) extends AuthService {
                    public function __construct(private readonly Application $fixtureApp,private readonly OperatorAlertQueueFixture $fixture) {parent::__construct($fixtureApp);}
                    public function user():?array {
                        if ($this->fixture->actor===null) {return null;}
                        $q=$this->fixtureApp->db()->pdo()->prepare('SELECT id,customer_id,name,email,is_active FROM users WHERE id=? AND is_active=1');$q->execute([$this->fixture->actor]);$user=$q->fetch(PDO::FETCH_ASSOC);
                        if ($user===false) {return null;}
                        $q=$this->fixtureApp->db()->pdo()->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=? ORDER BY r.name');$q->execute([$this->fixture->actor]);
                        return $user+['roles'=>$q->fetchAll(PDO::FETCH_COLUMN)];
                    }
                    public function refreshUser():?array {++$this->fixture->identityRefreshes;return $this->user();}
                    public function refreshRealUser():?array {return $this->refreshUser();}
                };
            }
            public function db():Database {return $this->fixtureDatabase;}
            public function auth():AuthService {return $this->fixtureAuth;}
        };
        if ($createSchema) {$this->schema();$this->seed();}
    }
    /** @return array{root:string,file:string,reference:string} */
    public static function referenceFixture(): array
    {
        $root=sys_get_temp_dir().'/sc-alert-request-reference-'.bin2hex(random_bytes(8));
        mkdir($root,0700); mkdir($root.'/public',0700); mkdir($root.'/storage/platform-diagnostics',0700,true);
        $file=$root.'/storage/platform-diagnostics/requests.jsonl';
        file_put_contents($file,json_encode([
            'version'=>1,'reference'=>'1a2b3c4d5e6f101112131415','time'=>'2026-12-07T08:00:00Z',
            'source'=>'platform_request','category'=>'database',
        ],JSON_THROW_ON_ERROR)."\n");
        chmod($file,0600);
        return ['root'=>$root,'file'=>$file,'reference'=>'1a2b3c4d5e6f101112131415'];
    }
    public static function closeReferenceFixture(string $root,string $file): void
    {
        unlink($file);
        foreach (['/storage/platform-diagnostics','/storage','/public',''] as $path) {rmdir($root.$path);}
    }
    public function service():OperatorAlertQueueService {return new OperatorAlertQueueService($this->app);}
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
        if (!preg_match('/\A(?:operator_alerts|operator_alert_[a-z_]+|audit_logs)\z/D',$table)) {throw new RuntimeException('Unexpected alert fixture table.');}
        return $this->pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    public function close():void
    {
        if ($this->pdo->inTransaction()) {$this->pdo->rollBack();}
        if ($this->hadSession) {$GLOBALS['_SESSION']=$this->priorSession;}else{unset($GLOBALS['_SESSION']);}
        if ($this->hadUri) {$_SERVER['REQUEST_URI']=$this->priorUri;}else{unset($_SERVER['REQUEST_URI']);}
    }
    public function insertAlert(int $id,string $status='open',string $severity='error',string $source='job_queue',?int $job=10,?string $created=null):void
    {
        $q=$this->pdo->prepare('INSERT INTO operator_alerts(id,severity,status,source,title,message,job_id,context_json,created_at,acknowledged_at,acknowledged_by_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,$severity,$status,$source,'PRIVATE TITLE must not be projected','PRIVATE MESSAGE must not be projected',$job,
            json_encode(['job_id'=>$job,'attempt_id'=>20,'attempts'=>1,'max_attempts'=>5,'private'=>'PRIVATE_CONTEXT_SECRET'],JSON_THROW_ON_ERROR),
            $created??gmdate('Y-m-d H:i:s'),$status==='acknowledged'?'2026-11-01 00:00:00':null,$status==='acknowledged'?1:null]);
    }
    private function schema():void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT NOT NULL,email TEXT NOT NULL,is_active INTEGER NOT NULL);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT NOT NULL);
            CREATE TABLE user_roles(user_id INTEGER NOT NULL REFERENCES users(id),role_id INTEGER NOT NULL REFERENCES roles(id),PRIMARY KEY(user_id,role_id));
            CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER REFERENCES users(id),bound_at TEXT);
            CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY REFERENCES users(id),granted_at TEXT NOT NULL);
            CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT);
            CREATE TABLE operator_alerts(id INTEGER PRIMARY KEY,severity TEXT NOT NULL,status TEXT NOT NULL,source TEXT NOT NULL,title TEXT NOT NULL,message TEXT NOT NULL,job_id INTEGER,context_json TEXT NOT NULL,created_at TEXT NOT NULL,acknowledged_at TEXT,acknowledged_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL);
            CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,action TEXT NOT NULL,entity_type TEXT NOT NULL,entity_id INTEGER,context_json TEXT NOT NULL,created_at TEXT NOT NULL);
            SQL);
        $files=glob(dirname(__DIR__,2).'/migrations/083_*.sql')?:[];
        if (count($files)!==1) {throw new RuntimeException('Exactly one083 migration source is required.');}
        $sql=file_get_contents($files[0]);if (!is_string($sql)) {throw new RuntimeException('Alert migration could not be read.');}
        $sql=preg_replace('/UNIQUE KEY \w+ \(([^)]+)\)/','UNIQUE ($1)',$sql);
        $sql=preg_replace('/^\s*(?:KEY|INDEX)\s+[^\n]+,?\s*$/m','',$sql??'');
        $sql=preg_replace('/\s+CHARACTER SET\s+\w+\s+COLLATE\s+\w+/i','',$sql??'');
        $sql=preg_replace('/BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY/i','INTEGER PRIMARY KEY',$sql??'');
        $sql=preg_replace('/\) ENGINE=InnoDB[^;]*;/i',');',$sql??'');
        $sql=preg_replace('/,\s*\)/',')',$sql??'');
        $this->pdo->exec($sql??'');
    }
    private function seed():void
    {
        $this->pdo->exec(<<<'SQL'
            INSERT INTO users VALUES(1,NULL,'Synthetic owner','owner@example.invalid',1),(2,NULL,'Synthetic delegate','delegate@example.invalid',1),(3,NULL,'Ordinary admin','admin@example.invalid',1),(4,1,'Customer','customer@example.invalid',1),(5,NULL,'Inactive delegate','inactive@example.invalid',0),(6,NULL,'Support role','support@example.invalid',1);
            INSERT INTO roles VALUES(1,'admin'),(2,'customer'),(3,'support_agent');
            INSERT INTO user_roles VALUES(1,1),(2,1),(3,1),(4,2),(5,1),(6,3);
            INSERT INTO platform_owner VALUES(1,1,'2026-12-03 00:00:00');
            INSERT INTO platform_super_admin_grants VALUES(2,'2026-12-03 00:00:00'),(5,'2026-12-03 00:00:00');
            INSERT INTO jobs VALUES(10,'service.provision','failed','{"private":"PRIVATE_JOB_PAYLOAD"}');
            SQL);
        $this->insertAlert(100);$this->insertAlert(101,'open','critical','unknown PRIVATE_SOURCE',null);
        $this->insertAlert(102,'acknowledged','warning','job_queue',999,'2026-10-31 00:00:00');
        $this->insertAlert(103,'open','info');
        $this->pdo->exec("UPDATE operator_alerts SET title='Job #10 failed permanently',message='A database operation failed while processing this job.',context_json='{\"job_id\":10,\"attempt_id\":20,\"attempts\":1,\"max_attempts\":5}' WHERE id=100;
            UPDATE operator_alerts SET context_json='{\"job_id\":\"10secret\",\"attempt_id\":true,\"attempts\":-1,\"max_attempts\":[],\"private\":\"PRIVATE_CONTEXT_SECRET\"}' WHERE id=103");
    }
}
