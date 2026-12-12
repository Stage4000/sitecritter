<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

/** @psalm-api Reached from the CLI worker through JobQueue::fail. */
final class MailboxProvisioningFailureNotice
{
    // Apply the same registered authority at both queue and transport claim.
    // These are nonlocking reads inside the existing attempt transactions.
    public const SERVICE_AVAILABLE_SQL = " AND s.status='active' AND s.parent_hold_service_id IS NULL
        AND TRIM(COALESCE(s.suspension_reason,''))=''
        AND (s.parent_service_id IS NULL OR EXISTS (
            SELECT 1 FROM services host WHERE host.id=s.parent_service_id AND host.customer_id=s.customer_id
            AND host.service_type='website_hosting' AND host.status='active' AND host.parent_hold_service_id IS NULL
            AND TRIM(COALESCE(host.suspension_reason,''))=''
        ))";

    public function __construct(private readonly Application $app)
    {
    }

    /**
     * Run in JobQueue's terminal attempt transaction, never on a scheduled retry.
     * The attempt fence makes the update and notification admission one result.
     */
    public function queueForFailedJob(mixed $payloadJson): void
    {
        /** @var mixed $payload */
        $payload = is_string($payloadJson) ? json_decode($payloadJson, true, 16) : null;
        $mailboxId = is_array($payload) ? CustomerSupportGrants::id($payload['mailbox_id'] ?? null) : null;
        if ($mailboxId === null) {
            return;
        }

        // This is a read, not a mailbox mutation. Do not acquire service locks
        // after locking the job; mail provisioning takes service locks first.
        $lookup = $this->app->db()->prepare("SELECT m.email_address, d.domain_name, s.id AS service_id, s.customer_id
            FROM mailboxes m JOIN services s ON s.id=m.service_id
            JOIN domains d ON d.id=m.domain_id AND d.customer_id=s.customer_id
                AND d.service_id=COALESCE(s.parent_service_id,s.id)
            WHERE m.id=:mailbox AND m.status='failed' AND m.provisioned_at IS NULL AND m.service_hold=0
              AND s.service_type='email_service'" . self::SERVICE_AVAILABLE_SQL . ' LIMIT 1');
        $lookup->execute(['mailbox' => $mailboxId]);
        $row = $lookup->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return;
        }
        $address = $row['email_address'] ?? null;
        $owner = CustomerSupportGrants::id($row['customer_id'] ?? null);
        $service = CustomerSupportGrants::id($row['service_id'] ?? null);
        if ($owner === null || $service === null || !is_string($address) || strlen($address) > 254
            || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $at = strrpos($address, '@');
        if ($at === false || substr($address, $at + 1) !== ($row['domain_name'] ?? null)) {
            return;
        }
        $this->app->notifications()->notifyCustomer(
            $owner,
            'email.mailbox_failed',
            'Mailbox setup failed',
            'We could not finish setting up ' . $address . ' on the final attempt. Contact support if the mailbox is still unavailable.',
            ['email_address' => $address, 'mailbox_id' => $mailboxId, 'service_id' => $service],
        );
    }
}
