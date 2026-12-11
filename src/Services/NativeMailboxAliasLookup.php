<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Resolve one saved local alias to an eligible inbox on the same email service.
 * No external forwarding, cache, daemon registration or credentials.
 *
 * @psalm-api Used by the private mailbox recipient preview.
 */
final class NativeMailboxAliasLookup
{
    public function __construct(private readonly PDO $primary)
    {
    }

    /** @return array{relativeMaildir:string,quotaMb:int}|null */
    public function plan(string $address, int $customerId, int $serviceId): ?array
    {
        $alias = self::addressParts($address);
        if ($alias === null || $customerId < 1 || $serviceId < 1) {
            return null;
        }
        if ($this->primary->inTransaction()) {
            throw new RuntimeException('Mailbox alias authority requires a fresh primary statement.');
        }

        // Resolve and authorize both sides in one snapshot. Even a held inbox
        // at the source address is ambiguous; never deliver around its hold.
        $lookup = $this->primary->prepare(
            "SELECT f.source_address, f.destination_address, source.domain_name AS source_host,
                    target.domain_name AS target_host, m.email_address, m.local_part, m.quota_mb
             FROM mail_forwarders f
             JOIN services e ON e.id = f.service_id AND e.customer_id = :customer
             JOIN services h ON h.id = e.parent_service_id AND h.customer_id = e.customer_id
             JOIN customers account ON account.id=e.customer_id AND account.status='active'
             JOIN domains source ON source.id = f.domain_id AND source.service_id = h.id AND source.customer_id = h.customer_id
             JOIN mailboxes m ON m.email_address = f.destination_address AND m.service_id = e.id
             JOIN domains target ON target.id = m.domain_id AND target.service_id = h.id AND target.customer_id = h.customer_id
             WHERE f.source_address = :alias AND f.status = 'active' AND e.id = :service
               AND e.service_type = 'email_service' AND e.status = 'active' AND e.parent_hold_service_id IS NULL
               AND (e.suspension_reason IS NULL OR e.suspension_reason = '')
               AND h.service_type = 'website_hosting' AND h.status = 'active' AND h.parent_hold_service_id IS NULL
               AND (h.suspension_reason IS NULL OR h.suspension_reason = '')
               AND source.status IN ('dns_ready', 'ssl_active', 'active')
               AND target.status IN ('dns_ready', 'ssl_active', 'active')
               AND m.status = 'active' AND m.service_hold = 0 AND m.provisioned_at IS NOT NULL
               AND m.mailbox_path IS NOT NULL AND m.mailbox_path <> ''
               AND NOT EXISTS (SELECT 1 FROM mailboxes overlap WHERE overlap.email_address = f.source_address)
               AND NOT EXISTS (SELECT 1 FROM mail_forwarders hop WHERE hop.source_address = f.destination_address AND hop.status = 'active')
             LIMIT 2"
        );
        if ($lookup === false || !$lookup->execute(['alias' => $alias[0] . '@' . $alias[1], 'customer' => $customerId, 'service' => $serviceId])) {
            throw new RuntimeException('Mailbox alias authority is unavailable.');
        }
        $row = $lookup->fetch(PDO::FETCH_ASSOC);
        $extra = $row !== false ? $lookup->fetch(PDO::FETCH_ASSOC) : false;
        $state = $lookup->errorCode();
        if ($state !== null && $state !== '00000') {
            throw new RuntimeException('Mailbox alias authority is unavailable.');
        }
        if (!is_array($row) || $extra !== false || $row['source_address'] !== $alias[0] . '@' . $alias[1]
            || $row['source_host'] !== $alias[1] || $row['destination_address'] !== $row['email_address']
            || !is_string($row['destination_address'])) {
            return null;
        }

        $target = self::addressParts($row['destination_address']);
        $quota = filter_var($row['quota_mb'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($target === null || $row['destination_address'] !== $target[0] . '@' . $target[1]
            || $row['target_host'] !== $target[1] || $row['local_part'] !== $target[0] || $quota === false) {
            return null;
        }
        return [
            'relativeMaildir' => 'service-' . $serviceId . '/domains/' . $target[1] . '/mailboxes/' . $target[0] . '/Maildir',
            'quotaMb' => $quota,
        ];
    }

    /** @return array{string,string}|null */
    private static function addressParts(string $address): ?array
    {
        if (strlen($address) > 254 || preg_match('/\A([a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?)@([a-z0-9.-]+)\z/iD', $address, $parts) !== 1
            || !str_contains($parts[2], '.') || filter_var($address, FILTER_VALIDATE_EMAIL) === false
            || filter_var($parts[2], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return null;
        }
        return [strtolower($parts[1]), strtolower($parts[2])];
    }
}
