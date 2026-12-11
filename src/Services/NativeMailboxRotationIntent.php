<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** Database-only handoff inside the existing mailbox password transaction; no daemon calls.
 * @psalm-api Invoked by the opt-in mailbox password rotation path.
 */
final class NativeMailboxRotationIntent
{
    public static function record(PDO $pdo, int $customer, int $service, int $mailbox): void
    {
        if (min($customer,$service,$mailbox) < 1 || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || !$pdo->inTransaction()) {
            throw new RuntimeException('Native mailbox rotation requires an active, transactional rotation.');
        }
        $table = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND ENGINE='InnoDB' AND TABLE_NAME='mailbox_session_rotation_intents'");
        if ($table === false || (int)$table->fetchColumn() !== 1) {
            throw new RuntimeException('Native mailbox session rotation could not be recorded.');
        }
        $lookup = $pdo->prepare("SELECT m.native_session_generation,m.local_part,m.email_address,m.provisioned_at,d.id AS domain_id,d.domain_name
            FROM mailboxes m JOIN services e ON e.id=m.service_id
            JOIN services h ON h.id=e.parent_service_id AND h.customer_id=e.customer_id
            JOIN domains d ON d.id=m.domain_id AND d.service_id=h.id AND d.customer_id=h.customer_id
            WHERE m.id=? AND e.id=? AND e.customer_id=? AND e.service_type='email_service'
              AND h.service_type='website_hosting' LIMIT 1 FOR UPDATE");
        $lookup->execute([$mailbox,$service,$customer]);
        $row = $lookup->fetch(PDO::FETCH_ASSOC);
        $generation = CustomerSupportGrants::id($row['native_session_generation'] ?? null);
        $domain = CustomerSupportGrants::id($row['domain_id'] ?? null);
        if (!is_array($row) || !is_string($row['local_part'] ?? null) || !is_string($row['email_address'] ?? null)
            || BusinessEmailAddress::localAddress($row['local_part'],$row['domain_name'] ?? null) !== $row['email_address']
            || $domain === null || $generation === null || $generation >= PHP_INT_MAX) {
            throw new RuntimeException('Native mailbox session rotation could not be bound to this mailbox.');
        }
        if (($row['provisioned_at'] ?? null) === null) {
            // A mailbox that has never provisioned cannot have an admitted native
            // session. Preserve ordinary initial-password setup without an intent.
            return;
        }
        $advance = $pdo->prepare('UPDATE mailboxes SET native_session_generation=?
            WHERE id=? AND service_id=? AND native_session_generation=?');
        $advance->execute([$generation+1,$mailbox,$service,$generation]);
        if ($advance->rowCount() !== 1) {
            throw new RuntimeException('Native mailbox session rotation could not be confirmed.');
        }
        $save = $pdo->prepare('INSERT INTO mailbox_session_rotation_intents
            (mailbox_id,generation,customer_id,email_service_id,domain_id,recorded_at)
            VALUES (?,?,?,?,?,UTC_TIMESTAMP())');
        $save->execute([$mailbox,$generation,$customer,$service,$domain]);
        if ($save->rowCount() !== 1) {
            throw new RuntimeException('Native mailbox session rotation could not be recorded.');
        }
    }
}
