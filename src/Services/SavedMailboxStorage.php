<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/** Saved usage only. No network, files, credentials, or enforcement. */
final class SavedMailboxStorage
{
    /** @var string */
    private const AUTHORITY = "
        FROM mailboxes m
        JOIN services e ON e.id=m.service_id AND e.service_type='email_service'
        JOIN customers owner ON owner.id=e.customer_id AND owner.status='active'
        JOIN services h ON h.id=e.parent_service_id AND h.customer_id=e.customer_id AND h.service_type='website_hosting'
        JOIN domains d ON d.id=m.domain_id AND d.service_id=h.id AND d.customer_id=h.customer_id ";
    /** @var string */
    private const CURRENT = "
        WHERE e.id=:service AND e.customer_id=:customer
          AND e.status='active' AND e.parent_hold_service_id IS NULL
          AND (e.suspension_reason IS NULL OR e.suspension_reason='')
          AND h.status='active' AND h.parent_hold_service_id IS NULL
          AND (h.suspension_reason IS NULL OR h.suspension_reason='')
          AND d.status IN ('dns_ready','ssl_active','active')
          AND HEX(SUBSTRING_INDEX(m.email_address,'@',-1))=HEX(d.domain_name)
          AND m.status='active' AND m.service_hold=0 AND m.provisioned_at IS NOT NULL
          AND m.mailbox_path IS NOT NULL AND m.mailbox_path<>''";
    /** @var string */
    private const BINDING = "SHA2(CONCAT(m.email_address, CHAR(10), m.mailbox_path), 256)";

    public function __construct(private readonly PDO $db) {}

