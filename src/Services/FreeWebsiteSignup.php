<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

final class FreeWebsiteSignup
{
    public function __construct(private readonly Application $app) {}

    /** @param array<mixed> $plan */
    public static function eligible(array $plan): bool
    {
        return ($plan['service_type'] ?? null) === 'website_hosting'
            && in_array($plan['free_website_signup'] ?? null, [1, '1'], true)
            && ($plan['price_monthly'] ?? null) === '0.00'
            && ($plan['currency'] ?? null) === 'USD'
            && ($plan['billing_model'] ?? null) === null
            && ($plan['billing_unit_amount'] ?? null) === null;
    }

    /** @param array<mixed> $service */
    public function grantedTo(array $service): bool
    {
        if (($service['service_type'] ?? null) !== 'website_hosting'
            || ($service['billing_status'] ?? null) !== 'not_required') {
            return false;
        }
        $pdo = $this->app->db()->pdo();
        $query = $pdo->prepare("SELECT pl.price_monthly, pl.currency, pl.billing_model, pl.billing_unit_amount,
                pl.free_website_signup, p.service_type
            FROM services s JOIN plans pl ON pl.id = s.plan_id JOIN products p ON p.id = pl.product_id
            WHERE s.id = ? AND s.customer_id = ? AND s.plan_id = ? AND s.service_type = 'website_hosting'
                AND s.billing_status = 'not_required'
                AND EXISTS (SELECT 1 FROM service_events e WHERE e.service_id = s.id AND e.event_type = 'free_website_granted')");
        $query->execute([(int) ($service['id'] ?? 0), (int) ($service['customer_id'] ?? 0), (int) ($service['plan_id'] ?? 0)]);
        $terms = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($terms) && self::eligible($terms);
    }

    public function start(int $customerId, int $planId, int $actorUserId): int
    {
        if (min($customerId, $planId, $actorUserId) < 1) {
            throw new RuntimeException('Choose an available free website plan.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Free signup is unavailable right now.');
        }

        try {
            $storage = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                AND TABLE_NAME IN ('products','plans','services','service_events','jobs','audit_logs')");
            if (!$storage instanceof \PDOStatement || (int) $storage->fetchColumn() !== 6) {
                throw new RuntimeException('Free signup requires transactional service storage.');
            }
            // The plan and product locks serialize claims and sale retirement.
            $offer = $pdo->prepare('SELECT pl.price_monthly, pl.currency, pl.billing_model, pl.billing_unit_amount,
                    pl.free_website_signup, pl.name AS plan_name, p.name AS product_name, p.service_type
                FROM plans pl JOIN products p ON p.id = pl.product_id
                WHERE pl.id = ? AND pl.is_active = 1 AND p.is_active = 1 FOR UPDATE');
            $offer->execute([$planId]);
            $plan = $offer->fetch(PDO::FETCH_ASSOC);
            if (!is_array($plan) || !self::eligible($plan)) {
                throw new RuntimeException('That free website plan is no longer available.');
            }
            $existing = $pdo->prepare('SELECT id, billing_status FROM services WHERE customer_id = ? AND plan_id = ? ORDER BY id LIMIT 1 FOR UPDATE');
            $existing->execute([$customerId, $planId]);
            $prior = $existing->fetch(PDO::FETCH_ASSOC);
            if (is_array($prior)) {
                if ($prior['billing_status'] !== 'not_required') {
                    throw new RuntimeException('This website plan is already associated with your account.');
                }
                $pdo->commit();
                return (int) $prior['id'];
            }

            $create = $pdo->prepare("INSERT INTO services
                (customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
                VALUES (?, ?, ?, 'website_hosting', 'queued', 'not_required', NOW(), NOW())");
            $create->execute([$customerId, $planId, $plan['product_name'] . ' - ' . $plan['plan_name']]);
            $serviceId = (int) $pdo->lastInsertId();
            $event = $pdo->prepare("INSERT INTO service_events (service_id, event_type, message, created_at)
                VALUES (?, 'free_website_granted', 'Free website queued for provisioning. No payment required.', NOW())");
            $event->execute([$serviceId]);
            $this->app->queue()->dispatch('service.provision', ['service_id' => $serviceId, 'expected_customer_id' => $customerId], $actorUserId);
            $this->app->audit()->log($actorUserId, 'catalog.free_website_started', 'service', $serviceId, ['plan_id' => $planId]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Free signup could not be confirmed.');
            }
            return $serviceId;
        } catch (\Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }

    /** Re-read transaction state after any failed write or commit. */
    private static function rollbackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
