<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Hosting\HostingIntentChanged;
use DomainException;
use Error;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

class JobQueue
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<mixed> $payload
     */
    public function dispatch(string $type, array $payload, ?int $actorUserId = null): int
    {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO jobs
                (type, status, payload_json, attempts, max_attempts, available_at, created_at, updated_at)
             VALUES
                (:type, :status, :payload_json, 0, 5, NOW(), NOW(), NOW())'
        );
        $statement->execute([
            'type' => $type,
            'status' => 'queued',
            'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);

        $jobId = (int) $this->app->db()->pdo()->lastInsertId();

        $this->app->audit()->log($actorUserId, 'job.queued', 'job', $jobId, [
            'type' => $type,
            'payload' => $payload,
        ]);

        return $jobId;
    }

    /**
     * @psalm-api Invoked by the standalone worker CLI.
     * @param list<string>|null $supportedTypes Exact registry of the consuming worker.
     * @param array{id:int,type:string}|null $expectedFirstJob Refuse any other job or a repeat attempt.
     * @return array<mixed>
     */
    public function claimNext(
        string $workerName,
        ?array $supportedTypes = null,
        ?array $expectedFirstJob = null
    ): ?array {
        $pdo = $this->app->db()->pdo();
        $this->beginOwnedTransaction($pdo);

        try {
            $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            if (!$mysql) { $pdo->exec("UPDATE jobs SET id = id WHERE id = (SELECT MIN(id) FROM jobs WHERE status = 'queued')"); }
            $statement = $this->app->db()->query(
                "SELECT * FROM jobs
                 WHERE status = 'queued' AND available_at <= NOW() AND attempts < max_attempts
                 ORDER BY id ASC
                 LIMIT 1
                 " . ($mysql ? ' FOR UPDATE' : '')
            );
            $job = $statement->fetch(PDO::FETCH_ASSOC);

            // Compare under the normal claim lock. Filtering the SELECT by the
            // requested ID would jump the queue and break job dependencies.
            if ($job === false || ($expectedFirstJob !== null && (
                (string) $job['id'] !== (string) $expectedFirstJob['id']
                || $job['type'] !== $expectedFirstJob['type']
                || $job['status'] !== 'queued'
                || (string) $job['attempts'] !== '0'
            ))) {
                $pdo->commit();

                return null;
            }

            // Do not skip an older eligible job: later jobs can depend on it.
            if ($supportedTypes !== null && !in_array($job['type'], $supportedTypes, true)) {
                throw new UnsupportedWorkerJob((int) $job['id']);
            }

            $update = $pdo->prepare(
                'UPDATE jobs
                 SET status = :status,
                     attempts = attempts + 1,
                     reserved_at = NOW(),
                     reserved_by = :reserved_by,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $update->execute([
                'status' => 'running',
                'reserved_by' => $workerName,
                'id' => $job['id'],
            ]);

            $attemptNumber = (int) $job['attempts'] + 1;

            $attempt = $pdo->prepare(
                'INSERT INTO job_attempts
                    (job_id, attempt_number, status, worker_name, payload_json, started_at)
                 VALUES
                    (:job_id, :attempt_number, :status, :worker_name, :payload_json, NOW())'
            );
            $attempt->execute([
                'job_id' => $job['id'],
                'attempt_number' => $attemptNumber,
                'status' => 'running',
                'worker_name' => $workerName,
                'payload_json' => $job['payload_json'],
            ]);

            $attemptId = (int) $pdo->lastInsertId();

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }

        $job['status'] = 'running';
        $job['reserved_by'] = $workerName;
        $job['attempts'] = (int) $job['attempts'] + 1;
        $job['attempt_id'] = $attemptId;
        // A corrupt payload is still attached to a confirmed claim. Return it
        // as invalid so the worker can finish that exact attempt without
        // executing a handler or mistaking it for an uncertain database claim.
        /** @var mixed $payload */
        $payload = json_decode((string) $job['payload_json'], true);
        $job['payload'] = is_array($payload) ? $payload : null;

        return $job;
    }

    public function complete(int $jobId, ?int $attemptId = null): bool
    {
        return $this->finishAttempt($jobId, $attemptId, null, false);
    }

    public function fail(int $jobId, string|Throwable $errorMessage, bool $retryable, ?int $attemptId = null): bool
    {
        // Exception prose can carry database values, user input, or provider secrets.
        $description = match (true) {
            $errorMessage instanceof InvalidJobPayload => InvalidJobPayload::DESCRIPTION,
            $errorMessage instanceof SslInitialDelegationHeld => SslInitialDelegationHeld::DESCRIPTION,
            $errorMessage instanceof SslInitialHostingHeld => $errorMessage->getMessage() === SslInitialHostingHeld::AFTER_ISSUER
                ? SslInitialHostingHeld::AFTER_ISSUER : SslInitialHostingHeld::BEFORE_ISSUER,
            $errorMessage instanceof RegistrarOperationHeld => RegistrarOperationHeld::DESCRIPTION,
            $errorMessage instanceof HostingIntentChanged => 'The job no longer matches the current hosting request.',
            $errorMessage instanceof FormDeliveryConflict => 'Form delivery state changed and needs review.',
            $errorMessage instanceof PDOException => 'A database operation failed while processing this job.',
            $errorMessage instanceof DomainException => 'The job could not proceed because an operation requirement was not met.',
            $errorMessage instanceof Error => 'An application error stopped this job.',
            default => 'An unexpected error stopped this job.',
        };
        if ($errorMessage instanceof SslInitialHostingHeld && $errorMessage->getMessage() === SslInitialHostingHeld::AFTER_ISSUER) {
            $retryable = false;
        }
        return $this->finishAttempt($jobId, $attemptId, $description, $retryable, $errorMessage instanceof RestoreExecutionDeferred);
    }

    /** Recover only after an operator has stopped all workers; no lease or timeout replay.
     * Returns queued, or failed for exhausted/superseded intent. Attempts are never refunded.
     */
    public function recoverInterrupted(int $jobId, int $attemptId, bool $workersStopped): string
    {
        if (!$workersStopped) { throw new RuntimeException('Recovery requires an explicit assertion that all workers are stopped.'); }
        if ($jobId < 1 || $attemptId < 1) { throw new RuntimeException('Recovery requires positive job and attempt identifiers.'); }
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction()) { throw new RuntimeException('Recovery requires an owned transaction.'); }
        $read = $pdo->prepare('SELECT * FROM jobs WHERE id = :id');
        $read->execute(['id' => $jobId]);
        $snapshot = $read->fetch(PDO::FETCH_ASSOC);
        if (!$snapshot || !in_array($snapshot['type'], ['service.provision', 'service.suspend', 'service.reactivate'], true)) {
            throw new RuntimeException('Only an interrupted lifecycle job can be recovered.');
        }
        $payload = json_decode((string) $snapshot['payload_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload) || !isset($payload['expected_customer_id'])
            || (!is_int($payload['service_id'] ?? null) && !(is_string($payload['service_id'] ?? null) && ctype_digit($payload['service_id'])))
            || filter_var($payload['service_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new RuntimeException('Legacy or unbound lifecycle jobs require operator reconciliation; recovery is blocked.');
        }
        return ServiceLifecycleTransaction::run($pdo, (int) $payload['service_id'], function(array $service) use($pdo, $jobId, $attemptId, $snapshot, $payload): string {
            $job = $this->lockJob($pdo, $jobId);
            if (!$job || $job['type'] !== $snapshot['type'] || $job['payload_json'] !== $snapshot['payload_json']) {
                throw new RuntimeException('Lifecycle job changed before recovery.');
            }
            LifecycleJobBinding::assertMatches(['payload' => $payload], $service);
            if (!$this->lockRunningAttempt($pdo, $job, $attemptId)) {
                throw new RuntimeException('The specified job attempt is no longer the current running attempt.');
            }
            $status = 'queued';
            $reason = 'Interrupted attempt recovered after operator assertion that all workers are stopped.';
            if ((int) $job['attempts'] >= (int) $job['max_attempts']) {
                $status = 'failed';
                $reason = 'Interrupted lifecycle job exhausted its attempt budget; no replay scheduled.';
            }
            try {
                $this->app->hostingRuntime()->assertCurrentIntent($service, substr((string) $job['type'], 8), $jobId, true, new \App\Hosting\ClaimedJobAttempt($jobId, $attemptId));
            } catch (HostingIntentChanged) {
                $status = 'failed';
                $reason = 'Interrupted lifecycle job was superseded or conflicts with current intent; no replay scheduled.';
            }
            $update = $pdo->prepare('UPDATE jobs SET status = :status, reserved_at = NULL, reserved_by = NULL, available_at = NOW(), last_error = :reason, updated_at = NOW() WHERE id = :id AND status = :running AND attempts = :attempts');
            $update->execute(['status' => $status, 'reason' => $reason, 'id' => $jobId, 'running' => 'running', 'attempts' => $job['attempts']]);
            if ($update->rowCount() !== 1) { throw new RuntimeException('Lifecycle recovery lost its job compare-and-swap.'); }
            $attempt = $pdo->prepare('UPDATE job_attempts SET status = :status, finished_at = NOW(), error_message = :reason WHERE id = :id AND job_id = :job_id AND status = :running AND attempt_number = :number');
            $attempt->execute(['status' => 'interrupted', 'reason' => $reason, 'id' => $attemptId, 'job_id' => $jobId, 'running' => 'running', 'number' => $job['attempts']]);
            if ($attempt->rowCount() !== 1) { throw new RuntimeException('Lifecycle recovery lost its attempt compare-and-swap.'); }
            $this->app->audit()->log(null, 'job.interrupted_recovered', 'job', $jobId, ['attempt_id' => $attemptId, 'status' => $status, 'service_id' => $service['id'], 'workers_stopped_asserted' => true]);
            return $status;
        });
    }

    /** Quarantine a confirmed interrupted offsite attempt. Never replay or touch the remote copy.
     * @psalm-api Called only by the dedicated operator CLI.
     */
    public function quarantineInterruptedOffsite(int $jobId, int $attemptId, bool $workersStopped): void
    {
        if (!$workersStopped || $jobId < 1 || $attemptId < 1) {
            throw new RuntimeException('Offsite recovery requires exact identifiers and asserted stopped workers.');
        }
        $pdo = $this->app->db()->pdo();
        ManualBackupTransaction::runOffsiteReconciliation($pdo, function () use ($pdo, $jobId, $attemptId): void {
            $job = $this->lockJob($pdo, $jobId);
            if ($job === false || $job['type'] !== 'backup.offsite_replicate' || !$this->lockRunningAttempt($pdo, $job, $attemptId)) {
                throw new DomainException('The selected job is not the current interrupted offsite attempt.');
            }
            /** @var mixed $payload */
            $payload = json_decode((string) $job['payload_json'], true, 8);
            $backupId = is_array($payload) ? CustomerSupportGrants::id($payload['backup_id'] ?? null) : null;
            $copyId = is_array($payload) ? CustomerSupportGrants::id($payload['replication_id'] ?? null) : null;
            if ($backupId === null || $copyId === null) {
                throw new DomainException('The selected job has no valid offsite copy binding.');
            }
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $copy = $pdo->prepare("SELECT r.service_id FROM backup_offsite_replications r
                JOIN backups b ON b.id=r.backup_id AND b.service_id=r.service_id
                WHERE r.id=? AND r.backup_id=? AND r.provider='sftp' AND r.encrypted=1
                  AND r.status='running' AND b.status='completed'" . $lock);
            $copy->execute([$copyId,$backupId]);
            $serviceId = CustomerSupportGrants::id($copy->fetchColumn());
            if ($serviceId === null) {
                throw new DomainException('The selected offsite copy is not a matching interrupted transfer.');
            }

            $message = 'The interrupted offsite transfer needs review. No upload was retried.';
            $updateCopy = $pdo->prepare("UPDATE backup_offsite_replications SET status='needs_review', last_error=?
                WHERE id=? AND backup_id=? AND service_id=? AND provider='sftp' AND encrypted=1 AND status='running'");
            $updateJob = $pdo->prepare("UPDATE jobs SET status='failed', last_error=?, reserved_at=NULL,
                reserved_by=NULL, updated_at=NOW() WHERE id=? AND type='backup.offsite_replicate' AND status='running' AND attempts=?");
            $updateAttempt = $pdo->prepare("UPDATE job_attempts SET status='interrupted',finished_at=NOW(),error_message=?
                WHERE id=? AND job_id=? AND status='running' AND attempt_number=?");
            $updateCopy->execute([$message,$copyId,$backupId,$serviceId]);
            $updateJob->execute([$message,$jobId,$job['attempts']]);
            $updateAttempt->execute([$message,$attemptId,$jobId,$job['attempts']]);
            if ($updateCopy->rowCount() !== 1 || $updateJob->rowCount() !== 1 || $updateAttempt->rowCount() !== 1) {
                throw new RuntimeException('Offsite quarantine lost its binding.');
            }
            $this->app->audit()->log(null, 'backup.offsite.interrupted', 'backup', $backupId, [
                'job_id'=>$jobId, 'attempt_id'=>$attemptId, 'replication_id'=>$copyId,
                'service_id'=>$serviceId, 'workers_stopped_asserted'=>true,
            ]);
        });
    }

    private function finishAttempt(int $jobId, ?int $attemptId, ?string $error, bool $retryable, bool $restoreDeferred = false): bool
    {
        if ($jobId < 1 || $attemptId === null || $attemptId < 1) { return false; }
        $pdo = $this->app->db()->pdo();
        $this->beginOwnedTransaction($pdo);
        try {
            $sslResolution = SslInitialDelegationResolution::isBeforeIssuer($error) ? new SslInitialDelegationResolution() : null;
            $sslTarget = $sslResolution?->lockServiceForJob($pdo, $jobId);
            $restoreClaims = $error === null ? null : new RestoreExecutionClaims($this->app);
            $restoreContext = $restoreClaims?->lockJobFailure($jobId, $restoreDeferred);
            $job = $this->lockJob($pdo, $jobId);
            if (!$job || !$this->lockRunningAttempt($pdo, $job, $attemptId)) { $pdo->commit(); return false; }
            $retryable = $retryable && (int) $job['attempts'] < (int) $job['max_attempts'];
            $status = $error === null ? 'completed' : ($retryable ? 'queued' : 'failed');
            $available = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'DATE_ADD(NOW(), INTERVAL 1 MINUTE)' : "datetime('now', '+1 minute')";
            $update = $pdo->prepare('UPDATE jobs SET status = :status, last_error = :error, reserved_at = NULL, reserved_by = NULL, completed_at = ' . ($error === null ? 'NOW()' : 'NULL') . ', available_at = ' . ($status === 'queued' ? $available : 'available_at') . ', updated_at = NOW() WHERE id = :id AND status = :running AND attempts = :number');
            $update->execute(['status' => $status, 'error' => $error, 'id' => $jobId, 'running' => 'running', 'number' => $job['attempts']]);
            if ($update->rowCount() !== 1) { throw new RuntimeException('Job result lost its compare-and-swap.'); }
            $attempt = $pdo->prepare('UPDATE job_attempts SET status = :status, finished_at = NOW(), error_message = :error WHERE id = :id AND job_id = :job_id AND status = :running AND attempt_number = :number');
            $attempt->execute(['status' => $error === null ? 'completed' : ($retryable ? 'requeued' : 'failed'), 'error' => $error, 'id' => $attemptId, 'job_id' => $jobId, 'running' => 'running', 'number' => $job['attempts']]);
            if ($attempt->rowCount() !== 1) { throw new RuntimeException('Attempt result lost its compare-and-swap.'); }
            if ($status === 'failed' && $sslResolution !== null && $sslTarget !== null
                && ($job['type'] ?? null) === 'ssl.request' && $job['payload_json'] === $sslTarget['payload']) {
                $sslResolution->finalize($pdo, $jobId, (int) $job['attempts'], $sslTarget);
            }
            if ($status === 'failed' && $restoreClaims !== null && $restoreContext !== null) {
                $restoreClaims->finishUnstartedJob($job, $restoreContext);
            }
            if ($status === 'failed' && ($job['type'] ?? null) === 'email.mailbox_provision') {
                (new MailboxProvisioningFailureNotice($this->app))->queueForFailedJob($job['payload_json'] ?? null);
            }
            if (!$pdo->commit()) { throw new RuntimeException('Job result commit could not be confirmed.'); }
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $throwable;
        }
        if ($status === 'failed') {
            $this->dispatchFinalFailureAlert($jobId, $attemptId, $error, (int) $job['attempts'], (int) $job['max_attempts']);
        }
        return true;
    }

    private function beginOwnedTransaction(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Job queue operation requires an owned transaction.'); }
        if (!in_array($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'sqlite'], true)) { throw new RuntimeException('Job queue requires MySQL/MariaDB or SQLite.'); }
        if (!$pdo->beginTransaction()) { throw new RuntimeException('Cannot begin job queue transaction.'); }
    }

    /** @return array<mixed>|false */
    private function lockJob(PDO $pdo, int $jobId): array|false
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if (!$mysql) {
            $reserve = $pdo->prepare('UPDATE jobs SET id = id WHERE id = :id');
            $reserve->execute(['id' => $jobId]);
        }
        $statement = $pdo->prepare('SELECT * FROM jobs WHERE id = :id' . ($mysql ? ' FOR UPDATE' : ''));
        $statement->execute(['id' => $jobId]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /** @param array<mixed> $job */
    private function lockRunningAttempt(PDO $pdo, array $job, int $attemptId): bool
    {
        if ($job['status'] !== 'running') { return false; }
        $statement = $pdo->prepare('SELECT * FROM job_attempts WHERE job_id = :job_id ORDER BY id DESC LIMIT 1' . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $statement->execute(['job_id' => $job['id']]);
        $attempt = $statement->fetch(PDO::FETCH_ASSOC);
        return $attempt && (int) $attempt['id'] === $attemptId && $attempt['status'] === 'running'
            && $attempt['payload_json'] === $job['payload_json']
            && (int) $attempt['attempt_number'] === (int) $job['attempts'];
    }

    /**
     * @return array<mixed>
     */
    public function recent(int $limit = 25): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT id, type, status, attempts, updated_at FROM jobs ORDER BY id DESC LIMIT :limit'
        );
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param list<string> $types
     * @return list<string>
     */
    public function pendingTypes(array $types): array
    {
        if ($types === []) {
            return [];
        }

        $placeholders = [];
        $parameters = [];

        foreach ($types as $index => $type) {
            $key = 'type_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = $type;
        }

        $statement = $this->app->db()->pdo()->prepare(
            "SELECT DISTINCT type
             FROM jobs
             WHERE status IN ('queued', 'running')
               AND type IN (" . implode(', ', $placeholders) . ')'
        );

        $statement->execute($parameters);

        return array_values(array_map(
            static fn (mixed $type): string => (string) $type,
            $statement->fetchAll(PDO::FETCH_COLUMN)
        ));
    }

    private function dispatchFinalFailureAlert(int $jobId, int $attemptId, string $description, int $attempts, int $maxAttempts): void
    {
        try {
            $this->app->alerts()->create(
                'job_queue',
                'Job #' . $jobId . ' failed permanently',
                $description,
                'error',
                $jobId,
                [
                    'job_id' => $jobId,
                    'attempt_id' => $attemptId,
                    'attempts' => $attempts,
                    'max_attempts' => $maxAttempts,
                ]
            );
        } catch (\Throwable) {
            // Never break job failure handling because alert dispatch failed.
        }
    }
}
