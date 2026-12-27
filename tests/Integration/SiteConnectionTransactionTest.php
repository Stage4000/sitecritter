<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Services\SiteConnectionAccessDenied;
use App\Services\SiteConnectionConflict;
use App\Services\SiteConnectionException;
use App\Services\SiteConnectionObservation;
use App\Services\SiteConnectionObserver;
use App\Services\SiteConnectionRateLimited;
use App\Services\SiteConnectionService;
use App\Services\SiteConnectionUnavailable;

require dirname(__DIR__) . '/bootstrap.php';

/** Faults alter only real PDO transaction outcomes, never service queries or storage semantics. */
final class ConnectionNativePdo extends PDO
{
    public bool $beginFault = false;
    public bool $rollbackFault = false;
    public int $commits = 0;
    public ?array $commitFault = null;
    public mixed $afterCommit = null;
    public function beginTransaction(): bool { return $this->beginFault ? false : parent::beginTransaction(); }
    public function commit(): bool
    {
        ++$this->commits;
        $fault = $this->commitFault !== null && $this->commitFault['at'] === $this->commits ? $this->commitFault['mode'] : null;
        if ($fault === 'before') { $this->commitFault = null; return false; }
        $result = parent::commit();
        if ($this->afterCommit !== null) { ($this->afterCommit)($this->commits); }
        if ($fault === 'after') { $this->commitFault = null; throw new RuntimeException('Synthetic unconfirmed native commit.'); }
        return $result;
    }
    public function rollBack(): bool { return $this->rollbackFault ? false : parent::rollBack(); }
}

final class ConnectionNativeObserver implements SiteConnectionObserver
{
    public int $calls = 0;
    public mixed $during = null;
    public ?array $result = null;
    public function __construct(private readonly PDO $pdo) {}
    public function observe(string $hostname, string $challengeId, string $expectedBytes): array
    {
        test_assert_true(!$this->pdo->inTransaction(), 'Network observation started inside a SQL transaction.');
        test_assert_true(preg_match('/^[a-f0-9]{32}$/D', $challengeId) === 1);
        test_assert_true(str_starts_with($expectedBytes, "SiteCritter connection check v1\n"));
        ++$this->calls;
        $this->pdo->exec('INSERT INTO fixture_connection_observations(observed) VALUES(1)');
        if ($this->during !== null) { ($this->during)($hostname, $challengeId, $expectedBytes); }
        return $this->result ?? connection_native_green();
    }
}

function connection_native_green(): array
{
    return ['dns'=>['state'=>'passed','reason'=>'public_addresses'],'tls'=>['state'=>'passed','reason'=>'verified'],
        'content'=>['state'=>'passed','reason'=>'matched'],'addressCount'=>1,'httpStatus'=>200];
}
function connection_native_app(PDO $pdo): Application
{
    return new class($pdo) extends Application {
        private readonly Database $connection;
        public function __construct(PDO $pdo)
        {
            parent::__construct(['name'=>'Disposable connection fixture']);
            $this->connection = new class($pdo) extends Database {
                public function __construct(private readonly PDO $connection) { parent::__construct([]); }
                public function pdo(): PDO { return $this->connection; }
            };
        }
        public function db(): Database { return $this->connection; }
    };
}
function connection_native_key(): string { return bin2hex(random_bytes(16)); }
function connection_native_line($pipe): string
{
    $buffer=''; $deadline=microtime(true)+15; stream_set_blocking($pipe,false);
    while (!str_contains($buffer,"\n")) {
        test_assert_true(microtime(true)<$deadline, 'Native connection child exceeded bounded fixture deadline.');
        $read=[$pipe]; $write=null; $except=null; $ready=stream_select($read,$write,$except,1);
        test_assert_true($ready!==false);
        if ($ready>0) { $part=fread($pipe,8192); test_assert_true($part!==false && $part!=='','Native child exited before its fixed result.'); $buffer.=$part; }
    }
    return trim($buffer);
}

