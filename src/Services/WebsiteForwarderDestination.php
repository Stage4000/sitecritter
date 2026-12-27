<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;

final class WebsiteForwarderDestination
{
    /** Create a linked alias only if its exact target and both domains still qualify in the primary statement. */
    public static function insert(PDO $pdo, int $customerId, int $emailServiceId, int $sourceDomainId, string $source, string $destination): int
    {
        $sourceParts = explode('@', $source);
        $targetParts = explode('@', $destination);
        if ($source === $destination || count($sourceParts) !== 2 || count($targetParts) !== 2
            || BusinessEmailAddress::localAddress($sourceParts[0], $sourceParts[1]) !== $source
            || BusinessEmailAddress::localAddress($targetParts[0], $targetParts[1]) !== $destination) {
            throw new DomainException('Choose a different active inbox on this email service.');
        }
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $exact = static fn (string $name): string => $mysql ? 'BINARY ' . $name : $name . ' COLLATE BINARY';
        $statement = $pdo->prepare("INSERT INTO mail_forwarders
            (service_id, domain_id, source_address, destination_address, status, created_at, updated_at)
            SELECT e.id, sd.id, ?, m.email_address, 'active', NOW(), NOW()
            FROM services e
            JOIN services h ON h.id=e.parent_service_id AND h.customer_id=e.customer_id
            JOIN domains sd ON sd.id=? AND sd.service_id=h.id AND sd.customer_id=h.customer_id
            JOIN mailboxes m ON m.service_id=e.id AND " . $exact('m.email_address') . " = ?
            JOIN domains td ON td.id=m.domain_id AND td.service_id=h.id AND td.customer_id=h.customer_id
            WHERE e.id=? AND e.customer_id=?
            AND e.service_type='email_service' AND e.status='active' AND e.parent_hold_service_id IS NULL
            AND LENGTH(TRIM(COALESCE(e.suspension_reason,'')))=0
            AND h.service_type='website_hosting' AND h.status='active' AND h.parent_hold_service_id IS NULL
            AND LENGTH(TRIM(COALESCE(h.suspension_reason,'')))=0
            AND " . $exact('sd.domain_name') . " = ? AND " . $exact('td.domain_name') . " = ? AND " . $exact('m.local_part') . " = ?
            AND sd.status IN ('dns_ready','ssl_active','active') AND td.status IN ('dns_ready','ssl_active','active')
            AND m.status='active' AND m.service_hold=0 AND m.provisioned_at IS NOT NULL
            AND m.mailbox_path IS NOT NULL AND m.mailbox_path<>'' AND m.quota_mb>0
            AND NOT EXISTS (SELECT 1 FROM mailboxes overlap WHERE overlap.email_address = ?)
            AND NOT EXISTS (SELECT 1 FROM mail_forwarders hop WHERE hop.source_address = m.email_address AND hop.status='active')");
        if ($statement === false || !$statement->execute([$source,$sourceDomainId,$destination,$emailServiceId,$customerId,
            $sourceParts[1],$targetParts[1],$targetParts[0],$source]) || $statement->rowCount() !== 1) {
            throw new DomainException('Choose an available forwarding address and an active inbox on this email service.');
        }
        return (int) $pdo->lastInsertId();
    }

    /**
     * Options for the server-rendered customer service template.
     * @param array<mixed> $service
     * @return list<string>
     * @psalm-api
     */
    public static function savedOptions(array $service): array
    {
        if (($service['service_type'] ?? null) !== 'email_service' || ($service['status'] ?? null) !== 'active'
            || (int) ($service['parent_service_id'] ?? 0) < 1 || self::hasRecordedHold($service)) {
            return [];
        }
        $parent = $service['parent_service'] ?? null;
        $parentId = (int) ($service['parent_service_id'] ?? 0);
        if (!is_array($parent) || (int) ($parent['id'] ?? 0) !== $parentId
            || (int) ($parent['customer_id'] ?? 0) !== (int) ($service['customer_id'] ?? 0)
            || ($parent['service_type'] ?? null) !== 'website_hosting' || ($parent['status'] ?? null) !== 'active'
            || self::hasRecordedHold($parent)) {
            return [];
        }
        $blocked = [];
        foreach (array_filter((array) ($service['mail_forwarders'] ?? []), 'is_array') as $forwarder) {
            if (($forwarder['status'] ?? null) === 'active' && is_string($forwarder['source_address'] ?? null)) {
                $blocked[strtolower($forwarder['source_address'])] = true;
            }
        }
        $domains = [];
        foreach (array_filter((array) ($service['domains'] ?? []), 'is_array') as $domain) {
            if (in_array($domain['status'] ?? null, ['dns_ready','ssl_active','active'], true)
                && is_string($domain['domain_name'] ?? null)) {
                $domains[(int) ($domain['id'] ?? 0)] = $domain['domain_name'];
            }
        }
        $choices = [];
        foreach (array_filter((array) ($service['mailboxes'] ?? []), 'is_array') as $mailbox) {
            if (($mailbox['status'] ?? null) !== 'active' || !empty($mailbox['service_hold'])
                || empty($mailbox['provisioned_at']) || empty($mailbox['mailbox_path']) || (int) ($mailbox['quota_mb'] ?? 0) < 1
                || (int) ($mailbox['service_id'] ?? 0) !== (int) ($service['id'] ?? 0)
                || !is_string($mailbox['email_address'] ?? null) || !is_string($mailbox['local_part'] ?? null)) {
                continue;
            }
            $name = BusinessEmailAddress::localAddress($mailbox['local_part'], $domains[(int) ($mailbox['domain_id'] ?? 0)] ?? null);
            if ($name !== null && $name === $mailbox['email_address'] && !isset($blocked[$name])) {
                $choices[$name] = $name;
            }
        }
        ksort($choices, SORT_STRING);
        return array_values($choices);
    }
    /**
     * A saved forwarder can be changed only to another eligible inbox.
     * The mutation still rechecks ownership, domain state and the saved destination.
     * @param array<mixed> $service
     * @param array<mixed> $forwarder
     * @return list<string>
     * @psalm-api Used by the customer forwarder directory.
     */
    public static function replacementOptions(array $service, array $forwarder): array
    {
        $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
        $source = $forwarder['source_address'] ?? null;
        $current = $forwarder['destination_address'] ?? null;
        if ($serviceId === null || CustomerSupportGrants::id($forwarder['service_id'] ?? null) !== $serviceId
            || CustomerSupportGrants::id($forwarder['id'] ?? null) === null
            || !in_array($forwarder['status'] ?? null, ['active', 'paused'], true)
            || !is_string($source) || !is_string($current)) {
            return [];
        }

        $domainId = CustomerSupportGrants::id($forwarder['domain_id'] ?? null);
        $sourceReady = false;
        foreach (array_filter((array) ($service['domains'] ?? []), 'is_array') as $domain) {
            if ($domainId !== null && CustomerSupportGrants::id($domain['id'] ?? null) === $domainId
                && in_array($domain['status'] ?? null, ['dns_ready', 'ssl_active', 'active'], true)
                && is_string($domain['domain_name'] ?? null)
                && str_ends_with($source, '@' . $domain['domain_name'])) {
                $sourceReady = true;
                break;
            }
        }
        if (!$sourceReady) {
            return [];
        }

        return array_values(array_filter(self::savedOptions($service),
            static fn (string $address): bool => strcasecmp($address, $source) !== 0
                && strcasecmp($address, $current) !== 0));
    }

    /** @param array<mixed> $service */
    private static function hasRecordedHold(array $service): bool
    {
        return ($service['parent_hold_service_id'] ?? null) !== null
            || (isset($service['suspension_reason']) && (!is_string($service['suspension_reason'])
                || trim($service['suspension_reason'], ' ') !== ''));
    }
}
