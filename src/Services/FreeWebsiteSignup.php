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
                AND EXISTS (SELECT 1 FROM free_website_enrollments g WHERE g.customer_id = s.customer_id
                    AND g.plan_id = s.plan_id AND g.service_id = s.id AND g.consumed_at IS NOT NULL)
                AND EXISTS (SELECT 1 FROM service_events e WHERE e.service_id = s.id AND e.event_type = 'free_website_granted')");
        $query->execute([(int) ($service['id'] ?? 0), (int) ($service['customer_id'] ?? 0), (int) ($service['plan_id'] ?? 0)]);
        $terms = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($terms) && self::eligible($terms);
    }

    /** @return array<int, array{started: bool, service_id: ?int}> */
    public function enrollmentStates(int $customerId): array
    {
        $query = $this->app->db()->pdo()->prepare("SELECT g.plan_id, g.consumed_at, g.service_id AS recorded_service_id, s.id AS owned_service_id
            FROM free_website_enrollments g
            LEFT JOIN services s ON s.id = g.service_id AND s.customer_id = g.customer_id
                AND s.plan_id = g.plan_id AND s.service_type = 'website_hosting' AND s.billing_status = 'not_required'
                AND EXISTS (SELECT 1 FROM service_events e WHERE e.service_id = s.id AND e.event_type = 'free_website_granted')
            WHERE g.customer_id = ?");
        $query->execute([$customerId]);
        $states = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $started = $row['consumed_at'] !== null || $row['recorded_service_id'] !== null;
            $states[(int) $row['plan_id']] = ['started' => $started,
                'service_id' => $row['consumed_at'] !== null && $row['owned_service_id'] !== null ? (int) $row['owned_service_id'] : null];
        }
        return $states;
    }

    public function approve(int $customerId, int $planId, int $actorUserId): bool
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Free website enrollment is unavailable.');
        }
        try {
            $this->requireTransactionalStorage($pdo);
            if (PlatformSuperAdmin::ownerId($pdo, true) === null
                || (new PlatformSuperAdmin($this->app))->currentAccess() === null
                || PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null) !== $actorUserId) {
                throw new RuntimeException('Super admin access is required.');
            }
            $plan = $this->lockOffer($pdo, $planId);
            if (!(new RawHostingPurchasePolicy($this->app))->allowsStandardOffer($plan)) {
                throw new RuntimeException('The selected hosting plan is not available.');
            }
            $customer = $pdo->prepare("SELECT id FROM customers WHERE id = ? AND status = 'active' FOR UPDATE");
            $customer->execute([$customerId]);
            if ($customer->fetchColumn() === false) {
                throw new RuntimeException('Choose an active customer for enrollment.');
            }
            if ($this->lockEnrollment($pdo, $customerId, $planId) !== null) {
                $pdo->commit();
                return false;
            }
            $add = $pdo->prepare('INSERT INTO free_website_enrollments (customer_id, plan_id, approved_by, approved_at) VALUES (?, ?, ?, NOW())');
            $add->execute([$customerId, $planId, $actorUserId]);
            $this->app->audit()->log($actorUserId, 'catalog.free_website_approved', 'customer', $customerId, ['plan_id' => $planId]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Enrollment could not be confirmed.');
            }
            return true;
        } catch (\Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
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
            $this->requireTransactionalStorage($pdo);
            $plan = $this->lockOffer($pdo, $planId);
            $customer = $pdo->prepare("SELECT id FROM customers WHERE id = ? AND status = 'active' FOR UPDATE");
            $customer->execute([$customerId]);
            if ($customer->fetchColumn() === false) {
                throw new RuntimeException('This customer account cannot start a free website.');
            }
            $grant = $this->lockEnrollment($pdo, $customerId, $planId);
            if ($grant === null) {
                throw new RuntimeException('This free website requires approval for your account. Contact SiteCritter support.');
            }
            if ($grant['consumed_at'] !== null) {
                if ($grant['service_id'] === null) {
                    throw new RuntimeException('This free website approval has already been used.');
                }
                $serviceId = (int) $grant['service_id'];
                if (!$this->grantedTo(['id'=>$serviceId, 'customer_id'=>$customerId, 'plan_id'=>$planId,
                    'service_type'=>'website_hosting', 'billing_status'=>'not_required'])) {
                    throw new RuntimeException('This free website approval has already been used.');
                }
                $pdo->commit();
                return $serviceId;
            }

            if (!(new RawHostingPurchasePolicy($this->app))->allowsStandardOffer($plan)) {
                throw new RuntimeException('The selected hosting plan is not available.');
            }

            $create = $pdo->prepare("INSERT INTO services
                (customer_id, plan_id, name, service_type, status, billing_status, created_at, updated_at)
                VALUES (?, ?, ?, 'website_hosting', 'queued', 'not_required', NOW(), NOW())");
            $name = CatalogLabel::service((string) $plan['product_name'], (string) $plan['plan_name']);
            $create->execute([$customerId, $planId, $name]);
            $serviceId = (int) $pdo->lastInsertId();
            $consume = $pdo->prepare('UPDATE free_website_enrollments SET service_id = ?, consumed_at = NOW()
                WHERE customer_id = ? AND plan_id = ? AND consumed_at IS NULL');
            $consume->execute([$serviceId, $customerId, $planId]);
            if ($consume->rowCount() !== 1) {
                throw new RuntimeException('Free website approval could not be consumed.');
            }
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

    /** @return array<mixed> */
    private function lockOffer(PDO $pdo, int $planId): array
    {
        // Serialize admission with other claims and removal from sale.
        $offer = $pdo->prepare('SELECT pl.id, pl.price_monthly, pl.currency, pl.billing_model, pl.billing_unit_amount,
                pl.free_website_signup, pl.raw_hosting_pilot, pl.builder_enabled, pl.name AS plan_name, p.name AS product_name, p.service_type
            FROM plans pl JOIN products p ON p.id = pl.product_id
            WHERE pl.id = ? AND pl.is_active = 1 AND p.is_active = 1 FOR UPDATE');
        $offer->execute([$planId]);
        $plan = $offer->fetch(PDO::FETCH_ASSOC);
        if (!is_array($plan) || (new RawHostingPurchasePolicy($this->app))->restricted($plan) || !self::eligible($plan)) {
            throw new RuntimeException('That free website plan is no longer available.');
        }
        return $plan;
    }

    /** @return array<mixed>|null */
    private function lockEnrollment(PDO $pdo, int $customerId, int $planId): ?array
    {
        $stmt = $pdo->prepare('SELECT service_id, consumed_at FROM free_website_enrollments WHERE customer_id = ? AND plan_id = ? FOR UPDATE');
        $stmt->execute([$customerId, $planId]);
        $grant = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($grant) ? $grant : null;
    }

    private function requireTransactionalStorage(PDO $pdo): void
    {
        $storage = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
            AND TABLE_NAME IN ('products','plans','services','service_events','jobs','audit_logs','free_website_enrollments')");
        if (!$storage instanceof \PDOStatement || (int) $storage->fetchColumn() !== 7) {
            throw new RuntimeException('Free signup requires transactional service storage.');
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
