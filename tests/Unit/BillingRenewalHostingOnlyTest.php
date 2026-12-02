<?php

declare(strict_types=1);

use App\Services\BillingService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';
require_once dirname(__DIR__) . '/Support/HostingRuntimeFixture.php';

return [
    'Paid custom-site renewal binds the locked billing hold and never releases a manual hold' => static function (): void {
        $root=sys_get_temp_dir() . '/sitecritter-renewal-release-' . bin2hex(random_bytes(8));mkdir($root,0700);
        try {
            foreach ([false,true] as $manualHold) {
                $backend=new \Tests\Support\FixtureHostingRuntime();
                $app=new BillingRenewalApplication(false,'https://fixture.invalid',$backend,$root);
                $pdo=$app->db()->pdo();
                $lockedReason=$manualHold?'Synthetic manual hold':'Automatic billing suspension for overdue invoice #1.';
                $q=$pdo->prepare('UPDATE services SET suspension_reason=:reason WHERE id=1');$q->execute(['reason'=>$lockedReason]);
                // Ordinary query data cannot replace the already-locked SQL reason.
                $app->query->servicesById[1]['suspension_reason']='Synthetic stale query reason';
                $app->query->servicesById[1]['website']=null;
                $billing=new BillingService($app);
                $payload=json_encode(['type'=>'checkout.session.completed','data'=>['object'=>[
                    'id'=>'cs_bound_renewal_fixture','object'=>'checkout.session','mode'=>'payment','status'=>'complete',
                    'payment_status'=>'paid','amount_total'=>9000,'currency'=>'usd','metadata'=>['invoice_id'=>'1','customer_id'=>'1'],
                ]]],JSON_THROW_ON_ERROR);
                $timestamp=time();$signature='t='.$timestamp.',v1='.hash_hmac('sha256',$timestamp.'.'.$payload,'whsec_renewal_fixture');
                $billing->handleStripeWebhook($payload,$signature);
                $queued=array_column($app->jobs->dispatches,'payload');
                test_assert_same($manualHold?[2,3]:[1,2,3],array_column($queued,'service_id'));
                if (!$manualHold) {
                    test_assert_same(['service_id'=>1,'expected_customer_id'=>1,'paid_invoice_id'=>1,
                        'release_suspension_reason_sha256'=>hash('sha256',$lockedReason)],$queued[0]);
                }
                foreach ($queued as $job) {
                    if ($job['service_id']!==1) { test_assert_same(false,array_key_exists('release_suspension_reason_sha256',$job)); }
                }
                test_assert_same($lockedReason,$pdo->query('SELECT suspension_reason FROM services WHERE id=1')->fetchColumn());
                test_assert_same('current',$pdo->query('SELECT billing_status FROM services WHERE id=1')->fetchColumn());
                test_assert_same([], $backend->calls); // Settlement never performs host I/O.
                $before=$app->jobs->dispatches;$billing->handleStripeWebhook($payload,$signature);
                test_assert_same($before,$app->jobs->dispatches);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
            }
        } finally { rmdir($root); }
    },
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
