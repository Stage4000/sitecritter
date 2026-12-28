<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Services\AuditService;
use App\Services\BuilderService;
use App\Services\EmailService;
use App\Services\JobQueue;
use App\Services\NotificationService;
use App\Services\ServiceLifecycleService;
use App\Services\ServiceQueryService;

/**
 * A synthetic offer can pass the initial website setup check. No recovery
 * capabilities, custom hosting, provider work or actual fulfillment.
 */
final class BuilderOfferRuntime implements \App\Hosting\HostingRuntimeAdapter
{
    public function capabilities(): \App\Hosting\RuntimeCapabilities
    {
        return new \App\Hosting\RuntimeCapabilities(isolated: true, provision: true);
    }

    public function reconcile(
        \App\Hosting\RuntimeTarget $target, string $state, string $operationId,
        ?\App\Hosting\ClaimedJobAttempt $attempt = null
    ): \App\Hosting\RuntimeReceipt {
        throw new \LogicException('Offer fixtures must never invoke a hosting operation.');
    }
}

/**
 * Positive control for recording a historical contract in ledger tests only.
 * The stub cannot pass real setup preflight or perform a hosting effect.
 * Admission denial tests must use Application itself.
 */
final class TrialLedgerApplication extends Application
{
    private readonly \App\Services\HostingRuntimeService $runtime;

    public function __construct(array $config)
    {
        parent::__construct($config);
        $this->runtime = new class($this, new BuilderOfferRuntime()) extends \App\Services\HostingRuntimeService {
            public function trialPolicyAccepted(): bool { return true; }
        };
    }

    public function hostingRuntime(): \App\Services\HostingRuntimeService
    {
        return $this->runtime;
    }
}

class FakeApplication extends Application
{
    public function __construct(
        private readonly FakeServiceQueryService $serviceQuery,
        private readonly FakeServiceLifecycleService $serviceLifecycle,
        private readonly FakeQueue $queue,
        private readonly FakeEmailService $email,
        private readonly FakeBuilderService $builder,
        private readonly FakeNotificationService $notifications,
        private readonly FakeAuditService $audit,
    ) {
        parent::__construct([]);
    }

    public function services(): ServiceQueryService
    {
        return $this->serviceQuery;
    }

    public function serviceLifecycle(): ServiceLifecycleService
    {
        return $this->serviceLifecycle;
    }

    public function queue(): JobQueue
    {
        return $this->queue;
    }

    public function email(): EmailService
    {
        return $this->email;
    }

    public function builder(): BuilderService
    {
        return $this->builder;
    }

    public function notifications(): NotificationService
    {
        return $this->notifications;
    }

    public function audit(): AuditService
    {
        return $this->audit;
    }
}

class FakeServiceQueryService extends ServiceQueryService
{
    public array $servicesById = [];

    public array $childrenByParent = [];

    public function __construct()
    {
    }

    public function forAdmin(int $serviceId): ?array
    {
        return $this->servicesById[$serviceId] ?? null;
    }

    public function childrenForParent(int $parentServiceId, ?string $serviceType = null): array
    {
        $children = $this->childrenByParent[$parentServiceId] ?? [];

        if ($serviceType === null) {
            return $children;
        }

        return array_values(array_filter(
            $children,
            static fn (array $child): bool => ($child['service_type'] ?? null) === $serviceType
        ));
    }
}

class FakeServiceLifecycleService extends ServiceLifecycleService
{
    public array $calls = [];

    public function __construct()
    {
    }

    public function markSuspending(int $serviceId, string $reason): void
    {
        $this->calls[] = ['method' => 'markSuspending', 'service_id' => $serviceId, 'reason' => $reason];
    }

    public function markSuspended(int $serviceId, string $reason): void
    {
        $this->calls[] = ['method' => 'markSuspended', 'service_id' => $serviceId, 'reason' => $reason];
    }

    public function markReactivating(int $serviceId): void
    {
        $this->calls[] = ['method' => 'markReactivating', 'service_id' => $serviceId];
    }

    public function markReactivated(int $serviceId): void
    {
        $this->calls[] = ['method' => 'markReactivated', 'service_id' => $serviceId];
    }

    public function markFailed(int $serviceId, string $message): void
    {
        $this->calls[] = ['method' => 'markFailed', 'service_id' => $serviceId, 'message' => $message];
    }
}

class FakeQueue extends JobQueue
{
    public array $dispatches = [];

    public function __construct()
    {
    }

    public function dispatch(string $type, array $payload = [], ?int $actorUserId = null): int
    {
        $this->dispatches[] = [
            'type' => $type,
            'payload' => $payload,
            'actor_user_id' => $actorUserId,
        ];

        return count($this->dispatches);
    }
}

class FakeEmailService extends EmailService
{
    public array $holds = [];

    public function __construct()
    {
    }

    public function applyServiceHold(int $serviceId, bool $held): void
    {
        $this->holds[] = ['service_id' => $serviceId, 'held' => $held];
    }
}

class FakeBuilderService extends BuilderService
{
    public array $suspended = [];

    public array $restored = [];

    public function __construct()
    {
    }

    public function suspendPublishedSiteForService(int $serviceId, string $reason): void
    {
        $this->suspended[] = ['service_id' => $serviceId, 'reason' => $reason];
    }

    public function restorePublishedSiteForService(int $serviceId): void
    {
        $this->restored[] = ['service_id' => $serviceId];
    }
}

class FakeNotificationService extends NotificationService
{
    public array $notifications = [];

    public function __construct()
    {
    }

    public function notifyService(
        int $serviceId,
        string $eventType,
        string $subject,
        string $message,
        array $context = [],
        string $channel = 'email'
    ): int {
        $this->notifications[] = [
            'service_id' => $serviceId,
            'type' => $eventType,
            'title' => $subject,
            'message' => $message,
            'context' => $context,
            'channel' => $channel,
        ];

        return count($this->notifications);
    }
}

class FakeAuditService extends AuditService
{
    public array $logs = [];

    public function __construct()
    {
    }

    public function log(?int $actorUserId, string $action, string $entityType, ?int $entityId = null, array $context = []): void
    {
        $this->logs[] = [
            'actor_user_id' => $actorUserId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'context' => $context,
        ];
    }
}
