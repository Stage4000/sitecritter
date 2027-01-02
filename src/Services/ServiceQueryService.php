<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

class ServiceQueryService
{
    // An invoice can point to a service only when every item points to that
    // same service and it belongs to the invoice customer.
    public static function billedInvoiceServiceJoin(): string
    {
        return ' LEFT JOIN services s ON s.customer_id = i.customer_id
        AND s.id = (
            SELECT MIN(oi.service_id)
            FROM order_items oi
            WHERE oi.order_id = o.id
            HAVING COUNT(*) = COUNT(oi.service_id) AND COUNT(DISTINCT oi.service_id) = 1
        )';
    }

    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @return array<mixed>
     */
    public function forCustomer(int $customerId, int $serviceId): ?array
    {
        return $this->loadForCustomer($customerId, $serviceId, false);
    }

    /** @return array<mixed>|null */
    private function loadForCustomer(int $customerId, int $serviceId, bool $domainAuthority): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT s.*, c.name AS customer_name, p.name AS product_name, pl.name AS plan_name,
                    pl.storage_gb, pl.email_accounts, pl.builder_enabled
             FROM services s
             INNER JOIN customers c ON c.id = s.customer_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE s.id = :service_id AND s.customer_id = :customer_id
               AND (s.parent_service_id IS NULL OR (
                    s.service_type = \'email_service\' AND EXISTS (
                        SELECT 1 FROM services hosting
                        WHERE hosting.id=s.parent_service_id AND hosting.customer_id=s.customer_id
                          AND hosting.service_type=\'website_hosting\' AND hosting.parent_service_id IS NULL
                    )
               ))
             LIMIT 1'
        );
        $statement->execute([
            'service_id' => $serviceId,
            'customer_id' => $customerId,
        ]);

        $service = $statement->fetch(PDO::FETCH_ASSOC);

        return $service !== false ? $this->hydrateDetail($service, inboxSummary: true, requireDomainAuthority: $domainAuthority) : null;
    }

    /**
     * @return array<mixed>
     */
    public function forAdmin(int $serviceId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT s.*, c.name AS customer_name, p.name AS product_name, pl.name AS plan_name,
                    pl.storage_gb, pl.email_accounts, pl.builder_enabled
             FROM services s
             INNER JOIN customers c ON c.id = s.customer_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE s.id = :service_id
             LIMIT 1'
        );
        $statement->execute(['service_id' => $serviceId]);

        $service = $statement->fetch(PDO::FETCH_ASSOC);

        return $service !== false ? $this->hydrateDetail($service, inboxSummary: false) : null;
    }

    /**
     * @return array<mixed>
     */
    public function listActiveHostingParentsForCustomer(int $customerId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT s.id, s.name, s.status, p.name AS product_name, pl.name AS plan_name
             FROM services s
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE s.customer_id = :customer_id
               AND s.service_type = 'website_hosting'
               AND s.status = 'active'
             ORDER BY s.id DESC"
        );
        $statement->execute(['customer_id' => $customerId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<mixed>
     */
    public function childrenForParent(int $parentServiceId, ?string $serviceType = null): array
    {
        $sql = 'SELECT s.id, s.customer_id, s.parent_service_id, s.name, s.service_type, s.status, s.billing_status, s.parent_hold_service_id,
                       (SELECT COUNT(*) FROM mailboxes m WHERE m.service_id = s.id) AS mailbox_count,
                       (SELECT COUNT(*) FROM mailboxes m WHERE m.service_id = s.id AND m.status = \'active\') AS active_mailbox_count,
                       c.name AS customer_name, p.name AS product_name, pl.name AS plan_name
                FROM services s
                INNER JOIN customers c ON c.id = s.customer_id
                INNER JOIN plans pl ON pl.id = s.plan_id
                INNER JOIN products p ON p.id = pl.product_id
                WHERE s.parent_service_id = :parent_service_id';
        $params = ['parent_service_id' => $parentServiceId];

        if ($serviceType !== null) {
            $sql .= ' AND s.service_type = :service_type';
            $params['service_type'] = $serviceType;
        }

        $sql .= ' ORDER BY s.id DESC';

        $statement = $this->app->db()->pdo()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<mixed>
     */
    public function customerDetail(int $customerId): ?array
    {
        return $this->customerDetailWithInvoiceScope($customerId, null);
    }

    /** @return array<mixed>|null */
    public function customerDetailForInvoiceService(int $customerId, int $invoiceService): ?array
    {
        return $this->customerDetailWithInvoiceScope($customerId, $invoiceService);
    }

    /** @return array<mixed>|null */
    private function customerDetailWithInvoiceScope(int $customerId, ?int $invoiceService): ?array
    {
        $customerStatement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM customers WHERE id = :id LIMIT 1'
        );
        $customerStatement->execute(['id' => $customerId]);
        $customer = $customerStatement->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            return null;
        }

        $serviceStatement = $this->app->db()->pdo()->prepare(
            'SELECT s.id, s.name, s.status, s.billing_status, p.name AS product_name, pl.name AS plan_name
             FROM services s
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE s.customer_id = :customer_id
             ORDER BY s.id DESC'
        );
        $serviceStatement->execute(['customer_id' => $customerId]);

        $invoiceStatement = $this->app->db()->pdo()->prepare(
            'SELECT i.id, i.status, i.total_amount, i.currency, i.due_at, i.paid_at, o.order_type,
                    s.id AS billed_service_id, s.name AS billed_service_name
             FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id' . self::billedInvoiceServiceJoin() . '
             WHERE i.customer_id = :customer_id' . ($invoiceService === null ? '' : ' AND s.id = :invoice_service') . '
             ORDER BY i.id DESC'
        );
        $invoiceScope = ['customer_id' => $customerId];
        if ($invoiceService !== null) { $invoiceScope['invoice_service'] = $invoiceService; }
        $invoiceStatement->execute($invoiceScope);

        $subscriptionStatement = $this->app->db()->pdo()->prepare(
            'SELECT sub.*, s.name AS service_name, s.status AS service_status, s.billing_status,
                    p.name AS product_name, pl.name AS plan_name
             FROM subscriptions sub
             INNER JOIN services s ON s.id = sub.service_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE sub.customer_id = :customer_id
             ORDER BY sub.id DESC'
        );
        $subscriptionStatement->execute(['customer_id' => $customerId]);

        $domainStatement = $this->app->db()->pdo()->prepare(
            'SELECT id, service_id, domain_name, status, is_primary, dns_target,
                    registrar_provider, registrar_status, expires_at
             FROM domains
             WHERE customer_id = :customer_id
             ORDER BY id DESC'
        );
        $domainStatement->execute(['customer_id' => $customerId]);

        $customer['services'] = $serviceStatement->fetchAll(PDO::FETCH_ASSOC);
        $customer['invoices'] = $invoiceStatement->fetchAll(PDO::FETCH_ASSOC);
        $customer['subscriptions'] = $subscriptionStatement->fetchAll(PDO::FETCH_ASSOC);
        $customer['domains'] = $domainStatement->fetchAll(PDO::FETCH_ASSOC);

        return $customer;
    }

    /**
     * @return array<mixed>
     */
    public function jobDetail(int $jobId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT id, type, status, attempts, max_attempts, reserved_by, updated_at, payload_json FROM jobs WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $jobId]);
        $job = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$job) {
            return null;
        }

        $attemptStatement = $this->app->db()->pdo()->prepare(
            'SELECT attempt_number, status, worker_name, error_message, started_at, finished_at
             FROM job_attempts WHERE job_id = :job_id ORDER BY id DESC LIMIT 50'
        );
        $attemptStatement->execute(['job_id' => $jobId]);

        $attempts = $attemptStatement->fetchAll(PDO::FETCH_ASSOC);
        // Keep the worker's known fixed descriptions; a legacy error can contain
        // arbitrary SQL, provider output or inputs and is never passed to the view.
        $known = [
            RegistrarOperationHeld::DESCRIPTION,
            'The job no longer matches the current hosting request.',
            'Form delivery state changed and needs review.',
            'A database operation failed while processing this job.',
            InvalidJobPayload::DESCRIPTION,
            'The job could not proceed because an operation requirement was not met.',
            'An application error stopped this job.',
            'An unexpected error stopped this job.',
        ];
        $job['attempts_log'] = array_map(static function (array $attempt) use ($known): array {
            $message = $attempt['error_message'] ?? null;
            return ['diagnostic' => match (true) {
                $message === null, $message === '' => null,
                in_array($message, $known, true) => $message,
                default => 'This attempt recorded an error. Private details are withheld.',
            }] + array_diff_key($attempt, ['error_message'=>true]);
        }, $attempts);
        /** @var mixed $payload */
        $payload = json_decode((string) $job['payload_json'], true, 16);
        unset($job['payload_json']);
        $serviceId = is_array($payload) ? OperatorAlertProjection::positive($payload['service_id'] ?? null) : null;
        $job['provisioning_steps'] = $serviceId === null ? [] : $this->provisioningStepsByJob($jobId, $serviceId);
        $references = [];
        foreach (['service_id'=>'Service','website_id'=>'Website','mailbox_id'=>'Mailbox','domain_id'=>'Domain',
            'backup_id'=>'Backup','restore_id'=>'Restore','invoice_id'=>'Invoice','subscription_id'=>'Subscription'] as $key => $label) {
            $reference = is_array($payload) ? OperatorAlertProjection::positive($payload[$key] ?? null) : null;
            if ($reference !== null) {
                $references[$label] = $reference;
            }
        }
        $job['saved_references'] = $references;
        return $job;
    }

    /**
     * @return array<mixed>
     */
    private function provisioningStepsByJob(int $jobId, int $serviceId, int $limit = 50): array
    {
        if ($jobId < 1) {
            return [];
        }

        try {
            $statement = $this->app->db()->pdo()->prepare(
                'SELECT step_key, status, started_at, completed_at
                 FROM provisioning_steps
                 WHERE job_id = :job_id AND service_id = :service_id
                 ORDER BY id DESC
                 LIMIT :limit'
            );
            $statement->bindValue('job_id', $jobId, PDO::PARAM_INT);
            $statement->bindValue('service_id', $serviceId, PDO::PARAM_INT);
            $statement->bindValue('limit', $limit, PDO::PARAM_INT);
            $statement->execute();

            return array_map(static function (array $step): array {
                [$label, $nextCheck, $status] = ProvisioningStepPresentation::describe(
                    $step['step_key'] ?? null, $step['status'] ?? null
                );
                return ['label' => $label, 'next_check' => $nextCheck, 'status' => $status,
                    'started_at' => $step['started_at'], 'completed_at' => $step['completed_at']];
            }, $statement->fetchAll(PDO::FETCH_ASSOC));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<mixed>
     */
    private function provisioningStepsByService(int $serviceId, int $limit = 50): array
    {
        if ($serviceId < 1) {
            return [];
        }

        try {
            $statement = $this->app->db()->pdo()->prepare(
                'SELECT id, service_id, job_id, step_key, status, message, context_json, started_at, completed_at, created_at
                 FROM provisioning_steps
                 WHERE service_id = :service_id
                 ORDER BY id DESC
                 LIMIT :limit'
            );
            $statement->bindValue('service_id', $serviceId, PDO::PARAM_INT);
            $statement->bindValue('limit', $limit, PDO::PARAM_INT);
            $statement->execute();

            $steps = $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return [];
        }

        foreach ($steps as &$step) {
            $step['context'] = $step['context_json']
                ? json_decode((string) $step['context_json'], true) ?: []
                : [];
        }
        unset($step);

        return $steps;
    }

    /**
     * @param array<mixed> $service
     * @return array<mixed>
     */
    private function hydrateDetail(array $service, bool $inboxSummary, bool $requireDomainAuthority = false): array
    {
        if (($service['service_type'] ?? null) === 'email_service' && ($service['purchased_mailbox_slots'] ?? null) !== null) {
            $service['email_accounts'] = (int) $service['purchased_mailbox_slots'];
        }
        if ($inboxSummary && ($service['service_type'] ?? null) === 'email_service') {
            try {
                $allowance = MailboxAllowance::confirmed($this->app->db()->pdo(), $service);
                $service['mailbox_allowance_unconfirmed'] = $allowance === null
                    || $allowance !== (int) $service['email_accounts'];
            } catch (\PDOException) {
                // Leave existing mailbox controls available during a billing lookup failure.
                $service['mailbox_allowance_unconfirmed'] = true;
            }
        }
        $hierarchy = new ServiceHierarchyPolicy();
        $domainAuthorityServiceId = $hierarchy->domainAuthorityServiceId($service);

        $eventStatement = null;
        if (!$inboxSummary) {
            $eventStatement = $this->app->db()->pdo()->prepare(
                'SELECT * FROM service_events WHERE service_id = :service_id ORDER BY id DESC'
            );
            $eventStatement->execute(['service_id' => $service['id']]);
        }

        $domainAuthority = ['service_id' => $domainAuthorityServiceId];
        if ($requireDomainAuthority || $domainAuthorityServiceId !== (int) $service['id']) {
            // Cross-service hydration must prove that the exact hosting domain,
            // zone and certificate still belong to the original customer.
            $domainAuthority['owner'] = (int) $service['customer_id'];
            $domainsSql = 'SELECT d.* FROM domains d
                JOIN services authority ON authority.id=d.service_id AND authority.customer_id=d.customer_id
                WHERE d.service_id = :service_id AND d.customer_id = :owner ORDER BY d.id DESC';
            $dnsSql = 'SELECT z.id AS zone_id, z.zone_name, z.status AS zone_status,
                    r.id, r.type, r.host, r.value, r.ttl, r.priority, r.is_system_managed
                FROM dns_zones z
                INNER JOIN dns_records r ON r.zone_id = z.id
                INNER JOIN services authority ON authority.id=z.service_id AND authority.customer_id=:owner
                INNER JOIN domains d ON d.id=z.domain_id AND d.service_id=z.service_id
                    AND d.customer_id=z.customer_id AND z.customer_id=authority.customer_id
                WHERE z.service_id = :service_id ORDER BY z.id DESC, r.id ASC';
            $certificatesSql = 'SELECT cert.*, d.domain_name
                FROM certificates cert
                INNER JOIN domains d ON d.id=cert.domain_id AND d.service_id=cert.service_id AND d.customer_id=:owner
                INNER JOIN services authority ON authority.id=cert.service_id AND authority.customer_id=d.customer_id
                WHERE cert.service_id = :service_id ORDER BY cert.id DESC';
        } else {
            $domainsSql = 'SELECT * FROM domains WHERE service_id = :service_id ORDER BY id DESC';
            $dnsSql = 'SELECT z.id AS zone_id, z.zone_name, z.status AS zone_status,
                    r.id, r.type, r.host, r.value, r.ttl, r.priority, r.is_system_managed
                FROM dns_zones z INNER JOIN dns_records r ON r.zone_id = z.id
                WHERE z.service_id = :service_id ORDER BY z.id DESC, r.id ASC';
            $certificatesSql = 'SELECT cert.*, d.domain_name
                FROM certificates cert INNER JOIN domains d ON d.id = cert.domain_id
                WHERE cert.service_id = :service_id ORDER BY cert.id DESC';
        }
        $domainStatement = $this->app->db()->pdo()->prepare($domainsSql);
        $domainStatement->execute($domainAuthority);
        $dnsStatement = $this->app->db()->pdo()->prepare($dnsSql);
        $dnsStatement->execute($domainAuthority);
        $certificateStatement = $this->app->db()->pdo()->prepare($certificatesSql);
        $certificateStatement->execute($domainAuthority);

        $backupStatement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM backups WHERE service_id = :service_id ORDER BY id DESC'
        );
        $backupStatement->execute(['service_id' => $service['id']]);

        $restoreStatement = $this->app->db()->pdo()->prepare(
            'SELECT br.*, u.name AS requested_by_name
             FROM backup_restores br
             LEFT JOIN users u ON u.id = br.requested_by_user_id
             WHERE br.service_id = :service_id
             ORDER BY br.id DESC'
        );
        $restoreStatement->execute(['service_id' => $service['id']]);

        // Keep missing bindings detectable. An incomplete directory must not free up paid capacity.
        $customerMail = $inboxSummary && ($service['service_type'] ?? null) === 'email_service';
        $mailScope = ['service_id' => $service['id']];
        $domainJoin = 'INNER JOIN domains d ON d.id = m.domain_id';
        if ($customerMail) {
            $domainJoin = 'LEFT JOIN domains d ON d.id = m.domain_id AND d.customer_id = :owner AND d.service_id = :authority';
            $mailScope['owner'] = (int) $service['customer_id'];
            $mailScope['authority'] = $domainAuthorityServiceId;
        }
        $mailboxStatement = $this->app->db()->pdo()->prepare(
            "SELECT m.*, d.domain_name FROM mailboxes m $domainJoin
             WHERE m.service_id = :service_id ORDER BY m.id DESC"
        );
        $mailboxStatement->execute($mailScope);

        $forwarderStatement = $this->app->db()->pdo()->prepare(
            "SELECT m.*, d.domain_name FROM mail_forwarders m $domainJoin
             WHERE m.service_id = :service_id ORDER BY m.id DESC"
        );
        $forwarderStatement->execute($mailScope);

        $websiteStatement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM websites WHERE service_id = :service_id LIMIT 1'
        );
        $websiteStatement->execute(['service_id' => $service['id']]);
        $website = $websiteStatement->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($website) {
            $pageStatement = $this->app->db()->pdo()->prepare(
                'SELECT id, title, slug, is_homepage, updated_at
                 FROM website_pages
                 WHERE website_id = :website_id
                 ORDER BY is_homepage DESC, id ASC'
            );
            $pageStatement->execute(['website_id' => $website['id']]);
            $website['pages'] = $pageStatement->fetchAll(PDO::FETCH_ASSOC);

            $website['recent_submissions'] = $this->app->forms()->recentForWebsite((int) $website['id'], 10, $inboxSummary);

            $importStatement = $this->app->db()->pdo()->prepare(
                'SELECT *
                 FROM import_jobs
                 WHERE website_id = :website_id
                 ORDER BY id DESC
                 LIMIT 10'
            );
            $importStatement->execute(['website_id' => $website['id']]);
            $website['import_jobs'] = $importStatement->fetchAll(PDO::FETCH_ASSOC);

            foreach ($website['import_jobs'] as &$importJob) {
                $importJob['report'] = $importJob['report_json']
                    ? json_decode((string) $importJob['report_json'], true) ?: []
                    : [];
            }
            unset($importJob);
        }

        $service['events'] = $eventStatement instanceof \PDOStatement ? $eventStatement->fetchAll(PDO::FETCH_ASSOC) : [];
        $service['provisioning_steps'] = $this->provisioningStepsByService((int) $service['id']);
        $service['domains'] = $domainStatement->fetchAll(PDO::FETCH_ASSOC);
        $service['dns_records'] = $dnsStatement->fetchAll(PDO::FETCH_ASSOC);
        $service['certificates'] = $certificateStatement->fetchAll(PDO::FETCH_ASSOC);
        $service['backups'] = $backupStatement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($service['backups'] as &$backup) {
            $backup['content_summary'] = $backup['content_summary_json']
                ? json_decode((string) $backup['content_summary_json'], true) ?: []
                : [];
        }
        unset($backup);
        $service['backup_restores'] = $restoreStatement->fetchAll(PDO::FETCH_ASSOC);
        /** @var list<array<string,mixed>> $mailboxes */
        $mailboxes = $mailboxStatement->fetchAll(PDO::FETCH_ASSOC);
        /** @var list<array<string,mixed>> $forwarders */
        $forwarders = $forwarderStatement->fetchAll(PDO::FETCH_ASSOC);
        if ($customerMail) {
            $visibleMailboxes = array_filter($mailboxes, static fn (array $row): bool =>
                BusinessEmailAddress::matchesDomain($row['email_address'], $row['domain_name']));
            $visibleForwarders = array_filter($forwarders, static fn (array $row): bool =>
                BusinessEmailAddress::matchesDomain($row['source_address'], $row['domain_name']));
            $service['mailboxes_incomplete'] = count($visibleMailboxes) !== count($mailboxes);
            $service['forwarders_incomplete'] = count($visibleForwarders) !== count($forwarders);
            $mailboxes = array_values($visibleMailboxes);
            $forwarders = array_values($visibleForwarders);
        }
        $service['mailboxes'] = $mailboxes;
        $service['mail_forwarders'] = $forwarders;
        if ($inboxSummary) {
            $service['raw_prepaid_marker_count'] = 0;
            if (($service['service_type'] ?? null) === 'website_hosting') {
                // No activity-table lookup is attempted until the owned service is found.
                $marker = $this->app->db()->pdo()->prepare(
                    "SELECT COUNT(CASE WHEN HEX(e.event_type)=HEX('raw_hosting_prepaid') THEN 1 END) AS pilot,
                            COUNT(CASE WHEN HEX(e.event_type)=HEX('builder_hosting_prepaid') THEN 1 END) AS builder
                     FROM service_events e INNER JOIN services s ON s.id = e.service_id
                     WHERE s.id = :service AND s.customer_id = :customer
                       AND e.event_type IN ('raw_hosting_prepaid','builder_hosting_prepaid')"
                );
                $marker->execute(['service' => (int) $service['id'], 'customer' => (int) $service['customer_id']]);
                $counts = $marker->fetch(PDO::FETCH_ASSOC);
                $service['raw_prepaid_marker_count'] = (int) ($counts['pilot'] ?? 0);
                $service['builder_prepaid_marker_count'] = (int) ($counts['builder'] ?? 0);
            }

        }
        $service['mail_settings'] = $this->app->email()->connectionSettings();
        $service['dns_nameservers'] = (array) $this->app->config('dns.nameservers', []);
        // Keep raw historical mailbox diagnostics out of all hydrated activity views.
        /** @var mixed $event */
        foreach ($service['events'] as &$event) {
            if (is_array($event) && is_string($event['event_type'] ?? null)) {
                $safeMessage = match (strtolower(trim($event['event_type']))) {
                    'mailbox_failed' => MailboxFailureCopy::SETUP,
                    'mailbox_reconciled_failed' => MailboxFailureCopy::STORAGE,
                    default => null,
                };
                if ($safeMessage !== null) {
                    $event['message'] = $safeMessage;
                }
            }
        }
        unset($event);
        $service['website'] = $website;
        $service['domain_authority_service_id'] = $domainAuthorityServiceId;
        $parentId = (int) ($service['parent_service_id'] ?? 0);
        $owner = (int) $service['customer_id'];
        $service['parent_service'] = $parentId < 1 ? null
            : ($inboxSummary ? $this->loadForCustomer($owner, $parentId, true) : $this->forAdmin($parentId));
        $children = $this->childrenForParent((int) $service['id']);
        $service['child_services'] = $inboxSummary ? array_values(array_filter($children, static fn (array $child): bool =>
            (int) $child['customer_id'] === $owner && $child['service_type'] === 'email_service')) : $children;

        return $service;
    }
}
