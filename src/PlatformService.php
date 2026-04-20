<?php

declare(strict_types=1);

namespace Sitecritter;

use DateTimeImmutable;
use PDO;
use RuntimeException;

final class PlatformService
{
    public function __construct(private PDO $db)
    {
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

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('INSERT INTO users (email, password_hash, role, created_at) VALUES (?, ?, ?, ?)');
            $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT), 'customer', $now]);
            $userId = (int) $this->db->lastInsertId();

            $stmt = $this->db->prepare('INSERT INTO customers (user_id, company_name, status, created_at) VALUES (?, ?, ?, ?)');
            $stmt->execute([$userId, $companyName, 'active', $now]);
            $customerId = (int) $this->db->lastInsertId();

            $this->db->commit();

            return ['user_id' => $userId, 'customer_id' => $customerId];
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

            $jobStmt = $this->db->prepare('INSERT INTO jobs (type, status, payload_json, attempts, created_at, updated_at) VALUES (?, ?, ?, 0, ?, ?)');
            $jobStmt->execute([
                'service_provisioning',
                'queued',
                json_encode(['order_id' => $orderId, 'service_id' => $serviceId], JSON_THROW_ON_ERROR),
                $now,
                $now,
            ]);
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
        $job = $this->db->query("SELECT * FROM jobs WHERE status = 'queued' ORDER BY id ASC LIMIT 1")->fetch();
        if (!$job) {
            return ['message' => 'No queued jobs'];
        }

        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        $updateJob = $this->db->prepare('UPDATE jobs SET status = ?, attempts = attempts + 1, updated_at = ? WHERE id = ?');
        $updateJob->execute(['running', $now, (int) $job['id']]);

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

    public function dashboard(): array
    {
        $service = $this->db->query('SELECT status, domain, ssl_status, email_status FROM services ORDER BY id DESC LIMIT 1')->fetch();
        $invoice = $this->db->query("SELECT COUNT(*) AS unpaid_count FROM invoices WHERE status = 'unpaid'")->fetch();

        return [
            'website_live' => (($service['status'] ?? null) === 'active') ? 'Yes' : 'No',
            'domain_connected' => !empty($service['domain']) ? 'Yes' : 'No',
            'ssl_working' => (($service['ssl_status'] ?? null) === 'active') ? 'Yes' : 'No',
            'unpaid_invoices' => (int) ($invoice['unpaid_count'] ?? 0),
            'business_email_ready' => (($service['email_status'] ?? null) === 'ready') ? 'Yes' : 'No',
            'next_step' => (($service['status'] ?? null) === 'active') ? 'Edit and publish your website' : 'Start your website setup',
        ];
    }
}
