<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use PDO;
use PDOStatement;
use RuntimeException;

/** Reserve a single trial-aware intent after acceptance; never perform host effects here. */
final class TrialProvisioning
{
    public function __construct(private readonly Application $app) {}

    public function queue(int $customerId,int $planId,int $actorId,mixed $expectedTermsHash): int
    {
        if ($this->app->config('billing.signup_trials_enabled',false)!==true) {
            throw new RuntimeException('Signup trial provisioning is unavailable.');
        }
        if ($planId<1 || !is_string($expectedTermsHash) || preg_match('/\A[a-f0-9]{64}\z/D',$expectedTermsHash)!==1) {
            throw new RuntimeException('Review the accepted trial before requesting setup.');
        }
        TrialCustomerActor::require($this->app,$customerId,$actorId,false);
        $pdo=$this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql' || $pdo->inTransaction()) {
            throw new RuntimeException('Trial setup requires an available MySQL transaction.');
        }
        $read=$pdo->prepare('SELECT service_id,terms_sha256,provisioning_queued_at,status FROM signup_trial_enrollments WHERE customer_id=? AND plan_id=?');
        $read->execute([$customerId,$planId]);$before=$read->fetch(PDO::FETCH_ASSOC);
        if (!is_array($before) || $before['service_id']===null || !hash_equals((string)$before['terms_sha256'],$expectedTermsHash)) {
            throw new RuntimeException('The original accepted trial service is unavailable.');
        }
        if (!in_array($before['status'],['pending','active'],true)) {
            throw new RuntimeException('This trial is canceled or already converted.');
        }
        $serviceId=(int)$before['service_id'];$target=null;
        if ($before['provisioning_queued_at']===null) {
            $observed=$this->app->services()->forAdmin($serviceId);
            if ($observed===null || (int)$observed['customer_id']!==$customerId || (int)$observed['plan_id']!==$planId) {
                throw new RuntimeException('Trial service ownership changed.');
            }
            // Read-only runtime policy/paths check remains outside all database locks.
            $target=$this->app->hostingRuntime()->preflightTrial($observed);
        }
        if (!$pdo->beginTransaction()) { throw new RuntimeException('Trial setup transaction could not start.'); }
        try {
            $storage=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND ENGINE='InnoDB' AND TABLE_NAME IN ('customers','users','roles','user_roles','signup_trial_enrollments',
                    'services','subscriptions','service_events','jobs','audit_logs')");
            if (!$storage instanceof PDOStatement || (int)$storage->fetchColumn()!==10) {
                throw new RuntimeException('Trial setup requires transactional account and lifecycle storage.');
            }
            TrialCustomerActor::require($this->app,$customerId,$actorId,true);
            $read=$pdo->prepare('SELECT * FROM signup_trial_enrollments WHERE customer_id=? FOR UPDATE');
            $read->execute([$customerId]);$record=$read->fetch(PDO::FETCH_ASSOC);
            if (!is_array($record) || (int)$record['plan_id']!==$planId || (int)$record['service_id']!==$serviceId
                || !hash_equals((string)$record['terms_sha256'],$expectedTermsHash)
                || !in_array($record['status'],['pending','active'],true)
                || $record['canceled_at']!==null || $record['converted_at']!==null || $record['converted_invoice_id']!==null) {
                throw new RuntimeException('The accepted trial cannot request provisioning in its current state.');
            }
            $terms=SignupTrialConversionTerms::accepted($record);
            $clock=$pdo->query('SELECT UTC_TIMESTAMP()');
            if (!$clock instanceof PDOStatement || !is_string($now=$clock->fetchColumn())
                || $terms['trial_starts_at']>$now || $terms['trial_ends_at']<=$now) {
                throw new RuntimeException('This trial has not started or has already ended.');
            }
            $serviceQuery=$pdo->prepare('SELECT * FROM services WHERE id=? FOR UPDATE');$serviceQuery->execute([$serviceId]);
            $service=$serviceQuery->fetch(PDO::FETCH_ASSOC);
            if (!is_array($service) || (int)$service['customer_id']!==$customerId || (int)$service['plan_id']!==$planId
                || $service['service_type']!=='website_hosting' || $service['billing_status']!=='trialing'
                || $service['parent_hold_service_id']!==null || !in_array($service['suspension_reason'],[null,''],true)
                || ($target!==null && ($target->customerId!==$customerId || $target->serviceId!==$serviceId))) {
                throw new RuntimeException('Trial hosting is held or its tenant binding changed.');
            }
            $subscription=$pdo->prepare('SELECT * FROM subscriptions WHERE service_id=? FOR UPDATE');$subscription->execute([$serviceId]);
            $sub=$subscription->fetch(PDO::FETCH_ASSOC);
            if (!is_array($sub) || (int)$sub['customer_id']!==$customerId || $sub['status']!=='trialing'
                || $sub['current_amount']!==$terms['paid_amount'] || $sub['currency']!=='USD'
                || $sub['billing_interval']!=='month' || (int)$sub['interval_count']!==1
                || $sub['billing_model']!==null || $sub['billing_unit_amount']!==null || $sub['billing_quantity']!==null
                || $sub['activated_at']!==null || $sub['last_invoice_id']!==null
                || $sub['current_period_starts_at']!==$terms['trial_starts_at'] || $sub['current_period_ends_at']!==$terms['trial_ends_at']
                || $sub['next_invoice_at']!==$terms['trial_ends_at']) {
                throw new RuntimeException('Trial subscription no longer matches its accepted contract.');
            }
            $payload=['service_id'=>$serviceId,'expected_customer_id'=>$customerId,'trial_terms_sha256'=>$expectedTermsHash];
            if ($record['provisioning_queued_at']!==null) {
                $jobId=PlatformSuperAdmin::id($record['provisioning_job_id']);
                if ($jobId===null) { throw new RuntimeException('The recorded trial job is missing. Operator review is required.'); }
                $job=$pdo->prepare('SELECT type,payload_json FROM jobs WHERE id=? FOR UPDATE');$job->execute([$jobId]);$existing=$job->fetch(PDO::FETCH_ASSOC);
                if (!is_array($existing) || $existing['type']!=='service.provision'
                    || $existing['payload_json']!==json_encode($payload,JSON_THROW_ON_ERROR)) {
                    throw new RuntimeException('The recorded trial intent no longer matches its accepted grant.');
                }
                if (!$pdo->commit()) { throw new RuntimeException('Trial setup could not be confirmed.'); }
                return $jobId;
            }
            if ($record['status']!=='pending' || $record['provisioning_job_id']!==null || $service['status']!=='trial_pending' || $target===null) {
                throw new RuntimeException('Trial setup state requires operator review before adoption.');
            }
            $jobId=$this->app->queue()->dispatch('service.provision',$payload,$actorId);
            $grant=$pdo->prepare("UPDATE signup_trial_enrollments SET status='active',provisioning_job_id=?,
                provisioning_queued_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE customer_id=? AND status='pending'
                AND provisioning_job_id IS NULL AND provisioning_queued_at IS NULL");
            $grant->execute([$jobId,$customerId]);
            if ($grant->rowCount()!==1) { throw new RuntimeException('Trial provisioning grant could not be recorded.'); }
            $pdo->prepare("UPDATE services SET status='queued',updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$serviceId]);
            $pdo->prepare("INSERT INTO service_events(service_id,event_type,message,created_at)
                VALUES(?,'signup_trial_provisioning_queued','Trial setup queued under the accepted terms and lifecycle intent.',UTC_TIMESTAMP())")->execute([$serviceId]);
            $this->app->audit()->log($actorId,'billing.signup_trial_provisioning_queued','service',$serviceId,
                ['customer_id'=>$customerId,'job_id'=>$jobId,'terms_sha256'=>$expectedTermsHash]);
            if (!$pdo->commit()) { throw new RuntimeException('Trial setup could not be confirmed. Check its recorded state.'); }
            return $jobId;
        } catch (\Throwable $error) {
            self::rollbackIfOpen($pdo);throw $error;
        }
    }

    private static function rollbackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}
