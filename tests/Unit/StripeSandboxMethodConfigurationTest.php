<?php
declare(strict_types=1);

use App\Services\BillingService;
use App\Services\StripeService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

/** @return array<string,mixed> */
function stripe_sandbox_fixture_checkout(): array
{
    return [
        'id'=>'cs_test_sc_pilot', 'object'=>'checkout.session', 'mode'=>'payment', 'status'=>'open',
        'payment_status'=>'unpaid','url'=>'https://checkout.stripe.com/c/pay/cs_test_sc_pilot',
        'livemode'=>false,'client_reference_id'=>'1','currency'=>'usd','amount_total'=>9000,
        'metadata'=>['invoice_id'=>'1','customer_id'=>'1'],
        'payment_method_configuration_details'=>['id'=>'pmc_SiteCritterFixture','parent'=>null],
    ];
}

return [
    'Sandbox Checkout sends a scoped dynamic configuration and verifies the exact provider echo' => static function (): void {
        $requests = [];
        $row = stripe_sandbox_fixture_checkout();
        $http = static function (string $method, string $url, array $headers, string $body) use (&$requests,&$row): array {
            parse_str($body,$form);
            $requests[] = [$method,$form];
            return ['status'=>200,'body'=>json_encode($row,JSON_THROW_ON_ERROR)];
        };
        $stripe = new StripeService('rk_test_123','whsec_123',$http);
        $create = static fn (StripeService $client, ?string $config='pmc_SiteCritterFixture'): array => $client->createCheckoutSession(
            1,1,'usd',9000,'https://test.sitecritter.com/success','https://test.sitecritter.com/cancel',null,$config);
        $retrieve = static fn (): array => $stripe->retrieveCheckoutSession('cs_test_sc_pilot',1,1,'usd',9000,'pmc_SiteCritterFixture');
        test_assert_same($row['url'],$create($stripe)['url']);
        test_assert_same('pmc_SiteCritterFixture',$requests[0][1]['payment_method_configuration']);
        test_assert_true(!array_key_exists('payment_method_types',$requests[0][1]));
        test_assert_same($row['url'],$retrieve()['url']);
        test_assert_same(['GET',[]],$requests[1]);
        foreach ([
            ['payment_method_configuration_details'=>null],
            ['payment_method_configuration_details'=>['id'=>'pmc_NotSiteCritter']],
            ['livemode'=>true],
            ['livemode'=>'false'],
        ] as $alteration) {
            $row = array_replace(stripe_sandbox_fixture_checkout(),$alteration);
            test_assert_throws(static fn ()=>$create($stripe),RuntimeException::class,'did not confirm');
            test_assert_throws($retrieve,RuntimeException::class,'did not confirm');
        }
        $count = count($requests);
        $live = new StripeService('rk_live_123','whsec_123',$http);
        test_assert_throws(static fn ()=>$create($live),RuntimeException::class,'test credentials');
        test_assert_throws(static fn ()=>$create($stripe,'pmc_bogus|flag'),RuntimeException::class,'could not be verified');
        test_assert_same($count,count($requests));
    },
    'Changing a configured sandbox checkout never opens a new provider session for an exposed invoice' => static function (): void {
        $app = new class(false,'https://test.sitecritter.com') extends BillingRenewalApplication {
            public mixed $pilot = 'pmc_SiteCritterFixture';
            public function config(?string $key = null, mixed $default = null): mixed
            {
                return $key === 'stripe.sandbox_payment_method_configuration' ? $this->pilot : parent::config($key,$default);
            }
        };
        $pdo = $app->db()->pdo();
        $pdo->exec('CREATE TABLE invoice_stripe_checkout_attempts (
            invoice_id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, attempt_key TEXT NOT NULL UNIQUE,
            fingerprint TEXT NOT NULL, started_epoch INTEGER NOT NULL, session_id TEXT UNIQUE
        )');
        $received = [];
        $stripe = new StripeService('sk_test_123','whsec_123',
            static function (string $method) use (&$received): array {
                $received[] = $method;
                return ['status'=>200,'body'=>json_encode(stripe_sandbox_fixture_checkout(),JSON_THROW_ON_ERROR)];
            });
        $billing = new BillingService($app,$stripe);
        $app->pilot = 'bad-configuration';
        test_assert_throws(static fn ()=>$billing->startStripeCheckoutForCustomer(1,1,null),RuntimeException::class,'could not be verified');
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM invoice_stripe_checkout_attempts')->fetchColumn());
        test_assert_same([], $received);
        $app->pilot = 'pmc_SiteCritterFixture';
        $url = $billing->startStripeCheckoutForCustomer(1,1,null);
        test_assert_same($url,$billing->startStripeCheckoutForCustomer(1,1,null));
        $attempt = $pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetchAll();
        // A paid marker can arrive between opening the session and returning
        // to it. Even a GET of the old provider session must wait for review.
        foreach (["status='paid'", "paid_at='2026-12-12 09:00:00'"] as $marker) {
            $pdo->exec("UPDATE orders SET $marker WHERE id=1");
            test_assert_throws(static fn ()=>$billing->startStripeCheckoutForCustomer(1,1,null),RuntimeException::class,
                'Check with support before paying again.');
            test_assert_same(['POST','GET'],$received);
            test_assert_same($attempt,$pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetchAll());
            test_assert_same(false,$pdo->inTransaction());
            $pdo->exec("UPDATE orders SET status='unpaid',paid_at=NULL WHERE id=1");
        }
        foreach (['pmc_DifferentFixture',''] as $after) {
            $app->pilot = $after;
            test_assert_throws(static fn ()=>$billing->startStripeCheckoutForCustomer(1,1,null),RuntimeException::class,'must be reconciled');
            test_assert_same($attempt,$pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetchAll());
        }
        test_assert_same(['POST','GET'],$received);
    },
    'An invoice on another host omits the sandbox payment setting and preserves the original fingerprint' => static function (): void {
        $app = new class(false,'https://test.sitecritter.com.example.invalid') extends BillingRenewalApplication {
            public function config(?string $key = null, mixed $default = null): mixed
            {
                return $key === 'stripe.sandbox_payment_method_configuration' ? 'pmc_SiteCritterFixture' : parent::config($key,$default);
            }
        };
        $pdo = $app->db()->pdo();
        $pdo->exec('CREATE TABLE invoice_stripe_checkout_attempts (
            invoice_id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, attempt_key TEXT NOT NULL UNIQUE,
            fingerprint TEXT NOT NULL, started_epoch INTEGER NOT NULL, session_id TEXT UNIQUE
        )');
        $form = [];
        $stripe = new StripeService('rk_live_123','whsec_123',
            static function (string $method,string $url,array $headers,string $body) use (&$form): array {
                parse_str($body,$form);
                return ['status'=>200,'body'=>json_encode(stripe_sandbox_fixture_checkout(),JSON_THROW_ON_ERROR)];
            });
        $billing = new BillingService($app,$stripe);
        $billing->startStripeCheckoutForCustomer(1,1,null);
        test_assert_true(!array_key_exists('payment_method_configuration',$form));
        $expected=hash('sha256',json_encode([1,1,'USD',9000,$form['success_url'],$form['cancel_url']],JSON_THROW_ON_ERROR));
        test_assert_same($expected,$pdo->query('SELECT fingerprint FROM invoice_stripe_checkout_attempts')->fetchColumn());
    },
];
