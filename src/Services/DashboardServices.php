<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Dashboard cards need setup facts, not a complete service workspace. Each
 * collection is read once for this customer. Keep independent one-to-many
 * relationships separate so that neither rows nor counts multiply.
 */
final class DashboardServices
{
    public function __construct(private readonly PDO $pdo, private readonly int $customerId)
    {
    }

    /** @return list<array<string,mixed>> */
    public function cards(OnboardingService $onboarding, bool $canCheckConnection): array
    {
        $services = $this->rows(
            "SELECT s.id, s.customer_id, s.name, s.service_type, s.status, s.billing_status,
                    s.parent_service_id, s.parent_hold_service_id, s.suspension_reason,
                    p.name AS product_name, pl.name AS plan_name, pl.builder_enabled,
                    COALESCE(s.purchased_mailbox_slots, pl.email_accounts) AS email_accounts,
                    w.id AS site_id, w.name AS site_name, w.builder_enrolled, w.publish_status, w.published_at,
                    (SELECT MAX(i.id) FROM import_jobs i WHERE i.website_id = w.id) AS latest_import
             FROM services s
             JOIN plans pl ON pl.id = s.plan_id
             JOIN products p ON p.id = pl.product_id
             LEFT JOIN websites w ON w.service_id = s.id AND s.parent_service_id IS NULL
                AND s.service_type = 'website_hosting'
             WHERE s.customer_id = :customer
             ORDER BY s.id DESC"
        );
        if ($services === []) {
            return [];
        }

        $types = array_column($services, 'service_type');
        $hosting = in_array('website_hosting', $types, true);
        $email = in_array('email_service', $types, true);
        $domains = $hosting ? $this->byService(
            'SELECT d.service_id, d.id, d.domain_name, d.is_primary, d.status, d.delegation_error
             FROM domains d JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
             WHERE s.customer_id = :customer AND s.parent_service_id IS NULL ORDER BY d.id DESC'
        ) : [];
        $certificates = $domains !== [] ? $this->byService(
            'SELECT c.service_id, c.domain_id, c.status, c.common_name, c.provider, c.issued_at, c.expires_at, c.last_error
             FROM certificates c JOIN domains d ON d.id = c.domain_id AND d.service_id = c.service_id
             JOIN services s ON s.id = c.service_id AND s.customer_id = d.customer_id
             WHERE s.customer_id = :customer AND s.parent_service_id IS NULL ORDER BY c.id DESC'
        ) : [];
        $pages = array_filter(array_column($services, 'site_id')) !== [] ? $this->byService(
            'SELECT w.service_id, p.website_id, p.id, p.title, p.slug, p.is_homepage, p.updated_at
             FROM website_pages p JOIN websites w ON w.id = p.website_id JOIN services s ON s.id = w.service_id
             WHERE s.customer_id = :customer AND s.parent_service_id IS NULL ORDER BY p.is_homepage DESC, p.id'
        ) : [];
        $backupRecords = $hosting ? $this->byService(
            "SELECT b.service_id, MAX(b.completed_at) AS completed_at
             FROM backups b JOIN services s ON s.id = b.service_id
             WHERE s.customer_id = :customer AND s.parent_service_id IS NULL
                AND s.service_type = 'website_hosting' AND b.status = 'completed'
             GROUP BY b.service_id"
        ) : [];
        $mailboxes = $email ? $this->byService(
            'SELECT m.service_id, m.status, m.service_hold, COUNT(*) AS amount
             FROM mailboxes m JOIN services s ON s.id = m.service_id
             WHERE s.customer_id = :customer GROUP BY m.service_id, m.status, m.service_hold'
        ) : [];
        $forwarders = $email ? $this->byService(
            'SELECT DISTINCT f.service_id, f.status FROM mail_forwarders f JOIN services s ON s.id = f.service_id
             WHERE s.customer_id = :customer'
        ) : [];

        // The service list is already tenant-scoped and newest first. Keep that
        // order for the existing business-email setup recommendation.
        $parents = $children = [];
        foreach ($services as $row) {
            $id = (int) $row['id'];
            if ($row['service_type'] === 'website_hosting' && $row['parent_service_id'] === null) {
                $parents[$id] = ['id' => $id];
            } elseif ($row['service_type'] === 'email_service' && $row['parent_service_id'] !== null) {
                $boxes = $mailboxes[$id] ?? [];
                $mailboxCount = $activeMailboxCount = 0;
                foreach ($boxes as $box) {
                    $amount = (int) $box['amount'];
                    $mailboxCount += $amount;
                    if ($box['status'] === 'active') {
                        $activeMailboxCount += $amount;
                    }
                }
                $children[(int) $row['parent_service_id']][] = $row + [
                    'mailbox_count' => $mailboxCount,
                    'active_mailbox_count' => $activeMailboxCount,
                ];
            }
        }

        $cards = [];
        foreach ($services as $service) {
            $card = array_diff_key($service, array_flip([
                'site_id', 'site_name', 'builder_enrolled', 'publish_status', 'published_at', 'latest_import',
            ]));
            $id = (int) $service['id'];
            $parent = $service['parent_service_id'] === null ? null : (int) $service['parent_service_id'];
            if ($parent !== null && ($service['service_type'] !== 'email_service' || !isset($parents[$parent]))) {
                // Never use an unverified parent's domains or recommend setup against it.
                $cards[] = $card;
                continue;
            }
            $site = $service['site_id'] === null ? null : (int) $service['site_id'];
            $card['website'] = $site === null ? null : [
                'id' => $site, 'service_id' => $id, 'name' => $service['site_name'],
                'builder_enrolled' => $service['builder_enrolled'], 'publish_status' => $service['publish_status'],
                'published_at' => $service['published_at'],
                'pages' => array_values(array_filter($pages[$id] ?? [],
                    static fn (array $page): bool => (int) $page['website_id'] === $site)),
                'import_jobs' => $service['latest_import'] === null ? [] : [['id' => $service['latest_import']]],
            ];
            $authority = $parent ?? $id;
            $addresses = $domains[$authority] ?? [];
            if ($service['service_type'] === 'website_hosting') {
                $card['dashboard_domains'] = array_column($addresses, 'domain_name');
                if ($parent === null) {
                    // This is saved metadata, not a check of the stored file or restore capability.
                    $card['dashboard_backup_recorded'] = isset($backupRecords[$id]);
                    $card['dashboard_backup_completed_at'] = is_string($backupRecords[$id][0]['completed_at'] ?? null)
                        ? $backupRecords[$id][0]['completed_at']
                        : null;
                }
            }
            $card['onboarding'] = $onboarding->serviceChecklist($card + [
                'connection_workspace_available' => $canCheckConnection,
                'domains' => $addresses,
                'certificates' => $certificates[$authority] ?? [],
                'parent_service' => $parent === null ? null : $parents[$authority],
                'child_services' => $children[$id] ?? [],
                'mailboxes' => $mailboxes[$id] ?? [],
                'mail_forwarders' => $forwarders[$id] ?? [],
            ]);
            $cards[] = $card;
        }

        return $cards;
    }

    /** @return array<int,list<array<string,mixed>>> */
    private function byService(string $sql): array
    {
        $grouped = [];
        foreach ($this->rows($sql) as $row) {
            $grouped[(int) $row['service_id']][] = $row;
        }
        return $grouped;
    }

    /** @return list<array<string,mixed>> */
    private function rows(string $sql): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(['customer' => $this->customerId]);
        /** @phpstan-var list<array<string,mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return $rows;
    }
}
