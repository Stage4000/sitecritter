<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use App\Application;
use App\Hosting\ClaimedJobAttempt;
use App\Services\RawHostingAvailabilityBilling;
use App\Services\ServiceLifecycleTransaction;
use PDO;
use RuntimeException;

/** Trusted future root observer/producer, NOT a request payload or accepted flag.
 * Must independently verify the complete v2 manifests/profile/process/TLS/cohort/
 * probe/drain scope, current ownership/floors/journals and short-lived root lease.
 * No production implementation or factory exists. All calls occur outside SQL TX.
 */
interface FrontendActivationObserver
{
    public function assertAvailable(): void;
    /** Existing readonly FPM refresh transport; never start or installation.
     * @return array<string,int|string>
     */
    public function refresh(int $jobId,int $attemptId): array;
    /** @param array<mixed> $authority
     * @return array<mixed>
     */
    public function inputs(array $authority): array;
    /** @param array<mixed> $context */
    public function hold(array $context): void;
    /** @param array<mixed> $context
     * @return array<mixed>
     */
    public function observe(array $context): array;
    /** @param array<mixed> $context
     * @param array<mixed> $observation
     * @return array<mixed>
     */
    public function publish(array $context,array $observation): array;
    /** Fresh protected root read plus all live observation/expiry/boot checks.
     * @param array<mixed> $context
     * @param array<mixed> $receipt
     */
    public function assertCurrent(array $context,array $receipt): void;
}
/** Separately supplied root OBSERVATION capability, never completed-job config
 * authority. Must enforce accepted boot, exact current manifests, worker/FPM/TLS/
 * drain observations and durable root sequence floor. Missing evidence refuses.
 */
interface FrontendObservationRenewal
{
    /** @return array{boot_id:string,now_ns:int} */
    public function renewalSample(): array;
    /** Fresh readonly observations, including when old lease expired.
     * @param array<mixed> $context
     * @param array<mixed> $receipt
     * @return array<mixed>
     */
    public function observeRenewal(array $context,array $receipt,int $sequence): array;
    /** Only atomically replaces owned readiness lease; no config/service effects.
     * @param array<mixed> $context
     * @param array<mixed> $receipt
     * @param array<mixed> $lease
     */
    public function publishRenewal(array $context,array $receipt,array $lease): void;
    /** @param array<mixed> $context
     * @param array<mixed> $receipt
     * @param array<mixed> $lease
     */
    public function assertRenewalCurrent(array $context,array $receipt,array $lease): void;
}
final class UnavailableFrontendActivation implements FrontendActivationObserver
{
    public function assertAvailable(): void { throw new RuntimeException('frontend_activation_unavailable'); }
    public function inputs(array $authority): array { $this->assertAvailable();return []; }
    public function hold(array $context): void { $this->assertAvailable(); }
    public function observe(array $context): array { $this->assertAvailable();return []; }
    public function publish(array $context,array $observation): array { $this->assertAvailable();return []; }
    public function assertCurrent(array $context,array $receipt): void { $this->assertAvailable(); }
    public function refresh(int $jobId,int $attemptId): array { $this->assertAvailable();return []; }
}

/** Explicit trusted delivery adapter; no implementation selects real mail here. */
interface FrontendActivationNoticeSink
{
    public function assertAvailable(): void;
    /** @param array<mixed> $notice */
    public function send(array $notice): void;
}
final class UnavailableFrontendActivationNotice implements FrontendActivationNoticeSink
{
    public function assertAvailable(): void { throw new RuntimeException('activation_notice_unavailable'); }
    public function send(array $notice): void { $this->assertAvailable(); }
}