if (($argv[1] ?? '') === '--child') {
    $pdo = new PDO((string)getenv('CONNECTION_CHILD_DSN'),(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=8');
    $observer=new ConnectionNativeObserver($pdo);
    $request=json_decode($argv[2],true,16,JSON_THROW_ON_ERROR);
    $service=new SiteConnectionService(connection_native_app($pdo),$observer,new DateTimeImmutable($request['clock']));
    echo "READY\n"; fflush(STDOUT);
    try {
        if ($request['action']==='prepare') { $receipt=$service->prepare(1,$request['service'],$request['actor'],$request['revision'],$request['binding'],$request['key']); }
        else { $receipt=$service->check(1,$request['service'],$request['actor'],$request['revision'],$request['binding'],$request['challenge'],$request['key']); }
        echo json_encode(['ok'=>true,'receipt'=>$receipt],JSON_THROW_ON_ERROR)."\n";
    } catch (SiteConnectionException $error) { echo json_encode(['ok'=>false,'status'=>$error->getCode()],JSON_THROW_ON_ERROR)."\n"; }
    catch (Throwable $error) { fwrite(STDERR,'Unexpected native child error: '.$error::class."\n"); exit(1); }
    exit;
}

$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn) || !str_starts_with($dsn,'mysql:') || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB server DSN without dbname and MIGRATION_TEST_ALLOW_CREATE=1 required.\n"); exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER'); $password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$server=new PDO($dsn,$user,$password,$options); $database='sitecritter_connection_test_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');
$passed=0; $pass=static function(string $label)use(&$passed):void { ++$passed; echo '[PASS] MariaDB '.$label."\n"; };
$publicFile=tempnam(sys_get_temp_dir(),'sc-connection-public-'); file_put_contents($publicFile,'PRIVATE_UNCHANGED_PUBLIC_FILE');
try {
    $pdo=new ConnectionNativePdo($dsn.';dbname='.$database,$user,$password,$options);
    $peer=new PDO($dsn.';dbname='.$database,$user,$password,$options); $peer->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $migration) { $pdo->exec(file_get_contents($migration)); }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at) VALUES(1,'Synthetic owner','owner@example.invalid','active',NOW(),NOW()),(2,'Other customer','other@example.invalid','active',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',1,NOW(),NOW()),(2,2,'Other customer','other@example.invalid','unused',1,NOW(),NOW()),(3,1,'Second owner user','second@example.invalid','unused',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin'),(3,'support');INSERT INTO user_roles VALUES(1,1,NOW()),(2,1,NOW()),(3,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Custom hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'No Builder',0,0,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Custom site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Other owned site','website_hosting','active','paid',NOW(),NOW()),(12,2,1,'Foreign site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(30,1,10,'example.com',1,'pending_dns',NOW(),NOW()),(31,1,11,'other.example.com',1,'pending_dns',NOW(),NOW()),(32,2,12,'foreign.example.com',1,'pending_dns',NOW(),NOW());
        INSERT INTO dns_zones(id,customer_id,service_id,domain_id,zone_name,status,created_at,updated_at) VALUES(40,1,10,30,'example.com','draft',NOW(),NOW());
        INSERT INTO dns_records(id,zone_id,type,host,value,ttl,is_system_managed,created_at,updated_at) VALUES(41,40,'A','@','203.0.113.10',3600,1,NOW(),NOW());
        INSERT INTO certificates(id,service_id,domain_id,common_name,status,provider,created_at,updated_at) VALUES(42,10,30,'example.com','pending','internal-simulated',NOW(),NOW());
        INSERT INTO jobs(id,type,status,payload_json,available_at,created_at,updated_at) VALUES(43,'fixture.unchanged','queued','{\"PRIVATE\":true}',NOW(),NOW(),NOW());
        CREATE TABLE fixture_connection_observations(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,observed INT NOT NULL) ENGINE=InnoDB");
    $clock=new DateTimeImmutable('2026-12-03T00:00:00Z'); $observer=new ConnectionNativeObserver($pdo); $app=connection_native_app($pdo); $peerApp=connection_native_app($peer);
    $service=static fn(?DateTimeImmutable $at=null):SiteConnectionService=>new SiteConnectionService($app,$observer,$at??$clock);
    $rows=static fn(string $table):array=>$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    $state=static fn():array=>[$rows('site_connection_heads'),$rows('site_connection_operations'),$rows('audit_logs')];
    $existing=static fn():array=>[$rows('domains'),$rows('dns_zones'),$rows('dns_records'),$rows('certificates'),$rows('jobs'),$rows('websites')];
    $baseline=$existing(); $publicHash=hash_file('sha256',$publicFile);
    $reset=static function()use($pdo,$observer):void {
        $pdo->commitFault=null;$pdo->beginFault=false;$pdo->rollbackFault=false;$pdo->afterCommit=null;
        if($pdo->inTransaction()){$pdo->rollBack();}
        $observer->calls=0;$observer->during=null;$observer->result=null;
        $pdo->exec("DELETE FROM site_connection_operations;DELETE FROM site_connection_heads;DELETE FROM audit_logs;DELETE FROM fixture_connection_observations;DELETE FROM websites;
            UPDATE users SET is_active=1,customer_id=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles VALUES(1,1,NOW());
            UPDATE services SET customer_id=1,status='active',parent_hold_service_id=NULL,suspension_reason=NULL WHERE id IN(10,11);
            UPDATE domains SET domain_name='example.com',customer_id=1,is_primary=1 WHERE id=30");
    };
    $prepare=static function(int $site=10)use($service):array{$s=$service();$w=$s->workspace(1,$site,1);$r=$s->prepare(1,$site,1,$w['revision'],$w['targetBinding'],connection_native_key());return[$r,$w['targetBinding']];};
    $request=static fn(string $action,int $revision,string $binding,string $key,?string $challenge=null,int $site=10,string $at='2026-12-03T00:00:00Z',int $actor=1):array=>
        ['action'=>$action,'service'=>$site,'actor'=>$actor,'revision'=>$revision,'binding'=>$binding,'key'=>$key,'challenge'=>$challenge,'clock'=>$at];
    $compete=static function(string $lock,array $requests)use($pdo,$dsn,$database,$user,$password):array {
        $children=[]; $pdo->beginTransaction(); $pdo->query($lock)->fetchAll();
        try {
            $environment=array_merge(getenv(),['CONNECTION_CHILD_DSN'=>$dsn.';dbname='.$database,'MIGRATION_TEST_USER'=>$user,'MIGRATION_TEST_PASSWORD'=>$password]);
            foreach($requests as $request){$process=proc_open([PHP_BINARY,__FILE__,'--child',json_encode($request,JSON_THROW_ON_ERROR)],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,$environment);test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes[1],$pipes[2]];test_assert_same('READY',connection_native_line($pipes[1]));}
            $pdo->rollBack();$results=[];
            foreach($children as[$process,$output,$errors]){$results[]=json_decode(connection_native_line($output),true,16,JSON_THROW_ON_ERROR);fclose($output);test_assert_same('',stream_get_contents($errors));fclose($errors);test_assert_same(0,proc_close($process));}
            $children=[];return$results;
        } finally {
            if($pdo->inTransaction()){$pdo->rollBack();}
            foreach($children as[$process,$output,$errors]){proc_terminate($process,9);fclose($output);fclose($errors);proc_close($process);}
        }
    };

    $before=$state();$w=$service()->workspace(1,10,1);test_assert_same(null,$w['website']);test_assert_same(true,$w['canPrepare']);test_assert_same(false,$w['canCheck']);
    test_assert_same($before,$state());$pdo->exec(file_get_contents(dirname(__DIR__,2).'/migrations/085_site_connection_checks.sql'));test_assert_same($before,$state());
    foreach([[2,10,2],[1,12,1]] as[$customer,$site,$actor]){test_assert_throws(fn()=>$service()->workspace($customer,$site,$actor),SiteConnectionException::class);}
    $pass('actual085 is repeatable and reads support custom hosting without Builder or a website row');

    $reset();$w=$service()->workspace(1,10,1);$key=connection_native_key();$req=$request('prepare',0,$w['targetBinding'],$key);
    $out=$compete('SELECT id FROM services WHERE id=10 FOR UPDATE',[$req,$req]);test_assert_same([true,true],array_column($out,'ok'));
    test_assert_same($out[0]['receipt']['id'],$out[1]['receipt']['id']);test_assert_same($out[0]['receipt']['challengeId'],$out[1]['receipt']['challengeId']);
    test_assert_count(1,$rows('site_connection_heads'));test_assert_count(1,$rows('site_connection_operations'));test_assert_count(1,$rows('audit_logs'));
    $reset();$w=$service()->workspace(1,10,1);$out=$compete('SELECT id FROM services WHERE id=10 FOR UPDATE',[$request('prepare',0,$w['targetBinding'],connection_native_key()),$request('prepare',0,$w['targetBinding'],connection_native_key())]);
    $statuses=array_map(static fn(array $r):int=>$r['ok']?200:$r['status'],$out);sort($statuses);test_assert_same([200,409],$statuses);test_assert_count(1,$rows('site_connection_heads'));test_assert_count(1,$rows('audit_logs'));
    $pass('actual simultaneous processes serialize absent-head creation and bound duplicate prepare replay');

    $reset();[$prepared,$binding]=$prepare();$key=connection_native_key();$req=$request('check',$prepared['revision'],$binding,$key,$prepared['challengeId']);
    $out=$compete('SELECT id FROM services WHERE id=10 FOR UPDATE',[$req,$req]);test_assert_same([true,true],array_column($out,'ok'));test_assert_same($out[0]['receipt']['id'],$out[1]['receipt']['id']);
    test_assert_count(1,$rows('fixture_connection_observations'));test_assert_count(2,$rows('site_connection_operations'));test_assert_count(3,$rows('audit_logs'));
    $before=$state();$replay=$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],$key);test_assert_same(true,$replay['replayed']);test_assert_same($before,$state());
    test_assert_throws(fn()=>$service()->prepare(1,10,1,$prepared['revision'],$binding,$key),SiteConnectionConflict::class);
    $reset();[$prepared,$binding]=$prepare();$out=$compete('SELECT id FROM services WHERE id=10 FOR UPDATE',[$request('check',$prepared['revision'],$binding,connection_native_key(),$prepared['challengeId']),$request('check',$prepared['revision'],$binding,connection_native_key(),$prepared['challengeId'])]);
    $statuses=array_map(static fn(array $r):int=>$r['ok']?200:$r['status'],$out);sort($statuses);test_assert_same([200,409],$statuses);test_assert_count(1,$rows('fixture_connection_observations'));
    $pass('duplicate and competing real check processes perform one observation and mismatched operation keys cannot replay');

    $reset();[$prepared,$binding]=$prepare();$observer->during=static function()use($peer,$pdo):void {
        test_assert_true(!$pdo->inTransaction());$peer->beginTransaction();
        try{foreach(['users WHERE id=1','user_roles WHERE user_id=1','customers WHERE id=1','services WHERE id=10','domains WHERE id=30','site_connection_heads WHERE service_id=10','site_connection_operations WHERE service_id=10']as$target){$peer->query('SELECT * FROM '.$target.' FOR UPDATE')->fetchAll();}}finally{$peer->rollBack();}
    };
    $service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key());test_assert_same(1,$observer->calls);$latest=$service()->workspace(1,10,1)['latest'];test_assert_same('passed',$latest['state']);test_assert_same(true,$latest['matchesCurrentTarget']);
    $pass('durable start precedes observation and every authority source and active-attempt SQL lock is released during I/O');

    $reset();[$prepared,$binding]=$prepare();$pdo->commits=0;
    $pdo->afterCommit=static function(int $commit)use($peer):void {if($commit===1){$peer->exec('UPDATE users SET is_active=0 WHERE id=1');}};
    test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key()),SiteConnectionAccessDenied::class);
    test_assert_same(0,$observer->calls);test_assert_same('checking',$rows('site_connection_operations')[1]['state']);test_assert_same(null,$rows('site_connection_operations')[1]['observation_json']);
    $reset();$pass('revocation after durable start but before transport admission prevents every observer call');

    foreach(['role','active','domain','owner','website','hold','explicit-hold']as$drift){
        $reset();[$prepared,$binding]=$prepare();$observer->during=static function()use($peer,$drift):void {
            $peer->exec(match($drift){'role'=>'DELETE FROM user_roles WHERE user_id=1','active'=>'UPDATE users SET is_active=0 WHERE id=1','domain'=>"UPDATE domains SET domain_name='changed.example.com' WHERE id=30",'owner'=>'UPDATE services SET customer_id=2 WHERE id=10','website'=>"INSERT INTO websites(id,service_id,name,site_path,publish_status,created_at,updated_at) VALUES(20,10,'New private site','/private/unchanged','draft',NOW(),NOW())",'explicit-hold'=>"UPDATE services SET suspension_reason='INTERNAL_HOLD_FIXTURE' WHERE id=10",default=>'UPDATE services SET parent_hold_service_id=11 WHERE id=10'});
        };
        test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key()),SiteConnectionException::class);
        $checks=array_values(array_filter($rows('site_connection_operations'),static fn(array$r):bool=>$r['operation']==='check'));test_assert_count(1,$checks);test_assert_same('checking',$checks[0]['state']);test_assert_same(null,$checks[0]['observation_json']);test_assert_same(1,$observer->calls);
    }
    $reset();$pass('fresh role activation primary-domain ownership nullable-website and hold drift discard late green results');

    [$prepared,$binding]=$prepare();$replacement=null;
    $observer->during=static function()use($peerApp,$clock,&$replacement):void {$other=new SiteConnectionService($peerApp,null,$clock);$w=$other->workspace(1,10,1);$replacement=$other->prepare(1,10,1,$w['revision'],$w['targetBinding'],connection_native_key(),true,true);};
    test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key()),SiteConnectionConflict::class);
    $w=$service()->workspace(1,10,1);test_assert_same($replacement['challengeId'],$w['challenge']['id']);test_assert_same(null,$w['latest']);test_assert_same('superseded',$rows('site_connection_operations')[1]['state']);test_assert_same(null,$rows('site_connection_operations')[1]['observation_json']);
    test_assert_throws(fn()=>$service()->download(1,10,1,$prepared['challengeId']),SiteConnectionException::class);
    $pass('a separately committed explicit reset supersedes in-flight work and late proof cannot update the new challenge');

    $reset();[$prepared,$binding]=$prepare();$key=connection_native_key();$pdo->commits=0;$pdo->commitFault=['at'=>1,'mode'=>'after'];
    test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],$key),SiteConnectionUnavailable::class);test_assert_same(0,$observer->calls);test_assert_true(!$pdo->inTransaction());
    $replay=$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],$key);test_assert_same(true,$replay['replayed']);test_assert_same('checking',$replay['state']);test_assert_same(0,$observer->calls);
    $uncertain=$service($clock->modify('+21 seconds'))->workspace(1,10,1);test_assert_same('uncertain',$uncertain['activeCheck']['state']);
    $later=$service($clock->modify('+61 seconds'));$w=$later->workspace(1,10,1);$later->check(1,10,1,$w['revision'],$binding,$prepared['challengeId'],connection_native_key());test_assert_same(1,$observer->calls);test_assert_same('superseded',$rows('site_connection_operations')[1]['state']);
    $pass('unconfirmed committed starts never auto-probe or replay and only a new explicit cooled-down request supersedes uncertainty');

    $reset();[$prepared,$binding]=$prepare();$key=connection_native_key();$pdo->commits=0;$pdo->commitFault=['at'=>3,'mode'=>'after'];
    test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],$key),SiteConnectionUnavailable::class);test_assert_same(1,$observer->calls);$before=$state();
    $replay=$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],$key);test_assert_same(true,$replay['replayed']);test_assert_same('completed',$replay['state']);test_assert_same($before,$state());test_assert_same(1,$observer->calls);
    $pass('unconfirmed final commit yields no success receipt while a fresh bound replay reconciles without repeated observation or audit');

    foreach(['begin','commit-before','audit']as$fault){
        $reset();[$prepared,$binding]=$prepare();$before=$state();
        if($fault==='begin'){$pdo->beginFault=true;}elseif($fault==='commit-before'){$pdo->commits=0;$pdo->commitFault=['at'=>1,'mode'=>'before'];}
        else{$peer->exec("CREATE TRIGGER deny_connection_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit fault'");}
        try{test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key()),SiteConnectionUnavailable::class);}
        finally{$pdo->beginFault=false;$pdo->commitFault=null;if($fault==='audit'){$peer->exec('DROP TRIGGER deny_connection_audit');}}
        test_assert_same($before,$state());test_assert_same(0,$observer->calls);test_assert_true(!$pdo->inTransaction());
    }
    $reset();[$prepared,$binding]=$prepare();$observer->during=static function()use($peer,$pdo):void{$peer->exec("CREATE TRIGGER deny_connection_rollback BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic final audit fault'");$pdo->rollbackFault=true;};
    try{test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key()),SiteConnectionUnavailable::class);test_assert_true($pdo->inTransaction());test_assert_same(null,$peer->query("SELECT observation_json FROM site_connection_operations WHERE operation='check'")->fetchColumn()?:null);}
    finally{$pdo->rollbackFault=false;if($pdo->inTransaction()){$pdo->rollBack();}$peer->exec('DROP TRIGGER deny_connection_rollback');}
    test_assert_same(null,$rows('site_connection_operations')[1]['observation_json']);$pass('begin precommit audit and unconfirmed rollback failures preserve durable prior state and never claim successful checks');

    $reset();[$prepared,$binding]=$prepare();$before=$state();$peer->exec('RENAME TABLE audit_logs TO fixture_saved_connection_audit');
    try{$peer->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=MyISAM');test_assert_throws(fn()=>$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key()),SiteConnectionUnavailable::class);test_assert_same(0,$observer->calls);}
    finally{$peer->exec('DROP TABLE audit_logs;RENAME TABLE fixture_saved_connection_audit TO audit_logs');}
    test_assert_same($before,$state());test_assert_true(!$pdo->inTransaction());$pass('nontransactional participant engines are rejected before network or durable state changes');

    $reset();[$prepared,$binding]=$prepare();$observer->result=connection_native_green()+['raw'=>'PRIVATE_PROVIDER_PROOF'];$service()->check(1,10,1,$prepared['revision'],$binding,$prepared['challengeId'],connection_native_key());
    $w=$service()->workspace(1,10,1);test_assert_same('observer_unavailable',$w['latest']['dns']['reason']);
    $json=json_encode($w,JSON_THROW_ON_ERROR);$proof=$pdo->query('SELECT challenge_proof FROM site_connection_heads')->fetchColumn();test_assert_true(!str_contains($json,$proof));test_assert_true(!str_contains($json,'PRIVATE_PROVIDER_PROOF'));
    foreach($rows('audit_logs')as$row){test_assert_true(!str_contains($row['context_json'],$proof));test_assert_true(!str_contains($row['context_json'],'PRIVATE_PROVIDER_PROOF'));}
    $pdo->exec("UPDATE site_connection_operations SET observation_json='{\"raw\":\"PRIVATE_BAD_STORED_JSON\"}' WHERE operation='check'");test_assert_throws(fn()=>$service()->workspace(1,10,1),SiteConnectionUnavailable::class);
    $pass('invalid observer or stored DTOs never leak proof raw prose or claim green transport success');

    $reset();[$prepared,$binding]=$prepare();[$otherPrepared,$otherBinding]=$prepare(11);
    for($n=0;$n<9;++$n){$at=$clock->modify('+'.($n*61).' seconds');$s=$service($at);$w=$s->workspace(1,10,1);$s->check(1,10,1,$w['revision'],$binding,$prepared['challengeId'],connection_native_key());}
    $at='2026-12-03T00:10:00Z';$w=$service(new DateTimeImmutable($at))->workspace(1,10,1);$callsBefore=count($rows('fixture_connection_observations'));
    $out=$compete('SELECT id FROM customers WHERE id=1 FOR UPDATE',[$request('check',$w['revision'],$binding,connection_native_key(),$prepared['challengeId'],10,$at),$request('check',$otherPrepared['revision'],$otherBinding,connection_native_key(),$otherPrepared['challengeId'],11,$at,3)]);
    $statuses=array_map(static fn(array$r):int=>$r['ok']?200:$r['status'],$out);sort($statuses);test_assert_same([200,429],$statuses);test_assert_count($callsBefore+1,$rows('fixture_connection_observations'));
    $pass('different current customer users and sites serialize the hourly quota and only one tenth observation can start');

    $reset();test_assert_same($baseline,$existing());test_assert_same($publicHash,hash_file('sha256',$publicFile));test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    $pass('domain DNS certificate queued-job Builder and public-file bytes stay unchanged across every workflow');

    // No Builder row or prior network observation is required for a custom website.
    test_assert_throws(fn () => $service()->phoneAddress(1, 10, 1), SiteConnectionConflict::class);
    $pdo->exec("UPDATE domains SET status='ssl_active' WHERE id=30;
        UPDATE certificates SET status='active',provider='acme-dns01-certbot',
            issued_at='2026-12-02 00:00:00',expires_at='2027-01-02 00:00:00' WHERE id=42");
    $saved = $existing();
    $prior = $state();
    test_assert_same(['serviceId' => 10, 'websiteId' => null, 'domainId' => 30, 'address' => 'https://example.com/'],
        $service()->phoneAddress(1, 10, 1));
    test_assert_same($saved, $existing());
    $reader = new SiteConnectionService($peerApp, $observer, $clock);
    $pdo->beginTransaction();
    $pdo->exec("UPDATE certificates SET status='revoked' WHERE id=42");
    // A concurrent reader must not fall back to the previous committed certificate.
    test_assert_throws(fn () => $reader->phoneAddress(1, 10, 1), SiteConnectionUnavailable::class);
    test_assert_true(!$peer->inTransaction());
    $pdo->commit();
    test_assert_throws(fn () => $reader->phoneAddress(1, 10, 1), SiteConnectionConflict::class);
    test_assert_same($prior, $state());
    test_assert_same(0, $observer->calls);
    $pass('phone check reads the owner’s saved address and withholds it during and after certificate revocation');
    echo 'Passed: '.$passed."; Failed: 0\n";
} finally {
    if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollbackFault=false;$pdo->rollBack();}
    if(isset($peer)&&$peer->inTransaction()){$peer->rollBack();}
    $server->exec('DROP DATABASE `'.$database.'`');unlink($publicFile);
}
