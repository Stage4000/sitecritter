<?php

declare(strict_types=1);

use App\Application;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
use App\Services\BillingService;
use App\Services\BuilderRedirectPublication;
use App\Services\StripeService;

// Invoked only by BillingSettlementTest in its disposable MariaDB database.
return static function (Application $app): void {
    $db = $app->db()->pdo();
    $db->exec("INSERT INTO roles(name) VALUES('customer')");
    $role = (int) $db->lastInsertId();
    $db->exec("INSERT INTO users(customer_id,name,email,password_hash,created_at,updated_at)
        VALUES(1,'Studio owner','studio@example.invalid','fixture',NOW(),NOW())");
    $owner = (int) $db->lastInsertId();
    $db->exec("INSERT INTO user_roles(user_id,role_id,created_at) VALUES($owner,$role,NOW());
        UPDATE plans SET builder_enabled=1 WHERE id=1");
    $invoice = $app->billing()->createOrderFromPlan(1, 1, $owner);
    $service = (int) $db->query("SELECT oi.service_id FROM order_items oi JOIN invoices i ON i.order_id=oi.order_id
        WHERE i.id=$invoice")->fetchColumn();
    // Pre-upgrade unpaid invoice. It must keep its original settlement clock
    // even though today's plan includes Builder. New orders run the real
    // claimed worker in fixtures/builder-workspace-order.php.
    test_assert_same(1, $db->exec("UPDATE subscriptions
        SET billing_model=NULL, billing_unit_amount=NULL, billing_quantity=NULL
        WHERE service_id=$service AND billing_model='builder_month_from_ready'"));
    $settle = static function (int $id) use ($app, $db, $owner): void {
        $session = 'cs_test_Builder_' . $id;
        $stripe = new StripeService('sk_test_fixture', 'whsec_disposable_settlement',
            static function (string $method, string $url, array $headers, string $body) use ($id, $session): array {
                parse_str($body, $request);
                test_assert_same((string) $id, $request['metadata']['invoice_id']);
                test_assert_same('9000', $request['line_items'][0]['price_data']['unit_amount']);
                return ['status'=>200, 'body'=>json_encode(
                    settlement_checkout_object($session, 'https://fixture.invalid/checkout', $id, 1, 9000),
                    JSON_THROW_ON_ERROR
                )];
            });
        (new BillingService($app, $stripe))->startStripeCheckoutForCustomer(1, $id, $owner);
        test_assert_same(0, (int) $db->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$id")->fetchColumn());
        settlement_deliver($app, $id, 1, reference: $session);
        settlement_deliver($app, $id, 1, reference: $session);
        test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$id")->fetchColumn());
    };
    $settle($invoice);
    test_assert_same('queued', $db->query("SELECT status FROM services WHERE id=$service")->fetchColumn());
    test_assert_same('current', $db->query("SELECT billing_status FROM services WHERE id=$service")->fetchColumn());

    // Supply only the records normally produced by provisioning. Keep the
    // actual billing state written by the signed settlement and run no worker.
    $db->exec("UPDATE services SET status='active' WHERE id=$service;
        INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES(1,$service,'studio.example.invalid',1,'dns_ready',NOW(),NOW());
        INSERT INTO websites(service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at)
        VALUES($service,'Studio','/synthetic-not-served','draft','{}',1,NOW(),NOW())");
    $site = (int) $db->lastInsertId();
    $origin = 'https://studio.example.invalid';
    $bound = new Application($app->config() + [
        'builder'=>['release_bindings'=>[$service=>['website_id'=>$site, 'customer_id'=>1, 'origin'=>$origin]]],
        'paths'=>['uploads'=>sys_get_temp_dir() . '/unused-paid-builder-' . bin2hex(random_bytes(8))],
    ]);
    $bound->builder()->createPage(1, $service, [
        'title'=>'First paid site', 'slug'=>'/', 'is_homepage'=>1, 'hero_heading'=>'Studio opening',
        'hero_body'=>'Join our first neighborhood ceramics workshop this Saturday at the studio.',
    ], $owner);
    $publisher = new BuilderRedirectPublication($bound);
    $review = $publisher->review(1, $service);
    test_assert_same(null, $review['release_error']);
    $candidate = $review['candidate']['id'];
    $revision = (int) $review['redirect_state']['revision'];
    test_assert_same($candidate, $publisher->publish(1, $service, $owner, $revision, $candidate));

    $read = static function () use ($publisher, $service): int {
        $response = (new CheckedBuilderReleaseHttp($publisher))->respond(1, $service, 'studio.example.invalid', 'GET', '/');
        return (new ReflectionProperty(Response::class, 'status'))->getValue($response);
    };
    test_assert_same(200, $read());
    $pdo = $bound->db()->pdo();
    $order = (int) $pdo->query("SELECT order_id FROM invoices WHERE id=$invoice")->fetchColumn();
    foreach ([
        "UPDATE services SET suspension_reason='manual hold' WHERE id=$service",
        "UPDATE services SET parent_hold_service_id=1 WHERE id=$service",
        "UPDATE services SET billing_status='overdue' WHERE id=$service",
        "UPDATE customers SET status='inactive' WHERE id=1",
        "UPDATE plans SET raw_hosting_pilot=1 WHERE id=1",
        "UPDATE subscriptions SET last_invoice_id=1 WHERE service_id=$service",
        "UPDATE subscriptions SET customer_id=2 WHERE service_id=$service",
        "UPDATE subscriptions SET status='cancelled' WHERE service_id=$service",
        "UPDATE subscriptions SET current_period_ends_at=NOW() WHERE service_id=$service",
        "UPDATE invoices SET customer_id=2 WHERE id=$invoice",
        "UPDATE invoices SET status='unpaid' WHERE id=$invoice",
        "UPDATE orders SET currency='EUR' WHERE id=$order",
        "UPDATE order_items SET service_id=1 WHERE order_id=$order",
        "UPDATE invoice_stripe_checkout_attempts SET session_id=LOWER(session_id) WHERE invoice_id=$invoice",
        "UPDATE payments SET amount=89 WHERE invoice_id=$invoice",
        "DELETE FROM payments WHERE invoice_id=$invoice",
        "INSERT INTO payments(invoice_id,amount,gateway,reference,paid_at,created_at)
            VALUES($invoice,90,'stripe','cs_duplicate',NOW(),NOW())",
        "UPDATE audit_logs SET context_json=JSON_SET(context_json,'$.service_ids',JSON_ARRAY(1))
            WHERE entity_id=$invoice AND action='billing.invoice_paid'",
        "DELETE FROM audit_logs WHERE entity_id=$invoice AND action='billing.invoice_paid'",
    ] as $change) {
        $pdo->beginTransaction();
        try {
            test_assert_same(1, $pdo->exec($change), $change);
            // Reuse a previously valid context. Each check must consult fresh records.
            test_assert_throws(fn() => $publisher->verifyBackupDestination($review), RuntimeException::class, 'held or inactive');
        } finally {
            $pdo->rollBack();
        }
    }
    test_assert_same($origin, $publisher->verifyBackupDestination($review));
    $renewal = settlement_renewal($db, $service, 1);
    $db->exec("UPDATE services SET billing_status='unpaid' WHERE id=$service");
    test_assert_same(404, $read());
    $settle($renewal);
    test_assert_same(200, $read());
    $db->exec("DELETE FROM payments WHERE invoice_id=$renewal");
    test_assert_same(404, $read());
    test_assert_same(null, $publisher->review(1, $service)['candidate']);
    echo "[PASS] Paid Builder release and delivery follow the exact settled period and refuse missing, expired or mismatched evidence\n";
};
