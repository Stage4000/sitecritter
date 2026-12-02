<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use PDOException;

/** A current billing marker is not sufficient evidence of an initial waiver. */
final class InitialInvoiceWaiverProof
{
    public function __construct(private readonly Application $app) {}

    /** @param array<mixed> $service */
    public function currentlyGrantsPublication(array $service): bool
    {
        $serviceId = PlatformSuperAdmin::id($service['id'] ?? null);
        $customerId = PlatformSuperAdmin::id($service['customer_id'] ?? null);
        if ($serviceId === null || $customerId === null || ($service['service_type'] ?? null) !== 'website_hosting'
            || ($service['status'] ?? null) !== 'active' || ($service['billing_status'] ?? null) !== 'current'
            || !empty($service['parent_hold_service_id']) || !in_array($service['suspension_reason'] ?? null, [null, ''], true)) {
            return false;
        }
        try {
            $query = $this->app->db()->pdo()->prepare(
                "SELECT i.id AS invoice_id, o.id AS order_id, a.context_json, a.actor_user_id
                 FROM services s
                 JOIN customers c ON c.id = s.customer_id
                 JOIN subscriptions sub ON sub.service_id = s.id AND sub.customer_id = s.customer_id
                 JOIN order_items oi ON oi.service_id = s.id
                 JOIN orders o ON o.id = oi.order_id AND o.customer_id = s.customer_id
                 JOIN invoices i ON i.order_id = o.id AND i.customer_id = s.customer_id
                 JOIN audit_logs a ON a.entity_id = i.id AND a.entity_type = 'invoice' AND a.action = 'billing.initial_invoice_waived'
                 WHERE s.id = ? AND s.customer_id = ? AND s.service_type = 'website_hosting'
                   AND s.status = 'active' AND s.billing_status = 'current' AND s.parent_hold_service_id IS NULL
                   AND (s.suspension_reason IS NULL OR s.suspension_reason = '')
                   AND c.status = 'active' AND sub.status = 'active' AND sub.activated_at IS NOT NULL
                   AND o.order_type = 'initial' AND o.status = 'waived' AND o.paid_at IS NULL
                   AND i.status = 'waived' AND i.paid_at IS NULL AND i.stripe_checkout_exposure = 0
                   AND i.total_amount = o.total_amount AND i.currency = o.currency
                   AND (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) = 1
                   AND (SELECT COUNT(*) FROM invoices WHERE order_id = o.id) = 1
                   AND NOT EXISTS (SELECT 1 FROM payments WHERE invoice_id = i.id)
                 LIMIT 2"
            );
            $query->execute([$serviceId, $customerId]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            return false;
        }
        if (count($rows) !== 1 || PlatformSuperAdmin::id($rows[0]['actor_user_id']) === null) {
            return false;
        }
        $row = $rows[0];
        $detail = json_decode((string) $row['context_json'], true);
        return is_array($detail)
            && ($detail['customer_id'] ?? null) === $customerId
            && ($detail['service_id'] ?? null) === $serviceId
            && ($detail['order_id'] ?? null) === (int) $row['order_id']
            && ($detail['invoice_id'] ?? null) === (int) $row['invoice_id']
            && is_string($detail['reason'] ?? null) && trim($detail['reason']) !== '';
    }
}
