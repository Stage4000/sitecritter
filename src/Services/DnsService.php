<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

class DnsService
{
    private ?BindAuthoritativeDnsService $authoritativeDns = null;

    public function __construct(private readonly Application $app, ?BindAuthoritativeDnsService $authoritativeDns = null)
    {
        $this->authoritativeDns = $authoritativeDns;
    }

    public function provisionZoneForDomain(int $customerId, int $serviceId, int $domainId, string $domainName, string $target): int
    {
        $zoneId = $this->ensureZone($customerId, $serviceId, $domainId, $domainName);
        $this->upsertRecordSet($zoneId, (new DnsRecordTemplatePolicy())->requiredWebRecords($domainName, $target));
        $this->syncAuthoritativeZone($zoneId, $serviceId, $domainId, $domainName, true);

        return $zoneId;
    }

    public function provisionMailRecordsForDomain(int $customerId, int $serviceId, int $domainId, string $domainName): int
    {
        $zoneId = $this->ensureZone($customerId, $serviceId, $domainId, $domainName);
        $this->upsertRecordSet($zoneId, $this->mailRecordTemplate($domainName));
        $this->syncAuthoritativeZone($zoneId, $serviceId, $domainId, $domainName, true);

        return $zoneId;
    }

    public function managedRecordsPublished(int $serviceId, int $domainId, string $domainName): bool
    {
        $authority = $this->authoritativeDns();
        if (!$authority->isEnabled()) {
            return true; // External or simulated DNS keeps its existing behavior.
        }
        $query = $this->app->db()->pdo()->prepare(
            'SELECT z.id FROM dns_zones z
             JOIN domains d ON d.id=z.domain_id AND d.service_id=z.service_id AND d.customer_id=z.customer_id
             JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
             WHERE d.id=? AND d.service_id=? AND d.domain_name=? AND z.zone_name=? LIMIT 2'
        );
        $query->execute([$domainId,$serviceId,$domainName,$domainName]);
        $rows = $query->fetchAll(\PDO::FETCH_COLUMN);
        $zoneId = count($rows) === 1 ? CustomerSupportGrants::id($rows[0]) : null;
        return $zoneId !== null && $authority->hasPublishedRecords($domainName,$this->existingRecords($zoneId));
    }

