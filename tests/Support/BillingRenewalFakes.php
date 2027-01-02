<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Services\AuditService;
use App\Services\JobQueue;
use App\Services\NotificationService;
use App\Services\ServiceLifecycleService;
use App\Services\ServiceQueryService;
use PDO;

class BillingRenewalNotifications extends FakeNotificationService
{
    public function notifyCustomer(
        int $customerId,
        string $eventType,
        string $subject,
        string $message,
        array $context = [],
        string $channel = 'email'
    ): int {
        $this->notifications[] = compact('customerId', 'eventType', 'subject', 'message', 'context', 'channel');

        return count($this->notifications);
    }
}

class BillingRenewalApplication extends Application
{
    public FakeServiceQueryService $query;
    public FakeServiceLifecycleService $lifecycle;
    public FakeQueue $jobs;
    public FakeAuditService $auditLog;
    public BillingRenewalNotifications $messages;

    public function __construct(bool $includeUnenrolled = false, string $url = 'https://fixture.invalid', ?\App\Hosting\HostingRuntimeAdapter $runtime = null, string $sitesRoot = '')
    {
        parent::__construct([
            'url' => $url,
            'paths' => ['sites' => $sitesRoot],
            'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]],
            'stripe' => ['webhook_secret' => 'whsec_renewal_fixture'],
        ], $runtime);
        $this->query = new FakeServiceQueryService();
        $this->lifecycle = new FakeServiceLifecycleService();
        $this->jobs = new FakeQueue();
        $this->auditLog = new FakeAuditService();
        $this->messages = new BillingRenewalNotifications();

        $pdo = $this->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => date('Y-m-d H:i:s'));
        $pdo->exec('CREATE TABLE platform_integration_credentials (setting_name TEXT PRIMARY KEY, key_version TEXT, nonce_base64 TEXT, ciphertext_base64 TEXT);
            CREATE TABLE orders (id INTEGER PRIMARY KEY, currency TEXT DEFAULT "USD", total_amount NUMERIC DEFAULT 90, customer_id INTEGER, order_type TEXT, status TEXT, paid_at TEXT, updated_at TEXT);
            CREATE TABLE invoices (id INTEGER PRIMARY KEY, order_id INTEGER, customer_id INTEGER DEFAULT 1, currency TEXT DEFAULT "USD", status TEXT, total_amount INTEGER, paid_at TEXT, updated_at TEXT, stripe_checkout_exposure INTEGER);
            CREATE TABLE order_items (order_id INTEGER, service_id INTEGER);
            CREATE TABLE plans (id INTEGER PRIMARY KEY, raw_hosting_pilot INTEGER NOT NULL DEFAULT 0);
            INSERT INTO plans (id) VALUES (1);
            CREATE TABLE services (service_type TEXT, purchased_mailbox_slots INTEGER, customer_id INTEGER DEFAULT 1, parent_hold_service_id INTEGER NULL,id INTEGER PRIMARY KEY, plan_id INTEGER NOT NULL DEFAULT 1 REFERENCES plans(id), status TEXT, suspension_reason TEXT, billing_status TEXT, updated_at TEXT);
            CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, currency TEXT DEFAULT "USD", customer_id INTEGER DEFAULT 1, service_id INTEGER, status TEXT, billing_interval TEXT, interval_count INTEGER,
                current_amount TEXT, billing_model TEXT, billing_unit_amount TEXT, billing_quantity INTEGER,
                current_period_starts_at TEXT, current_period_ends_at TEXT, next_invoice_at TEXT, last_invoice_id INTEGER, updated_at TEXT);
            CREATE TABLE payments (id INTEGER PRIMARY KEY, invoice_id INTEGER, amount INTEGER, gateway TEXT, reference TEXT, paid_at TEXT, created_at TEXT);
            CREATE TABLE service_events (service_id INTEGER, event_type TEXT, message TEXT, created_at TEXT);
            INSERT INTO orders (id, customer_id, order_type, status) VALUES (1, 1, "renewal", "unpaid");
            INSERT INTO invoices (id, order_id, status, total_amount) VALUES (1, 1, "overdue", 90)');

        $services = [1 => ['website_hosting', 0], 2 => ['website_hosting', 1], 3 => ['email_service', 0]];
        if ($includeUnenrolled) {
            $services += [4 => ['website_hosting', 1], 5 => ['website_hosting', 1]];
        }
        foreach ($services as $id => [$type, $builderEnabled]) {
            $reason = 'Automatic billing suspension for overdue invoice #1.';
            $statement = $pdo->prepare('INSERT INTO services (id, service_type, status, suspension_reason, billing_status) VALUES (:id, :type, "suspended", :reason, "overdue")');
            $statement->execute(['id' => $id, 'type' => $type, 'reason' => $reason]);
            $pdo->exec('INSERT INTO order_items VALUES (1, ' . $id . ')');
            $statement = $pdo->prepare('INSERT INTO subscriptions (id, service_id, status, billing_interval, interval_count, current_period_ends_at)
                VALUES (:id, :service_id, "past_due", "month", 1, "2099-01-01 00:00:00")');
            $statement->execute(['id' => $id, 'service_id' => $id]);
            $this->query->servicesById[$id] = [
                'id' => $id, 'customer_id' => 1, 'service_type' => $type, 'builder_enabled' => $builderEnabled,
                'status' => 'suspended', 'suspension_reason' => $reason,
                'website' => $id === 2 ? ['builder_enrolled' => 1] : ($id === 5 ? ['builder_enrolled' => 0] : []),
            ];
        }
        // Keep the legacy order links without inventing monthly prices.
        $pdo->exec('ALTER TABLE order_items ADD COLUMN unit_amount TEXT;
            ALTER TABLE order_items ADD COLUMN quantity INTEGER;
            ALTER TABLE order_items ADD COLUMN total_amount TEXT');
    }

    public function services(): ServiceQueryService { return $this->query; }
    public function serviceLifecycle(): ServiceLifecycleService { return $this->lifecycle; }
    public function queue(): JobQueue { return $this->jobs; }
    public function audit(): AuditService { return $this->auditLog; }
    public function notifications(): NotificationService { return $this->messages; }
}
