<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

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
        $pdo->beginTransaction();

        try {
            $statement = $this->app->db()->query(
                "SELECT * FROM jobs
                 WHERE status = 'queued' AND available_at <= NOW()
                 ORDER BY id ASC
                 LIMIT 1
                 FOR UPDATE"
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

        $job['attempts'] = (int) $job['attempts'] + 1;
        $job['attempt_id'] = $attemptId;
        $job['payload'] = json_decode((string) $job['payload_json'], true, 512, JSON_THROW_ON_ERROR);

        return $job;
    }

    public function complete(int $jobId, ?int $attemptId = null): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'UPDATE jobs
             SET status = :status, completed_at = NOW(), updated_at = NOW(), last_error = NULL
             WHERE id = :id'
        );
        $statement->execute([
            'status' => 'completed',
            'id' => $jobId,
        ]);

        if ($attemptId !== null) {
            $attempt = $this->app->db()->pdo()->prepare(
                'UPDATE job_attempts
                 SET status = :status, finished_at = NOW(), error_message = NULL
                 WHERE id = :id'
            );
            $attempt->execute([
                'status' => 'completed',
                'id' => $attemptId,
            ]);
        }
    }

    public function fail(int $jobId, string $errorMessage, bool $retryable, ?int $attemptId = null): void
    {
        $status = $retryable ? 'queued' : 'failed';
        $statement = $this->app->db()->pdo()->prepare(
            "UPDATE jobs
             SET status = :status,
                 last_error = :last_error,
                 available_at = CASE WHEN :status = 'queued' THEN DATE_ADD(NOW(), INTERVAL 1 MINUTE) ELSE available_at END,
                 updated_at = NOW()
             WHERE id = :id"
        );
        $statement->execute([
            'status' => $status,
            'last_error' => $errorMessage,
            'id' => $jobId,
        ]);

        if ($attemptId !== null) {
            $attempt = $this->app->db()->pdo()->prepare(
                'UPDATE job_attempts
                 SET status = :status, finished_at = NOW(), error_message = :error_message
                 WHERE id = :id'
            );
            $attempt->execute([
                'status' => $retryable ? 'requeued' : 'failed',
                'error_message' => $errorMessage,
                'id' => $attemptId,
            ]);
        }

        if (!$retryable) {
            $this->dispatchFinalFailureAlert($jobId, $errorMessage);
        }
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

    private function dispatchFinalFailureAlert(int $jobId, string $errorMessage): void
    {
        try {
            $statement = $this->app->db()->pdo()->prepare(
                'SELECT type, attempts, max_attempts, payload_json FROM jobs WHERE id = :id LIMIT 1'
            );
            $statement->execute(['id' => $jobId]);
            $job = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                return;
            }

            $payload = json_decode((string) ($job['payload_json'] ?? '{}'), true);
            if (!is_array($payload)) {
                $payload = [];
            }

            $this->app->alerts()->create(
                'job_queue',
                'Job failed permanently: ' . (string) $job['type'],
                $errorMessage,
                'error',
                $jobId,
                [
                    'job_type' => (string) $job['type'],
                    'attempts' => (int) ($job['attempts'] ?? 0),
                    'max_attempts' => (int) ($job['max_attempts'] ?? 0),
                    'payload' => $payload,
                ]
            );
        } catch (\Throwable) {
            // Never break job failure handling because alert dispatch failed.
        }
    }
}
