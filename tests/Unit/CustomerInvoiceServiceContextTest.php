<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BillingService;
use App\Services\NotificationService;
use Tests\Support\DashboardServicesFixture;

require_once dirname(__DIR__) . '/Support/DashboardServicesFixture.php';

return [
    'dashboard links an invoice only to the unambiguous billed service owned by the customer' => static function (): void {
        $session = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $app = new class(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
                'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]) extends Application {
                public array $data = [];
                public bool $supportMode = false;

                public function auth(): AuthService
                {
                    return new class($this->supportMode) extends AuthService {
                        public function __construct(private readonly bool $supportMode) {}
                        public function refreshUser(): ?array { return $this->user(); }
                        public function user(): ?array { return ['id' => 7, 'customer_id' => 1, 'roles' => ['customer']]; }
                        public function hasRole(string $role): bool { return $role === 'customer'; }
                        public function inCustomerSupport(): bool { return $this->supportMode; }
                    };
                }

                public function billing(): BillingService
                {
                    return new class extends BillingService {
                        public function __construct() {}
                        public function listSubscriptionsForCustomer(int $customerId): array { return []; }
                        public function stripeCheckoutEnabled(): bool { return true; }
                    };
                }

                public function notifications(): NotificationService
                {
                    return new class extends NotificationService {
                        public function __construct() {}
                        public function recentForCustomer(int $customerId, int $limit = 10): array { return []; }
                    };
                }

                public function render(string $template, array $data = [], int $status = 200): Response
                {
                    test_assert_same('customer/dashboard', $template);
                    $this->data = $data;
                    return new Response('', $status);
                }
            };
            DashboardServicesFixture::schema($app->db()->pdo());
            $app->db()->pdo()->exec(<<<'SQL'
                CREATE TABLE invoices (id INTEGER PRIMARY KEY, customer_id INTEGER, order_id INTEGER, status TEXT,
                    total_amount TEXT DEFAULT '19.00', currency TEXT DEFAULT 'USD',
                    due_at TEXT DEFAULT '2026-12-02', paid_at TEXT);
                CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, order_type TEXT,
                    status TEXT, paid_at TEXT, total_amount TEXT, currency TEXT);
                CREATE TABLE invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, description TEXT, amount TEXT);
                CREATE TABLE order_items (order_id INTEGER, service_id INTEGER, quantity INTEGER DEFAULT 1,
                    unit_amount TEXT, total_amount TEXT);
                CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER,
                    billing_model TEXT, billing_interval TEXT, interval_count INTEGER, currency TEXT,
                    current_amount TEXT, billing_unit_amount TEXT, billing_quantity INTEGER);
                CREATE TABLE payments (invoice_id INTEGER, amount TEXT, gateway TEXT, paid_at TEXT);
                CREATE TABLE raw_hosting_invoice_coverage (invoice_id INTEGER PRIMARY KEY, subscription_id INTEGER, period_kind TEXT,
                    starts_at_utc TEXT, ends_at_utc TEXT, amount_cents INTEGER, currency TEXT);
                INSERT INTO products VALUES (1,'Hosting');
                INSERT INTO plans (id, product_id, name, builder_enabled) VALUES (1,1,'Standard',0);
                INSERT INTO services (id,customer_id,plan_id,name,service_type) VALUES
                    (10,1,1,'Studio <North>','website_hosting'), (11,1,1,'Workshop mail','email_service'),
                    (20,2,1,'Different account','website_hosting');
                INSERT INTO orders (id,customer_id,order_type) VALUES (101,1,'initial'), (102,1,'renewal'), (103,1,'renewal'),
                    (104,1,'initial'), (105,1,'initial'), (106,2,'initial'), (107,1,'initial');
                INSERT INTO order_items (order_id,service_id) VALUES (101,10), (102,11), (102,11), (103,10), (103,11),
                    (104,20), (105,10), (105,NULL), (106,20);
                INSERT INTO invoices (id,customer_id,order_id,status) VALUES (201,1,101,'unpaid'), (202,1,102,'paid'),
                    (203,1,103,'unpaid'), (204,1,104,'unpaid'), (205,1,105,'waived'),
                    (206,1,106,'paid'), (207,1,107,'unpaid'), (208,2,106,'paid');
                UPDATE invoices SET paid_at='2026-12-01 18:10:05', total_amount='82.19', currency='CAD' WHERE id=202;
                INSERT INTO invoice_items VALUES
                    (1,202,'Saved inbox charge' || char(13) || char(10) || 'two inboxes','93.00'),
                    (2,202,'Saved adjustment','-10.81'),
                    (3,205,'Waived private line','19.00'), (4,208,'Other customer line','19.00');
                SQL);
            // Without email, an active site triggers the optional plan lookup. This
            // invoice fixture intentionally has no product description or prices.
            $pdo = $app->db()->pdo();
            $pdo->beginTransaction();
            try {
                $pdo->exec('DELETE FROM services WHERE id = 11');
                (new CustomerController($app))->dashboard(new Request('GET', '/dashboard', [], [], '', []));
                test_assert_same(false, $app->data['can_browse_business_email']);
                test_assert_same([10], array_column($app->data['services'], 'id'));
                test_assert_same([207, 205, 204, 203, 202, 201], array_column($app->data['invoices'], 'id'));
            } finally {
                $pdo->rollBack();
            }
            (new CustomerController($app))->dashboard(new Request('GET', '/dashboard', [], [], '', []));
            $invoices = array_column($app->data['invoices'], null, 'id');
            test_assert_same([207, 205, 204, 203, 202, 201], array_keys($invoices));
            test_assert_same('Studio <North>', $invoices[201]['billed_service_name']);
            test_assert_same(10, (int) $invoices[201]['billed_service_id']);
            test_assert_same('active', $invoices[201]['billed_service_status']);
            $store = $app->db()->pdo();
            foreach (["paid_at='2026-12-02'", "status='paid'"] as $marker) {
                $store->exec("UPDATE orders SET $marker WHERE id=101");
                (new CustomerController($app))->dashboard(new Request('GET', '/dashboard', [], [], '', []));
                $review = array_column($app->data['invoices'], null, 'id');
                test_assert_same(1, (int) $review[201]['saved_payment']);
                test_assert_same(0, (int) $review[203]['saved_payment']);
                $store->exec("UPDATE orders SET status=NULL,paid_at=NULL WHERE id=101");
            }
            (new CustomerController($app))->dashboard(new Request('GET', '/dashboard', [], [], '', []));
            test_assert_same('Workshop mail', $invoices[202]['billed_service_name']);
            test_assert_same(11, (int) $invoices[202]['billed_service_id']);
            foreach ([203, 204, 205, 207] as $ambiguous) {
                test_assert_same(null, $invoices[$ambiguous]['billed_service_id']);
                test_assert_same(null, $invoices[$ambiguous]['billed_service_name']);
                test_assert_same(null, $invoices[$ambiguous]['billed_service_status']);
            }

            $render = static function (array $data): string {
                extract($data, EXTR_SKIP);
                ob_start();
                try { require dirname(__DIR__, 2) . '/views/customer/dashboard.php'; return (string) ob_get_contents(); }
                finally { ob_end_clean(); }
            };
            $pdo->beginTransaction();
            try {
                $pdo->exec("UPDATE orders SET currency='USD' WHERE id=101;
                    UPDATE order_items SET unit_amount='19.00',total_amount='19.00' WHERE order_id=101;
                    INSERT INTO subscriptions VALUES
                        (70,10,1,'builder_month_from_ready','month',1,'USD','24.00','24.00',1),
                        (71,20,2,'builder_month_from_ready','month',1,'USD','99.00','99.00',1)");
                (new CustomerController($app))->dashboard(new Request('GET', '/dashboard', [], [], '', []));
                $held = $render($app->data);
                test_assert_same(1, substr_count($held, 'Payment paused'));
                test_assert_true(!str_contains($held, 'name="invoice_id" value="201"'));
                test_assert_true(str_contains($held, 'href="/billing/invoices/201#invoice-help-heading"'));
                test_assert_true(!str_contains($held, '99.00'));
                $staff = $render(array_replace($app->data, ['inCustomerSupport'=>true, 'support_ordering_enabled'=>true]));
                test_assert_true(str_contains($staff, 'Payment paused'));
                test_assert_true(!str_contains($staff, '/billing/invoices/201'));
                test_assert_true(!str_contains($staff, 'name="invoice_id" value="201"'));
                $pdo->exec("UPDATE order_items SET unit_amount='24.00',total_amount='24.00' WHERE order_id=101");
                (new CustomerController($app))->dashboard(new Request('GET', '/dashboard', [], [], '', []));
                $credit = array_column($app->data['invoices'], null, 'id');
                test_assert_same('24.00', $credit[201]['verified_monthly_amount']);
                test_assert_same('19.00', $credit[201]['total_amount']);
                test_assert_true(!isset($credit[204]['verified_monthly_amount']));
            } finally {
                $pdo->rollBack();
            }
            (new CustomerController($app))->dashboard(new Request('GET', '/dashboard', [], [], '', []));
            $output = $render($app->data);
            test_assert_true(str_contains($output, 'Service: <a href="/services/10">Studio &lt;North&gt;</a>'));
            test_assert_true(str_contains($output, 'Service: <a href="/services/11">Workshop mail</a>'));
            test_assert_true(!str_contains($output, 'Different account'));
            test_assert_same(4, substr_count($output, 'action="/billing/checkout"'));
            $support = $render(array_replace($app->data, ['inCustomerSupport' => true, 'support_ordering_enabled' => true]));
            test_assert_true(!str_contains($support, 'Service: <a'));
            test_assert_true(!str_contains($support, '/summary'));
            test_assert_same(2, substr_count($output, '/summary"'));
            test_assert_true(str_contains($output, '/billing/invoices/202/summary'));
            test_assert_true(str_contains($output, '/billing/invoices/205/summary'));

            $app->router()->get('/billing/invoices/{id}/summary', [CustomerController::class, 'downloadInvoiceSummary']);
            $summary = static fn (string $id): Response => $app->router()->dispatch(
                new Request('GET', '/billing/invoices/' . $id . '/summary', ['customer_id' => '2'], [], '', []), $app
            );
            $part = static fn (Response $response, string $key): mixed =>
                (new ReflectionProperty(Response::class, $key))->getValue($response);
            $paid = $summary('202');
            test_assert_same(200, $part($paid, 'status'));
            test_assert_same('attachment; filename="sitecritter-invoice-202.txt"', $part($paid, 'headers')['Content-Disposition']);
            test_assert_same('private, no-store, max-age=0', $part($paid, 'headers')['Cache-Control']);
            test_assert_same('text/plain; charset=utf-8', $part($paid, 'headers')['Content-Type']);
            test_assert_true(str_contains($part($paid, 'body'), "Status: Paid\nInvoice total: 82.19 CAD"));
            test_assert_true(str_contains($part($paid, 'body'), 'Paid: 2026-12-01 18:10:05'));
            test_assert_true(str_contains($part($paid, 'body'), "Recorded invoice lines:\n- Saved inbox charge two inboxes: 93.00 CAD\n- Saved adjustment: -10.81 CAD\n"));
            test_assert_true(!str_contains($part($paid, 'body'), 'Other customer line'));
            $app->db()->pdo()->exec("UPDATE invoice_items SET amount='-10.80' WHERE id=2");
            $mismatch = $summary('202');
            test_assert_same(200, $part($mismatch, 'status'));
            test_assert_true(!str_contains($part($mismatch, 'body'), 'Recorded invoice lines:'));
            $app->db()->pdo()->exec("UPDATE invoice_items SET amount='-10.81' WHERE id=2");
            $waived = $part($summary('205'), 'body');
            test_assert_true(str_contains($waived, 'Status: Payment waived'));
            test_assert_true(str_contains($waived, 'No payment was collected'));
            test_assert_true(!str_contains($waived, 'Paid:') && !str_contains($waived, 'Waived private line'));
            foreach (['201', '206', '208', '999', '202e0'] as $unavailable) {
                test_assert_same(404, $part($summary($unavailable), 'status'));
            }
            $link = $render(array_replace($app->data, ['invoiceFilterInput'=>'paid', 'invoiceServiceInput'=>'11',
                'invoiceDueThroughInput'=>'2026-12-03', 'invoiceSearchInput'=>'Workshop']));
            test_assert_true(str_contains($link, 'download_invoices=1&amp;invoice_status=paid&amp;invoice_search=Workshop&amp;invoice_due_through=2026-12-03&amp;invoice_service=11'));
            test_assert_true(!str_contains($support, 'Download matching invoices'));
            $app->router()->get('/dashboard', [CustomerController::class, 'dashboard']);
            $export = static fn (array $filters): Response => $app->router()->dispatch(
                new Request('GET', '/dashboard', ['download_invoices'=>'1'] + $filters, [], '', []), $app
            );
            $register = $export(['invoice_status'=>'paid','invoice_service'=>'11','invoice_due_through'=>'2026-12-03',
                'invoice_search'=>'Workshop','customer_id'=>'2']);
            test_assert_same(200, $part($register, 'status'));
            $headers = $part($register, 'headers');
            test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
            test_assert_same('attachment; filename="sitecritter-invoices.csv"', $headers['Content-Disposition']);
            test_assert_same('text/csv; charset=utf-8', $headers['Content-Type']);
            test_assert_same("Invoice,Service,\"Charge type\",Status,Total,Currency,Due,Paid\r\n202,\"Workshop mail\",renewal,paid,82.19,CAD,2026-12-02,\"2026-12-01 18:10:05\"\r\n",
                $part($register, 'body'));
            $full = $part($export(['customer_id'=>'2']), 'body');
            test_assert_true(!str_contains($full, '208,') && !str_contains($full, '206,') && !str_contains($full, 'Different account'));
            test_assert_same(422, $part($export(['invoice_service'=>['11']]), 'status'));
            $app->db()->pdo()->exec("UPDATE services SET name='=2+2' WHERE id=11");
            test_assert_true(str_contains($part($export(['invoice_service'=>'11']), 'body'), "202,'=2+2,"));
            $app->db()->pdo()->exec(<<<'SQL'
                INSERT INTO subscriptions (id,service_id,customer_id) VALUES (70,10,1),(71,20,2);
                INSERT INTO orders (id,customer_id,order_type) VALUES (109,1,'initial'),(110,1,'renewal'),(111,1,'renewal'),(112,1,'renewal'),(113,1,'renewal'),(114,1,'initial');
                INSERT INTO order_items (order_id,service_id,quantity,unit_amount,total_amount) VALUES
                    (109,10,1,'19.00','19.00'),(110,10,1,'9.50','9.50'),(111,10,1,'19.00','19.00'),
                    (112,10,1,'19.00','19.00'),(113,10,1,'10.00','10.00'),(113,11,1,'9.00','9.00'),
                    (114,10,1,'19.00','19.00');
                UPDATE orders SET status='paid',paid_at='2026-12-01 00:00:00',currency='USD',
                    total_amount=CASE WHEN id=110 THEN '9.50' ELSE '19.00' END
                    WHERE id BETWEEN 109 AND 114;
                INSERT INTO invoices (id,customer_id,order_id,status,paid_at,total_amount,currency) VALUES
                    (209,1,109,'paid','2026-12-01 00:00:00','19.00','USD'),
                    (210,1,110,'paid','2026-12-01 00:00:00','9.50','USD'),
                    (211,1,111,'paid','2026-12-01 00:00:00','19.00','USD'),
                    (212,1,112,'paid','2026-12-01 00:00:00','19.00','USD'),
                    (213,1,113,'paid','2026-12-01 00:00:00','19.00','USD'),
                    (214,1,114,'paid','2026-12-01 00:00:00','19.00','USD');
                INSERT INTO payments VALUES
                    (209,'19.00','stripe','2026-12-01'), (210,'9.50','stripe','2026-12-01'),
                    (211,'19.00','stripe','2026-12-01'), (212,'19.00','stripe','2026-12-01'),
                    (213,'19.00','stripe','2026-12-01');
                INSERT INTO raw_hosting_invoice_coverage VALUES
                    (209,70,'first','2026-12-05 05:00:00.123456','2027-01-05 05:00:00.000000',1900,'USD'),
                    (210,70,'bridge','2027-01-05 05:00:00','2027-02-01 00:00:00',950,'USD'),
                    (211,70,'monthly','2027-02-01 00:00:00','2027-03-01 00:00:00',1900,'USD'),
                    (212,71,'monthly','2027-03-01 00:00:00','2027-04-01 00:00:00',1900,'USD'),
                    (213,70,'monthly','2027-03-01 00:00:00','2027-04-01 00:00:00',1900,'USD');
                SQL);
            $initial = $part($summary('209'), 'body');
            test_assert_true(str_contains($initial, "Recorded hosting period: First prepaid period
Coverage starts: 2026-12-05 05:00:00.123456 UTC
Coverage ends (exclusive): 2027-01-05 05:00:00 UTC"));
            test_assert_true(str_contains($part($summary('210'), 'body'), 'Recorded hosting period: Prorated period'));
            test_assert_true(str_contains($part($summary('211'), 'body'), 'Recorded hosting period: Monthly period'));
            foreach (['202', '205', '212', '213', '214'] as $withoutCoverage) {
                test_assert_true(!str_contains($part($summary($withoutCoverage), 'body'), 'Recorded hosting period:'));
            }
            $app->db()->pdo()->exec("UPDATE raw_hosting_invoice_coverage SET amount_cents=949 WHERE invoice_id=210;
                UPDATE raw_hosting_invoice_coverage SET starts_at_utc='2027-02-29 00:00:00' WHERE invoice_id=211");
            foreach (['210', '211'] as $bad) {
                test_assert_true(!str_contains($part($summary($bad), 'body'), 'Recorded hosting period:'));
            }
            $app->db()->pdo()->exec("UPDATE payments SET gateway='manual' WHERE invoice_id=209");
            $unconfirmed = $summary('209');
            test_assert_same(200, $part($unconfirmed, 'status'));
            test_assert_true(str_contains($part($unconfirmed, 'body'), 'Invoice #209'));
            test_assert_true(!str_contains($part($unconfirmed, 'body'), 'Recorded hosting period:'));
            $app->supportMode = true;
            test_assert_same(403, $part($summary('209'), 'status'));
            test_assert_same(403, $part($summary('202'), 'status'));
            test_assert_same(403, $part($export([]), 'status'));
        } finally {
            $_SESSION = $session;
        }
    },
];
