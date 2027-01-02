<?php
declare(strict_types=1);

namespace App\View;

use App\Services\BuilderWorkspaceOrder;
use App\Services\RecurringPrice;
use App\Support\SavedTimestamp;
use DateTimeZone;
use RuntimeException;

/** @psalm-api The admin customer record explains a saved contract, never a new catalog quote. */
final class AdminSubscriptionReview
{
    /**
     * @param array<mixed> $record
     * @return array{amount:string,period:string,inboxes:?int,unit:string}|null
     */
    public static function rate(array $record): ?array
    {
        $interval = $record['billing_interval'] ?? null;
        $count = $record['interval_count'] ?? null;
        if (!in_array($interval, ['month', 'year'], true)
            || (!is_string($count) && !is_int($count)) || !preg_match('/\A[1-9][0-9]{0,2}\z/', (string) $count)
            || !isset($record['current_amount'], $record['currency'])) {
            return null;
        }

        $inboxes = null;
        try {
            if (($record['billing_model'] ?? null) === RecurringPrice::EMAIL) {
                $price = RecurringPrice::forRenewal($record);
                if (($record['service_type'] ?? null) !== 'email_service'
                    || $price['quantity'] !== RecurringPrice::seats($record['purchased_mailbox_slots'] ?? null)) {
                    return null;
                }
                $inboxes = $price['quantity'];
            } elseif (isset($record['purchased_mailbox_slots'])) {
                return null;
            } elseif (BuilderWorkspaceOrder::isContract($record)) {
                if (($record['service_type'] ?? null) !== 'website_hosting') {
                    return null;
                }
                BuilderWorkspaceOrder::assertPrice($record);
                $price = RecurringPrice::line($record['current_amount'], $record['currency'], 1);
            } else {
                // Flat-rate historical contracts have no per-inbox pricing.
                $price = RecurringPrice::forRenewal($record);
            }
        } catch (RuntimeException) {
            return null;
        }
        return [
            'amount' => $price['total'], 'unit' => $price['unit'], 'inboxes' => $inboxes,
            'period' => (int) $count === 1 ? 'per ' . $interval : 'every ' . $count . ' ' . $interval . 's',
        ];
    }

    public static function date(mixed $stamp): string
    {
        if ($stamp === null || $stamp === '') {
            return 'Not recorded';
        }
        $date = SavedTimestamp::parse($stamp);
        return $date === null ? 'Check saved date' : $date->setTimezone(new DateTimeZone('UTC'))->format('M j, Y · H:i \U\T\C');
    }
}
