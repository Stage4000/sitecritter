<?php
declare(strict_types=1);

namespace App\Services;

/** Detect conflicting local evidence, never confirm provider settlement. */
final class InvoicePaymentEvidence
{
    // Keep both customer projections and the locked reservation on the same
    // order predicate, including the database's comparison rules.
    public const ORDER_PAID_SQL = "(o.paid_at IS NOT NULL OR o.status='paid')";
    public const SAVED_PAYMENT_SQL = 'CASE WHEN ' . self::ORDER_PAID_SQL . '
        OR EXISTS(SELECT 1 FROM payments p WHERE p.invoice_id=i.id) THEN 1 ELSE 0 END';

    public static function needsReview(mixed $status, mixed $paidAt, mixed $savedPayment): bool
    {
        return in_array($status, ['unpaid', 'overdue'], true)
            && ($paidAt !== null || in_array($savedPayment, [1, '1', true], true));
    }
}
