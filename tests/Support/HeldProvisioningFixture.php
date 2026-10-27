<?php
declare(strict_types=1);
// Owned synthetic fixture only. No external database, credentials, root operations
// or native listeners. MySQL dialect/engine metadata below are explicit fakes;
// real MariaDB behavior remains covered by separate integration acceptance.
require_once __DIR__.'/HostingRuntimeFixture.php';
require_once dirname(__DIR__,2).'/native/current-authority.php';
require_once dirname(__DIR__,2).'/native/current-fpm.php';
require_once dirname(__DIR__,2).'/native/conditional-acceptance.php';
require_once dirname(__DIR__,2).'/native/current-admission.php';
require_once dirname(__DIR__,2).'/native/sql-bridge.php';

final class HeldFixtureStatement extends PDOStatement
{
    protected function __construct() {}
    public function execute(?array $params=null): bool
    {
        if ($params!==null) {
            foreach ($params as $key=>$value) {
                $this->bindValue(is_int($key)?$key+1:':'.$key,$value,is_int($value)?PDO::PARAM_INT:($value===null?PDO::PARAM_NULL:PDO::PARAM_STR));
            }
        }
        return parent::execute();
    }
}
final class HeldFixturePDO extends PDO
{
    public bool $syntheticMysql=false;
    public function __construct()
    {
        parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STATEMENT_CLASS=>[HeldFixtureStatement::class]]);
        $this->sqliteCreateFunction('JSON_EXTRACT',static function($raw,$path): string { $v=json_decode((string)$raw,true,16,JSON_THROW_ON_ERROR);return json_encode($v[substr((string)$path,2)]??null,JSON_THROW_ON_ERROR); },2);
        $this->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>json_decode((string)$v,true,16,JSON_THROW_ON_ERROR),1);
        $this->sqliteCreateFunction('OCTET_LENGTH',static fn($v)=>strlen((string)$v),1);
    }
    public function getAttribute(int $attribute): mixed { return $this->syntheticMysql && $attribute===PDO::ATTR_DRIVER_NAME?'mysql':parent::getAttribute($attribute); }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        $query=preg_replace('/ (?:FOR UPDATE|LOCK IN SHARE MODE)\z/','',$query)??throw new RuntimeException('fixture_sql');
        if (str_contains($query,'ON DUPLICATE KEY UPDATE') && str_contains($query,'INSERT INTO hosting_admission_acceptance')) {
            $columns=['customer_id','job_id','attempt_id','generation','target_fingerprint','hosts_sha256','intent_epoch'];
            $replacement=' ON CONFLICT(service_id) DO UPDATE SET '.implode(',',array_map(static fn($key)=>$key.'=excluded.'.$key,$columns));
            $query=preg_replace('/\s+ON DUPLICATE KEY UPDATE.+\z/s',$replacement,$query)??throw new RuntimeException('fixture_sql');
        }
        return parent::prepare($query,$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    {
        if (str_contains($query,'information_schema.TABLES')) { $query='SELECT 8'; }
        $query=preg_replace('/DATE_SUB\(NOW\(\), INTERVAL ([0-9]+) DAY\)/',"datetime('now','-$1 day')",$query)??throw new RuntimeException('fixture_sql');
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
    }
}
final class HeldFixtureDatabase extends App\Database\Database
{
    public function __construct(private readonly PDO $fixture) {}
    public function pdo(): PDO { return $this->fixture; }
}
final class HeldFixtureApp extends Tests\Support\HostingRuntimeApplication
{
    private HeldFixtureDatabase $heldDatabase;
    private App\Services\HostingRuntimeService $heldRuntime;
    public function __construct(public readonly string $owned,HeldFixturePDO $pdo,callable $transport)
    {
        $this->heldDatabase=new HeldFixtureDatabase($pdo);
        parent::__construct($owned.'/tenants');
        $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT DEFAULT 'active'; UPDATE plans SET builder_enabled=0; UPDATE services SET billing_status='paid';
            CREATE TABLE domains(id INTEGER PRIMARY KEY,domain_name TEXT,service_id INTEGER,customer_id INTEGER,status TEXT,is_primary INTEGER);
            INSERT INTO domains VALUES(1,'site.customer.invalid',1,1,'dns_ready',1);
            CREATE TABLE hosting_admission_fences(service_id INTEGER PRIMARY KEY,intent_epoch INTEGER,generation_floor INTEGER DEFAULT 0);
            INSERT INTO hosting_admission_fences(service_id,intent_epoch) VALUES(1,1),(2,1),(3,1);
            CREATE TABLE hosting_admission_acceptance(service_id INTEGER PRIMARY KEY,customer_id INTEGER,job_id INTEGER,attempt_id INTEGER,generation INTEGER,target_fingerprint TEXT,hosts_sha256 TEXT,intent_epoch INTEGER);
            CREATE TRIGGER fixture_services_epoch AFTER UPDATE OF status,customer_id,billing_status,parent_hold_service_id,suspension_reason ON services BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1 WHERE service_id=NEW.id; END;
            CREATE TRIGGER fixture_websites_epoch AFTER INSERT ON websites BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1 WHERE service_id=NEW.service_id; END;
            CREATE TRIGGER fixture_jobs_epoch AFTER INSERT ON jobs BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1; END;
            CREATE TRIGGER fixture_jobs_update_epoch AFTER UPDATE OF status ON jobs BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1; END;
            CREATE TRIGGER fixture_attempt_epoch AFTER UPDATE OF status ON job_attempts BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1; END;");
        $this->heldRuntime=new App\Services\HostingRuntimeService($this,new App\Hosting\HeldNativeHostingRuntime($transport,$owned.'/tenants'));
    }
    public function db(): App\Database\Database { return $this->heldDatabase; }
    public function hostingRuntime(): App\Services\HostingRuntimeService { return $this->heldRuntime; }
}
final class HeldFixtureTransport implements SiteCritter\Native\RootReadiness
{
    public ?Closure $atSql=null;
    public ?Closure $afterReply=null;
    public array $sqlErrors=[];
    public function __construct(private readonly PDO $pdo,private readonly string $owned) {}
    public function exchange(string $request): string
    {
        $process=proc_open(['python3',dirname(__DIR__).'/Fixtures/HeldProvisioningRoot.py',$this->owned],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($process)) { throw new RuntimeException('synthetic_child_unavailable'); }
        stream_set_timeout($pipes[1],15);stream_set_timeout($pipes[2],15);
        try {
            fwrite($pipes[0],$request);fflush($pipes[0]);
            for ($i=0;$i<500;$i++) {
                $line=fgets($pipes[1],8193);
                if (!is_string($line) || stream_get_meta_data($pipes[1])['timed_out']) { throw new RuntimeException('synthetic_protocol_timeout'); }
                $message=json_decode($line,true,16,JSON_THROW_ON_ERROR);
                if (!is_array($message)) { throw new RuntimeException('synthetic_protocol'); }
                if (!isset($message['fixture_sql'])) { if ($this->afterReply!==null) { ($this->afterReply)($message); }return $line; }
                try {
                    if ($this->atSql!==null) { ($this->atSql)($message['fixture_sql']); }
                    $value=(new SiteCritter\Native\NativeSqlBridge($this->pdo,'db','panel.control.invalid',4,$this))->dispatch($message['fixture_sql']);
                    $reply=['result'=>$value];
                } catch (Throwable $error) { $this->sqlErrors[]=$error->getMessage();$reply=['error'=>true]; }
                fwrite($pipes[0],json_encode($reply,JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
            }
            throw new RuntimeException('synthetic_protocol_limit');
        } finally {
            fclose($pipes[0]);fclose($pipes[1]);fclose($pipes[2]);
            if (proc_get_status($process)['running']) { proc_terminate($process); }
            proc_close($process);
        }
    }
    public function refresh(int $jobId,int $attemptId): array
    {
        $raw=$this->exchange(json_encode(['version'=>1,'operation'=>'refresh','job_id'=>$jobId,'attempt_id'=>$attemptId],JSON_THROW_ON_ERROR)."\n");
        $reply=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($reply) || ($reply['status']??null)!=='confirmed' || !is_array($reply['binding']??null)) { throw new RuntimeException('synthetic_refresh_unconfirmed'); }
        return $reply['binding'];
    }
}
function held_fixture(callable $test): void
{
    $root=sys_get_temp_dir().'/sitecritter-held-php-'.bin2hex(random_bytes(8));mkdir($root,0700);mkdir($root.'/tenants',0700);
    try {
        $pdo=new HeldFixturePDO();$transport=new HeldFixtureTransport($pdo,$root);$app=new HeldFixtureApp($root,$pdo,$transport->exchange(...));
        $test($app,$pdo,$transport,$root);
    } finally {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if ($entry->isDir()&&!$entry->isLink()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}
