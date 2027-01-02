<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

/** A recent worker observation for the owner. Never changes service or billing state. */
enum WebsiteSetupProgress
{
    case Waiting;
    case Retry;
    case Running;
    case Stopped;
    case Unconfirmed;

    /** @param array<mixed> $service Already scoped by ServiceQueryService::forCustomer. */
    public static function forOwner(PDO $pdo, array $service, int $customerId): ?self
    {
        $id = PlatformSuperAdmin::id($service['id'] ?? null);
        if ($id === null || $customerId < 1 || PlatformSuperAdmin::id($service['customer_id'] ?? null) !== $customerId
            || ($service['service_type'] ?? null) !== 'website_hosting'
            || !in_array($service['status'] ?? null, ['queued', 'provisioning'], true)
            || (new SiteHealthChecklist())->deliveryHeld($service)) {
            return null;
        }

        // A failed preflight leaves no provisioning step. Inspect a bounded, contiguous
        // tail of the queue so an older failure can never outrank a newer intent.
        // Do not select payloads, errors, worker names or other customers' records.
        try {
            $statement = $pdo->prepare(<<<'SQL'
                SELECT j.type, j.status, j.attempts, j.max_attempts,
                       CASE WHEN CAST(JSON_EXTRACT(j.payload_json, '$.expected_customer_id') AS CHAR) = :expected
                            THEN 1 ELSE 0 END AS bound
                  FROM (SELECT id FROM jobs ORDER BY id DESC LIMIT 512) recent
                  JOIN jobs j ON j.id = recent.id
                  JOIN services s ON s.id = :service AND s.customer_id = :customer
                       AND s.service_type = 'website_hosting' AND s.status = :status
                 WHERE j.type IN ('service.provision', 'service.suspend', 'service.reactivate')
                   AND CAST(JSON_EXTRACT(j.payload_json, '$.service_id') AS CHAR) = :target
                 ORDER BY j.id DESC LIMIT 1
                SQL);
            $statement->execute([
                'service' => $id, 'customer' => $customerId, 'status' => $service['status'],
                'target' => (string) $id, 'expected' => (string) $customerId,
            ]);
            $job = $statement->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            // The service page and saved payment details must still be available.
            return self::Unconfirmed;
        }
        if ($job === false || (int) $job['bound'] !== 1 || $job['type'] !== 'service.provision') {
            return self::Unconfirmed;
        }

        return match ($job['status']) {
            'failed' => self::Stopped,
            'running' => self::Running,
            'queued' => match (true) {
                (int) $job['attempts'] >= (int) $job['max_attempts'] => self::Stopped,
                (int) $job['attempts'] > 0 => self::Retry,
                default => self::Waiting,
            },
            default => self::Unconfirmed,
        };
    }
}