    public function queueReconciliationSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('dns.reconcile_sweep', [], $actorUserId);
    }

    /**
     * @param array<mixed> $job
     */
    public function handleReconciliationSweep(array $job): void
    {
        $statement = $this->app->db()->query(
            "SELECT d.id AS domain_id, d.customer_id, d.service_id, d.domain_name, d.dns_target,
                    z.id AS zone_id, s.service_type
             FROM domains d
             INNER JOIN services s ON s.id = d.service_id
             LEFT JOIN dns_zones z ON z.domain_id = d.id
             WHERE d.status IN ('pending_dns', 'dns_ready', 'ssl_active')"
        );
        $domains = $statement->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($domains as $domain) {
            $zoneId = (int) ($domain['zone_id'] ?? 0);

            if ($zoneId === 0) {
                $zoneId = $this->ensureZone(
                    (int) $domain['customer_id'],
                    (int) $domain['service_id'],
                    (int) $domain['domain_id'],
                    (string) $domain['domain_name']
                );
            }

            $this->reconcileDomainRecords($zoneId, $domain);
        }
    }

    public function markDomainReady(int $serviceId, int $domainId, ?int $actorUserId): void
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
                'UPDATE domains SET status = :status, updated_at = NOW() WHERE id = :id'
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
                'message' => 'Domain DNS marked ready and eligible for SSL issuance.',
            ]);

            $this->app->audit()->log($actorUserId, 'dns.ready', 'domain', $domainId, [
                'service_id' => $serviceId,
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }

    private function upsertSystemRecord(int $zoneId, string $type, string $host, string $value, int $ttl, ?int $priority): void
    {
        $pdo = $this->app->db()->pdo();
        $exists = $pdo->prepare(
            'SELECT id FROM dns_records
             WHERE zone_id = :zone_id AND type = :type AND host = :host AND value = :value
             LIMIT 1'
        );
        $exists->execute([
            'zone_id' => $zoneId,
            'type' => $type,
            'host' => $host,
            'value' => $value,
        ]);

        if ($exists->fetchColumn()) {
            return;
        }

        $insert = $pdo->prepare(
            'INSERT INTO dns_records
                (zone_id, type, host, value, ttl, priority, is_system_managed, created_at, updated_at)
             VALUES
                (:zone_id, :type, :host, :value, :ttl, :priority, 1, NOW(), NOW())'
        );
        $insert->execute([
            'zone_id' => $zoneId,
            'type' => $type,
            'host' => $host,
            'value' => $value,
            'ttl' => $ttl,
            'priority' => $priority,
        ]);
    }

    /**
     * @param array<mixed> $records
     */
    private function upsertRecordSet(int $zoneId, array $records): void
    {
        foreach ($records as $record) {
            $this->upsertSystemRecord($zoneId, $record['type'], $record['host'], $record['value'], 3600, $record['priority']);
        }
    }

    private function defaultWebTarget(): string
    {
        $host = (string) parse_url((string) $this->app->config('url'), PHP_URL_HOST);

        return filter_var($host, FILTER_VALIDATE_IP) ? $host : '203.0.113.10';
    }

    private function ensureZone(int $customerId, int $serviceId, int $domainId, string $domainName): int
    {
        $pdo = $this->app->db()->pdo();
        $zoneLookup = $pdo->prepare('SELECT id FROM dns_zones WHERE domain_id = :domain_id LIMIT 1');
        $zoneLookup->execute(['domain_id' => $domainId]);
        $zoneId = (int) $zoneLookup->fetchColumn();

        if ($zoneId !== 0) {
            return $zoneId;
        }

        $zoneInsert = $pdo->prepare(
            'INSERT INTO dns_zones
                (customer_id, service_id, domain_id, zone_name, status, created_at, updated_at)
             VALUES
                (:customer_id, :service_id, :domain_id, :zone_name, :status, NOW(), NOW())'
        );
        $zoneInsert->execute([
            'customer_id' => $customerId,
            'service_id' => $serviceId,
            'domain_id' => $domainId,
            'zone_name' => $domainName,
            'status' => 'draft',
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @param array<mixed> $domain
     */
    private function reconcileDomainRecords(int $zoneId, array $domain): void
    {
        $policy = new DnsRecordTemplatePolicy();
        $existingRecords = $this->existingRecords($zoneId);
        $required = [];

        if (($domain['service_type'] ?? null) === 'website_hosting') {
            $required = array_merge(
                $required,
                $policy->requiredWebRecords((string) $domain['domain_name'], (string) ($domain['dns_target'] ?: $this->defaultWebTarget()))
            );
        }

        if ($this->shouldCarryMailRecords((int) $domain['service_id'])) {
            $required = array_merge($required, $this->mailRecordTemplate((string) $domain['domain_name']));
        }

        $missing = $policy->missingRecords($existingRecords, $required);

        $restored = 0;

        if ($missing !== []) {
            $this->upsertRecordSet($zoneId, $missing);
            $restored = count($missing);

            $event = $this->app->db()->pdo()->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $domain['service_id'],
                'event_type' => 'dns_reconciled',
                'message' => 'DNS reconciliation restored ' . $restored . ' managed record(s) for ' . $domain['domain_name'] . '.',
            ]);

            $this->app->audit()->log(null, 'dns.reconciled', 'domain', (int) $domain['domain_id'], [
                'service_id' => (int) $domain['service_id'],
                'restored_records' => $restored,
            ]);
        }

        $this->syncAuthoritativeZone(
            $zoneId,
            (int) $domain['service_id'],
            (int) $domain['domain_id'],
            (string) $domain['domain_name'],
            $restored > 0
        );
    }

    /**
     * @return array<mixed>
     */
    private function existingRecords(int $zoneId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT type, host, value, priority, ttl
             FROM dns_records
             WHERE zone_id = :zone_id'
        );
        $statement->execute(['zone_id' => $zoneId]);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * @return array<mixed>
     */
    private function mailRecordTemplate(string $domainName): array
    {
        return (new DnsRecordTemplatePolicy())->requiredMailRecords(
            $domainName,
            (string) $this->app->config('mail.host'),
            (string) $this->app->config('mail.ip'),
            (string) $this->app->config('mail.dkim_public_key', 'replace-with-public-key')
        );
    }

    private function shouldCarryMailRecords(int $serviceId): bool
    {
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT id
             FROM services
             WHERE parent_service_id = :service_id
               AND service_type = 'email_service'
             LIMIT 1"
        );
        $statement->execute(['service_id' => $serviceId]);

        return (bool) $statement->fetchColumn();
    }

    private function authoritativeDns(): BindAuthoritativeDnsService
    {
        if ($this->authoritativeDns === null) {
            $this->authoritativeDns = new BindAuthoritativeDnsService(
                (array) $this->app->config('dns', [])
            );
        }

        return $this->authoritativeDns;
    }

    private function recheckAfterManagedPublication(int $serviceId,int $domainId,string $domainName): void
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction()) {
            return; // The attachment's first check already shares its commit.
        }
        $query = $pdo->prepare("SELECT id FROM domains WHERE id=? AND service_id=? AND domain_name=?
            AND status='pending_dns' AND delegation_checked_at IS NOT NULL AND delegation_error IS NULL");
        $query->execute([$domainId,$serviceId,$domainName]);
        if ($query->fetchColumn() !== false && $this->managedRecordsPublished($serviceId,$domainId,$domainName)) {
            $this->app->domains()->queueDelegationCheck($serviceId,$domainId,null);
        }
    }

    private function syncAuthoritativeZone(
        int $zoneId,
        int $serviceId,
        int $domainId,
        string $domainName,
        bool $emitEvent
    ): void {
        $records = $this->existingRecords($zoneId);

        $zoneStatement = $this->app->db()->pdo()->prepare(
            'SELECT zone_name FROM dns_zones WHERE id = :id LIMIT 1'
        );
        $zoneStatement->execute(['id' => $zoneId]);
        $zoneName = (string) ($zoneStatement->fetchColumn() ?: $domainName);

        $result = $this->authoritativeDns()->syncZone($zoneName, $records);

        if (!($result['enabled'] ?? false)) {
            return;
        }

        if (($result['publication_confirmed'] ?? false) === true) {
            $this->recheckAfterManagedPublication($serviceId,$domainId,$domainName);
        }

        if (!$emitEvent) {
            return;
        }

        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'dns_authoritative_synced',
            'message' => 'Authoritative DNS zone synced for ' . $domainName . '.',
        ]);

        $this->app->audit()->log(null, 'dns.authoritative_synced', 'domain', $domainId, [
            'service_id' => $serviceId,
            'zone' => $zoneName,
            'zone_file' => (string) ($result['zone_file'] ?? ''),
            'reload_command' => (string) ($result['reload_command'] ?? ''),
        ]);
    }
}
