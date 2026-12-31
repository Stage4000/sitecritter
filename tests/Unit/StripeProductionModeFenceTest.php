<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\WebhookController;
use App\Http\Request;
use App\Http\Response;
use App\Services\BillingService;
use App\Services\StripeService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

return [
    'Production cannot settle a signed sandbox payment or one without boolean live mode' => static function (): void {
        $app = new class(url: 'https://panel.fixture.invalid') extends BillingRenewalApplication {
            public function config(?string $key = null, mixed $default = null): mixed
            {
                return $key === 'env' ? 'production' : parent::config($key,$default);
            }
        };
        $controller = new WebhookController($app);
        $deliver = static function (array $mode) use ($controller): int {
            $payload = json_encode($mode + [
                'id'=>'evt_live_only_fixture','type'=>'checkout.session.completed',
                'data'=>['object'=>['id'=>'cs_live_synthetic_renewal_fixture','object'=>'checkout.session','mode'=>'payment',
                    'status'=>'complete','payment_status'=>'paid','amount_total'=>9000,'currency'=>'usd',
                    'metadata'=>['invoice_id'=>'1','customer_id'=>'1']]],
            ], JSON_THROW_ON_ERROR);
            $ts = time();
            $signature = "t=$ts,v1=" . hash_hmac('sha256', $ts . '.' . $payload, 'whsec_renewal_fixture');
            $reply = $controller->stripe(new Request('POST','/webhooks/stripe',[],[],$payload,['HTTP_STRIPE_SIGNATURE'=>$signature]));

            return (new ReflectionProperty(Response::class,'status'))->getValue($reply);
        };
        $pdo = $app->db()->pdo();
        foreach ([[], ['livemode'=>false], ['livemode'=>1], ['livemode'=>'true'], ['livemode'=>null]] as $mode) {
            test_assert_same(400, $deliver($mode));
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
            test_assert_same('overdue', $pdo->query('SELECT status FROM invoices')->fetchColumn());
            test_assert_same('suspended', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
        }
        test_assert_same(200, $deliver(['livemode'=>true]));
        test_assert_same(200, $deliver(['livemode'=>true]));
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        foreach ($app->auditLog->logs as $entry) {
            test_assert_true(!array_key_exists('sandbox_event_sha256', $entry['context']));
        }
        test_assert_same('paid', $pdo->query('SELECT status FROM invoices')->fetchColumn());
    },
    'Billing Checkout blocks the wrong server credential mode before touching Stripe' => static function (): void {
        $scenarios = [
            ['https://panel.fixture.invalid','production','sk_test_',false],
            ['https://panel.fixture.invalid','production','rk_test_',false],
            ['https://panel.fixture.invalid','production','sk_live_',true],
            ['https://panel.fixture.invalid','production','rk_live_',true],
            ['https://panel.fixture.invalid','production','pk_live_',false],
            ['https://test.sitecritter.com','production','rk_test_',true],
            ['https://test.sitecritter.com','production','rk_live_',false],
            ['https://panel.fixture.invalid','local','sk_test_',true],
        ];
        $contacts = 0;
        foreach ($scenarios as [$url,$env,$prefix,$expected]) {
            $app = new Application(['env'=>$env,'url'=>$url]);
            $transport = static function () use (&$contacts): never {
                $contacts++;
                throw new LogicException('Synthetic checkout gate must not contact Stripe.');
            };
            $billing = new BillingService($app, new StripeService($prefix . 'SyntheticModeFixture', 'whsec_mode_fixture', $transport));
            test_assert_same($expected, $billing->stripeCheckoutEnabled());
            if (!$expected) {
                test_assert_throws(static fn () => $billing->startStripeCheckoutForCustomer(1,1,null),
                    RuntimeException::class, 'Stripe checkout is not configured.');
            }
        }
        test_assert_same(0,$contacts);
    },
    'A mode-correct API key without a signing secret cannot enter billing Checkout' => static function (): void {
        foreach ([
            ['https://panel.fixture.invalid','production','sk_live_'],
            ['https://test.sitecritter.com','production','rk_test_'],
            ['https://panel.fixture.invalid','local','sk_test_'],
        ] as [$url,$env,$prefix]) {
            // No database is configured: reaching invoice lookup would fail for the wrong reason.
            $app = new Application(['env'=>$env,'url'=>$url]);
            $transport = static function (): never { throw new LogicException('No provider request permitted.'); };
            $billing = new BillingService($app, new StripeService($prefix . 'SyntheticModeFixture', '', $transport));
            test_assert_same(false, $billing->stripeCheckoutEnabled());
            test_assert_throws(static fn () => $billing->startStripeCheckoutForCustomer(1,1,null),
                RuntimeException::class, 'No new payment was started');
        }
    },
];
