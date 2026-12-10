<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/RawHostingPaidOrderFixture.php';

use App\Application;
use App\Hosting\ClaimedJobAttempt;
use App\Hosting\HostingRuntimeAdapter;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use Tests\Support\RawHostingPaidOrderFixture;

/* Guest-only companion to RawHostingPaidNativeComponent.py. Never commissions a
 * runtime or publishes admission. The stock component probes independently. */
if (getenv('SITECRITTER_TENANT_SQL_DISPOSABLE') !== '1' || posix_geteuid() !== 0) {
    throw new RuntimeException('Explicit disposable root guest required.');
}
$input = json_decode((string) stream_get_contents(STDIN, 8193), true, 12, JSON_THROW_ON_ERROR);
$operation = $input['operation'] ?? null;
if (!is_array($input) || !in_array($operation, ['begin', 'verify'], true)) {
    throw new RuntimeException('Unexpected guest fixture operation.');
}
$service = $input['service_id'] ?? null;
$customer = $input['customer_id'] ?? null;
if ($service !== 90000031 || $customer !== 90000041) {
    throw new RuntimeException('Only the first reserved native component identity is allowed.');
}
$dsn = 'mysql:unix_socket=/run/sitecritter-tenant-mariadb/mariadb.sock;charset=utf8mb4';
$pdo = new PDO($dsn, 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$backend = $pdo->query('SELECT @@datadir AS datadir,@@skip_networking AS skip_networking')->fetch(PDO::FETCH_ASSOC);
if ((int) $backend['skip_networking'] !== 1
    || preg_match('~\A/var/lib/sitecritter-sql-proof-[a-zA-Z0-9_-]+/data/\z~D', (string) $backend['datadir']) !== 1) {
    throw new RuntimeException('Not the networkless component fixture database.');
}
putenv('MIGRATION_TEST_ALLOW_CREATE=1');
$database = $operation === 'begin' ? 'sitecritter_raw_order_' . bin2hex(random_bytes(8)) : ($input['database'] ?? null);
if (!is_string($database) || preg_match('/\Asitecritter_raw_order_[a-f0-9]{16}\z/D', $database) !== 1) {
    throw new RuntimeException('Invalid disposable control schema.');
}
if ($operation === 'begin') {
    $pdo->exec('CREATE DATABASE ' . $database);
}
$completed = false;
try {
    $adapter = new class implements HostingRuntimeAdapter {
        public function capabilities(): RuntimeCapabilities
        {
            return new RuntimeCapabilities(isolated: true, provision: true, suspend: true, reactivate: true,
                filesRecovery: true, databaseRecovery: true);
        }
        public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?ClaimedJobAttempt $attempt = null): RuntimeReceipt
        {
            throw new RuntimeException('Component billing fixture cannot reconcile runtime.');
        }
    };
    $app = new Application([
        'url' => RawHostingPaidOrderFixture::BASE_URL,
        'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => 'root', 'pass' => ''],
        'stripe' => ['secret_key' => 'sk_live_123', 'webhook_secret' => RawHostingPaidOrderFixture::WEBHOOK_SECRET],
        'notifications' => ['email_transport' => 'log'],
        'billing' => ['raw_hosting_pilot_plan_id' => 2, 'raw_hosting_pilot_sales_enabled' => true],
    ], $adapter);
    $db = $app->db()->pdo();
    if ($operation === 'begin') {
        $_SESSION = [];
        foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
            $body = file_get_contents($migration);
            if (!is_string($body)) {
                throw new RuntimeException('Missing fixture migration.');
            }
            $db->exec($body);
        }
        $db->exec("ALTER TABLE services AUTO_INCREMENT = $service");
        $stmt = $db->prepare("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at)
            VALUES(?,'Native paid fixture','native-fixture@example.invalid','active',NOW(),NOW())");
        $stmt->execute([$customer]);
        $db->exec("INSERT INTO products(id,name,service_type,created_at,updated_at)
            VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
            INSERT INTO plans(id,product_id,name,price_monthly,currency,builder_enabled,free_website_signup,created_at,updated_at)
            VALUES(2,1,'Native component fixture',12.50,'USD',0,0,NOW(),NOW());
            UPDATE plans SET raw_hosting_pilot=1 WHERE id=2");
        $stmt = $db->prepare('INSERT INTO customer_raw_hosting_access(customer_id,approved_at) VALUES(?,NOW())');
        $stmt->execute([$customer]);
        $invoice = $app->billing()->createOrderFromPlan($customer, 2, null);
        RawHostingPaidOrderFixture::settle($app, $invoice, $customer, 'paid', 1250);
        $queued = RawHostingPaidOrderFixture::queued($app, $customer, $invoice);
        if ($queued['service_id'] !== $service) {
            throw new RuntimeException('Paid order did not own the reserved runtime fixture ID.');
        }
        $db->exec("UPDATE jobs SET available_at='2099-01-01' WHERE type='notification.deliver'");
        $job = $app->queue()->claimNext('offline-paid-native-component');
        $claim = is_array($job) ? ClaimedJobAttempt::fromJob($job) : null;
        if ($job === null || $job['type'] !== 'service.provision' || $claim === null || $claim->jobId !== $queued['provision_job_id']) {
            throw new RuntimeException('Paid fixture did not claim its exact provision job.');
        }
        $receipt = ['database' => $database, ...$queued, 'provision_attempt_id' => $claim->attemptId];
    } else {
        foreach (['invoice_id', 'order_id', 'subscription_id', 'provision_job_id', 'provision_attempt_id'] as $key) {
            if (!is_int($input[$key] ?? null) || $input[$key] < 1) {
                throw new RuntimeException('Incomplete paid fixture binding.');
            }
        }
        $check = $db->prepare("SELECT j.payload_json FROM invoices i
            JOIN order_items oi ON oi.order_id=i.order_id
            JOIN services s ON s.id=oi.service_id AND s.customer_id=i.customer_id
            JOIN subscriptions sub ON sub.service_id=s.id
            JOIN jobs j ON j.id=? AND j.type='service.provision' AND j.status='running'
            JOIN job_attempts ja ON ja.job_id=j.id AND ja.id=? AND ja.status='running'
            WHERE i.id=? AND i.order_id=? AND i.customer_id=? AND s.id=? AND sub.id=?
              AND i.status='paid' AND s.status='queued' AND s.billing_status='paid'
              AND sub.status='pending_activation' AND sub.activated_at IS NULL
              AND sub.current_period_starts_at IS NULL AND sub.current_period_ends_at IS NULL AND sub.next_invoice_at IS NULL
              AND NOT EXISTS(SELECT 1 FROM raw_hosting_invoice_coverage c WHERE c.subscription_id=sub.id OR c.invoice_id=i.id)
              AND NOT EXISTS(SELECT 1 FROM service_events e WHERE e.service_id=s.id AND e.event_type='raw_hosting_coverage_started')");
        $check->execute([$input['provision_job_id'], $input['provision_attempt_id'], $input['invoice_id'],
            $input['order_id'], $customer, $service, $input['subscription_id']]);
        $rows = $check->fetchAll(PDO::FETCH_COLUMN);
        $binding = count($rows) === 1 ? json_decode((string) $rows[0], true, 12, JSON_THROW_ON_ERROR) : null;
        if (!is_array($binding) || ($binding['service_id'] ?? null) !== $service || ($binding['expected_customer_id'] ?? null) !== $customer) {
            throw new RuntimeException('Component smoke changed the paid claim or opened first coverage.');
        }
        $receipt = ['paid_claim_held' => true, 'first_coverage_rows' => 0];
    }
    echo json_encode($receipt, JSON_THROW_ON_ERROR), PHP_EOL;
    $completed = true;
} finally {
    if (!$completed || $operation === 'verify') {
        $pdo->exec('DROP DATABASE ' . $database);
    }
}
