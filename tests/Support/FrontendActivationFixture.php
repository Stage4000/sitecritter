<?php
declare(strict_types=1);
require_once __DIR__.'/FrontendMaintenanceFixture.php';
require_once dirname(__DIR__,2).'/native/frontend-activation.php';

/** Synthetic SQLite only. The mysql driver label lets actual conditional-
 * acceptance execute; these explicit dialect/engine adapters are NOT runtime
 * compatibility, MariaDB locks, grants, triggers or host acceptance evidence.
 */
final class ActivationFixturePDO extends NativeFactoryFixturePDO
{
    public ?Closure $commitHook=null;
    public bool $uncertainCommit=false;
    public bool $badEngine=false;
    public function getAttribute(int $attribute): mixed { return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':parent::getAttribute($attribute); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    {
        $query=str_replace([' FOR UPDATE',' LOCK IN SHARE MODE'],['',''],$query);
        if (str_contains($query,'information_schema.TABLES')) { $query=str_contains($query,"'hosting_frontend_activations'")?($this->badEngine?'SELECT 9':'SELECT 10'):'SELECT 8'; }
        return parent::query($query,$fetchMode,...$args);
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        $query=str_replace([' FOR UPDATE',' LOCK IN SHARE MODE'],['',''],$query);
        $query=str_replace('DATE_ADD(NOW(), INTERVAL 1 MINUTE)',"datetime('now', '+1 minute')",$query);
        if (str_contains($query,'ON DUPLICATE KEY UPDATE')) {
            $query=str_replace('ON DUPLICATE KEY UPDATE','ON CONFLICT(service_id) DO UPDATE SET',$query);
            $query=preg_replace('/VALUES\(([a-z_][a-z0-9_]*)\)/','excluded.$1',$query)??$query;
        }
        return parent::prepare($query,$options);
    }
    public function commit(): bool
    {
        $hook=$this->commitHook;$this->commitHook=null;if ($hook!==null) { $hook(); }
        $result=parent::commit();if ($this->uncertainCommit) { $this->uncertainCommit=false;throw new RuntimeException('synthetic_uncertain_commit'); }return $result;
    }
}

