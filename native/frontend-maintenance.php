<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use App\Application;
use App\Hosting\ClaimedJobAttempt;
use App\Services\ServiceLifecycleTransaction;
use RuntimeException;

interface FrontendMaintenanceExecutor
{
    public function assertAvailable(): void;
    /** @return array<mixed> */
    public function publish(ClaimedJobAttempt $claim): array;
}
final class UnavailableFrontendMaintenance implements FrontendMaintenanceExecutor
{
    public function assertAvailable(): void { throw new RuntimeException('frontend_maintenance_unavailable'); }
    public function publish(ClaimedJobAttempt $claim): array { throw new RuntimeException('frontend_maintenance_unavailable'); }
}

/** Source-only queue/handler composition. No application scheduler or worker factory. */
final class FrontendMaintenance
{
    private readonly FrontendMaintenanceExecutor $executor;
    public function __construct(private readonly Application $app,?FrontendMaintenanceExecutor $executor=null) { $this->executor=$executor??new UnavailableFrontendMaintenance(); }
    public function enqueue(int $serviceId,ClaimedJobAttempt $origin): int
    {
        $this->executor->assertAvailable();
        return ServiceLifecycleTransaction::run($this->app->db()->pdo(),$serviceId,function(array $service) use($serviceId,$origin): int {
            $pdo=$this->app->db()->pdo();$snapshot=(new CurrentFpmAuthority($pdo))->current($origin->jobId,$origin->attemptId,'refresh',true);
            if ($service['status']!=='runtime_ready'||$snapshot['type']!=='service.provision'||$snapshot['status']!=='completed'
                ||$snapshot['service_id']!==$serviceId||$snapshot['customer_id']!==(int)$service['customer_id']) { throw new RuntimeException('frontend_maintenance_origin'); }
            $q=$pdo->prepare('SELECT builder_enrolled FROM websites WHERE service_id=:id');$q->execute(['id'=>$serviceId]);$builder=$q->fetchColumn();
            if (!in_array($builder,[0,'0'],true)) { throw new RuntimeException('frontend_maintenance_builder'); }
            $q=$pdo->prepare("SELECT id FROM jobs WHERE type='service.frontend_publish' AND status IN ('queued','running') AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.service_id')) AS UNSIGNED)=:id");$q->execute(['id'=>$serviceId]);
            if ($q->fetchColumn()!==false) { throw new RuntimeException('frontend_maintenance_already_pending'); }
            // This new job family intentionally does not become FPM start/stop
            // intent. Explicit epoch revocation is part of this owned transaction.
            $q=$pdo->prepare('UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1 WHERE service_id=:id AND intent_epoch=:epoch AND intent_epoch<9223372036854775807');
            $q->execute(['id'=>$serviceId,'epoch'=>$snapshot['intent_epoch']]);
            if ($q->rowCount()!==1) { throw new RuntimeException('frontend_maintenance_epoch'); }
            return $this->app->queue()->dispatch('service.frontend_publish',['service_id'=>$serviceId,'expected_customer_id'=>(int)$service['customer_id'],
                'origin_job_id'=>$origin->jobId,'origin_attempt_id'=>$origin->attemptId,'intent_epoch'=>(int)$snapshot['intent_epoch']+1]);
        });
    }
    /** A new real claim authorizes reproof; completed predecessor is readonly.
     * Epoch rotation is explicit, not skipped because service is already active.
     */
    public function enqueueReproof(int $serviceId,int $previousActivationId): int
    {
        $this->executor->assertAvailable();$pdo=$this->app->db()->pdo();(new FrontendActivationLedger($pdo))->assertSchema();
        return ServiceLifecycleTransaction::run($pdo,$serviceId,function(array $service) use($serviceId,$previousActivationId,$pdo): int {
            $ledger=new FrontendActivationLedger($pdo);$ledger->lockFence($serviceId);$base=$ledger->reproofBase($previousActivationId,true);$origin=$base['origin'];
            if ($service['status']!=='active'||$origin['service_id']!==$serviceId||$origin['intent_epoch']<=$base['context']['epoch_after']) { throw new RuntimeException('activation_reproof_not_revoked'); }
            $q=$pdo->prepare("SELECT id FROM jobs WHERE type='service.frontend_publish' AND status IN ('queued','running') AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.service_id')) AS UNSIGNED)=:id");$q->execute(['id'=>$serviceId]);
            if ($q->fetchColumn()!==false) { throw new RuntimeException('frontend_maintenance_already_pending'); }
            $q=$pdo->prepare('UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1 WHERE service_id=:id AND intent_epoch=:epoch AND intent_epoch<9223372036854775807');$q->execute(['id'=>$serviceId,'epoch'=>$origin['intent_epoch']]);
            if ($q->rowCount()!==1) { throw new RuntimeException('frontend_maintenance_epoch'); }
            return $this->app->queue()->dispatch('service.frontend_publish',['service_id'=>$serviceId,'expected_customer_id'=>$origin['customer_id'],
                'origin_job_id'=>$origin['job_id'],'origin_attempt_id'=>$origin['attempt_id'],'intent_epoch'=>$origin['intent_epoch']+1,'mode'=>'reproof','previous_activation_id'=>$previousActivationId]);
        });
    }
    /** No completion/status activation here. Future worker must complete only the
     * exact claim; uncertain executor outcomes require explicit reconciliation.
     * @param array<mixed> $job
     * @return array<mixed>
     */
    public function handle(array $job): array
    {
        $this->executor->assertAvailable();$claim=ClaimedJobAttempt::fromJob($job);
        if ($claim===null||($job['type']??null)!=='service.frontend_publish') { throw new RuntimeException('frontend_maintenance_claim'); }
        $pdo=$this->app->db()->pdo();$reader=new CurrentFrontendPublicationAuthority($pdo);$before=$reader->current($claim->jobId,$claim->attemptId);
        $expected=['service_id'=>$before['service_id'],'expected_customer_id'=>$before['customer_id'],'origin_job_id'=>$before['runtime_job_id'],
            'origin_attempt_id'=>$before['runtime_attempt_id'],'intent_epoch'=>$before['intent_epoch']];
        if (($job['payload']??null)!==$expected) { throw new RuntimeException('frontend_maintenance_payload'); }
        $result=$this->executor->publish($claim);$keys=array_keys($result);sort($keys);
        if ($keys!==['activation_allowed','generation','manifest_sha256','serving_proof']||$result['activation_allowed']!==false||$result['serving_proof']!==null
            ||!is_int($result['generation'])||$result['generation']<1||!is_string($result['manifest_sha256'])||preg_match('/\A[a-f0-9]{64}\z/D',$result['manifest_sha256'])!==1) { throw new RuntimeException('frontend_maintenance_result'); }
        ServiceLifecycleTransaction::run($pdo,(int)$before['service_id'],function(array $service) use($reader,$before,$claim,$result): void {
            if ($reader->current($claim->jobId,$claim->attemptId,true)!==$before||$service['status']!=='runtime_ready') { throw new RuntimeException('frontend_maintenance_superseded'); }
            $this->app->audit()->log(null,'frontend.disabled_generation','service',(int)$before['service_id'],['job_id'=>$claim->jobId,'attempt_id'=>$claim->attemptId,'generation'=>$result['generation'],'public_delivery'=>'held']);
        });
        return $result;
    }
}
if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) { fwrite(STDERR,"Frontend maintenance factory unavailable.\n");exit(78); }
