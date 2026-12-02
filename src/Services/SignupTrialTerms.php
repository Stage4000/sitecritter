<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Immutable terms for a future website-trial enrollment.
 * The enrollment transaction must load/lock the current offer and authenticate
 * the actor. A terms hash detects changed choices; it is not authentication,
 * a payment mandate, or native-hosting admission.
 */
final readonly class SignupTrialTerms
{
    public const MAX_DAYS = 90;

    private function __construct(
        public int $planId,
        public int $offerRevision,
        public int $trialDays,
        public string $planName,
        public string $productName,
        public string $paidAmount,
    ) {}

    /** @param array<mixed> $plan Current authoritative plan/offer read, never submitted pricing. */
    public static function fromPlan(array $plan, int $trialDays, int $offerRevision): self
    {
        $id = PlatformSuperAdmin::id($plan['id'] ?? null);
        if ($id === null || $offerRevision < 1 || $trialDays < 1 || $trialDays > self::MAX_DAYS
            || ($plan['service_type'] ?? null) !== 'website_hosting'
            || !in_array($plan['plan_active'] ?? null, [1, '1', true], true)
            || !in_array($plan['product_active'] ?? null, [1, '1', true], true)
            || !in_array($plan['free_website_signup'] ?? 0, [0, '0', false], true)) {
            throw new RuntimeException('Choose an active paid website trial offer.');
        }
        $price = RecurringPrice::forOrder($plan, null);
        $planName = self::label($plan['name'] ?? null);
        $productName = self::label($plan['product_name'] ?? null);
        return new self($id, $offerRevision, $trialDays, $planName, $productName, $price['total']);
    }

    /** @return array<string,int|string> */
    public function snapshot(): array
    {
        $terms = [
            'schema_version'=>1, 'plan_id'=>$this->planId, 'offer_revision'=>$this->offerRevision,
            'product_name'=>$this->productName, 'plan_name'=>$this->planName,
            'trial_days'=>$this->trialDays, 'paid_amount'=>$this->paidAmount, 'currency'=>'USD',
            'billing_interval'=>'month', 'interval_count'=>1, 'conversion'=>'automatic_paid_billing',
        ];
        $terms['terms_sha256'] = hash('sha256', json_encode($terms,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $terms;
    }

    /** @return array<string,int|string|bool> A data record to persist atomically with enrollment. */
    public function accept(int $customerId, int $actorUserId, mixed $consent, mixed $expectedHash, DateTimeImmutable $at): array
    {
        $terms = $this->snapshot();
        if ($customerId < 1 || $actorUserId < 1 || $consent !== '1'
            || !is_string($expectedHash) || preg_match('/\A[a-f0-9]{64}\z/D', $expectedHash) !== 1
            || !hash_equals((string) $terms['terms_sha256'], $expectedHash)) {
            throw new RuntimeException('Review and explicitly accept the current trial and paid billing terms.');
        }
        $start = $at->setTimezone(new DateTimeZone('UTC'));
        $end = $start->modify('+' . $this->trialDays . ' days');
        return $terms + [
            'customer_id'=>$customerId, 'actor_user_id'=>$actorUserId, 'accepted_paid_conversion'=>true,
            'accepted_at'=>$start->format('Y-m-d H:i:s'), 'trial_starts_at'=>$start->format('Y-m-d H:i:s'),
            'trial_ends_at'=>$end->format('Y-m-d H:i:s'), 'paid_billing_starts_at'=>$end->format('Y-m-d H:i:s'),
        ];
    }

    private static function label(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 1020 || preg_match('//u', $value) !== 1
            || trim($value) === '' || mb_strlen($value, 'UTF-8') > 255
            || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new RuntimeException('The trial offer has invalid recorded names.');
        }
        return $value;
    }
}
