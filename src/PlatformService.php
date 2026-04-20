<?php

declare(strict_types=1);

namespace Sitecritter;

use DateTimeImmutable;
use PDO;
use RuntimeException;

final class PlatformService
{
    private bool $hasJobServiceIdColumn;
    private static ?bool $jobServiceIdColumnDetected = null;

    public function __construct(private PDO $db)
    {
        if (self::$jobServiceIdColumnDetected === null) {
            self::$jobServiceIdColumnDetected = $this->detectJobServiceIdColumn();
        }
        $this->hasJobServiceIdColumn = self::$jobServiceIdColumnDetected;
    }

    public function registerCustomer(string $email, string $password, string $companyName): array
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email address.');
        }
        if (strlen($password) < 10) {
            throw new RuntimeException('Password must be at least 10 characters.');
        }
        if (trim($companyName) === '') {
            throw new RuntimeException('Company name is required.');
        }

        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $isFirstUser = (int) $this->db->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
        $role = $isFirstUser ? 'admin' : 'customer';

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('INSERT INTO users (email, password_hash, role, created_at) VALUES (?, ?, ?, ?)');
            $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT), $role, $now]);
            $userId = (int) $this->db->lastInsertId();

            $stmt = $this->db->prepare('INSERT INTO customers (user_id, company_name, status, created_at) VALUES (?, ?, ?, ?)');
            $stmt->execute([$userId, $companyName, 'active', $now]);
            $customerId = (int) $this->db->lastInsertId();

            $this->db->commit();

            return ['user_id' => $userId, 'customer_id' => $customerId, 'role' => $role];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function login(string $email, string $password): array
    {
        $stmt = $this->db->prepare('SELECT id, password_hash, role FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($password, (string) $row['password_hash'])) {
            throw new RuntimeException('Invalid credentials.');
        }

        return [
            'user_id' => (int) $row['id'],
            'role' => (string) $row['role'],
            'customer_id' => $this->customerIdForUser((int) $row['id']),
        ];
    }

    public function createPlan(string $code, string $name, int $monthlyPriceCents): array
    {
        if (!preg_match('/^[a-z0-9\-]{3,64}$/', $code)) {
            throw new RuntimeException('Plan code must be lowercase letters, numbers, or dashes.');
        }
        if ($monthlyPriceCents <= 0) {
            throw new RuntimeException('Price must be positive.');
        }

        $stmt = $this->db->prepare('INSERT INTO plans (code, name, monthly_price_cents, created_at) VALUES (?, ?, ?, ?)');
        $stmt->execute([$code, $name, $monthlyPriceCents, (new DateTimeImmutable())->format('Y-m-d H:i:s')]);

        return ['plan_id' => (int) $this->db->lastInsertId()];
    }

    public function createOrder(int $customerId, int $planId, ?string $domain): array
    {
        if ($customerId <= 0) {
            throw new RuntimeException('Customer ID is required.');
        }
        if ($planId <= 0) {
            throw new RuntimeException('Plan ID is required.');
        }

        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        $customerStmt = $this->db->prepare('SELECT id FROM customers WHERE id = ?');
        $customerStmt->execute([$customerId]);
        if (!$customerStmt->fetch()) {
            throw new RuntimeException('Customer not found.');
        }

        $planStmt = $this->db->prepare('SELECT monthly_price_cents FROM plans WHERE id = ?');
        $planStmt->execute([$planId]);
        $plan = $planStmt->fetch();
        if (!$plan) {
            throw new RuntimeException('Plan not found.');
        }

        if ($domain !== null && $domain !== '' && !preg_match('/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain)) {
            throw new RuntimeException('Invalid domain format.');
        }

        $this->db->beginTransaction();
        try {
            $invoiceStmt = $this->db->prepare('INSERT INTO invoices (customer_id, status, total_cents, created_at) VALUES (?, ?, ?, ?)');
            $invoiceStmt->execute([$customerId, 'unpaid', (int) $plan['monthly_price_cents'], $now]);
            $invoiceId = (int) $this->db->lastInsertId();

            $serviceStmt = $this->db->prepare('INSERT INTO services (customer_id, plan_id, status, domain, ssl_status, email_status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $serviceStmt->execute([$customerId, $planId, 'provisioning', $domain ?: null, 'pending', 'pending', $now, $now]);
            $serviceId = (int) $this->db->lastInsertId();

            $orderStmt = $this->db->prepare('INSERT INTO orders (customer_id, plan_id, invoice_id, service_id, status, created_at) VALUES (?, ?, ?, ?, ?, ?)');
            $orderStmt->execute([$customerId, $planId, $invoiceId, $serviceId, 'provisioning', $now]);
            $orderId = (int) $this->db->lastInsertId();

            if ($this->hasJobServiceIdColumn) {
                $jobStmt = $this->db->prepare('INSERT INTO jobs (type, service_id, status, payload_json, attempts, created_at, updated_at) VALUES (?, ?, ?, ?, 0, ?, ?)');
                $jobStmt->execute([
                    'service_provisioning',
                    $serviceId,
                    'queued',
                    json_encode(['order_id' => $orderId, 'service_id' => $serviceId], JSON_THROW_ON_ERROR),
                    $now,
                    $now,
                ]);
            } else {
                $jobStmt = $this->db->prepare('INSERT INTO jobs (type, status, payload_json, attempts, created_at, updated_at) VALUES (?, ?, ?, 0, ?, ?)');
                $jobStmt->execute([
                    'service_provisioning',
                    'queued',
                    json_encode(['order_id' => $orderId, 'service_id' => $serviceId], JSON_THROW_ON_ERROR),
                    $now,
                    $now,
                ]);
            }
            $jobId = (int) $this->db->lastInsertId();

            $this->db->commit();

            return [
                'order_id' => $orderId,
                'invoice_id' => $invoiceId,
                'service_id' => $serviceId,
                'job_id' => $jobId,
            ];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function runNextJob(): array
    {
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $job = null;

        $this->db->beginTransaction();
        try {
            $jobLookup = $this->db->prepare('SELECT id, payload_json FROM jobs WHERE status = ? ORDER BY id ASC LIMIT 1');
            $jobLookup->execute(['queued']);
            $job = $jobLookup->fetch();
            if (!$job) {
                $this->db->commit();
                return ['message' => 'No queued jobs'];
            }

            $claim = $this->db->prepare('UPDATE jobs SET status = ?, attempts = attempts + 1, updated_at = ? WHERE id = ? AND status = ?');
            $claim->execute(['running', $now, (int) $job['id'], 'queued']);
            if ($claim->rowCount() !== 1) {
                $this->db->commit();
                return ['message' => 'No queued jobs'];
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        try {
            $payload = json_decode((string) $job['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            $serviceId = (int) ($payload['service_id'] ?? 0);

            $serviceStmt = $this->db->prepare('UPDATE services SET status = ?, ssl_status = ?, email_status = ?, updated_at = ? WHERE id = ?');
            $serviceStmt->execute(['active', 'active', 'ready', $now, $serviceId]);

            $markPaid = $this->db->prepare('UPDATE orders SET status = ? WHERE id = ?');
            $markPaid->execute(['active', (int) ($payload['order_id'] ?? 0)]);

            $finish = $this->db->prepare('UPDATE jobs SET status = ?, updated_at = ? WHERE id = ?');
            $finish->execute(['completed', $now, (int) $job['id']]);

            return ['job_id' => (int) $job['id'], 'status' => 'completed', 'service_id' => $serviceId];
        } catch (\Throwable $e) {
            $fail = $this->db->prepare('UPDATE jobs SET status = ?, last_error = ?, updated_at = ? WHERE id = ?');
            $fail->execute(['failed', $e->getMessage(), $now, (int) $job['id']]);
            throw $e;
        }
    }

    public function dashboard(int $customerId): array
    {
        $serviceLookup = $this->db->prepare('SELECT id, status, domain, ssl_status, email_status FROM services WHERE customer_id = ? ORDER BY id DESC LIMIT 1');
        $serviceLookup->execute([$customerId]);
        $service = $serviceLookup->fetch();
        $serviceId = isset($service['id']) ? (int) $service['id'] : 0;
        $job = $serviceId > 0 ? $this->latestProvisioningJobForService($serviceId) : null;

        $invoiceLookup = $this->db->prepare('SELECT COUNT(*) AS unpaid_count FROM invoices WHERE status = ? AND customer_id = ?');
        $invoiceLookup->execute(['unpaid', $customerId]);
        $invoice = $invoiceLookup->fetch();

        $provisioningStatus = 'Not started';
        $provisioningEta = '—';
        $provisioningMessage = 'Choose a plan and start your website setup.';

        $jobStatus = (string) ($job['status'] ?? '');
        if ($jobStatus === 'failed') {
            $provisioningStatus = 'Provisioning failed';
            $provisioningEta = 'Retry required';
            $provisioningMessage = 'Provisioning failed. Please retry from support/admin tools.';
        } elseif ($jobStatus === 'queued') {
            $provisioningStatus = 'Provisioning in progress';
            $provisioningEta = 'Starting soon';
            $provisioningMessage = 'Your request is queued and will start shortly.';
        } elseif ($jobStatus === 'running') {
            $provisioningStatus = 'Provisioning in progress';
            $provisioningEta = 'Usually completes in 1-3 minutes';
            $provisioningMessage = 'We are preparing hosting, SSL, and email for your service.';
        } elseif (($service['status'] ?? null) === 'provisioning') {
            $provisioningStatus = 'Provisioning in progress';
            $provisioningEta = 'Usually completes in 1-3 minutes';
            $provisioningMessage = 'We are preparing hosting, SSL, and email for your service.';
        } elseif (($service['status'] ?? null) === 'active') {
            $provisioningStatus = 'Provisioning complete';
            $provisioningEta = 'Completed';
            $provisioningMessage = 'Your service is ready.';
        }

        $unpaidInvoices = (int) ($invoice['unpaid_count'] ?? 0);
        $billingStatus = $unpaidInvoices > 0 ? 'Payment needed' : 'Paid up';
        $billingMessage = $unpaidInvoices > 0 ? 'Pay your open invoice to keep your service setup on track.' : 'No action needed right now.';
        $nextStep = $unpaidInvoices > 0
            ? 'Pay your invoice to keep setup moving'
            : ((($service['status'] ?? null) === 'active') ? 'Edit and publish your website' : 'Start your website setup');

        return [
            'website_live' => $this->toBooleanText(($service['status'] ?? null) === 'active'),
            'domain_connected' => $this->toBooleanText(!empty($service['domain'])),
            'ssl_working' => $this->toBooleanText(($service['ssl_status'] ?? null) === 'active'),
            'unpaid_invoices' => $unpaidInvoices,
            'billing_status' => $billingStatus,
            'billing_message' => $billingMessage,
            'business_email_ready' => $this->toBooleanText(($service['email_status'] ?? null) === 'ready'),
            'next_step' => $nextStep,
            'provisioning_status' => $provisioningStatus,
            'provisioning_eta' => $provisioningEta,
            'provisioning_message' => $provisioningMessage,
        ];
    }

    public function listInvoices(int $customerId, int $limit = 25): array
    {
        if ($customerId <= 0) {
            throw new RuntimeException('Customer ID is required.');
        }
        $this->ensureCustomerExists($customerId);

        $stmt = $this->db->prepare('SELECT id, status, total_cents, created_at FROM invoices WHERE customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ?');
        $stmt->bindValue(1, $customerId, PDO::PARAM_INT);
        $stmt->bindValue(2, max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return array_map(static fn (array $invoice): array => [
            'id' => (int) $invoice['id'],
            'status' => (string) $invoice['status'],
            'total_cents' => (int) $invoice['total_cents'],
            'created_at' => (string) $invoice['created_at'],
        ], $rows);
    }

    public function payInvoice(int $customerId, int $invoiceId): array
    {
        if ($customerId <= 0 || $invoiceId <= 0) {
            throw new RuntimeException('Customer and invoice IDs are required.');
        }
        $this->ensureCustomerExists($customerId);

        $this->db->beginTransaction();
        try {
            $lookup = $this->db->prepare('SELECT id, status FROM invoices WHERE id = ? AND customer_id = ? LIMIT 1');
            $lookup->execute([$invoiceId, $customerId]);
            $invoice = $lookup->fetch();
            if (!$invoice) {
                throw new RuntimeException('Invoice not found.');
            }

            if ((string) $invoice['status'] === 'paid') {
                $this->db->commit();
                return ['invoice_id' => $invoiceId, 'status' => 'paid'];
            }
            if ((string) $invoice['status'] !== 'unpaid') {
                throw new RuntimeException('Invoice is not payable in its current state.');
            }

            $update = $this->db->prepare('UPDATE invoices SET status = ? WHERE id = ? AND customer_id = ? AND status = ?');
            $update->execute(['paid', $invoiceId, $customerId, 'unpaid']);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Invoice payment could not be applied.');
            }

            $this->db->commit();
            return ['invoice_id' => $invoiceId, 'status' => 'paid'];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function adminQueueJobs(int $limit = 25): array
    {
        $stmt = $this->db->prepare('SELECT id, type, status, attempts, last_error, created_at, updated_at, payload_json FROM jobs ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return array_map(static function (array $job): array {
            $payload = json_decode((string) ($job['payload_json'] ?? '{}'), true);

            return [
                'id' => (int) $job['id'],
                'type' => (string) $job['type'],
                'status' => (string) $job['status'],
                'attempts' => (int) $job['attempts'],
                'last_error' => $job['last_error'] !== null ? (string) $job['last_error'] : null,
                'created_at' => (string) $job['created_at'],
                'updated_at' => (string) $job['updated_at'],
                'payload' => is_array($payload) ? $payload : [],
            ];
        }, $rows);
    }

    private function toBooleanText(bool $condition): string
    {
        return $condition ? 'Yes' : 'No';
    }

    private function customerIdForUser(int $userId): ?int
    {
        $stmt = $this->db->prepare('SELECT id FROM customers WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $result = $stmt->fetchColumn();

        return $result === false ? null : (int) $result;
    }

    private function latestProvisioningJobForService(int $serviceId): ?array
    {
        if ($this->hasJobServiceIdColumn) {
            $stmt = $this->db->prepare('SELECT id, status FROM jobs WHERE type = ? AND service_id = ? ORDER BY id DESC LIMIT 1');
            $stmt->execute(['service_provisioning', $serviceId]);
            $job = $stmt->fetch();
            if (!$job) {
                return null;
            }

            return [
                'id' => (int) $job['id'],
                'status' => (string) $job['status'],
            ];
        }

        $stmt = $this->db->prepare('SELECT id, status, payload_json FROM jobs WHERE type = ? ORDER BY id DESC LIMIT 50');
        $stmt->execute(['service_provisioning']);
        $jobs = $stmt->fetchAll();
        foreach ($jobs as $job) {
            $payload = json_decode((string) ($job['payload_json'] ?? '{}'), true);
            if (is_array($payload) && (int) ($payload['service_id'] ?? 0) === $serviceId) {
                return [
                    'id' => (int) $job['id'],
                    'status' => (string) $job['status'],
                ];
            }
        }

        return null;
    }

    private function detectJobServiceIdColumn(): bool
    {
        try {
            $this->db->query('SELECT service_id FROM jobs LIMIT 1');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function ensureCustomerExists(int $customerId): void
    {
        $lookup = $this->db->prepare('SELECT id FROM customers WHERE id = ? LIMIT 1');
        $lookup->execute([$customerId]);
        if (!$lookup->fetch()) {
            throw new RuntimeException('Customer not found.');
        }
    }
}
