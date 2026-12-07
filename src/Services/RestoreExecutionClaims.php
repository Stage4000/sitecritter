<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;
use Throwable;

final class RestoreExecutionClaims
{
    public const EFFECT_FAILED = 'Builder content and settings restore failed. Review the restore history before retrying.';
    public const NOT_STARTED = 'This restore did not start before its job failed. Review other pending restores before requesting another.';

    public function __construct(private readonly Application $app)
    {
    }

    /**
     * Acquire the service lock before JobQueue locks its job/attempt rows.
     * Hints never authorize a restore, and malformed/foreign jobs cannot alter one.
     * @return array{job_id:int,payload_json:string,restore_id:int,backup_id:int,service_id:int,deferred:bool}|null
     */
    public function lockJobFailure(int $jobId, bool $deferred = false): ?array
    {
        $pdo = $this->app->db()->pdo();
        if (!$pdo->inTransaction()) { throw new RuntimeException('Restore job failure requires an owned queue transaction.'); }
        $query = $pdo->prepare('SELECT type, payload_json FROM jobs WHERE id = :id');
        $query->execute(['id' => $jobId]);
        $job = $query->fetch(PDO::FETCH_ASSOC);
        if (!$job || $job['type'] !== 'backup.restore') { return null; }
        $payload = json_decode((string) $job['payload_json'], true);
        if (!is_array($payload)) { return null; }
        $restoreId = self::positiveId($payload['backup_restore_id'] ?? null);
        $backupId = self::positiveId($payload['backup_id'] ?? null);
        if ($restoreId === null || $backupId === null) { return null; }
        $restore = $this->findRecord($pdo, 'backup_restores', $restoreId);
        $backup = $this->findRecord($pdo, 'backups', $backupId);
        if (!$deferred && !self::legacyJob($payload, $backup)) { return null; }
        $serviceId = self::positiveId($restore['service_id'] ?? null);
        if ($serviceId === null || (int) ($restore['backup_id'] ?? 0) !== $backupId
            || (int) ($backup['service_id'] ?? 0) !== $serviceId
            || (array_key_exists('service_id', $payload) && self::positiveId($payload['service_id']) !== $serviceId)) {
            return null;
        }
        $this->lockService($pdo, $serviceId);
        RestoreExecutionTransaction::assertQueueTransition($pdo);
        return ['job_id' => $jobId, 'payload_json' => (string) $job['payload_json'],
            'restore_id' => $restoreId, 'backup_id' => $backupId, 'service_id' => $serviceId, 'deferred' => $deferred];
    }

