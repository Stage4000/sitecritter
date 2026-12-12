<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class DnsService
{
    private ?BindAuthoritativeDnsService $authoritativeDns = null;

    public function __construct(private readonly Application $app, ?BindAuthoritativeDnsService $authoritativeDns = null)
    {
        $this->authoritativeDns = $authoritativeDns;
    }

    public function provisionZoneForDomain(int $customerId, int $serviceId, int $domainId, string $domainName, string $target): int
    {
        $records = (new DnsRecordTemplatePolicy())->requiredWebRecords($domainName, $target);
        $zoneId = $this->ensureZone($customerId, $serviceId, $domainId, $domainName);
        $this->upsertRecordSet($zoneId, $records);
        $this->syncAuthoritativeZone($zoneId, $serviceId, $domainId, $domainName, true);

        return $zoneId;
    }

    public function provisionMailRecordsForDomain(int $customerId, int $serviceId, int $domainId, string $domainName): int
    {
        $records = $this->mailRecordTemplate($domainName);
        $zoneId = $this->ensureZone($customerId, $serviceId, $domainId, $domainName);
        $this->upsertRecordSet($zoneId, $records);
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
                    z.id AS zone_id, z.customer_id AS zone_customer_id, z.service_id AS zone_service_id,
                    z.zone_name, s.service_type
             FROM domains d
             INNER JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
             LEFT JOIN dns_zones z ON z.domain_id = d.id
             WHERE d.status IN ('pending_dns', 'dns_ready', 'ssl_active')"
        );
        $domains = $statement->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($domains as $domain) {
            $zoneId = (int) ($domain['zone_id'] ?? 0);

            if ($zoneId !== 0 && ((int) $domain['zone_customer_id'] !== (int) $domain['customer_id']
                || (int) $domain['zone_service_id'] !== (int) $domain['service_id']
                || $domain['zone_name'] !== $domain['domain_name'])) {
                continue; // An old zone is not an authoritative destination for the new owner.
            }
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

    /** @psalm-api Also used by DomainService when a website domain is first attached. */
    public function defaultWebTarget(): string
    {
        if ($this->authoritativeDns()->isEnabled()) {
            $address = $this->configuredWebAddress($this->app->config('dns.web_ipv4', ''));
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
                || preg_match('/^(?:0\.|127\.|192\.0\.2\.|198\.51\.100\.|203\.0\.113\.)/', $address) === 1
                || (int) explode('.', $address, 2)[0] >= 224) {
                throw new \RuntimeException('DNS_WEB_IPV4 must be an explicit IPv4 website target outside the example and local-only ranges when BIND is enabled.');
            }

            return $address;
        }

        $host = (string) parse_url((string) $this->app->config('url'), PHP_URL_HOST);

        return filter_var($host, FILTER_VALIDATE_IP) ? $host : '203.0.113.10';
    }

    private function configuredWebAddress(mixed $configured): string
    {
        return is_string($configured) ? trim($configured) : '';
    }

    private function ensureZone(int $customerId, int $serviceId, int $domainId, string $domainName): int
    {
        $pdo = $this->app->db()->pdo();
        $domain = $pdo->prepare(
            'SELECT d.domain_name FROM domains d JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
             WHERE d.id=? AND d.customer_id=? AND d.service_id=?'
             . ($pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
        );
        $domain->execute([$domainId,$customerId,$serviceId]);
        if ($domain->fetchColumn() !== $domainName) {
            throw new RuntimeException('The saved DNS domain no longer matches its owning service.');
        }
        $zoneLookup = $pdo->prepare('SELECT id,customer_id,service_id,zone_name FROM dns_zones WHERE domain_id=?');
        $zoneLookup->execute([$domainId]);
        $zone = $zoneLookup->fetch(PDO::FETCH_ASSOC);
        if (is_array($zone)) {
            if ((int) $zone['customer_id'] !== $customerId || (int) $zone['service_id'] !== $serviceId
                || $zone['zone_name'] !== $domainName) {
                throw new RuntimeException('The existing DNS zone requires ownership review.');
            }
            return (int) $zone['id'];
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
        $host = (string) $this->app->config('mail.host');
        $ipv4 = (string) $this->app->config('mail.ip');
        $dkim = (string) $this->app->config('mail.dkim_public_key', 'replace-with-public-key');
        if (strtolower(trim((string) $this->app->config('dns.runtime_mode', 'simulated'))) === 'bind') {
            [$host, $ipv4, $dkim] = MailDnsPublicationPolicy::authoritativeSettings($host, $ipv4, $dkim);
        }

        return (new DnsRecordTemplatePolicy())->requiredMailRecords($domainName, $host, $ipv4, $dkim);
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
        if (!$this->authoritativeDns()->isEnabled()) {
            return; // Simulated setups have neither side effects nor a publication job.
        }
        $pdo = $this->app->db()->pdo();
        if (!$this->matchesAuthoritativeTarget($pdo, $zoneId, $serviceId, $domainId, $domainName)) {
            return;
        }
        if ($pdo->inTransaction()) {
            // The job is committed with its records and is invisible if the
            // surrounding domain or mailbox operation rolls back.
            $payload = ['zone_id'=>$zoneId,'service_id'=>$serviceId,'domain_id'=>$domainId,'domain_name'=>$domainName];
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
            $pending = $pdo->prepare("SELECT id FROM jobs WHERE type='dns.sync_zone' AND status='queued'
                AND payload_json=? ORDER BY id LIMIT 1");
            $pending->execute([$encoded]);
            if ($pending->fetchColumn() === false) {
                if ($this->app->queue()->dispatch('dns.sync_zone', $payload, null) < 1) {
                    throw new RuntimeException('The authoritative DNS publication could not be queued.');
                }
            }
            return;
        }
        $zoneName = $domainName;
        $result = $this->authoritativeDns()->syncCurrentZone($zoneName,
            fn (): ?array => $this->committedPublicationRecords($pdo,$zoneId,$serviceId,$domainId,$zoneName));

        if ($result === null || !($result['enabled'] ?? false)) {
            return;
        }

        $confirmed = ($result['publication_confirmed'] ?? false) === true;
        if ($confirmed) {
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
            'event_type' => $confirmed ? 'dns_authoritative_synced' : 'dns_authoritative_unconfirmed',
            'message' => $confirmed ? 'Authoritative DNS zone synced for ' . $domainName . '.'
                : 'Authoritative DNS publication could not be confirmed for ' . $domainName . '.',
        ]);

        $this->app->audit()->log(null, $confirmed ? 'dns.authoritative_synced' : 'dns.authoritative_unconfirmed', 'domain', $domainId, [
            'service_id' => $serviceId,
            'zone' => $zoneName,
        ]);
    }

    /** @param array<mixed> $job
     * @psalm-api Called by the queue worker after the enclosing writer commits.
     */
    public function handleZonePublication(array $job): void
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Authoritative DNS publication requires committed records.');
        }
        /** @var mixed $payload */
        $payload = $job['payload'] ?? null;
        if (!is_array($payload) || count($payload) !== 4
            || !is_int($payload['zone_id'] ?? null) || $payload['zone_id'] < 1
            || !is_int($payload['service_id'] ?? null) || $payload['service_id'] < 1
            || !is_int($payload['domain_id'] ?? null) || $payload['domain_id'] < 1
            || !is_string($payload['domain_name'] ?? null) || $payload['domain_name'] === '') {
            throw new RuntimeException('The DNS publication job has an invalid zone binding.');
        }
        $this->syncAuthoritativeZone($payload['zone_id'],$payload['service_id'],$payload['domain_id'],$payload['domain_name'],true);
    }

    /** @return list<array<string,mixed>>|null */
    private function committedPublicationRecords(PDO $pdo, int $zoneId, int $serviceId, int $domainId, string $domainName): ?array
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Authoritative DNS publication requires an independent committed read.');
        }
        // One consistent statement binds the names and owner to the same record snapshot.
        // It does not retain row locks while BIND reloads.
        $query = $pdo->prepare("SELECT z.zone_name,d.domain_name,r.type,r.host,r.value,r.priority,r.ttl
            FROM dns_zones z
            JOIN domains d ON d.id=z.domain_id AND d.service_id=z.service_id AND d.customer_id=z.customer_id
            JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
            LEFT JOIN dns_records r ON r.zone_id=z.id
            WHERE z.id=? AND z.service_id=? AND z.domain_id=?
              AND d.status IN ('pending_dns','dns_ready','ssl_active')");
        $query->execute([$zoneId,$serviceId,$domainId]);
        /** @var list<array<string,mixed>> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $first = $rows[0] ?? null;
        if ($first === null || $first['zone_name'] !== $domainName || $first['domain_name'] !== $domainName) {
            return null;
        }
        $records = [];
        foreach ($rows as $row) {
            if ($row['type'] === null) { continue; }
            unset($row['zone_name'],$row['domain_name']);
            $records[] = $row;
        }
        return $records;
    }

    private function matchesAuthoritativeTarget(PDO $pdo, int $zoneId, int $serviceId, int $domainId, string $domainName): bool
    {
        $query = $pdo->prepare(
            "SELECT z.zone_name,d.domain_name FROM dns_zones z
             JOIN domains d ON d.id=z.domain_id AND d.service_id=z.service_id AND d.customer_id=z.customer_id
             JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
             WHERE z.id=? AND z.service_id=? AND z.domain_id=?
                 AND d.status IN ('pending_dns','dns_ready','ssl_active')"
             . ($pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
        );
        $query->execute([$zoneId,$serviceId,$domainId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($row) && $row['zone_name'] === $domainName && $row['domain_name'] === $domainName;
    }

}
