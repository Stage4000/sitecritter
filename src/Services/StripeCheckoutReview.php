<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/** Read-only display hints. Only the checkout reservation can authorize a retry. */
final class StripeCheckoutReview
{
    /**
     * Bind the displayed price to one invoice. This is a stale-page check,
     * never authority to select a customer, currency or amount to collect.
     *
     * @param array<mixed> $invoice
     */
    public static function price(array $invoice): ?string
    {
        $id = CustomerSupportGrants::id($invoice['id'] ?? null);
        if ($id === null) {
            return null;
        }
        try {
            $cents = UsdAmount::minorUnits($invoice['total_amount'] ?? null, $invoice['currency'] ?? null);
            return $id . ':USD:' . $cents;
        } catch (\RuntimeException) {
            return null;
        }
    }

    /** Only examine already-selected invoice rows, not an unrelated newest-invoice window.
     * @param array<mixed> $invoices
     * @return array<int,true>
     */
    public static function forInvoices(PDO $pdo, int $customer, array $invoices, ?int $now = null): array
    {
        $time = $now ?? time();
        if ($customer < 1 || $time <= StripeCheckoutAttempt::SAFE_RETRY_SECONDS) {
            return [];
        }
        $ids = [];
        foreach ($invoices as $invoice) {
            if (!is_array($invoice) || !in_array($invoice['status'] ?? null, ['unpaid','overdue'], true)) {
                continue;
            }
            $id = CustomerSupportGrants::id($invoice['id'] ?? null);
            if ($id !== null) { $ids[$id] = true; }
        }
        $out = [];
        foreach (array_chunk(array_keys($ids), 128) as $batch) {
            $out += self::query($pdo, $customer, $time, $batch);
        }
        return $out;
    }

    /** @param list<int> $exact
     * @return array<int,true>
     */
    private static function query(PDO $pdo, int $customer, int $time, array $exact): array
    {
        $scope = ' AND i.id IN (' . implode(',', array_fill(0, count($exact), '?')) . ')';
        $query = $pdo->prepare("SELECT i.id
            FROM invoices i INNER JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
            LEFT JOIN invoice_stripe_checkout_attempts a ON a.invoice_id=i.id AND a.customer_id=i.customer_id
            WHERE i.customer_id=? AND i.status IN ('unpaid','overdue') AND i.stripe_checkout_exposure=1
              AND (a.invoice_id IS NULL OR a.session_id='' OR (a.session_id IS NULL
                    AND (a.started_epoch<=? OR a.started_epoch>?)))"
            . $scope . ' ORDER BY i.id DESC');
        if ($query === false || !$query->execute([$customer, $time - StripeCheckoutAttempt::SAFE_RETRY_SECONDS, $time, ...$exact])) {
            return [];
        }
        $rows = $query->fetchAll(PDO::FETCH_COLUMN);
        $out = [];
        foreach ($rows as $row) {
            $id = CustomerSupportGrants::id($row);
            if ($id !== null) {
                $out[$id] = true;
            }
        }
        return $out;
    }

    /** @param array<mixed> $invoices
     * @return array<int,true>
     */
    public static function display(PDO $pdo, int $customer, array $invoices): array
    {
        try {
            return self::forInvoices($pdo, $customer, $invoices);
        } catch (\PDOException) {
            // Optional guidance cannot make saved invoices disappear. The
            // existing POST route handles its own mandatory reservation.
            return [];
        }
    }
}
