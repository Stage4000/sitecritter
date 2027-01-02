<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Support\SavedTimestamp;
use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Saved trial facts only. Loading billing pages must never preflight a runtime or request setup.
 * @psalm-api Used by the customer dashboard and account review templates.
 */
final readonly class CustomerTrialNotice
{
    private function __construct(
        private int $serviceId,
        public int $planId,
        public string $state,
        public DateTimeImmutable $end,
        public string $amount,
    ) {}

    /** @param array<mixed> $user */
    public static function forAccount(Application $app, array $user): ?self
    {
        if ($app->config('billing.signup_trials_enabled', false) !== true
            || ($user['roles'] ?? null) !== ['customer']
            || !PlatformSuperAdmin::isDirectSession() || $app->auth()->inCustomerSupport()) {
            return null;
        }
        $customer = PlatformSuperAdmin::id($user['customer_id'] ?? null);
        $actor = PlatformSuperAdmin::id($user['id'] ?? null);
        if ($customer === null || $actor === null) {
            return null;
        }

        try {
            // One enrollment per account. A converted trial belongs to ordinary invoice history.
            $query = $app->db()->pdo()->prepare("SELECT e.*, s.status AS service_status, s.billing_status,
                    sub.status AS subscription_status, sub.next_invoice_at, UTC_TIMESTAMP() AS observed_at
                FROM signup_trial_enrollments e
                JOIN services s ON s.id=e.service_id AND s.customer_id=e.customer_id
                    AND s.plan_id=e.plan_id AND s.service_type='website_hosting'
                JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=e.customer_id
                WHERE e.customer_id=? AND e.status IN ('pending','active','canceled')
                    AND e.converted_invoice_id IS NULL AND e.converted_at IS NULL");
            $query->execute([$customer]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            TrialCustomerActor::require($app, $customer, $actor, false);
            $terms = SignupTrialConversionTerms::accepted($row);
            $state = self::state($row);
            $end = SavedTimestamp::parse($terms['trial_ends_at']);
            if ($state === null || $end === null) {
                return null;
            }
            return new self((int) $row['service_id'], (int) $row['plan_id'],
                $state, $end, (string) $terms['paid_amount']);
        } catch (RuntimeException | \JsonException) {
            // A missing or unverifiable trial must not block access to the rest of the account.
            return null;
        }
    }

    /** @param array<mixed> $row */
    private static function state(array $row): ?string
    {
        if ($row['status'] === 'canceled') {
            return $row['billing_status'] === 'trial_canceled' && $row['subscription_status'] === 'canceled'
                && $row['canceled_at'] !== null && $row['next_invoice_at'] === null ? 'canceled' : null;
        }
        if ($row['billing_status'] !== 'trialing' || $row['subscription_status'] !== 'trialing'
            || $row['canceled_at'] !== null || $row['observed_at'] < $row['trial_starts_at']
            || $row['next_invoice_at'] !== $row['trial_ends_at']) {
            return null;
        }
        if ($row['observed_at'] >= $row['trial_ends_at']) {
            return 'ended';
        }
        return match (true) {
            $row['status'] === 'active' && $row['service_status'] === 'active' => 'active',
            $row['status'] === 'pending' => 'pending',
            default => 'review',
        };
    }

    /** The dashboard may have read its subscriptions on the other side of a cancellation. */
    public function forService(mixed $serviceId, mixed $status): ?self
    {
        $expected = $this->state === 'canceled' ? 'canceled' : 'trialing';
        return $this->serviceId === PlatformSuperAdmin::id($serviceId) && $status === $expected ? $this : null;
    }
}
