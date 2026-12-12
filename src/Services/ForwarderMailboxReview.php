<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Saved evidence for a literal mailbox on this email service, never a delivery check.
 *
 * @psalm-api Instantiated by the server-rendered customer forwarder partial.
 */
final class ForwarderMailboxReview
{
    /**
     * @param array<mixed> $service
     * @return array<string,array{id:int,status:string}>
     * @psalm-api Used by the forwarder directory template.
     */
    public static function destinations(array $service): array
    {
        $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
        if (($service['service_type'] ?? null) !== 'email_service' || $serviceId === null
            || !is_array($service['mailboxes'] ?? null)) {
            return [];
        }

        $destinations = $seen = [];
        foreach ($service['mailboxes'] as $mailbox) {
            if (!is_array($mailbox) || CustomerSupportGrants::id($mailbox['service_id'] ?? null) !== $serviceId
                || ($id = CustomerSupportGrants::id($mailbox['id'] ?? null)) === null) {
                continue;
            }
            $address = is_string($mailbox['email_address'] ?? null) ? $mailbox['email_address'] : '';
            if (strlen($address) > 254 || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $parts = explode('@', $address);
            if (count($parts) !== 2 || BusinessEmailAddress::localAddress($parts[0], $parts[1]) !== $address) {
                continue;
            }
            if (isset($seen[$address])) {
                unset($destinations[$address]);
                continue;
            }
            $seen[$address] = true;
            $status = match (true) {
                !empty($mailbox['service_hold']) => 'On hold',
                MailboxStatusPolicy::serviceBlocksActivation($service) =>
                    in_array($service['status'] ?? null, ['active','suspended','suspending'], true) ? 'On hold' : 'Email service not active',
                default => match ($mailbox['status'] ?? null) {
                    'active' => 'Active on record',
                    'queued' => 'Queued for setup',
                    'failed' => 'Setup failed',
                    'suspended' => 'Suspended',
                    default => 'Status unavailable',
                },
            };
            $destinations[$address] = ['id' => $id, 'status' => $status];
        }
        return $destinations;
    }
}
