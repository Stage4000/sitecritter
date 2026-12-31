<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** New, paid, monthly Builder contracts only. Plan entitlement alone never grants ownership. */
final class BuilderWorkspaceOrder
{
    public const MODEL = 'builder_month_from_ready';
    public const PREPAID = 'builder_hosting_prepaid';

    /** @param array<mixed> $subscription */
    public static function isContract(array $subscription): bool
    {
        return ($subscription['billing_model'] ?? null) === self::MODEL;
    }

    /** @param array<mixed> $subscription */
    public static function assertPrice(array $subscription): void
    {
        if (!self::isContract($subscription) || !in_array($subscription['billing_quantity'] ?? null, [1, '1'], true)
            || !isset($subscription['billing_unit_amount'], $subscription['current_amount'])
            || $subscription['billing_unit_amount'] !== $subscription['current_amount']
            || ($subscription['billing_interval'] ?? null) !== 'month'
            || !in_array($subscription['interval_count'] ?? null, [1, '1'], true)
            || ($subscription['currency'] ?? null) !== 'USD') {
            throw new RuntimeException('Builder subscription terms do not match the purchased month.');
        }
    }

    /**
     * Read before preparing files and again under the final service lock.
     * A completed job may run again. It must never recreate an enrolled site.
     */
    public static function awaitingSetup(PDO $pdo, int $serviceId): bool
    {
        $marker = $pdo->prepare("SELECT event_type FROM service_events WHERE service_id=?
            AND event_type IN ('builder_hosting_prepaid','raw_hosting_prepaid') LIMIT 2");
        $marker->execute([$serviceId]);
        $markers = $marker->fetchAll(PDO::FETCH_COLUMN);
        $lock = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        if (!in_array(self::PREPAID, $markers, true)) {
            // Losing a marker cannot silently route a paid Builder order to
            // legacy provisioning, which would leave it active but uneditable.
            $contract = $pdo->prepare("SELECT * FROM subscriptions WHERE service_id=? LIMIT 2" . $lock);
            $contract->execute([$serviceId]);
            foreach ($contract->fetchAll(PDO::FETCH_ASSOC) as $subscription) {
                if (self::isContract($subscription)) {
                    throw new RuntimeException('Builder setup is missing the original prepayment record.');
                }
            }
            return false;
        }
        $query = $pdo->prepare("SELECT sub.*, s.billing_status, s.service_type, s.parent_hold_service_id,
                pl.builder_enabled, pl.raw_hosting_pilot, c.status AS customer_status
            FROM services s JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=s.customer_id
            JOIN plans pl ON pl.id=s.plan_id JOIN customers c ON c.id=s.customer_id
            WHERE s.id=? LIMIT 2" . $lock);
        $query->execute([$serviceId]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($markers !== [self::PREPAID] || count($rows) !== 1) {
            throw new RuntimeException('Builder setup requires exactly one paid subscription.');
        }
        $row = $rows[0];
        self::assertPrice($row);
        if ($row['status'] === 'active' && $row['activated_at'] !== null && $row['billing_status'] === 'current') {
            return false;
        }
        if ($row['status'] !== 'pending_activation' || $row['billing_status'] !== 'paid'
            || $row['customer_status'] !== 'active' || $row['parent_hold_service_id'] !== null
            || $row['service_type'] !== 'website_hosting' || (int) $row['builder_enabled'] !== 1
            || (int) $row['raw_hosting_pilot'] !== 0) {
            throw new RuntimeException('This service is no longer eligible for first Builder setup.');
        }
        return true;
    }

    public static function assertUnused(PDO $pdo, int $serviceId): void
    {
        $existing = $pdo->prepare('SELECT id FROM websites WHERE service_id=? LIMIT 1 FOR UPDATE');
        $existing->execute([$serviceId]);
        if ($existing->fetchColumn() !== false) {
            throw new RuntimeException('An existing website requires review before Builder setup.');
        }
    }
}