    /** @return array<int,array{usedBytes:int,limitBytes:int,observedAt:string,stale:bool,capacityWarning: 'near'|'reached'|null}> */
    public function read(int $customer, int $service, DateTimeImmutable $now): array
    {
        if ($customer < 1 || $service < 1) { return []; }
        $sql = 'SELECT m.id,m.quota_mb,r.usage_kib,r.limit_kib,r.observed_at ' . self::AUTHORITY
            . 'JOIN mailbox_storage_observations r ON r.mailbox_id=m.id AND r.service_id=e.id AND r.customer_id=e.customer_id
               AND r.domain_id=d.id AND r.provisioned_at=m.provisioned_at AND HEX(r.provisioning_key)=HEX(' . self::BINDING . ')'
            . self::CURRENT . ' ORDER BY m.id LIMIT 1001';
        $query = $this->db->prepare($sql);
        $query->execute(['service'=>$service,'customer'=>$customer]);
        /** @var list<array{id:int|string,quota_mb:int|string,usage_kib:int|string,limit_kib:int|string,observed_at:string}> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 1000) { return []; }
        $values = [];
        foreach ($rows as $row) {
            $sample = MailboxStorageObservation::validate($row['usage_kib'],$row['limit_kib'],$row['observed_at'],(int)$row['quota_mb'],$now);
            if ($sample !== null) {
                $values[(int)$row['id']] = $sample + ['capacityWarning'=>MailboxStorageObservation::capacityWarning($sample)];
            }
        }
        return $values;
    }

    /**
     * The trusted collector reserves the identity before measuring quota.
     * @psalm-api Called by the standalone local CLI outside static scan paths.
     * @return array{mailbox_id:int,domain_id:int,provisioned_at:string,provisioning_key:string,quota_mib:int}|null
     */
    public function binding(int $customer, int $service, int $mailbox): ?array
    {
        $query = $this->db->prepare('SELECT m.id, d.id AS domain_id,m.provisioned_at,m.quota_mb,'
            . self::BINDING . ' AS provisioning_key ' . self::AUTHORITY . self::CURRENT . ' AND m.id=:mailbox');
        $query->execute(['service'=>$service,'customer'=>$customer,'mailbox'=>$mailbox]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : ['mailbox_id'=>(int)$row['id'],'domain_id'=>(int)$row['domain_id'],
            'provisioned_at'=>(string)$row['provisioned_at'],'provisioning_key'=>(string)$row['provisioning_key'],'quota_mib'=>(int)$row['quota_mb']];
    }

    /**
     * Single statement compare-and-write; an older or equal measurement cannot replace a newer one.
     * @psalm-api Called by the standalone local CLI outside static scan paths.
     * @param array<mixed> $input
     * @return 'saved'|'unchanged'
     */
    public function record(int $customer, int $service, array $input, DateTimeImmutable $now): string
    {
        $keys = array_keys($input); sort($keys);
        $mailbox = $input['mailbox_id'] ?? null;
        $epoch = $input['provisioned_at'] ?? null;
        $binding = $input['provisioning_key'] ?? null;
        $domain = $input['domain_id'] ?? null;
        $quota = $input['quota_mib'] ?? null;
        $observation = $input['observed_at'] ?? null;
        $used = $input['usage_kib'] ?? null;
        $limit = $input['limit_kib'] ?? null;
        $provisioned = SavedTimestamp::parse($epoch);
        $stamp = SavedTimestamp::parse($observation);
        if ($keys !== ['domain_id','limit_kib','mailbox_id','observed_at','provisioned_at','provisioning_key','quota_mib','usage_kib']
            || !is_int($mailbox) || $mailbox < 1 || !is_int($domain) || $domain < 1
            || !is_string($binding) || preg_match('/\A[a-f0-9]{64}\z/D',$binding)!==1
            || !is_string($epoch) || $provisioned === null || $provisioned->format('Y-m-d H:i:s') !== $epoch
            || !is_string($observation) || $stamp === null || $stamp->format('Y-m-d\TH:i:s\Z') !== $observation
            || $stamp < $provisioned || !is_int($quota) || !is_int($used) || !is_int($limit)
            || MailboxStorageObservation::validate($used,$limit,$observation,$quota,$now)===null) {
            throw new RuntimeException('The measurement could not be verified.');
        }

        $query = $this->db->prepare("INSERT INTO mailbox_storage_observations
            (mailbox_id,service_id,customer_id,domain_id,provisioned_at,provisioning_key,observed_at,usage_kib,limit_kib)
            SELECT m.id,e.id,e.customer_id,d.id,m.provisioned_at," . self::BINDING . ",:observed,:used,:lim " . self::AUTHORITY . self::CURRENT
            . " AND m.id=:mailbox AND d.id=:domain AND m.provisioned_at=:epoch AND m.quota_mb=:quota AND HEX(" . self::BINDING . ")=HEX(:binding)
            ON DUPLICATE KEY UPDATE
                service_id=IF(VALUES(observed_at)>mailbox_storage_observations.observed_at, VALUES(service_id),mailbox_storage_observations.service_id),
                customer_id=IF(VALUES(observed_at)>mailbox_storage_observations.observed_at, VALUES(customer_id),mailbox_storage_observations.customer_id),
                domain_id=IF(VALUES(observed_at)>mailbox_storage_observations.observed_at, VALUES(domain_id),mailbox_storage_observations.domain_id),
                provisioned_at=IF(VALUES(observed_at)>mailbox_storage_observations.observed_at, VALUES(provisioned_at),mailbox_storage_observations.provisioned_at),
                provisioning_key=IF(VALUES(observed_at)>mailbox_storage_observations.observed_at, VALUES(provisioning_key),mailbox_storage_observations.provisioning_key),
                usage_kib=IF(VALUES(observed_at)>mailbox_storage_observations.observed_at, VALUES(usage_kib),mailbox_storage_observations.usage_kib),
                limit_kib=IF(VALUES(observed_at)>mailbox_storage_observations.observed_at, VALUES(limit_kib),mailbox_storage_observations.limit_kib),
                observed_at=GREATEST(mailbox_storage_observations.observed_at,VALUES(observed_at))");
        $query->execute(['observed'=>$stamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),'used'=>$used,
            'lim'=>$limit,'service'=>$service,'customer'=>$customer,'mailbox'=>$mailbox,'domain'=>$domain,
            'epoch'=>$epoch,'quota'=>$quota,'binding'=>$binding]);
        return $query->rowCount() > 0 ? 'saved' : 'unchanged';
    }
}
