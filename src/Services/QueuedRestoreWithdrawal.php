<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;

final class QueuedRestoreWithdrawal
{
    public const MESSAGE = 'Unstarted restore withdrawn. The saved backup and website were not changed.';

    /** @return array{serviceId:int,backupId:int,restoreId:int,receipt:string}|null */
    public static function preview(PDO $pdo, int $jobId): ?array
    {
        return self::binding($pdo, $jobId, '');
    }

    public static function withdraw(PDO $pdo, int $jobId, int $actorId, string $receipt): void
    {
        $before = self::binding($pdo, $jobId, '');
        if ($before === null || !hash_equals($before['receipt'], $receipt)) {
            throw new DomainException('That restore is no longer eligible for withdrawal.');
        }

        ManualBackupTransaction::run($pdo, static function () use ($pdo, $before, $jobId, $actorId, $receipt): void {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            if (self::query($pdo, 'SELECT id FROM users WHERE id=? AND is_active=1' . $lock, [$actorId])->fetchColumn() === false
                || self::query($pdo, "SELECT r.id FROM roles r JOIN user_roles ur ON ur.role_id=r.id
                    WHERE ur.user_id=? AND r.name='admin'" . $lock, [$actorId])->fetchColumn() === false) {
                throw new DomainException('An active administrator must withdraw this restore.');
            }
            // The restore workers and terminal queue transitions use the same service-first ordering.
            if (self::query($pdo, 'SELECT id FROM services WHERE id=?' . $lock, [$before['serviceId']])->fetchColumn() === false) {
                throw new DomainException('That restore is no longer eligible for withdrawal.');
            }
            $current = self::binding($pdo, $jobId, $lock);
            if ($current === null || $current['serviceId'] !== $before['serviceId']
                || $current['backupId'] !== $before['backupId'] || $current['restoreId'] !== $before['restoreId']
                || !hash_equals($current['receipt'], $receipt)) {
                throw new DomainException('That restore is no longer eligible for withdrawal.');
            }

            if (self::query($pdo, "UPDATE jobs SET status='cancelled', completed_at=NOW(), updated_at=NOW()
                WHERE id=? AND type='backup.restore' AND status='queued' AND attempts=0
                  AND reserved_at IS NULL AND reserved_by IS NULL AND completed_at IS NULL", [$jobId])->rowCount() !== 1
                || self::query($pdo, "UPDATE backup_restores SET status='cancelled', notes=?, completed_at=NOW()
                    WHERE id=? AND service_id=? AND backup_id=? AND status='queued'
                      AND execution_claim IS NULL AND started_at IS NULL AND completed_at IS NULL",
                    [self::MESSAGE,$current['restoreId'],$current['serviceId'],$current['backupId']])->rowCount() !== 1) {
                throw new DomainException('That restore changed before it could be withdrawn.');
            }

            self::query($pdo, "INSERT INTO service_events(service_id,event_type,message,created_at)
                VALUES(?,'backup_restore_withdrawn',?,NOW())", [$current['serviceId'],self::MESSAGE]);
            self::query($pdo, "INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,context_json,created_at)
                VALUES(?,'backup.restore_withdrawn','backup_restore',?,?,NOW())",
                [$actorId,$current['restoreId'],json_encode(['job_id'=>$jobId,'service_id'=>$current['serviceId'],
                    'backup_id'=>$current['backupId']], JSON_THROW_ON_ERROR)]);
        }, ['backup_restores', 'job_attempts', 'roles', 'user_roles']);
    }

    /** @return array{serviceId:int,backupId:int,restoreId:int,receipt:string}|null */
    private static function binding(PDO $pdo, int $jobId, string $lock): ?array
    {
        if ($jobId < 1) { return null; }
        $job = self::query($pdo, "SELECT payload_json FROM jobs
              WHERE id=? AND type='backup.restore' AND status='queued' AND attempts=0
                AND reserved_at IS NULL AND reserved_by IS NULL AND completed_at IS NULL", [$jobId], $lock)->fetch(PDO::FETCH_ASSOC);
        if (!is_array($job) || !is_string($job['payload_json'] ?? null) || strlen($job['payload_json']) > 2048) { return null; }
        /** @var mixed $payload */
        $payload = json_decode($job['payload_json'], true, 8);
        if (!is_array($payload) || !is_int($payload['service_id'] ?? null) || !is_int($payload['backup_id'] ?? null)
            || !is_int($payload['backup_restore_id'] ?? null) || min($payload['service_id'],$payload['backup_id'],$payload['backup_restore_id']) < 1
            || !in_array($payload['recovery_scope'] ?? null, [BackupRecoveryScope::BUILDER_METADATA, CheckedBuilderReleaseBackup::SCOPE], true)) {
            return null;
        }
        $ids = [$payload['backup_restore_id'],$payload['service_id'],$payload['backup_id']];
        if (self::query($pdo, 'SELECT id FROM job_attempts WHERE job_id=? LIMIT 1', [$jobId], $lock)->fetchColumn() !== false
            || self::query($pdo, "SELECT r.id FROM backup_restores r JOIN backups b ON b.id=r.backup_id AND b.service_id=r.service_id
                WHERE r.id=? AND r.service_id=? AND r.backup_id=? AND r.status='queued'
                  AND r.execution_claim IS NULL AND r.started_at IS NULL AND r.completed_at IS NULL", $ids, $lock)->fetchColumn() === false
            || self::query($pdo, "SELECT id FROM jobs WHERE id<>? AND type='backup.restore' AND status IN ('queued','running')
                AND CAST(CASE WHEN LENGTH(payload_json)<=2048 AND JSON_VALID(payload_json)
                    THEN JSON_EXTRACT(payload_json,'$.backup_restore_id') ELSE NULL END AS CHAR) IN (?,?) LIMIT 1",
                [$jobId,(string)$ids[0],json_encode((string)$ids[0], JSON_THROW_ON_ERROR)])->fetchColumn() !== false) {
            return null;
        }
        return ['serviceId'=>$ids[1],'backupId'=>$ids[2],'restoreId'=>$ids[0],
            'receipt'=>hash('sha256', $jobId . ':' . $job['payload_json'])];
    }

    /** @param list<int|string> $args */
    private static function query(PDO $pdo, string $sql, array $args, string $lock = ''): PDOStatement
    {
        $statement = $pdo->prepare($sql . $lock);
        if ($statement === false || !$statement->execute($args)) {
            throw new RuntimeException('The restore withdrawal could not be confirmed.');
        }
        return $statement;
    }
}
