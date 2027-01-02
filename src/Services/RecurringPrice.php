<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class RecurringPrice
{
    public const EMAIL = 'email_per_inbox_month';
    public const DOMAIN = 'domain_annual';
    public const MAX_SEATS = 1000;
    public const MAX_INVOICE_CENTS = 99_999_999;

    public static function seats(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]{0,3}\z/D', (string) $value) !== 1
            || (int) $value > self::MAX_SEATS) {
            throw new RuntimeException('Choose a valid number of inboxes.');
        }
        return (int) $value;
    }

    /** @return array{unit:string, quantity:int, total:string} */
    public static function line(mixed $amount, mixed $currency, int $quantity): array
    {
        $unit = UsdAmount::minorUnits($amount, $currency);
        if ($quantity < 1 || $quantity > intdiv(self::MAX_INVOICE_CENTS, $unit)) {
            throw new RuntimeException('The total exceeds the supported invoice amount.');
        }
        $cents = $unit * $quantity;
        return ['unit' => UsdAmount::decimal($amount, $currency), 'quantity' => $quantity,
            'total' => intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT)];
    }

    /**
     * @param array<mixed> $plan
     * @return array{unit:string, quantity:int, total:string}
     */
    public static function forOrder(array $plan, mixed $quantity): array
    {
        if (($plan['service_type'] ?? null) === 'domain_service') {
            throw new RuntimeException('Order a domain from your website’s domain tools. Standalone domain checkout is not available.');
        }

        if (($plan['billing_model'] ?? null) === self::EMAIL && ($plan['service_type'] ?? null) === 'email_service') {
            $seats = self::seats($quantity);
            if ($seats > self::seats($plan['email_accounts'] ?? null)) {
                throw new RuntimeException('The number of inboxes exceeds this plan’s limit.');
            }
            return self::line($plan['billing_unit_amount'] ?? null, $plan['currency'], $seats);
        }

        if (($plan['billing_model'] ?? null) !== null || ($plan['billing_unit_amount'] ?? null) !== null || $quantity !== null) {
            throw new RuntimeException('This plan does not support inbox quantity pricing.');
        }
        return self::line($plan['price_monthly'], $plan['currency'], 1);
    }

    /**
     * @param array<mixed> $subscription
     * @return array{unit:string, quantity:int, total:string}
     */
    public static function forServiceRenewal(array $subscription): array
    {
        $price = self::forRenewal($subscription);
        if (($subscription['billing_model'] ?? null) === self::EMAIL) {
            if (($subscription['service_type'] ?? null) !== 'email_service'
                || $price['quantity'] !== self::seats($subscription['purchased_mailbox_slots'] ?? null)) {
                throw new RuntimeException('Subscription quantity does not match purchased inboxes.');
            }
        } elseif (isset($subscription['purchased_mailbox_slots'])) {
            throw new RuntimeException('Purchased inboxes require a per-inbox subscription.');
        }
        return $price;
    }

    /**
     * @param array<mixed> $subscription
     * @return array{unit:string, quantity:int, total:string}
     */
    public static function forRenewal(array $subscription): array
    {
        $model = $subscription['billing_model'] ?? null;
        $unit = $subscription['billing_unit_amount'] ?? null;
        $quantity = $subscription['billing_quantity'] ?? null;
        if ($model === null && $unit === null && $quantity === null) {
            return self::line($subscription['current_amount'], $subscription['currency'], 1);
        }
        if ($model !== self::EMAIL || ($subscription['billing_interval'] ?? null) !== 'month' || (int) ($subscription['interval_count'] ?? 0) !== 1) {
            throw new RuntimeException('Unsupported subscription pricing snapshot.');
        }
        $line = self::line($unit, $subscription['currency'], self::seats($quantity));
        if ($line['total'] !== UsdAmount::decimal($subscription['current_amount'], $subscription['currency'])) {
            throw new RuntimeException('Subscription price does not match its recorded inbox quantity.');
        }
        return $line;
    }
}
