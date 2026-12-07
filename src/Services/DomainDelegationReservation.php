<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Owns the per-domain transactional reservation for the DNS worker queue.
 *
 * @psalm-api Entry point for customer and scheduled delegation checks.
 */
final class DomainDelegationReservation
{
    public static function reserve(Application $app, int $serviceId, int $domainId, ?int $actorUserId): ?int
    {
        $pdo = $app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('DNS check queue requires a transactional PDO connection.');
        }
        self::beginDelegationQueueTransaction($pdo);
        try {
            $binding = ['domain_id'=>$domainId, 'service_id'=>$serviceId];
            if ($driver === 'sqlite') {
                // SQLite does not support SELECT FOR UPDATE.
                $reserve = $pdo->prepare('UPDATE domains SET id=id WHERE id=:domain_id AND service_id=:service_id');
                $reserve->execute($binding);
            }
            // All enqueue callers serialize on the current domain identity.
            $domain = $pdo->prepare('SELECT id FROM domains WHERE id=:domain_id AND service_id=:service_id'
                . ($driver === 'mysql' ? ' FOR UPDATE' : ''));
            $domain->execute($binding);
            if ($domain->fetchColumn() === false) {
                $pdo->rollBack();
                return null;
            }
            $existing = $pdo->prepare("SELECT id FROM jobs WHERE type='domain.verify_delegation'
                AND status IN ('queued','running')
                AND JSON_EXTRACT(payload_json, '$.domain_id')=:domain_id
                AND JSON_EXTRACT(payload_json, '$.service_id')=:service_id ORDER BY id LIMIT 1");
            $existing->bindValue('domain_id', $domainId, PDO::PARAM_INT);
            $existing->bindValue('service_id', $serviceId, PDO::PARAM_INT);
            $existing->execute();
            $savedId = CustomerSupportGrants::id($existing->fetchColumn());
            $jobId = $savedId === null ? $app->queue()->dispatch('domain.verify_delegation', $binding, $actorUserId)
                : $savedId;
            if ($jobId < 1 || !$pdo->commit()) {
                throw new RuntimeException('DNS check queue outcome could not be confirmed.');
            }
            return $jobId;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    private static function beginDelegationQueueTransaction(PDO $pdo): void
    {
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('DNS check queue requires a new transaction.');
        }
    }
}
