<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

class ServiceLifecycleService
{
    public function __construct(private readonly Application $app)
    {
    }

    public function queueProvisioning(int $serviceId, ?int $actorUserId = null, bool $initialInvoiceWaived = false): int
    {
        return ServiceLifecycleTransaction::run($this->app->db()->pdo(), $serviceId, function(array $locked) use($serviceId, $actorUserId, $initialInvoiceWaived): int {
            $this->setState($serviceId, 'queued', $initialInvoiceWaived ? 'current' : 'paid');
            $this->recordEvent($serviceId, 'queued', 'Service queued for provisioning.');
            $this->app->notifications()->notifyService(
                $serviceId,
                'service.provisioning_queued',
                'Provisioning queued',
                $initialInvoiceWaived ? 'Your initial invoice was waived and service setup is queued.' : 'Your service payment cleared and provisioning has been queued.',
                []
            );

            return $this->app->queue()->dispatch('service.provision', ['service_id' => $serviceId, 'expected_customer_id' => (int) $locked['customer_id']], $actorUserId);
        }, true);
    }

    public function markProvisioning(int $serviceId): void
    {
        $this->setState($serviceId, 'provisioning');
        $this->recordEvent($serviceId, 'provisioning', 'Provisioning started.');
    }

    public function markRuntimeReady(int $serviceId): void
    {
        $this->setState($serviceId, 'runtime_ready');
        $this->recordEvent($serviceId, 'runtime_ready', 'Runtime observed ready; public delivery remains held.');
        $this->app->notifications()->notifyService($serviceId, 'service.runtime_ready', 'Public delivery is held',
            'The runtime is prepared. Public delivery remains held pending frontend acceptance.', []);
    }

    public function markActive(int $serviceId): void
    {
        $this->setState($serviceId, 'active');
        $this->recordEvent($serviceId, 'active', 'Provisioning completed.');
        $this->app->notifications()->notifyService(
            $serviceId,
            'service.active',
            'Service is active',
            'Your service provisioning completed successfully.',
            []
        );
    }

    public function markFailed(int $serviceId, string $message): void
    {
        $this->setState($serviceId, 'failed');
        $this->recordEvent($serviceId, 'failed', $message);
        $this->app->notifications()->notifyService(
            $serviceId,
            'service.failed',
            'Service action failed',
            $message,
            []
        );
    }

    public function markSuspending(int $serviceId, string $reason): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'UPDATE services
             SET status = :status,
                 parent_hold_service_id = NULL,
                 suspension_reason = :suspension_reason,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $statement->execute([
            'status' => 'suspending',
            'suspension_reason' => $reason,
            'id' => $serviceId,
        ]);

        $this->recordEvent($serviceId, 'suspending', 'Service suspension queued. Reason: ' . $reason);
    }

    public function markSuspended(int $serviceId, string $reason): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'UPDATE services
             SET status = :status,
                 parent_hold_service_id = NULL,
                 suspension_reason = :suspension_reason,
                 suspended_at = NOW(),
                 updated_at = NOW()
             WHERE id = :id'
        );
        $statement->execute([
            'status' => 'suspended',
            'suspension_reason' => $reason,
            'id' => $serviceId,
        ]);

        $this->recordEvent($serviceId, 'suspended', 'Service suspended. Reason: ' . $reason);
    }

    public function markReactivating(int $serviceId): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'UPDATE services
             SET status = :status,
                 parent_hold_service_id = NULL,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $statement->execute([
            'status' => 'reactivating',
            'id' => $serviceId,
        ]);

        $this->recordEvent($serviceId, 'reactivating', 'Service reactivation queued.');
    }

    public function markReactivated(int $serviceId): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'UPDATE services
             SET status = :status,
                 parent_hold_service_id = NULL,
                 suspension_reason = NULL,
                 suspended_at = NULL,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $statement->execute([
            'status' => 'active',
            'id' => $serviceId,
        ]);

        $this->recordEvent($serviceId, 'reactivated', 'Service reactivated.');
    }

    private function setState(int $serviceId, string $status, ?string $billingStatus = null): void
    {
        $sql = 'UPDATE services SET status = :status,
                 parent_hold_service_id = NULL,
                 updated_at = NOW()';
        $params = [
            'status' => $status,
            'id' => $serviceId,
        ];

        if ($billingStatus !== null) {
            $sql .= ', billing_status = :billing_status';
            $params['billing_status'] = $billingStatus;
        }

        $sql .= ' WHERE id = :id';

        $statement = $this->app->db()->pdo()->prepare($sql);
        $statement->execute($params);
    }

    private function recordEvent(int $serviceId, string $eventType, string $message): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $statement->execute([
            'service_id' => $serviceId,
            'event_type' => $eventType,
            'message' => $message,
        ]);
    }
}
