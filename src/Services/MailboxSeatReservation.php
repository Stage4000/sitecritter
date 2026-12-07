<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Serializes inbox allocation against the current service and its saved slot limit.
 *
 * @psalm-api Application entry point for the customer mailbox-creation transaction.
 */
final class MailboxSeatReservation
{
    public const PURCHASED_QUOTA_MB = 1024;

    /** Returns whether the locked service uses purchased per-inbox terms. */
    public static function requireAvailable(PDO $pdo, int $customerId, int $serviceId): bool
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if (!$pdo->inTransaction() || (!$mysql && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite')) {
            throw new RuntimeException('Mailbox capacity requires a transactional database.');
        }
        $scope = ['service'=>$serviceId,'customer'=>$customerId];
        if (!$mysql) {
            $writeLock = $pdo->prepare("UPDATE services SET id=id
                WHERE id=:service AND customer_id=:customer AND service_type='email_service' AND status='active'");
            $writeLock->execute($scope);
        }
        // Lock the exact customer service, not the shared plan (different
        // customers on the same plan can still allocate independently).
        $service = $pdo->prepare("SELECT purchased_mailbox_slots, plan_id FROM services
            WHERE id=:service AND customer_id=:customer AND service_type='email_service' AND status='active'"
            . ($mysql ? ' FOR UPDATE' : ''));
        $service->execute($scope);
        $row = $service->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RuntimeException('Wait until the service is active before creating mailboxes.');
        }
        $hasPurchasedSeats = ($row['purchased_mailbox_slots'] ?? null) !== null;
        if ($hasPurchasedSeats) {
            if (!$mysql) {
                throw new RuntimeException('Purchased mailbox limits require transactional row locks.');
            }
            $limit = filter_var($row['purchased_mailbox_slots'], FILTER_VALIDATE_INT);
        } else {
            $planId = CustomerSupportGrants::id($row['plan_id'] ?? null);
            if ($planId === null) {
                throw new RuntimeException('This service has no usable mailbox allowance.');
            }
            $plan = $pdo->prepare('SELECT email_accounts FROM plans WHERE id=:id');
            $plan->execute(['id'=>$planId]);
            $limit = filter_var($plan->fetchColumn(), FILTER_VALIDATE_INT);
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM mailboxes WHERE service_id=:service');
        $count->execute(['service'=>$serviceId]);
        $used = filter_var($count->fetchColumn(), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $used === false || $used >= $limit) {
            throw new RuntimeException($hasPurchasedSeats ? 'This service has reached its purchased mailbox limit.'
                : 'This plan has reached its mailbox limit.');
        }

        return $hasPurchasedSeats;
    }
}
