<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;
use RuntimeException;

/** Reconcile saved charges and credits without inferring prices from today's plan. */
final class InvoiceChargeReview
{
    public const ITEM_LIMIT = 100;
    public const CHECK_CHARGES = 'charges';

    /**
     * Keep the customer's existing invoice list even if a batch cannot be read.
     * Only fetch amounts for this customer's open invoices, never descriptions.
     *
     * @param list<array<mixed>> $invoices
     * @return array<int,true|self::CHECK_CHARGES> Earlier checkout uncertainty takes precedence.
     */
    public static function forDashboard(PDO $pdo, int $customer, array $invoices): array
    {
        $reviews = StripeCheckoutReview::display($pdo, $customer, $invoices);
        $open = [];
        foreach ($invoices as $index => $row) {
            $id = CustomerSupportGrants::id($row['id'] ?? null);
            if ($id !== null && !isset($reviews[$id]) && in_array($row['status'] ?? null, ['unpaid', 'overdue'], true)
                && CustomerSupportGrants::id($row['customer_id'] ?? null) === $customer
                && !InvoicePaymentEvidence::needsReview($row['status'], $row['paid_at'] ?? null, $row['saved_payment'] ?? null)) {
                $open[$id] = $index;
            }
        }
        foreach (array_chunk($open, 64, true) as $batch) {
            try {
                $charges = self::amounts($pdo, $customer, array_keys($batch));
            } catch (PDOException) {
                $charges = null;
            }
            foreach ($batch as $id => $index) {
                $total = (string) ($invoices[$index]['total_amount'] ?? '');
                if ($charges === null || self::difference($total, $charges[$id] ?? []) !== null) {
                    $reviews[$id] = self::CHECK_CHARGES;
                }
            }
        }
        return $reviews;
    }

    /**
     * One extra line distinguishes a partial list from a complete breakdown.
     * @param non-empty-list<int> $ids
     * @return array<int,list<string>>
     */
    private static function amounts(PDO $pdo, int $customer, array $ids): array
    {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $query = $pdo->prepare("SELECT invoice_id, amount FROM (
                SELECT item.invoice_id, item.amount,
                    ROW_NUMBER() OVER (PARTITION BY item.invoice_id ORDER BY item.id) AS position_in_invoice
                FROM invoice_items item
                JOIN invoices i ON i.id=item.invoice_id
                JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                WHERE i.customer_id=? AND i.id IN ($marks) AND i.status IN ('unpaid','overdue')
            ) entries WHERE position_in_invoice <= " . (self::ITEM_LIMIT + 1));
        $query->execute([$customer, ...$ids]);
        $charges = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $charges[(int) $row['invoice_id']][] = (string) $row['amount'];
        }
        return $charges;
    }

    /** Called after the invoice and order are locked, before reserving or reusing Checkout. */
    public static function assertPayable(PDO $pdo, int $invoice, string $total): void
    {
        $query = $pdo->prepare('SELECT amount FROM invoice_items WHERE invoice_id=? ORDER BY id LIMIT '
            . (self::ITEM_LIMIT + 1) . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $query->execute([$invoice]);
        $amounts = [];
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $amount) {
            $amounts[] = is_string($amount) || is_int($amount) || is_float($amount) ? (string) $amount : '';
        }
        if (self::difference($total, $amounts) !== null) {
            throw new RuntimeException('The charge breakdown for invoice #' . $invoice . ' needs review. Contact support before paying.');
        }
    }

    /**
     * Compare only the exact saved decimal values. Keep the invoice total
     * unchanged and leave the reason for any difference to support.
     *
     * @param list<string> $amounts
     * @return array{state:'different',sum:string,difference:string,direction:'less'|'more'}|array{state:'unavailable'}|null
     */
    public static function difference(string $total, array $amounts): ?array
    {
        // Legacy invoices without saved lines retain their original total.
        if ($amounts === []) { return null; }
        if (count($amounts) > self::ITEM_LIMIT) { return ['state'=>'unavailable']; }
        $recorded = self::minorUnits($total);
        if ($recorded === null) { return ['state'=>'unavailable']; }
        $sum = 0;
        foreach ($amounts as $line) {
            $amount = self::minorUnits($line);
            if ($amount === null) { return ['state'=>'unavailable']; }
            $sum += $amount;
        }
        if ($sum === $recorded) { return null; }
        return ['state'=>'different','sum'=>self::decimal($sum),'difference'=>self::decimal(abs($sum - $recorded)),
            'direction'=>$sum < $recorded ? 'less' : 'more'];
    }

    private static function minorUnits(string $value): ?int
    {
        if (preg_match('/\A(-?)([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/D', $value, $parts) !== 1) { return null; }
        $amount = (int)$parts[2] * 100 + (int)str_pad($parts[3] ?? '', 2, '0');
        return $parts[1] === '-' ? -$amount : $amount;
    }

    private static function decimal(int $minor): string
    {
        $absolute = abs($minor);
        return ($minor < 0 ? '-' : '') . sprintf('%d.%02d', intdiv($absolute, 100), $absolute % 100);
    }
}
