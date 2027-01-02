<?php
declare(strict_types=1);

use App\Services\BillingService;
use App\Services\StripeService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

function currency_billing(BillingRenewalApplication $app, array &$requests, bool &$fail): BillingService
{
    $stripe = new StripeService('synthetic-key', 'whsec_renewal_fixture', static function(string $method, string $url, array $headers, string $body) use (&$requests, &$fail): array {
        parse_str($body, $request); $requests[] = $request;
        return $fail ? ['status' => 503, 'body' => '{"error":{"message":"Synthetic provider unavailable"}}']
            : ['status'=>200,'body'=>json_encode([
                'id'=>'cs_synthetic_currency','object'=>'checkout.session','mode'=>'payment','status'=>'open','payment_status'=>'unpaid',
                'metadata'=>$request['metadata'],'amount_total'=>(int)$request['line_items'][0]['price_data']['unit_amount'],
                'currency'=>'usd','url'=>'https://fixture.invalid/checkout',
            ],JSON_THROW_ON_ERROR)];
    });
    return new BillingService($app, $stripe);
}

function currency_deliver(BillingService $billing, int $amount = 9000, string $currency = 'usd'): void
{
    $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_currency_fixture', 'object' => 'checkout.session', 'mode' => 'payment', 'status' => 'complete',
        'payment_status' => 'paid', 'amount_total' => $amount, 'currency' => $currency,
        'metadata' => ['invoice_id' => '1', 'customer_id' => '1']]]], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $billing->handleStripeWebhook($payload, 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, 'whsec_renewal_fixture'));
}

