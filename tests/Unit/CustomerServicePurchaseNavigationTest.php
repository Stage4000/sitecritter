<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BillingService;

return [
    'purchase controls appear for customers and direct admin switches, not read-only previews' => static function (): void {
        $render = static function (bool $inCustomerSupport, bool $support_ordering_enabled = false): string {
            $services = $subscriptions = $notifications = [];
            $invoices = [
                ['id' => 318, 'order_type' => 'initial', 'status' => 'unpaid', 'total_amount' => '12.55', 'due_at' => '2026-12-05'],
            ];
            $stripe_checkout_enabled = false;
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            return (string) ob_get_clean();
        };
        $catalogActions = static function (string $html): array {
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new DOMXPath($dom);
            $labels = [];
            foreach ($xpath->query('//a[@href="/catalog"]') as $link) {
                $labels[] = trim((string) preg_replace('/\\s+/u', ' ', $link->textContent));
            }
            return $labels;
        };
        $html = $render(false);
        test_assert_same(['Add a service'], $catalogActions($html), 'An empty customer workspace retains one actionable catalog CTA.');
        test_assert_true(str_contains($html, 'id="invoice-318" tabindex="-1"'));
        test_assert_true(!str_contains($html, '/billing/checkout'));
        $support = $render(true);
        test_assert_same([], $catalogActions($support), 'Read-only previews must not offer a purchase action.');
        test_assert_true(!str_contains($support, 'id="invoice-318"'));
        $direct = $render(true, true);
        test_assert_same(['Add a service'], $catalogActions($direct), 'A direct-admin empty workspace retains its catalog purchase action.');
        test_assert_true(str_contains($direct, 'id="invoice-318"'));
        test_assert_true(!str_contains($direct, 'id="subscriptions"'));
        test_assert_true(!str_contains($direct, '/billing/checkout'));
    },
    'successful order creation redirects to the exact new invoice without making a payment' => static function (): void {
        $auth = new class extends AuthService {
            public function __construct() {}
            public function user(): ?array { return ['id' => 17, 'customer_id' => 101, 'roles' => ['customer']]; }
        };
        $app = new class($auth) extends Application {
            /** @var array<int|null> */
            public array $submitted = [];
            public bool $reject = false;
            public function __construct(private readonly AuthService $identity) { parent::__construct([]); }
            public function auth(): AuthService { return $this->identity; }
            public function billing(): BillingService {
                return new class($this) extends BillingService {
                    /** @var mixed */
                    private $fixture;
                    public function __construct(Application $fixture) { $this->fixture = $fixture; }
                    public function createOrderFromPlan(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId = null): int {
                        $this->fixture->submitted = [$customerId, $planId, $actorUserId, $parentServiceId];
                        if ($this->fixture->reject) { throw new RuntimeException('Synthetic order was refused.'); }
                        return 318;
                    }
                };
            }
            public function redirect(string $url, int $status = 302): Response { return new Response('', $status, ['Location' => $url]); }
        };
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = ['_csrf_token' => 'purchase-fixture'];
            $controller = new CustomerController($app);
            $payload = ['plan_id' => '8', 'parent_service_id' => '42'];
            $run = static fn (array $body): Response => $controller->createOrder(new Request('POST', '/orders', [], $body, '', []));
            $header = static fn (Response $r): mixed => (new ReflectionProperty(Response::class, 'headers'))->getValue($r)['Location'];
            test_assert_same('/catalog', $header($run($payload)));
            test_assert_same([], $app->submitted);
            $response = $run($payload + ['_csrf' => 'purchase-fixture']);
            test_assert_same('/dashboard?invoice_search=%23318#invoice-318', $header($response));
            test_assert_same(303, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
            test_assert_same([101, 8, 17, 42], $app->submitted);
            $app->reject = true;
            test_assert_same('/catalog', $header($run($payload + ['_csrf' => 'purchase-fixture'])));
        } finally {
            $_SESSION = $prior;
        }
    },
];
