<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\UniqueJsonObjectKeys;
use InvalidArgumentException;

/**
 * One full month of the proposed new offer, in USD cents. Never a checkout quote.
 * The two scenarios serve the same cohort and share the same operating budget.
 *
 * @psalm-api Read by the standalone bin/review-hosting-offer.php command.
 */
final class HostingOfferBudget
{
    public const MAX_BYTES = 8192;
    private const PROPOSED_INBOX_CENTS = 100;
    private const OPERATIONS = [
        'rms_hosting', 'independent_dns', 'mail_queues', 'storage', 'backups', 'support', 'payment_fees',
    ];

    /** @return array<string, mixed> */
    public static function compare(string $json): array
    {
        // Keep products, signed differences and ceiling division in integer range.
        if (PHP_INT_SIZE < 8 || strlen($json) > self::MAX_BYTES) {
            throw new InvalidArgumentException();
        }
        /** @var mixed $input */
        $input = json_decode($json, false, 5, JSON_THROW_ON_ERROR);
        UniqueJsonObjectKeys::requireUnique($json);
        $values = self::fields($input, [
            'version', 'currency', 'paid_websites', 'paid_inboxes', 'website_cents',
            'operations_cents', 'sc_dev_cents', 'dedicated_cents',
        ]);
        if ($values['version'] !== 1 || $values['currency'] !== 'USD') {
            throw new InvalidArgumentException();
        }

        $sites = self::amount($values['paid_websites'], 1, 1_000_000);
        $inboxes = self::amount($values['paid_inboxes'], 0, 10_000_000);
        $rate = self::amount($values['website_cents'], 1, 1_000_000);
        $operations = self::costs($values['operations_cents'], self::OPERATIONS);
        $reuse = self::costs($values['sc_dev_cents'], ['allocation', 'incremental', 'bandwidth']);
        $upgrade = self::costs($values['dedicated_cents'], ['gateway', 'bandwidth']);
        if ($reuse['allocation'] === 0 || $upgrade['gateway'] === 0) {
            throw new InvalidArgumentException();
        }

        $inboxRevenue = $inboxes * self::PROPOSED_INBOX_CENTS;
        $revenue = $sites * $rate + $inboxRevenue;
        $shared = array_sum($operations);
        $reuseCash = $shared + $reuse['incremental'] + $reuse['bandwidth'];
        $dedicatedCash = $shared + $upgrade['gateway'] + $upgrade['bandwidth'];

        return [
            'basis' => 'monthly_planning_only',
            'currency' => 'USD',
            'paid_websites' => $sites,
            'paid_inboxes' => $inboxes,
            'website_cents' => $rate,
            'proposed_inbox_cents' => self::PROPOSED_INBOX_CENTS,
            'inbox_quota_mb' => MailboxSeatReservation::PURCHASED_QUOTA_MB,
            'total_inbox_quota_mb' => $inboxes * MailboxSeatReservation::PURCHASED_QUOTA_MB,
            'website_revenue_cents' => $sites * $rate,
            'inbox_revenue_cents' => $inboxRevenue,
            'total_revenue_cents' => $revenue,
            'operating_cost_cents' => $shared,
            'sc_dev' => self::scenario($sites, $inboxRevenue, $revenue, $reuseCash, $reuse['allocation']),
            'dedicated' => self::scenario($sites, $inboxRevenue, $revenue, $dedicatedCash, 0),
            // Moving this workload does not cancel the existing development server.
            'upgrade_incremental_delta_cents' => $dedicatedCash - $reuseCash,
            'upgrade_full_cost_delta_cents' => $dedicatedCash - $reuseCash - $reuse['allocation'],
        ];
    }

    /** @return array<string, int> */
    private static function scenario(int $sites, int $inboxRevenue, int $revenue, int $cash, int $allocation): array
    {
        $full = $cash + $allocation;
        $uncovered = max(0, $full - $inboxRevenue);
        return [
            'incremental_cost_cents' => $cash,
            'allocated_cost_cents' => $allocation,
            'full_cost_cents' => $full,
            'incremental_balance_cents' => $revenue - $cash,
            'full_balance_cents' => $revenue - $full,
            'break_even_website_cents' => intdiv($uncovered + $sites - 1, $sites),
        ];
    }

    /**
     * @param list<string> $keys
     * @return array<string, int>
     */
    private static function costs(mixed $input, array $keys): array
    {
        $values = self::fields($input, $keys);
        $costs = [];
        foreach ($keys as $key) {
            $costs[$key] = self::amount($values[$key], 0, 1_000_000_000);
        }
        return $costs;
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    private static function fields(mixed $input, array $keys): array
    {
        if (!$input instanceof \stdClass) {
            throw new InvalidArgumentException();
        }
        $fields = get_object_vars($input);
        if (count($fields) !== count($keys) || array_diff($keys, array_keys($fields)) !== []) {
            throw new InvalidArgumentException();
        }
        // The exact keys above exclude numeric and unrecognized fields.
        /** @var array<string, mixed> $fields */
        return $fields;
    }

    private static function amount(mixed $value, int $min, int $max): int
    {
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new InvalidArgumentException();
        }
        return $value;
    }
}