return [
    'Saved payment evidence refuses checkout without attempting provider contact' => static function (): void {
        foreach ([
            "UPDATE invoices SET paid_at='2026-12-16 12:30:00' WHERE id=1",
            "INSERT INTO payments (invoice_id, amount, gateway, reference) VALUES (1,90,'stripe','saved_fixture')",
        ] as $evidence) {
            $app = new BillingRenewalApplication(); $requests = []; $fail = false;
            $billing = currency_billing($app, $requests, $fail); $pdo = $app->db()->pdo();
            $pdo->exec('CREATE TABLE invoice_stripe_checkout_attempts (
                invoice_id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, attempt_key TEXT NOT NULL UNIQUE,
                fingerprint TEXT NOT NULL, started_epoch INTEGER NOT NULL, session_id TEXT UNIQUE
            )');
            $pdo->exec($evidence);
            $invoiceBefore = $pdo->query('SELECT * FROM invoices')->fetchAll(PDO::FETCH_ASSOC);
            $paymentsBefore = $pdo->query('SELECT * FROM payments')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_throws(static fn () => $billing->startStripeCheckoutForCustomer(1, 1, null),
                RuntimeException::class, 'Check with support before paying again.');
            test_assert_same([], $requests);
            test_assert_same([], $app->auditLog->logs);
            test_assert_same([], $app->jobs->dispatches);
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM invoice_stripe_checkout_attempts')->fetchColumn());
            test_assert_same($invoiceBefore, $pdo->query('SELECT * FROM invoices')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($paymentsBefore, $pdo->query('SELECT * FROM payments')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same(false, $pdo->inTransaction());
        }
    },
    'Checkout and settlement reject inconsistent unsupported or malformed invoice money before effects' => static function(): void {
        foreach (["UPDATE invoices SET currency='JPY'", "UPDATE orders SET currency='EUR'", "UPDATE invoices SET currency='eur'; UPDATE orders SET currency='eur'",
            "UPDATE invoices SET total_amount='ninety'", 'UPDATE invoices SET total_amount=90.001', 'UPDATE invoices SET total_amount=89.99',
            'UPDATE orders SET total_amount=89.99', 'UPDATE invoices SET total_amount=0; UPDATE orders SET total_amount=0',
            'UPDATE invoices SET total_amount=1000000; UPDATE orders SET total_amount=1000000', 'UPDATE invoices SET customer_id=2',
            'UPDATE services SET customer_id=2 WHERE id=1', 'UPDATE subscriptions SET customer_id=2 WHERE service_id=1',
            'DELETE FROM subscriptions WHERE service_id=1', 'INSERT INTO order_items (order_id,service_id) VALUES(1,1)'] as $change) {
            $app = new BillingRenewalApplication(); $requests = []; $fail = false;
            $billing = currency_billing($app, $requests, $fail); $pdo = $app->db()->pdo(); $pdo->exec($change);
            test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(1, 1, null), RuntimeException::class);
            test_assert_same([], $requests); test_assert_same([], $app->auditLog->logs);
            test_assert_throws(static fn() => currency_deliver($billing), RuntimeException::class);
            test_assert_same('overdue', $pdo->query('SELECT status FROM invoices')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
            test_assert_same([], $app->jobs->dispatches); test_assert_same(false, $pdo->inTransaction());
        }
    },
    'Exact cents survive a failed checkout retry signed confirmation and duplicate delivery' => static function(): void {
        foreach ([['0.01', 1], ['19.99', 1999], ['999999.99', 99_999_999]] as [$decimal, $cents]) {
            $app = new BillingRenewalApplication(); $requests = []; $fail = true;
            $billing = currency_billing($app, $requests, $fail); $pdo = $app->db()->pdo();
            // SQLite analogue of migration 096 used by the real checkout path.
            $pdo->exec('CREATE TABLE invoice_stripe_checkout_attempts (
                invoice_id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, attempt_key TEXT NOT NULL UNIQUE,
                fingerprint TEXT NOT NULL, started_epoch INTEGER NOT NULL, session_id TEXT UNIQUE
            )');
            $pdo->exec("UPDATE invoices SET total_amount=$decimal,currency='usd'; UPDATE orders SET total_amount=$decimal,currency='USD'");
            test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(1, 1, null), RuntimeException::class, 'Stripe rejected the request.');
            test_assert_same('overdue', $pdo->query('SELECT status FROM invoices')->fetchColumn());
            test_assert_same([], $app->auditLog->logs); $fail = false;
            test_assert_same('https://fixture.invalid/checkout', $billing->startStripeCheckoutForCustomer(1, 1, null));
            test_assert_count(2, $requests); test_assert_same($requests[0], $requests[1]);
            test_assert_same((string) $cents, $requests[1]['line_items'][0]['price_data']['unit_amount']);
            test_assert_same('usd', $requests[1]['line_items'][0]['price_data']['currency']);
            foreach ([[$cents + 1, 'usd'], [$cents, 'eur']] as [$wrongAmount, $wrongCurrency]) {
                test_assert_throws(static fn() => currency_deliver($billing, $wrongAmount, $wrongCurrency), RuntimeException::class);
            }
            currency_deliver($billing, $cents); currency_deliver($billing, $cents);
            test_assert_same('paid', $pdo->query('SELECT status FROM invoices')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
            test_assert_same('2099-02-01 00:00:00', $pdo->query('SELECT current_period_ends_at FROM subscriptions WHERE id=1')->fetchColumn());
        }
    },
    'Unpayable invoice states and foreign customers never create a checkout request' => static function(): void {
        foreach (['paid', 'canceled', 'draft'] as $status) {
            $app = new BillingRenewalApplication(); $requests = []; $fail = false;
            $billing = currency_billing($app, $requests, $fail);
            $app->db()->pdo()->exec("UPDATE invoices SET status='$status'");
            test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(1, 1, null), RuntimeException::class, 'not awaiting payment');
            test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(2, 1, null), RuntimeException::class, 'not found');
            test_assert_same([], $requests);
        }
    },
    'Foreign subscription currency rolls back a signed payment instead of advancing a different currency ledger' => static function(): void {
        $app = new BillingRenewalApplication(); $requests = []; $fail = false;
        $billing = currency_billing($app, $requests, $fail); $pdo = $app->db()->pdo();
        $pdo->exec("UPDATE subscriptions SET currency='EUR' WHERE service_id=1");
        test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(1, 1, null), RuntimeException::class, 'USD');
        test_assert_same([], $requests);
        test_assert_throws(static fn() => currency_deliver($billing), RuntimeException::class, 'USD');
        test_assert_same('overdue', $pdo->query('SELECT status FROM invoices')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        test_assert_same([], $app->jobs->dispatches); test_assert_same([], $requests);
        $pdo->exec("UPDATE subscriptions SET currency='USD'");
        currency_deliver($billing);
        test_assert_same('paid', $pdo->query('SELECT status FROM invoices')->fetchColumn());
    },
];
