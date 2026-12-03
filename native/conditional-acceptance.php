<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use PDO;
use RuntimeException;

/** Trusted future root transport, not an HTTP request or worker-supplied proof.
 * Implementations must refresh through Lifecycle and validate current root lease,
 * boot and exact binding. No installation/credentials/production factory exists.
 */
interface RootReadiness
{
    /** @return array<string,int|string> */
    public function refresh(int $jobId,int $attemptId): array;
}

/** SQL half of a two-sided admission handoff. Execution stays unavailable by default. */
final class ConditionalAdmissionAcceptance
{
    /** The optional root is a trusted owned-fixture seam, never protocol/config input.
     * Production SQL bridge always uses the fixed native default.
     */
    public function __construct(private readonly PDO $pdo,private readonly RootReadiness $root,private readonly bool $enabled=false,
        private readonly string $sitesRoot='/var/lib/sitecritter/tenants',private readonly bool $trialEntitlements=false) {}

    private function rollbackActive(): void
    {
        // Reobserve server state: deadlock/uncertain commit may already end it.
        if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
    }

    /** @return array<string,int|string> */
    public function publish(int $jobId,int $attemptId): array
    {
        if (preg_match('~\A/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\z~D',$this->sitesRoot)!==1) { throw new RuntimeException('acceptance_unavailable'); }
        if (!$this->enabled||$this->pdo->inTransaction()||$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') { throw new RuntimeException('acceptance_unavailable'); }
        $trialTables=$this->trialEntitlements?",'signup_trial_enrollments','subscriptions','service_events'":'';
        $engines=$this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance'".$trialTables.") AND ENGINE='InnoDB'");
        if (!$engines||(int)$engines->fetchColumn()!==($this->trialEntitlements?11:8)) { throw new RuntimeException('acceptance_requires_innodb'); }
        $authority=new CurrentFpmAuthority($this->pdo,$this->trialEntitlements);
        $before=$authority->current($jobId,$attemptId,'refresh');
        if ($before['status']!=='completed'||$before['website_path']!==$this->sitesRoot.'/service-'.$before['service_id'].'/public') { throw new RuntimeException('acceptance_refused'); }
        // Root work is outside the transaction. Failure/uncertain commit does not
        // roll back root files. Every request still independently checks both sides.
        $binding=$this->root->refresh($jobId,$attemptId);
        $keys=array_keys($binding);sort($keys);
        if ($keys!==['attempt_id','customer_id','generation','hosts_sha256','intent_epoch','job_id','service_id','target_fingerprint']) { throw new RuntimeException('acceptance_binding'); }
        foreach (['service_id','customer_id','job_id','attempt_id','generation','intent_epoch'] as $key) {
            if (!is_int($binding[$key])||$binding[$key]<1) { throw new RuntimeException('acceptance_binding'); }
        }
        foreach (['target_fingerprint','hosts_sha256'] as $key) {
            if (!is_string($binding[$key])||preg_match('/\A[a-f0-9]{64}\z/D',$binding[$key])!==1) { throw new RuntimeException('acceptance_binding'); }
        }
        foreach (['service_id','customer_id','job_id','attempt_id','intent_epoch','hosts_sha256'] as $key) {
            if ($binding[$key]!==$before[$key]) { throw new RuntimeException('acceptance_binding'); }
        }
        $sid=$binding['service_id'];$cid=$binding['customer_id'];
        $fingerprint=hash('sha256',json_encode([$sid,$cid,$this->sitesRoot."/service-$sid/public",$this->sitesRoot."/service-$sid/data"],JSON_THROW_ON_ERROR));
        if ($binding['target_fingerprint']!==$fingerprint) { throw new RuntimeException('acceptance_binding'); }
        $this->pdo->beginTransaction();
        try {
            // Match lifecycle publication order: service before fence. No host I/O
            // occurs while these SQL locks are held.
            $q=$this->pdo->prepare('SELECT id FROM services WHERE id=:service FOR UPDATE');$q->execute(['service'=>$sid]);
            if ($q->fetchColumn()===false) { throw new RuntimeException('acceptance_revoked'); }
            $q=$this->pdo->prepare('SELECT intent_epoch,generation_floor FROM hosting_admission_fences WHERE service_id=:service FOR UPDATE');
            $q->execute(['service'=>$sid]);$fence=$q->fetch(PDO::FETCH_ASSOC);
            if (!$fence||(string)$fence['intent_epoch']!==(string)$binding['intent_epoch']||$authority->current($jobId,$attemptId,'refresh',true)!==$before) { throw new RuntimeException('acceptance_revoked'); }
            $q=$this->pdo->prepare('SELECT service_id,customer_id,job_id,attempt_id,generation,target_fingerprint,hosts_sha256,intent_epoch FROM hosting_admission_acceptance WHERE service_id=:service FOR UPDATE');
            $q->execute(['service'=>$sid]);$existing=$q->fetch(PDO::FETCH_ASSOC);
            $same=is_array($existing);
            foreach ($binding as $key=>$value) { if (!$existing||(string)$existing[$key]!== (string)$value) { $same=false; } }
            if ((string)$fence['generation_floor']===(string)$binding['generation']&&$same) { $this->pdo->commit();return $binding; }
            // Decimal comparison cannot wrap an unsigned SQL floor into PHP int.
            $floor=(string)$fence['generation_floor'];$generation=(string)$binding['generation'];
            if (strlen($floor)>strlen($generation)||(strlen($floor)===strlen($generation)&&strcmp($floor,$generation)>=0)) { throw new RuntimeException('acceptance_stale_generation'); }
            $q=$this->pdo->prepare('INSERT INTO hosting_admission_acceptance(service_id,customer_id,job_id,attempt_id,generation,target_fingerprint,hosts_sha256,intent_epoch)
                VALUES(:service_id,:customer_id,:job_id,:attempt_id,:generation,:target_fingerprint,:hosts_sha256,:intent_epoch)
                ON DUPLICATE KEY UPDATE customer_id=VALUES(customer_id),job_id=VALUES(job_id),attempt_id=VALUES(attempt_id),generation=VALUES(generation),target_fingerprint=VALUES(target_fingerprint),hosts_sha256=VALUES(hosts_sha256),intent_epoch=VALUES(intent_epoch)');
            $q->execute($binding);
            $q=$this->pdo->prepare('UPDATE hosting_admission_fences SET generation_floor=:generation WHERE service_id=:service');
            $q->execute(['generation'=>$binding['generation'],'service'=>$sid]);
            $this->pdo->commit();return $binding;
        } catch (\Throwable $error) {
            $this->rollbackActive();
            // No automatic replay of proof after deadlock/timeout or uncertain
            // commit. Retry the whole publish with fresh SQL and root refresh.
            throw $error;
        }
    }
}
