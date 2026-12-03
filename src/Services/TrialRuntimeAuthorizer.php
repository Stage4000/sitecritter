<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use App\Hosting\HostingIntentChanged;
use PDO;

/** Fresh billing grant check in addition to existing claim, lifecycle and native authority checks. */
final class TrialRuntimeAuthorizer
{
    public function __construct(private readonly Application $app) {}

    /**
     * @param array<mixed> $expected
     * @param array<mixed>|null $payload Canonical current claimed payload, never HTTP fields.
     */
    public function assertCurrent(array $expected,string $operation,?int $jobId,?array $payload): void
    {
        // Revocation cleanup must remain possible after expiry/cancellation.
        if ($operation==='suspend') { return; }
        $enabled=$this->app->config('billing.signup_trials_enabled',false)===true;
        if ($enabled) { require_once dirname(__DIR__,2).'/native/trial-entitlement.php'; }
        $sql='SELECT s.id,s.customer_id,s.service_type,s.status,s.billing_status'.
            ($enabled?\SiteCritter\Native\TrialEntitlement::projectionSql():'').
            ' FROM services s'.($enabled?' JOIN customers c ON c.id=s.customer_id':'').' WHERE s.id=?';
        $query=$this->app->db()->pdo()->prepare($sql);$query->execute([(int)($expected['id']??0)]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (int)$row['customer_id']!==(int)($expected['customer_id']??0)
            || $row['service_type']!==($expected['service_type']??null)) {
            throw new HostingIntentChanged('Trial runtime tenant binding is unavailable or changed.');
        }
        // Settlement may turn the same service into an ordinary paid subscription.
        if (in_array($row['billing_status'],['paid','current'],true)) { return; }
        $marked=is_array($payload)&&array_key_exists('trial_terms_sha256',$payload);
        $trial=$row['billing_status']==='trialing'||str_starts_with((string)$row['billing_status'],'trial_');
        if (!$marked&&!$trial) { return; }
        if (!$enabled || $row['billing_status']!=='trialing' || $jobId===null || !$marked
            || $row['status']!==($expected['status']??null)
            || !\SiteCritter\Native\TrialEntitlement::allows($row['trial_entitlement_json']??null,(int)$row['id'],
                (int)$row['customer_id'],$jobId,$payload['trial_terms_sha256'])) {
            throw new HostingIntentChanged('Trial entitlement ended, was revoked or no longer matches this claimed intent.');
        }
    }
}
