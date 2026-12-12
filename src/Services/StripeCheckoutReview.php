<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/** Read-only display hints. Only the checkout reservation can authorize a retry. */
final class StripeCheckoutReview
{
    /**
     * @return array<int,true> Existing owned unpaid invoice IDs, not provider records or credentials.
     */
    public static function forCustomer(PDO $pdo, int $customer, ?int $now = null): array
    {
        $time = $now ?? time();
        if ($customer < 1 || $time <= StripeCheckoutAttempt::SAFE_RETRY_SECONDS) {
            return [];
        }

        $query = $pdo->prepare("SELECT i.id
            FROM invoices i INNER JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
            LEFT JOIN invoice_stripe_checkout_attempts a ON a.invoice_id=i.id AND a.customer_id=i.customer_id
            WHERE i.customer_id=? AND i.status IN ('unpaid','overdue') AND i.stripe_checkout_exposure=1
              AND (a.invoice_id IS NULL OR a.session_id='' OR (a.session_id IS NULL
                    AND (a.started_epoch<=? OR a.started_epoch>?)))
            ORDER BY i.id DESC LIMIT 256");
        if ($query === false || !$query->execute([$customer, $time - StripeCheckoutAttempt::SAFE_RETRY_SECONDS, $time])) {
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

    /** @return array<int,true> */
    public static function display(PDO $pdo, int $customer): array
    {
        try {
            return self::forCustomer($pdo, $customer);
        } catch (\PDOException) {
            // Optional guidance cannot make saved invoices disappear. The
            // existing POST route handles its own mandatory reservation.
            return [];
        }
    }
}
