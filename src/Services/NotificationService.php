<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

class NotificationService
{
    public function __construct(
        private readonly Application $app,
        private readonly ?TransactionalEmailService $emailTransport = null
    ) {
    }

    /**
     * @param array<mixed> $context
     */
    public function notifyCustomer(
        int $customerId,
        string $eventType,
        string $subject,
        string $message,
        array $context = [],
        string $channel = 'email'
    ): int {
        $policy = new NotificationDeliveryPolicy();
        $status = $policy->statusOnCreate($channel);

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
            'status' => $status,
            'context_json' => json_encode($context, JSON_THROW_ON_ERROR),
        ]);

        $notificationId = (int) $this->app->db()->pdo()->lastInsertId();

        if ($policy->shouldQueueDelivery($channel)) {
            $this->app->queue()->dispatch('notification.deliver', [
                'notification_id' => $notificationId,
            ], null);
        }

        return $notificationId;
    }

    /**
     * @param array<mixed> $context
     */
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

    /**
     * @param array<mixed> $job
     */
    public function handleDelivery(array $job): void
    {
        $payload = (array) ($job['payload'] ?? []);
        $notificationId = (int) ($payload['notification_id'] ?? 0);

        if ($notificationId < 1) {
            throw new \RuntimeException('Notification delivery job is missing a notification_id.');
        }

        $notification = $this->findNotification($notificationId);

        if (!$notification) {
            throw new \RuntimeException('Notification not found.');
        }

        $policy = new NotificationDeliveryPolicy();
        if ($policy->isCompleted((string) $notification['status'])) {
            return;
        }

        $attempts = (int) ($job['attempts'] ?? 1);
        $maxAttempts = (int) ($job['max_attempts'] ?? 5);

        try {
            $customer = $this->findCustomer((int) $notification['customer_id']);
            if (!$customer || trim((string) ($customer['billing_email'] ?? '')) === '') {
                throw new \RuntimeException('Notification delivery requires a customer billing email.');
            }

            $email = $this->emailTransport ?? TransactionalEmailService::fromConfig(
                (array) $this->app->config('notifications', []),
                (array) $this->app->config('paths', [])
            );

            $result = $email->send(
                (string) $customer['billing_email'],
                (string) $notification['subject'],
                (string) $notification['message']
            );
            $status = $policy->statusOnTransportSuccess((string) ($result['provider'] ?? ''));

            $update = $this->app->db()->pdo()->prepare(
                'UPDATE notifications
                 SET status = :status, delivered_at = NULL
                 WHERE id = :id'
            );
            $update->execute([
                'status' => $status,
                'id' => $notificationId,
            ]);

            $this->insertDeliveryAttempt(
                $notificationId,
                (string) $notification['channel'],
                $status,
                (string) ($result['provider'] ?? ''),
                (string) ($result['reference'] ?? ''),
                null
            );
        } catch (\Throwable $throwable) {
            $status = $policy->statusOnDeliveryFailure($attempts, $maxAttempts);
            $update = $this->app->db()->pdo()->prepare(
                'UPDATE notifications
                 SET status = :status
                 WHERE id = :id'
            );
            $update->execute([
                'status' => $status,
                'id' => $notificationId,
            ]);

            $this->insertDeliveryAttempt(
                $notificationId,
                (string) $notification['channel'],
                'failed',
                null,
                null,
                $throwable->getMessage()
            );

            throw $throwable;
        }
    }

    /**
     * @return array<mixed>
     */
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

    /**
     * @return array<mixed>
     */
    private function findNotification(int $notificationId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM notifications WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $notificationId]);
        $notification = $statement->fetch(PDO::FETCH_ASSOC);

        return $notification ?: null;
    }

    /**
     * @return array<mixed>
     */
    private function findCustomer(int $customerId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT id, billing_email FROM customers WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $customerId]);
        $customer = $statement->fetch(PDO::FETCH_ASSOC);

        return $customer ?: null;
    }

    private function insertDeliveryAttempt(
        int $notificationId,
        string $channel,
        string $status,
        ?string $provider,
        ?string $providerReference,
        ?string $error
    ): void {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO notification_deliveries
                (notification_id, channel, status, provider, provider_reference, error_message, attempted_at)
             VALUES
                (:notification_id, :channel, :status, :provider, :provider_reference, :error_message, NOW())'
        );
        $statement->execute([
            'notification_id' => $notificationId,
            'channel' => $channel,
            'status' => $status,
            'provider' => $provider,
            'provider_reference' => $providerReference,
            'error_message' => $error,
        ]);
    }
}
