<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** The initial charge and the saved renewal can differ. Never consult today's catalog price. */
final class InitialInvoiceWaiverReview
{
    /**
     * @return array{id:int,total_amount:string,renewal_amount:string,renewal_unit:string,renewal_quantity:int,
     *     interval:string,interval_count:int,review:string}|null
     */
    public static function load(PDO $pdo, int $serviceId, bool $lock = false): ?array
    {
        if ($lock && !$pdo->inTransaction()) {
            throw new RuntimeException('Invoice review requires the waiver transaction.');
        }
        $query = $pdo->prepare(
            "SELECT i.id, i.order_id, i.customer_id, i.total_amount, i.currency AS invoice_currency,
                    ii.id AS invoice_item_id, ii.amount AS invoice_item_amount, s.service_type,
                    o.total_amount AS order_total, o.currency AS order_currency,
                    oi.id AS item_id, oi.quantity, oi.unit_amount, oi.total_amount AS item_total,
                    sub.id AS subscription_id, sub.current_amount, sub.currency, sub.billing_interval,
                    sub.interval_count, sub.billing_model, sub.billing_quantity, sub.billing_unit_amount
             FROM invoices i
             JOIN invoice_items ii ON ii.invoice_id = i.id
             JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id
             JOIN order_items oi ON oi.order_id = o.id
             JOIN services s ON s.id = oi.service_id AND s.customer_id = o.customer_id
             JOIN subscriptions sub ON sub.service_id = s.id AND sub.customer_id = s.customer_id
             WHERE s.id = ? AND s.status = 'awaiting_payment' AND s.billing_status = 'unpaid'
               AND o.order_type = 'initial' AND o.status = 'pending' AND o.paid_at IS NULL
               AND i.status = 'unpaid' AND i.paid_at IS NULL AND i.stripe_checkout_exposure = 0
               AND sub.status = 'pending_activation' AND sub.activated_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM payments WHERE invoice_id = i.id)
               AND (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) = 1
               AND (SELECT COUNT(*) FROM invoices WHERE order_id = o.id) = 1
             LIMIT 2" . ($lock ? ' FOR UPDATE' : '')
        );
        $query->execute([$serviceId]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            return null;
        }
        $row = $rows[0];
        $interval = match ($row['billing_interval']) {
            'month', 'monthly' => 'month',
            'year', 'yearly' => 'year',
            default => null,
        };
        $count = (int) $row['interval_count'];
        if ($interval === null || $count < 1) {
            return null;
        }
        try {
            $charge = RecurringPrice::line($row['unit_amount'], $row['order_currency'], (int) $row['quantity']);
            if ($charge['total'] !== UsdAmount::decimal($row['invoice_item_amount'], $row['invoice_currency'])
                || $charge['total'] !== UsdAmount::decimal($row['item_total'], $row['order_currency'])
                || $charge['total'] !== UsdAmount::decimal($row['order_total'], $row['order_currency'])
                || $charge['total'] !== UsdAmount::decimal($row['total_amount'], $row['invoice_currency'])) {
                return null;
            }

            // A Builder waiver retains the contracted amount on the ordinary activation cycle.
            if (BuilderWorkspaceOrder::isContract($row)) {
                if ($row['service_type'] !== 'website_hosting') {
                    return null;
                }
                BuilderWorkspaceOrder::assertPrice($row);
                $renewal = RecurringPrice::line($row['current_amount'], $row['currency'], 1);
            } else {
                if ($row['billing_model'] === RecurringPrice::EMAIL && $row['service_type'] !== 'email_service') {
                    return null;
                }
                $renewal = RecurringPrice::forRenewal($row);
            }
        } catch (RuntimeException) {
            return null;
        }

        // A stale-form check only. Access, CSRF and payment exposure are checked independently.
        return [
            'id' => (int) $row['id'], 'total_amount' => $charge['total'],
            'renewal_amount' => $renewal['total'], 'renewal_unit' => $renewal['unit'],
            'renewal_quantity' => $renewal['quantity'], 'interval' => $interval, 'interval_count' => $count,
            'review' => hash('sha256', json_encode([$serviceId, $row], JSON_THROW_ON_ERROR)),
        ];
    }
}
