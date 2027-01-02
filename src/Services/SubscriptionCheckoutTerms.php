<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;
use RuntimeException;

/** Match initial contracts and per-inbox renewals to the purchased line, independent of invoice credits and later plan edits. */
final readonly class SubscriptionCheckoutTerms
{
    private function __construct(
        private bool $valid,
        private ?int $service = null,
        private ?string $monthly = null,
    ) {}

    /**
     * Dashboard hints are never used to authorize a payment.
     *
     * @param list<array<mixed>> $invoices
     * @return list<array<mixed>>
     */
    public static function forDashboard(PDO $pdo, int $customer, array $invoices): array
    {
        $open = [];
        foreach ($invoices as $index => $invoice) {
            $order = CustomerSupportGrants::id($invoice['order_id'] ?? null);
            if ($order !== null && in_array($invoice['order_type'] ?? null, ['initial', 'renewal'], true)
                && CustomerSupportGrants::id($invoice['customer_id'] ?? null) === $customer
                && in_array($invoice['status'] ?? null, ['unpaid', 'overdue'], true)) {
                $open[$order][] = $index;
            }
        }
        foreach (array_chunk($open, 64, true) as $batch) {
            $confirmed = self::forDisplay($pdo, $customer, array_keys($batch));
            foreach ($batch as $order => $indexes) {
                $result = $confirmed[$order] ?? null;
                if ($result === null) {
                    continue;
                }
                foreach ($indexes as $index) {
                    if (!$result->valid) {
                        $invoices[$index]['subscription_terms_review'] = true;
                    } elseif ($result->monthly !== null
                        && $result->service === CustomerSupportGrants::id($invoices[$index]['billed_service_id'] ?? null)) {
                        $invoices[$index]['verified_monthly_amount'] = $result->monthly;
                    }
                }
            }
        }
        return $invoices;
    }

    /** Only for the customer's own open invoice, after checking payment evidence. */
    public static function invoiceNeedsReview(PDO $pdo, int $customer, int $order): bool
    {
        $terms = self::forDisplay($pdo, $customer, [$order])[$order] ?? null;
        return $terms !== null && !$terms->valid;
    }

    /**
     * @param non-empty-list<int> $orders
     * @return array<int,self>
     */
    private static function forDisplay(PDO $pdo, int $customer, array $orders): array
    {
        try {
            return self::review($pdo, $customer, $orders, false);
        } catch (PDOException) {
            // Keep invoices readable without suggesting payment if the check is unavailable.
            return array_fill_keys($orders, new self(false));
        }
    }

    /** The caller holds the invoice and order locks, before creating, reusing or rotating a session. */
    public static function checkReservation(PDO $pdo, int $customer, int $order, int $invoice): void
    {
        $type = $pdo->prepare('SELECT order_type FROM orders WHERE id=? AND customer_id=?');
        $type->execute([$order, $customer]);
        $check = match ($type->fetchColumn()) {
            false, null => throw new SubscriptionCheckoutReview($invoice),
            'initial', 'renewal' => true,
            default => false,
        };
        if (!$check) {
            return;
        }
        $result = self::review($pdo, $customer, [$order], true)[$order] ?? null;
        if ($result === null || !$result->valid) {
            throw new SubscriptionCheckoutReview($invoice);
        }
    }

    /**
     * @param non-empty-list<int> $orders
     * @return array<int,self> Missing keys have no attributable renewal terms for the dashboard.
     */
    private static function review(PDO $pdo, int $customer, array $orders, bool $lock): array
    {
        $marks = implode(',', array_fill(0, count($orders), '?'));
        $query = $pdo->prepare("SELECT o.id AS order_id, o.order_type, o.currency AS order_currency,
                item.service_id, item.unit_amount, item.quantity, item.total_amount,
                s.service_type, s.purchased_mailbox_slots, sub.id AS subscription_id,
                sub.billing_model, sub.billing_interval, sub.interval_count, sub.currency,
                sub.current_amount, sub.billing_unit_amount, sub.billing_quantity
            FROM orders o
            JOIN order_items item ON item.order_id=o.id
            LEFT JOIN services s ON s.id=item.service_id AND s.customer_id=o.customer_id
            LEFT JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=o.customer_id
            WHERE o.customer_id=? AND o.order_type IN ('initial','renewal') AND o.id IN ($marks)"
            . ($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $query->execute([$customer, ...$orders]);

        $results = $seen = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            // No claim about a legacy invoice without an attributable contract.
            // Reservation still requires every service to be bound under lock.
            if (!$lock && !isset($row['subscription_id']) && !isset($row['purchased_mailbox_slots'])) {
                continue;
            }
            $order = (int) $row['order_id'];
            $service = (int) $row['service_id'];
            $valid = ($results[$order]->valid ?? true) && !isset($seen[$order][$service])
                && isset($row['subscription_id']) && self::matches($row);
            // Only a single, matched service can supply a monthly amount. A
            // first invoice can include a credit that changes the amount due.
            $results[$order] = $valid && $row['order_type'] === 'initial'
                && !isset($seen[$order]) && isset($row['billing_model'])
                ? new self(true, $service, (string) $row['total_amount'])
                : new self($valid);
            $seen[$order][$service] = true;
        }
        return $results;
    }

    /** @param array<mixed> $row */
    private static function matches(array $row): bool
    {
        // A hosting renewal can be prorated. Only a per-inbox renewal
        // is comparable to a full monthly line, independent of credits.
        if ($row['order_type'] === 'renewal' && $row['service_type'] !== 'email_service'
            && $row['billing_model'] !== RecurringPrice::EMAIL && $row['purchased_mailbox_slots'] === null) {
            return true;
        }
        if ($row['billing_model'] === null) {
            // Historical flat-rate contracts have no structured price snapshot.
            return $row['billing_unit_amount'] === null && $row['billing_quantity'] === null
                && $row['purchased_mailbox_slots'] === null;
        }
        try {
            if (BuilderWorkspaceOrder::isContract($row) && $row['service_type'] === 'website_hosting') {
                BuilderWorkspaceOrder::assertPrice($row);
                $line = RecurringPrice::line($row['current_amount'], $row['currency'], 1);
            } elseif ($row['billing_model'] === RecurringPrice::EMAIL && $row['service_type'] === 'email_service') {
                $line = RecurringPrice::forRenewal($row);
                if ($line['quantity'] !== RecurringPrice::seats($row['purchased_mailbox_slots'])) {
                    return false;
                }
            } else {
                return false;
            }
            return $line['quantity'] === RecurringPrice::seats($row['quantity'])
                && $line['unit'] === UsdAmount::decimal($row['unit_amount'], $row['order_currency'])
                && $line['total'] === UsdAmount::decimal($row['total_amount'], $row['order_currency']);
        } catch (RuntimeException) {
            return false;
        }
    }
}
