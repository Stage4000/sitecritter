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
     * @return array<mixed>
     */
    public function claimNext(string $workerName): ?array
    {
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

            if (!$job) {
                $pdo->commit();

                return null;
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
        $job['payload'] = json_decode((string) $job['payload_json'], true, 512, JSON_THROW_ON_ERROR);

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
            $errorMessage instanceof SslInitialDelegationHeld => SslInitialDelegationHeld::DESCRIPTION,
            $errorMessage instanceof RegistrarOperationHeld => RegistrarOperationHeld::DESCRIPTION,
            $errorMessage instanceof HostingIntentChanged => 'The job no longer matches the current hosting request.',
            $errorMessage instanceof FormDeliveryConflict => 'Form delivery state changed and needs review.',
            $errorMessage instanceof PDOException => 'A database operation failed while processing this job.',
            $errorMessage instanceof DomainException => 'The job could not proceed because an operation requirement was not met.',
            $errorMessage instanceof Error => 'An application error stopped this job.',
            default => 'An unexpected error stopped this job.',
        };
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

    private function finishAttempt(int $jobId, ?int $attemptId, ?string $error, bool $retryable, bool $restoreDeferred = false): bool
    {
        if ($jobId < 1 || $attemptId === null || $attemptId < 1) { return false; }
        $pdo = $this->app->db()->pdo();
        $this->beginOwnedTransaction($pdo);
        try {
            $sslResolution = $error === SslInitialDelegationHeld::DESCRIPTION ? new SslInitialDelegationResolution() : null;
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
            'SELECT * FROM jobs ORDER BY id DESC LIMIT :limit'
        );
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param list<string> $types
     * @return array<mixed>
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
