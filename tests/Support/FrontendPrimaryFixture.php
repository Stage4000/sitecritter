<?php
declare(strict_types=1);
// In-memory synthetic database only. No server, filesystem, secrets or native entry.
final class FrontendInventoryFixtureStatement extends PDOStatement
{
    protected function __construct() {}
    public function execute(?array $params=null): bool
    {
        // MySQL coerces :read_domains=1; SQLite does not coerce PARAM_STR '1'.
        // Bind fixture integer values explicitly without adapting production SQL.
        if ($params!==null) {
            foreach ($params as $key=>$value) {
                $name=is_int($key)?$key+1:':'.$key;
                $type=is_int($value)?PDO::PARAM_INT:($value===null?PDO::PARAM_NULL:PDO::PARAM_STR);
                if (!$this->bindValue($name,$value,$type)) { throw new RuntimeException('synthetic_binding'); }
            }
        }
        return parent::execute();
    }
}
class FrontendInventoryFixturePDO extends PDO
{
    public ?Closure $afterInventory=null;
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    {
        $result=$fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
        if (str_starts_with($query,'SELECT domain_name,service_id,customer_id,status,is_primary FROM domains')) {
            $hook=$this->afterInventory;$this->afterInventory=null;
            if ($hook!==null) { $hook(); }
        }
        return $result;
    }
}
function frontend_primary_fixture(?FrontendInventoryFixturePDO $pdo=null): FrontendInventoryFixturePDO
{
    $pdo??=new FrontendInventoryFixturePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STATEMENT_CLASS=>[FrontendInventoryFixtureStatement::class]]);
    // Exercise the existing authority SQL body without copying its intent policy.
    // These scalar functions adapt its MySQL JSON spelling to a synthetic SQLite
    // fixture only; they are never production compatibility/transport functions.
    frontend_primary_functions($pdo);
    $pdo->exec("CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INTEGER,reserved_by TEXT);
        CREATE TABLE job_attempts(id INTEGER PRIMARY KEY,job_id INTEGER,status TEXT,attempt_number INTEGER,worker_name TEXT,payload_json TEXT);
        CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,billing_status TEXT,parent_hold_service_id INTEGER,suspension_reason TEXT);
        CREATE TABLE customers(id INTEGER PRIMARY KEY,status TEXT);
        CREATE TABLE websites(service_id INTEGER,site_path TEXT);
        CREATE TABLE domains(id INTEGER PRIMARY KEY,domain_name TEXT,service_id INTEGER,customer_id INTEGER,status TEXT,is_primary INTEGER);
        CREATE TABLE hosting_admission_fences(service_id INTEGER PRIMARY KEY,intent_epoch INTEGER);
        INSERT INTO customers VALUES(2,'active');
        INSERT INTO services VALUES(1,2,'website_hosting','queued','paid',NULL,NULL);
        INSERT INTO hosting_admission_fences VALUES(1,1);
        INSERT INTO domains VALUES(1,'site.customer.invalid',1,2,'dns_ready',1);
        CREATE TRIGGER domain_update_epoch AFTER UPDATE ON domains BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1; END;
        CREATE TRIGGER domain_insert_epoch AFTER INSERT ON domains BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1; END;
        CREATE TRIGGER domain_delete_epoch AFTER DELETE ON domains BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1; END;");
    $payload=json_encode(['service_id'=>1,'expected_customer_id'=>2],JSON_THROW_ON_ERROR);
    $q=$pdo->prepare("INSERT INTO jobs VALUES(10,'service.provision','running',:payload,1,'synthetic-worker')");$q->execute(['payload'=>$payload]);
    $q=$pdo->prepare("INSERT INTO job_attempts VALUES(20,10,'running',1,'synthetic-worker',:payload)");$q->execute(['payload'=>$payload]);
    return $pdo;
}

function frontend_primary_functions(PDO $pdo): void
{
    $pdo->sqliteCreateFunction('OCTET_LENGTH',static fn($v)=>strlen((string)$v),1);
    $pdo->sqliteCreateFunction('JSON_EXTRACT',static function($raw,$path): string { $value=json_decode((string)$raw,true,16,JSON_THROW_ON_ERROR);return json_encode($value[substr((string)$path,2)]??null,JSON_THROW_ON_ERROR); },2);
    $pdo->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>json_decode((string)$v,true,16,JSON_THROW_ON_ERROR),1);
}
