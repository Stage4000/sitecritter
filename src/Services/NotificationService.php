<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

class NotificationService
{
    public function __construct(private readonly Application $app)
    {
    }

    public function notifyCustomer(
        int $customerId,
        string $eventType,
        string $subject,
        string $message,
        array $context = [],
        string $channel = 'email'
    ): int {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO notifications
                (customer_id, channel, event_type, subject, message, status, context_json, created_at)
             VALUES
                (:customer_id, :channel, :event_type, :subject, :message, :status, :context_json, NOW())'
        );
        $statement->execute([
            'customer_id' => $customerId,
            'channel' => $channel,
            'event_type' => $eventType,
            'subject' => $subject,
            'message' => $message,
            'status' => 'logged',
            'context_json' => json_encode($context, JSON_THROW_ON_ERROR),
        ]);

        return (int) $this->app->db()->pdo()->lastInsertId();
    }

    public function notifyService(
        int $serviceId,
        string $eventType,
        string $subject,
        string $message,
        array $context = [],
        string $channel = 'email'
    ): int {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT customer_id FROM services WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $serviceId]);
        $customerId = (int) $statement->fetchColumn();

        if ($customerId < 1) {
            return 0;
        }

        $context['service_id'] = $serviceId;

        return $this->notifyCustomer($customerId, $eventType, $subject, $message, $context, $channel);
    }

    public function recentForCustomer(int $customerId, int $limit = 10): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT *
             FROM notifications
             WHERE customer_id = :customer_id
             ORDER BY id DESC
             LIMIT :limit'
        );
        $statement->bindValue('customer_id', $customerId, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
