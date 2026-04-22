<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

class DomainService
{
    public function __construct(private readonly Application $app)
    {
    }

    public function attachPrimaryDomain(int $customerId, int $serviceId, string $domainName, ?int $actorUserId): void
    {
        $domainName = strtolower(trim($domainName));
        $domainName = preg_replace('/^https?:\/\//', '', $domainName) ?? $domainName;
        $domainName = trim($domainName, "/ \t\n\r\0\x0B");

        if (!$this->isValidDomain($domainName)) {
            throw new RuntimeException('Enter a valid domain name, for example example.com.');
        }

        $service = $this->app->services()->forCustomer($customerId, $serviceId);

        if (!$service) {
            throw new RuntimeException('Service not found.');
        }

        if (($service['service_type'] ?? null) !== 'website_hosting') {
            throw new RuntimeException('Primary domains can only be attached to website hosting services.');
        }

        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $updateExisting = $pdo->prepare(
                'UPDATE domains
                 SET is_primary = 0, updated_at = NOW()
                 WHERE service_id = :service_id'
            );
            $updateExisting->execute(['service_id' => $serviceId]);

            $existing = $pdo->prepare(
                'SELECT id FROM domains WHERE domain_name = :domain_name LIMIT 1'
            );
            $existing->execute(['domain_name' => $domainName]);

            if ($existing->fetchColumn()) {
                throw new RuntimeException('That domain is already attached in this system.');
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

            if ($service['service_type'] === 'website_hosting') {
                $this->app->dns()->provisionZoneForDomain(
                    $customerId,
                    $serviceId,
                    $domainId,
                    $domainName,
                    $this->defaultDnsTarget()
                );
            }

            if ($this->hasLinkedEmailAddOn($serviceId) || (int) $service['email_accounts'] > 0) {
                $this->app->dns()->provisionMailRecordsForDomain(
                    $customerId,
                    $serviceId,
                    $domainId,
                    $domainName
                );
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

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }

        $this->queueDelegationCheck($serviceId, $domainId, $actorUserId);
    }

    public function queueDelegationSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('domain.delegation_sweep', [], $actorUserId);
    }

    public function queueDelegationCheck(int $serviceId, int $domainId, ?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('domain.verify_delegation', [
            'service_id' => $serviceId,
            'domain_id' => $domainId,
        ], $actorUserId);
    }

    public function handleDelegationSweep(array $job): void
    {
        $statement = $this->app->db()->pdo()->query(
            "SELECT id, service_id
             FROM domains
             WHERE status = 'pending_dns'
             ORDER BY id ASC"
        );
        $domains = $statement->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($domains as $domain) {
            if ($this->hasQueuedDelegationCheck((int) $domain['id'])) {
                continue;
            }

            $this->queueDelegationCheck((int) $domain['service_id'], (int) $domain['id'], null);
        }
    }

    public function handleDelegationCheck(array $job): void
    {
        $payload = $job['payload'] ?? [];
        $serviceId = (int) ($payload['service_id'] ?? 0);
        $domainId = (int) ($payload['domain_id'] ?? 0);

        if ($serviceId < 1 || $domainId < 1) {
            throw new RuntimeException('Delegation check job is missing a valid service or domain reference.');
        }

        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM domains WHERE id = :id AND service_id = :service_id LIMIT 1'
        );
        $statement->execute([
            'id' => $domainId,
            'service_id' => $serviceId,
        ]);
        $domain = $statement->fetch(\PDO::FETCH_ASSOC);

        if (!$domain) {
            throw new RuntimeException('Domain not found for delegation verification.');
        }

        $expectedNameservers = $this->expectedNameservers();
        $observedNameservers = $this->lookupNameservers((string) $domain['domain_name']);
        $policy = new DomainDelegationPolicy();
        $delegated = $policy->matchesExpectedNameservers($observedNameservers, $expectedNameservers);

        if ($delegated) {
            $this->markDelegationReady($serviceId, $domainId, $expectedNameservers);
            return;
        }

        $this->markDelegationPending($serviceId, $domainId, $expectedNameservers, $observedNameservers);
    }

    private function isValidDomain(string $domain): bool
    {
        if (strlen($domain) > 253 || !str_contains($domain, '.')) {
            return false;
        }

        return (bool) preg_match('/^(?=.{1,253}$)(?!-)(?:[a-z0-9-]{1,63}\.)+[a-z]{2,63}$/i', $domain);
    }

    private function defaultDnsTarget(): string
    {
        $host = (string) parse_url((string) $this->app->config('url'), PHP_URL_HOST);

        return filter_var($host, FILTER_VALIDATE_IP) ? $host : '203.0.113.10';
    }

    private function hasLinkedEmailAddOn(int $serviceId): bool
    {
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT id
             FROM services
             WHERE parent_service_id = :parent_service_id
               AND service_type = 'email_service'
             LIMIT 1"
        );
        $statement->execute(['parent_service_id' => $serviceId]);

        return (bool) $statement->fetchColumn();
    }

    private function expectedNameservers(): array
    {
        return (new DomainDelegationPolicy())->normalizeNameservers(
            (array) $this->app->config('dns.nameservers', [])
        );
    }

    private function lookupNameservers(string $domainName): array
    {
        $records = @dns_get_record($domainName, DNS_NS);

        if (!is_array($records)) {
            return [];
        }

        $nameservers = [];

        foreach ($records as $record) {
            $target = $record['target'] ?? null;

            if (is_string($target) && $target !== '') {
                $nameservers[] = $target;
            }
        }

        return (new DomainDelegationPolicy())->normalizeNameservers($nameservers);
    }

    private function markDelegationReady(int $serviceId, int $domainId, array $expectedNameservers): void
    {
        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $zoneUpdate = $pdo->prepare(
                'UPDATE dns_zones SET status = :status, updated_at = NOW() WHERE domain_id = :domain_id'
            );
            $zoneUpdate->execute([
                'status' => 'active',
                'domain_id' => $domainId,
            ]);

            $domainUpdate = $pdo->prepare(
                'UPDATE domains
                 SET status = :status,
                     delegation_checked_at = NOW(),
                     delegation_error = NULL,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $domainUpdate->execute([
                'status' => 'dns_ready',
                'id' => $domainId,
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $serviceId,
                'event_type' => 'dns_ready',
                'message' => 'Nameserver delegation verified. Domain is DNS-ready for SSL issuance via ' . implode(', ', $expectedNameservers) . '.',
            ]);

            $this->app->notifications()->notifyService(
                $serviceId,
                'domain.delegation_verified',
                'Domain delegation verified',
                'Your domain delegation has been verified and the domain is ready for SSL issuance.',
                ['domain_id' => $domainId]
            );

            $this->app->audit()->log(null, 'domain.delegation_verified', 'domain', $domainId, [
                'service_id' => $serviceId,
                'nameservers' => $expectedNameservers,
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }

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

    private function hasQueuedDelegationCheck(int $domainId): bool
    {
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT id
             FROM jobs
             WHERE type = 'domain.verify_delegation'
               AND status IN ('queued', 'running')
               AND JSON_EXTRACT(payload_json, '$.domain_id') = :domain_id
             LIMIT 1"
        );
        $statement->execute(['domain_id' => $domainId]);

        return (bool) $statement->fetchColumn();
    }
}
