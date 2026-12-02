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
        $service = $this->requireService($serviceId, 'suspend');
        $reason = trim($reason) ?: 'Service manually suspended by staff.';

        if (in_array($service['status'], ['suspended', 'suspending'], true)) {
            throw new RuntimeException('Service is already suspended or suspending.');
        }

        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            return $this->queueCustomRuntimeOperation($serviceId, 'suspend', $reason, $actorUserId);
        }
        $this->app->serviceLifecycle()->markSuspending($serviceId, $reason);

        return $this->app->queue()->dispatch('service.suspend', [
            'service_id' => $serviceId,
            'expected_customer_id' => (int) $service['customer_id'],
            'reason' => $reason,
        ], $actorUserId);
    }

    public function queueReactivate(int $serviceId, ?int $actorUserId): int
    {
        $service = $this->requireService($serviceId, 'reactivate');

        if (!in_array($service['status'], ['suspended', 'failed', 'reactivating'], true)) {
            throw new RuntimeException('Only suspended or failed services can be reactivated.');
        }

        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            return $this->queueCustomRuntimeOperation($serviceId, 'reactivate', '', $actorUserId);
        }
        $this->app->serviceLifecycle()->markReactivating($serviceId);

        return $this->app->queue()->dispatch('service.reactivate', [
            'service_id' => $serviceId,
            'expected_customer_id' => (int) $service['customer_id'],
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

        $boundService = $this->app->services()->forAdmin($serviceId);
        if (!$boundService) { throw new RuntimeException('Service not found.'); }
        LifecycleJobBinding::assertMatches($job, $boundService);
        $service = $this->requireService($serviceId, 'suspend');
        LifecycleJobBinding::assertMatches($job, $service);

        $attempt = $service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)
            ? \App\Hosting\ClaimedJobAttempt::fromJob($job) : null;
        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            $this->app->hostingRuntime()->assertCurrentIntent($service, 'suspend', isset($job['id']) ? (int) $job['id'] : null, false, $attempt);
        }
        try {
            if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
                $target = $this->app->hostingRuntime()->preflight($service, 'suspend');
                $this->app->hostingRuntime()->reconcile($target, 'suspend', isset($job['id']) ? (int) $job['id'] : null, $attempt);
                $this->app->hostingRuntime()->assertStillCurrent($service, 'suspend', isset($job['id']) ? (int) $job['id'] : null, false, true, $attempt);
            }
            $this->checkCustomIntent($service, 'suspend', $job, $attempt);
            $this->app->email()->applyServiceHold($serviceId, true);
            $this->checkCustomIntent($service, 'suspend', $job, $attempt);

            if ($service['service_type'] === 'website_hosting') {
                if (BuilderEnrollmentPolicy::allows($service)) {
                    $this->app->builder()->suspendPublishedSiteForService($serviceId, $reason);
                }
                $this->cascadeChildSuspension($service, $reason, $job, $attempt);
            }

            $this->publishLifecycleResult($service, 'suspend', $job, function() use($serviceId, $reason): void {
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
            }, $attempt);
        } catch (\Throwable $throwable) {
            $this->publishLifecycleResult($service, 'suspend', $job, function() use($serviceId, $throwable): void {
                $this->app->serviceLifecycle()->markFailed($serviceId, 'Suspension failed: ' . $throwable->getMessage());
            }, $attempt);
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

        $boundService = $this->app->services()->forAdmin($serviceId);
        if (!$boundService) { throw new RuntimeException('Service not found.'); }
        LifecycleJobBinding::assertMatches($job, $boundService);
        $service = $this->requireService($serviceId, 'reactivate');
        LifecycleJobBinding::assertMatches($job, $service);

        $attempt = $service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)
            ? \App\Hosting\ClaimedJobAttempt::fromJob($job) : null;
        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            $this->app->hostingRuntime()->assertCurrentIntent($service, 'reactivate', isset($job['id']) ? (int) $job['id'] : null, false, $attempt);
        }
        try {
            if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
                $target = $this->app->hostingRuntime()->preflight($service, 'reactivate');
                $this->app->hostingRuntime()->reconcile($target, 'reactivate', isset($job['id']) ? (int) $job['id'] : null, $attempt);
                $this->app->hostingRuntime()->assertStillCurrent($service, 'reactivate', isset($job['id']) ? (int) $job['id'] : null, false, true, $attempt);
            }
            $this->checkCustomIntent($service, 'reactivate', $job, $attempt);
            $this->app->email()->applyServiceHold($serviceId, false);
            $this->checkCustomIntent($service, 'reactivate', $job, $attempt);

            if ($service['service_type'] === 'website_hosting') {
                if (BuilderEnrollmentPolicy::allows($service)) {
                    $this->app->builder()->restorePublishedSiteForService($serviceId);
                }
                $this->cascadeChildReactivation($service, $job, $attempt);
            }

            $this->publishLifecycleResult($service, 'reactivate', $job, function() use($serviceId): void {
                $this->app->serviceLifecycle()->markReactivated($serviceId);
                $this->app->notifications()->notifyService(
                    $serviceId,
                    'service.reactivated',
                    'Service reactivated',
                    'Your service has been restored and is active again.',
                    []
                );
                $this->app->audit()->log(null, 'service.reactivated', 'service', $serviceId, []);
            }, $attempt);
        } catch (\Throwable $throwable) {
            $this->publishLifecycleResult($service, 'reactivate', $job, function() use($serviceId, $throwable): void {
                $this->app->serviceLifecycle()->markFailed($serviceId, 'Reactivation failed: ' . $throwable->getMessage());
            }, $attempt);
            throw $throwable;
        }
    }

    /**
     * @return array<mixed>
     */
    private function requireService(int $serviceId, string $operation): array
    {
        $service = $this->app->services()->forAdmin($serviceId);

        if (!$service) {
            throw new RuntimeException('Service not found.');
        }

        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            $this->app->hostingRuntime()->preflight($service, $operation);
        }

        return $service;
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $job
     */
    private function checkCustomIntent(array $service, string $operation, array $job, ?\App\Hosting\ClaimedJobAttempt $attempt = null): void
    {
        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            $this->app->hostingRuntime()->assertStillCurrent($service, $operation, isset($job['id']) ? (int) $job['id'] : null, false, true, $attempt);
        }
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $job
     * @param callable(): void $write
     */
    private function publishLifecycleResult(array $service, string $operation, array $job, callable $write, ?\App\Hosting\ClaimedJobAttempt $attempt = null): void
    {
        if ($service['service_type'] === 'website_hosting' && !BuilderEnrollmentPolicy::allows($service)) {
            $this->app->hostingRuntime()->publishResult($service, $operation, isset($job['id']) ? (int) $job['id'] : null, $write, $attempt);
        } else { $write(); }
    }

    public function assertCanManage(int $serviceId, string $operation): void
    {
        if (!in_array($operation, ['suspend', 'reactivate'], true)) {
            throw new RuntimeException('Unsupported hosting lifecycle operation.');
        }
        $this->requireService($serviceId, $operation);
    }

    private function queueCustomRuntimeOperation(int $serviceId, string $operation, string $reason, ?int $actorUserId): int
    {
        $pdo = $this->app->db()->pdo();
        return ServiceLifecycleTransaction::run($pdo, $serviceId, function(array $locked) use($serviceId, $operation, $reason, $actorUserId): int {
            $service = $this->requireService($serviceId, $operation);
            if ($operation === 'suspend') {
                if (in_array($service['status'], ['suspended', 'suspending'], true)) {
                    throw new RuntimeException('Service is already suspended or suspending.');
                }
                $this->app->serviceLifecycle()->markSuspending($serviceId, $reason);
            } else {
                if (!in_array($service['status'], ['suspended', 'failed', 'reactivating'], true)) {
                    throw new RuntimeException('Only suspended or failed services can be reactivated.');
                }
                $this->app->serviceLifecycle()->markReactivating($serviceId);
            }
            $payload = ['service_id' => $serviceId, 'reason' => $reason, 'expected_customer_id' => (int) $service['customer_id']];
            if ($operation === 'reactivate') {
                // Preserve the hold until success; authorize only this locked reason.
                $payload['release_suspension_reason_sha256'] = hash('sha256', (string) ($locked['suspension_reason'] ?? ''));
            }
            $jobId = $this->app->queue()->dispatch('service.' . $operation, $payload, $actorUserId);
            return $jobId;
        });
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $job
     */
    private function cascadeChildSuspension(array $service, string $reason, array $job, ?\App\Hosting\ClaimedJobAttempt $attempt = null): void
    {
        $children = (new ServiceHierarchyPolicy())->cascadedChildServices(
            $service,
            $this->app->services()->childrenForParent((int) $service['id'], 'email_service')
        );

        foreach ($children as $child) {
            $childServiceId = (int) $child['id'];
            $custom = !BuilderEnrollmentPolicy::allows($service);
            $jobId = isset($job['id']) ? (int) $job['id'] : null;
            if ($custom && !$this->app->hostingRuntime()->publishChildResult($service, 'suspend', $jobId, $child, static function(): void {}, $attempt)) {
                continue;
            }
            $this->app->email()->applyServiceHold($childServiceId, true);
            $write = function() use($childServiceId, $service, $reason, $custom): void {
                $this->app->serviceLifecycle()->markSuspended($childServiceId, $reason);
                if ($custom) {
                    $hold = $this->app->db()->pdo()->prepare('UPDATE services SET parent_hold_service_id = :parent_id WHERE id = :id');
                    $hold->execute(['parent_id' => (int) $service['id'], 'id' => $childServiceId]);
                }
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
            };
            if ($custom) {
                $this->app->hostingRuntime()->publishChildResult($service, 'suspend', $jobId, $child, $write, $attempt);
            } else { $write(); }
        }
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $job
     */
    private function cascadeChildReactivation(array $service, array $job, ?\App\Hosting\ClaimedJobAttempt $attempt = null): void
    {
        $children = (new ServiceHierarchyPolicy())->cascadedChildServices(
            $service,
            $this->app->services()->childrenForParent((int) $service['id'], 'email_service')
        );

        foreach ($children as $child) {
            $childServiceId = (int) $child['id'];
            $custom = !BuilderEnrollmentPolicy::allows($service);
            $jobId = isset($job['id']) ? (int) $job['id'] : null;
            if ($custom && !$this->app->hostingRuntime()->publishChildResult($service, 'reactivate', $jobId, $child, static function(): void {}, $attempt)) {
                continue;
            }
            $this->app->email()->applyServiceHold($childServiceId, false);
            $write = function() use($childServiceId, $service): void {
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
            };
            if ($custom) {
                $this->app->hostingRuntime()->publishChildResult($service, 'reactivate', $jobId, $child, $write, $attempt);
            } else { $write(); }
        }
    }
}
