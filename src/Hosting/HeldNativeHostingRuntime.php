<?php
declare(strict_types=1);
namespace App\Hosting;
use Closure;
use RuntimeException;

/** Source integration only. No production factory/socket/activation or host I/O.
 * A future accepted transport must verify root peer, fixed socket and immutable
 * composition. Constructor callback/root seams are trusted fixtures/composition,
 * never request/configuration fields. Default remains unavailable.
 */
final class HeldNativeHostingRuntime implements BrokerOwnedHostingRuntime, TrialEntitledHostingRuntime
{
    private readonly ?Closure $transport;
    private readonly ?Closure $trialPolicy;
    public function __construct(?callable $transport=null,private readonly string $sitesRoot='/var/lib/sitecritter/tenants',?callable $trialPolicy=null)
    {
        $this->transport=$transport===null?null:Closure::fromCallable($transport);
        $this->trialPolicy=$trialPolicy===null?null:Closure::fromCallable($trialPolicy);
    }
    public function assertTrialPolicyAccepted(): void
    {
        // This verifier is a trusted constructor seam, never a request/env flag.
        if ($this->transport===null || $this->trialPolicy===null || ($this->trialPolicy)()!==true) {
            throw new RuntimeException('Trial-aware native policy has not been independently accepted.');
        }
    }
    public function capabilities(): RuntimeCapabilities
    {
        $available=$this->transport!==null;
        return new RuntimeCapabilities($available,$available,$available,false);
    }
    public function assertTarget(RuntimeTarget $target): void
    {
        if ($this->transport===null || $target->publicPath!==$this->sitesRoot.'/service-'.$target->serviceId.'/public'
            || $target->dataPath!==$this->sitesRoot.'/service-'.$target->serviceId.'/data') { throw new RuntimeException('Held native runtime destination is unavailable.'); }
    }
    public function reconcile(RuntimeTarget $target,string $state,string $operationId,?ClaimedJobAttempt $attempt=null): RuntimeReceipt
    {
        $this->assertTarget($target);
        $operation=match($state) { 'runtime_ready'=>'provision-held','suspended'=>'stop',default=>throw new RuntimeException('Held native runtime operation is unavailable.') };
        $intent=$operation==='stop'?'suspend':'provision';
        if ($attempt===null || $operationId!=='hosting:'.$target->serviceId.':'.$intent.':job-'.$attempt->jobId) {
            throw new HostingIntentChanged('Held native runtime requires the exact claimed attempt; manual reconciliation is unavailable.');
        }
        try {
            $request=json_encode(['version'=>1,'operation'=>$operation,'job_id'=>$attempt->jobId,'attempt_id'=>$attempt->attemptId],JSON_THROW_ON_ERROR)."\n";
            if ($this->transport===null) { throw new RuntimeException(); }
            $raw=($this->transport)($request);
            if (strlen($raw)>4096 || !str_ends_with($raw,"\n") || substr_count($raw,"\n")!==1) { throw new RuntimeException(); }
            $reply=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            if (!is_array($reply) || rtrim($raw,"\n")!==json_encode($reply,JSON_THROW_ON_ERROR)) { throw new RuntimeException(); }
            $keys=array_keys($reply);sort($keys);
            if ($keys!==['binding','status','version'] || $reply['version']!==1 || $reply['status']!=='confirmed' || !is_array($reply['binding'])) { throw new RuntimeException(); }
            $binding=$reply['binding'];$keys=array_keys($binding);sort($keys);
            if ($keys!==['attempt_id','customer_id','generation','hosts_sha256','intent_epoch','job_id','service_id','target_fingerprint']) { throw new RuntimeException(); }
            foreach (['job_id','attempt_id','service_id','customer_id','generation','intent_epoch'] as $key) {
                if (!is_int($binding[$key]) || $binding[$key]<1) { throw new RuntimeException(); }
            }
            foreach (['target_fingerprint','hosts_sha256'] as $key) {
                if (!is_string($binding[$key]) || preg_match('/\A[a-f0-9]{64}\z/D',$binding[$key])!==1) { throw new RuntimeException(); }
            }
            if ($binding['job_id']!==$attempt->jobId || $binding['attempt_id']!==$attempt->attemptId || $binding['service_id']!==$target->serviceId
                || $binding['customer_id']!==$target->customerId || !hash_equals($target->fingerprint(),$binding['target_fingerprint'])) { throw new RuntimeException(); }
            return new RuntimeReceipt($target->fingerprint(),$operationId,$state,true);
        } catch (\Throwable) { throw new RuntimeException('Held native runtime was not confirmed; inspect held state before retrying.'); }
    }
}
