<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class ProvisioningService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<mixed> $job
     * @psalm-api Worker dispatch entry point.
     */
    public function handle(array $job): void
    {
        $payload = $job['payload'] ?? [];
        $jobId = isset($job['id']) ? (int) $job['id'] : null;
        if ($jobId !== null && $jobId < 1) {
            $jobId = null;
        }
        $serviceId = (int) ($payload['service_id'] ?? 0);

        if ($serviceId < 1) {
            throw new RuntimeException('Provisioning job is missing a valid service_id.');
        }

        $service = $this->fetchService($serviceId);
        LifecycleJobBinding::assertMatches($job, $service);

        $expectedCustomerId = isset($payload['expected_customer_id']) ? (int) $payload['expected_customer_id'] : null;
        match ($service['service_type']) {
            'website_hosting' => $this->provisionWebsiteService($serviceId, $jobId, $expectedCustomerId, \App\Hosting\ClaimedJobAttempt::fromJob($job)),
            'email_service' => $this->provisionEmailService($serviceId, $jobId, $expectedCustomerId),
            default => $this->provisionGenericService($serviceId, $jobId, $expectedCustomerId ?? (int) $service['customer_id']),
        };
    }

    public function provisionWebsiteService(int $serviceId, ?int $jobId = null, ?int $expectedCustomerId = null, ?\App\Hosting\ClaimedJobAttempt $attempt = null): void
    {
        $pdo = $this->app->db()->pdo();
        $service = $this->fetchService($serviceId);
        if ($expectedCustomerId !== null) { LifecycleJobBinding::assertMatches(['payload' => ['expected_customer_id' => $expectedCustomerId]], $service); }

        // Runtime/path rejection must not mutate an existing service or its files.
        $existing = $pdo->prepare('SELECT * FROM websites WHERE service_id = :service_id LIMIT 1');
        $existing->execute(['service_id' => $serviceId]);
        $target = $this->app->hostingRuntime()->preflight($service, 'provision', $existing->fetch(PDO::FETCH_ASSOC) ?: null);
        $this->app->hostingRuntime()->assertCurrentProvisioningPreparation($service, $target, $jobId, $attempt);
        if ($this->app->hostingRuntime()->usesBrokerPreparation()) {
            $this->provisionBrokerOwned($service, $target, $jobId, $attempt);
            return;
        }
        $newWorkspace = ($service['billing_status'] ?? null) === 'paid'
            && BuilderWorkspaceOrder::awaitingSetup($pdo, $serviceId);
        if ($newWorkspace && ($attempt === null || $jobId === null || $expectedCustomerId === null)) {
            throw new \App\Hosting\HostingIntentChanged('Builder setup requires the exact claimed customer job.');
        }
        $configuredRoot = $this->app->config('paths.sites');
        if (!is_string($configuredRoot) || $configuredRoot === '' || $serviceId < 1 || $target->serviceId !== $serviceId) {
            throw new RuntimeException('Website directory creation requires configured root and matching service identity.');
        }
        $sitesRoot = rtrim($configuredRoot, '/') ?: '/';
        $serviceDirectory = sprintf('service-%d', $serviceId);
        $siteRoot = rtrim($sitesRoot, '/') . '/' . $serviceDirectory;
        $publicPath = $siteRoot . '/public';
        $dataPath = $siteRoot . '/data';
        if ($target->publicPath !== $publicPath || $target->dataPath !== $dataPath) {
            throw new RuntimeException('Website directories do not match the preflight destination.');
        }

        $guard = function() use($service, $jobId, $attempt): void {
            $this->app->hostingRuntime()->assertStillCurrent($service, 'provision', $jobId, false, true, $attempt);
        };
        $publish = function(callable $write) use($service, $jobId, $attempt): void {
            $this->app->hostingRuntime()->publishResult($service, 'provision', $jobId, $write, $attempt);
        };
        $websiteId = 0;

        try {
            $this->assertSiteDirectories($siteRoot, $publicPath, $dataPath);
            $sitesIdentity = $this->provisioningDirectoryIdentity($sitesRoot);
            $siteIdentity = null;

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_provisioning',
                'Marking service as provisioning.',
                'Service status set to provisioning.',
                function () use ($serviceId, $service, $jobId, $attempt): void {
                    $this->app->hostingRuntime()->publishResult($service, 'provision', $jobId, function() use($serviceId): void {
                        $this->app->serviceLifecycle()->markProvisioning($serviceId);
                    }, $attempt);
                },
                $guard,
                $publish
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'filesystem.ensure_site_structure',
                'Creating website root directories.',
                'Website root directories are ready.',
                function () use ($sitesRoot, $sitesIdentity, $serviceDirectory, $siteRoot, &$siteIdentity): void {
                    $siteIdentity = $this->ensureProvisioningChild($sitesRoot, $sitesIdentity, $serviceDirectory);
                    $this->ensureProvisioningChild($siteRoot, $siteIdentity, 'public');
                    $this->ensureProvisioningChild($siteRoot, $siteIdentity, 'data');
                    if ($this->provisioningDirectoryIdentity($sitesRoot) !== $sitesIdentity) {
                        throw new RuntimeException('The websites root changed while creating the site directories.');
                    }
                },
                $guard,
                $publish
            );

            // A paid Builder workspace is born in the final acceptance
            // transaction. A failed runtime leaves no half-owned website to adopt.
            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'website.ensure_baseline_content',
                $newWorkspace ? 'Checking the new Builder destination.' : 'Creating website metadata without enrolling the builder.',
                $newWorkspace ? 'The new destination is empty.' : 'Website metadata is ready; existing content and builder ownership are preserved.',
                function () use ($pdo, $serviceId, $service, $publicPath, &$websiteId, $publish, $newWorkspace): void {
                    if ($newWorkspace) {
                        (new BuilderEnrollmentService($this->app))->assertNewDestination($serviceId, $publicPath);
                        $publish(static function () use ($pdo, $serviceId): void {
                            BuilderWorkspaceOrder::assertUnused($pdo, $serviceId);
                        });
                        return;
                    }
                    $publish(function () use ($pdo, $serviceId, $service, $publicPath, &$websiteId): void {
                        $websiteStatement = $pdo->prepare('SELECT id FROM websites WHERE service_id = ? LIMIT 1');
                        $websiteStatement->execute([$serviceId]);
                        $websiteId = (int) $websiteStatement->fetchColumn();
                        if ($websiteId === 0) {
                            $websiteId = $this->createWebsite($pdo, $service, $publicPath);
                        }
                    });
                },
                $guard,
                $publish
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'filesystem.ensure_backup_directory',
                'Creating backup target directory.',
                'Backup target directory is ready.',
                function () use ($sitesRoot, $sitesIdentity, $siteRoot, &$siteIdentity): void {
                    if ($siteIdentity === null || $this->provisioningDirectoryIdentity($sitesRoot) !== $sitesIdentity) {
                        throw new RuntimeException('The websites root changed before creating the backup directory.');
                    }
                    $this->ensureProvisioningChild($siteRoot, $siteIdentity, 'backups');
                },
                $guard,
                $publish
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'runtime.ensure_active',
                'Reconciling isolated hosting runtime.',
                'Hosting runtime confirmed active for this service.',
                function () use ($target, $jobId, $attempt): void {
                    $this->app->hostingRuntime()->reconcile($target, 'provision', $jobId, $attempt);
                },
                $guard,
                $publish
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_active',
                'Marking service as active.',
                'Service status set to active.',
                function () use ($newWorkspace, $serviceId, $publicPath): void {
                    if ($newWorkspace) {
                        // Recheck after the external runtime call, outside the SQL lock.
                        (new BuilderEnrollmentService($this->app))->assertNewDestination($serviceId, $publicPath);
                    }
                },
                $guard,
                $publish,
                function () use ($pdo, $service, $serviceId, $jobId, $publicPath, $websiteId, $newWorkspace): void {
                    if (($service['billing_status'] ?? null) === 'paid'
                        && $newWorkspace !== BuilderWorkspaceOrder::awaitingSetup($pdo, $serviceId)) {
                        throw new RuntimeException('Builder setup changed during provisioning.');
                    }
                    $this->app->serviceLifecycle()->markActive($serviceId);
                    if ($newWorkspace) {
                        BuilderWorkspaceOrder::assertUnused($pdo, $serviceId);
                        $websiteId = $this->createWebsite($pdo, $service, $publicPath, true);
                        (new RawHostingAvailabilityBilling())->startBuilder($pdo, $serviceId, (int) $service['customer_id'], $websiteId);
                        $this->app->audit()->log(null, 'builder.website_enrolled', 'website', $websiteId, [
                            'service_id' => $serviceId, 'builder_enrolled' => 1, 'job_id' => $jobId,
                        ]);
                    }
                    $this->app->audit()->log(null, 'provisioning.completed', 'service', $serviceId, [
                        'website_id' => $websiteId, 'path' => $publicPath, 'job_id' => $jobId,
                    ]);
                }
            );
        } catch (\Throwable $throwable) {
            // A late failure belongs to this attempt, never to a newer request.
            $this->app->hostingRuntime()->publishResult($service, 'provision', $jobId, function() use($serviceId, $jobId): void {
                $this->app->serviceLifecycle()->markFailed($serviceId, 'Website setup could not be completed.');
                $this->app->audit()->log(null, 'provisioning.failed', 'service', $serviceId, [
                    'reason' => 'website_setup_unconfirmed', 'job_id' => $jobId,
                ]);
            }, $attempt);

            throw $throwable;
        }
    }

    /** @param array<mixed> $service */
    private function createWebsite(PDO $pdo, array $service, string $publicPath, bool $enroll = false): int
    {
        $insert = $pdo->prepare(
            'INSERT INTO websites (service_id, name, site_path, publish_status, theme_json, published_at, created_at, updated_at'
            . ($enroll ? ', builder_enrolled' : '') . ')
             VALUES (:service_id, :name, :site_path, :publish_status, :theme_json, NULL, NOW(), NOW()'
            . ($enroll ? ', 1' : '') . ')'
        );
        $insert->execute([
            'service_id' => $service['id'], 'name' => (string) $service['customer_name'] . ' Website',
            'site_path' => $publicPath, 'publish_status' => 'draft',
            'theme_json' => json_encode(['accent' => '#0d6efd'], JSON_THROW_ON_ERROR),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** Broker owns every tenant directory; SQL callbacks contain no runtime/host I/O.
     * @param array<mixed> $service
     */
    private function provisionBrokerOwned(array $service, \App\Hosting\RuntimeTarget $target, ?int $jobId, ?\App\Hosting\ClaimedJobAttempt $attempt): void
    {
        if ($jobId===null || $attempt===null) { throw new \App\Hosting\HostingIntentChanged('Held provisioning requires the exact claimed attempt.'); }
        $serviceId=$target->serviceId;
        $publish=function(callable $write) use($service,$jobId,$attempt): void {
            $this->app->hostingRuntime()->publishResult($service,'provision',$jobId,$write,$attempt);
        };
        try {
            $publish(function() use($serviceId): void { $this->app->serviceLifecycle()->markProvisioning($serviceId); });
            $guard=function() use($service,$jobId,$attempt): void { $this->app->hostingRuntime()->assertStillCurrent($service,'provision',$jobId,false,true,$attempt); };
            $this->runProvisioningStep($serviceId,$jobId,'native.runtime_ready_held','Preparing broker-owned isolated runtime.',
                'Runtime observed ready; public delivery remains held.',
                function() use($target,$jobId,$attempt): void { $this->app->hostingRuntime()->reconcile($target,'provision',$jobId,$attempt); },$guard,$publish);
            $publish(function() use($service,$target,$serviceId): void {
                $pdo=$this->app->db()->pdo();
                $q=$pdo->prepare('SELECT site_path FROM websites WHERE service_id=:service');$q->execute(['service'=>$serviceId]);$path=$q->fetchColumn();
                if ($path!==false && $path!==$target->publicPath) { throw new RuntimeException('Held provisioning website binding changed.'); }
                if ($path===false) {
                    $q=$pdo->prepare('INSERT INTO websites(service_id,name,site_path,publish_status,theme_json,published_at,created_at,updated_at) VALUES(:service,:name,:path,:status,:theme,NULL,NOW(),NOW())');
                    $q->execute(['service'=>$serviceId,'name'=>$service['customer_name'].' Website','path'=>$target->publicPath,'status'=>'draft','theme'=>'{}']);
                }
                $this->app->serviceLifecycle()->markRuntimeReady($serviceId);
                $this->app->audit()->log(null,'provisioning.runtime_ready_held','service',$serviceId,['public_delivery'=>'held']);
            });
        } catch (\Throwable $error) {
            // Supersession must never publish old failure over a later hold/owner.
            $publish(function() use($serviceId): void { $this->app->serviceLifecycle()->markFailed($serviceId,'Held runtime not confirmed; operator reconciliation may be required.'); });
            throw $error;
        }
    }

    public function provisionEmailService(int $serviceId, ?int $jobId = null, ?int $expectedCustomerId = null): void
    {
        $service = $this->fetchService($serviceId);
        if ($expectedCustomerId !== null) {
            LifecycleJobBinding::assertMatches(['payload' => ['expected_customer_id' => $expectedCustomerId]], $service);
        }
        $customerId = (int) $service['customer_id'];
        $mailRoot = rtrim((string) $this->app->config('paths.mail'), '/\\') . '/service-' . $serviceId;
        $domainRoot = $mailRoot . '/domains';

        $started = $this->publishEmailProvisioning($serviceId, $customerId, ['queued', 'provisioning', 'failed'],
            function (array $current) use ($serviceId, $jobId): void {
                if (($current['status'] ?? null) === 'provisioning') { return; }
                $this->runProvisioningStep($serviceId, $jobId, 'lifecycle.mark_provisioning',
                    'Marking service as provisioning.', 'Service status set to provisioning.',
                    function () use ($serviceId): void { $this->app->serviceLifecycle()->markProvisioning($serviceId); });
            });
        if (!$started) { return; }

        try {
            // Storage work is intentionally not done under a database lock.
            $this->runProvisioningStep($serviceId, $jobId, 'filesystem.ensure_mail_storage',
                'Creating email service directories.', 'Email service directories are ready.',
                static function () use ($domainRoot): void {
                    if (!is_dir($domainRoot) && !mkdir($domainRoot, 0775, true) && !is_dir($domainRoot)) {
                        throw new RuntimeException('Failed to create mail service directory.');
                    }
                });

            $this->publishEmailProvisioning($serviceId, $customerId, ['provisioning'],
                function () use ($serviceId, $jobId, $domainRoot): void {
                    $this->runProvisioningStep($serviceId, $jobId, 'events.record_email_service_provisioned',
                        'Recording email provisioning event.', 'Email provisioning event recorded.',
                        function () use ($serviceId): void {
                            $event = $this->app->db()->pdo()->prepare(
                                'INSERT INTO service_events (service_id, event_type, message, created_at)
                                 VALUES (:service_id, :event_type, :message, NOW())'
                            );
                            $event->execute(['service_id' => $serviceId, 'event_type' => 'email_service_provisioned',
                                'message' => 'Email service storage is ready for mailbox provisioning.']);
                        });
                    $this->runProvisioningStep($serviceId, $jobId, 'lifecycle.mark_active',
                        'Marking service as active.', 'Service status set to active.',
                        function () use ($serviceId): void { $this->app->serviceLifecycle()->markActive($serviceId); });
                    $this->app->audit()->log(null, 'provisioning.email_service_completed', 'service', $serviceId, [
                        'path' => $domainRoot, 'job_id' => $jobId,
                    ]);
                });
        } catch (\Throwable $throwable) {
            $this->publishEmailProvisioning($serviceId, $customerId, ['provisioning'],
                function () use ($serviceId, $jobId): void {
                    $this->app->serviceLifecycle()->markFailed($serviceId, 'Email service setup could not be completed.');
                    $this->app->audit()->log(null, 'provisioning.email_service_failed', 'service', $serviceId, [
                        'reason' => 'email_setup_unconfirmed', 'job_id' => $jobId,
                    ]);
                });
            throw $throwable;
        }
    }

    /**
     * @param list<string> $states
     * @param callable(array<mixed>):void $write
     */
    private function publishEmailProvisioning(int $serviceId, int $customerId, array $states, callable $write): bool
    {
        return ServiceLifecycleTransaction::run($this->app->db()->pdo(), $serviceId,
            static function (array $locked) use ($customerId, $states, $write): bool {
                if ((int) $locked['customer_id'] !== $customerId || ($locked['service_type'] ?? null) !== 'email_service'
                    || !in_array($locked['status'] ?? null, $states, true)
                    || !in_array($locked['billing_status'] ?? null, ['paid', 'current'], true)
                    || !empty($locked['parent_hold_service_id'])
                    || !in_array($locked['suspension_reason'] ?? null, [null, ''], true)) {
                    return false;
                }
                $write($locked);
                return true;
            });
    }

    public function provisionGenericService(int $serviceId, ?int $jobId = null, ?int $expectedCustomerId = null): void
    {
        $service = $this->fetchService($serviceId);
        if ($expectedCustomerId !== null) { LifecycleJobBinding::assertMatches(['payload' => ['expected_customer_id' => $expectedCustomerId]], $service); }

        $this->publishGenericProvisioning($serviceId, $jobId, $service);
    }

    /**
     * @param callable(): void $step
     * @param (callable(): void)|null $guard
     * @param (callable(callable(): void): void)|null $publish
     * @param (callable(): void)|null $finish Database-only changes committed with the step receipt.
     */
    private function runProvisioningStep(
        int $serviceId,
        ?int $jobId,
        string $stepKey,
        string $startMessage,
        string $successMessage,
        callable $step,
        ?callable $guard = null,
        ?callable $publish = null,
        ?callable $finish = null
    ): void {
        if ($guard !== null) { $guard(); }
        $stepId = 0;
        $start = function() use($serviceId, $jobId, $stepKey, $startMessage, &$stepId): void {
            $stepId = $this->app->provisioningSteps()->start($serviceId, $jobId, $stepKey, $startMessage);
        };
        if ($publish !== null) { $publish($start); } else { $start(); }

        try {
            if ($guard !== null) { $guard(); }
            $step();
            if ($guard !== null) { $guard(); }
            $complete = function() use($stepId, $successMessage, $finish): void {
                if ($finish !== null) { $finish(); }
                $this->app->provisioningSteps()->complete($stepId, $successMessage);
            };
            if ($publish !== null) { $publish($complete); } else { $complete(); }
        } catch (\Throwable $throwable) {
            if ($guard !== null) { $guard(); }
            $fail = function() use($stepId): void {
                $this->app->provisioningSteps()->fail($stepId, 'The provisioning step could not be confirmed. Review the job before retrying.');
            };
            if ($publish !== null) { $publish($fail); } else { $fail(); }
            throw $throwable;
        }
    }

    /** @param array<mixed> $selected */
    private function publishGenericProvisioning(int $serviceId, ?int $jobId, array $selected): void
    {
        $customerId = (int) ($selected['customer_id'] ?? 0);
        $type = $selected['service_type'] ?? null;
        if ($customerId < 1 || !is_string($type) || trim($type) === ''
            || in_array($type, ['website_hosting', 'email_service'], true)) {
            return;
        }

        // Generic provisioning is database-only: state, events, outbox and
        // success audit can commit together under the exact service row lock.
        // A failed write rolls back so the queue can retry without false readiness.
        ServiceLifecycleTransaction::run($this->app->db()->pdo(), $serviceId,
            function (array $locked) use ($serviceId, $jobId, $customerId, $type): void {
                if ((int) ($locked['customer_id'] ?? 0) !== $customerId || ($locked['service_type'] ?? null) !== $type
                    || !in_array($locked['status'] ?? null, ['queued', 'provisioning', 'failed'], true)
                    || !in_array($locked['billing_status'] ?? null, ['paid', 'current'], true)
                    || !empty($locked['parent_hold_service_id'])
                    || !in_array($locked['suspension_reason'] ?? null, [null, ''], true)) {
                    return;
                }

                if ($locked['status'] !== 'provisioning') {
                    $this->runProvisioningStep($serviceId, $jobId, 'lifecycle.mark_provisioning',
                        'Marking service as provisioning.', 'Service status set to provisioning.',
                        function () use ($serviceId): void { $this->app->serviceLifecycle()->markProvisioning($serviceId); });
                }

                $this->runProvisioningStep($serviceId, $jobId, 'lifecycle.mark_active',
                    'Marking service as active.', 'Service status set to active.',
                    function () use ($serviceId): void { $this->app->serviceLifecycle()->markActive($serviceId); });
                $this->app->audit()->log(null, 'provisioning.generic_completed', 'service', $serviceId, [
                    'job_id' => $jobId,
                ]);
            });
    }

    /** @return array{int,int} */
    private function provisioningDirectoryIdentity(string $path): array
    {
        clearstatcache(true);
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0040000 || realpath($path) !== $path) {
            throw new RuntimeException('Website directory must be a canonical real directory.');
        }
        return [$stat['dev'], $stat['ino']];
    }

    /**
     * The configured root stays under the operator's control. Do not recursively
     * create through ancestor names; require the same parent at both boundaries.
     *
     * @param array{int,int} $parentIdentity
     * @return array{int,int}
     */
    private function ensureProvisioningChild(string $parent, array $parentIdentity, string $name): array
    {
        if ($this->provisioningDirectoryIdentity($parent) !== $parentIdentity) {
            throw new RuntimeException('The parent website directory changed before provisioning.');
        }
        $child = rtrim($parent, '/') . '/' . $name;
        clearstatcache(true, $child);
        if (@lstat($child) === false) {
            // Another provisioning worker can create the same directory first.
            // The fresh identity check below validates the result either way.
            @mkdir($child, 0775);
        }
        $identity = $this->provisioningDirectoryIdentity($child);
        if ($this->provisioningDirectoryIdentity($parent) !== $parentIdentity) {
            throw new RuntimeException('The parent website directory changed during provisioning.');
        }
        return $identity;
    }

    private function assertSiteDirectories(string $siteRoot, string $publicPath, string $dataPath): void
    {
        // Reject pre-existing links. Directory ownership must prevent concurrent replacement.
        foreach ([$siteRoot, $publicPath, $dataPath, $siteRoot . '/backups'] as $path) {
            clearstatcache(true, $path);
            if (is_link($path) || (file_exists($path) && !is_dir($path))) {
                throw new RuntimeException('Website directory must be a real directory, not a link or file.');
            }
        }
    }

    /**
     * @return array<mixed>
     */
    private function fetchService(int $serviceId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT s.*, c.name AS customer_name, p.name AS product_name, pl.name AS plan_name, pl.builder_enabled
             FROM services s
             INNER JOIN customers c ON c.id = s.customer_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE s.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $serviceId]);
        $service = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$service) {
            throw new RuntimeException('Service not found for provisioning.');
        }

        return $service;
    }
}
