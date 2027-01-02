<?php
declare(strict_types=1);

namespace App\View;

use App\Services\BuilderWorkspaceOrder;
use App\Services\CustomerSupportGrants;
use App\Services\RecurringPrice;
use App\Services\UsdAmount;
use RuntimeException;

/**
 * Saved recurring prices only. Keep monthly, yearly and multi-period
 * contracts distinct even when their calendar lengths appear equivalent.
 *
 * @psalm-api Rendered by the customer subscription overview and each individual rate card.
 * @phpstan-type Rate array{unit:string,quantity:int,total:string,cycle:string}
 * @phpstan-type Entry array{service:int,name:string,total:string,inboxes:int}
 * @phpstan-type Group array{cycle:string,total:string,entries:list<Entry>}
 */
final class SubscriptionRateSummary
{
    /**
     * The row and the overview must use the same historical price checks.
     *
     * @param array<mixed> $subscription
     * @return Rate|null
     */
    public static function rate(array $subscription): ?array
    {
        $interval = $subscription['billing_interval'] ?? null;
        $count = $subscription['interval_count'] ?? null;
        if (!in_array($interval, ['month', 'year'], true)
            || (!is_int($count) && !is_string($count))
            || preg_match('/\A[1-9][0-9]{0,2}\z/', (string) $count) !== 1
            || !isset($subscription['current_amount'], $subscription['currency'])) {
            return null;
        }
        try {
            if (BuilderWorkspaceOrder::isContract($subscription)) {
                BuilderWorkspaceOrder::assertPrice($subscription);
                $price = RecurringPrice::line($subscription['current_amount'], $subscription['currency'], 1);
            } else {
                $price = RecurringPrice::forServiceRenewal($subscription);
            }
        } catch (RuntimeException) {
            return null;
        }
        $cycle = (int) $count === 1 ? 'each ' . $interval : 'every ' . $count . ' ' . $interval . 's';
        return $price + ['cycle' => $cycle];
    }

    /**
     * No subtotal is safer than silently dropping an unpriced active service.
     * An empty list means there is nothing to group. Null needs review.
     *
     * @param array<array<mixed>> $subscriptions
     * @return list<Group>|null
     */
    public static function groups(array $subscriptions): ?array
    {
        $groups = [];
        $seen = [];
        foreach ($subscriptions as $subscription) {
            if (($subscription['status'] ?? null) !== 'active') {
                continue;
            }
            $id = CustomerSupportGrants::id($subscription['service_id'] ?? null);
            $rate = self::rate($subscription);
            if ($id === null || isset($seen[$id]) || $rate === null
                || empty($subscription['service_status']) || $subscription['service_status'] === 'terminated') {
                return null;
            }
            $seen[$id] = true;
            $cycle = $rate['cycle'];
            $cents = UsdAmount::minorUnits($rate['total']);
            $previous = $groups[$cycle]['cents'] ?? 0;
            if ($previous > PHP_INT_MAX - $cents) {
                return null;
            }
            $name = is_string($subscription['service_name'] ?? null) ? trim($subscription['service_name']) : '';
            $groups[$cycle]['cents'] = $previous + $cents;
            $groups[$cycle]['entries'][] = [
                'service' => $id,
                'name' => $name !== '' ? $name : 'Service #' . $id,
                'total' => $rate['total'],
                'inboxes' => ($subscription['billing_model'] ?? null) === RecurringPrice::EMAIL ? $rate['quantity'] : 0,
            ];
        }
        $result = [];
        ksort($groups, SORT_NATURAL);
        foreach ($groups as $cycle => $group) {
            $cents = $group['cents'];
            $result[] = [
                'cycle' => $cycle,
                'total' => intdiv($cents, 100) . '.' . sprintf('%02d', $cents % 100),
                'entries' => $group['entries'],
            ];
        }
        return $result;
    }
}
