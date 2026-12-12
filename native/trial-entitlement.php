<?php
declare(strict_types=1);
namespace SiteCritter\Native;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Pure SQL projection and validation. No entry point, credentials or application bootstrap. */
final class TrialEntitlement
{
    public const MAX_PROJECTION_BYTES = 32768;

    /**
     * Append to a trusted SELECT using service/customer aliases s/c. Callers opt
     * in only through trusted composition after accepting the trial policy/schema.
     * The global-domain form projects once, avoiding multiplication by inventory.
     */
    public static function projectionSql(bool $globalDomains = false): string
    {
        $projection = "(SELECT JSON_OBJECT(
            'customer_id',e.customer_id,'service_id',e.service_id,'plan_id',e.plan_id,'accepted_by',e.accepted_by,
            'offer_revision',e.offer_revision,'trial_days',e.trial_days,'paid_amount',CAST(e.paid_amount AS CHAR),
            'currency',e.currency,'terms_sha256',e.terms_sha256,'accepted_terms',e.accepted_terms,
            'accepted_at',CAST(e.accepted_at AS CHAR),'trial_starts_at',CAST(e.trial_starts_at AS CHAR),
            'trial_ends_at',CAST(e.trial_ends_at AS CHAR),'status',e.status,
            'converted_invoice_id',e.converted_invoice_id,'converted_at',e.converted_at,'canceled_at',e.canceled_at,
            'provisioning_job_id',e.provisioning_job_id,'provisioning_queued_at',CAST(e.provisioning_queued_at AS CHAR),
            'subscription_id',sub.id,'subscription_status',sub.status,'subscription_amount',CAST(sub.current_amount AS CHAR),
            'subscription_currency',sub.currency,'billing_interval',sub.billing_interval,'interval_count',sub.interval_count,
            'billing_model',sub.billing_model,'billing_unit_amount',sub.billing_unit_amount,'billing_quantity',sub.billing_quantity,
            'activated_at',sub.activated_at,'last_invoice_id',sub.last_invoice_id,
            'period_starts_at',CAST(sub.current_period_starts_at AS CHAR),'period_ends_at',CAST(sub.current_period_ends_at AS CHAR),
            'next_invoice_at',CAST(sub.next_invoice_at AS CHAR),'database_now',CAST(UTC_TIMESTAMP() AS CHAR),
            'service_billing_status',s.billing_status,'customer_status',c.status,
            'parent_hold_service_id',s.parent_hold_service_id,'suspension_reason',s.suspension_reason,
            'accepted_event',CAST(EXISTS(SELECT 1 FROM service_events se WHERE se.service_id=s.id AND se.event_type='signup_trial_accepted') AS UNSIGNED))
            FROM signup_trial_enrollments e JOIN subscriptions sub ON sub.service_id=e.service_id AND sub.customer_id=e.customer_id
            JOIN jobs trial_intent ON trial_intent.id=e.provisioning_job_id AND trial_intent.type='service.provision'
            WHERE e.customer_id=s.customer_id AND e.service_id=s.id AND e.plan_id=s.plan_id
                AND s.billing_status='trialing' AND OCTET_LENGTH(e.accepted_terms)<=8192)";
        if ($globalDomains) {
            $projection = 'CASE WHEN d.id=(SELECT MIN(trial_first_domain.id) FROM domains trial_first_domain) THEN '.$projection.' ELSE NULL END';
        }
        return ', '.$projection.' AS trial_entitlement_json ';
    }

    /** Independent native consumers never infer a grant from a billing-status string alone. */
    public static function allows(mixed $raw, int $serviceId, int $customerId, int $jobId, mixed $claimedTermsHash): bool
    {
        try {
            if ($serviceId<1 || $customerId<1 || $jobId<1 || !is_string($raw) || $raw==='' || strlen($raw)>self::MAX_PROJECTION_BYTES) {
                return false;
            }
            $row=json_decode($raw,true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
            if (!is_array($row)) { return false; }
            foreach (['converted_invoice_id','converted_at','canceled_at','billing_model','billing_unit_amount',
                'billing_quantity','activated_at','last_invoice_id','parent_hold_service_id'] as $key) {
                if (!array_key_exists($key,$row) || $row[$key]!==null) { return false; }
            }
            self::id($row['subscription_id']??null);
            if (($row['status']??null)!=='active' || ($row['subscription_status']??null)!=='trialing'
                || ($row['service_billing_status']??null)!=='trialing' || ($row['customer_status']??null)!=='active'
                || !array_key_exists('suspension_reason',$row) || !in_array($row['suspension_reason'],[null,''],true)
                || !in_array($row['accepted_event']??null,[1,'1'],true)
                || self::id($row['customer_id']??null)!==$customerId || self::id($row['service_id']??null)!==$serviceId
                || self::id($row['provisioning_job_id']??null)!==$jobId
                || ($row['currency']??null)!=='USD' || ($row['subscription_currency']??null)!=='USD'
                || ($row['billing_interval']??null)!=='month' || !in_array($row['interval_count']??null,[1,'1'],true)) { return false; }
            $amount=$row['paid_amount']??null;
            if (!is_string($amount) || preg_match('/\A(?:0|[1-9][0-9]{0,5})\.[0-9]{2}\z/D',$amount)!==1
                || $amount==='0.00' || ($row['subscription_amount']??null)!==$amount
                || !is_string($row['accepted_terms']??null) || strlen($row['accepted_terms'])>8192) { return false; }
            $accepted=json_decode($row['accepted_terms'],true,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
            if (!is_array($accepted)) { return false; }
            $days=self::id($row['trial_days']??null);
            if ($days>90) { return false; }
            $terms=['schema_version'=>1,'plan_id'=>self::id($row['plan_id']??null),
                'offer_revision'=>self::id($row['offer_revision']??null),
                'product_name'=>self::label($accepted['product_name']??null),'plan_name'=>self::label($accepted['plan_name']??null),
                'trial_days'=>$days,'paid_amount'=>$amount,'currency'=>'USD','billing_interval'=>'month',
                'interval_count'=>1,'conversion'=>'automatic_paid_billing'];
            $terms['terms_sha256']=hash('sha256',json_encode($terms,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            if (!is_string($row['terms_sha256']??null) || !hash_equals($terms['terms_sha256'],$row['terms_sha256'])
                || !is_string($claimedTermsHash) || !hash_equals($terms['terms_sha256'],$claimedTermsHash)) { return false; }
            $actor=self::id($accepted['actor_user_id']??null);
            if (!array_key_exists('accepted_by',$row) || ($row['accepted_by']!==null && self::id($row['accepted_by'])!==$actor)) { return false; }
            $start=self::time($row['accepted_at']??null);$end=$start->modify('+'.$days.' days');
            $now=self::time($row['database_now']??null);$queued=self::time($row['provisioning_queued_at']??null);
            $starts=$start->format('Y-m-d H:i:s');$ends=$end->format('Y-m-d H:i:s');
            if ($queued<$start || $queued>=$end || $queued>$now || $now<$start || $now>=$end) { return false; }
            foreach (['trial_starts_at','period_starts_at'] as $key) { if (($row[$key]??null)!==$starts) { return false; } }
            foreach (['trial_ends_at','period_ends_at','next_invoice_at'] as $key) { if (($row[$key]??null)!==$ends) { return false; } }
            $expected=$terms+['customer_id'=>$customerId,'actor_user_id'=>$actor,'accepted_paid_conversion'=>true,
                'accepted_at'=>$starts,'trial_starts_at'=>$starts,'trial_ends_at'=>$ends,'paid_billing_starts_at'=>$ends];
            // Preserve the canonical consent shape and compare its digest separately.
            if (array_keys($accepted)!==array_keys($expected)
                || !is_string($accepted['terms_sha256']??null)
                || !hash_equals($terms['terms_sha256'],$accepted['terms_sha256'])) { return false; }
            unset($accepted['terms_sha256'],$expected['terms_sha256']);
            return $accepted===$expected;
        } catch (\Throwable) { return false; }
    }

    private static function id(mixed $value): int
    {
        if ((!is_int($value)&&!is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1) {
            throw new RuntimeException('trial_entitlement_denied');
        }
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) { throw new RuntimeException('trial_entitlement_denied'); }
        return $id;
    }

    private static function label(mixed $value): string
    {
        // Native PHP runs without mbstring. UTF-8 regex counts code points here.
        if (!is_string($value) || strlen($value)>1020 || trim($value)===''
            || preg_match('/\A.{1,255}\z/usD',$value)!==1 || preg_match('/[\x00-\x1F\x7F]/',$value)!==0) {
            throw new RuntimeException('trial_entitlement_denied');
        }
        return $value;
    }

    private static function time(mixed $value): DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D',$value)!==1) {
            throw new RuntimeException('trial_entitlement_denied');
        }
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('UTC'));
        if ($date===false || $date->format('Y-m-d H:i:s')!==$value) { throw new RuntimeException('trial_entitlement_denied'); }
        return $date;
    }
}
