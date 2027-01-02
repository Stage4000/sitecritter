<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Services\BillingService;
use App\Services\StripeService;
use App\Controllers\AdminController;
use App\Http\Request;
use App\Http\Response;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    throw new RuntimeException('Explicit disposable MariaDB fixture configuration required.');
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, $user, $password, $options);
$database = 'sitecritter_waiver_fixture_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE ' . $database);
$originalSession = $_SESSION ?? [];
try {
    $config = ['url' => 'https://fixture.invalid', 'db' => [
        'dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password, 'options' => $options],
        'notifications' => ['email_transport' => 'log']];
    $disabled = new Application($config, new Tests\Support\BuilderOfferRuntime());
    $pdo = $disabled->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $file) {
        $sql = file_get_contents($file);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic','fixture@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
        (1,NULL,'Owner fixture','owner@example.invalid','unused',1,NOW(),NOW()),
        (2,1,'Customer fixture','customer@example.invalid','unused',1,NOW(),NOW()),
        (3,NULL,'Ordinary admin fixture','staff@example.invalid','unused',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,2,NOW()),(3,1,NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES(1,1,'Synthetic hosting',90,'USD',NOW(),NOW())");
    $app = new Application($config + ['billing' => ['initial_invoice_waivers_enabled' => true]], new Tests\Support\BuilderOfferRuntime());
    $competing = new Application($config + ['billing' => ['initial_invoice_waivers_enabled' => true]], new Tests\Support\BuilderOfferRuntime());
    $_SESSION = ['auth_user_id' => 1];
    $serviceOf = static function (int $invoice) use ($pdo): int {
        return (int) $pdo->query('SELECT oi.service_id FROM order_items oi JOIN invoices i ON i.order_id=oi.order_id WHERE i.id='.$invoice)->fetchColumn();
    };
    $unavailable = str_repeat('0', 64);
    $legacy = $disabled->billing()->createOrderFromPlan(1, 1, 2);
    test_assert_same(null, $pdo->query('SELECT stripe_checkout_exposure FROM invoices WHERE id='.$legacy)->fetchColumn());
    test_assert_same(null, $app->billing()->initialWaiverCandidate($serviceOf($legacy)));
    test_assert_throws(fn() => $app->billing()->waiveInitialInvoice($serviceOf($legacy), $legacy, 1, 'Legacy fixture', $unavailable), RuntimeException::class, 'not eligible');
    $invoice = $app->billing()->createOrderFromPlan(1, 1, 2);
    $service = $serviceOf($invoice);
    test_assert_same($invoice, (int) $app->billing()->initialWaiverCandidate($service)['id']);
    $candidate = $app->billing()->initialWaiverCandidate($service);
    test_assert_same('90.00', $candidate['total_amount']);
    test_assert_same('90.00', $candidate['renewal_amount']);
    test_assert_same('month', $candidate['interval']);
    $review = $candidate['review'];
    test_assert_same(null, $disabled->billing()->initialWaiverCandidate($service));
    $_SESSION = ['auth_user_id' => 3];
    test_assert_throws(fn() => $app->billing()->waiveInitialInvoice($service, $invoice, 3, 'Ordinary admin', $review), RuntimeException::class, 'not authorized');
    $_SESSION = ['auth_user_id' => 1];
    test_assert_throws(fn() => $app->billing()->waiveInitialInvoice($service, $invoice, 1, '', $review), RuntimeException::class, 'valid');
    test_assert_throws(fn() => $app->billing()->waiveInitialInvoice($service + 100, $invoice, 1, 'Wrong service', $review), RuntimeException::class, 'eligible service');
    $pdo->exec("CREATE TRIGGER reject_waiver_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture audit failure'");
    test_assert_throws(fn() => $app->billing()->waiveInitialInvoice($service, $invoice, 1, 'Rollback proof', $review), PDOException::class);
    $pdo->exec('DROP TRIGGER reject_waiver_audit');
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id='.$invoice)->fetchColumn());
    test_assert_same('awaiting_payment', $pdo->query('SELECT status FROM services WHERE id='.$service)->fetchColumn());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());

    $calls = 0;
    $checkoutService = null;
    $checkout = new BillingService($app, new StripeService('sk_test_fixture', 'whsec_fixture', static function () use (&$calls, &$checkoutService, $competing, $pdo, $review): array {
        $calls++;
        [$svc, $invoice] = $checkoutService;
        test_assert_same(1, (int) $pdo->query('SELECT stripe_checkout_exposure FROM invoices WHERE id='.$invoice)->fetchColumn());
        // This uses a second DB connection while the synthetic provider is still in flight.
        test_assert_throws(fn() => $competing->billing()->waiveInitialInvoice($svc, $invoice, 1, 'Concurrent request', $review), RuntimeException::class, 'not eligible');
        return ['status' => 503, 'body' => '{"error":{"message":"Synthetic outage"}}'];
    }));
    $_SESSION['_csrf_token'] = 'fixture-admin-waiver';
    $app->router()->post('/admin/services/{id}/waive-initial-invoice', [AdminController::class, 'waiveInitialInvoice']);
    $submit = static function (array $body) use ($app, $service): int {
        $request = new Request('POST', '/admin/services/' . $service . '/waive-initial-invoice', [], $body, '', ['REMOTE_ADDR' => '192.0.2.10']);
        $response = $app->router()->dispatch($request, $app);
        return (int) (new ReflectionProperty(Response::class, 'status'))->getValue($response);
    };
    $request = ['_csrf' => 'fixture-admin-waiver', 'invoice_id' => (string) $invoice, 'confirm_waiver' => '1', 'reason' => 'Fixture initial waiver', 'waiver_review' => $review];
    test_assert_same(403, $submit(array_replace($request, ['_csrf' => 'wrong'])));
    test_assert_same(422, $submit(array_replace($request, ['confirm_waiver' => '0'])));
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id='.$invoice)->fetchColumn());
    test_assert_same(422, $submit(array_diff_key($request, ['waiver_review' => true])));
    test_assert_same(422, $submit(array_replace($request, ['waiver_review' => [$review]])));
    test_assert_same(422, $submit(array_replace($request, ['waiver_review' => 'invalid'])));
    $other = $competing->db()->pdo();
    $orderId = (int) $pdo->query('SELECT order_id FROM invoices WHERE id='.$invoice)->fetchColumn();
    $untouched = static function () use ($pdo, $invoice, $orderId, $service): void {
        test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id='.$invoice)->fetchColumn());
        test_assert_same('pending', $pdo->query('SELECT status FROM orders WHERE id='.$orderId)->fetchColumn());
        test_assert_same('awaiting_payment', $pdo->query('SELECT status FROM services WHERE id='.$service)->fetchColumn());
        test_assert_same('pending_activation', $pdo->query('SELECT status FROM subscriptions WHERE service_id='.$service)->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='billing.initial_invoice_waived'")->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        test_assert_true(!$pdo->inTransaction());
    };
    $untouched();
    // A different operator changes the renewal after review, without changing the invoice ID.
    $other->exec("UPDATE subscriptions SET current_amount=125 WHERE service_id=$service");
    // A half-written Builder price is not a usable renewal.
    test_assert_same(null, $app->billing()->initialWaiverCandidate($service));
    test_assert_same(303, $submit($request));
    $untouched();
    $other->exec("UPDATE subscriptions SET billing_unit_amount=125 WHERE service_id=$service");
    $changed = $app->billing()->initialWaiverCandidate($service);
    test_assert_same('125.00', $changed['renewal_amount']);
    test_assert_true($changed['review'] !== $review);
    test_assert_same(303, $submit($request));
    $untouched();
    test_assert_same('125.00', $pdo->query('SELECT current_amount FROM subscriptions WHERE service_id='.$service)->fetchColumn());
    $other->exec("UPDATE subscriptions SET current_amount=90, billing_unit_amount=90, billing_interval='year' WHERE service_id=$service");
    test_assert_same(null, $app->billing()->initialWaiverCandidate($service));
    test_assert_same(303, $submit($request));
    $untouched();
    // Legacy contracts store the cycle but have no Builder model.
    $other->exec("UPDATE subscriptions SET billing_model=NULL,billing_unit_amount=NULL,billing_quantity=NULL WHERE service_id=$service");
    test_assert_same('year', $app->billing()->initialWaiverCandidate($service)['interval']);
    test_assert_same(303, $submit($request));
    $untouched();
    $other->exec("UPDATE subscriptions SET billing_interval='month',billing_model='builder_month_from_ready',billing_unit_amount=90,billing_quantity=1 WHERE service_id=$service");
    // All invoice and order amounts now agree with each other but differ from the reviewed invoice.
    $price = static function (int $amount) use ($other, $orderId, $invoice): void {
        $other->exec("UPDATE order_items SET unit_amount=$amount,total_amount=$amount WHERE order_id=$orderId");
        $other->exec("UPDATE orders SET total_amount=$amount WHERE id=$orderId");
        $other->exec("UPDATE invoice_items SET amount=$amount WHERE invoice_id=$invoice");
        $other->exec("UPDATE invoices SET total_amount=$amount WHERE id=$invoice");
    };
    $price(105);
    test_assert_same('105.00', $app->billing()->initialWaiverCandidate($service)['total_amount']);
    test_assert_same(303, $submit($request));
    $untouched();
    $price(90);
    $other->exec("UPDATE invoice_items SET amount=88 WHERE invoice_id=$invoice");
    test_assert_same(null, $app->billing()->initialWaiverCandidate($service));
    test_assert_same(303, $submit($request));
    $untouched();
    $other->exec("UPDATE invoice_items SET amount=90 WHERE invoice_id=$invoice");
    $other->exec("UPDATE order_items SET quantity=2 WHERE order_id=$orderId");
    test_assert_same(null, $app->billing()->initialWaiverCandidate($service));
    test_assert_same(303, $submit($request));
    $untouched();
    $other->exec("UPDATE order_items SET quantity=1 WHERE order_id=$orderId");
    test_assert_same(303, $submit(array_replace($request, ['waiver_review' => $changed['review']])));
    $untouched();
    // A catalog edit leaves both saved terms and the reviewed decision intact.
    $other->exec("UPDATE plans SET price_monthly=112 WHERE id=1");
    test_assert_same($review, $app->billing()->initialWaiverCandidate($service)['review']);
    echo "[PASS] Changed invoice, saved renewal, period and item quantity stopped before any waiver or setup job\n";
    // The customer follows the same order link on either side of an admin
    // waiver. Resolve the billed service through the actual dashboard query.
    $orderSummary = static function () use ($config, $invoice, $service): DOMXPath {
        $session = $_SESSION;
        try {
            $_SESSION = ['auth_user_id'=>2, '_csrf_token'=>'order-progress-customer'];
            $customerApp = new Application($config + [
                'name'=>'SiteCritter', 'paths'=>['views'=>dirname(__DIR__, 2) . '/views'],
            ]);
            $customerApp->router()->get('/dashboard', [App\Controllers\CustomerController::class, 'dashboard']);
            $response = $customerApp->router()->dispatch(new Request('GET', '/dashboard',
                ['invoice_search'=>'#' . $invoice], [], '', ['REMOTE_ADDR'=>'192.0.2.11']), $customerApp);
            test_assert_same(200, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
            $dom = new DOMDocument();
            @$dom->loadHTML((new ReflectionProperty(Response::class, 'body'))->getValue($response));
            $xpath = new DOMXPath($dom);
            test_assert_same(1.0, $xpath->evaluate('count(//*[@id="invoice-' . $invoice . '"])'));
            test_assert_same('/services/' . $service, $xpath->evaluate('string(//*[@data-order-stage]//a[@class="order-service"]/@href)'));
            return $xpath;
        } finally {
            $_SESSION = $session;
        }
    };
    test_assert_same('unavailable', $orderSummary()->evaluate('string(//*[@data-order-stage]/@data-order-stage)'));
    test_assert_same(303, $submit($request));
    $progress = $orderSummary();
    test_assert_same('preparing', $progress->evaluate('string(//*[@data-order-stage]/@data-order-stage)'));
    test_assert_same('Waived', $progress->evaluate('string(//*[@data-order-stage]//li[2]/small)'));
    test_assert_same(0.0, $progress->evaluate('count(//*[@data-order-stage]//form[@action="/billing/checkout"])'));
    test_assert_same(1.0, $progress->evaluate('count(//*[@data-order-stage]//a[@href="/billing/invoices/' . $invoice . '/summary"])'));
    echo "[PASS] Customer order progress opens the original service and distinguishes a waiver from a payment\n";
    test_assert_same(null, $app->billing()->initialWaiverCandidate($service));
    test_assert_throws(fn() => $checkout->startStripeCheckoutForCustomer(1, $invoice, 2), RuntimeException::class, 'not awaiting payment');
    test_assert_same(0, $calls);
    test_assert_throws(fn() => $app->billing()->waiveInitialInvoice($service, $invoice, 1, 'Duplicate', $review), RuntimeException::class, 'not eligible');
    $ledger = $pdo->query('SELECT i.status,i.paid_at,i.total_amount,o.status AS order_status,o.paid_at AS order_paid_at FROM invoices i JOIN orders o ON o.id=i.order_id WHERE i.id='.$invoice)->fetch(PDO::FETCH_ASSOC);
    test_assert_same(['status'=>'waived','paid_at'=>null,'total_amount'=>'90.00','order_status'=>'waived','order_paid_at'=>null], $ledger);
    $sub = $pdo->query('SELECT status,current_amount,billing_interval,next_invoice_at FROM subscriptions WHERE service_id='.$service)->fetch(PDO::FETCH_ASSOC);
    test_assert_same('active', $sub['status']);
    test_assert_same('90.00', $sub['current_amount']);
    test_assert_same('month', $sub['billing_interval']);
    test_assert_true(is_string($sub['next_invoice_at']) && $sub['next_invoice_at'] !== '');
    test_assert_same('queued', $pdo->query('SELECT status FROM services WHERE id='.$service)->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='billing.initial_invoice_waived' AND actor_user_id=1")->fetchColumn());

    $origin = 'https://waived.fixture.invalid';
    $publisher = new App\Services\BuilderRedirectPublication(new Application($config + [
        'builder' => ['release_bindings' => [$service => ['website_id' => 42, 'customer_id' => 1, 'origin' => $origin]]],
    ]));
    $site = ['service' => ['id' => $service, 'customer_id' => 1, 'status' => 'active', 'billing_status' => 'current',
        'service_type' => 'website_hosting', 'parent_hold_service_id' => null, 'suspension_reason' => null], 'website' => ['id' => 42]];
    $pdo->exec("UPDATE services SET status='active' WHERE id=$service;
        INSERT INTO domains (customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES(1,$service,'waived.fixture.invalid',1,'dns_ready',NOW(),NOW())");
    test_assert_same($origin, $publisher->verifyBackupDestination($site));
    foreach ([['customer_id' => 2], ['id' => $serviceOf($legacy)], ['billing_status' => 'overdue'],
        ['parent_hold_service_id' => $serviceOf($legacy)], ['suspension_reason' => 'Fixture hold'], ['status' => 'suspended']] as $override) {
        $invalid = array_replace($site, ['service' => array_replace($site['service'], $override)]);
        test_assert_throws(fn() => $publisher->verifyBackupDestination($invalid), RuntimeException::class, 'held or inactive');
    }
    $pdo->exec("UPDATE services SET suspension_reason='Fixture hold' WHERE id=$service");
    test_assert_throws(fn() => $publisher->verifyBackupDestination($site), RuntimeException::class, 'held or inactive');
    $pdo->exec("UPDATE services SET suspension_reason=NULL WHERE id=$service");
    $audit = $pdo->query("SELECT id,context_json FROM audit_logs WHERE entity_type='invoice' AND action='billing.initial_invoice_waived' AND entity_id=$invoice")->fetch(PDO::FETCH_ASSOC);
    $auditContext = json_decode((string) $audit['context_json'], true, 512, JSON_THROW_ON_ERROR);
    test_assert_same('USD', $auditContext['currency']);
    test_assert_same('90.00', $auditContext['waived_amount']);
    test_assert_same('90.00', $auditContext['renewal_amount']);
    test_assert_same('month', $auditContext['billing_interval']);
    test_assert_same(1, $auditContext['interval_count']);
    test_assert_true(!str_contains($audit['context_json'], $review));
    $writeAudit = $pdo->prepare('UPDATE audit_logs SET context_json=? WHERE id=?');
    foreach (['customer_id', 'service_id', 'invoice_id', 'order_id'] as $field) {
        $writeAudit->execute([json_encode(array_replace($auditContext, [$field => -1]), JSON_THROW_ON_ERROR), $audit['id']]);
        test_assert_throws(fn() => $publisher->verifyBackupDestination($site), RuntimeException::class, 'held or inactive');
    }
    $writeAudit->execute([$audit['context_json'], $audit['id']]);
    $pdo->exec("UPDATE domains SET status='pending_dns' WHERE service_id=$service");
    test_assert_throws(fn() => $publisher->verifyBackupDestination($site), RuntimeException::class, 'origin');
    $pdo->exec("UPDATE domains SET status='dns_ready' WHERE service_id=$service");
    test_assert_same($origin, $publisher->verifyBackupDestination($site));
    echo "[PASS] Checked publication destination accepts only exact audited waiver proof; wrong account, service, order, invoice, holds and DNS reject\n";

    $outageInvoice = $app->billing()->createOrderFromPlan(1, 1, 2);
    $checkoutService = [$serviceOf($outageInvoice), $outageInvoice];
    test_assert_throws(fn() => $checkout->startStripeCheckoutForCustomer(1, $outageInvoice, 2), RuntimeException::class, 'Stripe rejected');
    test_assert_same(1, $calls);
    test_assert_same(null, $app->billing()->initialWaiverCandidate($checkoutService[0]));
    test_assert_throws(fn() => $app->billing()->waiveInitialInvoice($checkoutService[0], $outageInvoice, 1, 'Post-outage retry', $review), RuntimeException::class, 'not eligible');
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    echo "[PASS] Legacy and exposed refusal, role/scope, audit rollback, waived ledger, renewal unchanged, Checkout-before-waiver fence across connections\n";
} finally {
    $_SESSION = $originalSession;
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE ' . $database);
}
