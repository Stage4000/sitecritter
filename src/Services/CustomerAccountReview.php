<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/** Read within the authorized customer's snapshot. Recorded history never proves restore or live access. */
final class CustomerAccountReview
{
    private const PAGE_SIZE = 8;

    // Inboxes and forwarding rules must belong to the email service AND a domain on its owned hosting parent.
    // Include paused accounts here. Their saved data still needs a decision.
    private const EMAIL_SCOPE = "
        JOIN services e ON e.id=m.service_id AND e.service_type='email_service'
        JOIN services h ON h.id=e.parent_service_id AND h.customer_id=e.customer_id AND h.service_type='website_hosting'
            AND h.parent_service_id IS NULL
        JOIN domains d ON d.id=m.domain_id AND d.service_id=h.id AND d.customer_id=h.customer_id ";
    private const INBOXES = ' FROM mailboxes m' . self::EMAIL_SCOPE;
    private const FORWARDERS = ' FROM mail_forwarders m' . self::EMAIL_SCOPE;

    /** @return array<string,mixed> */
    public static function read(PDO $db, int $customer, mixed $requestedPage): array
    {
        if ($customer < 1 || !$db->inTransaction()) {
            throw new RuntimeException('Missing customer snapshot.');
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $counts = $db->prepare("SELECT
            (SELECT COUNT(*) FROM services WHERE customer_id=?) AS services,
            (SELECT COUNT(*) FROM services WHERE customer_id=? AND service_type='website_hosting') AS sites,
            (SELECT COUNT(*) FROM domains d JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
                WHERE s.customer_id=? AND s.service_type='website_hosting' AND TRIM(d.domain_name)<>'') AS domains,
            (SELECT COUNT(*)" . self::INBOXES . "WHERE e.customer_id=?) AS inboxes,
            (SELECT COUNT(*) FROM subscriptions sub JOIN services s ON s.id=sub.service_id AND s.customer_id=sub.customer_id
                WHERE s.customer_id=?) AS subscriptions,
            (SELECT COUNT(*) FROM orders WHERE customer_id=? AND status IN ('pending','unpaid','overdue')) AS orders,
            (SELECT COUNT(*) FROM invoices i JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                WHERE i.customer_id=? AND i.status IN ('unpaid','overdue')) AS invoices");
        $counts->execute(array_fill(0, 7, $customer));
        /** @var array<string,int|string>|false $row */
        $row = $counts->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('Account totals unavailable.');
        }
        $totals = array_map('intval', $row);
        $last = max(1, (int) ceil($totals['services'] / self::PAGE_SIZE));
        $requested = filter_var($requestedPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = min($last, $requested ?: 1);

        // Keep currencies and invoice numbers separate. An open record alone cannot establish an amount payable.
        $open = $db->prepare("SELECT i.id, i.total_amount, i.currency, i.due_at, i.status
            FROM invoices i JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
            WHERE i.customer_id=? AND i.status IN ('unpaid','overdue')
            ORDER BY i.due_at, i.id LIMIT 4");
        $open->execute([$customer]);
        $invoices = $open->fetchAll(PDO::FETCH_ASSOC);

        return [
            'asOf' => $now->format('j M Y, H:i \U\T\C'),
            'totals' => $totals,
            'invoices' => $invoices,
            'services' => self::services($db, $customer, ($page - 1) * self::PAGE_SIZE, $now),
            'page' => $page,
            'last' => $last,
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function services(PDO $db, int $customer, int $offset, DateTimeImmutable $now): array
    {
        // Select one bounded page before reading its related records. No paths, credentials or mailbox content.
        $statement = $db->prepare("SELECT s.id, s.name, s.service_type, s.status,
                CASE WHEN s.parent_hold_service_id IS NOT NULL OR NULLIF(TRIM(s.suspension_reason),'') IS NOT NULL
                    THEN 1 ELSE 0 END AS held, parent.id AS parent_id, parent.name AS parent_name,
                sub.status AS subscription_status, sub.next_invoice_at, s.purchased_mailbox_slots,
                sub.billing_model, sub.billing_unit_amount, sub.billing_quantity, sub.billing_interval,
                sub.interval_count, sub.current_amount, sub.currency,
                (SELECT COUNT(*) FROM services child WHERE child.parent_service_id=s.id
                    AND child.customer_id=s.customer_id AND child.service_type='email_service') AS email_services,
                (SELECT COUNT(*) FROM domains d WHERE d.service_id=s.id AND d.customer_id=s.customer_id
                    AND TRIM(d.domain_name)<>'') AS domains,
                (SELECT COUNT(*)" . self::INBOXES . "WHERE e.customer_id=s.customer_id
                    AND (h.id=s.id OR e.id=s.id)) AS inboxes,
                (SELECT COUNT(*)" . self::FORWARDERS . "WHERE e.customer_id=s.customer_id
                    AND (h.id=s.id OR e.id=s.id)) AS forwarders,
                b.id AS backup_id, b.created_at, b.completed_at,
                CASE WHEN LENGTH(b.content_summary_json)<=16384 THEN b.content_summary_json END AS summary
            FROM (SELECT id, name, customer_id, service_type, parent_service_id, status, parent_hold_service_id,
                    suspension_reason, purchased_mailbox_slots
                FROM services WHERE customer_id=? ORDER BY id LIMIT " . self::PAGE_SIZE . " OFFSET " . $offset . ") s
            LEFT JOIN services parent ON parent.id=s.parent_service_id AND parent.customer_id=s.customer_id
                AND parent.service_type='website_hosting' AND parent.parent_service_id IS NULL AND s.service_type='email_service'
            LEFT JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=s.customer_id
            LEFT JOIN backups b ON b.service_id=s.id AND b.id=(
                SELECT prior.id FROM backups prior WHERE prior.service_id=s.id AND prior.status='completed'
                ORDER BY prior.completed_at DESC, prior.id DESC LIMIT 1)
            ORDER BY s.id");
        $statement->execute([$customer]);
        /** @var list<array<string,string|int|null>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $services = [];
        foreach ($rows as $row) {
            $completed = BackupRecoveryScope::savedBackupCompletion($row['created_at'], $row['completed_at'], $now);
            // Count saved dependencies even before the first inbox exists. Quote only a matching active contract.
            $reviewRate = $row['parent_id'] !== null && $row['status'] !== 'terminated'
                && $row['subscription_status'] === 'active'
                && ($row['purchased_mailbox_slots'] !== null || $row['billing_model'] !== null
                    || $row['billing_quantity'] !== null || $row['billing_unit_amount'] !== null);
            $services[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'type' => $row['service_type'],
                'notice' => match (true) {
                    $row['status'] === 'terminated' => 'Closed service',
                    (int) $row['held'] === 1 || in_array($row['status'], ['suspended', 'suspending'], true) => 'Access on hold',
                    $row['status'] === 'awaiting_payment' => 'Awaiting payment',
                    $row['status'] !== 'active' => 'Check service status',
                    default => null,
                },
                'parent' => $row['parent_id'] === null ? null : (string) $row['parent_name'],
                'parentId' => (int) $row['parent_id'],
                'emailServices' => (int) $row['email_services'],
                'forwarders' => (int) $row['forwarders'],
                'reviewRate' => $reviewRate,
                'rate' => $reviewRate ? MailboxAllowance::purchasedRate($row, $row['purchased_mailbox_slots']) : null,
                'domains' => (int) $row['domains'],
                'inboxes' => (int) $row['inboxes'],
                'subscription' => $row['subscription_status'],
                'next' => SavedTimestamp::parse($row['next_invoice_at'])?->format('j M Y'),
                'backup' => $row['backup_id'] !== null,
                'completed' => $completed?->format('j M Y'),
                'coverage' => $completed !== null && is_string($row['summary'])
                    ? BackupRecoveryScope::recordedCoverage(json_decode($row['summary'], true, 16))
                    : null,
            ];
        }
        return $services;
    }
}
