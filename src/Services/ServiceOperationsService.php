<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

class ServiceOperationsService
{
    public function __construct(private readonly Application $app)
    {
    }

    public function queueSuspend(int $serviceId, string $reason, ?int $actorUserId): int
    {
        $service = $this->requireService($serviceId);
        $reason = trim($reason) ?: 'Service manually suspended by staff.';

        if (in_array($service['status'], ['suspended', 'suspending'], true)) {
            throw new RuntimeException('Service is already suspended or suspending.');
        }

        $this->app->serviceLifecycle()->markSuspending($serviceId, $reason);

        return $this->app->queue()->dispatch('service.suspend', [
            'service_id' => $serviceId,
            'reason' => $reason,
        ], $actorUserId);
    }

    public function queueReactivate(int $serviceId, ?int $actorUserId): int
    {
        $service = $this->requireService($serviceId);

        if (!in_array($service['status'], ['suspended', 'failed', 'reactivating'], true)) {
            throw new RuntimeException('Only suspended or failed services can be reactivated.');
        }

        $this->app->serviceLifecycle()->markReactivating($serviceId);

        return $this->app->queue()->dispatch('service.reactivate', [
            'service_id' => $serviceId,
        ], $actorUserId);
    }

    /**
     * @param array<mixed> $job
     */
    public function handleSuspend(array $job): void
    {
        $serviceId = (int) (($job['payload']['service_id'] ?? 0));
        $reason = trim((string) ($job['payload']['reason'] ?? 'Service manually suspended by staff.'));

        if ($serviceId < 1) {
            throw new RuntimeException('Suspend job is missing a valid service_id.');
        }

        $service = $this->requireService($serviceId);

        try {
            $this->app->email()->applyServiceHold($serviceId, true);

            if ($service['service_type'] === 'website_hosting') {
                $this->app->builder()->suspendPublishedSiteForService($serviceId, $reason);
                $this->cascadeChildSuspension($service, $reason);
            }

            $this->app->serviceLifecycle()->markSuspended($serviceId, $reason);
            $this->app->notifications()->notifyService(
                $serviceId,
                'service.suspended',
                'Service suspended',
                'Your service is currently suspended. Reason: ' . $reason,
                ['reason' => $reason]
            );
            $this->app->audit()->log(null, 'service.suspended', 'service', $serviceId, [
                'reason' => $reason,
            ]);
        } catch (\Throwable $throwable) {
            $this->app->serviceLifecycle()->markFailed($serviceId, 'Suspension failed: ' . $throwable->getMessage());
            throw $throwable;
        }
    }

    /**
     * @param array<mixed> $job
     */
    public function handleReactivate(array $job): void
    {
        $serviceId = (int) (($job['payload']['service_id'] ?? 0));

        if ($serviceId < 1) {
            throw new RuntimeException('Reactivation job is missing a valid service_id.');
        }

        $service = $this->requireService($serviceId);

        try {
            $this->app->email()->applyServiceHold($serviceId, false);

            if ($service['service_type'] === 'website_hosting') {
                $this->app->builder()->restorePublishedSiteForService($serviceId);
                $this->cascadeChildReactivation($service);
            }

            $this->app->serviceLifecycle()->markReactivated($serviceId);
            $this->app->notifications()->notifyService(
                $serviceId,
                'service.reactivated',
                'Service reactivated',
                'Your service has been restored and is active again.',
                []
            );
            $this->app->audit()->log(null, 'service.reactivated', 'service', $serviceId, []);
        } catch (\Throwable $throwable) {
            $this->app->serviceLifecycle()->markFailed($serviceId, 'Reactivation failed: ' . $throwable->getMessage());
            throw $throwable;
        }
    }

    /**
     * @return array<mixed>
     */
    private function requireService(int $serviceId): array
    {
        $service = $this->app->services()->forAdmin($serviceId);

        if (!$service) {
            throw new RuntimeException('Service not found.');
        }

        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            throw new RuntimeException('Custom-site lifecycle changes require a hosting runtime adapter.');
        }

        return $service;
    }

    /**
     * @param array<mixed> $service
     */
    private function cascadeChildSuspension(array $service, string $reason): void
    {
        $children = (new ServiceHierarchyPolicy())->cascadedChildServices(
            $service,
            $this->app->services()->childrenForParent((int) $service['id'], 'email_service')
        );

        foreach ($children as $child) {
            $childServiceId = (int) $child['id'];
            $this->app->email()->applyServiceHold($childServiceId, true);
            $this->app->serviceLifecycle()->markSuspended($childServiceId, $reason);
            $this->app->notifications()->notifyService(
                $childServiceId,
                'service.suspended',
                'Email add-on suspended',
                'Your business email add-on is suspended because the parent website hosting service is suspended.',
                ['reason' => $reason, 'parent_service_id' => (int) $service['id']]
            );
            $this->app->audit()->log(null, 'service.child_suspended', 'service', $childServiceId, [
                'parent_service_id' => (int) $service['id'],
                'reason' => $reason,
            ]);
        }
    }

    /**
     * @param array<mixed> $service
     */
    private function cascadeChildReactivation(array $service): void
    {
        $children = (new ServiceHierarchyPolicy())->cascadedChildServices(
            $service,
            $this->app->services()->childrenForParent((int) $service['id'], 'email_service')
        );

        foreach ($children as $child) {
            $childServiceId = (int) $child['id'];
            $this->app->email()->applyServiceHold($childServiceId, false);
            $this->app->serviceLifecycle()->markReactivated($childServiceId);
            $this->app->notifications()->notifyService(
                $childServiceId,
                'service.reactivated',
                'Email add-on reactivated',
                'Your business email add-on has been restored because the parent website hosting service is active again.',
                ['parent_service_id' => (int) $service['id']]
            );
            $this->app->audit()->log(null, 'service.child_reactivated', 'service', $childServiceId, [
                'parent_service_id' => (int) $service['id'],
            ]);
        }
    }
}
