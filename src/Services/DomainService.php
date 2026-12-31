<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

class DomainService
{
    public function __construct(private readonly Application $app, private readonly ?RegistrarService $registrarService = null)
    {
    }

    public function attachPrimaryDomain(int $customerId, int $serviceId, string $domainName, ?int $actorUserId): int
    {
        $domainName = $this->domainPolicy()->assertValidDomain($domainName);

        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $mysql = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql';
            if ($mysql) {
                // Serialize attachments for this customer. The admission
                // triggers read all services, so don't take an exclusive
                // service row lock before one of those triggers runs.
                $customer = $pdo->prepare('SELECT id FROM customers WHERE id=:id FOR UPDATE');
                $customer->execute(['id'=>$customerId]);
                if ($customer->fetchColumn() === false) {
                    throw new RuntimeException('Service not found.');
                }
            }
            // Keep the owned service binding stable throughout this change.
            $owner = $pdo->prepare('SELECT service_type, plan_id FROM services
                WHERE id = :service_id AND customer_id = :customer_id' . ($mysql ? ' LOCK IN SHARE MODE' : ''));
            $owner->execute(['service_id'=>$serviceId, 'customer_id'=>$customerId]);
            $service = $owner->fetch(\PDO::FETCH_ASSOC);
            if ($service === false) {
                throw new RuntimeException('Service not found.');
            }
            if ($service['service_type'] !== 'website_hosting') {
                throw new RuntimeException('Primary domains can only be attached to website hosting services.');
            }
            $plan = $pdo->prepare("SELECT pl.email_accounts, EXISTS (
                SELECT 1 FROM services mail WHERE mail.parent_service_id=:service_id
                  AND mail.customer_id=:customer_id AND mail.service_type='email_service'
                ) AS linked_mail FROM plans pl WHERE pl.id=:plan_id");
            $plan->execute(['plan_id'=>(int) $service['plan_id'], 'service_id'=>$serviceId, 'customer_id'=>$customerId]);
            $planRow = $plan->fetch(\PDO::FETCH_ASSOC);
            if ($planRow === false) {
                throw new RuntimeException('Website hosting plan not found.');
            }

            $existing = $pdo->prepare(
                'SELECT id FROM domains WHERE domain_name = :domain_name LIMIT 1'
            );
            $existing->execute(['domain_name' => $domainName]);

            if ($existing->fetchColumn()) {
                throw new RuntimeException('That domain is already attached in this system.');
            }

            $scope = ['service_id'=>$serviceId, 'customer_id'=>$customerId];
            $primaries = $pdo->prepare('SELECT id FROM domains
                WHERE service_id = :service_id AND customer_id = :customer_id AND is_primary = 1 ORDER BY id');
            $primaries->execute($scope);
            $updateExisting = $pdo->prepare(
                'UPDATE domains SET is_primary = 0, updated_at = NOW()
                 WHERE id = :id AND service_id = :service_id AND customer_id = :customer_id AND is_primary = 1'
            );
            // Touch only the exact prior primary rows for this customer.
            foreach ($primaries->fetchAll(\PDO::FETCH_COLUMN) as $prior) {
                $updateExisting->execute($scope + ['id'=>(int) $prior]);
            }

            $insert = $pdo->prepare(
                'INSERT INTO domains
                    (customer_id, service_id, domain_name, is_primary, status, dns_target, created_at, updated_at)
                 VALUES
                    (:customer_id, :service_id, :domain_name, 1, :status, :dns_target, NOW(), NOW())'
            );
            $insert->execute([
                'customer_id' => $customerId,
                'service_id' => $serviceId,
                'domain_name' => $domainName,
                'status' => 'pending_dns',
                'dns_target' => $this->defaultDnsTarget(),
            ]);

            $domainId = (int) $pdo->lastInsertId();
            if ($domainId < 1) {
                throw new RuntimeException('The new domain reference could not be confirmed.');
            }

            $this->app->dns()->provisionZoneForDomain(
                $customerId,
                $serviceId,
                $domainId,
                $domainName,
                $this->defaultDnsTarget()
            );

            if ((int) $planRow['linked_mail'] === 1 || (int) $planRow['email_accounts'] > 0) {
                $this->app->dns()->provisionMailRecordsForDomain(
                    $customerId,
                    $serviceId,
                    $domainId,
                    $domainName
                );
            }

            // Managed DNS queues publication inside this same transaction. Give
            // that job the earlier claim order, then save the first delegation
            // check for the exact new domain. Claim order is not proof that
            // publication succeeded or that the public zone serves these records.
            try {
                $job = $this->app->queue()->dispatch('domain.verify_delegation',
                    ['domain_id'=>$domainId, 'service_id'=>$serviceId], $actorUserId);
                if ($job < 1) {
                    throw new RuntimeException('Unable to confirm the new DNS job.');
                }
            } catch (RuntimeException $error) {
                throw new RuntimeException('The initial DNS check could not be queued. No domain was attached.', 0, $error);
            }

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'domain_attached',
                'message' => 'Primary domain attached: ' . $domainName,
            ]);

            $this->app->audit()->log($actorUserId, 'domain.attached', 'service', $serviceId, [
                'domain_name' => $domainName,
            ]);

            if (!$pdo->commit()) {
                throw new RuntimeException('The domain change could not be confirmed. Review the saved domains before trying again.');
            }
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $throwable;
        }