/** Explicit fake observations only. Never host proof, real listener or service. */
final class ActivationFixtureObserver implements SiteCritter\Native\FrontendActivationObserver, SiteCritter\Native\FrontendObservationRenewal
{
    public array $events=[];
    public int $generation=9;
    public array $inputOverrides=[];
    public int $now=100000000000;
    public string $boot='11111111-1111-4111-8111-111111111111';
    public string $acceptedBoot='11111111-1111-4111-8111-111111111111';
    public ?array $renewed=null;
    public array $renewalFloors=[];
    public ?Closure $renewalTransform=null;
    public ?Closure $renewalSampleTransform=null;
    public ?Closure $hook=null;
    public bool $expired=false;
    public bool $profileChanged=false;
    public ?array $observed=null;
    public ?Closure $observationTransform=null;
    public ?array $published=null;
    public function __construct(public readonly PDO $pdo,private readonly bool $trialEntitlements=false) {}
    public function event(string $stage): void
    {
        test_assert_same(false,$this->pdo->inTransaction(),'Observer called inside SQL transaction.');$this->events[]=$stage;
        if ($this->hook!==null) { ($this->hook)($stage,$this); }
    }
    public function assertAvailable(): void { $this->event('available'); }
    public function inputs(array $authority): array { $this->event('inputs');return array_replace(['profile_sha256'=>str_repeat('a',64),'bundle_sha256'=>str_repeat('b',64),'source_sha256'=>str_repeat('c',64),'inventory_sha256'=>str_repeat('d',64),'generation'=>$this->generation],$this->inputOverrides); }
    public function hold(array $context): void { $this->event('hold'); }
    public function refresh(int $jobId,int $attemptId): array
    {
        $this->event('refresh');$s=(new SiteCritter\Native\CurrentFpmAuthority($this->pdo,$this->trialEntitlements))->current($jobId,$attemptId,'refresh');$sid=$s['service_id'];$cid=$s['customer_id'];
        $q=$this->pdo->prepare('SELECT generation,intent_epoch FROM hosting_admission_acceptance WHERE service_id=:id');$q->execute(['id'=>$sid]);$old=$q->fetch(PDO::FETCH_ASSOC);
        $generation=$old&&((int)$old['intent_epoch']===$s['intent_epoch'])?(int)$old['generation']:max(5,$old?(int)$old['generation']+1:5);
        return ['service_id'=>$sid,'customer_id'=>$cid,'job_id'=>$jobId,'attempt_id'=>$attemptId,'generation'=>$generation,'target_fingerprint'=>hash('sha256',json_encode([$sid,$cid,"/var/lib/sitecritter/tenants/service-$sid/public","/var/lib/sitecritter/tenants/service-$sid/data"],JSON_THROW_ON_ERROR)),
            'hosts_sha256'=>$s['hosts_sha256'],'intent_epoch'=>$s['intent_epoch']];
    }
    public function observe(array $context): array
    {
        $this->event('observe');$this->observed=['version'=>2,'purpose'=>'observed-frontend-v2','context_sha256'=>hash('sha256',SiteCritter\Native\FrontendActivationLedger::json($context)),'generation'=>$context['pins']['generation'],'artifact_sha256'=>str_repeat('e',64),'manifest_sha256'=>str_repeat('f',64)];if ($this->observationTransform!==null) { $this->observed=($this->observationTransform)($this->observed); }return $this->observed;
    }
    public function publish(array $context,array $observation): array
    {
        $this->event('publish');$this->published=$observation;$this->published['purpose']='serving-frontend-v2';$this->renewed=null;return $this->published;
    }
    public function assertCurrent(array $context,array $receipt): void
    {
        $this->event('current');if ($this->expired||$this->profileChanged||!in_array($receipt,[$this->observed,$this->published],true)) { throw new RuntimeException('synthetic_observation_unavailable'); }
    }
    public function renewalSample(): array { $this->event('renewal-clock');$sample=['boot_id'=>$this->boot,'now_ns'=>$this->now];return $this->renewalSampleTransform===null?$sample:($this->renewalSampleTransform)($sample); }
    public function observeRenewal(array $context,array $receipt,int $sequence): array
    {
        $this->event('renewal-observe');
        if ($this->profileChanged||$this->boot!==$this->acceptedBoot||$receipt!==$this->published) { throw new RuntimeException('synthetic_renewal_observation_refused'); }
        $lease=['version'=>1,'purpose'=>'frontend-observation-renewal','context_sha256'=>hash('sha256',SiteCritter\Native\FrontendActivationLedger::json($context)),
            'receipt_sha256'=>hash('sha256',SiteCritter\Native\FrontendActivationLedger::json($receipt)),'generation'=>$context['pins']['generation'],'sequence'=>$sequence,
            'boot_id'=>$this->boot,'observed_ns'=>$this->now,'expires_ns'=>$this->now+5000000000];
        return $this->renewalTransform===null?$lease:($this->renewalTransform)($lease);
    }
    public function publishRenewal(array $context,array $receipt,array $lease): void
    {
        $this->event('renewal-publish');
        $key=$lease['context_sha256'].':'.$lease['generation'];
        if ($lease['sequence']<=($this->renewalFloors[$key]??0)) { throw new RuntimeException('synthetic_root_lease_floor'); }
        $this->renewalFloors[$key]=$lease['sequence'];$this->renewed=$lease;$this->expired=false;
    }
    public function assertRenewalCurrent(array $context,array $receipt,array $lease): void
    {
        $this->event('renewal-current');
        if ($this->renewed!==$lease||$this->profileChanged||$this->boot!==$this->acceptedBoot||$this->now>=$lease['expires_ns']) { throw new RuntimeException('synthetic_renewal_stale'); }
    }

}
function frontend_activation_fixture(?ActivationFixturePDO $pdo=null): array
{
    $pdo??=new ActivationFixturePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STATEMENT_CLASS=>[FrontendInventoryFixtureStatement::class]]);
    frontend_primary_fixture($pdo);$pdo->sqliteCreateFunction('NOW',static fn()=>date('Y-m-d H:i:s'));
    $pdo->exec("ALTER TABLE jobs ADD COLUMN max_attempts INTEGER DEFAULT 5; ALTER TABLE jobs ADD COLUMN available_at TEXT DEFAULT '2000-01-01';
        ALTER TABLE jobs ADD COLUMN created_at TEXT; ALTER TABLE jobs ADD COLUMN updated_at TEXT; ALTER TABLE jobs ADD COLUMN reserved_at TEXT;
        ALTER TABLE jobs ADD COLUMN completed_at TEXT; ALTER TABLE jobs ADD COLUMN last_error TEXT;
        ALTER TABLE job_attempts ADD COLUMN started_at TEXT; ALTER TABLE job_attempts ADD COLUMN finished_at TEXT; ALTER TABLE job_attempts ADD COLUMN error_message TEXT;
        ALTER TABLE websites ADD COLUMN builder_enrolled INTEGER DEFAULT 0; ALTER TABLE hosting_admission_fences ADD COLUMN generation_floor INTEGER DEFAULT 0;
        CREATE TABLE hosting_admission_acceptance(service_id INTEGER PRIMARY KEY,customer_id INTEGER,job_id INTEGER,attempt_id INTEGER,generation INTEGER,target_fingerprint TEXT,hosts_sha256 TEXT,intent_epoch INTEGER);
        CREATE TABLE plans(id INTEGER PRIMARY KEY,raw_hosting_pilot INTEGER NOT NULL);
        INSERT INTO plans VALUES(1,0);
        ALTER TABLE services ADD COLUMN plan_id INTEGER NOT NULL DEFAULT 1;
        CREATE TABLE service_events(service_id INTEGER NOT NULL,event_type TEXT NOT NULL);
        CREATE TABLE hosting_frontend_activation_notices(activation_id INTEGER PRIMARY KEY,status TEXT NOT NULL,payload_json TEXT NOT NULL);
        CREATE TABLE hosting_frontend_activations(id INTEGER PRIMARY KEY,service_id INTEGER NOT NULL,job_id INTEGER NOT NULL,attempt_id INTEGER NOT NULL,phase TEXT NOT NULL,context_json TEXT NOT NULL,receipt_json TEXT,notified INTEGER NOT NULL DEFAULT 0,renewal_state TEXT NOT NULL DEFAULT 'clear',lease_sequence INTEGER NOT NULL DEFAULT 0,lease_json TEXT,UNIQUE(job_id,attempt_id));
        UPDATE services SET status='runtime_ready'; UPDATE jobs SET status='completed',reserved_by=NULL; UPDATE job_attempts SET status='completed';
        INSERT INTO websites(service_id,site_path) VALUES(1,'/var/lib/sitecritter/tenants/service-1/public');
        CREATE TRIGGER activation_status_epoch AFTER UPDATE OF status ON services WHEN OLD.status<>NEW.status BEGIN UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1 WHERE service_id=NEW.id; END;");
    $app=new FrontendMaintenanceApplication($pdo);$observer=new ActivationFixtureObserver($pdo);
    $executor=new class implements SiteCritter\Native\FrontendMaintenanceExecutor {
        public function assertAvailable(): void {}
        public function publish(App\Hosting\ClaimedJobAttempt $claim): array { throw new RuntimeException('disabled_executor_not_activation'); }
    };
    $maintenance=new SiteCritter\Native\FrontendMaintenance($app,$executor);$id=$maintenance->enqueue(1,new App\Hosting\ClaimedJobAttempt(10,20));$job=$app->queue()->claimNext('synthetic-activation-worker');test_assert_same($id,(int)$job['id']);
    return [$app,$pdo,$observer,$job,new SiteCritter\Native\FrontendActivation($app,$observer)];
}
function frontend_activation_request(): array { return ['version'=>1,'operation'=>'admit','service_id'=>1,'customer_id'=>2,'host'=>'site.customer.invalid']; }

final class ActivationFixtureNoticeSink implements SiteCritter\Native\FrontendActivationNoticeSink
{
    public array $sent=[];
    public ?Closure $hook=null;
    public function assertAvailable(): void {}
    public function send(array $notice): void { if ($this->hook!==null) { ($this->hook)(); }$this->sent[]=$notice; }
}
