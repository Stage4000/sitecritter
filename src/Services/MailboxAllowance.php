<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** Resolve an already owner-scoped email service against its saved billing terms. */
final class MailboxAllowance
{
    /**
     * The reservation path locks the service before calling with $reserve.
     * A read-only review must never take those locks. Null means the saved
     * allowance needs review, distinct from an included allowance of zero.
     *
     * @param array<mixed> $service
     */
    public static function confirmed(PDO $pdo, array $service, bool $reserve = false): ?int
    {
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        $customer = CustomerSupportGrants::id($service['customer_id'] ?? null);
        if ($id === null || $customer === null) { return null; }
        $slots = $service['purchased_mailbox_slots'] ?? null;
        $lock = $reserve && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        // One subscription per service. Follow the same lock order as billing.
        $query = $pdo->prepare('SELECT customer_id, billing_model, billing_unit_amount, billing_quantity,
            billing_interval, interval_count, current_amount, currency
            FROM subscriptions WHERE service_id=?' . ($lock ? ' FOR UPDATE' : ''));
        $query->execute([$id]);
        $terms = $query->fetch(PDO::FETCH_ASSOC);
        if (is_array($terms) && !self::matches($terms, $customer, $slots)) { return null; }

        // Explicit assignments (including imports without a subscription)
        // survive changes to the catalog. A plan maximum is never a purchase.
        if ($slots !== null) {
            $count = filter_var($slots, FILTER_VALIDATE_INT);
            return $count !== false && $count > 0 ? $count : null;
        }
        $plan = CustomerSupportGrants::id($service['plan_id'] ?? null);
        if ($plan === null) { return null; }
        $included = $pdo->prepare('SELECT email_accounts FROM plans WHERE id=?
            AND billing_model IS NULL AND billing_unit_amount IS NULL');
        $included->execute([$plan]);
        $count = filter_var($included->fetchColumn(), FILTER_VALIDATE_INT);
        return $count !== false && $count >= 0 ? $count : null;
    }

    /** @param array<mixed> $terms */
    private static function matches(array $terms, int $customer, mixed $slots): bool
    {
        if (CustomerSupportGrants::id($terms['customer_id']) !== $customer) { return false; }
        if ($slots === null) {
            return $terms['billing_model'] === null && $terms['billing_quantity'] === null
                && $terms['billing_unit_amount'] === null;
        }
        return self::purchasedRate($terms, $slots) !== null;
    }

    /**
     * Validate an owner-scoped subscription against the saved assignment, never today's plan.
     * @param array<mixed> $terms
     * @return array{unit:string, quantity:int, total:string}|null
     */
    public static function purchasedRate(array $terms, mixed $slots): ?array
    {
        if (($terms['billing_model'] ?? null) !== RecurringPrice::EMAIL) {
            return null;
        }
        try {
            $rate = RecurringPrice::forRenewal($terms);
            return $rate['quantity'] === RecurringPrice::seats($slots) ? $rate : null;
        } catch (RuntimeException) {
            return null;
        }
    }
}