    /**
     * Called only after exact job/attempt ownership has produced a terminal failure,
     * in the same SQL transaction. An admitted or possibly-started restore is never cleared.
     * @param array<mixed> $job
     * @param array{job_id:int,payload_json:string,restore_id:int,backup_id:int,service_id:int,deferred:bool} $context
     */
    public function finishUnstartedJob(array $job, array $context): void
    {
        $pdo = $this->app->db()->pdo();
        if (!$pdo->inTransaction()) { throw new RuntimeException('Restore job failure requires an owned queue transaction.'); }
        if ((int) $job['id'] !== $context['job_id'] || $job['type'] !== 'backup.restore'
            || $job['payload_json'] !== $context['payload_json']) {
            throw new RestoreExecutionRejected('Restore job binding changed before failure recording.');
        }
        $lock = $this->lockService($pdo, $context['service_id']);
        $terminal = $pdo->prepare('SELECT type, status, payload_json FROM jobs WHERE id = :id' . $lock);
        $terminal->execute(['id' => $context['job_id']]);
        $currentJob = $terminal->fetch(PDO::FETCH_ASSOC);
        if (!$currentJob || $currentJob['type'] !== 'backup.restore' || $currentJob['status'] !== 'failed'
            || $currentJob['payload_json'] !== $context['payload_json']) {
            throw new RestoreExecutionRejected('Restore job is not the confirmed terminal failure.');
        }
        $backup = $this->findRecord($pdo, 'backups', $context['backup_id'], $lock);
        $restore = $this->findRecord($pdo, 'backup_restores', $context['restore_id'], $lock);
        $payload = json_decode($context['payload_json'], true);
        if (!$context['deferred'] && (!is_array($payload) || !self::legacyJob($payload, $backup))) { return; }
        if ((int) ($backup['service_id'] ?? 0) !== $context['service_id']
            || (int) ($restore['service_id'] ?? 0) !== $context['service_id']
            || (int) ($restore['backup_id'] ?? 0) !== $context['backup_id']) {
            throw new RestoreExecutionRejected('Restore ownership changed before job failure recording.');
        }
        if (($restore['status'] ?? null) !== 'queued' || !array_key_exists('execution_claim', $restore)
            || $restore['execution_claim'] !== null || ($restore['started_at'] ?? null) !== null) {
            return;
        }
        $update = $pdo->prepare("UPDATE backup_restores SET status = 'failed', last_error = :message
            WHERE id = :id AND service_id = :service AND backup_id = :backup AND status = 'queued'
                AND execution_claim IS NULL AND started_at IS NULL");
        $update->execute(['message' => self::NOT_STARTED, 'id' => $context['restore_id'],
            'service' => $context['service_id'], 'backup' => $context['backup_id']]);
        if ($update->rowCount() !== 1) { throw new RestoreExecutionRejected('Unstarted restore changed during job failure recording.'); }
        $event = $pdo->prepare('INSERT INTO service_events(service_id, event_type, message, created_at)
            VALUES(:service, :event, :message, NOW())');
        $event->execute(['service' => $context['service_id'], 'event' => 'backup_restore_not_started', 'message' => self::NOT_STARTED]);
    }

    private static function positiveId(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) { return null; }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    /**
     * @param array<mixed> $payload
     * @param array<mixed> $backup
     */
    private static function legacyJob(array $payload, array $backup): bool
    {
        $summary = json_decode((string) ($backup['content_summary_json'] ?? ''), true);
        return ($payload['recovery_scope'] ?? BackupRecoveryScope::BUILDER_METADATA) === BackupRecoveryScope::BUILDER_METADATA
            && (!is_array($summary) || ($summary['version'] ?? 1) === 1);
    }

    /** @return array{restore: array<mixed>, backup: array<mixed>, claim: string}|null */
    public function claim(int $restoreId, int $backupId): ?array
    {
        if ($restoreId < 1 || $backupId < 1) {
            throw new RestoreExecutionRejected('Backup restore job is missing required identifiers.');
        }
        $pdo = $this->app->db()->pdo();

        // The unlocked binding supplies the service ID for lock ordering.
        try {
            $hint = $this->findRecord($pdo, 'backup_restores', $restoreId);
            $hintBackup = $this->findRecord($pdo, 'backups', $backupId);
        } catch (Throwable $error) {
            throw new RuntimeException('Backup restore records could not be verified.', 0, $error);
        }
        $serviceId = $this->verifyBinding($hint, $hintBackup, $backupId);

        return RestoreExecutionTransaction::run($pdo, function () use ($pdo, $serviceId, $restoreId, $backupId): ?array {
            $lock = $this->lockService($pdo, $serviceId);
            $backup = $this->findRecord($pdo, 'backups', $backupId, $lock);
            $restore = $this->findRecord($pdo, 'backup_restores', $restoreId, $lock);
            if ($this->verifyBinding($restore, $backup, $backupId) !== $serviceId) {
                throw new RestoreExecutionRejected('Backup restore and backup belong to different services.');
            }
            if (!array_key_exists('execution_claim', $restore)) {
                throw new RestoreExecutionRejected('Restore execution migration is required.');
            }
            $status = (string) $restore['status'];
            if (in_array($status, ['completed', 'cancelled'], true)) {
                return null;
            }
            if ($status === 'failed') {
                $newer = $pdo->prepare('SELECT id FROM backup_restores
                    WHERE service_id = :service AND id > :id ORDER BY id LIMIT 1' . $lock);
                $newer->execute(['service' => $serviceId, 'id' => $restoreId]);
                if ($newer->fetchColumn() !== false) {
                    return null;
                }
            }
            if (!in_array($status, ['queued', 'failed'], true)) {
                throw new RestoreExecutionRejected('Restore execution is running or unresolved; automatic takeover is disabled.');
            }

            $summary = json_decode((string) ($backup['content_summary_json'] ?? ''), true);
            if (is_array($summary) && ($summary['version'] ?? 1) !== 1) {
                throw new RestoreExecutionRejected('This snapshot requires its own recovery option.');
            }
            $running = $pdo->prepare("SELECT id FROM backup_restores
                WHERE service_id = :service AND status = 'running' ORDER BY id LIMIT 1" . $lock);
            $running->execute(['service' => $serviceId]);
            if ($running->fetchColumn() !== false) {
                throw new RestoreExecutionRejected('Another restore execution is running or unresolved for this service.');
            }

            $claim = bin2hex(random_bytes(32));
            $update = $pdo->prepare("UPDATE backup_restores
                SET status = 'running', execution_claim = :claim, started_at = NOW(), last_error = NULL
                WHERE id = :id AND service_id = :service AND status = :status");
            $update->execute(['claim' => $claim, 'id' => $restoreId, 'service' => $serviceId, 'status' => $status]);
            if ($update->rowCount() !== 1) {
                throw new RestoreExecutionRejected('Restore execution state changed before admission.');
            }
            return ['restore' => $restore, 'backup' => $backup, 'claim' => $claim];
        });
    }

    /** @param array{restore: array<mixed>, backup: array<mixed>, claim: string} $execution */
    public function finish(array $execution, ?Throwable $effectError): ?string
    {
        $serviceId = (int) $execution['restore']['service_id'];
        $restoreId = (int) $execution['restore']['id'];
        $backupId = (int) $execution['backup']['id'];
        $claim = $execution['claim'];
        if (preg_match('/\A[a-f0-9]{64}\z/', $claim) !== 1) {
            throw new RestoreExecutionRejected('Invalid restore execution claim.');
        }

        $message = $effectError === null ? null : self::failureMessage($effectError);
        $pdo = $this->app->db()->pdo();
        RestoreExecutionTransaction::run($pdo, function () use ($pdo, $serviceId, $restoreId, $backupId, $claim, $message): void {
            $lock = $this->lockService($pdo, $serviceId);
            $current = $this->findRecord($pdo, 'backup_restores', $restoreId, $lock);
            if ((int) ($current['service_id'] ?? 0) !== $serviceId || (int) ($current['backup_id'] ?? 0) !== $backupId
                || ($current['status'] ?? null) !== 'running' || !is_string($current['execution_claim'] ?? null)
                || !hash_equals($current['execution_claim'], $claim)) {
                throw new RestoreExecutionRejected('Restore execution claim no longer owns finalization.');
            }

            $failed = $message !== null;
            $status = $failed ? 'failed' : 'completed';
            $update = $pdo->prepare("UPDATE backup_restores
                SET status = :status, notes = :notes, last_error = :error,
                    completed_at = CASE WHEN :completed = 1 THEN NOW() ELSE completed_at END
                WHERE id = :id AND status = 'running' AND execution_claim = :claim");
            $update->execute([
                'status' => $status,
                'notes' => $failed ? $current['notes'] : 'Backup restored from snapshot file.',
                'error' => $message,
                'completed' => $failed ? 0 : 1,
                'id' => $restoreId,
                'claim' => $claim,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RestoreExecutionRejected('Restore execution claim changed during finalization.');
            }

            $event = $pdo->prepare('INSERT INTO service_events (service_id, event_type, message, created_at)
                VALUES (:service, :event, :message, NOW())');
            $event->execute([
                'service' => $serviceId,
                'event' => 'backup_restore_' . $status,
                'message' => $message ?? 'Backup #' . $backupId . ' restored successfully.',
            ]);
            $this->app->notifications()->notifyService(
                $serviceId,
                'backup.restore_' . $status,
                $failed ? 'Backup restore failed' : 'Backup restored',
                $message ?? 'A backup restore completed successfully for this service.',
                ['backup_id' => $backupId, 'backup_restore_id' => $restoreId]
            );
            if (!$failed) {
                $actor = (int) ($current['requested_by_user_id'] ?? 0);
                $this->app->audit()->log($actor > 0 ? $actor : null, 'backup.restore_completed', 'backup_restore', $restoreId, [
                    'service_id' => $serviceId,
                    'backup_id' => $backupId,
                ]);
            }
        });

        return $message;
    }

    /**
     * @param array<mixed> $restore
     * @param array<mixed> $backup
     */
    private function verifyBinding(array $restore, array $backup, int $backupId): int
    {
        $serviceId = (int) ($restore['service_id'] ?? 0);
        if ((int) ($restore['backup_id'] ?? 0) !== $backupId || $serviceId < 1) {
            throw new RestoreExecutionRejected('Backup restore record not found.');
        }
        if (($backup['status'] ?? null) !== 'completed' || empty($backup['storage_path'])) {
            throw new RestoreExecutionRejected('Backup file is not available for restore.');
        }
        if ((int) ($backup['service_id'] ?? 0) !== $serviceId) {
            throw new RestoreExecutionRejected('Backup restore and backup belong to different services.');
        }
        return $serviceId;
    }

    /**
     * @param 'backups'|'backup_restores' $table
     * @return array<mixed>
     */
    private function findRecord(PDO $pdo, string $table, int $id, string $lock = ''): array
    {
        $query = $pdo->prepare('SELECT * FROM ' . $table . ' WHERE id = :id LIMIT 1' . $lock);
        $query->execute(['id' => $id]);
        return $query->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function lockService(PDO $pdo, int $serviceId): string
    {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $service = $pdo->prepare('SELECT id FROM services WHERE id = :id' . $lock);
        $service->execute(['id' => $serviceId]);
        if ($service->fetchColumn() === false) {
            throw new RestoreExecutionRejected('Restore service unavailable.');
        }
        return $lock;
    }

    private static function failureMessage(Throwable $error): string
    {
        // Preserve specific application guidance while keeping SQL, filesystem and provider diagnostics private.
        return match ($error->getMessage()) {
            'Backup snapshot file could not be found.',
            'Backup snapshot integrity check failed. Restore stopped.',
            'Backup verification metadata is missing or invalid. Create a new backup before restoring.',
            'This snapshot requires its own recovery option.',
            'This website uses checked releases. Legacy output or recovery is held until its complete release data and runtime are verified.',
            'This website has checked release history. Repair requires its original binding and a checked release backup.',
            'Backup snapshot does not belong to this service.',
            'This backup does not include website data.',
            'Backup website path does not match this service destination.',
            'Backup website pages are invalid.',
            'Backup page slug is not a safe website path.',
            'Backup destination must contain real directories.',
            'Backup output must be a regular file, not a link or directory.',
            BuilderPageAccess::BLOCKED => $error->getMessage(),
            default => self::EFFECT_FAILED,
        };
    }
}
