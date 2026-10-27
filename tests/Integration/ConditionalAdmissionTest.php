<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/native/current-fpm.php';
require dirname(__DIR__, 2) . '/native/current-admission.php';
require dirname(__DIR__, 2) . '/native/conditional-acceptance.php';
require dirname(__DIR__, 2) . '/native/current-authority.php';
require dirname(__DIR__, 2) . '/native/sql-bridge.php';

// This exercises the read-only PDO class, never its root entry or real credentials.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), $options);
$database = 'sitecritter_conditional_test_' . bin2hex(random_bytes(8)); $server->exec('CREATE DATABASE `' . $database . '`');

final class FixtureRoot implements SiteCritter\Native\RootReadiness
{
    public ?Closure $after=null;
    /** @var array<string,int|string>|null */ public ?array $cached=null;
    /** @var array<string,int|string>|null */ public ?array $last=null;
    public function __construct(private readonly PDO $pdo,public readonly string $directory) {}
    /** @return array<string,int|string> */
    public function invoke(int $job,int $attempt,string $operation): array
    {
        $snapshot=(new SiteCritter\Native\CurrentFpmAuthority($this->pdo))->current($job,$attempt,$operation);
        $process=proc_open(['python3',dirname(__DIR__).'/Fixtures/FpmAcceptanceRoot.py',$this->directory,$operation],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($process));fwrite($pipes[0],json_encode($snapshot,JSON_THROW_ON_ERROR));fclose($pipes[0]);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        test_assert_same(0,proc_close($process),'Owned fake lifecycle fixture failed: '.$err);
        $value=json_decode($out,true,16,JSON_THROW_ON_ERROR);test_assert_true(is_array($value));return $value;
    }
    public function refresh(int $jobId,int $attemptId): array
    {
        $binding=$this->cached??$this->invoke($jobId,$attemptId,'refresh');$this->last=$binding;
        if ($this->after!==null) { ($this->after)(); }return $binding;
    }
}
final class CommitFixturePDO extends PDO
{
    public ?Closure $atCommit=null;
    public bool $uncertain=false;
    public function commit(): bool
    {
        if ($this->atCommit!==null) { ($this->atCommit)(); }
        $result=parent::commit();
        if ($this->uncertain) { $this->uncertain=false;throw new RuntimeException('synthetic_uncertain_commit'); }return $result;
    }
}
function remove_owned_fixture(string $path): void
{
    foreach (new DirectoryIterator($path) as $entry) {
        if ($entry->isDot()) { continue; }$child=$entry->getPathname();
        if ($entry->isDir()&&!$entry->isLink()) { remove_owned_fixture($child); } else { unlink($child); }
    }rmdir($path);
}
$owned=sys_get_temp_dir().'/sitecritter-conditional-owned-'.bin2hex(random_bytes(8));mkdir($owned,0700);
try {
    $pdo = new PDO($dsn . ';dbname=' . $database, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), $options);
    foreach (glob(dirname(__DIR__,2) . '/migrations/*.sql') ?: [] as $migration) { $pdo->exec((string) file_get_contents($migration)); }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at) VALUES(1,'Synthetic one','one@example.invalid','active',NOW(),NOW()),(2,'Synthetic two','two@example.invalid','active',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Synthetic plan',19.99,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(1,1,1,'Synthetic hosting','website_hosting','queued','paid',NOW(),NOW()),(2,2,1,'Other hosting','website_hosting','queued','paid',NOW(),NOW())");
    $payload = json_encode(['service_id' => 1, 'expected_customer_id' => 1], JSON_THROW_ON_ERROR);
    $job = $pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,attempts,reserved_by,available_at,created_at,updated_at) VALUES(10,'service.provision','running',:payload,1,'synthetic-worker',NOW(),NOW(),NOW())");
    $job->execute(['payload' => $payload]);
    $attempt = $pdo->prepare("INSERT INTO job_attempts(id,job_id,attempt_number,status,worker_name,payload_json,started_at) VALUES(20,10,1,'running','synthetic-worker',:payload,NOW())");
    $attempt->execute(['payload' => $payload]);
    $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(1,1,1,'site.customer-1.invalid',1,'dns_ready',NOW(),NOW())");
    $pdo->exec("INSERT INTO websites(service_id,name,site_path,created_at,updated_at) VALUES(1,'Synthetic','/var/lib/sitecritter/tenants/service-1/public',NOW(),NOW())");
    $root=new FixtureRoot($pdo,$owned);$root->invoke(10,20,'start');
    $pdo->exec("UPDATE services SET status='active' WHERE id=1; UPDATE jobs SET status='completed',reserved_by=NULL WHERE id=10; UPDATE job_attempts SET status='completed' WHERE id=20");
    $publisher=new SiteCritter\Native\ConditionalAdmissionAcceptance($pdo,$root,true);
    $admission=new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid');
    $request=['version'=>1,'operation'=>'admit','service_id'=>1,'customer_id'=>1,'host'=>'site.customer-1.invalid'];
    test_assert_throws(static fn()=>$admission->current($request),Throwable::class);
    test_assert_throws(static fn()=>(new SiteCritter\Native\ConditionalAdmissionAcceptance($pdo,$root))->publish(10,20),Throwable::class);
    $first=$publisher->publish(10,20);$allowed=$admission->current($request);foreach ($first as $key=>$value) { test_assert_same($value,$allowed[$key]); }
    $root->cached=$first;test_assert_same($first,$publisher->publish(10,20));$root->cached=null;
    $next=$publisher->publish(10,20);test_assert_true($next['generation']>$first['generation']);
    echo "[PASS] Disabled default; actual owned lifecycle readiness conditionally accepts exact completed SQL intent and idempotent binding\n";
    $dbBridge=new SiteCritter\Native\NativeSqlBridge($pdo,'db','panel.control.invalid',4,$root);
    $readBridge=new SiteCritter\Native\NativeSqlBridge($pdo,'admission','panel.control.invalid',4,$root);
    test_assert_same([['job_id'=>10,'attempt_id'=>20]],$dbBridge->dispatch(['version'=>1,'operation'=>'candidates']));
    $bridgeBinding=$dbBridge->dispatch(['version'=>1,'operation'=>'publish','job_id'=>10,'attempt_id'=>20]);
    $bridgeAllowed=$readBridge->dispatch($request);foreach ($bridgeBinding as $key=>$value) { test_assert_same($value,$bridgeAllowed[$key]); }
    foreach (['candidates','publish','refresh','prepare','stop'] as $operation) { test_assert_throws(static fn()=>$readBridge->dispatch(['version'=>1,'operation'=>$operation,'job_id'=>10,'attempt_id'=>20]),Throwable::class); }
    foreach ([['version'=>1,'operation'=>'candidates','path'=>'/etc/passwd'],['version'=>1,'operation'=>'publish','job_id'=>true,'attempt_id'=>20],['version'=>1,'operation'=>'start','job_id'=>10,'attempt_id'=>20]] as $badRequest) { test_assert_throws(static fn()=>$dbBridge->dispatch($badRequest),Throwable::class); }
    echo "[PASS] Real primary SQL dispatcher connects bounded monitor publication and admission while enforcing read/write role operations\n";
    $pdo->exec("UPDATE services SET status='runtime_ready' WHERE id=1");
    test_assert_same([['job_id'=>10,'attempt_id'=>20]],$dbBridge->dispatch(['version'=>1,'operation'=>'candidates']));
    $heldBinding=$publisher->publish(10,20);test_assert_same(20,$heldBinding['attempt_id']);
    test_assert_throws(static fn()=>$admission->current($request),Throwable::class);
    $pdo->exec("UPDATE services SET status='active' WHERE id=1");$publisher->publish(10,20);$admission->current($request);
    echo "[PASS] Completed runtime-ready provision accepts the SQL/root handoff while public admission remains held; active positive control succeeds\n";
    $change=static function(string $sql) use($pdo,$publisher,$admission,$request,$root): void {
        $previous=$publisher->publish(10,20);$pdo->exec($sql);
        test_assert_throws(static fn()=>$admission->current($request),Throwable::class);
        $root->cached=$previous;test_assert_throws(static fn()=>$publisher->publish(10,20),Throwable::class);$root->cached=null;
    };
    foreach (["UPDATE services SET status='suspended' WHERE id=1; UPDATE services SET status='active' WHERE id=1",
        "UPDATE services SET customer_id=2 WHERE id=1; UPDATE services SET customer_id=1 WHERE id=1",
        "UPDATE customers SET status='suspended' WHERE id=1; UPDATE customers SET status='active' WHERE id=1",
        "UPDATE websites SET site_path='/wrong' WHERE service_id=1; UPDATE websites SET site_path='/var/lib/sitecritter/tenants/service-1/public' WHERE service_id=1",
        "UPDATE domains SET domain_name='other.customer-1.invalid' WHERE id=1; UPDATE domains SET domain_name='site.customer-1.invalid' WHERE id=1",
        "UPDATE jobs SET status='failed' WHERE id=10; UPDATE jobs SET status='completed' WHERE id=10",
        "UPDATE job_attempts SET status='failed' WHERE id=20; UPDATE job_attempts SET status='completed' WHERE id=20"] as $sql) { $change($sql); }
    $publisher->publish(10,20);$pdo->beginTransaction();$pdo->exec("UPDATE services SET status='suspended' WHERE id=1");$pdo->rollBack();$admission->current($request);
    echo "[PASS] Lifecycle ownership customer path domain job and attempt ABA invalidates atomically; rollback preserves acceptance\n";
    $app=new App\Application(['db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),'options'=>$options]]);
    $prior=$publisher->publish(10,20);$app->serviceLifecycle()->markSuspending(1,'manual');
    test_assert_throws(static fn()=>$admission->current($request),Throwable::class);
    $pdo->exec("UPDATE services SET status='active',suspension_reason=NULL WHERE id=1");$root->cached=$prior;
    test_assert_throws(static fn()=>$publisher->publish(10,20),Throwable::class);$root->cached=null;
    echo "[PASS] Existing application suspension path revokes acceptance without new runtime activation\n";
    $old=$publisher->publish(10,20);$root->after=static function() use($pdo): void { $pdo->exec("UPDATE services SET status='suspended' WHERE id=1; UPDATE services SET status='active' WHERE id=1"); };
    test_assert_throws(static fn()=>$publisher->publish(10,20),Throwable::class);$root->after=null;
    test_assert_throws(static fn()=>$admission->current($request),Throwable::class);$publisher->publish(10,20);
    // A domain attached to another service changes the global collision inventory.
    $change("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(2,2,'other.customer-2.invalid',1,'dns_ready',NOW(),NOW())");
    $publisher->publish(10,20);
    echo "[PASS] Revoke during root-to-SQL handoff rejects proof; other-tenant inventory changes cannot retain stale acceptance\n";
    foreach (['service_id'=>2,'customer_id'=>2,'intent_epoch'=>1,'job_id'=>11,'attempt_id'=>21,'target_fingerprint'=>str_repeat('f',64),'hosts_sha256'=>str_repeat('f',64),'generation'=>0] as $key=>$value) {
        $root->cached=array_replace($root->last,[$key=>$value]);test_assert_throws(static fn()=>$publisher->publish(10,20),Throwable::class);
    }$root->cached=null;
    $floor=(int)$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=1')->fetchColumn();
    $pdo->exec('DELETE FROM hosting_admission_acceptance WHERE service_id=1');$root->cached=$old;
    test_assert_throws(static fn()=>$publisher->publish(10,20),Throwable::class);$root->cached=null;
    test_assert_same($floor,(int)$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=1')->fetchColumn());
    echo "[PASS] Wrong tenant epoch attempt hashes and unsafe generation deny; acceptance deletion retains generation floor\n";
    $publisher->publish(10,20);
    $rowBefore=$pdo->query('SELECT * FROM hosting_admission_acceptance WHERE service_id=1')->fetch(PDO::FETCH_ASSOC);
    $floorBefore=$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=1')->fetchColumn();
    $pdo->exec("CREATE TRIGGER synthetic_acceptance_failure BEFORE UPDATE ON hosting_admission_fences FOR EACH ROW BEGIN IF NEW.generation_floor <> OLD.generation_floor THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic_floor_failure'; END IF; END");
    test_assert_throws(static fn()=>$publisher->publish(10,20),PDOException::class,'synthetic_floor_failure');
    test_assert_same($rowBefore,$pdo->query('SELECT * FROM hosting_admission_acceptance WHERE service_id=1')->fetch(PDO::FETCH_ASSOC));
    test_assert_same($floorBefore,$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=1')->fetchColumn());
    test_assert_same(false,$pdo->inTransaction());$pdo->exec('DROP TRIGGER synthetic_acceptance_failure');$publisher->publish(10,20);
    echo "[PASS] SQL failure after acceptance write rolls back both acceptance and generation floor; root effects are not rolled back\n";
    $second=new CommitFixturePDO($dsn.';dbname='.$database,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),$options);
    $second->exec('SET SESSION innodb_lock_wait_timeout=1');
    $secondRoot=new FixtureRoot($second,$owned);
    $secondPublisher=new SiteCritter\Native\ConditionalAdmissionAcceptance($second,$secondRoot,true);
    $pdo->beginTransaction();$pdo->query('SELECT * FROM hosting_admission_fences WHERE service_id=1 FOR UPDATE')->fetch();
    try { $secondPublisher->publish(10,20);throw new RuntimeException('Competing publication did not reach lock timeout'); } catch (PDOException $error) { test_assert_same(1205,$error->errorInfo[1]??null); }
    test_assert_same(false,$second->inTransaction());
    try { $second->exec("UPDATE services SET status='suspended' WHERE id=1");throw new RuntimeException('Mutation did not reach fence lock'); } catch (PDOException $error) { test_assert_same(1205,$error->errorInfo[1]??null); }
    test_assert_same('active',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());$pdo->rollBack();

    $confirmed=$secondPublisher->publish(10,20);$admission->current($request);
    $second->uncertain=true;test_assert_throws(static fn()=>$secondPublisher->publish(10,20),Throwable::class);test_assert_same(false,$second->inTransaction());
    $secondRoot->cached=$secondRoot->last;test_assert_same($secondRoot->last,$secondPublisher->publish(10,20));$secondRoot->cached=null;
    echo "[PASS] Real competing fence lock times out without partial SQL; fresh retry and exact uncertain-commit retry remain safe\n";
    $pdo->beginTransaction();test_assert_throws(static fn()=>$publisher->publish(10,20),Throwable::class);$pdo->rollBack();
    $secondRoot=null;$secondPublisher=null;$second=null;
    $floor=(int)$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=1')->fetchColumn();
    $epoch=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1')->fetchColumn();
    $pdo->exec('DELETE FROM services WHERE id=1');
    test_assert_same($floor,(int)$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=1')->fetchColumn());
    test_assert_true((int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1')->fetchColumn()>$epoch);
    $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(1,1,1,'Recreated','website_hosting','active','paid',NOW(),NOW())");
    test_assert_same($floor,(int)$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=1')->fetchColumn());
    test_assert_throws(static fn()=>$admission->current($request),Throwable::class);
    $beforeCascade=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1')->fetchColumn();
    $otherEpoch=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=2')->fetchColumn();
    $pdo->exec('UPDATE hosting_admission_fences SET generation_floor=999 WHERE service_id=2; DELETE FROM customers WHERE id=2');
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM services WHERE id=2')->fetchColumn());
    test_assert_true((int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1')->fetchColumn()>$beforeCascade);
    test_assert_true((int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=2')->fetchColumn()>$otherEpoch);
    test_assert_same(999,(int)$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id=2')->fetchColumn());
    echo "[PASS] Cascaded acceptance deletion and recreated service IDs cannot reset durable epoch or root-generation floors\n";
} finally {
    if (isset($pdo)&&$pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `'.$database.'`');remove_owned_fixture($owned);
}
