<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use PDO;
use RuntimeException;

if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) { fwrite(STDERR,"Frontend renewal unavailable.\n");exit(78); }

/** Trusted protected client composition only. No connector/CLI is registered. */
interface FrontendRenewalPeer
{
    public function assertAvailable(): void;
    /** @param array<string,int|string> $request
     * @return array<mixed>
     */
    public function exchange(array $request): array;
}
final class UnavailableFrontendRenewalPeer implements FrontendRenewalPeer
{
    public function assertAvailable(): void { throw new RuntimeException('frontend_renewal_peer_unavailable'); }
    public function exchange(array $request): array { $this->assertAvailable();return []; }
}

/** Keeps observation trust separate from the identity-only protected write path.
 * Missing real observations/client stays unavailable. This is not a producer.
 */
final class PeerFrontendActivationObserver implements FrontendActivationObserver,FrontendObservationRenewal
{
    private readonly FrontendRenewalPeer $peer;
    public function __construct(private readonly PDO $pdo,private readonly FrontendActivationObserver $observations,?FrontendRenewalPeer $peer=null)
    { $this->peer=$peer??new UnavailableFrontendRenewalPeer(); }
    private function renewal(): FrontendObservationRenewal
    {
        if (!$this->observations instanceof FrontendObservationRenewal) { throw new RuntimeException('activation_renewal_unavailable'); }return $this->observations;
    }
    public function assertAvailable(): void { $this->observations->assertAvailable();$this->peer->assertAvailable(); }
    public function refresh(int $jobId,int $attemptId): array { return $this->observations->refresh($jobId,$attemptId); }
    public function inputs(array $authority): array { return $this->observations->inputs($authority); }
    public function hold(array $context): void { $this->observations->hold($context); }
    public function observe(array $context): array { return $this->observations->observe($context); }
    public function publish(array $context,array $observation): array { return $this->observations->publish($context,$observation); }
    public function assertCurrent(array $context,array $receipt): void { $this->observations->assertCurrent($context,$receipt); }
    public function renewalSample(): array { return $this->renewal()->renewalSample(); }
    public function observeRenewal(array $context,array $receipt,int $sequence): array { return $this->renewal()->observeRenewal($context,$receipt,$sequence); }
    public function publishRenewal(array $context,array $receipt,array $lease): void { $this->invoke($context,$receipt,$lease,'frontend-renewal-write'); }
    public function assertRenewalCurrent(array $context,array $receipt,array $lease): void
    {
        $row=(new FrontendActivationLedger($this->pdo))->record((int)$context['activation_id']);
        $operation=match ($row['renewal_state']) { 'pending'=>'frontend-renewal-pending','clear'=>'frontend-renewal-current',default=>throw new RuntimeException('activation_renewal_reconciliation') };
        $this->invoke($context,$receipt,$lease,$operation);
    }
    /** @param array<mixed> $context
     * @param array<mixed> $receipt
     * @param array<mixed> $lease
     */
    private function invoke(array $context,array $receipt,array $lease,string $operation): void
    {
        if ($this->pdo->inTransaction()) { throw new RuntimeException('activation_snapshot'); }$this->peer->assertAvailable();
        $fields=['activation_id'=>$context['activation_id'],'job_id'=>$context['job_id'],'attempt_id'=>$context['attempt_id'],'sequence'=>$lease['sequence']];
        foreach ($fields as $value) { if (!is_int($value)||$value<1) { throw new RuntimeException('activation_renewal_request'); } }
        $projection=['version'=>1,'operation'=>$operation==='frontend-renewal-current'?'renewal-check':'renewal',...$fields];$ledger=new FrontendActivationLedger($this->pdo);
        $expected=['context'=>$context,'receipt'=>$receipt,'lease'=>$lease];if ($ledger->renewalState($projection)!==$expected) { throw new RuntimeException('activation_renewal_changed'); }
        $request=['version'=>1,'operation'=>$operation,...$fields];$reply=$this->peer->exchange($request);
        $binding=[...$request,'purpose'=>'frontend-renewal-confirmation','context_sha256'=>hash('sha256',FrontendActivationLedger::json($context)),
            'receipt_sha256'=>hash('sha256',FrontendActivationLedger::json($receipt)),'generation'=>$context['pins']['generation']];
        // Object member order is transport-independent; all values/types and the
        // complete key set are exact. No extra acceptance flags are permitted.
        ksort($reply);ksort($binding);
        if ($reply!==$binding||$ledger->renewalState($projection)!==$expected) { throw new RuntimeException('activation_renewal_peer_binding'); }
    }
}
