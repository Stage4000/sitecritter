<?php

declare(strict_types=1);

use App\Services\BillingService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

return [
    'Mixed renewal webhook records payment, audits hosting-only reactivation and continues supported services' => static function (): void {
        $app = new BillingRenewalApplication();
        $billing = new BillingService($app);
        $payload = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_renewal_fixture', 'object' => 'checkout.session', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 9000, 'currency' => 'usd', 'metadata' => ['invoice_id' => '1', 'customer_id' => '1']]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, 'whsec_renewal_fixture');

        // Exercise signature verification and real settlement, not a private helper.
        $billing->handleStripeWebhook($payload, $signature);

        $pdo = $app->db()->pdo();
        test_assert_same('paid', $pdo->query('SELECT status FROM invoices')->fetchColumn());
        test_assert_same('paid', $pdo->query('SELECT status FROM orders')->fetchColumn());
        test_assert_same([
            ['invoice_id' => 1, 'amount' => 90, 'gateway' => 'stripe', 'reference' => 'cs_renewal_fixture'],
        ], $pdo->query('SELECT invoice_id, amount, gateway, reference FROM payments')->fetchAll());
        test_assert_same(['current', 'current', 'current'], $pdo->query('SELECT billing_status FROM services ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same(['active', 'active', 'active'], $pdo->query('SELECT status FROM subscriptions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same(['2099-02-01 00:00:00', '2099-02-01 00:00:00', '2099-02-01 00:00:00'], $pdo->query('SELECT current_period_ends_at FROM subscriptions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same([2, 3], array_column(array_column($app->jobs->dispatches, 'payload'), 'service_id'));
        test_assert_same(['service.reactivate', 'service.reactivate'], array_column($app->jobs->dispatches, 'type'));
        test_assert_same([
            ['method' => 'markReactivating', 'service_id' => 2],
            ['method' => 'markReactivating', 'service_id' => 3],
        ], $app->lifecycle->calls);
        $blocked = array_values(array_filter($app->auditLog->logs, static fn (array $entry): bool => $entry['action'] === 'billing.reactivation_blocked'));
        test_assert_count(1, $blocked);
        test_assert_same('service', $blocked[0]['entity_type']);
        test_assert_same(1, $blocked[0]['entity_id']);
        test_assert_same(1, $blocked[0]['context']['invoice_id']);
        test_assert_true(str_contains($blocked[0]['context']['reason'], 'hosting runtime adapter'));
        test_assert_count(1, $app->messages->notifications);
        test_assert_same('billing.invoice_paid', $app->messages->notifications[0]['eventType']);

        // A redelivered webhook remains a no-op after the successful settlement.
        $subscriptions = $pdo->query('SELECT * FROM subscriptions ORDER BY id')->fetchAll();
        $audit = $app->auditLog->logs;
        $billing->handleStripeWebhook($payload, $signature);
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        test_assert_same($subscriptions, $pdo->query('SELECT * FROM subscriptions ORDER BY id')->fetchAll());
        test_assert_count(2, $app->jobs->dispatches);
        test_assert_count(2, $app->lifecycle->calls);
        test_assert_same($audit, $app->auditLog->logs);
        test_assert_count(1, $app->messages->notifications);
    },
];
