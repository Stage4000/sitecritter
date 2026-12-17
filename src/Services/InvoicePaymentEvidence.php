<?php
declare(strict_types=1);

namespace App\Services;

/** Detect conflicting local evidence, never confirm provider settlement. */
final class InvoicePaymentEvidence
{
    public static function needsReview(mixed $status, mixed $paidAt, mixed $savedPayment): bool
    {
        return in_array($status, ['unpaid', 'overdue'], true)
            && ($paidAt !== null || in_array($savedPayment, [1, '1', true], true));
    }
}