        return $domainId;
    }

    /**
     * @return array<mixed>
     */
    public function searchAvailability(int $customerId, int $serviceId, string $domainName): array
    {
        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if ($service === null || $service === []) {
            throw new RuntimeException('Service not found.');
        }

        if (($service['service_type'] ?? null) !== 'website_hosting') {
            throw new RuntimeException('Domain registration is only available on website hosting services.');
        }

        $domainName = $this->domainPolicy()->assertValidDomain($domainName);
        $result = $this->registrar()->search($domainName);

        $existing = $this->findDomainByName($domainName);
        $result['already_attached'] = $existing !== null;
        $result['already_attached_to_service'] = $existing !== null && (int) $existing['service_id'] === (int) $service['id'];

        return $result;
    }

    public function queueRegistration(
        int $customerId,
        int $serviceId,
        string $domainName,
        int $years,
        ?int $actorUserId
    ): int {
        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if ($service === null || $service === []) {
            throw new RuntimeException('Service not found.');
        }

        if (($service['service_type'] ?? null) !== 'website_hosting') {
            throw new RuntimeException('Domain registration is only available on website hosting services.');
        }

        $domainName = $this->domainPolicy()->assertValidDomain($domainName);
        $years = $this->domainPolicy()->normalizeRegistrationYears($years);

        $existing = $this->findDomainByName($domainName);
        if ($existing !== null && $existing !== [] && (int) $existing['service_id'] !== (int) $service['id']) {
            throw new RuntimeException('That domain is already attached in this system.');
        }

        $registrar = $this->registrar();
        $provider = $registrar->provider();
        if ($provider === 'namesilo') {
            (new RegistrarOperationLedger($this->app->db()->pdo()))
                ->requireNoOpenRequest($customerId, $serviceId, $domainName);
        }
        $availability = $registrar->search($domainName);
        if (empty($availability['available'])) {
            throw new RuntimeException('That domain is not available for registration.');
        }

        $payload = ['service_id' => (int) $service['id'], 'domain_name' => $domainName, 'years' => $years,
            'expected_provider' => $provider];
        if ($provider === 'namesilo') {
            $payload['expected_customer_id'] = (int) $service['customer_id'];
        }
        return $this->app->queue()->dispatch('domain.register', $payload, $actorUserId);
    }

    public function queueRenewal(
        int $customerId,
        int $serviceId,
        int $domainId,
        int $years,
        ?int $actorUserId
    ): int {
        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if ($service === null || $service === []) {
            throw new RuntimeException('Service not found.');
        }

        $domain = $this->findDomainForService($serviceId, $domainId);
        if ($domain === null || $domain === []) {
            throw new RuntimeException('Domain not found.');
        }

        if (($domain['registrar_provider'] ?? null) === null || trim((string) $domain['registrar_provider']) === '') {
            throw new RuntimeException('Renewal is only available for domains managed by the integrated registrar.');
        }
        if (!DomainRenewalNotice::hasUsableRenewalRecord($domain)) {
            throw new RuntimeException('Confirm the saved registrar status and expiry before requesting renewal.');
        }

        $years = $this->domainPolicy()->normalizeRegistrationYears($years);

        $provider = $this->registrar()->provider();
        if ((string) $domain['registrar_provider'] !== $provider) {
            throw new RuntimeException('Registrar provider mismatch; renewal was not queued.');
        }
        $payload = ['service_id' => (int) $service['id'], 'domain_id' => $domainId, 'years' => $years,
            'expected_provider' => $provider];
        if ($provider === 'namesilo') {
            (new RegistrarOperationLedger($this->app->db()->pdo()))
                ->requireNoOpenRequest($customerId, $serviceId, (string) $domain['domain_name']);
            $payload += ['expected_customer_id' => (int) $service['customer_id'],
                'expected_domain_name' => (string) $domain['domain_name'], 'expected_expires_at' => (string) ($domain['expires_at'] ?? '')];
        }
        return $this->app->queue()->dispatch('domain.renew', $payload, $actorUserId);
    }

    public function queueSync(
        int $customerId,
        int $serviceId,
        int $domainId,
        ?int $actorUserId
    ): int {
        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if ($service === null || $service === []) {
            throw new RuntimeException('Service not found.');
        }

        $domain = $this->findDomainForService($serviceId, $domainId);
        if ($domain === null || $domain === []) {
            throw new RuntimeException('Domain not found.');
        }

        if (($domain['registrar_provider'] ?? null) === null || trim((string) $domain['registrar_provider']) === '') {
            throw new RuntimeException('Registrar sync is only available for domains managed by the integrated registrar.');
        }

        return $this->app->queue()->dispatch('domain.sync', [
            'service_id' => (int) $service['id'],
            'domain_id' => $domainId,
        ], $actorUserId);
    }

    public function queueRegistrarSyncSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('domain.registrar_sync_sweep', [], $actorUserId);
    }

    public function queueDelegationSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('domain.delegation_sweep', [], $actorUserId);
    }

    /** @psalm-api Customer DNS check entry point registered through the router. */
    public function queueDelegationCheck(int $serviceId, int $domainId, ?int $actorUserId, ?int $expectedCustomerId = null): int
    {
        $id = DomainDelegationReservation::reserve($this->app, $serviceId, $domainId, $actorUserId, $expectedCustomerId);
        if ($id === null) {
            throw new RuntimeException('Domain not found for delegation verification.');
        }
        return $id;
    }

    /**
     * @param array<mixed> $job
     */
    public function handleDelegationSweep(array $job): void
    {
        $statement = $this->app->db()->query(
            "SELECT id, service_id
             FROM domains
             WHERE status = 'pending_dns'
             ORDER BY id ASC"
        );
        $domains = $statement->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($domains as $domain) {
            // A domain removed or moved since the sweep query is simply skipped.
            DomainDelegationReservation::reserve($this->app, (int) $domain['service_id'], (int) $domain['id'], null);
        }
    }

    /**
     * @param array<mixed> $job
     * @psalm-api DNS delegation entry point called by bin/worker.php.
     */
    public function handleDelegationCheck(array $job): void
    {
        $payload = $job['payload'] ?? [];
        if (!is_array($payload)) {
            throw new RuntimeException('Delegation check job is missing a valid service or domain reference.');
        }
        $serviceId = (int) ($payload['service_id'] ?? 0);
        $domainId = (int) ($payload['domain_id'] ?? 0);

        if ($serviceId < 1 || $domainId < 1) {
            throw new RuntimeException('Delegation check job is missing a valid service or domain reference.');
        }

        $pdo = $this->app->db()->pdo();
        $binding = ' FROM domains d JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
                     WHERE d.id = :id AND d.service_id = :service_id LIMIT 1';
        $statement = $pdo->prepare('SELECT d.domain_name, d.customer_id' . $binding);
        $statement->execute([
            'id' => $domainId,
            'service_id' => $serviceId,
        ]);
        $domain = $statement->fetch(\PDO::FETCH_ASSOC);

        if (array_key_exists('expected_customer_id', $payload)) {
            $expectedCustomer = CustomerSupportGrants::id($payload['expected_customer_id']);
            if ($expectedCustomer === null || !is_array($domain) || (int)$domain['customer_id'] !== $expectedCustomer) {
                // A removed or reassigned domain is not this request's authority.
                return;
            }
        }
        if ($domain === false || $domain === []) {
            throw new RuntimeException('Domain not found for delegation verification.');
        }

        $expectedNameservers = $this->expectedNameservers();
        if ($expectedNameservers === []) {
            throw new RuntimeException('Nameserver verification is unavailable until expected nameservers are configured.');
        }
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)
            || $pdo->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION || $pdo->inTransaction()) {
            throw new RuntimeException('Nameserver verification requires a fresh transactional database connection.');
        }

        // Reserve ordering before using the resolver, without changing the saved result.
        // A newer attempt takes the slot even when its result is not yet available.
        $token = bin2hex(random_bytes(16));
        $reservation = $pdo->prepare('UPDATE domains SET delegation_observation_token = :token
            WHERE id = :id AND service_id = :service AND customer_id = :owner AND domain_name = :hostname
            AND EXISTS (SELECT 1 FROM services s WHERE s.id = domains.service_id AND s.customer_id = domains.customer_id)');
        $reservation->execute(['token'=>$token, 'id'=>$domainId, 'service'=>$serviceId,
            'owner'=>(int)$domain['customer_id'], 'hostname'=>(string)$domain['domain_name']]);
        if ($reservation->rowCount() !== 1) {
            return;
        }

        $before = self::delegationEvidence($pdo, $domainId, $serviceId, (int)$domain['customer_id'], (string)$domain['domain_name']);
        if ($before === null) {
            return;
        }
        $observedNameservers = $this->lookupNameservers((string) $domain['domain_name']);
        $policy = new DomainDelegationPolicy();
        $delegated = $policy->matchesExpectedNameservers($observedNameservers, $expectedNameservers);

        // The resolver runs without database locks. Publish only if the exact
        // hostname and owner are still bound to the same service afterwards.
        $pdo->beginTransaction();
        try {
            if ($driver === 'sqlite') {
                // Acquire the SQLite writer slot before reading verification state.
                $lock = $pdo->prepare('UPDATE domains SET id = id WHERE id = :id AND service_id = :service');
                $lock->execute(['id'=>$domainId, 'service'=>$serviceId]);
            }
            $guard = $pdo->prepare('SELECT d.domain_name, d.customer_id, d.status, d.delegation_checked_at, d.delegation_error,
                d.delegation_observation_token' . $binding . ($driver === 'mysql' ? ' FOR UPDATE' : ''));
            $guard->execute(['id' => $domainId, 'service_id' => $serviceId]);
            $current = $guard->fetch(\PDO::FETCH_ASSOC);
            // Keep the evidence fence for an older worker that does not yet reserve tokens.
            if (!is_array($current) || $current['domain_name'] !== $domain['domain_name']
                || (int) $current['customer_id'] !== (int) $domain['customer_id']
                || !is_string($current['delegation_observation_token'] ?? null)
                || !hash_equals($token, $current['delegation_observation_token'])
                || self::delegationEvidence($pdo, $domainId, $serviceId, (int)$current['customer_id'], (string)$current['domain_name']) !== $before) {
                $pdo->commit();
                return;
            }
            if ($delegated) {
                // Use the locked current row, not the stale snapshot from
                // before resolution. Another worker may already have announced it.
                $alreadyConfirmed = in_array($current['status'], ['dns_ready', 'ssl_active', 'active'], true)
                    && \App\Support\SavedTimestamp::parse($current['delegation_checked_at']) !== null
                    && !DomainDelegationPolicy::savedCheckFailed($current['delegation_error']);
                $this->markDelegationReady($serviceId, $domainId, (int) $current['customer_id'], (string) $current['domain_name'],
                    $expectedNameservers, !$alreadyConfirmed);
            } else {
                $this->markDelegationPending($serviceId, $domainId, $expectedNameservers, $observedNameservers);
            }
            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }

    /**
     * @param array<mixed> $job
     */
    public function handleRegistrarSyncSweep(array $job): void
    {
        $statement = $this->app->db()->query(
            "SELECT id, service_id
             FROM domains
             WHERE registrar_provider IS NOT NULL
               AND registrar_provider <> ''
             ORDER BY id ASC"
        );
        $domains = $statement->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($domains as $domain) {
            $domainId = (int) $domain['id'];

            if ($this->hasQueuedDomainOperation($domainId, 'domain.sync')) {
                continue;
            }

            $this->app->queue()->dispatch('domain.sync', [
                'service_id' => (int) $domain['service_id'],
                'domain_id' => $domainId,
            ], null);
        }
    }

    /**
     * @param array<mixed> $job
     */
    public function handleDomainRegistration(array $job): void
    {
        $payload = (array) ($job['payload'] ?? []);
        $registrar = $this->registrar();
        $provider = $registrar->provider();
        $this->assertQueuedRegistrarProvider($payload, $provider);
        $serviceId = (int) ($payload['service_id'] ?? 0);
        $domainName = $this->domainPolicy()->assertValidDomain((string) ($payload['domain_name'] ?? ''));
        $years = $this->domainPolicy()->normalizeRegistrationYears((int) ($payload['years'] ?? 1));

        if ($serviceId < 1) {
            throw new RuntimeException('Domain registration job is missing a service_id.');
        }

        $service = $this->app->services()->forAdmin($serviceId);
        if ($service === null || $service === [] || ($service['service_type'] ?? null) !== 'website_hosting') {
            throw new RuntimeException('Domain registration requires a valid website hosting service.');
        }

        if ($provider === 'namesilo') {
            (new RegistrarOperationLedger($this->app->db()->pdo()))->hold($job);
            throw new RegistrarOperationHeld();
        }

        $existing = $this->findDomainByName($domainName);
        if ($existing !== null && $existing !== [] && (int) $existing['service_id'] !== $serviceId) {
            throw new RuntimeException('That domain is already attached in this system.');
        }
        $existingProvider = $existing['registrar_provider'] ?? null;
        if ($existingProvider !== null && $existingProvider !== '' && $existingProvider !== $provider) {
            throw new RuntimeException('Registrar provider mismatch; registration was not attempted.');
        }

        if (
            $existing !== null && $existing !== []
            && trim((string) ($existing['registrar_domain_id'] ?? '')) !== ''
            && $this->domainPolicy()->normalizeRegistrarStatus((string) ($existing['registrar_status'] ?? '')) === 'active'
        ) {
            return;
        }

        $nameservers = $this->expectedNameservers();
        $domainId = $existing !== null && $existing !== [] ? (int) $existing['id'] : 0;

        try {
            $result = $registrar->purchase($domainName, $years, $nameservers);

            if ($domainId < 1) {
                $domainId = $this->attachPrimaryDomain((int) $service['customer_id'], $serviceId, $domainName, null);
            }

            $this->updateDomainRegistrarState($domainId, [
                'registrar_provider' => (string) ($result['provider'] ?? $provider),
                'registrar_domain_id' => (string) ($result['provider_reference'] ?? ''),
                'registrar_status' => $this->domainPolicy()->normalizeRegistrarStatus((string) ($result['status'] ?? 'active')),
                'registered_at' => (string) ($result['registered_at'] ?? date('Y-m-d H:i:s')),
                'expires_at' => (string) ($result['expires_at'] ?? ''),
                'registrar_auto_renew' => (bool) ($result['auto_renew'] ?? true),
                'registrar_last_error' => null,
            ]);

            $this->recordRegistrarEvent(
                $domainId,
                'purchase',
                'succeeded',
                (string) ($result['provider'] ?? $provider),
                (string) ($result['provider_reference'] ?? ''),
                $result,
                null
            );

            $event = $this->app->db()->pdo()->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'domain_registered',
                'message' => 'Domain registered through integrated registrar: ' . $domainName . '.',
            ]);

            $this->app->notifications()->notifyService(
                $serviceId,
                'domain.registered',
                'Domain registered',
                'Your domain was registered successfully and attached as the primary domain.',
                ['domain_id' => $domainId]
            );

            $this->app->audit()->log(null, 'domain.registered', 'domain', $domainId, [
                'service_id' => $serviceId,
                'domain_name' => $domainName,
                'years' => $years,
            ]);
        } catch (\Throwable $throwable) {
            if ($domainId > 0) {
                $message = 'Domain registration could not be confirmed. Review registrar status before retrying.';
                $this->updateDomainRegistrarState($domainId, [
                    'registrar_status' => 'failed',
                    'registrar_last_error' => $message,
                ]);

                $this->recordRegistrarEvent(
                    $domainId,
                    'purchase',
                    'failed',
                    $provider,
                    null,
                    ['domain_name' => $domainName, 'years' => $years],
                    $message
                );
            }

            throw $throwable;
        }
    }

    /**
     * @param array<mixed> $job
     */
    public function handleDomainRenewal(array $job): void
    {
        $payload = (array) ($job['payload'] ?? []);
        $registrar = $this->registrar();
        $provider = $registrar->provider();
        $this->assertQueuedRegistrarProvider($payload, $provider);
        $serviceId = (int) ($payload['service_id'] ?? 0);
        $domainId = (int) ($payload['domain_id'] ?? 0);
        $years = $this->domainPolicy()->normalizeRegistrationYears((int) ($payload['years'] ?? 1));

        if ($serviceId < 1 || $domainId < 1) {
            throw new RuntimeException('Domain renewal job is missing a valid service or domain reference.');
        }

        $domain = $this->findDomainForService($serviceId, $domainId);
        if ($domain === null || $domain === []) {
            throw new RuntimeException('Domain not found for renewal.');
        }

        if (($domain['registrar_provider'] ?? null) === null || trim((string) $domain['registrar_provider']) === '') {
            throw new RuntimeException('Domain renewal is only available for registrar-managed domains.');
        }

        if ((string) $domain['registrar_provider'] !== $provider) {
            throw new RuntimeException('Registrar provider mismatch; renewal was not attempted.');
        }
        if ($provider === 'namesilo') {
            (new RegistrarOperationLedger($this->app->db()->pdo()))->hold($job);
            throw new RegistrarOperationHeld();
        }

        try {
            $result = $registrar->renew(
                (string) $domain['domain_name'],
                $years,
                (string) ($domain['expires_at'] ?? '')
            );

            $this->updateDomainRegistrarState($domainId, [
                'registrar_status' => $this->domainPolicy()->normalizeRegistrarStatus((string) ($result['status'] ?? 'active')),
                'expires_at' => (string) ($result['expires_at'] ?? ''),
                'registrar_auto_renew' => (bool) ($result['auto_renew'] ?? true),
                'registrar_last_error' => null,
            ]);

            $this->recordRegistrarEvent(
                $domainId,
                'renew',
                'succeeded',
                (string) ($result['provider'] ?? $provider),
                (string) ($result['provider_reference'] ?? ''),
                $result,
                null
            );

            $event = $this->app->db()->pdo()->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'domain_renewed',
                'message' => 'Domain renewal completed for ' . $domain['domain_name'] . '.',
            ]);

            $this->app->notifications()->notifyService(
                $serviceId,
                'domain.renewed',
                'Domain renewal completed',
                'Your domain renewal completed successfully.',
                ['domain_id' => $domainId, 'years' => $years]
            );

            $this->app->audit()->log(null, 'domain.renewed', 'domain', $domainId, [
                'service_id' => $serviceId,
                'years' => $years,
            ]);
        } catch (\Throwable $throwable) {
            $message = 'Domain renewal could not be confirmed. Review registrar status before retrying.';
            $this->updateDomainRegistrarState($domainId, [
                'registrar_status' => 'failed',
                'registrar_last_error' => $message,
            ]);

            $this->recordRegistrarEvent(
                $domainId,
                'renew',
                'failed',
                $provider,
                null,
                ['years' => $years],
                $message
            );

            throw $throwable;
        }
    }

    /**
     * @param array<mixed> $job
     * @psalm-api Registrar synchronization entry point called by the queue worker.
     */
    public function handleDomainSync(array $job): void
    {
        $payload = (array) ($job['payload'] ?? []);
        $serviceId = (int) ($payload['service_id'] ?? 0);
        $domainId = (int) ($payload['domain_id'] ?? 0);

        if ($serviceId < 1 || $domainId < 1) {
            throw new RuntimeException('Domain sync job is missing a valid service or domain reference.');
        }

        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || $pdo->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Registrar sync requires a fresh database connection.');
        }
        $domain = $this->registrarSyncSnapshot($serviceId,$domainId,false);
        if ($domain === null) {
            throw new RuntimeException('Domain not found for registrar synchronization.');
        }

        $provider = $domain['registrar_provider'];
        if (!is_string($provider) || trim($provider) === '') {
            return;
        }
        $registrar = $this->registrar();
        if ($provider !== $registrar->provider()) {
            throw new RuntimeException('Registrar provider mismatch; synchronization was not attempted.');
        }

        try {
            $result = $registrar->sync((string)$domain['domain_name'], (string)($domain['expires_at'] ?? ''));
        } catch (\Throwable) {
            // Never store a response body, credential, or SQL error as a provider failure.
            $result = null;
        }

        $applied = ServiceLifecycleTransaction::run(
            $pdo, $serviceId, function (array $service) use ($domain,$domainId,$serviceId,$provider,$result): bool {
                if ((int)($service['customer_id'] ?? 0) !== (int)$domain['customer_id']
                    || $this->registrarSyncSnapshot($serviceId,$domainId,true) !== $domain) {
                    return false;
                }
                if ($result === null) {
                    $message = 'Registrar status could not be verified.';
                    $this->updateDomainRegistrarState($domainId,['registrar_last_error'=>$message]);
                    $this->recordRegistrarEvent($domainId,'sync','failed',$provider,null,[],$message);
                    return true;
                }

                $status = $this->domainPolicy()->normalizeRegistrarStatus((string)($result['status'] ?? 'active'));
                $this->updateDomainRegistrarState($domainId,[
                    'registrar_status'=>$status,
                    'expires_at'=>(string)($result['expires_at'] ?? ''),
                    'registrar_auto_renew'=>(bool)($result['auto_renew'] ?? true),
                    'registrar_last_error'=>null,
                ]);
                $this->recordRegistrarEvent($domainId,'sync','succeeded',$provider,
                    (string)($result['provider_reference'] ?? ''),$result,null);
                if ($status === 'expired' && $domain['registrar_status'] !== 'expired') {
                    $this->app->notifications()->notifyService($serviceId,'domain.expired','Domain expired',
                        'Your registered domain appears expired at the registrar and may require immediate renewal.',
                        ['domain_id'=>$domainId]);
                }
                return true;
            }
        );
        if ($applied && $result === null) {
            throw new RuntimeException('Registrar status could not be verified.');
        }
    }

    /** @return array<mixed>|null Exact owned sync inputs and last observation, not DNS state. */
    private function registrarSyncSnapshot(int $serviceId, int $domainId, bool $lock): ?array
    {
        $pdo = $this->app->db()->pdo();
        // A successful refresh in the same second can leave every saved
        // field unchanged. Its atomic event still invalidates in-flight replies.
        $sql = 'SELECT d.domain_name,d.customer_id,d.registrar_provider,d.registrar_domain_id,
                    d.registrar_status,d.registrar_auto_renew,d.registered_at,d.expires_at,
                    d.registrar_last_synced_at,d.registrar_last_error,
                    (SELECT MAX(e.id) FROM domain_registrar_events e WHERE e.domain_id=d.id) AS latest_registrar_event_id
                FROM domains d JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
                WHERE d.id=:id AND d.service_id=:service_id';
        $stmt = $pdo->prepare($sql . ($lock && $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $stmt->execute(['id'=>$domainId,'service_id'=>$serviceId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function domainPolicy(): RegistrarDomainPolicy
    {
        return new RegistrarDomainPolicy();
    }

    /** @param array<mixed> $payload */
    private function assertQueuedRegistrarProvider(array $payload, string $provider): void
    {
        if ($provider === 'simulated' && array_intersect_key($payload, [
            'expected_provider' => true, 'expected_customer_id' => true,
            'expected_domain_name' => true, 'expected_expires_at' => true,
        ]) === []) {
            // Historical simulated operations predate the provider field.
            return;
        }
        if (!in_array($provider, ['simulated', 'namesilo'], true) || ($payload['expected_provider'] ?? null) !== $provider) {
            throw new RuntimeException('Registrar operation does not match the queued provider.');
        }
    }

    private function registrar(): RegistrarService
    {
        return $this->registrarService ?? $this->app->registrar();
    }

    private function defaultDnsTarget(): string
    {
        return $this->app->dns()->defaultWebTarget();
    }

    /**
     * @return list<string>
     */
    private function expectedNameservers(): array
    {
        $configuredNameservers = array_values(array_map(
            static fn (mixed $nameserver): string => (string) $nameserver,
            (array) $this->app->config('dns.nameservers', [])
        ));

        return (new DomainDelegationPolicy())->normalizeNameservers(
            $configuredNameservers
        );
    }

    /** @return array<mixed>|null */
    private static function delegationEvidence(\PDO $pdo, int $domain, int $service, int $owner, string $hostname): ?array
    {
        // The indexed newest audit ID distinguishes two committed checks in the
        // same second, including repeats that left the domain fields identical.
        $query = $pdo->prepare("SELECT d.domain_name, (SELECT MAX(a.id) FROM audit_logs a WHERE a.entity_type='domain' AND a.entity_id=d.id
                 AND a.action IN ('domain.delegation_verified','domain.delegation_pending')) AS check_version
            FROM domains d WHERE d.id=? AND d.service_id=? AND d.customer_id=?");
        $query->execute([$domain, $service, $owner]);
        $row = $query->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) && $row['domain_name'] === $hostname ? $row : null;
    }

    /**
     * @return list<string>
     */
    private function lookupNameservers(string $domainName): array
    {
        $records = @dns_get_record($domainName, DNS_NS);

        if ($records === false) {
            // Resolver failure is not a recorded negative result. Leave the last
            // valid observation untouched and let the existing worker retry.
            throw new RuntimeException('Nameserver lookup was unavailable; no delegation result was recorded.');
        }

        $nameservers = [];
        $expectedOwner = strtolower(rtrim($domainName, '.'));

        foreach ($records as $record) {
            $owner = $record['host'] ?? null;
            if (!is_string($owner) || strtolower(rtrim($owner, '.')) !== $expectedOwner
                || ($record['type'] ?? null) !== 'NS' || ($record['class'] ?? null) !== 'IN') {
                continue;
            }
            $target = $record['target'] ?? null;

            if (is_string($target) && $target !== '') {
                $nameservers[] = $target;
            }
        }

        return (new DomainDelegationPolicy())->normalizeNameservers($nameservers);
    }

    /**
     * @param list<string> $expectedNameservers
     */
    private function markDelegationReady(int $serviceId, int $domainId, int $customerId, string $hostname, array $expectedNameservers, bool $announce): void
    {
        $pdo = $this->app->db()->pdo();
        if (!$this->app->dns()->managedRecordsPublished($serviceId,$domainId,$hostname)) {
            // An NS match is useful evidence, but it does not speak for the
            // platform's managed zone or unlock DNS-ready actions by itself.
            $pending = $pdo->prepare('UPDATE domains SET delegation_checked_at=NOW(), delegation_error=NULL, updated_at=NOW()
                WHERE id=? AND service_id=? AND customer_id=? AND domain_name=?');
            $pending->execute([$domainId,$serviceId,$customerId,$hostname]);
            return;
        }

        $zoneUpdate = $pdo->prepare(
            'UPDATE dns_zones SET status = :status, updated_at = NOW()
             WHERE domain_id = :domain_id AND service_id = :service_id AND customer_id = :customer_id
               AND zone_name = :hostname'
        );
        $zoneUpdate->execute([
            'status' => 'active',
            'domain_id' => $domainId,
            'service_id' => $serviceId,
            'customer_id' => $customerId,
            'hostname' => $hostname,
        ]);

        $domainUpdate = $pdo->prepare(
            "UPDATE domains
             SET status = CASE WHEN status IN ('ssl_active', 'active') THEN status ELSE :status END,
                 delegation_checked_at = NOW(),
                 delegation_error = NULL,
                 updated_at = NOW()
             WHERE id = :id"
        );
        $domainUpdate->execute([
            'status' => 'dns_ready',
            'id' => $domainId,
        ]);

        if ($announce) {
            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'dns_ready',
                'message' => 'The DNS lookup returned the expected nameservers: ' . implode(', ', $expectedNameservers) . '. This does not confirm your registrar settings, every nameserver, or public HTTPS.',
            ]);

            $this->app->notifications()->notifyService(
                $serviceId,
                'domain.delegation_verified',
                'Expected nameservers found',
                'A DNS lookup returned the expected nameservers. You can review SSL setup in SiteCritter. The lookup does not confirm your registrar settings, every nameserver, or public HTTPS.',
                ['domain_id' => $domainId]
            );
        }

        $this->app->audit()->log(null, 'domain.delegation_verified', 'domain', $domainId, [
            'service_id' => $serviceId,
            'nameservers' => $expectedNameservers,
        ]);
    }

    /**
     * @param list<string> $expectedNameservers
     * @param list<string> $observedNameservers
     */
    private function markDelegationPending(int $serviceId, int $domainId, array $expectedNameservers, array $observedNameservers): void
    {
        $message = 'Expected nameservers: ' . implode(', ', $expectedNameservers)
            . '. Observed: ' . ($observedNameservers === [] ? 'none detected' : implode(', ', $observedNameservers)) . '.';

        $update = $this->app->db()->pdo()->prepare(
            'UPDATE domains
             SET delegation_checked_at = NOW(),
                 delegation_error = :delegation_error,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $update->execute([
            'delegation_error' => $message,
            'id' => $domainId,
        ]);

        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'delegation_pending',
            'message' => 'Nameserver delegation is still pending. ' . $message,
        ]);

        $this->app->audit()->log(null, 'domain.delegation_pending', 'domain', $domainId, [
            'service_id' => $serviceId,
            'expected_nameservers' => $expectedNameservers,
            'observed_nameservers' => $observedNameservers,
        ]);
    }

    /**
     * @return array<mixed>
     */
    private function findDomainByName(string $domainName): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM domains WHERE domain_name = :domain_name LIMIT 1'
        );
        $statement->execute(['domain_name' => $domainName]);
        $domain = $statement->fetch(\PDO::FETCH_ASSOC);

        return $domain === false || $domain === [] ? null : $domain;
    }

    /**
     * @return array<mixed>
     */
    private function findDomainForService(int $serviceId, int $domainId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM domains WHERE id = :id AND service_id = :service_id LIMIT 1'
        );
        $statement->execute([
            'id' => $domainId,
            'service_id' => $serviceId,
        ]);
        $domain = $statement->fetch(\PDO::FETCH_ASSOC);

        return $domain === false || $domain === [] ? null : $domain;
    }

    /**
     * @param array<mixed> $state
     */
    private function updateDomainRegistrarState(int $domainId, array $state): void
    {
        $statement = $this->app->db()->pdo()->prepare(
            'UPDATE domains
             SET registrar_provider = COALESCE(:registrar_provider, registrar_provider),
                 registrar_domain_id = COALESCE(:registrar_domain_id, registrar_domain_id),
                 registrar_status = COALESCE(:registrar_status, registrar_status),
                 registrar_auto_renew = COALESCE(:registrar_auto_renew, registrar_auto_renew),
                 registered_at = COALESCE(:registered_at, registered_at),
                 expires_at = COALESCE(:expires_at, expires_at),
                 registrar_last_synced_at = NOW(),
                 registrar_last_error = :registrar_last_error,
                 updated_at = NOW()
             WHERE id = :id'
        );

        $statement->execute([
            'registrar_provider' => $state['registrar_provider'] ?? null,
            'registrar_domain_id' => $state['registrar_domain_id'] ?? null,
            'registrar_status' => $state['registrar_status'] ?? null,
            'registrar_auto_renew' => array_key_exists('registrar_auto_renew', $state)
                ? (int) ((bool) $state['registrar_auto_renew'])
                : null,
            'registered_at' => $state['registered_at'] ?? null,
            'expires_at' => $state['expires_at'] ?? null,
            'registrar_last_error' => $state['registrar_last_error'] ?? null,
            'id' => $domainId,
        ]);
    }

    /**
     * @param array<mixed> $payload
     */
    private function recordRegistrarEvent(
        int $domainId,
        string $operation,
        string $status,
        ?string $provider,
        ?string $providerReference,
        ?array $payload,
        ?string $error
    ): void {
        $statement = $this->app->db()->pdo()->prepare(
            'INSERT INTO domain_registrar_events
                (domain_id, operation, status, provider, provider_reference, payload_json, error_message, created_at)
             VALUES
                (:domain_id, :operation, :status, :provider, :provider_reference, :payload_json, :error_message, NOW())'
        );
        $statement->execute([
            'domain_id' => $domainId,
            'operation' => $operation,
            'status' => $status,
            'provider' => $provider,
            'provider_reference' => $providerReference,
            'payload_json' => $payload !== null ? json_encode($payload, JSON_THROW_ON_ERROR) : null,
            'error_message' => $error,
        ]);
    }

    private function hasQueuedDomainOperation(int $domainId, string $type): bool
    {
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT id
             FROM jobs
             WHERE type = :type
               AND status IN ('queued', 'running')
               AND JSON_EXTRACT(payload_json, '$.domain_id') = :domain_id
             LIMIT 1"
        );
        $statement->execute([
            'type' => $type,
            'domain_id' => $domainId,
        ]);

        return (bool) $statement->fetchColumn();
    }
}
