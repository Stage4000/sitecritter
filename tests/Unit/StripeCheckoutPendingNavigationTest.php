<?php

declare(strict_types=1);

use App\Services\AuthService;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\BillingService;
use App\Services\StripeService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

return [
    'Completed Stripe Checkout returns to the exact owned invoice without creating another provider session' => static function (): void {
        $app = new class extends BillingRenewalApplication {
            public BillingService $injectedBilling;
            public function billing(): BillingService { return $this->injectedBilling; }
            public function auth(): AuthService
            {
                return new class($this) extends AuthService {
                    public function user(): ?array { return ['id'=>1,'customer_id'=>1,'roles'=>['customer']]; }
                    public function hasRole(string $role): bool { return $role === 'customer'; }
                    public function inCustomerSupport(): bool { return false; }
                };
            }
        };
        $requests = [];
        $providerPayment = 'unpaid';
        $stripe = new StripeService('synthetic-mode-key','whsec_pending_fixture',static function (string $method) use (&$requests, &$providerPayment): array {
            $requests[] = $method;
            $response = $method === 'POST'
                ? ['id'=>'cs_fixture_pending','object'=>'checkout.session','mode'=>'payment','status'=>'open',
                    'payment_status'=>'unpaid','amount_total'=>9000,'currency'=>'usd','metadata'=>['invoice_id'=>'1','customer_id'=>'1'],
                    'url'=>'https://checkout.stripe.com/synthetic']
                : ['id'=>'cs_fixture_pending','status'=>'complete','payment_status'=>$providerPayment,'amount_total'=>9000,
                    'currency'=>'usd','metadata'=>['invoice_id'=>'1','customer_id'=>'1'],'url'=>null];
            return ['status'=>200,'body'=>json_encode($response,JSON_THROW_ON_ERROR)];
        });
        $app->injectedBilling = new BillingService($app,$stripe);
        $pdo = $app->db()->pdo();
        $pdo->exec('CREATE TABLE invoice_stripe_checkout_attempts(invoice_id INTEGER PRIMARY KEY,customer_id INTEGER,
             attempt_key TEXT UNIQUE,fingerprint TEXT,started_epoch INTEGER,session_id TEXT UNIQUE)');

        $prior = $_SESSION ?? null;
        $_SESSION = ['_csrf_token'=>'pending-fixture-token'];
        try {
            // Missing and non-scalar form fields must not fall through to
            // the unquoted service API or pick up a query string override.
            $stale = static function (array $fields) use ($app): Response {
                return (new CustomerController($app))->startStripeCheckout(new Request(
                    'POST', '/billing/checkout', ['invoice_review' => '1:USD:9000'],
                    ['_csrf'=>'pending-fixture-token', 'invoice_id'=>'1'] + $fields, '', []
                ));
            };
            $review = '/dashboard?invoice_search=%231&checkout_invoice=1&payment=review#invoice-1';
            foreach ([[], ['invoice_review'=>['1:USD:9000']], ['invoice_review'=>'2:USD:9000'],
                ['invoice_review'=>'1:CAD:9000'], ['invoice_review'=>'1:USD:9001']] as $form) {
                $denied = $stale($form);
                test_assert_same(303, (new ReflectionProperty(Response::class, 'status'))->getValue($denied));
                test_assert_same($review, (new ReflectionProperty(Response::class, 'headers'))->getValue($denied)['Location']);
            }
            test_assert_same([], $requests);
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM invoice_stripe_checkout_attempts')->fetchColumn());
            test_assert_same(null, $pdo->query('SELECT stripe_checkout_exposure FROM invoices')->fetchColumn());

            test_assert_same('https://checkout.stripe.com/synthetic', $app->billing()->startStripeCheckoutForCustomer(1,1,1));
            $initial = $pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetch();
            $changed = $stale(['invoice_review'=>'1:USD:8999']);
            test_assert_same($review, (new ReflectionProperty(Response::class, 'headers'))->getValue($changed)['Location']);
            test_assert_same(['POST'], $requests);
            test_assert_same($initial, $pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetch());

            $reply = (new CustomerController($app))->startStripeCheckout(new Request(
                'POST','/billing/checkout',[],['_csrf'=>'pending-fixture-token','invoice_id'=>'1','invoice_review'=>'1:USD:9000'],'',[]
            ));
            test_assert_same(303,(new ReflectionProperty(Response::class,'status'))->getValue($reply));
            $headers = (new ReflectionProperty(Response::class,'headers'))->getValue($reply);
            test_assert_same('/dashboard?checkout_invoice=1&payment=pending#invoice-1',$headers['Location']);
            test_assert_same(['POST','GET'],$requests);
            test_assert_same('overdue',$pdo->query('SELECT status FROM invoices')->fetchColumn());
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
            test_assert_same($initial,$pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetch());
            // A provider may report paid while the signed webhook is still
            // outstanding. Keep the exact read-only return path in this case too.
            $providerPayment = 'paid';
            $paidAtProvider = (new CustomerController($app))->startStripeCheckout(new Request(
                'POST','/billing/checkout',[],['_csrf'=>'pending-fixture-token','invoice_id'=>'1','invoice_review'=>'1:USD:9000'],'',[]
            ));
            test_assert_same(303,(new ReflectionProperty(Response::class,'status'))->getValue($paidAtProvider));
            test_assert_same('/dashboard?checkout_invoice=1&payment=pending#invoice-1',
                (new ReflectionProperty(Response::class,'headers'))->getValue($paidAtProvider)['Location']);
            test_assert_same(['POST','GET','GET'],$requests);
            test_assert_same('overdue',$pdo->query('SELECT status FROM invoices')->fetchColumn());
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
            test_assert_same($initial,$pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetch());
            // A local database fault must not reveal SQL/schema details or start a second Checkout.
            $pdo->exec('DROP TABLE invoice_stripe_checkout_attempts');
            $failed = (new CustomerController($app))->startStripeCheckout(new Request(
                'POST','/billing/checkout',[],['_csrf'=>'pending-fixture-token','invoice_id'=>'1','invoice_review'=>'1:USD:9000'],'',[]
            ));
            test_assert_same(303,(new ReflectionProperty(Response::class,'status'))->getValue($failed));
            test_assert_same('/dashboard',(new ReflectionProperty(Response::class,'headers'))->getValue($failed)['Location']);
            test_assert_same([['type'=>'danger','message'=>'SiteCritter could not confirm this checkout. Check your invoice before trying again.']],consume_flashes());
            test_assert_same(['POST','GET','GET'],$requests);
        } finally {
            if ($prior === null) { unset($_SESSION); } else { $_SESSION = $prior; }
        }
    },
];
