<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** @psalm-api Private local preview; not an authentication or disconnect authority. */
final class NativeMailboxHeldSessionLookup
{
    public function __construct(private readonly PDO $primary)
    {
    }

    /** @return array{customerId:int,serviceId:int,mailboxId:int,recipient:string}|null */
    public function plan(int $customer, int $service, int $mailbox, string $expected): ?array
    {
        if (min($customer,$service,$mailbox) < 1 || strlen($expected) > 254) {
            return null;
        }
        $pair = explode('@',$expected,2);
        if (count($pair) !== 2 || BusinessEmailAddress::localAddress($pair[0],$pair[1]) !== $expected) {
            return null;
        }
        if ($this->primary->inTransaction()) {
            throw new RuntimeException('A new primary read is required to review the current mailbox hold.');
        }

        $query = $this->primary->prepare("SELECT m.email_address,m.local_part,d.domain_name
            FROM mailboxes m JOIN services e ON e.id=m.service_id
            JOIN services h ON h.id=e.parent_service_id AND h.customer_id=e.customer_id
            JOIN domains d ON d.id=m.domain_id AND d.service_id=h.id AND d.customer_id=h.customer_id
            WHERE m.id=? AND e.id=? AND e.customer_id=? AND e.service_type='email_service'
              AND h.service_type='website_hosting' AND m.status='suspended' AND m.service_hold=1
              AND m.provisioned_at IS NOT NULL LIMIT 2");
        if ($query === false || !$query->execute([$mailbox,$service,$customer])) {
            throw new RuntimeException('Current mailbox hold could not be reviewed.');
        }
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $state = $query->errorCode();
        if ($state !== null && $state !== '00000') {
            throw new RuntimeException('Current mailbox hold could not be reviewed.');
        }
        $record = count($rows) === 1 ? $rows[0] : null;
        if ($record === null || !is_string($record['local_part'] ?? null)
            || BusinessEmailAddress::localAddress($record['local_part'],$record['domain_name'] ?? null) !== $expected
            || ($record['email_address'] ?? null) !== $expected) {
            return null;
        }
        return ['customerId'=>$customer,'serviceId'=>$service,'mailboxId'=>$mailbox,'recipient'=>$expected];
    }
}
