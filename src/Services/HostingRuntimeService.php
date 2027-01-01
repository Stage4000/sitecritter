<?php
declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Hosting\HostingRuntimeAdapter;
use App\Hosting\HostingIntentChanged;
use App\Hosting\ClaimedJobAttempt;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeTarget;
use App\Hosting\UnavailableHostingRuntime;
use RuntimeException;

class HostingRuntimeService
{
    private readonly HostingRuntimeAdapter $adapter;

    public function __construct(private readonly Application $app, ?HostingRuntimeAdapter $adapter = null)
    {
        $this->adapter = $adapter ?? new UnavailableHostingRuntime();
    }

    public function usesBrokerPreparation(): bool { return $this->adapter instanceof \App\Hosting\BrokerOwnedHostingRuntime; }

    public function capabilities(): RuntimeCapabilities { return $this->adapter->capabilities(); }

    public function assertAvailable(string $operation): void
    {
        if (!$this->capabilities()->supports($operation)) {
            throw new RuntimeException('Custom-site lifecycle changes require a hosting runtime adapter with accepted isolation and operation support.');
        }
    }

    /** Read-only policy check for new offers, never authority for an effect. */
    public function trialPolicyAccepted(): bool
    {
        try {
            $this->assertTrialSupport();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Read-only acceptance/target checks before reserving a trial lifecycle intent.
     * @param array<mixed> $service
     */
    public function preflightTrial(array $service): RuntimeTarget
    {
        $this->assertTrialSupport();
        return $this->preflight($service,'provision');
    }

    private function assertTrialSupport(): void
    {
        $this->assertAvailable('provision');
        if (!$this->adapter instanceof \App\Hosting\TrialEntitledHostingRuntime) {
            throw new RuntimeException('Trial provisioning requires independently accepted trial-aware runtime support.');
        }
        $this->adapter->assertTrialPolicyAccepted();
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed>|null $website
     */
    public function preflight(array $service, string $operation, ?array $website = null): RuntimeTarget
    {
        $this->assertAvailable($operation);
        $target = RuntimeTarget::fromService($service, (string) $this->app->config('paths.sites'), $website ?? ($service['website'] ?? null));
        if ($this->adapter instanceof \App\Hosting\BrokerOwnedHostingRuntime) {
            if (BuilderEnrollmentPolicy::allows($service + ['website'=>$website ?? ($service['website'] ?? null)])) {
                throw new RuntimeException('Held native provisioning cannot adopt a builder-enrolled service.');
            }
            $this->adapter->assertTarget($target);
        }
        return $target;
    }

    /** Authorize the actual worker before either preparation path can mutate state.
     * @param array<mixed> $service
     */
    public function assertCurrentProvisioningPreparation(array $service, RuntimeTarget $target, ?int $jobId, ?ClaimedJobAttempt $attempt): void
    {
        $this->assertCurrentIntent($service, 'provision', $jobId, false, $attempt);
        if ($this->app->config('billing.signup_trials_enabled', false) === true || ($service['billing_status'] ?? null) === 'trialing') {
            $this->assertTrialPolicyForEffect($target, 'provision');
            // Policy verification may race a cancellation. Recheck before any preparation.
            $this->assertStillCurrent($service, 'provision', $jobId, false, false, $attempt);
        }
    }

    /** Reject delayed jobs before lifecycle writes. This is not a concurrent lock.
     * @param array<mixed> $service
     */
    public function assertCurrentIntent(array $service, string $operation, ?int $jobId, bool $currentRead = false, ?ClaimedJobAttempt $attempt = null): void
    {
        $this->checkIntent($service, $operation, $jobId, $currentRead, $attempt, false);
    }

    /** Read-only assessment. A held attempt cannot authorize a worker effect.
     * @param array<mixed> $service
     */
    public function assertRecoveryIntent(array $service, string $operation, int $jobId, bool $currentRead, ClaimedJobAttempt $attempt): void
    {
        $this->checkIntent($service, $operation, $jobId, $currentRead, $attempt, true);
    }

    /** @param array<mixed> $service */
    private function checkIntent(array $service, string $operation, ?int $jobId, bool $currentRead, ?ClaimedJobAttempt $attempt, bool $review): void
    {
        $payload=$this->assertClaimedAttempt($service, $operation, $jobId, $attempt, $currentRead, $review);
        // Keep the paid legacy path unchanged. Queued trials retain their marker
        // so revocation is still checked after trial enablement is turned off.
        if ($this->app->config('billing.signup_trials_enabled',false)===true
            || (is_array($payload)&&array_key_exists('trial_terms_sha256',$payload))
            || in_array($service['billing_status']??null,['trialing','trial_canceled'],true)) {
            (new TrialRuntimeAuthorizer($this->app))->assertCurrent($service,$operation,$jobId,$payload);
        }
        $allowed = match ($operation) {
            'provision' => ['queued', 'provisioning', 'failed', 'active'],
            'suspend' => ['suspending', 'suspended'],
            'reactivate' => ['reactivating', 'active'],
            default => [],
        };
        if ($operation === 'provision' && $this->usesBrokerPreparation()) { $allowed[] = 'runtime_ready'; }
        if ($jobId !== null) {
            // Both supported databases expose JSON_EXTRACT; CHAR normalizes a
            // numeric JSON identifier without relying on driver binding types.
            $query = $this->app->db()->pdo()->prepare(
                "SELECT id, type FROM jobs
                 WHERE type IN ('service.provision', 'service.suspend', 'service.reactivate')
                   AND CAST(JSON_EXTRACT(payload_json, '$.service_id') AS CHAR) = :service_id
                 ORDER BY id DESC LIMIT 1" . ($currentRead && $this->app->db()->pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
            );
            $query->execute(['service_id' => (string) $service['id']]);
            $latest = $query->fetch(\PDO::FETCH_ASSOC);
            $type = $operation === 'provision' ? 'service.provision' : 'service.' . $operation;
            if (!$latest || (int) $latest['id'] !== $jobId || $latest['type'] !== $type) {
                throw new HostingIntentChanged('Hosting runtime job is missing, mismatched or superseded by a newer lifecycle request.');
            }
            // A failed latest attempt may retry, but a failed older intent may not.
            $allowed[] = 'failed';
        }
        if (!in_array((string) ($service['status'] ?? ''), $allowed, true)) {
            throw new HostingIntentChanged('Hosting runtime operation is superseded or conflicts with the current lifecycle state.');
        }
    }

    /** @param array<mixed> $service
     * @return array<mixed>|null
     */
    private function assertClaimedAttempt(array $service, string $operation, ?int $jobId, ?ClaimedJobAttempt $attempt, bool $currentRead, bool $review): ?array
    {
        if ($jobId === null && $attempt === null) { return null; } // Explicit manual reconciliation.
        if ($attempt === null || $attempt->jobId !== $jobId) {
            throw new HostingIntentChanged('Hosting runtime requires the exact claimed job attempt.');
        }
        $pdo = $this->app->db()->pdo();
        $lock = $currentRead && $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        // Lock order matches recovery: service, job, then latest attempt.
        $query = $pdo->prepare('SELECT * FROM jobs WHERE id = :id' . $lock);
        $query->execute(['id' => $jobId]);
        $job = $query->fetch(\PDO::FETCH_ASSOC);
        if (!$job || $job['status'] !== 'running' || (int) $job['attempts'] < 1 || $job['type'] !== 'service.' . $operation) {
            throw new HostingIntentChanged('Hosting runtime claimed attempt is missing, mismatched or superseded.');
        }
        $query = $pdo->prepare('SELECT * FROM job_attempts WHERE job_id = :id ORDER BY id DESC LIMIT 1' . $lock);
        $query->execute(['id' => $jobId]);
        $running = $query->fetch(\PDO::FETCH_ASSOC);
        if ($running === false || $running === [] || (int) $running['id'] !== $attempt->attemptId || ($running['status'] !== 'running' && !($review && $running['status'] === 'held'))
            || (int) $running['attempt_number'] !== (int) $job['attempts']
            || $running['payload_json'] !== $job['payload_json']) {
            throw new HostingIntentChanged('Hosting runtime claimed attempt is missing, mismatched or superseded.');
        }
        $payload = json_decode((string) $running['payload_json'], true);
        $boundService = is_array($payload) ? ($payload['service_id'] ?? null) : null;
        if (!is_array($payload) || (!is_int($boundService) && !(is_string($boundService) && ctype_digit($boundService)))
            || (string) $boundService !== (string) $service['id']) {
            throw new HostingIntentChanged('Hosting runtime claimed attempt service binding is mismatched.');
        }
        LifecycleJobBinding::assertMatches(['payload' => $payload], $service);
        if ($operation === 'reactivate' && array_key_exists('release_suspension_reason_sha256', $payload)) {
            $release = $payload['release_suspension_reason_sha256'];
            if (!is_string($release) || preg_match('/\A[a-f0-9]{64}\z/D', $release) !== 1
                || !hash_equals($release, hash('sha256', (string) ($service['suspension_reason'] ?? '')))) {
                throw new HostingIntentChanged('Hosting reactivation was superseded by a changed suspension binding.');
            }
        }
        return $payload;
    }

    /** Re-read intent after external effects, before publishing their result.
     * @param array<mixed> $original
     */
    public function assertStillCurrent(array $original, string $operation, ?int $jobId, bool $currentRead = false, bool $recordSuperseded = true, ?ClaimedJobAttempt $attempt = null): void
    {
        $query = $this->app->db()->pdo()->prepare('SELECT id, customer_id, status, service_type'
            . ($operation === 'reactivate' ? ', suspension_reason' : '') . ' FROM services WHERE id = :id'
            . ($currentRead && $this->app->db()->pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $query->execute(['id' => (int) $original['id']]);
        $current = $query->fetch(\PDO::FETCH_ASSOC);
        try {
            if (!$current || (int) $current['customer_id'] !== (int) $original['customer_id'] || $current['service_type'] !== $original['service_type']) {
                throw new HostingIntentChanged('Hosting runtime tenant binding was superseded or removed.');
            }
            $this->assertCurrentIntent($current, $operation, $jobId, $currentRead, $attempt);
        } catch (HostingIntentChanged $changed) {
            if ($recordSuperseded) { $this->recordSuperseded($original, $operation, $jobId); }
            throw $changed;
        }
    }

    /**
     * Atomically validate intent and publish database status/events/queued notices.
     * The callback must not perform runtime, filesystem, mail delivery or host I/O.
     * @param array<mixed> $original
     * @param callable(): void $write
     */
    public function publishResult(array $original, string $operation, ?int $jobId, callable $write, ?ClaimedJobAttempt $attempt = null): void
    {
        try {
            ServiceLifecycleTransaction::run($this->app->db()->pdo(), (int) $original['id'], function(array $locked) use($original, $operation, $jobId, $write, $attempt): void {
                $this->assertStillCurrent($original, $operation, $jobId, true, false, $attempt);
                $write();
            });
        } catch (HostingIntentChanged $changed) {
            // Keep the diagnostic outside the rolled-back publication transaction.
            $this->recordSuperseded($original, $operation, $jobId);
            throw $changed;
        }
    }

    /**
     * Publish a custom hosting parent's child result with parent-before-child locks.
     * Callbacks are database-only; external mail effects must precede this boundary.
     * @param array<mixed> $parent
     * @param array<mixed> $child
     * @param callable(): void $write
     */
    public function publishChildResult(array $parent, string $operation, ?int $jobId, array $child, callable $write, ?ClaimedJobAttempt $attempt = null): bool
    {
        if (($parent['service_type'] ?? null) !== 'website_hosting'
            || !in_array($operation, ['suspend', 'reactivate'], true) || (int) $child['id'] === (int) $parent['id']) {
            throw new HostingIntentChanged('Invalid hosting child lifecycle operation.');
        }
        $published = false;
        $this->publishResult($parent, $operation, $jobId, function() use($parent, $operation, $child, $write, &$published): void {
            ServiceLifecycleTransaction::run($this->app->db()->pdo(), (int) $child['id'], function(array $current) use($parent, $operation, $child, $write, &$published): void {
                if ((int) ($current['customer_id'] ?? 0) !== (int) $parent['customer_id']
                    || (int) ($child['customer_id'] ?? 0) !== (int) $parent['customer_id']
                    || ($current['service_type'] ?? null) !== 'email_service'
                    || ($child['service_type'] ?? null) !== 'email_service'
                    || (int) ($current['parent_service_id'] ?? 0) !== (int) $parent['id']
                    || (int) ($child['parent_service_id'] ?? 0) !== (int) $parent['id']) {
                    throw new HostingIntentChanged('Hosting child tenant binding was superseded.');
                }
                if ($current['status'] !== $child['status']
                    || (int) ($current['parent_hold_service_id'] ?? 0) !== (int) ($child['parent_hold_service_id'] ?? 0)) {
                    throw new HostingIntentChanged('Hosting child lifecycle state changed during reconciliation.');
                }
                $eligible = $operation === 'suspend'
                    ? ($current['status'] === 'active' && empty($current['parent_hold_service_id']))
                        || ($current['status'] === 'suspended' && (int) ($current['parent_hold_service_id'] ?? 0) === (int) $parent['id'])
                    : $current['status'] === 'suspended' && (int) ($current['parent_hold_service_id'] ?? 0) === (int) $parent['id'];
                if (!$eligible) { return; }
                $write();
                $published = true;
            }, true);
        }, $attempt);
        return $published;
    }

    /** @param array<mixed> $original */
    private function recordSuperseded(array $original, string $operation, ?int $jobId): void
    {
        $this->app->audit()->log(null, 'hosting.runtime_superseded', 'service', (int) $original['id'], [
            'operation' => $operation, 'job_id' => $jobId,
        ]);
    }

    public function reconcile(RuntimeTarget $target, string $operation, ?int $jobId, ?ClaimedJobAttempt $attempt = null): void
    {
        $this->assertAvailable($operation);
        // Recheck filesystem boundaries immediately before a backend is invoked.
        RuntimeTarget::fromService(
            ['id' => $target->serviceId, 'customer_id' => $target->customerId, 'service_type' => 'website_hosting'],
            (string) $this->app->config('paths.sites'),
            ['service_id' => $target->serviceId, 'site_path' => $target->publicPath]
        );
        $queued = $jobId !== null || $attempt !== null;
        $original = ['id' => $target->serviceId, 'customer_id' => $target->customerId, 'service_type' => 'website_hosting'];
        if (!$queued && ($this->app->config('billing.signup_trials_enabled',false)===true
            || $this->adapter instanceof \App\Hosting\TrialEntitledHostingRuntime)) {
            (new TrialRuntimeAuthorizer($this->app))->assertCurrent($original,$operation,null,null);
        }
        if ($queued) { $this->assertStillCurrent($original, $operation, $jobId, false, true, $attempt); }
        if ($queued && ($this->app->config('billing.signup_trials_enabled',false)===true
            || $this->adapter instanceof \App\Hosting\TrialEntitledHostingRuntime)) {
            $this->assertTrialPolicyForEffect($target,$operation);
            // A read-only acceptance verifier may race a cancellation. Recheck
            // the primary grant after it returns, before invoking any backend.
            $this->assertStillCurrent($original,$operation,$jobId,false,true,$attempt);
        }
        $state = $operation === 'suspend' ? 'suspended' : ($operation === 'provision' && $this->usesBrokerPreparation() ? 'runtime_ready' : 'active');
        $operationId = 'hosting:' . $target->serviceId . ':' . $operation . ':' . ($jobId === null ? 'manual' : 'job-' . $jobId);
        $publish = function(callable $write) use($queued, $original, $operation, $jobId, $attempt): void {
            if ($queued) { $this->publishResult($original, $operation, $jobId, $write, $attempt); }
            else { $write(); }
        };
        $context = ['operation' => $operation, 'job_id' => $jobId, 'attempt_id' => $attempt?->attemptId, 'target' => $target->fingerprint()];
        $this->app->audit()->log(null, 'hosting.runtime_requested', 'service', $target->serviceId, $context);
        try {
            $receipt = $this->adapter->reconcile($target, $state, $operationId, $attempt);
            if (!$receipt->isolated || $receipt->state !== $state || $receipt->operationId !== $operationId || !hash_equals($target->fingerprint(), $receipt->targetFingerprint)) {
                throw new RuntimeException('Hosting runtime did not confirm the requested tenant state.');
            }
        } catch (\Throwable $throwable) {
            if ($queued) { $this->assertStillCurrent($original, $operation, $jobId, false, true, $attempt); }
            $publish(function() use($target, $context): void {
                $this->app->audit()->log(null, 'hosting.runtime_failed', 'service', $target->serviceId, $context);
            });
            // Provider output may contain secrets. Existing lifecycle handlers
            // forward this message to customer notices and job logs.
            throw new RuntimeException('Hosting runtime was not confirmed. An operator must inspect runtime state before retrying.');
        }
        if ($queued) { $this->assertStillCurrent($original, $operation, $jobId, false, true, $attempt); }
        $publish(function() use($target, $context, $state): void {
            $this->app->audit()->log(null, 'hosting.runtime_confirmed', 'service', $target->serviceId, $context + ['state' => $state]);
        });
    }

    private function assertTrialPolicyForEffect(RuntimeTarget $target,string $operation): void
    {
        if ($operation==='suspend') { return; }
        $query=$this->app->db()->pdo()->prepare('SELECT customer_id,billing_status FROM services WHERE id=?');
        $query->execute([$target->serviceId]);$service=$query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($service)||(int)$service['customer_id']!==$target->customerId) {
            throw new HostingIntentChanged('Trial runtime tenant changed before the effect.');
        }
        if ($service['billing_status']==='trialing') {
            $this->assertAvailable($operation);
            if (!$this->adapter instanceof \App\Hosting\TrialEntitledHostingRuntime) {
                throw new RuntimeException('Trial-aware runtime policy is unavailable.');
            }
            $this->adapter->assertTrialPolicyAccepted();
        }
    }
}
