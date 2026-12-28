<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class BackupService
{
    private const CHECKED_RESTORE_TABLES = [
        'roles', 'user_roles', 'backup_restores', 'websites', 'plans', 'domains',
        'website_redirect_drafts', 'website_builder_releases', 'website_pages', 'website_page_revisions', 'website_form_submissions',
    ];
    private const MAX_CHECKED_SNAPSHOT_BYTES = 40 * 1024 * 1024;

    public function __construct(private readonly Application $app)
    {
    }

    public function queueDailySweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('backup.daily_sweep', [], $actorUserId);
    }

    /** Trusted internal entry point. Customer requests must use the tenant-bound method below. */
    public function queueManualBackup(int $serviceId, ?int $actorUserId): int
    {
        return $this->queueManualRequest($serviceId, $actorUserId, null)['job_id'];
    }

    /** @psalm-api Job-ID entry point also used by hosted workflow fixtures. */
    public function queueManualBackupForCustomer(int $customerId, int $serviceId, int $actorUserId): int
    {
        return $this->requestManualBackupForCustomer($customerId, $serviceId, $actorUserId)['job_id'];
    }

    /** @return array{backup_id:int, job_id:int} */
    public function requestManualBackupForCustomer(int $customerId, int $serviceId, int $actorUserId): array
    {
        if ($customerId < 1 || $actorUserId < 1) {
            throw new \DomainException('Service not found.');
        }
        return $this->queueManualRequest($serviceId, $actorUserId, $customerId);
    }

    /** @return array{backup_id:int, job_id:int} */
    private function queueManualRequest(int $serviceId, ?int $actorUserId, ?int $customerId): array
    {
        if ($serviceId < 1) { throw new \DomainException('Service not found.'); }
        $pdo = $this->app->db()->pdo();
        return ManualBackupTransaction::run($pdo, function () use ($pdo, $serviceId, $actorUserId, $customerId): array {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            // Lock the service before checking existing manual work, serializing concurrent requests.
            $query = $pdo->prepare('SELECT customer_id FROM services WHERE id = :id' . $lock);
            $query->execute(['id' => $serviceId]);
            $owner = $query->fetchColumn();
            if ($owner === false || ($customerId !== null && (int) $owner !== $customerId)) {
                throw new \DomainException('Service not found.');
            }
            if ($customerId !== null) {
                $query = $pdo->prepare('SELECT customer_id, is_active FROM users WHERE id = :id' . $lock);
                $query->execute(['id' => $actorUserId]);
                $actor = $query->fetch(PDO::FETCH_ASSOC);
                if ($actor === false || (int) $actor['customer_id'] !== $customerId || (int) $actor['is_active'] !== 1) {
                    throw new \DomainException('Service not found.');
                }
            }
            $pending = $this->pendingManualBackupReference($serviceId, true);
            if ($pending !== null) {
                throw new ManualBackupPending($pending);
            }
            $insert = $this->app->db()->pdo()->prepare(
                'INSERT INTO backups (service_id, backup_type, status, created_at)
                 VALUES (:service_id, :backup_type, :status, NOW())'
            );
            $insert->execute([
                'service_id' => $serviceId,
                'backup_type' => 'manual',
                'status' => 'queued',
            ]);

            $backupId = (int) $this->app->db()->pdo()->lastInsertId();

            $event = $this->app->db()->pdo()->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'backup_queued',
                'message' => 'Manual backup queued.',
            ]);

            $this->app->notifications()->notifyService(
                $serviceId,
                'backup.queued',
                'Backup queued',
                'A manual backup has been queued for this service.',
                ['backup_id' => $backupId]
            );
            $this->app->audit()->log($actorUserId, 'backup.queued', 'backup', $backupId, [
                'service_id' => $serviceId,
            ]);

            $jobId = $this->app->queue()->dispatch('backup.create', [
                'service_id' => $serviceId,
                'backup_id' => $backupId,
            ], $actorUserId);
            return ['backup_id'=>$backupId, 'job_id'=>$jobId];
        });
    }

    /** The job is authoritative: legacy backup status can lag a failed or retryable worker. */
    public function hasPendingManualBackup(int $serviceId, bool $lock = false): bool
    {
        return $this->pendingManualBackupReference($serviceId, $lock) !== null;
    }

    private function pendingManualBackupReference(int $serviceId, bool $lock): ?int
    {
        if ($serviceId < 1) { return null; }
        $pdo = $this->app->db()->pdo();
        $locking = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare("SELECT b.id FROM backups b INNER JOIN jobs j
            ON b.id = CASE WHEN JSON_VALID(j.payload_json) THEN JSON_EXTRACT(j.payload_json, '$.backup_id') ELSE NULL END
            WHERE b.service_id = :service AND b.backup_type = 'manual'
              AND j.type = 'backup.create' AND j.status IN ('queued', 'running')
            ORDER BY j.id LIMIT 1" . $locking);
        $query->execute(['service' => $serviceId]);
        $reference = (int) $query->fetchColumn();
        return $reference > 0 ? $reference : null;
    }

    public function queueRestore(int $serviceId, int $backupId, ?int $actorUserId, string $recoveryScope = BackupRecoveryScope::BUILDER_METADATA): int
    {
        BackupRecoveryScope::assertSupported($recoveryScope);
        if ($recoveryScope === CheckedBuilderReleaseBackup::SCOPE) {
            return $this->queueCheckedRestore($serviceId, $backupId, $actorUserId);
        }
        $pdo = $this->app->db()->pdo();
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        try {
            return ManualBackupTransaction::run($pdo, function () use ($pdo, $lock, $serviceId, $backupId, $actorUserId): int {
                $this->lockRestoreService($pdo, $lock, $serviceId);
                $backup = $this->findBackup($backupId, $lock);
                if ($backup === null || (int) $backup['service_id'] !== $serviceId) {
                    throw new \DomainException('Backup not found for this service.');
                }
                if (BuilderService::usesCheckedReleases($this->app, $serviceId)) {
                    throw new \DomainException('This website uses checked releases. Legacy output or recovery is held until its complete release data and runtime are verified.');
                }
                if ($this->hasCheckedReleaseHistory($serviceId)) {
                    throw new \DomainException('This website has checked release history. Repair requires its original binding and a checked release backup.');
                }
                if ((string) $backup['status'] !== 'completed') {
                    throw new \DomainException('Only completed backups can be restored.');
                }
                $summary = $backup['content_summary_json']
                    ? json_decode((string) $backup['content_summary_json'], true) ?: []
                    : [];
                if (empty($summary['has_website'])) {
                    throw new \DomainException('This backup does not include restorable website data.');
                }
                if (!BackupSnapshotIntegrity::isVerifiable($summary['integrity'] ?? null)) {
                    throw new \DomainException('Backup verification metadata is missing or invalid. Create a new backup before restoring.');
                }
                if (($summary['version'] ?? 1) !== 1) {
                    throw new \DomainException('This snapshot requires its own recovery option.');
                }
                return $this->enqueueRestore($serviceId, $backupId, $actorUserId, BackupRecoveryScope::BUILDER_METADATA);
            }, ['backup_restores', 'websites', 'website_redirect_drafts', 'website_builder_releases']);
        } catch (\DomainException $error) {
            // Preserve the legacy restore entry point's policy error contract.
            throw new RuntimeException($error->getMessage(), 0, $error);
        }
    }

    private function enqueueRestore(int $serviceId, int $backupId, ?int $actorUserId, string $recoveryScope): int
    {
        $checked = $recoveryScope === CheckedBuilderReleaseBackup::SCOPE;
        // Both callers already hold the exact service lock. Do not lock empty
        // restore ranges, which can overlap a different service in MariaDB.
        $runningStatement = $this->app->db()->pdo()->prepare(
            "SELECT id FROM backup_restores
             WHERE service_id = :service_id AND status IN ('queued', 'running')
             ORDER BY id LIMIT 1"
        );
        $runningStatement->execute(['service_id' => $serviceId]);
        if ($runningStatement->fetchColumn() !== false) {
            throw new \DomainException('A backup restore is already queued or running for this service.');
        }

        $insert = $this->app->db()->pdo()->prepare(
            'INSERT INTO backup_restores
                (service_id, backup_id, status, notes, requested_by_user_id, created_at)
             VALUES
                (:service_id, :backup_id, :status, :notes, :requested_by_user_id, NOW())'
        );
        $insert->execute([
            'service_id' => $serviceId,
            'backup_id' => $backupId,
            'status' => 'queued',
            'notes' => ($checked ? 'Checked release repair' : 'Builder content and settings restore') . ' queued from backup #' . $backupId . '.',
            'requested_by_user_id' => $actorUserId,
        ]);

        $restoreId = (int) $this->app->db()->pdo()->lastInsertId();

        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'backup_restore_queued',
            'message' => ($checked ? 'Checked release repair' : 'Backup restore') . ' queued from backup #' . $backupId . '.',
        ]);

        $this->app->notifications()->notifyService(
            $serviceId,
            'backup.restore_queued',
            $checked ? 'Checked release repair queued' : 'Backup restore queued',
            $checked ? 'Repair is queued. Public selection can change only through the owner’s release controls.' : 'A backup restore has been queued for this service.',
            [
                'backup_id' => $backupId,
                'backup_restore_id' => $restoreId,
            ]
        );
        $this->app->audit()->log($actorUserId, 'backup.restore_queued', 'backup_restore', $restoreId, [
            'service_id' => $serviceId,
            'backup_id' => $backupId,
            'recovery_scope' => $recoveryScope,
        ]);

        return $this->app->queue()->dispatch('backup.restore', [
            'service_id' => $serviceId,
            'backup_id' => $backupId,
            'backup_restore_id' => $restoreId,
            'recovery_scope' => $recoveryScope,
        ], $actorUserId);
    }

    private function queueCheckedRestore(int $serviceId, int $backupId, ?int $actorUserId): int
    {
        $pdo = $this->app->db()->pdo();
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        return ManualBackupTransaction::run($pdo, function () use ($pdo, $lock, $serviceId, $backupId, $actorUserId): int {
            $this->requireCheckedRestoreAdmin($pdo, $lock, $actorUserId);
            $this->lockRestoreService($pdo, $lock, $serviceId);
            [, , $releaseId] = $this->checkedRestoreBackup($serviceId, $backupId, $lock);
            if ($this->selectedCheckedRelease($serviceId, true) === $releaseId) {
                throw new \DomainException('Choose another release or withdraw this release before requesting repair.');
            }
            if (!(new CheckedBuilderReleaseBackup($this->app))->canRequestRepair($serviceId)) {
                throw new \DomainException('Repair was not queued. Check the active website, its owner and its original primary address before trying again.');
            }
            return $this->enqueueRestore($serviceId, $backupId, $actorUserId, CheckedBuilderReleaseBackup::SCOPE);
        }, self::CHECKED_RESTORE_TABLES);
    }

    public function selectedCheckedRelease(int $serviceId, bool $forUpdate = false): ?string
    {
        $pdo = $this->app->db()->pdo();
        $lock = $forUpdate && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $q = $pdo->prepare('SELECT d.selected_release_id FROM websites w
            JOIN website_redirect_drafts d ON d.website_id = w.id WHERE w.service_id = :service' . $lock);
        $q->execute(['service' => $serviceId]);
        $id = $q->fetchColumn();
        return is_string($id) ? $id : null;
    }

    public function hasCheckedReleaseHistory(int $serviceId): bool
    {
        $q = $this->app->db()->pdo()->prepare('SELECT 1 FROM websites w
            WHERE w.service_id = :service AND (
                EXISTS (SELECT 1 FROM website_redirect_drafts d WHERE d.website_id = w.id AND d.selected_release_id IS NOT NULL)
                OR EXISTS (SELECT 1 FROM website_builder_releases r WHERE r.website_id = w.id))');
        $q->execute(['service' => $serviceId]);
        return $q->fetchColumn() !== false;
    }

    /** @param array<mixed> $payload */
    private function handleCheckedRestore(array $payload): void
    {
        $serviceId = (int) ($payload['service_id'] ?? 0);
        $restoreId = (int) ($payload['backup_restore_id'] ?? 0);
        $backupId = (int) ($payload['backup_id'] ?? 0);
        $restore = $this->findRestore($restoreId);
        if ($serviceId < 1 || $restoreId < 1 || $backupId < 1 || $restore === null
            || (int) $restore['service_id'] !== $serviceId || (int) $restore['backup_id'] !== $backupId) {
            throw new RuntimeException('Checked release repair request does not match its service and backup.');
        }
        if (isset($restore['execution_claim'])) {
            throw new RuntimeException('This restore request uses the Builder content recovery option.');
        }
        if (in_array($restore['status'], ['completed', 'cancelled'], true)) {
            return;
        }
        $actorUserId = isset($restore['requested_by_user_id']) ? (int) $restore['requested_by_user_id'] : null;
        $pdo = $this->app->db()->pdo();
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        try {
            $blockedByRunningRestore = ManualBackupTransaction::run($pdo, function () use ($pdo, $lock, $serviceId, $restoreId, $backupId, $actorUserId): bool {
                $this->requireCheckedRestoreAdmin($pdo, $lock, $actorUserId);
                $this->lockRestoreService($pdo, $lock, $serviceId);
                if ($this->hasOtherRunningRestore($pdo, $lock, $serviceId, $restoreId)) {
                    return true;
                }
                $locked = $this->pendingCheckedRestore($pdo, $lock, $serviceId, $restoreId, $backupId);
                if ($locked === null) {
                    return false;
                }
                if ((int) $locked['requested_by_user_id'] !== $actorUserId) {
                    throw new \DomainException('The administrator linked to this repair request changed.');
                }
                [$backup, $summary, $releaseId] = $this->checkedRestoreBackup($serviceId, $backupId, $lock);
                $path = BackupSnapshotIntegrity::resolveSavedPath(
                    (string) $this->app->config('paths.backups'), $serviceId, $backupId, $backup['storage_path']
                );
                if ($path === null) {
                    throw new \DomainException('The checked release backup file is unavailable.');
                }
                $bytes = BackupSnapshotIntegrity::read($path, $summary['integrity'], self::MAX_CHECKED_SNAPSHOT_BYTES);
                $snapshot = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($snapshot) || ($snapshot['checked_release']['id'] ?? null) !== $releaseId) {
                    throw new \DomainException('The checked release backup does not match its saved record.');
                }
                (new CheckedBuilderReleaseRepair($this->app))->repair($serviceId, $snapshot);
                $message = 'Release data is ready for review in the owner’s release controls. Public selection did not change.';
                $update = $pdo->prepare("UPDATE backup_restores SET status = 'completed', notes = :message,
                    started_at = COALESCE(started_at, NOW()), completed_at = NOW(), last_error = NULL WHERE id = :id");
                $update->execute(['message' => $message, 'id' => $restoreId]);
                $this->checkedRestoreEvent($serviceId, $backupId, $restoreId, 'completed', $message);
                $this->app->audit()->log($actorUserId, 'backup.restore_completed', 'backup_restore', $restoreId, [
                    'service_id' => $serviceId, 'backup_id' => $backupId, 'release_id' => $releaseId, 'recovery_scope' => CheckedBuilderReleaseBackup::SCOPE,
                ]);
                return false;
            }, self::CHECKED_RESTORE_TABLES);
        } catch (\Throwable $error) {
            // This notice goes to a saved status record and the service owner.
            $message = 'The checked release backup could not be verified or repaired. Review the backup and current release before retrying.';
            if ($error instanceof \DomainException) {
                foreach ([
                    'The administrator linked to this repair request changed.',
                    'The checked release backup file is unavailable.',
                    'The checked release backup does not match its saved record.',
                    'An active administrator must request checked release repair.',
                    'Checked release repair requires this website’s original configured release binding.',
                    'Backup not found for this service.',
                    'A completed checked release backup with verification details is required.',
                    'Checked release repair request no longer matches its service and backup.',
                ] as $notice) {
                    if ($error->getMessage() === $notice) {
                        $message = $notice;
                        break;
                    }
                }
            }
            ManualBackupTransaction::run($pdo, function () use ($pdo, $lock, $serviceId, $restoreId, $backupId, $message): void {
                $this->lockRestoreService($pdo, $lock, $serviceId);
                if ($this->hasOtherRunningRestore($pdo, $lock, $serviceId, $restoreId)) {
                    return;
                }
                $locked = $this->pendingCheckedRestore($pdo, $lock, $serviceId, $restoreId, $backupId);
                if ($locked === null || ($locked['status'] === 'failed' && $locked['last_error'] === $message)) {
                    return;
                }
                $update = $pdo->prepare("UPDATE backup_restores SET status = 'failed',
                    started_at = COALESCE(started_at, NOW()), last_error = :message WHERE id = :id");
                $update->execute(['message' => $message, 'id' => $restoreId]);
                $this->checkedRestoreEvent($serviceId, $backupId, $restoreId, 'failed', $message);
            }, ['backup_restores']);
            throw $error;
        }
        if ($blockedByRunningRestore) {
            throw new RestoreExecutionDeferred('Another restore execution is running or unresolved for this service.');
        }
    }

    // Call while holding the service lock shared with legacy restore admission.
    private function hasOtherRunningRestore(PDO $pdo, string $lock, int $serviceId, int $restoreId): bool
    {
        $running = $pdo->prepare("SELECT id FROM backup_restores
            WHERE service_id = :service AND id <> :id AND status = 'running' LIMIT 1" . $lock);
        $running->execute(['service' => $serviceId, 'id' => $restoreId]);
        return $running->fetchColumn() !== false;
    }

    private function requireCheckedRestoreAdmin(PDO $pdo, string $lock, ?int $actorUserId): void
    {
        $actor = $pdo->prepare('SELECT id FROM users WHERE id = :id AND is_active = 1' . $lock);
        $actor->execute(['id' => $actorUserId]);
        if ($actor->fetchColumn() !== false) {
            $role = $pdo->prepare("SELECT r.id FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                WHERE ur.user_id = :actor AND r.name = 'admin'" . ($lock === '' ? '' : ' LOCK IN SHARE MODE'));
            $role->execute(['actor' => $actorUserId]);
            if ($role->fetchColumn() !== false) {
                return;
            }
        }
        throw new \DomainException('An active administrator must request checked release repair.');
    }

    private function lockRestoreService(PDO $pdo, string $lock, int $serviceId): void
    {
        $service = $pdo->prepare('SELECT id FROM services WHERE id = :id' . $lock);
        $service->execute(['id' => $serviceId]);
        if ($service->fetchColumn() === false) {
            throw new \DomainException('Service not found.');
        }
    }

    /** @return array{array<mixed>, array<mixed>, string} */
    private function checkedRestoreBackup(int $serviceId, int $backupId, string $lock): array
    {
        if (!BuilderService::usesCheckedReleases($this->app, $serviceId)) {
            throw new \DomainException('Checked release repair requires this website’s original configured release binding.');
        }
        $backup = $this->findBackup($backupId, $lock);
        if ($backup === null || (int) $backup['service_id'] !== $serviceId) {
            throw new \DomainException('Backup not found for this service.');
        }
        $summary = json_decode((string) $backup['content_summary_json'], true);
        $releaseId = BackupRecoveryScope::checkedReleaseId($summary);
        if (!is_array($summary) || $releaseId === null || $backup['status'] !== 'completed'
            || !is_string($backup['storage_path']) || trim($backup['storage_path']) === '') {
            throw new \DomainException('A completed checked release backup with verification details is required.');
        }
        return [$backup, $summary, $releaseId];
    }

    /** @return array<mixed>|null */
    private function pendingCheckedRestore(PDO $pdo, string $lock, int $serviceId, int $restoreId, int $backupId): ?array
    {
        $restore = $this->findRestore($restoreId, $lock);
        if ($restore === null || (int) $restore['service_id'] !== $serviceId || (int) $restore['backup_id'] !== $backupId) {
            throw new \DomainException('Checked release repair request no longer matches its service and backup.');
        }
        if (isset($restore['execution_claim']) || !in_array($restore['status'], ['queued', 'running', 'failed'], true)) {
            return null;
        }
        $newer = $pdo->prepare('SELECT id FROM backup_restores WHERE service_id = :service AND id > :id LIMIT 1' . $lock);
        $newer->execute(['service' => $serviceId, 'id' => $restoreId]);
        return $newer->fetchColumn() === false ? $restore : null;
    }

    private function checkedRestoreEvent(int $serviceId, int $backupId, int $restoreId, string $status, string $message): void
    {
        $event = $this->app->db()->pdo()->prepare('INSERT INTO service_events (service_id, event_type, message, created_at)
            VALUES (:service, :type, :message, NOW())');
        $event->execute(['service' => $serviceId, 'type' => 'backup_restore_' . $status, 'message' => $message]);
        $this->app->notifications()->notifyService($serviceId, 'backup.restore_' . $status,
            $status === 'completed' ? 'Checked release repair completed' : 'Checked release repair failed', $message,
            ['backup_id' => $backupId, 'backup_restore_id' => $restoreId]);
    }

    /**
     * @psalm-api Called by the scheduled backup worker.
     * @param array<mixed> $job
     */
    public function handleDailySweep(array $job): void
    {
        if (!(bool) $this->app->config('backup.daily_enabled', true)) {
            return;
        }

        $pdo = $this->app->db()->pdo();
        $services = $pdo->query("SELECT id FROM services WHERE status = 'active' ORDER BY id ASC");
        if (!$services) {
            throw new RuntimeException('Daily backup candidates are unavailable.');
        }

        foreach ($services->fetchAll(PDO::FETCH_COLUMN) as $candidate) {
            $serviceId = CustomerSupportGrants::id($candidate);
            if ($serviceId === null) {
                continue;
            }
            ManualBackupTransaction::runDaily($pdo, function () use ($pdo, $serviceId): void {
                ServiceLifecycleTransaction::run($pdo, $serviceId, function (array $service) use ($pdo, $serviceId): void {
                    if (($service['status'] ?? null) !== 'active' || $this->hasDailyBackupOrPendingJob($pdo, $serviceId)) {
                        return;
                    }
                    $insert = $pdo->prepare("INSERT INTO backups (service_id, backup_type, status, created_at)
                        VALUES (?, 'daily', 'queued', NOW())");
                    $insert->execute([$serviceId]);
                    $backupId = (int) $pdo->lastInsertId();
                    if ($backupId < 1 || $this->app->queue()->dispatch('backup.create', [
                        'service_id' => $serviceId,
                        'backup_id' => $backupId,
                    ], null) < 1) {
                        throw new RuntimeException('Daily backup could not be queued.');
                    }
                }, true);
            });
        }
    }

    /**
     * @psalm-api Called by the queued backup capture worker.
     * @param array<mixed> $job
     */
    public function handle(array $job): void
    {
        $payload = $job['payload'] ?? [];
        $backupId = (int) ($payload['backup_id'] ?? 0);

        if ($backupId < 1) {
            throw new RuntimeException('Backup job is missing a backup_id.');
        }

        $backup = $this->findBackup($backupId);

        if ($backup === null) {
            throw new RuntimeException('Backup record not found.');
        }
        if (isset($payload['service_id']) && (int) $payload['service_id'] !== (int) $backup['service_id']) {
            throw new RuntimeException('Backup record does not match its service.');
        }

        if ($backup['status'] === 'completed') {
            // A delivery retry must never replace a published recovery point.
            return;
        }

        $serviceId = (int) $backup['service_id'];
        $checkedService = BuilderService::usesCheckedReleases($this->app, $serviceId);
        $pdo = $this->app->db()->pdo();

        try {
            $dir = self::captureDirectory((string) $this->app->config('paths.backups'), $serviceId);
            $file = $dir . '/backup-' . $backupId . '.json';
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException('Failed to create backup directory.');
            }
            $snapshot = $this->buildSnapshot($backup);
            $summary = $this->buildSummary($snapshot);
            $format = JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR;
            if (($snapshot['version'] ?? 1) === 2) {
                $format = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
            }
            $encoded = json_encode($snapshot, $format);
            if (($snapshot['version'] ?? 1) === 2 && strlen($encoded) > self::MAX_CHECKED_SNAPSHOT_BYTES) {
                throw new RuntimeException('Checked release backup exceeds the supported size.');
            }
            $pdo->beginTransaction();
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $current = $this->findBackup($backupId, $lock);
            if ($current === null || (int) $current['service_id'] !== $serviceId) {
                throw new RuntimeException('Backup record changed during capture.');
            }
            if ($current['status'] === 'completed') {
                $pdo->commit();
                return;
            }
            $summary['integrity'] = BackupSnapshotIntegrity::write($file, $encoded);
            $bytes = $summary['integrity']['size_bytes'];
            $update = $pdo->prepare(
                'UPDATE backups
                 SET status = :status,
                     storage_path = :storage_path,
                     content_summary_json = :content_summary_json,
                     size_bytes = :size_bytes,
                     completed_at = NOW(),
                     last_error = NULL
                 WHERE id = :id'
            );
            $update->execute([
                'status' => 'completed',
                'storage_path' => $file,
                'content_summary_json' => json_encode($summary, JSON_THROW_ON_ERROR),
                'size_bytes' => $bytes,
                'id' => $backupId,
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $backup['service_id'],
                'event_type' => 'backup_completed',
                'message' => BackupActivityCopy::completed($backupId),
            ]);

            $this->app->notifications()->notifyService(
                (int) $backup['service_id'],
                'backup.completed',
                'Backup completed',
                'A service backup was completed successfully.',
                [
                    'backup_id' => $backupId,
                    'page_count' => $summary['page_count'] ?? 0,
                ]
            );
            $this->app->audit()->log(null, 'backup.completed', 'backup', $backupId, [
                'service_id' => $backup['service_id'],
                'summary' => $summary,
            ]);

            // On the production transactional DB, the copy request and its job
            // become visible with the completed backup, or not at all.
            $this->queueOffsiteReplication($backupId, null);
            $pdo->commit();
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = $checkedService ? 'The selected release backup could not be captured. Review the current release and try again.' : BackupActivityCopy::FAILED;
            $error = $pdo->prepare(
                "UPDATE backups SET status = :status, last_error = :last_error
                 WHERE id = :id AND service_id = :service_id AND status <> 'completed'"
            );
            $error->execute([
                'status' => 'failed',
                'last_error' => $message,
                'id' => $backupId,
                'service_id' => $serviceId,
            ]);

            if ($error->rowCount() > 0) {
                $this->app->notifications()->notifyService(
                    $serviceId,
                    'backup.failed',
                    'Backup failed',
                    $message,
                    ['backup_id' => $backupId]
                );
            }

            throw $throwable;
        }
    }

    /**
     * Use the configured canonical local root and a generated service leaf only.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function captureDirectory(string $configured, int $serviceId): string
    {
        $basePath = rtrim($configured, '/');
        if ($serviceId < 1 || !str_starts_with($basePath, '/') || preg_match('/[\x00-\x1F\x7F]/', $basePath) !== 0
            || preg_match('~(?:^|/)\.\.?(?:/|$)~D', $basePath) !== 0) {
            throw new RuntimeException('Failed to create backup directory.');
        }
        $root = realpath($basePath);
        if ($root === false && !file_exists($basePath) && !is_link($basePath)) {
            $parent = realpath(dirname($basePath));
            if ($parent !== false && is_dir($parent)
                && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/D', basename($basePath)) === 1) {
                $root = rtrim($parent, '/') . '/' . basename($basePath);
            }
        } elseif ($root !== false && !is_dir($root)) {
            $root = false;
        }
        if ($root === false || $root === '/') {
            throw new RuntimeException('Failed to create backup directory.');
        }
        $directory = $root . '/service-' . $serviceId;
        if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) {
            throw new RuntimeException('Failed to create backup directory.');
        }

        return $directory;
    }

    /**
     * @param array<mixed> $job
     */
    public function handleRestore(array $job): void
    {
        $payload = $job['payload'] ?? [];
        $scope = (string) ($payload['recovery_scope'] ?? BackupRecoveryScope::BUILDER_METADATA);
        BackupRecoveryScope::assertSupported($scope);
        if ($scope === CheckedBuilderReleaseBackup::SCOPE) {
            $this->handleCheckedRestore($payload);
            return;
        }
        $claims = new RestoreExecutionClaims($this->app);
        $backupId = (int) ($payload['backup_id'] ?? 0);
        $execution = $claims->claim((int) ($payload['backup_restore_id'] ?? 0), $backupId);
        if ($execution === null) {
            return;
        }
        $backup = $execution['backup'];
        $serviceId = (int) $backup['service_id'];

        try {
            $path = BackupSnapshotIntegrity::resolveSavedPath(
                (string) $this->app->config('paths.backups'), $serviceId, $backupId, $backup['storage_path']
            );
            if ($path === null) {
                throw new RuntimeException('Backup snapshot file could not be found.');
            }

            $summary = json_decode((string) ($backup['content_summary_json'] ?? ''), true);
            $payload = BackupSnapshotIntegrity::read(
                $path,
                is_array($summary) ? ($summary['integrity'] ?? null) : null
            );
            $snapshot = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

            if (!is_array($snapshot)) {
                throw new RuntimeException('Backup snapshot payload is invalid.');
            }
            if (($snapshot['version'] ?? 1) !== 1 || array_key_exists('checked_release', $snapshot)) {
                throw new RuntimeException('This snapshot requires its own recovery option.');
            }

            $website = $this->websiteFromRestoreSnapshot($serviceId, $snapshot);
        } catch (\Throwable $error) {
            $message = $claims->finish($execution, $error);
            throw new RuntimeException($message ?? RestoreExecutionClaims::EFFECT_FAILED, 0, $error);
        }

        try {
            $this->restoreWebsiteSnapshot($serviceId, $website);
            $this->app->builder()->syncPublishedOutputForService($serviceId);
        } catch (\Throwable $error) {
            // Metadata can commit before the output write fails. Leave the claim for review.
            throw new RuntimeException('The Builder restore outcome is unconfirmed. Review the restore history.', 0, $error);
        }

        // Inconclusive publication must leave the claim unresolved or already completed.
        $claims->finish($execution, null);
    }

    public function queueOffsiteReplication(int $backupId, ?int $actorUserId): int
    {
        if (!(bool) $this->app->config('backup.offsite_enabled', false)) {
            return 0;
        }

        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['sqlite', 'mysql'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Offsite replication enqueue requires a supported transactional database.');
        }

        // The capture worker already owns the backup row and its transaction.
        // Standalone enqueues own their own transaction. Both serialize on the
        // same backup row before they check for an existing remote copy.
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction && !$pdo->beginTransaction()) {
            throw new RuntimeException('Offsite replication enqueue transaction could not start.');
        }
        try {
            $enqueue = function () use ($pdo, $backupId, $actorUserId, $driver): int {
                $mysql = $driver === 'mysql';
                $lock = $mysql ? ' FOR UPDATE' : '';
                if (!$mysql) {
                    // SQLite needs the writer reservation before reading an empty copy list.
                    $reserve = $pdo->prepare('UPDATE backups SET id=id WHERE id=?');
                    $reserve->execute([$backupId]);
                }
                $backup = $this->findBackup($backupId, $lock);
                if ($backup === null || $backup['status'] !== 'completed') { return 0; }
                $serviceId = CustomerSupportGrants::id($backup['service_id'] ?? null);
                if ($serviceId === null) {
                    throw new RuntimeException('The completed backup has no valid service.');
                }

                $existing = $pdo->prepare(
                    "SELECT id FROM backup_offsite_replications WHERE backup_id = :backup_id
                       AND (status IN ('queued', 'running', 'needs_review', 'completed')
                            OR destination_path IS NOT NULL OR size_bytes IS NOT NULL OR checksum_sha256 IS NOT NULL) LIMIT 1" . $lock
                );
                $existing->execute(['backup_id' => $backupId]);
                if ($existing->fetchColumn() !== false) { return 0; }

                if ($mysql) {
                    // Hold metadata locks until the commit. Job dispatch also writes
                    // audit_logs, and no part of this enqueue may commit independently.
                    foreach (['jobs', 'audit_logs'] as $table) {
                        $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0');
                        if (!$query instanceof \PDOStatement) { throw new RuntimeException('Offsite enqueue could not verify its tables.'); }
                        $query->closeCursor();
                    }
                    $tables = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('backups','backup_offsite_replications','jobs','audit_logs')");
                    $engines = $tables instanceof \PDOStatement ? $tables->fetchAll(PDO::FETCH_KEY_PAIR) : [];
                    foreach (['backups', 'backup_offsite_replications', 'jobs', 'audit_logs'] as $table) {
                        if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') {
                            throw new RuntimeException('Offsite replication enqueue requires transactional tables.');
                        }
                    }
                }

                $insert = $pdo->prepare(
                    "INSERT INTO backup_offsite_replications
                        (service_id, backup_id, provider, status, encrypted, created_at)
                     VALUES (:service_id, :backup_id, 'sftp', 'queued', 1, NOW())"
                );
                $insert->execute(['service_id' => $serviceId, 'backup_id' => $backupId]);

                $replicationId = (int) $pdo->lastInsertId();
                if ($replicationId < 1) {
                    throw new RuntimeException('Offsite replication enqueue could not confirm its copy reference.');
                }
                $jobId = $this->app->queue()->dispatch('backup.offsite_replicate', [
                    'backup_id' => $backupId,
                    'replication_id' => $replicationId,
                ], $actorUserId);
                if ($jobId < 1) {
                    throw new RuntimeException('Offsite replication enqueue could not confirm its job reference.');
                }
                return $jobId;
            };
            $jobId = $enqueue();
            if ($ownsTransaction && !$pdo->commit()) {
                throw new RuntimeException('Offsite replication enqueue could not be confirmed.');
            }
            return $jobId;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction() && !$pdo->rollBack()) {
                throw new RuntimeException('Offsite replication enqueue rollback could not be confirmed.', 0, $error);
            }
            throw $error;
        }
    }


    /**
     * @psalm-api Receives the offsite replication job in bin/worker.php.
     * @param array<mixed> $job
     */
    public function handleOffsiteReplication(array $job): void
    {
        if (!(bool) $this->app->config('backup.offsite_enabled', false)) {
            return;
        }

        /** @var mixed $payload */
        $payload = $job['payload'] ?? null;
        $backupId = is_array($payload) ? CustomerSupportGrants::id($payload['backup_id'] ?? null) : null;
        $replicationId = is_array($payload) ? CustomerSupportGrants::id($payload['replication_id'] ?? null) : null;
        if ($backupId === null || $replicationId === null) {
            throw new RuntimeException('Offsite replication job is missing backup or replication identifiers.');
        }

        $backup = $this->findBackup($backupId);
        $replication = $this->findOffsiteReplication($replicationId);
        $serviceId = CustomerSupportGrants::id($backup['service_id'] ?? null);
        if ($backup === null || $replication === null || $serviceId === null
            || CustomerSupportGrants::id($replication['backup_id'] ?? null) !== $backupId
            || CustomerSupportGrants::id($replication['service_id'] ?? null) !== $serviceId
            || ($replication['provider'] ?? null) !== 'sftp'
            || !in_array($replication['encrypted'] ?? null, [1, '1', true], true)) {
            throw new RuntimeException('Offsite replication does not match the saved backup and service.');
        }
        if ($replication['status'] === 'completed') {
            return; // A resumed job must not rewrite a completed remote copy.
        }
        if ($backup['status'] !== 'completed' || !in_array($replication['status'], ['queued', 'failed'], true)) {
            throw new RuntimeException('The offsite copy is not ready to start or requires operator review.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !in_array($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['sqlite', 'mysql'], true)) {
            throw new RuntimeException('Offsite replication requires an independently saved claim.');
        }
        $this->markOffsiteReplicationRunning($replicationId, $backupId, $serviceId);

        $encryptedPath = null;
        $transferStarted = false;
        try {
            // Missing trust configuration is a local failure, not an ambiguous upload.
            $this->offsiteSftpConfig();
            $sourceContents = OffsiteBackupSource::read(
                (string) $this->app->config('paths.backups', ''), $serviceId, $backupId,
                $backup['storage_path'] ?? null, $backup['content_summary_json'] ?? null
            );

            $encryption = new BackupEncryptionService((string) $this->app->config('backup.offsite_encryption_key', ''));
            $encryptedPayload = $encryption->encrypt($sourceContents);
            $payloadJson = json_encode($encryptedPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            $queueDir = rtrim((string) $this->app->config('paths.backups', ''), '/\\') . '/offsite-queue';
            if (!is_dir($queueDir) && !mkdir($queueDir, 0775, true) && !is_dir($queueDir)) {
                throw new RuntimeException('Unable to create offsite replication queue directory.');
            }

            $encryptedPath = @tempnam($queueDir, '.offsite-');
            if ($encryptedPath === false || realpath(dirname($encryptedPath)) !== realpath($queueDir)) {
                throw new RuntimeException('Unable to stage an encrypted offsite payload.');
            }
            $bytes = file_put_contents($encryptedPath, $payloadJson);
            if ($bytes !== strlen($payloadJson)) {
                throw new RuntimeException('Unable to write the complete encrypted offsite payload.');
            }

            $checksum = hash('sha256', $payloadJson);
            $remotePath = $this->remoteSftpPath($backup, $replicationId);
            $verifyAfterUpload = $this->app->config('backup.offsite_require_readback', false) === true;
            $readbackRoot = (string) $this->app->config('backup.sftp_remote_path', '/unified-hosting-backups');
            $receipt = ['name'=>'backup-' . $backupId . '-replication-' . $replicationId . '.enc.json',
                'destination'=>$remotePath,'size'=>$bytes,'checksum'=>$checksum];
            if ($verifyAfterUpload && !OffsiteSftpReadback::canVerifyReceipt($receipt, $readbackRoot, $serviceId)) {
                throw new RuntimeException('The offsite destination or byte range cannot be verified.');
            }
            // A fresh encryption of this backup would have a different checksum.
            // Commit the identity of these exact bytes before touching remote storage.
            if (!$pdo->beginTransaction()) {
                throw new RuntimeException('The offsite receipt transaction could not start.');
            }
            $copy = [
                'id' => $replicationId, 'backup_id' => $backupId, 'service_id' => $serviceId,
                'destination_path' => $remotePath, 'size_bytes' => $bytes, 'checksum_sha256' => $checksum,
            ];
            $this->saveOffsiteTransferReceipt($pdo, $copy);
            if (!$pdo->commit()) {
                throw new RuntimeException('The offsite receipt could not be confirmed.');
            }
            $transferStarted = true;
            $this->uploadSftp($encryptedPath, $remotePath);
            if ($verifyAfterUpload && OffsiteSftpReadback::verifyReceipt(
                $receipt, $readbackRoot, $serviceId, $this->fetchOffsiteCopy(...),
            ) !== 'verified') {
                throw new RuntimeException('The stored offsite bytes could not be verified.');
            }


            if (!$pdo->beginTransaction()) {
                throw new RuntimeException('The offsite completion transaction could not start.');
            }
            $this->markOffsiteReplicationCompleted($pdo, $copy);
            $this->app->audit()->log(null, 'backup.offsite.completed', 'backup', $backupId, [
                'replication_id' => $replicationId,
                'remote_path' => $remotePath,
                'checksum_sha256' => $checksum,
            ]);
            if (!$pdo->commit()) {
                throw new RuntimeException('The offsite completion transaction could not be confirmed.');
            }
        } catch (\Throwable $throwable) {
            self::rollbackOffsiteCompletion($pdo);
            $message = $transferStarted
                ? 'The offsite transfer outcome needs operator review before another upload.'
                : 'The offsite copy stopped before upload. Review the saved backup and storage configuration.';
            $this->markOffsiteReplicationFailed($replicationId, $backupId, $serviceId, $transferStarted ? 'needs_review' : 'failed', $message);
            throw new RuntimeException($message, 0, $throwable);
        } finally {
            if (is_string($encryptedPath) && is_file($encryptedPath)) {
                @unlink($encryptedPath);
            }
        }
    }

    private static function rollbackOffsiteCompletion(PDO $pdo): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('The offsite completion outcome could not be confirmed.');
        }
    }

    /**
     * @param array<mixed> $backup
     * @return array<mixed>
     */
    private function buildSnapshot(array $backup): array
    {
        $serviceId = (int) $backup['service_id'];
        if (BuilderService::usesCheckedReleases($this->app, $serviceId)) {
            $checked = (new CheckedBuilderReleaseBackup($this->app))->capture($serviceId);
            if ($checked !== null) {
                return $checked;
            }
        }
        $service = $this->app->services()->forAdmin($serviceId);

        if ($service === null) {
            throw new RuntimeException('Service not found for backup snapshot.');
        }

        return [
            'version' => 1,
            'created_at' => date('c'),
            'service' => [
                'id' => $serviceId,
                'name' => self::snapshotRequiredText($service['name'] ?? null),
                'service_type' => self::snapshotRequiredText($service['service_type'] ?? null),
                'customer_name' => self::snapshotRequiredText($service['customer_name'] ?? null),
            ],
            'website' => $this->snapshotWebsite($service),
        ];
    }

    /**
     * @param array<mixed> $service
     * @return array<mixed>
     */
    private function snapshotWebsite(array $service): ?array
    {
        $website = $service['website'] ?? null;
        if ($website === null || $website === []) {
            return null;
        }
        if (!is_array($website) || ($id = CustomerSupportGrants::id($website['id'] ?? null)) === null) {
            throw new RuntimeException('Website identity could not be verified for backup snapshot.');
        }

        $pages = $this->fetchWebsitePages($id);

        return [
            'name' => self::snapshotRequiredText($website['name'] ?? null),
            'site_path' => self::snapshotRequiredText($website['site_path'] ?? null),
            'publish_status' => self::snapshotRequiredText($website['publish_status'] ?? null),
            'published_at' => self::snapshotOptionalText($website['published_at'] ?? null),
            'theme' => self::snapshotDecoded($website['theme_json'] ?? null) ?: [],
            'pages' => $pages,
        ];
    }

    /**
     * @return array<mixed>
     */
    private function fetchWebsitePages(int $websiteId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT wp.*,
                    current_rev.content_json AS current_content_json,
                    published_rev.content_json AS published_content_json
             FROM website_pages wp
             LEFT JOIN website_page_revisions current_rev ON current_rev.id = wp.current_revision_id
             LEFT JOIN website_page_revisions published_rev ON published_rev.id = wp.published_revision_id
             WHERE wp.website_id = :website_id
             ORDER BY wp.is_homepage DESC, wp.id ASC'
        );
        $statement->execute(['website_id' => $websiteId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $pages = [];
        foreach ($rows as $row) {
            $pages[] = [
                'title' => self::snapshotRequiredText($row['title'] ?? null),
                'slug' => self::snapshotRequiredText($row['slug'] ?? null),
                'seo_title' => self::snapshotOptionalText($row['seo_title'] ?? null),
                'seo_description' => self::snapshotOptionalText($row['seo_description'] ?? null),
                'is_homepage' => (int) $row['is_homepage'],
                'is_published' => (int) $row['is_published'],
                'current_content' => self::snapshotDecoded($row['current_content_json'] ?? null),
                'published_content' => self::snapshotDecoded($row['published_content_json'] ?? null),
            ];
        }

        return $pages;
    }

    private static function snapshotRequiredText(mixed $value): string
    {
        if (!is_string($value)) {
            throw new RuntimeException('Required backup snapshot text could not be verified.');
        }

        return $value;
    }

    private static function snapshotOptionalText(mixed $value): ?string
    {
        return $value === null ? null : self::snapshotRequiredText($value);
    }

    private static function snapshotDecoded(mixed $value): mixed
    {
        $json = self::snapshotOptionalText($value);
        return $json !== null && $json !== '' ? json_decode($json, true) ?: null : null;
    }

    /**
     * @param array<mixed> $snapshot
     * @return array<mixed>
     */
    private function buildSummary(array $snapshot): array
    {
        if (($snapshot['version'] ?? 1) === 2) {
            return [
                'version' => 2,
                'has_website' => true,
                'coverage' => ['scope' => CheckedBuilderReleaseBackup::SCOPE, 'checked_release' => true],
                'release_id' => $snapshot['checked_release']['id'],
                'page_count' => count($snapshot['checked_release']['source']),
            ];
        }
        $website = $snapshot['website'] ?? null;
        $pages = is_array($website['pages'] ?? null) ? $website['pages'] : [];

        return [
            'version' => $snapshot['version'] ?? 1,
            'service_type' => $snapshot['service']['service_type'] ?? 'unknown',
            'has_website' => is_array($website),
            'coverage' => BackupRecoveryScope::coverage(is_array($website)),
            'page_count' => count($pages),
            'publish_status' => $website['publish_status'] ?? null,
        ];
    }

    /**
     * @param array<mixed> $snapshot
     * @return array<mixed>
     */
    private function websiteFromRestoreSnapshot(int $serviceId, array $snapshot): array
    {
        // Check the immutable history below after validating the snapshot and again under the restore lock.
        BuilderService::assertNoCheckedBinding($this->app, $serviceId);
        $sitePath = (new BackupRestorePolicy())->sitePath(
            $serviceId,
            $snapshot,
            (string) $this->app->config('paths.sites')
        );
        $website = $snapshot['website'] ?? null;

        if (!is_array($website)) {
            throw new RuntimeException('This backup does not include website data.');
        }

        foreach (self::restorePageRows($website['pages'] ?? []) as $page) {
            BuilderPageAccess::assertPublic($page['current_content']);
            BuilderPageAccess::assertPublic($page['published_content']);
        }

        if ($this->hasCheckedReleaseHistory($serviceId)) {
            throw new RuntimeException('This website has checked release history. Repair requires its original binding and a checked release backup.');
        }
        $website['site_path'] = $sitePath;
        return $website;
    }

    /** @return list<array{current_content:array<mixed>|null,published_content:array<mixed>|null,title?:mixed,slug?:mixed,seo_title?:mixed,seo_description?:mixed,is_homepage?:mixed,is_published?:mixed,...}> */
    private static function restorePageRows(mixed $pages): array
    {
        if (!is_array($pages)) {
            throw new RuntimeException('Backup website pages are invalid.');
        }

        return array_map(static function (mixed $page): array {
            if (!is_array($page)) {
                throw new RuntimeException('Backup page record is invalid.');
            }
            $current = $page['current_content'] ?? null;
            $published = $page['published_content'] ?? null;
            if (($current !== null && !is_array($current)) || ($published !== null && !is_array($published))) {
                throw new RuntimeException('Backup page content is invalid.');
            }
            return ['current_content' => $current, 'published_content' => $published] + $page;
        }, array_values($pages));
    }

    /**
     * @param array<mixed> $website
     */
    private function restoreWebsiteSnapshot(int $serviceId, array $website): void
    {
        $pages = self::restorePageRows($website['pages'] ?? []);
        $this->app->managedContentPaths()->assertServiceReplacement($serviceId, $pages);
        $serviceStatement = $this->app->db()->pdo()->prepare(
            'SELECT s.id, c.name AS customer_name
             FROM services s
             INNER JOIN customers c ON c.id = s.customer_id
             WHERE s.id = :id
             LIMIT 1'
        );
        $serviceStatement->execute(['id' => $serviceId]);
        $service = $serviceStatement->fetch(PDO::FETCH_ASSOC);

        if ($service === false) {
            throw new RuntimeException('Service not found for backup restore.');
        }

        $sitePath = (string) ($website['site_path'] ?? '');

        if ($sitePath === '') {
            throw new RuntimeException('Backup snapshot is missing a website path.');
        }

        if (!is_dir($sitePath) && !mkdir($sitePath, 0775, true) && !is_dir($sitePath)) {
            throw new RuntimeException('Failed to create website path for restore.');
        }

        $pdo = $this->app->db()->pdo();
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Website restore transaction could not begin.');
        }

        try {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $currentWebsite = $pdo->prepare(
                'SELECT * FROM websites WHERE service_id = :service_id LIMIT 1' . $lock
            );
            $currentWebsite->execute(['service_id' => $serviceId]);
            $existingWebsite = $currentWebsite->fetch(PDO::FETCH_ASSOC);

            if ($existingWebsite !== false) {
                $websiteId = (int) $existingWebsite['id'];
                if ($this->hasCheckedReleaseHistory($serviceId)) {
                    throw new RuntimeException('This website has checked release history. Repair requires its original binding and a checked release backup.');
                }
                $currentPages = $pdo->prepare('SELECT draft.content_json, live.content_json AS live_json FROM website_pages p
                    LEFT JOIN website_page_revisions draft ON draft.id = p.current_revision_id AND draft.page_id = p.id
                    LEFT JOIN website_page_revisions live ON live.id = p.published_revision_id AND live.page_id = p.id
                    WHERE p.website_id = :website' . $lock);
                $currentPages->execute(['website' => $websiteId]);
                foreach ($currentPages->fetchAll(PDO::FETCH_ASSOC) as $page) {
                    BuilderPageAccess::assertPublic(json_decode((string) $page['content_json'], true));
                    BuilderPageAccess::assertPublic(json_decode((string) $page['live_json'], true));
                }

                // Enrollment belongs to the current destination, never to a snapshot.
                // Restoring content must not grant or revoke builder ownership.
                $updateWebsite = $pdo->prepare(
                    'UPDATE websites
                     SET name = :name,
                         site_path = :site_path,
                         publish_status = :publish_status,
                         theme_json = :theme_json,
                         published_at = :published_at,
                         updated_at = NOW()
                     WHERE id = :id'
                );
                $updateWebsite->execute([
                    'name' => (string) ($website['name'] ?? $service['customer_name']),
                    'site_path' => $sitePath,
                    'publish_status' => (string) ($website['publish_status'] ?? 'draft'),
                    'theme_json' => json_encode($website['theme'] ?? [], JSON_THROW_ON_ERROR),
                    'published_at' => $website['published_at'] ?: null,
                    'id' => $websiteId,
                ]);

                $deletePages = $pdo->prepare('DELETE FROM website_pages WHERE website_id = :website_id');
                $deletePages->execute(['website_id' => $websiteId]);
            } else {
                // Omit builder_enrolled: a newly restored website stays unenrolled.
                $insertWebsite = $pdo->prepare(
                    'INSERT INTO websites
                        (service_id, name, site_path, publish_status, theme_json, published_at, created_at, updated_at)
                     VALUES
                        (:service_id, :name, :site_path, :publish_status, :theme_json, :published_at, NOW(), NOW())'
                );
                $insertWebsite->execute([
                    'service_id' => $serviceId,
                    'name' => (string) ($website['name'] ?? $service['customer_name']),
                    'site_path' => $sitePath,
                    'publish_status' => (string) ($website['publish_status'] ?? 'draft'),
                    'theme_json' => json_encode($website['theme'] ?? [], JSON_THROW_ON_ERROR),
                    'published_at' => $website['published_at'] ?: null,
                ]);

                $websiteId = (int) $pdo->lastInsertId();
            }

            $insertPage = $pdo->prepare(
                'INSERT INTO website_pages
                    (website_id, title, slug, seo_title, seo_description, is_homepage, is_published, created_at, updated_at)
                 VALUES
                    (:website_id, :title, :slug, :seo_title, :seo_description, :is_homepage, :is_published, NOW(), NOW())'
            );
            $insertRevision = $pdo->prepare(
                'INSERT INTO website_page_revisions (page_id, revision_number, content_json, created_at)
                 VALUES (:page_id, :revision_number, :content_json, NOW())'
            );
            $updatePage = $pdo->prepare(
                'UPDATE website_pages
                 SET current_revision_id = :current_revision_id,
                     published_revision_id = :published_revision_id,
                     updated_at = NOW()
                 WHERE id = :id'
            );

            foreach ($pages as $page) {
                $insertPage->execute([
                    'website_id' => $websiteId,
                    'title' => (string) ($page['title'] ?? 'Untitled Page'),
                    'slug' => (string) ($page['slug'] ?? '/'),
                    'seo_title' => $page['seo_title'] ?? null,
                    'seo_description' => $page['seo_description'] ?? null,
                    'is_homepage' => !empty($page['is_homepage']) ? 1 : 0,
                    'is_published' => !empty($page['is_published']) ? 1 : 0,
                ]);

                $pageId = (int) $pdo->lastInsertId();
                $currentContent = $page['current_content'] ?? $page['published_content'] ?? $this->fallbackPageSchema((string) ($page['title'] ?? 'Untitled Page'));
                $publishedContent = $page['published_content'];
                $publishedRevisionId = null;
                $insertRevision->execute([
                    'page_id' => $pageId,
                    'revision_number' => 1,
                    'content_json' => json_encode($currentContent, JSON_THROW_ON_ERROR),
                ]);
                $currentRevisionId = (int) $pdo->lastInsertId();

                if ($publishedContent !== null) {
                    if ($publishedContent === $currentContent) {
                        $publishedRevisionId = $currentRevisionId;
                    } else {
                        $insertRevision->execute([
                            'page_id' => $pageId,
                            'revision_number' => 2,
                            'content_json' => json_encode($publishedContent, JSON_THROW_ON_ERROR),
                        ]);
                        $publishedRevisionId = (int) $pdo->lastInsertId();
                    }
                }

                $updatePage->execute([
                    'current_revision_id' => $currentRevisionId,
                    'published_revision_id' => $publishedRevisionId,
                    'id' => $pageId,
                ]);
            }

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'website_restore_applied',
                'message' => 'Website state restored from backup snapshot.',
            ]);

            if (!$pdo->commit()) {
                throw new RuntimeException('Website restore transaction commit could not be confirmed.');
            }
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $throwable;
        }
    }

    /**
     * @return array<mixed>
     */
    private function fallbackPageSchema(string $title): array
    {
        return [
            'theme' => [
                'accent' => '#0d6efd',
            ],
            'sections' => [
                [
                    'type' => 'hero',
                    'heading' => $title,
                    'subheading' => 'Restored from backup.',
                    'body' => 'Review this page in the builder and republish if needed.',
                    'image_url' => '',
                    'button' => [
                        'label' => 'Contact us',
                        'url' => '#contact',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<mixed>
     */
    private function findBackup(int $backupId, string $lock = ''): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM backups WHERE id = :id LIMIT 1' . $lock
        );
        $statement->execute(['id' => $backupId]);
        $backup = $statement->fetch(PDO::FETCH_ASSOC);

        return $backup !== false ? $backup : null;
    }

    /**
     * @return array<mixed>
     */
    private function findRestore(int $restoreId, string $lock = ''): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM backup_restores WHERE id = :id LIMIT 1' . $lock
        );
        $statement->execute(['id' => $restoreId]);
        $restore = $statement->fetch(PDO::FETCH_ASSOC);

        return $restore !== false ? $restore : null;
    }

    private function hasDailyBackupOrPendingJob(PDO $pdo, int $serviceId): bool
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $today = $mysql ? 'CURDATE()' : "DATE('now')";
        $statement = $pdo->prepare(
            "SELECT b.id FROM backups b
             WHERE b.service_id = :service_id AND b.backup_type = 'daily'
               AND (
                   (b.status = 'completed' AND DATE(COALESCE(b.completed_at, b.created_at)) = " . $today . ")
                   OR EXISTS (
                       SELECT 1 FROM jobs j
                       WHERE j.type = 'backup.create'
                         AND (j.status = 'running' OR (j.status = 'queued' AND j.attempts < j.max_attempts))
                         AND CASE WHEN JSON_VALID(j.payload_json)
                                  THEN JSON_EXTRACT(j.payload_json, '$.backup_id') ELSE NULL END = b.id
                         AND CASE WHEN JSON_VALID(j.payload_json)
                                  THEN JSON_EXTRACT(j.payload_json, '$.service_id') ELSE NULL END = b.service_id
                   )
               )
             LIMIT 1" . ($mysql ? ' FOR UPDATE' : '')
        );
        $statement->execute(['service_id' => $serviceId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @return array<mixed>
     */
    private function findOffsiteReplication(int $replicationId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM backup_offsite_replications WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $replicationId]);
        $replication = $statement->fetch(PDO::FETCH_ASSOC);

        return $replication !== false ? $replication : null;
    }

    private function markOffsiteReplicationRunning(int $replicationId, int $backupId, int $serviceId): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            "UPDATE backup_offsite_replications
             SET status = 'running',
                 started_at = NOW(),
                 last_error = NULL
             WHERE id = :id AND backup_id = :backup_id AND service_id = :service_id
                 AND provider = 'sftp' AND encrypted = 1 AND status IN ('queued', 'failed')
                 AND destination_path IS NULL AND size_bytes IS NULL AND checksum_sha256 IS NULL"
        );
        $statement->execute(['id' => $replicationId, 'backup_id' => $backupId, 'service_id' => $serviceId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('The offsite copy is already claimed or its binding changed.');
        }
    }

    /**
     * A running/held record's metadata describes the expected bytes, not a confirmed upload.
     *
     * @param array{id:int,backup_id:int,service_id:int,destination_path:string,size_bytes:int,checksum_sha256:string} $copy
     */
    private function saveOffsiteTransferReceipt(PDO $pdo, array $copy): void
    {
        $statement = $pdo->prepare(
            "UPDATE backup_offsite_replications
             SET destination_path = :destination_path, size_bytes = :size_bytes, checksum_sha256 = :checksum_sha256
             WHERE id = :id AND backup_id = :backup_id AND service_id = :service_id
                 AND provider = 'sftp' AND encrypted = 1 AND status = 'running'
                 AND destination_path IS NULL AND size_bytes IS NULL AND checksum_sha256 IS NULL"
        );
        $statement->execute($copy);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('The offsite receipt does not match its active claim.');
        }
    }

    /** @param array{id:int,backup_id:int,service_id:int,destination_path:string,size_bytes:int,checksum_sha256:string} $copy */
    private function markOffsiteReplicationCompleted(PDO $pdo, array $copy): void
    {
        $statement = $pdo->prepare(
            "UPDATE backup_offsite_replications
             SET status = 'completed', completed_at = NOW(), last_error = NULL
             WHERE id = :id AND backup_id = :backup_id AND service_id = :service_id
                 AND provider = 'sftp' AND encrypted = 1 AND status = 'running'
                 AND destination_path = :destination_path AND size_bytes = :size_bytes AND checksum_sha256 = :checksum_sha256"
        );
        $statement->execute($copy);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('The offsite completion record could not be confirmed.');
        }
    }

    private function markOffsiteReplicationFailed(int $replicationId, int $backupId, int $serviceId, string $status, string $error): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            "UPDATE backup_offsite_replications
             SET status = CASE WHEN destination_path IS NOT NULL OR size_bytes IS NOT NULL OR checksum_sha256 IS NOT NULL
                               THEN 'needs_review' ELSE :status END,
                 last_error = :last_error
             WHERE id = :id AND backup_id = :backup_id AND service_id = :service_id
                 AND provider = 'sftp' AND encrypted = 1 AND status = 'running'"
        );
        $statement->execute([
            'id' => $replicationId,
            'backup_id' => $backupId,
            'service_id' => $serviceId,
            'status' => $status,
            'last_error' => $error,
        ]);
    }

    /**
     * @param array<string, mixed> $backup
     */
    private function remoteSftpPath(array $backup, int $replicationId): string
    {
        $base = trim((string) $this->app->config('backup.sftp_remote_path', '/unified-hosting-backups'));
        $base = '/' . trim($base, '/');
        $datePath = date('Y/m/d');

        return $base
            . '/service-' . (int) $backup['service_id']
            . '/' . $datePath
            . '/backup-' . (int) $backup['id']
            . '-replication-' . $replicationId
            . '.enc.json';
    }

    /** @return array{host:string,port:int,user:string,password:string,known_hosts:string} */
    private function offsiteSftpConfig(): array
    {
        $host = trim((string) $this->app->config('backup.sftp_host', ''));
        $port = (int) $this->app->config('backup.sftp_port', 22);
        $user = trim((string) $this->app->config('backup.sftp_user', ''));
        $password = (string) $this->app->config('backup.sftp_password', '');
        return OffsiteSftpTrust::validate($host, $port, $user, $password,
            (string) $this->app->config('backup.sftp_known_hosts', ''));
    }

    /** @param callable(string):int $consume */
    protected function fetchOffsiteCopy(string $remotePath, callable $consume): bool
    {
        return (OffsiteSftpReadback::transport($this->offsiteSftpConfig()))($remotePath, $consume);
    }

    protected function uploadSftp(string $localPath, string $remotePath): void
    {
        $config = $this->offsiteSftpConfig();
        if (!extension_loaded('curl') || !defined('CURLOPT_SSH_KNOWNHOSTS') || !defined('CURLPROTO_SFTP')) {
            throw new RuntimeException('Verified SFTP transport is unavailable in this PHP runtime.');
        }
        $runtime = curl_version();
        $backend = $runtime['libssh_version'] ?? null;
        if (!is_string($backend) || (!str_starts_with($backend, 'libssh/') && !str_starts_with($backend, 'libssh2/'))) {
            throw new RuntimeException('Verified SFTP transport requires a supported SSH backend.');
        }
        $fp = @fopen($localPath, 'rb');
        if ($fp === false) {
            throw new RuntimeException('Unable to open encrypted backup payload for upload.');
        }
        try {
            $url = sprintf('sftp://%s:%d%s', $config['host'], $config['port'], $remotePath);
            $curl = curl_init($url);
            if ($curl === false) {
                throw new RuntimeException('Unable to initialize SFTP upload client.');
            }
            try {
                $size = fstat($fp);
                if ($size === false || $size['size'] <= 0) {
                    throw new RuntimeException('Unable to confirm the encrypted payload size.');
                }
                $options = [
                    CURLOPT_SSH_KNOWNHOSTS => $config['known_hosts'],
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_FRESH_CONNECT => true,
                    CURLOPT_UPLOAD => true,
                    CURLOPT_INFILE => $fp,
                    CURLOPT_INFILESIZE => $size['size'],
                    CURLOPT_USERNAME => $config['user'],
                    CURLOPT_PASSWORD => $config['password'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => 45,
                    CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR_RETRY,
                ];
                if (defined('CURLOPT_PROTOCOLS_STR')) {
                    $options[constant('CURLOPT_PROTOCOLS_STR')] = 'sftp';
                } else {
                    $options[CURLOPT_PROTOCOLS] = CURLPROTO_SFTP;
                }
                if (!curl_setopt_array($curl, $options)) {
                    throw new RuntimeException('Unable to require verified SFTP transport.');
                }
                if (curl_exec($curl) === false) {
                    throw new RuntimeException('SFTP upload failed (transport code ' . curl_errno($curl) . ').');
                }
                if ((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) >= 400) {
                    throw new RuntimeException('SFTP upload was rejected by the storage server.');
                }
            } finally {
                unset($curl);
            }
        } finally {
            fclose($fp);
        }
    }
}
