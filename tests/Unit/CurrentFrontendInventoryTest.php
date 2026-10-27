<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/native/current-fpm.php';
require_once dirname(__DIR__,2).'/native/current-frontend-inventory.php';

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
final class FrontendInventoryFixturePDO extends PDO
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
$fixture=static function(): FrontendInventoryFixturePDO {
    $pdo=new FrontendInventoryFixturePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STATEMENT_CLASS=>[FrontendInventoryFixtureStatement::class]]);
    // Exercise the existing authority SQL body without copying its intent policy.
    // These scalar functions adapt its MySQL JSON spelling to a synthetic SQLite
    // fixture only; they are never production compatibility/transport functions.
    $pdo->sqliteCreateFunction('OCTET_LENGTH',static fn($v)=>strlen((string)$v),1);
    $pdo->sqliteCreateFunction('JSON_EXTRACT',static function($raw,$path): string { $value=json_decode((string)$raw,true,16,JSON_THROW_ON_ERROR);return json_encode($value[substr((string)$path,2)]??null,JSON_THROW_ON_ERROR); },2);
    $pdo->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>json_decode((string)$v,true,16,JSON_THROW_ON_ERROR),1);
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
};

return [
    'Frontend inventory rechecks mutable transaction state after fetching rows' => static function() use($fixture): void {
        $pdo=$fixture();
        $pdo->afterInventory=static function() use($pdo): void { $pdo->beginTransaction(); };
        try {
            test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class,'frontend_inventory_limit');
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
        }
    },
    'Frontend inventory brackets global rows with existing exact-pair authority on the same synthetic PDO' => static function() use($fixture): void {
        $pdo=$fixture();$reader=new SiteCritter\Native\CurrentFrontendInventory($pdo);
        $pdo->exec("INSERT INTO domains VALUES(2,'a.other.invalid',3,4,'pending_dns',0)");
        $value=$reader->read(10,20,'start');
        test_assert_same((new SiteCritter\Native\CurrentFpmAuthority($pdo))->current(10,20,'start'),$value['authority']);
        test_assert_same(['a.other.invalid','site.customer.invalid'],array_column($value['inventory'],'domain_name'));
        test_assert_same(3,$value['inventory'][0]['service_id']);test_assert_same(0,$value['inventory'][0]['is_primary']);
        test_assert_same(false,$pdo->inTransaction());
    },
    'Frontend inventory rejects changed epochs including foreign-domain ABA on its own PDO' => static function() use($fixture): void {
        $pdo=$fixture();$pdo->exec("INSERT INTO domains VALUES(2,'a.other.invalid',3,4,'dns_ready',1)");
        $pdo->afterInventory=static function() use($pdo): void {
            $pdo->exec("UPDATE domains SET domain_name='b.other.invalid' WHERE id=2; UPDATE domains SET domain_name='a.other.invalid' WHERE id=2");
        };
        test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class,'epoch_changed');
    },
    'Frontend inventory refuses ambient snapshots wrong identities stale attempts and completed authority' => static function() use($fixture): void {
        $pdo=$fixture();$reader=new SiteCritter\Native\CurrentFrontendInventory($pdo);
        foreach ([[true,20,'start'],['10',20,'start'],[10,20.0,'start'],[0,20,'start'],[10,21,'start'],[10,20,'refresh'],[10,20,'admit']] as [$job,$attempt,$op]) {
            test_assert_throws(static fn()=>$reader->read($job,$attempt,$op),RuntimeException::class);
        }
        $pdo->beginTransaction();test_assert_throws(static fn()=>$reader->read(10,20,'start'),RuntimeException::class);$pdo->rollBack();
        $pdo->exec("UPDATE jobs SET status='completed'; UPDATE job_attempts SET status='completed'; UPDATE services SET status='active'");
        test_assert_throws(static fn()=>$reader->read(10,20,'start'),RuntimeException::class);
    },
    'Frontend inventory stop preserves empty current host set without claiming historical ownership' => static function() use($fixture): void {
        $pdo=$fixture();$pdo->exec("UPDATE jobs SET type='service.suspend'; UPDATE services SET status='suspending',billing_status='overdue'; UPDATE customers SET status='suspended'; DELETE FROM domains");
        $value=(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'stop');
        test_assert_same([],$value['inventory']);test_assert_same(hash('sha256','[]'),$value['authority']['hosts_sha256']);
    },
    'Frontend inventory refuses duplicate noncanonical foreign rows and bounded overflow' => static function() use($fixture): void {
        foreach (["INSERT INTO domains VALUES(2,'SITE.other.invalid',3,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.customer.invalid',3,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.other.invalid',0,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.other.invalid',3,4,'dns_ready',2)",
            "INSERT INTO domains VALUES(2,'site.other.invalid',3,4,'".str_repeat('x',65)."',1)"] as $sql) {
            $pdo=$fixture();$pdo->exec($sql);test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class);
        }
        $pdo=$fixture();$q=$pdo->prepare("INSERT INTO domains VALUES(:id,:name,3,4,'dns_ready',0)");
        for ($i=2;$i<=10001;$i++) { $q->execute(['id'=>$i,'name'=>'h'.$i.'.other.invalid']); }
        test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class,'limit');
    },
];
