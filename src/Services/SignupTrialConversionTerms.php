<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Revalidate persisted consent before issuing the first paid trial invoice. */
final class SignupTrialConversionTerms
{
    /**
     * @param array<mixed> $enrollment
     * @return array<string,int|string|bool>
     */
    public static function accepted(array $enrollment): array
    {
        if (!is_string($enrollment['accepted_terms'] ?? null) || !array_key_exists('accepted_by', $enrollment)) {
            throw new RuntimeException('The recorded trial acceptance is invalid.');
        }
        try {
            $accepted = json_decode($enrollment['accepted_terms'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new RuntimeException('The recorded trial acceptance is invalid.', 0, $error);
        }
        if (!is_array($accepted)) { throw new RuntimeException('The recorded trial acceptance is invalid.'); }
        $customer = PlatformSuperAdmin::id($enrollment['customer_id'] ?? null);
        $plan = PlatformSuperAdmin::id($enrollment['plan_id'] ?? null);
        $actor = PlatformSuperAdmin::id($accepted['actor_user_id'] ?? null);
        $revision = PlatformSuperAdmin::id($enrollment['offer_revision'] ?? null);
        $days = PlatformSuperAdmin::id($enrollment['trial_days'] ?? null);
        $time = $enrollment['accepted_at'] ?? null;
        if ($customer === null || $plan === null || $actor === null || $revision === null || $days === null
            || !is_string($time) || preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $time) !== 1
            || ($enrollment['accepted_by'] !== null && PlatformSuperAdmin::id($enrollment['accepted_by']) !== $actor)) {
            throw new RuntimeException('The recorded trial acceptance does not match enrollment.');
        }
        $at = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time, new DateTimeZone('UTC'));
        if ($at === false || $at->format('Y-m-d H:i:s') !== $time) {
            throw new RuntimeException('The recorded trial acceptance time is invalid.');
        }
        // Reconstruct the original offer from recorded terms, never today's catalog.
        $terms = SignupTrialTerms::fromPlan([
            'id'=>$plan, 'plan_active'=>1, 'product_active'=>1, 'service_type'=>'website_hosting',
            'free_website_signup'=>0, 'price_monthly'=>$enrollment['paid_amount'] ?? null,
            'currency'=>$enrollment['currency'] ?? null, 'name'=>$accepted['plan_name'] ?? null,
            'product_name'=>$accepted['product_name'] ?? null,
        ], $days, $revision);
        $expected = $terms->accept($customer, $actor, '1', $enrollment['terms_sha256'] ?? null, $at);
        // Compare the canonical consent bytes without exposing digest prefix matches.
        // Keep numeric types and key order as strict as the original array comparison.
        $flags = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION;
        if (!hash_equals(json_encode($expected, $flags), json_encode($accepted, $flags))
            || ($enrollment['trial_starts_at'] ?? null) !== $expected['trial_starts_at']
            || ($enrollment['trial_ends_at'] ?? null) !== $expected['trial_ends_at']) {
            throw new RuntimeException('The recorded trial acceptance does not match its immutable terms.');
        }
        return $expected;
    }
}
