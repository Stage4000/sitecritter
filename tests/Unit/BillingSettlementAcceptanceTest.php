<?php
declare(strict_types=1);

use App\Services\BillingService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

function settlement_fixture_session(): array
{
    return ['id' => 'cs_settlement_fixture', 'object' => 'checkout.session', 'mode' => 'payment',
        'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 9000, 'currency' => 'usd',
        'client_reference_id' => '1', 'metadata' => ['invoice_id' => '1', 'customer_id' => '1']];
}

function settlement_fixture_deliver(BillingRenewalApplication $app, array $session, string $type = 'checkout.session.completed', bool $validSignature = true): void
{
    $payload = json_encode(['type' => $type, 'data' => ['object' => $session]], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $validSignature ? 'whsec_renewal_fixture' : 'wrong-synthetic-secret');
    (new BillingService($app))->handleStripeWebhook($payload, $signature);
}

function settlement_assert_unpaid(BillingRenewalApplication $app): void
{
    $pdo = $app->db()->pdo();
    test_assert_same('overdue', $pdo->query('SELECT status FROM invoices')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_same(['2099-01-01 00:00:00', '2099-01-01 00:00:00', '2099-01-01 00:00:00'], $pdo->query('SELECT current_period_ends_at FROM subscriptions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    test_assert_same([], $app->jobs->dispatches);
    test_assert_same([], $app->messages->notifications);
    test_assert_same([], $app->auditLog->logs);
}

return [
    'Unpaid completed checkout waits for asynchronous paid confirmation and settles only once' => static function(): void {
        $app = new BillingRenewalApplication();
        $session = settlement_fixture_session();
        $session['payment_status'] = 'unpaid';
        settlement_fixture_deliver($app, $session);
        settlement_assert_unpaid($app);
        // Failure receipts require MariaDB; SQLite must fail closed without settling.
        test_assert_throws(
            static fn () => settlement_fixture_deliver($app, $session, 'checkout.session.async_payment_failed'),
            RuntimeException::class,
            'Stripe failure evidence could not be recorded.'
        );
        test_assert_same(false, $app->db()->pdo()->inTransaction());
        settlement_assert_unpaid($app);
        $session['payment_status'] = 'paid';
        settlement_fixture_deliver($app, $session, 'checkout.session.async_payment_succeeded');
        $pdo = $app->db()->pdo();
        test_assert_same('paid', $pdo->query('SELECT status FROM invoices')->fetchColumn());
        $subscriptions = $pdo->query('SELECT * FROM subscriptions ORDER BY id')->fetchAll();
        $jobs = $app->jobs->dispatches;
        settlement_fixture_deliver($app, $session);
        settlement_fixture_deliver($app, $session, 'checkout.session.async_payment_succeeded');
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        test_assert_same($subscriptions, $pdo->query('SELECT * FROM subscriptions ORDER BY id')->fetchAll());
        test_assert_same($jobs, $app->jobs->dispatches);
        test_assert_same(false, $pdo->inTransaction());
    },
    'Signed wrong amount currency customer and malformed proof never settle or dispatch lifecycle work' => static function(): void {
        $changes = [
            ['amount_total' => 1], ['amount_total' => 9001], ['amount_total' => '9000'], ['amount_total' => 0],
            ['currency' => 'eur'], ['currency' => ['usd']], ['payment_status' => null], ['payment_status' => 'no_payment_required'],
            ['mode' => 'subscription'], ['object' => 'payment_intent'], ['status' => 'open'], ['id' => ''], ['id' => ['foreign']],
            ['metadata' => ['invoice_id' => '1', 'customer_id' => '2']], ['metadata' => ['invoice_id' => '1']],
            ['metadata' => ['invoice_id' => '01', 'customer_id' => '1']], ['metadata' => ['invoice_id' => ['1'], 'customer_id' => '1']],
            ['metadata' => ['invoice_id' => '9999999999999999999999999', 'customer_id' => '1']], ['client_reference_id' => '2'],
        ];
        foreach ($changes as $change) {
            $app = new BillingRenewalApplication();
            $session = array_replace(settlement_fixture_session(), $change);
            test_assert_throws(static fn() => settlement_fixture_deliver($app, $session), RuntimeException::class);
            settlement_assert_unpaid($app);
            test_assert_same(false, $app->db()->pdo()->inTransaction());
        }
    },
    'Unpaid async success and invalid signatures never advance billing' => static function(): void {
        $app = new BillingRenewalApplication();
        $session = settlement_fixture_session();
        $session['payment_status'] = 'unpaid';
        test_assert_throws(static fn() => settlement_fixture_deliver($app, $session, 'checkout.session.async_payment_succeeded'), RuntimeException::class);
        test_assert_throws(static fn() => settlement_fixture_deliver($app, settlement_fixture_session(), validSignature: false), RuntimeException::class);
        settlement_assert_unpaid($app);
    },
    'Canceled invoices and inconsistent invoice order ownership cannot settle' => static function(): void {
        foreach (["UPDATE invoices SET status='canceled'", 'UPDATE invoices SET customer_id=2'] as $change) {
            $app = new BillingRenewalApplication();
            $app->db()->pdo()->exec($change);
            test_assert_throws(static fn() => settlement_fixture_deliver($app, settlement_fixture_session()), RuntimeException::class);
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM payments')->fetchColumn());
            test_assert_same([], $app->jobs->dispatches);
            test_assert_same(false, $app->db()->pdo()->inTransaction());
        }
    },
    'Settlement database failure rolls back and permits the same signed payment retry' => static function(): void {
        $app = new BillingRenewalApplication();
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TRIGGER reject_payment BEFORE INSERT ON payments BEGIN SELECT RAISE(ABORT, 'Synthetic payment failure'); END");
        test_assert_throws(static fn() => settlement_fixture_deliver($app, settlement_fixture_session()), PDOException::class);
        settlement_assert_unpaid($app);
        test_assert_same(false, $pdo->inTransaction());
        $pdo->exec('DROP TRIGGER reject_payment');
        settlement_fixture_deliver($app, settlement_fixture_session());
        test_assert_same('paid', $pdo->query('SELECT status FROM invoices')->fetchColumn());
    },
    'Settlement refuses an ambient transaction without committing or rolling back caller work' => static function(): void {
        $app = new BillingRenewalApplication();
        $pdo = $app->db()->pdo();
        $pdo->beginTransaction();
        $pdo->exec("INSERT INTO service_events VALUES (1,'caller_work','Preserve caller work',NOW())");
        test_assert_throws(static fn() => settlement_fixture_deliver($app, settlement_fixture_session()), PDOException::class);
        test_assert_same(true, $pdo->inTransaction());
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        $pdo->rollBack();
        settlement_assert_unpaid($app);
    },
    'Service subscription and duplicate order links fail closed before committing settlement' => static function(): void {
        foreach (['UPDATE services SET customer_id=2 WHERE id=1',
            'UPDATE subscriptions SET customer_id=2 WHERE service_id=1',
            'INSERT INTO order_items (order_id,service_id) VALUES(1,1)'] as $change) {
            $app = new BillingRenewalApplication();
            $app->db()->pdo()->exec($change);
            test_assert_throws(static fn() => settlement_fixture_deliver($app, settlement_fixture_session()), RuntimeException::class);
            settlement_assert_unpaid($app);
        }
    },
    'Paid renewal jobs carry customer and invoice provenance while native hosting stays blocked' => static function(): void {
        $app = new BillingRenewalApplication(true);
        settlement_fixture_deliver($app, settlement_fixture_session());
        test_assert_same([2, 3], array_column(array_column($app->jobs->dispatches, 'payload'), 'service_id'));
        foreach ($app->jobs->dispatches as $job) {
            test_assert_same(1, $job['payload']['expected_customer_id']);
            test_assert_same(1, $job['payload']['paid_invoice_id']);
        }
        test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('reactivate'));
    },
];
