<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Read-only inventory of saved zone bindings and address records, not live DNS validation.
 * @psalm-api CLI entry point in bin/dns-publication-inventory.php.
 */
final class AuthoritativeDnsInventory
{
    /**
     * @return array{zones_scanned:int,next_after_zone_id:int|null,findings:list<array{zone_id:int,domain_id:int,record_id:int|null,issue:string}>}
     */
    public function page(PDO $db, int $afterZone, int $limit = 100): array
    {
        $limit = max(1, min(100, $limit));
        $fetch = $limit + 1;
        $query = $db->prepare(
            "SELECT z.id AS zone_id, z.domain_id, z.customer_id, z.service_id, z.zone_name, d.id AS saved_domain_id,
                    d.domain_name, d.customer_id AS domain_customer_id, d.service_id AS domain_service_id,
                    s.customer_id AS service_customer_id, s.service_type, d.dns_target
               FROM dns_zones z
               LEFT JOIN domains d ON d.id=z.domain_id
               LEFT JOIN services s ON s.id=z.service_id
              WHERE z.id > :after_zone
              ORDER BY z.id ASC LIMIT $fetch"
        );
        $query->bindValue(':after_zone', max(0, $afterZone), PDO::PARAM_INT);
        $query->execute();
        $zones = $query->fetchAll(PDO::FETCH_ASSOC);
        $more = count($zones) > $limit;
        $zones = array_slice($zones, 0, $limit);

        $findings = [];
        $last = null;
        $records = $db->prepare("SELECT id,type,value FROM dns_records WHERE zone_id=:zone AND type IN ('A','AAAA') ORDER BY id ASC");
        foreach ($zones as $zone) {
            $zoneId = (int) $zone['zone_id'];
            $domainId = (int) $zone['domain_id'];
            $last = $zoneId;
            if ($zone['saved_domain_id'] === null
                || (int) $zone['domain_customer_id'] !== (int) $zone['customer_id']
                || (int) $zone['domain_service_id'] !== (int) $zone['service_id']
                || (int) $zone['service_customer_id'] !== (int) $zone['customer_id']
                || $zone['domain_name'] !== $zone['zone_name']) {
                $findings[] = $this->finding($zoneId, $domainId, null, 'zone_binding_mismatch');
            }
            if ($zone['service_type'] === 'website_hosting' && $zone['dns_target'] !== null && $zone['dns_target'] !== '') {
                $this->addAddressFinding($findings, $zoneId, $domainId, null, 'website_target', 'A', $zone['dns_target']);
            }
            $records->execute(['zone' => $zoneId]);
            while (($record = $records->fetch(PDO::FETCH_ASSOC)) !== false) {
                $this->addAddressFinding($findings, $zoneId, $domainId, (int) $record['id'], 'address_record',
                    (string) $record['type'], $record['value']);
            }
            $records->closeCursor();
        }

        return ['zones_scanned' => count($zones), 'next_after_zone_id' => $more ? $last : null, 'findings' => $findings];
    }

    /**
     * @param list<array{zone_id:int,domain_id:int,record_id:int|null,issue:string}> $findings
     */
    private function addAddressFinding(array &$findings, int $zone, int $domain, ?int $record, string $prefix, string $type, mixed $value): void
    {
        $value = is_string($value) ? trim($value) : '';
        if (filter_var($value, FILTER_VALIDATE_IP, $type === 'A' ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6) === false) {
            $findings[] = $this->finding($zone, $domain, $record, $prefix . '_invalid');
            return;
        }
        $packed = inet_pton($value);
        if ($packed === false) {
            $findings[] = $this->finding($zone, $domain, $record, $prefix . '_invalid');
            return;
        }
        $documentation = strlen($packed) === 4
            ? in_array(bin2hex(substr($packed, 0, 3)), ['c00002', 'c63364', 'cb0071'], true)
            : bin2hex(substr($packed, 0, 4)) === '20010db8';
        $unspecifiedOrLoopback = strlen($packed) === 4
            ? in_array(ord($packed[0]), [0, 127], true)
            : in_array(bin2hex($packed), [str_repeat('0', 32), str_repeat('0', 31) . '1'], true);
        if ($documentation || $unspecifiedOrLoopback) {
            $findings[] = $this->finding($zone, $domain, $record, $prefix . '_placeholder_or_local_only');
        }
    }

    /** @return array{zone_id:int,domain_id:int,record_id:int|null,issue:string} */
    private function finding(int $zone, int $domain, ?int $record, string $issue): array
    {
        return ['zone_id' => $zone, 'domain_id' => $domain, 'record_id' => $record, 'issue' => $issue];
    }
}
