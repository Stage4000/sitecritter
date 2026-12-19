<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use PDOException;

/**
 * Stripe settlement marks the invoice paid but the website subscription current.
 * Only the most recently settled period for this exact Builder service can qualify.
 */
final class BuilderSubscriptionPayment
{
    public function __construct(private readonly Application $app) {}

    /** @param array<mixed> $service */
    public function currentlyGrantsPublication(array $service): bool
    {
        $serviceId = PlatformSuperAdmin::id($service['id'] ?? null);
        $customerId = PlatformSuperAdmin::id($service['customer_id'] ?? null);
        if ($serviceId === null || $customerId === null || ($service['service_type'] ?? null) !== 'website_hosting'
            || ($service['status'] ?? null) !== 'active' || ($service['billing_status'] ?? null) !== 'current'
            || isset($service['parent_hold_service_id']) || !in_array($service['suspension_reason'] ?? null, [null, ''], true)) {
            return false;
        }

        // Never infer settlement from a return URL, a subscription marker, or
        // an unrelated paid invoice belonging to the same customer. Read all
        // evidence together, including the webhook's service list.
        try {
            $query = $this->app->db()->pdo()->prepare(<<<'SQL'
                SELECT o.id AS order_id, o.order_type, a.context_json, p.reference, attempt.session_id
                FROM services s
                JOIN customers c ON c.id = s.customer_id
                JOIN plans plan ON plan.id = s.plan_id
                JOIN subscriptions sub ON sub.service_id = s.id AND sub.customer_id = s.customer_id
                JOIN invoices i ON i.id = sub.last_invoice_id AND i.customer_id = s.customer_id
                JOIN orders o ON o.id = i.order_id AND o.customer_id = s.customer_id
                JOIN order_items item ON item.order_id = o.id AND item.service_id = s.id
                JOIN payments p ON p.invoice_id = i.id
                JOIN invoice_stripe_checkout_attempts attempt ON attempt.invoice_id = i.id AND attempt.customer_id = s.customer_id
                JOIN audit_logs a ON a.entity_id = i.id AND a.entity_type = 'invoice' AND a.action = 'billing.invoice_paid'
                WHERE s.id = ? AND s.customer_id = ? AND s.service_type = 'website_hosting'
                  AND s.status = 'active' AND s.billing_status = 'current' AND s.parent_hold_service_id IS NULL
                  AND (s.suspension_reason IS NULL OR s.suspension_reason = '') AND c.status = 'active'
                  AND plan.builder_enabled = 1 AND plan.raw_hosting_pilot = 0
                  AND NOT EXISTS (SELECT 1 FROM service_events ev WHERE ev.service_id = s.id AND ev.event_type = 'raw_hosting_prepaid')
                  AND sub.status = 'active' AND sub.activated_at IS NOT NULL AND sub.activated_at <= CURRENT_TIMESTAMP
                  AND sub.current_period_ends_at > sub.current_period_starts_at AND sub.current_period_ends_at > CURRENT_TIMESTAMP
                  AND o.order_type IN ('initial', 'renewal') AND o.status = 'paid' AND o.paid_at IS NOT NULL
                  AND i.status = 'paid' AND i.paid_at IS NOT NULL AND i.stripe_checkout_exposure = 1
                  AND i.currency = o.currency AND i.currency = sub.currency AND i.total_amount > 0
                  AND i.total_amount = o.total_amount AND i.total_amount = item.total_amount
                  AND p.amount = i.total_amount AND p.gateway = 'stripe' AND p.paid_at IS NOT NULL
                  AND (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) = 1
                  AND (SELECT COUNT(*) FROM invoices WHERE order_id = o.id) = 1
                  AND (SELECT COUNT(*) FROM payments WHERE invoice_id = i.id) = 1
                LIMIT 2
                SQL);
            $query->execute([$serviceId, $customerId]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            return false;
        }
        if (count($rows) !== 1) {
            return false;
        }
        $row = $rows[0];
        /** @var mixed $audit */
        $audit = json_decode((string) $row['context_json'], true);
        return is_array($audit)
            && ($audit['order_id'] ?? null) === (int) $row['order_id']
            && ($audit['order_type'] ?? null) === $row['order_type']
            && ($audit['service_ids'] ?? null) === [$serviceId]
            && $row['reference'] === $row['session_id']
            && preg_match('/\Acs_[A-Za-z0-9_]{1,252}\z/D', (string) $row['reference']) === 1;
    }
}
