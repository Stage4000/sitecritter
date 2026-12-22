<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

class OperatorAlertService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function create(
        string $source,
        string $title,
        string $message,
        string $severity = 'error',
        ?int $jobId = null,
        array $context = [],
        bool $sendEmail = true
    ): int {
        $severity = $this->normalizeSeverity($severity);
        $source = trim($source);
        $title = trim($title);
        $message = trim($message);

        if ($source === '' || $title === '' || $message === '') {
            throw new RuntimeException('Operator alert requires source, title, and message.');
        }

        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO operator_alerts
                (severity, status, source, title, message, job_id, context_json, created_at)
             VALUES
                (:severity, :status, :source, :title, :message, :job_id, :context_json, NOW())'
        );
        $statement->execute([
            'severity' => $severity,
            'status' => 'open',
            'source' => $source,
            'title' => $title,
            'message' => $message,
            'job_id' => $jobId,
            'context_json' => json_encode($context, JSON_THROW_ON_ERROR),
        ]);

        $alertId = (int) $this->app->db()->pdo()->lastInsertId();
        if ($sendEmail) {
            $this->dispatchEmailIfConfigured($alertId, $severity, $source, $title, $message, $context);
        }

        return $alertId;
    }

    public function acknowledge(int $alertId, int $userId): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            "UPDATE operator_alerts
             SET status = 'acknowledged',
                 acknowledged_at = NOW(),
                 acknowledged_by_user_id = :user_id
             WHERE id = :id"
        );
        $statement->execute([
            'id' => $alertId,
            'user_id' => $userId,
        ]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function dispatchEmailIfConfigured(
        int $alertId,
        string $severity,
        string $source,
        string $title,
        string $message,
        array $context
    ): void {
        $to = trim((string) $this->app->config('notifications.operator_alert_email', ''));

        if ($to === '') {
            return;
        }

        try {
            $mailer = TransactionalEmailService::fromConfig(
                (array) $this->app->config('notifications', []),
                (array) $this->app->config('paths', [])
            );
            $subject = '[Operator Alert][' . strtoupper($severity) . '] ' . $title;
            $body = implode(PHP_EOL, [
                'Alert ID: ' . $alertId,
                'Source: ' . $source,
                'Severity: ' . $severity,
                '',
                $message,
                '',
                'Context:',
                json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
            ]);
            $mailer->send($to, $subject, $body);
        } catch (\Throwable) {
            // Alert persistence must not fail because email dispatch failed.
        }
    }

    private function normalizeSeverity(string $severity): string
    {
        $severity = strtolower(trim($severity));

        return match ($severity) {
            'info', 'warning', 'error', 'critical' => $severity,
            default => 'error',
        };
    }
}
