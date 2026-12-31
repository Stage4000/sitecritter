<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/FrontendActivationFixture.php';
require_once dirname(__DIR__) . '/Support/RawHostingPaidOrderFixture.php';

use App\Application;
use App\Hosting\ClaimedJobAttempt;
use App\Hosting\HeldNativeHostingRuntime;
use App\Hosting\HostingRuntimeAdapter;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use App\Services\AuthService;
use App\Services\RawHostingPurchasePolicy;
use Tests\Support\RawHostingPaidOrderFixture;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
if (($argv[1] ?? '') === '--renewal-worker') {
    $db = trim((string) fgets(STDIN));
    if (preg_match('/\Asitecritter_raw_order_[a-f0-9]{16}\z/D', $db) !== 1) exit(2);
    $worker = new Application([
        'db'=>['dsn'=>$dsn . ';dbname=' . $db, 'user'=>$user, 'pass'=>$password, 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
        'billing'=>['raw_hosting_recurring_enabled'=>true],
    ]);
    $workerPdo = $worker->db()->pdo();
    $sweepTime = ($argv[2] ?? '') === 'waiver' ? 1796040000 : 1794744000;
    $workerPdo->exec('SET timestamp=' . $sweepTime . ', innodb_lock_wait_timeout=8');
    echo 'ready:' . $workerPdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    flush();
    $worker->billing()->handleRenewalSweep([]);
    echo "done\n";
    exit;
}
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_raw_order_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
try {
    $_SESSION = [];
    $adapter = new class implements HostingRuntimeAdapter {
        public function capabilities(): RuntimeCapabilities
        {
            return new RuntimeCapabilities(isolated: true, provision: true, suspend: true, reactivate: true,
                filesRecovery: true, databaseRecovery: true);
        }
        public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?ClaimedJobAttempt $attempt = null): RuntimeReceipt
        {
            throw new RuntimeException('Billing fixtures never execute an actual hosting operation.');
        }
    };
    $config = ['url' => RawHostingPaidOrderFixture::BASE_URL, 'db' => [
        'dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'stripe' => ['secret_key' => 'sk_live_123', 'webhook_secret' => RawHostingPaidOrderFixture::WEBHOOK_SECRET], 'notifications' => ['email_transport' => 'log'],
        'billing' => ['raw_hosting_pilot_plan_id' => 2, 'raw_hosting_pilot_sales_enabled' => true, 'initial_invoice_waivers_enabled' => true]];
    $app = new Application($config, $adapter);
    $pdo = $app->db()->pdo();
    $seed = static function (PDO $pdo): void {
        foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
            $sql = file_get_contents($migration);
            test_assert_true(is_string($sql));
            $pdo->exec($sql);
        }
        $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at)
            VALUES(1,'Selected','one@example.invalid','active',NOW(),NOW()),(2,'Unselected','two@example.invalid','active',NOW(),NOW());
            INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
            INSERT INTO plans(id,product_id,name,price_monthly,currency,builder_enabled,free_website_signup,created_at,updated_at)
            VALUES(1,1,'Ordinary plan',90,'USD',1,0,NOW(),NOW()),(2,1,'Raw hosting fixture',12.50,'USD',0,0,NOW(),NOW());
            UPDATE plans SET raw_hosting_pilot=1 WHERE id=2;
            INSERT INTO customer_raw_hosting_access(customer_id,approved_at) VALUES(1,NOW())");
    };
    $seed($pdo);
    $ids = static fn (Application $candidate, ?int $customerId): array => array_map('intval', array_column($candidate->catalog()->listPlans($customerId), 'id'));
    test_assert_same([1], $ids($app, null));
    test_assert_same([1], $ids($app, 2));
    test_assert_same([2, 1], $ids($app, 1));
    $disabled = new Application(array_replace($config, ['billing' => ['raw_hosting_pilot_plan_id' => 2]]), $adapter);
    $unavailable = new Application($config);
    $removed = new Application(array_replace($config, ['billing' => ['raw_hosting_pilot_sales_enabled' => true]]), $adapter);
    $changed = new Application(array_replace($config, ['billing' => ['raw_hosting_pilot_plan_id' => 999, 'raw_hosting_pilot_sales_enabled' => true]]), $adapter);
    $staffState = static function (array $settings, ?HostingRuntimeAdapter $runtime = null, string $role = 'admin'): string {
        $staffApp = new class($settings, $runtime, $role) extends Application {
            /** @param array<mixed> $settings */
            public function __construct(array $settings, ?HostingRuntimeAdapter $runtime, private readonly string $fixtureRole)
            {
                parent::__construct($settings, $runtime);
            }
            public function auth(): AuthService
            {
                return new class($this, $this->fixtureRole) extends AuthService {
                    public function __construct(Application $app, private readonly string $fixtureRole) { parent::__construct($app); }
                    public function user(): ?array { return ['id' => 9, 'roles' => [$this->fixtureRole]]; }
                };
            }
        };
        return (new RawHostingPurchasePolicy($staffApp))->staffOfferState();
    };
    test_assert_same('paused', $staffState(array_replace($config, ['billing' => ['raw_hosting_pilot_plan_id' => 2]]), $adapter));
    test_assert_same('plan_unavailable', $staffState(array_replace($config, ['billing' => ['raw_hosting_pilot_sales_enabled' => true]]), $adapter));
    test_assert_same('runtime_recovery_unavailable', $staffState($config));
    test_assert_same('unknown', $staffState($config, $adapter, 'customer'));
    $_SESSION['admin_customer_preview'] = ['id' => 1];
    test_assert_same('unknown', $staffState($config, $adapter));
    unset($_SESSION['admin_customer_preview']);
    test_assert_same('configured', $staffState($config, $adapter));
    foreach ([
        ['webhook_secret' => RawHostingPaidOrderFixture::WEBHOOK_SECRET],
        ['secret_key' => 'sk_live_123'],
    ] as $incompleteStripe) {
        $withoutSettlement = array_replace($config, ['stripe' => $incompleteStripe]);
        $candidate = new Application($withoutSettlement, $adapter);
        test_assert_same('settlement_unavailable', $staffState($withoutSettlement, $adapter));
        test_assert_same([1], $ids($candidate, 1));
        test_assert_throws(fn () => $candidate->billing()->createOrderFromPlan(1, 2, null),
            RuntimeException::class, 'The selected hosting plan is not available.');
        foreach (['invoices', 'orders', 'services', 'jobs'] as $table) {
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
    }
    $noLifecycle = new class implements HostingRuntimeAdapter {
        public function capabilities(): RuntimeCapabilities
        {
            return new RuntimeCapabilities(isolated:true,provision:true,suspend:true,reactivate:false,
                filesRecovery:true,databaseRecovery:true);
        }
        public function reconcile(RuntimeTarget $target,string $state,string $operationId,?ClaimedJobAttempt $attempt=null): RuntimeReceipt
        {
            throw new RuntimeException('No live operation may run from a staff read.');
        }
    };
    test_assert_same('runtime_operations_unavailable',$staffState($config,$noLifecycle));
    // The actual held adapter can prepare and stop a tenant. Even with a
    // transport, it cannot yet resume or restore one. No call may reach it.
    $requests = 0;
    $held = new HeldNativeHostingRuntime(static function (string $message) use (&$requests): string {
        ++$requests;
        throw new LogicException('A purchase check must never contact the broker.');
    });
    $runtime = (new Application($config, $held))->hostingRuntime();
    $capabilities = $runtime->capabilities();
    test_assert_true($capabilities->supports('provision') && $capabilities->supports('suspend'));
    test_assert_same(false, $capabilities->supports('reactivate'));
    test_assert_same(false, $capabilities->filesRecovery);
    test_assert_same(false, $capabilities->databaseRecovery);
    test_assert_throws(fn () => $runtime->assertAvailable('reactivate'), RuntimeException::class,
        'Custom-site lifecycle changes require a hosting runtime adapter with accepted isolation and operation support.');
    test_assert_same('runtime_recovery_unavailable', $staffState($config, $held));
    test_assert_same([1], $ids(new Application($config, $noLifecycle), 1));
    // Isolate the pilot in this fixture. Whether a separate ordinary Builder
    // offer can be sold is independent of the customer's pilot approval.
    $pdo->exec('UPDATE plans SET is_active=0 WHERE id=1');
    test_assert_same([2], $ids($app, 1));
    foreach ([null, new HeldNativeHostingRuntime(), $held, $noLifecycle] as $incomplete) {
        $candidate = new Application($config, $incomplete);
        test_assert_same([], $ids($candidate, 1));
        test_assert_throws(fn () => $candidate->billing()->createOrderFromPlan(1, 2, null),
            RuntimeException::class, 'The selected hosting plan is not available.');
        foreach (['invoices', 'orders', 'services', 'jobs'] as $table) {
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
    }
    // Follow the actual customer-facing catalog and submit a stale plan
    // selection with a valid CSRF token and the rendered order retry key.
    $pdo->exec("INSERT INTO roles(id,name) VALUES(2,'customer');
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at)
            VALUES(2,1,'Pilot customer','pilot@example.invalid','unused',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(2,2,NOW())");
    $session = $_SESSION;
    try {
        $_SESSION = ['auth_user_id' => 2, '_csrf_token' => bin2hex(random_bytes(24))];
        $webConfig = $config + ['name' => 'Synthetic catalog',
            'paths' => ['views' => dirname(__DIR__, 2) . '/views']];
        $ordering = new Application($webConfig, $adapter);
        $web = new Application($webConfig, $held);
        $routes = (static fn () => require dirname(__DIR__, 2) . '/bootstrap/app.php')()->router();
        $visit = static function (Application $web, string $path, array $form = []) use ($routes): array {
            $request = new \App\Http\Request($form ? 'POST' : 'GET', $path, [], $form, '', ['REMOTE_ADDR' => '192.0.2.5']);
            $response = $routes->dispatch($request, $web);
            $read = static fn (string $property): mixed => (new ReflectionProperty($response, $property))->getValue($response);
            return [$read('status'), $read('headers'), $read('body')];
        };
        // An operator may retain a paid legacy plan for existing sites. Even
        // a fully capable runtime and pilot approval do not make it an offer.
        $pdo->exec('UPDATE plans SET builder_enabled=0, is_active=1 WHERE id=1');
        try {
            test_assert_same([1], array_map('intval', array_column($ordering->catalog()->plansForManagement(), 'id')));
            test_assert_same([], $ids($ordering, null));
            test_assert_same([], $ids($ordering, 2));
            test_assert_same([2], $ids($ordering, 1));
            test_assert_same(null, $ordering->catalog()->signupWebsitePlan('1')['selected']);
            [$status, , $offers] = $visit($ordering, '/catalog');
            test_assert_same(200, $status);
            test_assert_true(!str_contains($offers, 'Ordinary plan'));
            test_assert_same(1, preg_match('/name="purchase_request_key" value="([a-f0-9]{32})"/', $offers, $reviewKey));
            [$status, $headers] = $visit($ordering, '/orders', [
                '_csrf' => $_SESSION['_csrf_token'], 'plan_id' => '1', 'builder_enabled' => '1',
                'purchase_request_key' => $reviewKey[1],
            ]);
            test_assert_same(302, $status);
            test_assert_same('/catalog', $headers['Location']);
            test_assert_true(str_contains($visit($ordering, '/catalog')[2], 'The selected hosting plan is not available.'));
            test_assert_throws(fn () => $ordering->billing()->createOrderFromPlan(2, 1, null),
                RuntimeException::class, 'The selected hosting plan is not available.');
            test_assert_same(false, $ordering->db()->pdo()->inTransaction());
            foreach (['invoices', 'orders', 'customer_order_receipts', 'services', 'subscriptions', 'jobs'] as $table) {
                test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
        } finally {
            $pdo->exec('UPDATE plans SET builder_enabled=1, is_active=0 WHERE id=1');
        }
        // Take the actual pilot form's retry key before the runtime is held.
        [$status, , $catalog] = $visit($ordering, '/catalog');
        test_assert_same(200, $status);
        test_assert_true(str_contains($catalog, 'Raw hosting fixture'));
        test_assert_true(str_contains($catalog, 'name="plan_id" value="2"'));
        test_assert_same(1, preg_match('/name="purchase_request_key" value="([a-f0-9]{32})"/', $catalog, $key));
        [$status, , $heldCatalog] = $visit($web, '/catalog');
        test_assert_same(200, $status);
        test_assert_true(!str_contains($heldCatalog, 'Raw hosting fixture'));
        test_assert_true(!str_contains($heldCatalog, 'name="purchase_request_key"'));
        [$status, $headers] = $visit($web, '/orders', [
            '_csrf' => $_SESSION['_csrf_token'], 'plan_id' => '2', 'purchase_request_key' => $key[1],
        ]);
        test_assert_same(302, $status);
        test_assert_same('/catalog', $headers['Location']);
        test_assert_true(str_contains($visit($web, '/catalog')[2], 'The selected hosting plan is not available.'));
        foreach (['invoices', 'orders', 'services', 'jobs'] as $table) {
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM customer_order_receipts')->fetchColumn());
    } finally {
        $_SESSION = $session;
        $pdo->exec('UPDATE plans SET is_active=1 WHERE id=1');
    }
    test_assert_same(0, $requests);
    foreach (['plans' => 2, 'products' => 1] as $table => $record) {
        $pdo->exec("UPDATE $table SET is_active=0 WHERE id=$record");
        test_assert_same('plan_inactive_or_missing', $staffState($config, $adapter));
        test_assert_true(!in_array(2, $ids($app, 1), true));
        $pdo->exec("UPDATE $table SET is_active=1 WHERE id=$record");
    }
    $pdo->exec('UPDATE plans SET raw_hosting_pilot=0 WHERE id=2');
    test_assert_same('plan_not_eligible', $staffState($config, $adapter));
    test_assert_true(!in_array(2, $ids($app, 1), true));
    $pdo->exec('UPDATE plans SET raw_hosting_pilot=1 WHERE id=2');
    foreach ([
        "currency='EUR'",
        "price_monthly=0.00",
        "price_monthly=0.49",
        "price_monthly=1000000.00",
        "billing_model='domain_annual', billing_unit_amount=12.50",
    ] as $unsupported) {
        $pdo->exec("UPDATE plans SET $unsupported WHERE id=2");
        test_assert_same('unsupported_price', $staffState($config, $adapter));
        test_assert_same([1], $ids($app, 1));
        try {
            $app->billing()->createOrderFromPlan(1, 2, null);
            throw new LogicException('An unpayable private plan must not create an invoice.');
        } catch (RuntimeException) {
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn());
        }
        $pdo->exec("UPDATE plans SET currency='USD', price_monthly=12.50, billing_model=NULL, billing_unit_amount=NULL WHERE id=2");
    }
    test_assert_same('configured', $staffState($config, $adapter));
    test_assert_same([2, 1], $ids($app, 1));
    test_assert_same([1], $ids($disabled, 1));
    test_assert_same([1], $ids(new Application($config, new Tests\Support\BuilderOfferRuntime()), 1));
    test_assert_same([], $ids($unavailable, 1));
    test_assert_same([1], $ids($removed, 1));
    test_assert_same([1], $ids($changed, 1));
    foreach ([[$app, 2], [$disabled, 1], [$unavailable, 1], [$removed, 1], [$changed, 1]] as [$candidate, $customerId]) {
        try {
            $candidate->billing()->createOrderFromPlan($customerId, 2, null);
            throw new LogicException('Restricted purchase should have failed.');
        } catch (RuntimeException $error) {
            test_assert_same('The selected hosting plan is not available.', $error->getMessage());
        }
    }
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $invoice = $app->billing()->createOrderFromPlan(1, 2, null);
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id=' . $invoice)->fetchColumn());
    test_assert_same('12.50', (string) $pdo->query('SELECT total_amount FROM invoices WHERE id=' . $invoice)->fetchColumn());
    test_assert_same(null, $pdo->query('SELECT stripe_checkout_exposure FROM invoices WHERE id=' . $invoice)->fetchColumn());
    test_assert_same('awaiting_payment', $pdo->query('SELECT status FROM services WHERE plan_id=2')->fetchColumn());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    test_assert_throws(fn () => RawHostingPaidOrderFixture::queued($app, 1, $invoice), RuntimeException::class, 'exact queued paid');
    $pay = static function (string $paymentStatus, int $amount, ?int $invoiceToPay = null) use ($app, $invoice): void {
        RawHostingPaidOrderFixture::settle($app, $invoiceToPay ?? $invoice, 1, $paymentStatus, $amount);
    };
    $pay('unpaid', 1250);
    try {
        $pay('paid', 1249);
        throw new LogicException('A mismatched signed payment must not settle.');
    } catch (RuntimeException $error) {
        test_assert_same('Stripe payment does not match the invoice.', $error->getMessage());
    }
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id=' . $invoice)->fetchColumn());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    $pdo->exec('SET timestamp = 1793444400'); // Paid one hour before the fixture becomes available.
    $pay('paid', 1250);
    for ($replay = 0; $replay < 20; ++$replay) {
        $pay('paid', 1250);
    }
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . $invoice)->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    $pdo->exec('SET timestamp = DEFAULT');
    test_assert_same('paid', $pdo->query('SELECT status FROM invoices WHERE id=' . $invoice)->fetchColumn());
    $rawService = $pdo->query('SELECT * FROM services WHERE plan_id=2')->fetch(PDO::FETCH_ASSOC);
    test_assert_true(is_array($rawService));
    test_assert_same('queued', $rawService['status']);
    test_assert_same('paid', $rawService['billing_status']);
    $subscription = $pdo->query('SELECT * FROM subscriptions WHERE service_id=' . (int) $rawService['id'])->fetch(PDO::FETCH_ASSOC);
    test_assert_true(is_array($subscription));
    test_assert_same('pending_activation', $subscription['status']);
    test_assert_same($invoice, (int) $subscription['last_invoice_id']);
    $queuedProof = RawHostingPaidOrderFixture::queued($app, 1, $invoice);
    test_assert_same((int) $rawService['id'], $queuedProof['service_id']);
    test_assert_same((int) $subscription['id'], $queuedProof['subscription_id']);
    test_assert_same((int) $pdo->query("SELECT id FROM jobs WHERE type='service.provision'")->fetchColumn(), $queuedProof['provision_job_id']);
    test_assert_throws(fn () => RawHostingPaidOrderFixture::queued($app, 2, $invoice), RuntimeException::class, 'exact queued paid');
    // The pilot-only coverage ledger is an insert-once snapshot, not a renewal writer.
    // Roll this isolated probe back so the rest of the paid-admission fixture is unchanged.
    $pdo->beginTransaction();
    try {
        $pdo->exec('INSERT INTO raw_hosting_invoice_coverage
            (subscription_id,invoice_id,starts_at_utc,ends_at_utc,period_kind,amount_cents,currency,created_at_utc)
            VALUES (' . (int) $subscription['id'] . ',' . $invoice .
            ",'2027-01-20 12:34:56.123456','2027-02-20 12:34:56.123456','first',1250,'USD',UTC_TIMESTAMP(6))");
        test_assert_throws(fn () => RawHostingPaidOrderFixture::queued($app, 1, $invoice), RuntimeException::class, 'without coverage');
        $pdo->exec('INSERT INTO invoices (customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at)
            SELECT customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at
            FROM invoices WHERE id=' . $invoice);
        $otherInvoice = (int) $pdo->lastInsertId();
        $insertCoverage = static function (int $targetInvoice, string $start, string $end) use ($pdo, $subscription): void {
            $stmt = $pdo->prepare('INSERT INTO raw_hosting_invoice_coverage
                (subscription_id,invoice_id,starts_at_utc,ends_at_utc,period_kind,amount_cents,currency,created_at_utc)
                VALUES (?,?,?,? ,?,?,?,UTC_TIMESTAMP(6))');
            $stmt->execute([(int) $subscription['id'], $targetInvoice, $start, $end, 'bridge', 2893, 'USD']);
        };
        try {
            $insertCoverage($otherInvoice, '2027-01-20 12:34:56.123456', '2027-03-01 00:00:00');
            throw new LogicException('A second invoice must not claim the same subscription/start.');
        } catch (PDOException $error) {
            test_assert_same('23000', $error->getCode());
        }
        try {
            $insertCoverage($otherInvoice, '2027-02-20 12:34:56.123456', '2027-02-20 12:34:56.123456');
            throw new LogicException('A zero-length coverage period must be refused.');
        } catch (PDOException $error) {
            test_assert_same('23000', $error->getCode());
        }
        try {
            $pdo->exec('UPDATE raw_hosting_invoice_coverage SET amount_cents=1 WHERE invoice_id=' . $invoice);
            throw new LogicException('An invoiced coverage snapshot must not be mutable.');
        } catch (PDOException $error) {
            test_assert_same('45000', $error->getCode());
        }
        try {
            $pdo->exec('DELETE FROM raw_hosting_invoice_coverage WHERE invoice_id=' . $invoice);
            throw new LogicException('An invoiced coverage snapshot must not be deletable.');
        } catch (PDOException $error) {
            test_assert_same('45000', $error->getCode());
        }
        // Existing parent deletion must still work; InnoDB cascades bypass row triggers.
        $pdo->exec('DELETE FROM invoices WHERE id=' . $invoice);
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM raw_hosting_invoice_coverage WHERE invoice_id=' . $invoice)->fetchColumn());
    } finally {
        $pdo->rollBack();
    }
    foreach (['activated_at','current_period_starts_at','current_period_ends_at','next_invoice_at'] as $field) {
        test_assert_same(null, $subscription[$field]);
    }
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='raw_hosting_prepaid'")->fetchColumn());
    $setup = (new App\Services\OnboardingService())->serviceChecklist($rawService + ['builder_enabled' => 0]);
    test_assert_same('Website setup is in progress', $setup['next_step']['title']);
    test_assert_same('/services/' . $rawService['id'] . '#website', $setup['next_step']['action_url']);
    test_assert_same('We received your payment and queued setup. Your service is not ready yet.',
        $pdo->query("SELECT message FROM notifications WHERE customer_id=1 AND event_type='billing.invoice_paid'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE customer_id=1 AND event_type='billing.invoice_paid'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
    $pdo->exec("UPDATE subscriptions SET next_invoice_at=DATE_SUB(NOW(), INTERVAL 1 DAY)");
    $removed->billing()->handleRenewalSweep([]);
    $changed->billing()->handleRenewalSweep([]);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
    $pdo->exec("UPDATE services SET status='runtime_ready' WHERE plan_id=2");
    $held = (new App\Services\OnboardingService())->serviceChecklist(array_replace($rawService, ['status' => 'runtime_ready']));
    test_assert_same('Public delivery is still on hold', $held['next_step']['title']);
    test_assert_same('waiting', $held['next_step']['status']);
    $app->billing()->handleRenewalSweep([]);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
    $pdo->exec("UPDATE services SET status='suspended' WHERE plan_id=2");
    $app->billing()->handleRenewalSweep([]);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
    // A status edit alone must not start billing, even if an invoice date was forced due.
    $pdo->exec("UPDATE services SET status='active' WHERE plan_id=2;
        UPDATE plans SET price_monthly=33.00 WHERE id=2;
        DELETE FROM customer_raw_hosting_access WHERE customer_id=1");
    $app->billing()->handleRenewalSweep([]);
    $app->billing()->handleRenewalSweep([]);
    // Even a due, active subscription must not fall into generic renewal until raw quoting is wired.
    $pdo->exec("UPDATE subscriptions SET status='active' WHERE service_id=" . (int) $rawService['id']);
    $app->billing()->handleRenewalSweep([]);
    // The durable prepayment marker still holds the service if the current plan is reclassified.
    $pdo->exec("UPDATE plans SET raw_hosting_pilot=0 WHERE id=2");
    $app->billing()->handleRenewalSweep([]);
    $renewal = $pdo->query("SELECT i.id,i.status,i.total_amount FROM invoices i JOIN orders o ON o.id=i.order_id
        WHERE o.order_type='renewal' AND i.customer_id=1")->fetchAll(PDO::FETCH_ASSOC);
    test_assert_same([], $renewal);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_same('active', $pdo->query('SELECT status FROM services WHERE plan_id=2')->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.reactivate'")->fetchColumn());
    $invoiceSummary = static function (int $id, int $customer = 1, bool $details = false) use ($config): array {
        $receiptApp = new class($config + ['paths'=>['views'=>dirname(__DIR__, 2).'/views']], $customer) extends Application {
            public function __construct(array $config, private readonly int $customer) { parent::__construct($config); }
            public function render(string $template, array $data = [], int $status = 200): App\Http\Response
            {
                return new App\Http\Response($this->view()->renderStandalone($template, $data), $status);
            }
            public function auth(): AuthService
            {
                return new class($this, $this->customer) extends AuthService {
                    public function __construct(Application $app, private readonly int $customer) { parent::__construct($app); }
                    public function refreshUser(): ?array { return $this->user(); }
                    public function user(): ?array { return ['id'=>7, 'customer_id'=>$this->customer, 'roles'=>['customer']]; }
                    public function hasRole(string $role): bool { return $role === 'customer'; }
                    public function inCustomerSupport(): bool { return false; }
                };
            }
        };
        $receiptApp->router()->get('/billing/invoices/{id}/summary', [App\Controllers\CustomerController::class, 'downloadInvoiceSummary']);
        $receiptApp->router()->get('/billing/invoices/{id}', [App\Controllers\CustomerInvoiceDetailsController::class, 'details']);
        $path = '/billing/invoices/' . $id . ($details ? '' : '/summary');
        $response = $receiptApp->router()->dispatch(new App\Http\Request('GET', $path, [], [], '', []), $receiptApp);
        return [(new ReflectionProperty(App\Http\Response::class, 'status'))->getValue($response),
            (new ReflectionProperty(App\Http\Response::class, 'body'))->getValue($response)];
    };
    [$summaryStatus, $summaryBody] = $invoiceSummary($invoice);
    test_assert_same(200, $summaryStatus);
    test_assert_true(!str_contains($summaryBody, 'Recorded hosting period:'));
    $charge = $pdo->query('SELECT description, amount FROM invoice_items WHERE invoice_id=' . $invoice)->fetch();
    test_assert_true(is_array($charge));
    test_assert_true(str_contains($summaryBody, "Recorded invoice lines:\n- " . $charge['description'] . ': ' . $charge['amount'] . ' USD'));
    test_assert_same(404, $invoiceSummary($invoice, 2)[0]);
    // Exercise the native admission/billing boundary against the original signed fixture payment.
    $pdo->exec("UPDATE subscriptions SET status='pending_activation',next_invoice_at=NULL WHERE id=" . $subscription['id']);
    $clock = new App\Services\RawHostingAvailabilityBilling();
    $serviceId = (int) $rawService['id'];
    $pending = static fn(int $customer=1): ?int => App\Services\RawHostingCoverageSummary::pendingInitialInvoiceForWebsite($pdo,$customer,$serviceId);
    test_assert_same($invoice,$pending());
    test_assert_same(null,$pending(2));
    $paymentChange = $pdo->prepare('UPDATE payments SET amount=? WHERE invoice_id=?');
    $paymentChange->execute(['12.51',$invoice]);
    test_assert_same(null,$pending());
    $paymentChange->execute(['12.50',$invoice]);
    test_assert_same($invoice,$pending());
    $apply = static fn (int $customer = 1) => App\Services\ServiceLifecycleTransaction::run($pdo, $serviceId,
        static fn (array $locked) => $clock->start($pdo, $locked, $customer, 77));
    test_assert_throws(fn () => $clock->start($pdo, $rawService, 1, 77), RuntimeException::class, 'locked');
    test_assert_throws(fn () => $apply(2), RuntimeException::class, 'locked');
    $pdo->exec("UPDATE services SET status='runtime_ready' WHERE id=" . $serviceId);
    test_assert_throws(fn () => $apply(), RuntimeException::class, 'locked');
    $pdo->exec("UPDATE services SET status='active' WHERE id=" . $serviceId);
    // Roll back a successful effect before commit, as a failed admission transaction would.
    test_assert_throws(fn () => App\Services\ServiceLifecycleTransaction::run($pdo, $serviceId,
        static function (array $locked) use ($pdo, $clock): void {
            $clock->start($pdo, $locked, 1, 77);
            throw new RuntimeException('simulated subsequent write failure');
        }), RuntimeException::class, 'simulated subsequent write failure');
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM raw_hosting_invoice_coverage')->fetchColumn());
    test_assert_same(null, $pdo->query('SELECT activated_at FROM subscriptions WHERE id=' . $subscription['id'])->fetchColumn());
    // The ledger stores microseconds; neither endpoint may be rounded on replay.
    foreach ([
        ['2026-10-31 12:00:00.000000', '2026-11-30 12:00:00.000000', 'fixture verified exact replay'],
        ['2026-10-31 12:00:00.000001', '2026-11-30 12:00:00.000000', 'disagrees with first coverage'],
        ['2026-10-31 12:00:00.000000', '2026-11-30 12:00:00.000001', 'disagrees with first coverage'],
        ['2026-10-31 12:00:00.000000', '2026-11-29 12:00:00.000000', 'disagrees with first coverage'],
    ] as [$storedStart,$storedEnd,$result]) {
        test_assert_throws(fn () => App\Services\ServiceLifecycleTransaction::run($pdo,$serviceId,
            static function (array $locked) use ($pdo,$clock,$subscription,$invoice,$storedStart,$storedEnd): void {
                $pdo->prepare("UPDATE subscriptions SET activated_at='2026-10-31 12:00:00' WHERE id=?")
                    ->execute([$subscription['id']]);
                $pdo->prepare("INSERT INTO raw_hosting_invoice_coverage
                    (subscription_id,invoice_id,starts_at_utc,ends_at_utc,period_kind,amount_cents,currency,created_at_utc)
                    VALUES(?,?,?,?,'first',1250,'USD',UTC_TIMESTAMP(6))")
                    ->execute([$subscription['id'],$invoice,$storedStart,$storedEnd]);
                $clock->start($pdo,$locked,1,77);
                throw new RuntimeException('fixture verified exact replay');
            }),RuntimeException::class,$result);
    }
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM raw_hosting_invoice_coverage')->fetchColumn());
    test_assert_same(null,$pdo->query('SELECT activated_at FROM subscriptions WHERE id='.$subscription['id'])->fetchColumn());
    // Real MariaDB ledger, service lock and billing adapter. Only runtime setup
    // and frontend observations are synthetic; no listener or provider is touched.
    $pdo->exec((string) file_get_contents(dirname(__DIR__, 2) . '/native/frontend-activation-schema.sql'));
    $q = $pdo->prepare("INSERT INTO websites(service_id,name,site_path,builder_enrolled,created_at,updated_at)
        VALUES(?,'Raw fixture',?,0,NOW(),NOW())");
    $q->execute([$serviceId, "/var/lib/sitecritter/tenants/service-$serviceId/public"]);
    $q = $pdo->prepare("INSERT INTO domains(service_id,customer_id,domain_name,status,is_primary,created_at,updated_at)
        VALUES(?,1,'site.customer.invalid','dns_ready',1,NOW(),NOW())");
    $q->execute([$serviceId]);
    // Leave unrelated email delivery queued without executing it in this fixture.
    $pdo->exec("UPDATE jobs SET available_at='2099-01-01' WHERE type='notification.deliver'");
    $origin = $app->queue()->claimNext('synthetic-raw-provision');
    test_assert_same('service.provision', $origin['type'] ?? null);
    $originAttempt = App\Hosting\ClaimedJobAttempt::fromJob($origin);
    test_assert_true($originAttempt !== null);
    test_assert_true($app->queue()->complete($originAttempt->jobId, $originAttempt->attemptId));
    $pdo->exec("UPDATE services SET status='runtime_ready' WHERE id=" . $serviceId);
    $maintenance = new SiteCritter\Native\FrontendMaintenance($app, new class implements SiteCritter\Native\FrontendMaintenanceExecutor {
        public function assertAvailable(): void {}
        public function publish(ClaimedJobAttempt $claim): array { throw new LogicException('Fixture uses the activation observer.'); }
    });
    $frontendJobId = $maintenance->enqueue($serviceId, $originAttempt);
    $frontendJob = $app->queue()->claimNext('synthetic-raw-frontend');
    test_assert_same($frontendJobId, (int) ($frontendJob['id'] ?? 0));
    $observer = new ActivationFixtureObserver($pdo);
    $withoutBilling = new SiteCritter\Native\FrontendActivation($app, $observer);
    test_assert_throws(fn () => $withoutBilling->run($frontendJob), RuntimeException::class, 'raw_hosting_activation_billing_unavailable');
    test_assert_same('runtime_ready', $pdo->query('SELECT status FROM services WHERE id=' . $serviceId)->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM raw_hosting_invoice_coverage')->fetchColumn());
    test_assert_same(false, in_array('publish', $observer->events, true));
    $activation = new SiteCritter\Native\FrontendActivation($app, $observer, rawBilling: $clock);
    // Restore the synthetic marker after testing how an explicitly raw plan
    // behaves when the historical prepayment evidence is unavailable.
    $planId = (int) $pdo->query('SELECT plan_id FROM services WHERE id=' . $serviceId)->fetchColumn();
    $priorFlag = (int) $pdo->query('SELECT raw_hosting_pilot FROM plans WHERE id=' . $planId)->fetchColumn();
    $pdo->exec('UPDATE plans SET raw_hosting_pilot=1 WHERE id=' . $planId);
    $hideMarker = $pdo->prepare("UPDATE service_events SET event_type='fixture_raw_prepaid_hidden'
        WHERE service_id=? AND event_type='raw_hosting_prepaid'");
    $hideMarker->execute([$serviceId]);
    test_assert_same(1,$hideMarker->rowCount());
    try {
        test_assert_throws(fn () => $activation->run($frontendJob),RuntimeException::class,'one exact paid admission');
        test_assert_same('runtime_ready', $pdo->query('SELECT status FROM services WHERE id=' . $serviceId)->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM raw_hosting_invoice_coverage')->fetchColumn());
        test_assert_true(!in_array('publish',$observer->events,true));
    } finally {
        $restoreMarker = $pdo->prepare("UPDATE service_events SET event_type='raw_hosting_prepaid'
            WHERE service_id=? AND event_type='fixture_raw_prepaid_hidden'");
        $restoreMarker->execute([$serviceId]);
        $restoreFlag = $pdo->prepare('UPDATE plans SET raw_hosting_pilot=? WHERE id=?');
        $restoreFlag->execute([$priorFlag,$planId]);
    }
    // The prepayment marker alone is not enough: refuse before the observer
    // reserves any frontend state if the original invoice no longer matches.
    $alterPayment = $pdo->prepare('UPDATE payments SET amount=? WHERE invoice_id=?');
    $alterPayment->execute(['12.51',$invoice]);
    try {
        test_assert_throws(fn () => $activation->run($frontendJob),RuntimeException::class,'original settled invoice');
        test_assert_same([],array_values(array_intersect($observer->events,['inputs','hold','publish'])));
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM raw_hosting_invoice_coverage')->fetchColumn());
        test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id=' . $serviceId)->fetchColumn());
    } finally {
        $alterPayment->execute(['12.50',$invoice]);
    }
    // Internally consistent ledger rows still cannot grant first coverage
    // outside the original protected offer's supported payment terms.
    $rewriteFixtureMoney = static function (string $amount, string $currency) use ($pdo, $invoice, $subscription): void {
        $order = $pdo->prepare('SELECT order_id FROM invoices WHERE id=?');
        $order->execute([$invoice]);
        $id = (int) $order->fetchColumn(); $order->closeCursor();
        $pdo->prepare('UPDATE subscriptions SET current_amount=?,currency=? WHERE id=?')->execute([$amount,$currency,$subscription['id']]);
        $pdo->prepare('UPDATE orders SET total_amount=?,currency=? WHERE id=?')->execute([$amount,$currency,$id]);
        $pdo->prepare('UPDATE invoices SET total_amount=?,currency=? WHERE id=?')->execute([$amount,$currency,$invoice]);
        $pdo->prepare('UPDATE order_items SET total_amount=?,unit_amount=? WHERE order_id=?')->execute([$amount,$amount,$id]);
        $pdo->prepare('UPDATE invoice_items SET amount=? WHERE invoice_id=?')->execute([$amount,$invoice]);
        $pdo->prepare('UPDATE payments SET amount=? WHERE invoice_id=?')->execute([$amount,$invoice]);
    };
    foreach ([['12.50','EUR'],['0.49','USD'],['1000000.00','USD']] as [$amount,$currency]) {
        $rewriteFixtureMoney($amount,$currency);
        try {
            test_assert_throws(fn () => $clock->assertPendingInvoice($pdo,$serviceId,1),RuntimeException::class,'supported USD card amount');
            test_assert_throws(fn () => $activation->run($frontendJob),RuntimeException::class,'supported USD card amount');
            test_assert_same([],array_values(array_intersect($observer->events,['inputs','hold','publish'])));
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM raw_hosting_invoice_coverage')->fetchColumn());
            test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id='.$serviceId)->fetchColumn());
        } finally { $rewriteFixtureMoney('12.50','USD'); }
    }
    foreach (['0.50','999999.99'] as $amount) {
        $rewriteFixtureMoney($amount,'USD');
        try { $clock->assertPendingInvoice($pdo,$serviceId,1); }
        finally { $rewriteFixtureMoney('12.50','USD'); }
    }
    $clock->assertPendingInvoice($pdo,$serviceId,1);
    $observer->hook = static function (string $stage) use ($pdo, $frontendJobId): void {
        if ($stage === 'available' && $pdo->query('SELECT status FROM jobs WHERE id=' . $frontendJobId)->fetchColumn() === 'completed') {
            throw new RuntimeException('simulate worker loss before notice');
        }
    };
    $pdo->exec('SET timestamp = 1793448000'); // 2026-10-31 12:00:00 UTC
    test_assert_throws(fn () => $activation->run($frontendJob), RuntimeException::class, 'simulate worker loss before notice');
    $observer->hook = null;
    test_assert_same('accepted', $pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
    test_assert_same('completed', $pdo->query('SELECT status FROM jobs WHERE id=' . $frontendJobId)->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    $pdo->exec('SET timestamp = 1793534400'); // A later notice retry must not move the clock.
    $activationId = (int) $pdo->query('SELECT id FROM hosting_frontend_activations')->fetchColumn();
    $frontendAttempt = ClaimedJobAttempt::fromJob($frontendJob);
    test_assert_true($frontendAttempt !== null);
    $billingProof = RawHostingPaidOrderFixture::acceptedBilling($app, $queuedProof, $originAttempt, $frontendAttempt, $activationId);
    test_assert_same('2026-10-31 12:00:00.000000', $billingProof['starts_at_utc']);
    test_assert_same('2026-11-30 12:00:00.000000', $billingProof['ends_at_utc']);
    test_assert_throws(fn () => RawHostingPaidOrderFixture::acceptedBilling($app, $queuedProof, $originAttempt,
        new ClaimedJobAttempt($frontendAttempt->jobId, $frontendAttempt->attemptId + 1), $activationId),
        RuntimeException::class, 'exact accepted raw billing');
    test_assert_same('2026-10-31 12:00:00', $pdo->query('SELECT activated_at FROM subscriptions WHERE id=' . $subscription['id'])->fetchColumn());
    $pdo->exec("UPDATE services SET status='suspended' WHERE id=" . $serviceId);
    test_assert_throws(fn () => $activation->releaseNotice($activationId), RuntimeException::class);
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    $pdo->exec("UPDATE services SET status='active' WHERE id=" . $serviceId);
    // Returning to active does not make the superseded proof current again.
    test_assert_throws(fn () => $activation->releaseNotice($activationId), RuntimeException::class);
    $pdo->exec('SET timestamp = DEFAULT');
    $covered = $pdo->query('SELECT * FROM raw_hosting_invoice_coverage')->fetch(PDO::FETCH_ASSOC);
    test_assert_same($invoice, (int) $covered['invoice_id']);
    test_assert_same('first', $covered['period_kind']);
    test_assert_same('2026-10-31 12:00:00.000000', $covered['starts_at_utc']);
    test_assert_same('2026-11-30 12:00:00.000000', $covered['ends_at_utc']);
    test_assert_same(1250, (int) $covered['amount_cents']);
    test_assert_same(null,$pending());
    [$summaryStatus, $summaryBody] = $invoiceSummary($invoice);
    test_assert_same(200, $summaryStatus);
    test_assert_true(str_contains($summaryBody, "Recorded hosting period: First prepaid period\nCoverage starts: 2026-10-31 12:00:00 UTC\nCoverage ends (exclusive): 2026-11-30 12:00:00 UTC"));
    test_assert_same('USD', $covered['currency']);
    test_assert_same('2026-11-30 12:00:00', $pdo->query('SELECT next_invoice_at FROM subscriptions WHERE id=' . $subscription['id'])->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='raw_hosting_coverage_started'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
    // The default worker still does not produce raw invoices.
    $pdo->exec('SET timestamp = 1796040000'); // November 30 at 12:00 UTC.
    $app->billing()->handleRenewalSweep([]);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
    $rawEnabled = $config;
    $rawEnabled['billing']['raw_hosting_recurring_enabled'] = true;
    $recurring = new Application($rawEnabled, $adapter);
    $recurring->db()->pdo()->exec('SET timestamp = 1796040000');
    $competingSweeps = static function (int $service, string $scenario) use ($pdo, $database, $server): void {
        // Both sweeps see the due subscription before either has its service lock.
        // Observe only our own workers on the explicitly disposable fixture server.
        $pdo->beginTransaction();
        $q = $pdo->prepare('SELECT id FROM services WHERE id=? FOR UPDATE');
        $q->execute([$service]);
        test_assert_same($service, (int) $q->fetchColumn());
        $workers = [];
        try {
            foreach ([1,2] as $_worker) {
                $process = proc_open([PHP_BINARY, __FILE__, '--renewal-worker', $scenario], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
                test_assert_true(is_resource($process));
                $workers[] = [$process,$pipes];
                fwrite($pipes[0], $database . "\n");
                fclose($pipes[0]);
                stream_set_timeout($pipes[1], 8);
                stream_set_timeout($pipes[2], 8);
                test_assert_same(1, preg_match('/\Aready:(\d+)\s*\z/D', (string) fgets($pipes[1]), $match));
                $deadline = microtime(true)+3;
                do {
                    $probe = $server->prepare('SELECT COMMAND,INFO,TIME_MS FROM information_schema.PROCESSLIST WHERE ID=? AND DB=?');
                    $probe->execute([(int) $match[1], $database]);
                    $observed = $probe->fetch(PDO::FETCH_ASSOC);
                    $probe->closeCursor();
                    $waiting = is_array($observed) && in_array($observed['COMMAND'], ['Query','Execute'], true)
                        && (float) $observed['TIME_MS'] >= 50 && str_starts_with(ltrim((string) $observed['INFO']), 'SELECT * FROM services')
                        && str_contains((string) $observed['INFO'], 'FOR UPDATE');
                    if (!$waiting) usleep(20_000);
                } while (!$waiting && microtime(true) < $deadline);
                test_assert_true($waiting, 'Expected both raw sweeps to reach the service lock.');
            }
            $pdo->commit();
            foreach ($workers as [$process,$pipes]) {
                $result = stream_get_contents($pipes[1]);
                test_assert_same("done\n", $result, (string)stream_get_contents($pipes[2]));
                test_assert_same('', stream_get_contents($pipes[2]));
                fclose($pipes[1]); fclose($pipes[2]);
                test_assert_same(0, proc_close($process));
            }
        } finally {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($workers as [$process,$pipes]) {
                if (is_resource($process)) proc_terminate($process);
                foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
                if (is_resource($process)) proc_close($process);
            }
        }
    };
    $sideEffects = static fn (): array => array_map(
        static fn (string $table): int => (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(),
        ['orders','order_items','invoices','invoice_items','payments','notifications','jobs','raw_hosting_invoice_coverage','invoice_stripe_checkout_attempts']
    );
    $beforeWaiver = $sideEffects();
    $waivers = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM raw_hosting_bridge_waivers')->fetchColumn();
    test_assert_same(0, $waivers()); // The default-off sweep never advances coverage.
    $pdo->exec("CREATE TRIGGER reject_waiver_event BEFORE INSERT ON service_events
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit write failure'");
    try {
        test_assert_throws(fn () => $recurring->billing()->handleRenewalSweep([]), RuntimeException::class, 'require review');
        test_assert_same(0, $waivers());
        test_assert_same('2026-11-30 12:00:00', $pdo->query('SELECT next_invoice_at FROM subscriptions')->fetchColumn());
    } finally {
        $pdo->exec('DROP TRIGGER reject_waiver_event');
    }
    // A valid payment alone cannot substitute for unique raw admission.
    $pdo->exec("INSERT INTO service_events(service_id,event_type,message,created_at)
        VALUES ($serviceId,'raw_hosting_prepaid','Duplicate fixture marker',NOW())");
    $duplicateMarker = (int) $pdo->lastInsertId();
    test_assert_throws(fn () => $recurring->billing()->handleRenewalSweep([]), RuntimeException::class, 'require review');
    test_assert_same(0, $waivers());
    $pdo->exec('DELETE FROM service_events WHERE id=' . $duplicateMarker);
    $competingSweeps($serviceId, 'waiver');
    $recurring->billing()->handleRenewalSweep([]);
    test_assert_same(1, $waivers());
    test_assert_same($beforeWaiver, $sideEffects());
    $waived = $pdo->query('SELECT * FROM raw_hosting_bridge_waivers')->fetch(PDO::FETCH_ASSOC);
    test_assert_same($invoice, (int) $waived['first_invoice_id']);
    test_assert_same(21, (int) $waived['calculated_cents']);
    test_assert_same(21, (int) $waived['waived_cents']);
    test_assert_same('2026-11-30 12:00:00', $waived['starts_at_utc']);
    test_assert_same('2026-12-01 00:00:00', $waived['ends_at_utc']);
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='renewal_bridge_waived'")->fetchColumn());
    test_assert_throws(fn () => $pdo->exec('UPDATE raw_hosting_bridge_waivers SET waived_cents=21'), PDOException::class, 'immutable');
    test_assert_throws(fn () => $pdo->exec('DELETE FROM raw_hosting_bridge_waivers'), PDOException::class, 'immutable');
    $savedPeriod = App\Services\RawHostingCoverageSummary::latestForWebsite($pdo, 1, $serviceId);
    test_assert_same('2026-11-30 12:00:00 UTC', $savedPeriod['endsAt']);
    test_assert_same(['startsAt'=>'2026-11-30 12:00:00 UTC','endsAt'=>'2026-12-01 00:00:00 UTC','amount'=>'$0.21'],
        $savedPeriod['waiver']);
    test_assert_same(null, App\Services\RawHostingCoverageSummary::latestForWebsite($pdo, 2, $serviceId));
    foreach ([true, false] as $details) {
        [$status, $body] = $invoiceSummary($invoice, 1, $details);
        test_assert_same(200, $status);
        foreach (['Additional hosting at no charge', '$0.00 USD', '$0.21 USD', '2026-12-01 00:00:00 UTC'] as $detail) {
            test_assert_true(str_contains($body, $detail), $detail);
        }
        test_assert_same(404, $invoiceSummary($invoice, 2, $details)[0]);
    }
    echo "PASS a failed waiver audit rolls back, replay preserves one free period and only the owner sees its receipt.\n";
    $pdo->exec("UPDATE services SET status='suspended' WHERE id=" . $serviceId);
    $pdo->exec("UPDATE plans SET raw_hosting_pilot=1,price_monthly=12.50 WHERE id=2;
        INSERT INTO customer_raw_hosting_access(customer_id,approved_at) VALUES(1,NOW())");
    $pdo->exec('SET timestamp = 1792062000'); // October 15 at 11:00 UTC.
    $initialTwo = $app->billing()->createOrderFromPlan(1, 2, null);
    $pay('paid', 1250, $initialTwo);
    $other = (int) $pdo->query('SELECT service_id FROM subscriptions WHERE last_invoice_id=' . $initialTwo)->fetchColumn();
    test_assert_true($other > $serviceId);
    $pdo->exec("UPDATE services SET status='active' WHERE id=" . $other);
    $pdo->exec('SET timestamp = 1792065600'); // October 15 at 12:00 UTC.
    App\Services\ServiceLifecycleTransaction::run($pdo, $other, static fn (array $locked) => $clock->start($pdo, $locked, 1, 78));
    $recurring->db()->pdo()->exec('SET timestamp = 1794744000');
    $firstReceipt = $pdo->prepare('UPDATE payments SET amount=? WHERE invoice_id=?');
    $firstReceipt->execute(['12.49', $initialTwo]);
    test_assert_throws(fn () => $recurring->billing()->handleRenewalSweep([]), RuntimeException::class, 'require review');
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_type='renewal'")->fetchColumn());
    $firstReceipt->execute(['12.50', $initialTwo]);

    $changeStart = $pdo->prepare('UPDATE subscriptions SET current_period_starts_at=? WHERE service_id=?');
    $changeStart->execute(['2026-10-15 12:00:01', $other]);
    test_assert_throws(fn () => $recurring->billing()->handleRenewalSweep([]), RuntimeException::class, 'require review');
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_type='renewal'")->fetchColumn());
    $changeStart->execute(['2026-10-15 12:00:00', $other]);
    echo "PASS raw renewal issues no invoice when the prior payment or current period start disagrees with coverage.\n";
    $competingSweeps($other, 'invoice');
    $recurring->db()->pdo()->exec('SET timestamp = 1794744000');
    $recurring->billing()->handleRenewalSweep([]);
    $quotes = $pdo->query("SELECT c.*,i.total_amount,i.status FROM raw_hosting_invoice_coverage c
        JOIN subscriptions sub ON sub.id=c.subscription_id JOIN invoices i ON i.id=c.invoice_id
        WHERE sub.service_id=".$other." AND c.period_kind<>'first' ORDER BY c.id")->fetchAll(PDO::FETCH_ASSOC);
    test_assert_same(1, count($quotes));
    $bridge = $quotes[0];
    test_assert_same('bridge', $bridge['period_kind']);
    test_assert_same('2026-11-15 12:00:00.000000', $bridge['starts_at_utc']);
    test_assert_same('2026-12-01 00:00:00.000000', $bridge['ends_at_utc']);
    test_assert_same('6.46', (string) $bridge['total_amount']);
    test_assert_same(646, (int) $bridge['amount_cents']);
    test_assert_same('unpaid', $bridge['status']);
    test_assert_same(404, $invoiceSummary((int)$bridge['invoice_id'])[0]);
    $pdo->exec('SET timestamp = 1796299200'); // December 3 at 12:00 UTC.
    $firstReceipt->execute(['12.49', $initialTwo]);
    $beforeSettlement = $pdo->query('SELECT * FROM subscriptions WHERE service_id=' . $other)->fetch(PDO::FETCH_ASSOC);
    test_assert_throws(fn () => $pay('paid', 646, (int)$bridge['invoice_id']), RuntimeException::class, 'previous exact paid coverage');
    test_assert_same($beforeSettlement, $pdo->query('SELECT * FROM subscriptions WHERE service_id=' . $other)->fetch(PDO::FETCH_ASSOC));
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id=' . (int)$bridge['invoice_id'])->fetchColumn());
    test_assert_same(0, (int)$pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . (int)$bridge['invoice_id'])->fetchColumn());
    $firstReceipt->execute(['12.50', $initialTwo]);
    $pay('paid', 646, (int) $bridge['invoice_id']);
    $pay('paid', 646, (int) $bridge['invoice_id']);
    [$summaryStatus, $summaryBody] = $invoiceSummary((int)$bridge['invoice_id']);
    test_assert_same(200, $summaryStatus);
    $coverageCustomer = (int) $pdo->query('SELECT customer_id FROM services WHERE id=' . $other)->fetchColumn();
    $hostPeriod = App\Services\RawHostingCoverageSummary::latestForWebsite($pdo,$coverageCustomer,$other);
    test_assert_same(['invoiceId'=>(int)$bridge['invoice_id'],'label'=>'Prorated period to the next billing month',
        'startsAt'=>'2026-11-15 12:00:00 UTC','endsAt'=>'2026-12-01 00:00:00 UTC'],$hostPeriod);
    test_assert_same(null,App\Services\RawHostingCoverageSummary::latestForWebsite($pdo,$coverageCustomer + 999,$other));
    test_assert_true(str_contains($summaryBody, "Recorded hosting period: Prorated period to the next billing month\nCoverage starts: 2026-11-15 12:00:00 UTC\nCoverage ends (exclusive): 2026-12-01 00:00:00 UTC"));
    $afterBridge = $pdo->query('SELECT current_period_starts_at,current_period_ends_at,next_invoice_at FROM subscriptions WHERE service_id=' . $other)->fetch(PDO::FETCH_ASSOC);
    test_assert_same(['current_period_starts_at'=>'2026-11-15 12:00:00', 'current_period_ends_at'=>'2026-12-01 00:00:00',
        'next_invoice_at'=>'2026-12-01 00:00:00'], $afterBridge);
    $recurring->db()->pdo()->exec('SET timestamp = 1796299200');
    $firstReceipt->execute(['6.45', (int)$bridge['invoice_id']]);
    test_assert_throws(fn () => $recurring->billing()->handleRenewalSweep([]), RuntimeException::class, 'require review');
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM raw_hosting_invoice_coverage WHERE period_kind='monthly'")->fetchColumn());
    $firstReceipt->execute(['6.46', (int)$bridge['invoice_id']]);
    // An imported legacy snapshot can agree with its order and payment but
    // still not represent the contract's calendar. Only this disposable
    // fixture removes the immutability trigger while constructing that row.
    $pdo->exec('DROP TRIGGER raw_coverage_no_update');
    $changeKind = $pdo->prepare('UPDATE raw_hosting_invoice_coverage SET period_kind=? WHERE invoice_id=?');
    try {
        $changeKind->execute(['monthly', (int)$bridge['invoice_id']]);
        test_assert_throws(fn () => $recurring->billing()->handleRenewalSweep([]), RuntimeException::class, 'require review');
        $issued = $pdo->prepare('SELECT COUNT(*) FROM raw_hosting_invoice_coverage WHERE starts_at_utc=?');
        $issued->execute(['2026-12-01 00:00:00']);
        test_assert_same(0, (int)$issued->fetchColumn());
        test_assert_same($afterBridge,$pdo->query('SELECT current_period_starts_at,current_period_ends_at,next_invoice_at
            FROM subscriptions WHERE service_id=' . $other)->fetch(PDO::FETCH_ASSOC));
    } finally {
        $changeKind->execute(['bridge', (int)$bridge['invoice_id']]);
        $pdo->exec("CREATE TRIGGER raw_coverage_no_update BEFORE UPDATE ON raw_hosting_invoice_coverage
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Raw hosting invoice coverage is immutable'");
    }
    echo "PASS settlement and later monthly renewal recheck the previous payment without advancing coverage on mismatches.\n";
    $recurring->billing()->handleRenewalSweep([]);
    $regular = $pdo->query("SELECT c.*,i.total_amount,i.status FROM raw_hosting_invoice_coverage c
        JOIN subscriptions sub ON sub.id=c.subscription_id JOIN invoices i ON i.id=c.invoice_id
        WHERE sub.service_id=".$other." AND c.period_kind='monthly'")->fetch(PDO::FETCH_ASSOC);
    test_assert_same('2026-12-01 00:00:00.000000', $regular['starts_at_utc']);
    test_assert_same('2027-01-01 00:00:00.000000', $regular['ends_at_utc']);
    test_assert_same('12.50', (string) $regular['total_amount']);
    $pay('paid', 1250, (int) $regular['invoice_id']);
    test_assert_same('2027-01-01 00:00:00', $pdo->query('SELECT next_invoice_at FROM subscriptions WHERE service_id='.$other)->fetchColumn());
    echo "PASS raw paid admission, first availability, guarded subminimum and fixed late-settled calendar renewals.\n";
    // The latest saved period needs its exact receipt. Do not fall back to the
    // older bridge, and keep the ordinary invoice statement available.
    $monthlyInvoice = (int) $regular['invoice_id'];
    [$detailsStatus, $detailsBody] = $invoiceSummary((int)$bridge['invoice_id'], $coverageCustomer, true);
    test_assert_same(200, $detailsStatus);
    test_assert_true(str_contains($detailsBody, 'Paid hosting period'));
    test_assert_true(str_contains($detailsBody, '2026-11-15 12:00:00 UTC'));
    test_assert_true(str_contains($detailsBody, '2026-12-01 00:00:00 UTC'));
    test_assert_true(!str_contains($detailsBody, '2027-01-01 00:00:00 UTC'));
    test_assert_same([404, 'Invoice not found.'], $invoiceSummary((int)$bridge['invoice_id'], $coverageCustomer + 999, true));
    $amount = $pdo->prepare('UPDATE payments SET amount=? WHERE invoice_id=?');
    $amount->execute(['12.49', $monthlyInvoice]);
    test_assert_same(null, App\Services\RawHostingCoverageSummary::latestForWebsite($pdo, $coverageCustomer, $other));
    [$summaryStatus, $summaryBody] = $invoiceSummary($monthlyInvoice);
    test_assert_same(200, $summaryStatus);
    test_assert_true(!str_contains($summaryBody, 'Recorded hosting period:'));
    [$detailsStatus, $detailsBody] = $invoiceSummary($monthlyInvoice, $coverageCustomer, true);
    test_assert_same(200, $detailsStatus);
    test_assert_true(str_contains($detailsBody, 'Saved invoice'));
    test_assert_true(!str_contains($detailsBody, 'Paid hosting period'));
    $amount->execute(['12.50', $monthlyInvoice]);
    [$detailsStatus, $detailsBody] = $invoiceSummary($monthlyInvoice, $coverageCustomer, true);
    test_assert_same(200, $detailsStatus);
    test_assert_true(str_contains($detailsBody, '2027-01-01 00:00:00 UTC'));
    test_assert_same($monthlyInvoice, App\Services\RawHostingCoverageSummary::latestForWebsite($pdo, $coverageCustomer, $other)['invoiceId'] ?? null);
    $monthOrder = (int)$pdo->query('SELECT order_id FROM invoices WHERE id='.$monthlyInvoice)->fetchColumn();
    foreach ([
        ['orders', 'total_amount', '12.49', 'id', '12.50'],
        ['order_items', 'quantity', 2, 'order_id', 1],
        ['order_items', 'unit_amount', '12.49', 'order_id', '12.50'],
        ['order_items', 'total_amount', '12.49', 'order_id', '12.50'],
        ['orders', 'currency', 'EUR', 'id', 'USD'],
    ] as [$table, $column, $wrong, $key, $right]) {
        $corrupt = $pdo->prepare("UPDATE $table SET $column=? WHERE $key=?");
        $corrupt->execute([$wrong, $monthOrder]);
        test_assert_same(null, App\Services\RawHostingCoverageSummary::latestForWebsite($pdo, $coverageCustomer, $other));
        [$summaryStatus, $summaryBody] = $invoiceSummary($monthlyInvoice);
        test_assert_same(200, $summaryStatus);
        test_assert_true(!str_contains($summaryBody, 'Recorded hosting period:'));
        [$detailsStatus, $detailsBody] = $invoiceSummary($monthlyInvoice, $coverageCustomer, true);
        test_assert_same(200, $detailsStatus);
        test_assert_true(!str_contains($detailsBody, 'Paid hosting period'));
        $corrupt->execute([$right, $monthOrder]);
        test_assert_same($monthlyInvoice, App\Services\RawHostingCoverageSummary::latestForWebsite($pdo, $coverageCustomer, $other)['invoiceId'] ?? null);
    }
    echo "PASS the latest website and invoice period is withheld without the exact saved receipt.\n";

    // The same $12.50 contract at different activation times. Each fixture
    // runs alone so even a single unexpected payment, reminder or job is visible.
    $restart = static function (string $at) use ($rawEnabled, $adapter): void {
        $worker = new Application($rawEnabled, $adapter);
        $worker->db()->pdo()->exec('SET timestamp=' . (new DateTimeImmutable($at . ' UTC'))->getTimestamp());
        $worker->billing()->handleRenewalSweep([]);
    };
    // Exercise the customer Checkout service without network access. Reopening
    // a payable invoice must retrieve the exact same pending session.
    $checkoutCalls = [];
    $sessions = [];
    $transport = static function (string $method, string $url, array $headers, string $body) use (&$checkoutCalls, &$sessions): array {
        $checkoutCalls[] = $method;
        if ($method === 'POST') {
            parse_str($body, $form);
            $id = 'cs_disposable_raw_' . $form['client_reference_id'];
            test_assert_true(!isset($sessions[$id]));
            test_assert_same('1', $form['line_items'][0]['quantity']);
            $sessions[$id] = [
                'id'=>$id,'url'=>'https://fixture.invalid/' . $id,'object'=>'checkout.session','mode'=>'payment',
                'status'=>'open','payment_status'=>'unpaid','metadata'=>$form['metadata'],
                'currency'=>$form['line_items'][0]['price_data']['currency'],
                'amount_total'=>(int) $form['line_items'][0]['price_data']['unit_amount'],
            ];
        } else {
            test_assert_same('GET', $method);
            $id = basename($url);
            test_assert_true(isset($sessions[$id]));
        }
        return ['status'=>200, 'body'=>json_encode($sessions[$id], JSON_THROW_ON_ERROR)];
    };
    $checkout = new App\Services\BillingService($app,
        new App\Services\StripeService('synthetic-key', RawHostingPaidOrderFixture::WEBHOOK_SECRET, $transport));
    $firstOfMonth = '2026-12-01 00:00:00';
    $nextMonth = '2027-01-01 00:00:00';
    foreach ([[0,1], [1,2074], [49,101606], [50,103680], [51,105754], [0,1,true]] as $case) {
        [$cents, $seconds] = $case;
        $downtime = $case[2] ?? false;
        $edge = (new DateTimeImmutable($firstOfMonth . ' UTC'))->modify("-$seconds seconds");
        $activationTime = $edge->modify('-1 month')->getTimestamp();
        $pdo->exec('SET timestamp=' . ($activationTime - 60));
        $firstId = $app->billing()->createOrderFromPlan(1, 2, null);
        $pay('paid', 1250, $firstId);
        $site = (int) $pdo->query('SELECT service_id FROM subscriptions WHERE last_invoice_id=' . $firstId)->fetchColumn();
        $pdo->exec("UPDATE services SET status='active' WHERE id=" . $site);
        $pdo->exec('SET timestamp=' . $activationTime);
        App\Services\ServiceLifecycleTransaction::run($pdo, $site, static fn (array $locked) => $clock->start($pdo, $locked, 1, 100 + $cents));
        $state = static fn (): array => $pdo->query("SELECT sub.*,s.billing_status,s.status AS site_status
            FROM subscriptions sub JOIN services s ON s.id=sub.service_id WHERE s.id=" . $site)->fetch(PDO::FETCH_ASSOC);
        $quotesFor = static fn (string $kind): array => $pdo->query("SELECT c.*,i.total_amount,i.status
            FROM raw_hosting_invoice_coverage c JOIN invoices i ON i.id=c.invoice_id
            WHERE c.subscription_id=" . (int) $state()['id'] . " AND c.period_kind='$kind'")->fetchAll(PDO::FETCH_ASSOC);
        $saved = $state();
        $startAt = $edge->format('Y-m-d H:i:s');
        test_assert_same($startAt, $saved['next_invoice_at']);
        $priorCount = $waivers();
        $effects = $sideEffects();
        $restart($edge->modify('-1 second')->format('Y-m-d H:i:s'));
        test_assert_same($saved, $state());
        if ($downtime) {
            // The scheduler missed a one-second free period. If the following
            // invoice fails to persist, the waiver must roll back with it.
            $pdo->exec("CREATE TRIGGER fail_catch_up BEFORE INSERT ON invoices
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic monthly invoice failure'");
            try {
                test_assert_throws(fn () => $restart($firstOfMonth), RuntimeException::class, 'require review');
                test_assert_same($priorCount, $waivers());
                test_assert_same($saved, $state());
                test_assert_same($effects, $sideEffects());
            } finally {
                $pdo->exec('DROP TRIGGER fail_catch_up');
            }
            $restart($firstOfMonth);
            test_assert_same(1, count($quotesFor('monthly')));
            test_assert_same($priorCount + 1, $waivers());
            $restart($firstOfMonth);
        } else {
            $restart($startAt);
            $restart($startAt);
        }
        $bridgeRows = $quotesFor('bridge');
        $checkoutCalls = [];
        $pdo->exec('SET timestamp = 1796299200'); // Late payments on December 3.
        if ($cents < 50) {
            test_assert_same([], $bridgeRows);
            test_assert_throws(fn () => $checkout->startStripeCheckoutForCustomer(1, $firstId, null),
                RuntimeException::class, 'not awaiting payment');
            test_assert_same([], $checkoutCalls);
            if (!$downtime) {
                test_assert_same($effects, $sideEffects());
                test_assert_same($saved['billing_status'], $state()['billing_status']);
            }
            test_assert_same($priorCount + 1, $waivers());
            $free = $pdo->query('SELECT * FROM raw_hosting_bridge_waivers WHERE first_invoice_id=' . $firstId)->fetch(PDO::FETCH_ASSOC);
            test_assert_same($cents, (int) $free['calculated_cents']);
            test_assert_same($cents, (int) $free['waived_cents']);
            test_assert_same($startAt, $free['starts_at_utc']);
            test_assert_same($firstOfMonth, $free['ends_at_utc']);
            test_assert_same($firstId, (int) $state()['last_invoice_id']);
            test_assert_same('active', $state()['site_status']);
            $history = App\Services\ServiceActivity::storedPage($pdo, 1, $site, 'billing', 1);
            test_assert_same(1, count(array_filter($history['rows'], static fn (array $event): bool =>
                str_contains($event['message'], 'covered at no charge'))));
        } else {
            test_assert_same($priorCount, $waivers());
            test_assert_same(1, count($bridgeRows));
            test_assert_same('unpaid', $bridgeRows[0]['status']);
            test_assert_same($startAt . '.000000', $bridgeRows[0]['starts_at_utc']);
            test_assert_same($firstOfMonth . '.000000', $bridgeRows[0]['ends_at_utc']);
            test_assert_same('0.' . $cents, (string) $bridgeRows[0]['total_amount']);
            test_assert_same($startAt, $state()['next_invoice_at']);
            $bridgeId = (int) $bridgeRows[0]['invoice_id'];
            test_assert_throws(fn () => $checkout->startStripeCheckoutForCustomer(2, $bridgeId, null),
                RuntimeException::class, 'Invoice not found');
            $sessionId = 'cs_disposable_raw_' . $bridgeId;
            for ($open = 0; $open < 2; ++$open) {
                test_assert_same('https://fixture.invalid/' . $sessionId, $checkout->startStripeCheckoutForCustomer(1, $bridgeId, null));
            }
            test_assert_same(['POST','GET'], $checkoutCalls);
            test_assert_same($cents, $sessions[$sessionId]['amount_total']);
            test_assert_same('usd', $sessions[$sessionId]['currency']);
            test_assert_same('unpaid', $quotesFor('bridge')[0]['status']);
            $pay('paid', $cents, $bridgeId);
            $pay('paid', $cents, $bridgeId);
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . $bridgeId)->fetchColumn());
        }
        test_assert_same($firstOfMonth, $state()['next_invoice_at']);
        test_assert_same($startAt, $state()['current_period_starts_at']);
        if ($cents === 49) {
            $changeStart->execute([$edge->modify('+1 second')->format('Y-m-d H:i:s'), $site]);
            test_assert_throws(fn () => $restart($firstOfMonth), RuntimeException::class, 'require review');
            test_assert_same([], $quotesFor('monthly'));
            $changeStart->execute([$startAt, $site]);
            $firstReceipt->execute(['12.49', $firstId]);
            test_assert_throws(fn () => $restart($firstOfMonth), RuntimeException::class, 'require review');
            test_assert_same([], $quotesFor('monthly'));
            test_assert_same(null, App\Services\RawHostingCoverageSummary::latestForWebsite($pdo, 1, $site));
            $firstReceipt->execute(['12.50', $firstId]);
        }
        $restart('2026-12-03 12:00:00');
        $restart('2026-12-03 12:01:00');
        $monthly = $quotesFor('monthly');
        test_assert_same(1, count($monthly));
        test_assert_same($firstOfMonth . '.000000', $monthly[0]['starts_at_utc']);
        test_assert_same($nextMonth . '.000000', $monthly[0]['ends_at_utc']);
        test_assert_same('12.50', (string) $monthly[0]['total_amount']);
        $monthlyId = (int) $monthly[0]['invoice_id'];
        if ($cents === 49) {
            $firstReceipt->execute(['12.49', $firstId]);
            test_assert_throws(fn () => $pay('paid', 1250, $monthlyId), RuntimeException::class, 'previous exact paid coverage');
            test_assert_same('unpaid', $quotesFor('monthly')[0]['status']);
            $firstReceipt->execute(['12.50', $firstId]);
        }
        $pay('paid', 1250, $monthlyId);
        $pay('paid', 1250, $monthlyId);
        test_assert_same($nextMonth, $state()['next_invoice_at']);
        test_assert_same($monthlyId, (int) $state()['last_invoice_id']);
        test_assert_same($cents < 50, str_contains($invoiceSummary($firstId, 1, true)[1], 'Additional hosting at no charge'));
        test_assert_true(!str_contains($invoiceSummary($monthlyId, 1, true)[1], 'Additional hosting at no charge'));
        $scenario = $downtime ? 'after downtime' : 'on schedule';
        echo "PASS $cents-cent partial period $scenario keeps one exact ledger outcome and the full monthly price after restart.\n";
    }

    // Two independent connections review the same untouched synthetic account.
    $_SESSION = [];
    $pdo->exec("INSERT INTO customers(name,billing_email,status,created_at,updated_at)
        VALUES('Approval review fixture','raw-review@example.invalid','active',NOW(),NOW())");
    $reviewCustomer = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO users(name,email,password_hash,created_at,updated_at)
        VALUES('Fixture admin','raw-admin@example.invalid','unused',NOW(),NOW())");
    $fixtureAdmin = (int) $pdo->lastInsertId();
    $approvalApp = static fn () => new class($config, $fixtureAdmin) extends Application {
        public function __construct(array $config, private readonly int $fixtureAdmin) { parent::__construct($config); }
        public function auth(): AuthService
        {
            return new class($this, $this->fixtureAdmin) extends AuthService {
                public function __construct(Application $app, private readonly int $fixtureAdmin) { parent::__construct($app); }
                public function refreshUser(): ?array { return ['id' => $this->fixtureAdmin, 'roles' => ['admin']]; }
            };
        }
    };
    $firstReview = new App\Services\RawHostingAccess($approvalApp());
    $secondReview = new App\Services\RawHostingAccess($approvalApp());
    $initial = $firstReview->review($reviewCustomer);
    test_assert_true(is_array($initial));
    test_assert_same(false, $initial['approved']);
    test_assert_same(true, $secondReview->setApproval($reviewCustomer, true, $initial['receipt']));
    $newReview = $secondReview->review($reviewCustomer);
    test_assert_true(is_array($newReview));
    test_assert_same(true, $secondReview->setApproval($reviewCustomer, false, $newReview['receipt']));
    test_assert_throws(fn () => $firstReview->setApproval($reviewCustomer, true, $initial['receipt']),
        RuntimeException::class, 'changed since you opened');
    test_assert_same(false, $firstReview->review($reviewCustomer)['approved'] ?? null);
    test_assert_same(2, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE entity_type='customer'
        AND entity_id=" . $reviewCustomer . " AND action LIKE 'hosting.raw_access_%'")->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM services WHERE customer_id=' . $reviewCustomer)->fetchColumn());
    echo "PASS an old raw-hosting approval cannot undo another connection's later revoke.\n";
} finally {
    $server->exec('DROP DATABASE `' . $database . '`');
}

// Use a separate empty database and worker queue for the ordinary paid path.
$builderDatabase = 'sitecritter_raw_order_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $builderDatabase . '`');
try {
    $config['db']['dsn'] = $dsn . ';dbname=' . $builderDatabase;
    $config['billing'] = [];
    $exercise = require __DIR__ . '/fixtures/builder-workspace-order.php';
    $sessions = [];
    $exercise($config, $seed, $transport);
} finally {
    $server->exec('DROP DATABASE `' . $builderDatabase . '`');
}
