<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Durable receipt shared by the catalogue form and local order transaction.
 *
 * @psalm-api Entry point for the catalogue order route.
 */
final class CatalogOrderReceipt
{
    /**
     * Compare the terms shown by the native form with the locked plan. This
     * value cannot grant eligibility or supply an amount for an order.
     *
     * @param array<mixed> $plan
     */
    public static function offerVersion(array $plan): string
    {
        $terms = [];
        foreach ([
            'product_id', 'id', 'product_name', 'name', 'service_type', 'currency',
            'billing_model', 'billing_unit_amount', 'price_monthly', 'storage_gb',
            'email_accounts', 'builder_enabled', 'raw_hosting_pilot', 'free_website_signup',
        ] as $key) {
            $terms[$key] = is_scalar($plan[$key] ?? null) ? (string) $plan[$key] : null;
        }

        return hash('sha256', serialize($terms));
    }

    public static function fingerprint(int $planId, ?int $actorId, ?int $parentId, ?int $quantity): string
    {
        return hash('sha256', json_encode([$planId, $actorId, $parentId, $quantity], JSON_THROW_ON_ERROR));
    }

    public static function replay(PDO $pdo, int $customer, string $key, string $fingerprint): ?int
    {
        $query = $pdo->prepare('SELECT r.fingerprint, r.invoice_id, i.id AS authorized_invoice_id
            FROM customer_order_receipts r LEFT JOIN invoices i ON i.id=r.invoice_id AND i.customer_id=r.customer_id
            WHERE r.customer_id=? AND r.request_key=?');
        $query->execute([$customer, $key]);
        $row = $query->fetchAll(PDO::FETCH_ASSOC)[0] ?? null;
        if (!is_array($row)) {
            return null;
        }
        if (!is_string($row['fingerprint'] ?? null) || !hash_equals($row['fingerprint'], $fingerprint)) {
            throw new RuntimeException('This order form was already used for different choices. Reload the plans page.');
        }
        if (($row['invoice_id'] ?? null) === null) {
            return null;
        }
        $id = CustomerSupportGrants::id($row['authorized_invoice_id'] ?? null);
        if ($id === null) {
            throw new RuntimeException('The recorded order could not be verified.');
        }
        return $id;
    }

    public static function reserve(PDO $pdo, int $customer, string $key, string $fingerprint): ?int
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!$pdo->inTransaction() || !in_array($driver, ['mysql','sqlite'], true)) {
            throw new RuntimeException('Order receipts require a transactional order.');
        }
        $conflict = $driver === 'mysql' ? ' ON DUPLICATE KEY UPDATE request_key=request_key'
            : ' ON CONFLICT(customer_id, request_key) DO NOTHING';
        $query = $pdo->prepare('INSERT INTO customer_order_receipts(customer_id,request_key,fingerprint,created_at)
            VALUES(?,?,?,CURRENT_TIMESTAMP)' . $conflict);
        $query->execute([$customer,$key,$fingerprint]);
        return self::replay($pdo,$customer,$key,$fingerprint);
    }

    public static function complete(PDO $pdo, int $customer, string $key, string $fingerprint, int $invoice): void
    {
        if (!$pdo->inTransaction() || $invoice < 1) {
            throw new RuntimeException('Order receipt cannot be completed outside the order transaction.');
        }
        $query = $pdo->prepare('UPDATE customer_order_receipts SET invoice_id=?
            WHERE customer_id=? AND request_key=? AND fingerprint=? AND invoice_id IS NULL');
        $query->execute([$invoice,$customer,$key,$fingerprint]);
        if ($query->rowCount() !== 1) {
            throw new RuntimeException('The order receipt could not be completed.');
        }
    }
}