/** SQL authority and ledger only. No automatic schema, factory, worker or replay. */
final class FrontendActivationLedger
{
    public function __construct(private readonly PDO $pdo,private readonly bool $trialEntitlements=false) {}
    public function assertSchema(): void
    {
        if ($this->pdo->inTransaction()||$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') { throw new RuntimeException('activation_requires_innodb'); }
        $q=$this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance','hosting_frontend_activations','hosting_frontend_activation_notices') AND ENGINE='InnoDB'");
        if (!$q||(int)$q->fetchColumn()!==10) { throw new RuntimeException('activation_requires_innodb'); }
    }
    public static function id(mixed $value): int
    {
        if ((!is_int($value)&&!is_string($value))||preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1
            ||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) { throw new RuntimeException('activation_identity'); }
        return (int)$value;
    }
    public static function counter(mixed $value): int { return $value===0||$value==='0'?0:self::id($value); }
    public static function sha(mixed $value): string
    {
        if (!is_string($value)||preg_match('/\A[a-f0-9]{64}\z/D',$value)!==1) { throw new RuntimeException('activation_digest'); }return $value;
    }
    /** @param array<mixed> $value */
    public static function json(array $value): string { return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES); }
    /** @return array<mixed> */
    public static function decode(mixed $raw): array
    {
        if (!is_string($raw)||strlen($raw)>16384) { throw new RuntimeException('activation_record'); }
        $value=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($value)||self::json($value)!==$raw) { throw new RuntimeException('activation_record'); }return $value;
    }
    /** @return array<mixed> */
    public function record(int $id): array
    {
        $q=$this->pdo->prepare('SELECT * FROM hosting_frontend_activations WHERE id=:id AND id=(SELECT MAX(x.id) FROM hosting_frontend_activations x WHERE x.service_id=hosting_frontend_activations.service_id)');$q->execute(['id'=>$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new RuntimeException('activation_missing_or_superseded'); }return $row;
    }
    /**
     * Internal read-only projection for the initial pre-transition root hold.
     * The protected caller still owns the root/source leases and original
     * PublicationStore reservation. No transport selects this operation.
     */
    public function currentPreparedHold(int $id, int $jobId, int $attemptId, string $contextSha256): string
    {
        self::id($id);self::id($jobId);self::id($attemptId);self::sha($contextSha256);
        if ($this->pdo->inTransaction()) { throw new RuntimeException('prepared_hold_refused'); }
        $before=$this->record($id);
        if ($before['phase']!=='prepared' || $before['renewal_state']!=='clear'
            || self::counter($before['lease_sequence'])!==0
            || $before['lease_json']!==null || $before['receipt_json']!==null
            || self::id($before['job_id'])!==$jobId || self::id($before['attempt_id'])!==$attemptId
            || !is_string($before['context_json']) || strlen($before['context_json'])>16384
            || !hash_equals($contextSha256,hash('sha256',$before['context_json']))) {
            throw new RuntimeException('prepared_hold_refused');
        }
        $context=self::decode($before['context_json']);
        $keys=array_keys($context);sort($keys);
        if ($keys!==['activation_id','attempt_id','customer_id','epoch_after','epoch_before','fpm_binding',
            'job_id','notice_activation_id','origin','payload','pins','runtime_attempt_id','runtime_job_id','service_id']
            || $context['activation_id']!==$id || $context['job_id']!==$jobId || $context['attempt_id']!==$attemptId
            || $context['notice_activation_id']!==$id || $context['fpm_binding']!==null || $context['epoch_after']!==0
            || !is_array($context['pins'])) { throw new RuntimeException('prepared_hold_refused'); }
        $pins=array_keys($context['pins']);sort($pins);
        if ($pins!==['bundle_sha256','generation','inventory_sha256','profile_sha256','source_sha256']
            || !is_int($context['pins']['generation']) || $context['pins']['generation']<1) {
            throw new RuntimeException('prepared_hold_refused');
        }
        foreach (['bundle_sha256','inventory_sha256','profile_sha256','source_sha256'] as $key) {
            self::sha($context['pins'][$key]);
        }
        $reader=new CurrentFrontendPublicationAuthority($this->pdo,$this->trialEntitlements);
        $authority=$reader->current($jobId,$attemptId);
        $runtimeJobId=self::id($authority['runtime_job_id']);
        $runtimeAttemptId=self::id($authority['runtime_attempt_id']);
        $origin=(new CurrentFpmAuthority($this->pdo,$this->trialEntitlements))
            ->current($runtimeJobId,$runtimeAttemptId,'refresh');
        $payload=['service_id'=>$authority['service_id'],'expected_customer_id'=>$authority['customer_id'],
            'origin_job_id'=>$authority['runtime_job_id'],'origin_attempt_id'=>$authority['runtime_attempt_id'],
            'intent_epoch'=>$authority['intent_epoch']];
        if ($context['payload']!==$payload || $context['origin']!==$origin
            || $context['epoch_before']!==$authority['intent_epoch']
            || $context['runtime_job_id']!==$authority['runtime_job_id'] || $context['runtime_attempt_id']!==$authority['runtime_attempt_id']
            || $context['service_id']!==$authority['service_id'] || $context['service_id']!==self::id($before['service_id'])
            || $context['customer_id']!==$authority['customer_id']
            || $reader->current($jobId,$attemptId)!==$authority || $this->record($id)!==$before) {
            throw new RuntimeException('prepared_hold_refused');
        }
        return $before['context_json'];
    }
    /** Readonly history; callers must validate a live claimed successor separately.
     * @return array<mixed>
     */
    public function historical(int $id): array
    {
        $q=$this->pdo->prepare('SELECT * FROM hosting_frontend_activations WHERE id=:id');$q->execute(['id'=>$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new RuntimeException('activation_ancestor_missing'); }return $row;
    }
    /** @param array<mixed> $context */
    public static function epochEdge(array $context): bool
    {
        $before=$context['epoch_before'];$after=$context['epoch_after'];
        if (!is_int($before)||!is_int($after)||$before<1||$before>=PHP_INT_MAX) { return false; }
        return isset($context['payload']['previous_activation_id'])?
            ($context['payload']['mode']==='reproof'&&$before===$after&&is_array($context['reproof_of']??null)):$after===$before+1;
    }
    /** Revoked predecessor is provenance, not current admission or mutation right.
     * No old lease/current(oldId) is used. Own route/ownership/origin must be exact.
     * @return array<mixed>
     */
    public function reproofBase(int $id,bool $locked=false,bool $ancestor=false,bool $readonlyLineage=false): array
    {
        if ($this->pdo->inTransaction()!==$locked) { throw new RuntimeException('activation_snapshot'); }
        $row=$ancestor?$this->historical($id):$this->record($id);$context=self::decode($row['context_json']);
        if ($locked) { $this->lockFence((int)$context['service_id']); }
        if ($row['phase']!=='accepted'||$row['renewal_state']!=='clear'||!self::epochEdge($context)) { throw new RuntimeException('activation_reconciliation_required'); }
        $reader=new CurrentFrontendPublicationAuthority($this->pdo,$this->trialEntitlements);
        $claim=$ancestor?$reader->completedAncestor((int)$row['job_id'],(int)$row['attempt_id'],$locked):$reader->claim((int)$row['job_id'],(int)$row['attempt_id'],$locked);
        $fpm=new CurrentFpmAuthority($this->pdo,$this->trialEntitlements);$payload=$fpm->claimedPayload($claim);
        if ($claim['job_status']!=='completed'||$claim['service_status']!=='active'||!in_array($claim['builder_enrolled'],[0,'0'],true)||$payload!==$context['payload']) { throw new RuntimeException('activation_reproof_origin'); }
        $origin=$fpm->current((int)$context['runtime_job_id'],(int)$context['runtime_attempt_id'],'refresh',$locked);
        $expected=$context['origin'];$expected['intent_epoch']=$origin['intent_epoch'];
        if ($origin!==$expected||$origin['service_id']!==$context['service_id']||$origin['customer_id']!==$context['customer_id']) { throw new RuntimeException('activation_reproof_rebinding'); }
        $root=(int)($context['notice_activation_id']??$context['activation_id']);$q=$this->pdo->prepare('SELECT status FROM hosting_frontend_activation_notices WHERE activation_id=:id');$q->execute(['id'=>$root]);
        if ($q->fetchColumn()==='sending'&&!$readonlyLineage) { throw new RuntimeException('activation_notice_reconciliation'); }
        return ['record'=>$row,'context'=>$context,'origin'=>$origin];
    }
    /** Latest RUNNING successor only. The ancestor read is never effect authority.
     * @return array<string,int|string|null>
     */
    public function reproofAuthority(int $job,int $attempt,bool $locked=false): array
    {
        $reader=new CurrentFrontendPublicationAuthority($this->pdo,$this->trialEntitlements);$claim=$reader->claim($job,$attempt,$locked);$fpm=new CurrentFpmAuthority($this->pdo,$this->trialEntitlements);$payload=$fpm->claimedPayload($claim);$keys=array_keys($payload);sort($keys);
        if ($keys!==['expected_customer_id','intent_epoch','mode','origin_attempt_id','origin_job_id','previous_activation_id','service_id']||$payload['mode']!=='reproof'
            ||$claim['job_status']!=='running'||$claim['service_status']!=='active'||!in_array($claim['builder_enrolled'],[0,'0'],true)) { throw new RuntimeException('activation_reproof_claim'); }
        foreach (['service_id','expected_customer_id','origin_job_id','origin_attempt_id','previous_activation_id','intent_epoch'] as $key) { if (!is_int($payload[$key])||$payload[$key]<1) { throw new RuntimeException('activation_reproof_claim'); } }
        $base=$this->reproofBase($payload['previous_activation_id'],$locked,true);$origin=$base['origin'];$previous=$base['context'];
        $q=$this->pdo->prepare('SELECT id,job_id,attempt_id FROM hosting_frontend_activations WHERE service_id=:service ORDER BY id DESC LIMIT 1');$q->execute(['service'=>$payload['service_id']]);$latest=$q->fetch(PDO::FETCH_ASSOC);
        if (!$latest||((int)$latest['id']!==$payload['previous_activation_id']&&((int)$latest['job_id']!==$job||(int)$latest['attempt_id']!==$attempt))
            ||$job<=(int)$base['record']['job_id']||$origin['job_id']!==$payload['origin_job_id']||$origin['attempt_id']!==$payload['origin_attempt_id']
            ||$origin['service_id']!==$payload['service_id']||$origin['customer_id']!==$payload['expected_customer_id']||$origin['intent_epoch']!==$payload['intent_epoch']
            ||$origin['intent_epoch']<=$previous['epoch_after']||$claim!==$reader->claim($job,$attempt,$locked)) { throw new RuntimeException('activation_reproof_revoked'); }
        return array_replace($origin,['job_id'=>$job,'attempt_id'=>$attempt,'type'=>'service.frontend_publish','status'=>'running',
            'runtime_job_id'=>$payload['origin_job_id'],'runtime_attempt_id'=>$payload['origin_attempt_id'],'previous_activation_id'=>$payload['previous_activation_id']]);
    }
    /** Bind exact immutable predecessor to the successor; never adopt unknown work.
     * @param array<mixed> $context
     */
    public function lineage(array $context,bool $locked,bool $readonly=false): void
    {
        if (!isset($context['payload']['previous_activation_id'])) { return; }
        $link=$context['reproof_of'];$base=$this->reproofBase((int)$context['payload']['previous_activation_id'],$locked,true,$readonly);
        $expected=['activation_id'=>(int)$base['record']['id'],'context_sha256'=>hash('sha256',(string)$base['record']['context_json']),
            'receipt_sha256'=>hash('sha256',(string)$base['record']['receipt_json'])];
        if ($link!==$expected||$context['notice_activation_id']!==($base['context']['notice_activation_id']??$base['context']['activation_id'])) { throw new RuntimeException('activation_reproof_lineage'); }
        foreach (['profile_sha256','bundle_sha256','source_sha256'] as $key) { if ($context['pins'][$key]!==$base['context']['pins'][$key]) { throw new RuntimeException('activation_reproof_profile'); } }
        if ($context['pins']['generation']<=$base['context']['pins']['generation']) { throw new RuntimeException('activation_reproof_generation'); }
    }
    /** E1 is valid ONLY through this exact committed E0 edge. Reuses shared claim
     * and origin policy. Completed mode is readonly; never a mutation capability.
     * @return array<mixed>
     */
    public function current(int $id,bool $locked=false,bool $completed=false,?int $renewalSequence=null): array
    {
        if ($this->pdo->inTransaction()!==$locked) { throw new RuntimeException('activation_snapshot'); }
        $row=$this->record($id);$context=self::decode($row['context_json']);
        if ($locked) { $this->lockFence((int)$context['service_id']); }
        if ($row['renewal_state']!=='clear'&&!($completed&&$renewalSequence!==null&&$row['renewal_state']==='pending'&&(int)$row['lease_sequence']===$renewalSequence)) { throw new RuntimeException('activation_renewal_reconciliation'); }
        $this->lineage($context,$locked,$completed);
        $job=self::id($row['job_id']);$attempt=self::id($row['attempt_id']);
        $reader=new CurrentFrontendPublicationAuthority($this->pdo,$this->trialEntitlements);$claim=$reader->claim($job,$attempt,$locked);
        $fpm=new CurrentFpmAuthority($this->pdo,$this->trialEntitlements);$payload=$fpm->claimedPayload($claim);
        if ($claim['job_status']!==($completed?'completed':'running')||$claim['service_status']!=='active'||!in_array($claim['builder_enrolled'],[0,'0'],true)
            ||$payload!==$context['payload']||$job!==$context['job_id']||$attempt!==$context['attempt_id']||self::id($row['service_id'])!==$context['service_id']
            ||$context['activation_id']!==$id||!self::epochEdge($context)) { throw new RuntimeException('activation_claim'); }
        $origin=$fpm->current(self::id($context['runtime_job_id']),self::id($context['runtime_attempt_id']),'refresh',$locked);
        $expected=$context['origin'];$expected['intent_epoch']=$context['epoch_after'];
        if ($origin!==$expected||$origin['service_id']!==$context['service_id']||$origin['customer_id']!==$context['customer_id']
            ||!in_array($row['phase'],['active-held','reproved','armed','proof-published','accepted'],true)||$row!==$this->record($id)
            ||$claim!==$reader->claim($job,$attempt,$locked)) { throw new RuntimeException('activation_revoked'); }
        if ($context['fpm_binding']!==null) { $this->acceptance($context,$locked); }
        elseif ($row['phase']!=='active-held') { throw new RuntimeException('activation_fpm_missing'); }
        return $context;
    }
    /** Bounded readonly protected-primary projection. Request identity never supplies proof.
     * @param array<mixed> $request
     * @return array<mixed>
     */
    public function renewalState(array $request): array
    {
        $keys=array_keys($request);sort($keys);
        if ($keys!==['activation_id','attempt_id','job_id','operation','sequence','version']||$request['version']!==1||!in_array($request['operation'],['renewal','renewal-check'],true)) { throw new RuntimeException('activation_renewal_request'); }
        foreach (['activation_id','attempt_id','job_id','sequence'] as $key) { if (!is_int($request[$key])||$request[$key]<1) { throw new RuntimeException('activation_renewal_request'); } }
        $id=$request['activation_id'];$sequence=$request['sequence'];$before=$this->record($id);
        $pending=$request['operation']==='renewal';$context=$this->current($id,false,true,$pending?$sequence:null);
        if ($before['phase']!=='accepted'||$before['renewal_state']!==($pending?'pending':'clear')||self::counter($before['lease_sequence'])!==$sequence
            ||$context['job_id']!==$request['job_id']||$context['attempt_id']!==$request['attempt_id']) { throw new RuntimeException('activation_renewal_changed'); }
        $result=['context'=>$context,'receipt'=>self::decode($before['receipt_json']),'lease'=>self::decode($before['lease_json'])];
        if (strlen(self::json($result))>49152||$before!==$this->record($id)||$context!==$this->current($id,false,true,$pending?$sequence:null)) { throw new RuntimeException('activation_renewal_changed'); }
        return $result;
    }
    public function lockFence(int $service): void
    {
        if (!$this->pdo->inTransaction()) { throw new RuntimeException('activation_transaction'); }
        $q=$this->pdo->prepare('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=:service'.($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));$q->execute(['service'=>$service]);
        if ($q->fetchColumn()===false) { throw new RuntimeException('activation_fence_missing'); }
    }
    /** Exact current conditional SQL acceptance and floor; never origin intent alone.
     * @param array<mixed> $context
     */
    public function acceptance(array $context,bool $locked): void
    {
        if ($this->pdo->inTransaction()!==$locked) { throw new RuntimeException('activation_snapshot'); }
        $binding=$context['fpm_binding'];$keys=is_array($binding)?array_keys($binding):[];sort($keys);
        if ($keys!==['attempt_id','customer_id','generation','hosts_sha256','intent_epoch','job_id','service_id','target_fingerprint']) { throw new RuntimeException('activation_fpm_binding'); }
        foreach (['attempt_id','customer_id','generation','intent_epoch','job_id','service_id'] as $key) { if (!is_int($binding[$key])||$binding[$key]<1) { throw new RuntimeException('activation_fpm_binding'); } }
        $sid=$context['service_id'];$cid=$context['customer_id'];
        $fingerprint=hash('sha256',json_encode([$sid,$cid,"/var/lib/sitecritter/tenants/service-$sid/public","/var/lib/sitecritter/tenants/service-$sid/data"],JSON_THROW_ON_ERROR));
        if ($binding['service_id']!==$sid||$binding['customer_id']!==$cid||$binding['job_id']!==$context['runtime_job_id']||$binding['attempt_id']!==$context['runtime_attempt_id']
            ||$binding['intent_epoch']!==$context['epoch_after']||$binding['hosts_sha256']!==$context['origin']['hosts_sha256']||$binding['target_fingerprint']!==$fingerprint) { throw new RuntimeException('activation_fpm_binding'); }
        $q=$this->pdo->prepare('SELECT h.service_id,h.customer_id,h.job_id,h.attempt_id,h.generation,h.target_fingerprint,h.hosts_sha256,h.intent_epoch FROM hosting_admission_acceptance h JOIN hosting_admission_fences f ON f.service_id=h.service_id AND f.intent_epoch=h.intent_epoch AND f.generation_floor=h.generation WHERE h.service_id=:service'.($locked&&$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
        $q->execute(['service'=>$sid]);$row=$q->fetch(PDO::FETCH_ASSOC);
        foreach ($binding as $key=>$value) { if (!$row||(string)$row[$key]!== (string)$value) { throw new RuntimeException('activation_fpm_revoked'); } }
    }
    /** CAS inside an owned service transaction.
     * @param array<mixed>|null $receipt
     */
    public function phase(int $id,string $before,string $after,?array $receipt=null): void
    {
        if (!$this->pdo->inTransaction()) { throw new RuntimeException('activation_transaction'); }
        $q=$this->pdo->prepare('UPDATE hosting_frontend_activations SET phase=:after,receipt_json=:receipt WHERE id=:id AND phase=:before');
        $q->execute(['after'=>$after,'receipt'=>$receipt===null?null:self::json($receipt),'id'=>$id,'before'=>$before]);
        if ($q->rowCount()!==1) { throw new RuntimeException('activation_phase'); }
    }
}

/** Dormant source integration. A supplied observer is trusted composition only;
 * no handler, native service, migration, enable flag or default adapter selects it.
 */
final class FrontendActivation
{
    private readonly FrontendActivationObserver $observer;
    private readonly FrontendActivationLedger $ledger;
    public function __construct(private readonly Application $app,?FrontendActivationObserver $observer=null,
        private readonly bool $trialEntitlements=false,private readonly ?RawHostingAvailabilityBilling $rawBilling=null)
    {
        $this->observer=$observer??new UnavailableFrontendActivation();$this->ledger=new FrontendActivationLedger($app->db()->pdo(),$this->trialEntitlements);
    }
    /** @param array<mixed> $job
     * @return array<mixed>
     */
    public function run(array $job): array
    {
        $this->outside();$this->ledger->assertSchema();$claim=ClaimedJobAttempt::fromJob($job);
        if ($claim===null||($job['type']??null)!=='service.frontend_publish') { throw new RuntimeException('activation_claim'); }
        $pdo=$this->app->db()->pdo();$authority=$this->mutation($claim);
        $payload=['service_id'=>$authority['service_id'],'expected_customer_id'=>$authority['customer_id'],'origin_job_id'=>$authority['runtime_job_id'],'origin_attempt_id'=>$authority['runtime_attempt_id'],'intent_epoch'=>$authority['intent_epoch']];
        $reproof=isset($authority['previous_activation_id']);
        if ($reproof) { $payload+=['mode'=>'reproof','previous_activation_id'=>$authority['previous_activation_id']]; }
        if (($job['payload']??null)!==$payload) { throw new RuntimeException('activation_payload'); }
        if (!$reproof) { $this->assertInitialPaymentReady((int)$authority['service_id'], (int)$authority['customer_id']); }
        $pins=$this->observer->inputs($authority);$keys=array_keys($pins);sort($keys);
        if ($keys!==['bundle_sha256','generation','inventory_sha256','profile_sha256','source_sha256']) { throw new RuntimeException('activation_inputs'); }
        foreach (['bundle_sha256','inventory_sha256','profile_sha256','source_sha256'] as $key) { FrontendActivationLedger::sha($pins[$key]); }
        if (!is_int($pins['generation'])||$pins['generation']<1) { throw new RuntimeException('activation_generation'); }
        $origin=(new CurrentFpmAuthority($pdo,$this->trialEntitlements))->current((int)$authority['runtime_job_id'],(int)$authority['runtime_attempt_id'],'refresh');
        $context=['activation_id'=>0,'service_id'=>(int)$authority['service_id'],'customer_id'=>(int)$authority['customer_id'],'job_id'=>$claim->jobId,'attempt_id'=>$claim->attemptId,
            'runtime_job_id'=>(int)$authority['runtime_job_id'],'runtime_attempt_id'=>(int)$authority['runtime_attempt_id'],'epoch_before'=>(int)$authority['intent_epoch'],'epoch_after'=>0,
            'payload'=>$payload,'origin'=>$origin,'pins'=>$pins,'fpm_binding'=>null,'notice_activation_id'=>0];
        if ($reproof) {
            $base=$this->ledger->reproofBase((int)$authority['previous_activation_id'],false,true);
            $context['reproof_of']=['activation_id'=>(int)$base['record']['id'],'context_sha256'=>hash('sha256',(string)$base['record']['context_json']),'receipt_sha256'=>hash('sha256',(string)$base['record']['receipt_json'])];
            $context['notice_activation_id']=$base['context']['notice_activation_id']??$base['context']['activation_id'];$this->ledger->lineage($context,false);
        }
        $context=ServiceLifecycleTransaction::run($pdo,(int)$authority['service_id'],function(array $service) use($pdo,$context,$authority,$claim): array {
            $this->ledger->lockFence((int)$context['service_id']);
            if ($this->mutation($claim,true)!==$authority) { throw new RuntimeException('activation_changed'); }
            if (!isset($context['reproof_of'])) { $this->assertInitialPaymentReady((int)$context['service_id'], (int)$context['customer_id']); }
            $q=$pdo->prepare("SELECT id,phase FROM hosting_frontend_activations WHERE service_id=:service ORDER BY id DESC LIMIT 1");$q->execute(['service'=>$context['service_id']]);$previous=$q->fetch(PDO::FETCH_ASSOC);
            if (isset($context['reproof_of'])) {
                if (!$previous||(int)$previous['id']!==$context['reproof_of']['activation_id']||$previous['phase']!=='accepted') { throw new RuntimeException('activation_reconciliation_required'); }
            } elseif ($previous!==false) { throw new RuntimeException('activation_reconciliation_required'); }
            $q=$pdo->prepare("INSERT INTO hosting_frontend_activations(service_id,job_id,attempt_id,phase,context_json) VALUES(:service,:job,:attempt,'prepared',:context)");
            $q->execute(['service'=>$context['service_id'],'job'=>$claim->jobId,'attempt'=>$claim->attemptId,'context'=>FrontendActivationLedger::json($context)]);
            $context['activation_id']=FrontendActivationLedger::id($pdo->lastInsertId());
            if (!isset($context['reproof_of'])) { $context['notice_activation_id']=$context['activation_id']; }
            $q=$pdo->prepare('UPDATE hosting_frontend_activations SET context_json=:context WHERE id=:id');$q->execute(['context'=>FrontendActivationLedger::json($context),'id'=>$context['activation_id']]);return $context;
        });
        // Any later failure leaves the durable phase. No automatic replay/cleanup.
        $this->outside();
        if ($this->mutation($claim)!==$authority
            ||$this->ledger->record((int)$context['activation_id'])['phase']!=='prepared') { throw new RuntimeException('activation_changed'); }
        $this->observer->hold($context);
        $context=ServiceLifecycleTransaction::run($pdo,(int)$context['service_id'],function(array $service) use($pdo,$context,$authority,$claim): array {
            $this->ledger->lockFence((int)$context['service_id']);
            if ($this->mutation($claim,true)!==$authority
                ||$this->ledger->record((int)$context['activation_id'])['phase']!=='prepared') { throw new RuntimeException('activation_changed'); }
            if ($context['epoch_before']>=PHP_INT_MAX) { throw new RuntimeException('activation_epoch_overflow'); }
            if (!isset($context['reproof_of'])) {
                $this->assertInitialPaymentReady((int)$context['service_id'], (int)$context['customer_id']);
                $q=$pdo->prepare("UPDATE services SET status='active' WHERE id=:service AND status='runtime_ready'");$q->execute(['service'=>$context['service_id']]);
                if ($q->rowCount()!==1) { throw new RuntimeException('activation_status'); }
            } elseif ($service['status']!=='active') { throw new RuntimeException('activation_status'); }
            $q=$pdo->prepare('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=:service');$q->execute(['service'=>$context['service_id']]);$epoch=FrontendActivationLedger::id($q->fetchColumn());
            if ($epoch!==$context['epoch_before']+(isset($context['reproof_of'])?0:1)) { throw new RuntimeException('activation_epoch_edge'); }
            $context['epoch_after']=$epoch;$q=$pdo->prepare("UPDATE hosting_frontend_activations SET phase='active-held',context_json=:context WHERE id=:id AND phase='prepared'");
            $q->execute(['context'=>FrontendActivationLedger::json($context),'id'=>$context['activation_id']]);if ($q->rowCount()!==1) { throw new RuntimeException('activation_phase'); }return $context;
        });
        $id=(int)$context['activation_id'];$this->guard($id);
        // Existing completed-origin refresh only; it cannot start/install a pool.
        $readiness=new class($this->observer) implements RootReadiness {
            public function __construct(private readonly FrontendActivationObserver $observer) {}
            public function refresh(int $jobId,int $attemptId): array { return $this->observer->refresh($jobId,$attemptId); }
        };
        $binding=(new ConditionalAdmissionAcceptance($pdo,$readiness,true,trialEntitlements:$this->trialEntitlements))->publish((int)$context['runtime_job_id'],(int)$context['runtime_attempt_id']);
        $context=ServiceLifecycleTransaction::run($pdo,(int)$context['service_id'],function(array $service) use($context,$binding,$id,$pdo): array {
            if ($this->ledger->current($id,true)!==$context) { throw new RuntimeException('activation_changed'); }
            $next=$context;$next['fpm_binding']=$binding;$this->ledger->acceptance($next,true);
            $q=$pdo->prepare("UPDATE hosting_frontend_activations SET context_json=:next WHERE id=:id AND phase='active-held' AND context_json=:before");
            $q->execute(['next'=>FrontendActivationLedger::json($next),'id'=>$id,'before'=>FrontendActivationLedger::json($context)]);
            if ($q->rowCount()!==1) { throw new RuntimeException('activation_phase'); }return $next;
        });
        $this->guard($id);$observation=$this->observer->observe($context);$this->receipt($context,$observation);
        $this->advance($id,'active-held','reproved',$observation);$this->check($id,$observation);
        $this->advance($id,'reproved','armed',$observation);$this->guard($id);
        if (!isset($context['reproof_of'])) { $this->assertInitialPaymentReady((int)$context['service_id'], (int)$context['customer_id']); }
        $proof=$this->observer->publish($context,$observation);$this->receipt($context,$proof);
        $expectedProof=$observation;$expectedProof['purpose']='serving-frontend-v2';
        if ($proof!==$expectedProof) { throw new RuntimeException('activation_arm_changed'); }
        $this->check($id,$proof);$this->advance($id,'armed','proof-published',$proof);
        $this->check($id,$proof);$this->advance($id,'proof-published','accepted',$proof);
        $this->check($id,$proof);
        // Own transaction; supersession can race this postcheck. Historical exact
        // completion is allowed, but never grants stale delivery or notice.
        if (!$this->app->queue()->complete($claim->jobId,$claim->attemptId)) { throw new RuntimeException('activation_completion'); }
        $this->releaseNotice($id);return ['activation_id'=>$id,'public_delivery'=>'accepted'];
    }
    /** Exact database claim selects the mode, never caller-supplied flags.
     * @return array<string,int|string|null>
     */
    private function mutation(ClaimedJobAttempt $claim,bool $locked=false): array
    {
        $reader=new CurrentFrontendPublicationAuthority($this->app->db()->pdo(),$this->trialEntitlements);$row=$reader->claim($claim->jobId,$claim->attemptId,$locked);
        $payload=(new CurrentFpmAuthority($this->app->db()->pdo(),$this->trialEntitlements))->claimedPayload($row);
        return isset($payload['previous_activation_id'])?$this->ledger->reproofAuthority($claim->jobId,$claim->attemptId,$locked):$reader->current($claim->jobId,$claim->attemptId,$locked);
    }
    /** Paid raw hosting cannot enter initial public serving without its first-coverage clock. */
    private function assertInitialBillingAvailable(int $serviceId): bool
    {
        $required = RawHostingAvailabilityBilling::requiresFirstCoverage($this->app->db()->pdo(), $serviceId);
        if ($required && $this->rawBilling === null) {
            throw new RuntimeException('raw_hosting_activation_billing_unavailable');
        }
        return $required;
    }

    private function assertInitialPaymentReady(int $serviceId, int $customerId): void
    {
        if ($this->assertInitialBillingAvailable($serviceId)) {
            $this->rawBilling?->assertPendingInvoice($this->app->db()->pdo(), $serviceId, $customerId);
        }
    }

    private function renewalObserver(): FrontendObservationRenewal
    {
        $this->outside();if (!$this->observer instanceof FrontendObservationRenewal) { throw new RuntimeException('activation_renewal_unavailable'); }return $this->observer;
    }
    /** Validate the runtime provider boundary; PHPDoc shapes are not enforced by PHP.
     * @param array<mixed> $sample
     * @return array{boot_id:string,now_ns:int}
     */
    private function validateRenewalSample(array $sample): array
    {
        if (array_keys($sample)!==['boot_id','now_ns']||!is_string($sample['boot_id'])||!is_int($sample['now_ns'])) {
            throw new RuntimeException('activation_renewal_lease');
        }
        return $sample;
    }
    /** @param array<mixed> $context
     * @param array<mixed> $receipt
     * @param array<mixed> $lease
     */
    private function validateLease(array $context,array $receipt,array $lease): void
    {
        $keys=array_keys($lease);sort($keys);$sample=$this->validateRenewalSample($this->renewalObserver()->renewalSample());
        if ($keys!==['boot_id','context_sha256','expires_ns','generation','observed_ns','purpose','receipt_sha256','sequence','version']||$lease['version']!==1||$lease['purpose']!=='frontend-observation-renewal'
            ||$lease['context_sha256']!==hash('sha256',FrontendActivationLedger::json($context))||$lease['receipt_sha256']!==hash('sha256',FrontendActivationLedger::json($receipt))
            ||$lease['generation']!==$context['pins']['generation']||!is_int($lease['sequence'])||$lease['sequence']<1
            ||!is_string($lease['boot_id'])||preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/D',$lease['boot_id'])!==1
            ||$sample['boot_id']!==$lease['boot_id']
            ||!is_int($lease['observed_ns'])||!is_int($lease['expires_ns'])||!($lease['observed_ns']>0&&$lease['observed_ns']<=$sample['now_ns']&&$sample['now_ns']<$lease['expires_ns'])
            ||$lease['expires_ns']-$lease['observed_ns']!==5000000000) { throw new RuntimeException('activation_renewal_lease'); }
    }
    /** Observation-only capability over accepted completed state. No rendering,
     * config/service effects, SQL acceptance refresh, new generation or notice.
     */
    public function renew(int $id): int
    {
        $observer=$this->renewalObserver();$this->ledger->assertSchema();$context=$this->guard($id,true);$row=$this->ledger->record($id);
        if ($row['phase']!=='accepted'||$row['renewal_state']!=='clear') { throw new RuntimeException('activation_renewal_reconciliation'); }
        $receipt=FrontendActivationLedger::decode($row['receipt_json']);$oldSequence=FrontendActivationLedger::counter($row['lease_sequence']);
        if ($oldSequence>=PHP_INT_MAX||($receipt['purpose']??null)!=='serving-frontend-v2') { throw new RuntimeException('activation_renewal_overflow'); }
        $sequence=$oldSequence+1;
        // The old lease may be expired. This provider must independently observe
        // every current condition and same accepted boot; it cannot replay it.
        $lease=$observer->observeRenewal($context,$receipt,$sequence);$this->validateLease($context,$receipt,$lease);
        if ($lease['sequence']!==$sequence) { throw new RuntimeException('activation_renewal_sequence'); }
        if ($oldSequence>0) {
            $prior=FrontendActivationLedger::decode($row['lease_json']);
            if ($lease['boot_id']!==$prior['boot_id']||$lease['observed_ns']<=$prior['observed_ns']) { throw new RuntimeException('activation_renewal_replay'); }
        }
        $pdo=$this->app->db()->pdo();ServiceLifecycleTransaction::run($pdo,(int)$context['service_id'],function(array $service) use($pdo,$id,$context,$row,$sequence,$lease): void {
            if ($this->ledger->current($id,true,true)!==$context||$this->ledger->record($id)!==$row) { throw new RuntimeException('activation_renewal_changed'); }
            $q=$pdo->prepare("UPDATE hosting_frontend_activations SET renewal_state='pending',lease_sequence=:next,lease_json=:lease WHERE id=:id AND phase='accepted' AND renewal_state='clear' AND lease_sequence=:before");
            $q->execute(['next'=>$sequence,'lease'=>FrontendActivationLedger::json($lease),'id'=>$id,'before'=>$row['lease_sequence']]);if ($q->rowCount()!==1) { throw new RuntimeException('activation_renewal_changed'); }
        });
        $this->renewalPending($id,$sequence,$context,$lease);$this->validateLease($context,$receipt,$lease);
        $observer->publishRenewal($context,$receipt,$lease);
        $this->renewalPending($id,$sequence,$context,$lease);$this->validateLease($context,$receipt,$lease);$observer->assertRenewalCurrent($context,$receipt,$lease);
        $this->renewalPending($id,$sequence,$context,$lease);
        ServiceLifecycleTransaction::run($pdo,(int)$context['service_id'],function(array $service) use($pdo,$id,$context,$sequence,$lease): void {
            if ($this->ledger->current($id,true,true,$sequence)!==$context) { throw new RuntimeException('activation_renewal_changed'); }
            $q=$pdo->prepare("UPDATE hosting_frontend_activations SET renewal_state='clear' WHERE id=:id AND phase='accepted' AND renewal_state='pending' AND lease_sequence=:sequence AND lease_json=:lease");
            $q->execute(['id'=>$id,'sequence'=>$sequence,'lease'=>FrontendActivationLedger::json($lease)]);if ($q->rowCount()!==1) { throw new RuntimeException('activation_renewal_changed'); }
        });
        $this->check($id,$receipt,true);return $sequence;
    }
    /** @param array<mixed> $context
     * @param array<mixed> $lease
     */
    private function renewalPending(int $id,int $sequence,array $context,array $lease): void
    {
        $this->outside();$row=$this->ledger->record($id);
        if ($this->ledger->current($id,false,true,$sequence)!==$context||$row['renewal_state']!=='pending'||FrontendActivationLedger::counter($row['lease_sequence'])!==$sequence
            ||$row['lease_json']!==FrontendActivationLedger::json($lease)) { throw new RuntimeException('activation_renewal_changed'); }
    }
    private function outside(): void
    {
        if ($this->app->db()->pdo()->inTransaction()) { throw new RuntimeException('activation_snapshot'); }$this->observer->assertAvailable();
    }
    /** @return array<mixed> */
    private function guard(int $id,bool $completed=false): array { $this->outside();return $this->ledger->current($id,false,$completed); }
    /** @param array<mixed> $context
     * @param array<mixed> $receipt
     */
    private function receipt(array $context,array $receipt): void
    {
        $keys=array_keys($receipt);sort($keys);
        if ($keys!==['artifact_sha256','context_sha256','generation','manifest_sha256','purpose','version']||$receipt['version']!==2
            ||!in_array($receipt['purpose'],['observed-frontend-v2','serving-frontend-v2'],true)||$receipt['context_sha256']!==hash('sha256',FrontendActivationLedger::json($context))||$receipt['generation']!==$context['pins']['generation']) { throw new RuntimeException('activation_receipt'); }
        FrontendActivationLedger::sha($receipt['artifact_sha256']);FrontendActivationLedger::sha($receipt['manifest_sha256']);
        $this->outside();$this->observer->assertCurrent($context,$receipt);
    }
    /** @param array<mixed> $receipt */
    private function check(int $id,array $receipt,bool $completed=false): void
    {
        $before=$this->guard($id,$completed);$this->receipt($before,$receipt);$row=$this->ledger->record($id);$sequence=FrontendActivationLedger::counter($row['lease_sequence']);
        if ($sequence>0) {
            $lease=FrontendActivationLedger::decode($row['lease_json']);$this->validateLease($before,$receipt,$lease);
            if ($lease['sequence']!==$sequence) { throw new RuntimeException('activation_renewal_sequence'); }$this->renewalObserver()->assertRenewalCurrent($before,$receipt,$lease);
            if ($this->ledger->record($id)!==$row) { throw new RuntimeException('activation_renewal_changed'); }
        }
        if ($this->guard($id,$completed)!==$before) { throw new RuntimeException('activation_changed'); }
    }
    /** @param array<mixed> $receipt */
    private function advance(int $id,string $before,string $after,array $receipt): void
    {
        $context=$this->guard($id);ServiceLifecycleTransaction::run($this->app->db()->pdo(),(int)$context['service_id'],function(array $service) use($id,$context,$before,$after,$receipt): void {
            if ($this->ledger->current($id,true)!==$context) { throw new RuntimeException('activation_changed'); }
            $this->ledger->phase($id,$before,$after,$receipt);
            // The accepted receipt is the public admission edge, even while its
            // exact queue attempt is running. Make first coverage durable at
            // that edge, not in the later queue/notification transactions.
            if ($before==='proof-published'&&$after==='accepted'
                &&$context['notice_activation_id']===$id&&!isset($context['reproof_of'])) {
                if ($this->assertInitialBillingAvailable((int)$context['service_id'])) {
                    $this->rawBilling?->start($this->app->db()->pdo(),$service,(int)$context['customer_id'],$id);
                }
            }
        });
    }
    public function releaseNotice(int $id): void
    {
        $context=$this->guard($id,true);$row=$this->ledger->record($id);
        if ($row['phase']!=='accepted') { throw new RuntimeException('activation_not_accepted'); }
        $proof=FrontendActivationLedger::decode($row['receipt_json']);if (($proof['purpose']??null)!=='serving-frontend-v2') { throw new RuntimeException('activation_proof'); }$this->check($id,$proof,true);
        ServiceLifecycleTransaction::run($this->app->db()->pdo(),(int)$context['service_id'],function(array $service) use($id,$context): void {
            if ($this->ledger->current($id,true,true)!==$context||$this->ledger->record($id)['phase']!=='accepted') { throw new RuntimeException('activation_notice_revoked'); }
            $q=$this->app->db()->pdo()->prepare('UPDATE hosting_frontend_activations SET notified=1 WHERE id=:id AND phase=:phase AND notified=0');$q->execute(['id'=>$id,'phase'=>'accepted']);
            if ($q->rowCount()===1) {
                $notice=$this->notice($context);
                $noticeId=(int)$context['notice_activation_id'];$pdo=$this->app->db()->pdo();
                $q=$pdo->prepare('SELECT status,payload_json FROM hosting_frontend_activation_notices WHERE activation_id=:id');$q->execute(['id'=>$noticeId]);$old=$q->fetch(PDO::FETCH_ASSOC);
                if (!$old) {
                    $q=$pdo->prepare("INSERT INTO hosting_frontend_activation_notices(activation_id,status,payload_json) VALUES(:id,'pending',:payload)");$q->execute(['id'=>$noticeId,'payload'=>FrontendActivationLedger::json($notice)]);
                } elseif ($old['status']==='pending') {
                    $q=$pdo->prepare("UPDATE hosting_frontend_activation_notices SET payload_json=:payload WHERE activation_id=:id AND status='pending' AND payload_json=:before");
                    $q->execute(['id'=>$noticeId,'payload'=>FrontendActivationLedger::json($notice),'before'=>$old['payload_json']]);if ($q->rowCount()!==1&&$old['payload_json']!==FrontendActivationLedger::json($notice)) { throw new RuntimeException('activation_notice_reconciliation'); }
                } elseif ($old['status']!=='sent') { throw new RuntimeException('activation_notice_reconciliation'); }
            }
        });
    }
    /** Exact routing/identity/message body is derived from current context only.
     * @param array<mixed> $context
     * @return array<mixed>
     */
    private function notice(array $context): array
    {
        return ['activation_id'=>$context['activation_id'],'notice_activation_id'=>$context['notice_activation_id'],'context_sha256'=>hash('sha256',FrontendActivationLedger::json($context)),'event'=>'service.delivery_accepted',
            'service_id'=>$context['service_id'],'customer_id'=>$context['customer_id'],'job_id'=>$context['job_id'],'attempt_id'=>$context['attempt_id'],'intent_epoch'=>$context['epoch_after'],
            'message'=>'Public delivery was accepted for this activation; later holds and health changes may affect availability.'];
    }
    /** Stable outbox key resolves through immutable history to latest activation. */
    private function noticeTarget(int $id): int
    {
        $hint=FrontendActivationLedger::decode($this->ledger->historical($id)['context_json']);$root=(int)($hint['notice_activation_id']??$hint['activation_id']);
        $initial=FrontendActivationLedger::decode($this->ledger->historical($root)['context_json']);
        if ($hint['service_id']!==$initial['service_id']||$hint['customer_id']!==$initial['customer_id']) { throw new RuntimeException('activation_notice_binding'); }
        $q=$this->app->db()->pdo()->prepare('SELECT id,context_json FROM hosting_frontend_activations WHERE service_id=:service ORDER BY id DESC LIMIT 1');$q->execute(['service'=>$initial['service_id']]);$latest=$q->fetch(PDO::FETCH_ASSOC);
        if (!$latest) { throw new RuntimeException('activation_notice_binding'); }$context=FrontendActivationLedger::decode($latest['context_json']);
        if ($context['notice_activation_id']!==$root) { throw new RuntimeException('activation_notice_binding'); }return (int)$latest['id'];
    }
    /** Explicit source outbox delivery. Never uses generic notification delivery.
     * A raced revocation after the last check cannot unsend a historical message.
     * Unknown sending outcomes stay sending; there is no automatic replay.
     */
    public function deliverNotice(int $id,?FrontendActivationNoticeSink $sink=null): void
    {
        $this->outside();$sink??=new UnavailableFrontendActivationNotice();$sink->assertAvailable();$id=$this->noticeTarget($id);
        $context=$this->guard($id,true);$proof=FrontendActivationLedger::decode($this->ledger->record($id)['receipt_json']);$this->check($id,$proof,true);
        $pdo=$this->app->db()->pdo();$noticeId=(int)$context['notice_activation_id'];$payload=ServiceLifecycleTransaction::run($pdo,(int)$context['service_id'],function(array $service) use($id,$noticeId,$context,$pdo): string {
            if ($this->ledger->current($id,true,true)!==$context||$this->ledger->record($id)['phase']!=='accepted') { throw new RuntimeException('activation_notice_revoked'); }
            $q=$pdo->prepare('SELECT status,payload_json FROM hosting_frontend_activation_notices WHERE activation_id=:id');$q->execute(['id'=>$noticeId]);$notice=$q->fetch(PDO::FETCH_ASSOC);
            if (!$notice||$notice['status']!=='pending') { throw new RuntimeException('activation_notice_reconciliation'); }
            $payload=(string)$notice['payload_json'];$value=FrontendActivationLedger::decode($payload);
            if ($value!==$this->notice($context)) { throw new RuntimeException('activation_notice_binding'); }
            $q=$pdo->prepare("UPDATE hosting_frontend_activation_notices SET status='sending' WHERE activation_id=:id AND status='pending' AND payload_json=:payload");$q->execute(['id'=>$noticeId,'payload'=>$payload]);
            if ($q->rowCount()!==1) { throw new RuntimeException('activation_notice_reconciliation'); }return $payload;
        });
        $this->check($id,$proof,true);$sink->assertAvailable();$sink->send(FrontendActivationLedger::decode($payload));
        // Historical send acknowledgement only: never changes service acceptance.
        $q=$pdo->prepare("UPDATE hosting_frontend_activation_notices SET status='sent' WHERE activation_id=:id AND status='sending' AND payload_json=:payload");$q->execute(['id'=>$noticeId,'payload'=>$payload]);
        if ($q->rowCount()!==1) { throw new RuntimeException('activation_notice_reconciliation'); }
    }
    /** Dormant v2 admission composition with fresh observer and SQL brackets.
     * $panelHost is fixed trusted composition, never an HTTP/protocol field.
     * @param array<mixed> $request
     * @return array<string,int|string>
     */
    public function admit(array $request,string $panelHost,int $frontendGeneration): array
    {
        $this->outside();$reader=new CurrentAdmissionAuthority($this->app->db()->pdo(),$panelHost);$before=$reader->currentActivated($request);
        $id=FrontendActivationLedger::id($before['activation_id']);$row=$this->ledger->record($id);$proof=FrontendActivationLedger::decode($row['receipt_json']);
        if (($proof['purpose']??null)!=='serving-frontend-v2'||$frontendGeneration<1||$proof['generation']!==$frontendGeneration) { throw new RuntimeException('activation_proof'); }
        $this->check($id,$proof,$before['activation_claim_status']==='completed');
        if ($reader->currentActivated($request)!==$before) { throw new RuntimeException('activation_changed'); }return $before;
    }
    public function deliveryStatus(int $id): string
    {
        try { $context=$this->guard($id,true);$row=$this->ledger->record($id);if ($row['phase']!=='accepted') { return 'held'; }$this->check($id,FrontendActivationLedger::decode($row['receipt_json']),true);return 'accepted'; }
        catch (\Throwable) { return 'held'; }
    }
}
if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) { fwrite(STDERR,"Frontend activation unavailable.\n");exit(78); }
