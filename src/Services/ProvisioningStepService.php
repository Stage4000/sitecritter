<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

class ProvisioningStepService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<mixed> $context
     */
    public function start(int $serviceId, ?int $jobId, string $stepKey, string $message = '', array $context = []): int
    {
        if ($serviceId < 1 || trim($stepKey) === '') {
            return 0;
        }

        try {
            $statement = $this->app->db()->pdo()->prepare(
                'INSERT INTO provisioning_steps
                    (service_id, job_id, step_key, status, message, context_json, started_at, completed_at, created_at, updated_at)
                 VALUES
                    (:service_id, :job_id, :step_key, :status, :message, :context_json, NOW(), NULL, NOW(), NOW())'
            );
            $statement->execute([
                'service_id' => $serviceId,
                'job_id' => $jobId,
                'step_key' => trim($stepKey),
                'status' => 'running',
                'message' => trim($message),
                'context_json' => $this->encodeContext($context),
            ]);

            return (int) $this->app->db()->pdo()->lastInsertId();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param array<mixed> $context
     */
    public function complete(int $stepId, string $message = '', array $context = []): void
    {
        $this->finish($stepId, 'completed', $message, $context);
    }

    /**
     * @param array<mixed> $context
     */
    public function fail(int $stepId, string $message, array $context = []): void
    {
        $this->finish($stepId, 'failed', $message, $context);
    }

    /**
     * @param array<mixed> $context
     */
    private function finish(int $stepId, string $status, string $message, array $context): void
    {
        if ($stepId < 1) {
            return;
        }

        try {
            $statement = $this->app->db()->pdo()->prepare(
                'UPDATE provisioning_steps
                 SET status = :status,
                     message = :message,
                     context_json = :context_json,
                     completed_at = NOW(),
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $statement->execute([
                'status' => $status,
                'message' => trim($message),
                'context_json' => $this->encodeContext($context),
                'id' => $stepId,
            ]);
        } catch (\Throwable) {
            // Provisioning must continue even if telemetry persistence fails.
        }
    }

    /**
     * @param array<mixed> $context
     */
    private function encodeContext(array $context): string
    {
        $encoded = json_encode($context);

        return is_string($encoded) ? $encoded : '{}';
    }
}
