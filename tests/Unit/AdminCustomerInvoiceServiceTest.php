<?php

declare(strict_types=1);

use App\Application;

return [
    'staff invoice links require one matching service from the same customer and escape its saved name' => static function (): void {
        $app = new class(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]) extends Application {
            public function auth(): \App\Services\AuthService
            {
                return new class extends \App\Services\AuthService {
                    public function __construct() {}
                    public function user(): ?array { return ['id'=>2,'roles'=>['admin']]; }
                    public function refreshUser(): ?array { return $this->user(); }
                    public function hasRole(string $role): bool { return $role === 'admin'; }
                };
            }
            public function render(string $template, array $data = [], int $status = 200): \App\Http\Response
            {
                return new \App\Http\Response((new \App\View\View(dirname(__DIR__, 2) . "/views", $this))->renderStandalone($template, $data), $status);
            }
        };
        $app->db()->pdo()->exec(<<<'SQL'
            CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,billing_email TEXT,status TEXT);
            CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,plan_id INTEGER,name TEXT,status TEXT,billing_status TEXT);
            CREATE TABLE plans(id INTEGER PRIMARY KEY,product_id INTEGER,name TEXT);
            CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE invoices(id INTEGER PRIMARY KEY,customer_id INTEGER,order_id INTEGER,status TEXT,total_amount TEXT,due_at TEXT,paid_at TEXT);
            CREATE TABLE orders(id INTEGER PRIMARY KEY,customer_id INTEGER,order_type TEXT);
            CREATE TABLE order_items(order_id INTEGER,service_id INTEGER);
            CREATE TABLE subscriptions(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_name TEXT,status TEXT,is_primary INTEGER,
                dns_target TEXT,registrar_provider TEXT,registrar_status TEXT,expires_at TEXT);
            INSERT INTO customers VALUES (1,'Studio','hello@example.invalid','active'), (2,'Other','other@example.invalid','active');
            INSERT INTO products VALUES (1,'Hosting');
            INSERT INTO plans VALUES (1,1,'Private pilot');
            INSERT INTO services VALUES (10,1,1,'Studio <North>','active','paid'), (11,1,1,'Studio mail','active','paid'),
                (20,2,1,'Do not disclose','active','paid');
            ALTER TABLE services ADD COLUMN service_type TEXT DEFAULT 'website_hosting';
            ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
            INSERT INTO subscriptions VALUES (301,20,1);
            INSERT INTO orders VALUES (101,1,'initial'),(102,1,'renewal'),(103,1,'initial'),(104,1,'initial'),
                (105,1,'initial'),(106,2,'initial'),(107,1,'initial');
            INSERT INTO order_items VALUES (101,10),(102,11),(102,11),(103,10),(103,11),(104,20),(105,10),(105,NULL),(106,20);
            INSERT INTO invoices VALUES
                (201,1,101,'unpaid','19.00','2026-12-13',NULL),(202,1,102,'paid','12.51','2026-12-13','2026-12-06'),
                (203,1,103,'unpaid','31.51','2026-12-13',NULL),(204,1,104,'unpaid','19.00','2026-12-13',NULL),
                (205,1,105,'unpaid','20.00','2026-12-13',NULL),(206,1,106,'unpaid','19.00','2026-12-13',NULL),
                (207,1,107,'unpaid','19.00','2026-12-13',NULL),(208,2,106,'paid','19.00','2026-12-13','2026-12-06');
            SQL);
        $app->db()->pdo()->exec("ALTER TABLE invoices ADD COLUMN currency TEXT;
            UPDATE invoices SET currency='USD' WHERE id=201; UPDATE invoices SET currency='CAD' WHERE id=202");
        $customer = $app->services()->customerDetail(1);
        test_assert_true(is_array($customer));
        test_assert_same(null, $customer['subscriptions'][0]['bound_service_id']);
        test_assert_same(null, $customer['subscriptions'][0]['service_name']);
        test_assert_same(null, $customer['subscriptions'][0]['plan_name']);
        $invoices = array_column($customer['invoices'], null, 'id');
        test_assert_same([207,205,204,203,202,201], array_keys($invoices));
        test_assert_same(10,(int)$invoices[201]['billed_service_id']);
        test_assert_same(11,(int)$invoices[202]['billed_service_id']);
        foreach ([203,204,205,207] as $id) {
            test_assert_same(null,$invoices[$id]['billed_service_id']);
            test_assert_same(null,$invoices[$id]['billed_service_name']);
        }
        $filtered = $app->services()->customerDetailForInvoiceService(1, 10);
        test_assert_same([201], array_column($filtered['invoices'], 'id'));
        test_assert_same([202], array_column($app->services()->customerDetailForInvoiceService(1, 11)['invoices'], 'id'));
        test_assert_same([], $app->services()->customerDetailForInvoiceService(1, 20)['invoices']);
        test_assert_same([], $app->services()->customerDetailForInvoiceService(2, 10)['invoices']);
        $prior = $_SESSION ?? [];
        $_SESSION = [];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/admin/customer-detail.php';
            $html=(string)ob_get_contents();
        } finally {
            ob_end_clean();
            $_SESSION=$prior;
        }
        test_assert_true(str_contains($html,'href="/admin/services/10">Studio &lt;North&gt;</a>'));
        test_assert_true(str_contains($html,'href="/admin/services/11">Studio mail</a>'));
        test_assert_true(str_contains($html,'href="/admin/customers/1?invoice_service=10#customer-invoices"'));
        test_assert_true(str_contains($html,'href="/admin/customers/1?invoice_service=11#customer-invoices"'));
        test_assert_true(!str_contains($html,'invoice_service=20'));
        test_assert_same(4,substr_count($html,'No single service on record'));
        test_assert_true(str_contains($html,'<td>12.51 CAD</td>'));
        test_assert_true(str_contains($html,'<td>19.00 USD</td>'));
        test_assert_true(!str_contains($html,'$12.51'));

        foreach (['Do not disclose','href="/admin/services/20"','#206','#208'] as $foreign) {
            test_assert_true(!str_contains($html,$foreign),$foreign);
        }
        $customer = $filtered;
        $invoiceServiceRecord = ['id'=>10,'name'=>'Studio <North>'];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/admin/customer-detail.php';
            $html=(string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html,'Service match unavailable'));
        test_assert_true(!str_contains($html,'Do not disclose'));
        test_assert_true(!str_contains($html,'invoice_service=20'));
        test_assert_true(str_contains($html,'id="customer-invoices" tabindex="-1"'));
        test_assert_true(str_contains($html,'Studio &lt;North&gt; (service #10)'));
        test_assert_true(str_contains($html,'href="/admin/customers/1#customer-invoices"'));
        test_assert_true(str_contains($html,'href="#customer-invoices" aria-current="true"'));
        test_assert_true(str_contains($html,'href="/admin/customers/1?invoice_service=11#customer-invoices"'));
        test_assert_true(str_contains($html,'#201') && !str_contains($html,'#202') && !str_contains($html,'#203'));
        $controller = new \App\Controllers\AdminController($app);
        $send = static fn (array $query): \App\Http\Response => $controller->customerDetail(
            new \App\Http\Request('GET','/admin/customers/1',$query,[],'',[],[],['id'=>'1'])
        );
        $responseField = static fn (\App\Http\Response $response,string $field): mixed => (new ReflectionProperty($response,$field))->getValue($response);
        // Later invoices are tied to another service. Their review count
        // must not hide the exact old invoice in this filtered staff view.
        $pdo = $app->db()->pdo();
        $pdo->exec("ALTER TABLE invoices ADD COLUMN stripe_checkout_exposure INTEGER NOT NULL DEFAULT 0;
            UPDATE invoices SET stripe_checkout_exposure=1 WHERE id=201;
            CREATE TABLE invoice_stripe_checkout_attempts(invoice_id INTEGER PRIMARY KEY,
                customer_id INTEGER, started_epoch INTEGER, session_id TEXT);");
        $insert = $pdo->prepare("INSERT INTO invoices VALUES(?,1,102,'unpaid','1.00','2026-12-13',NULL,'USD',1)");
        for ($id=1000; $id<1300; ++$id) { $insert->execute([$id]); }
        $before=(int)$app->db()->pdo()->query('SELECT total_changes()')->fetchColumn();
        $valid=$send(['invoice_service'=>'10']);
        test_assert_same(200,$responseField($valid,'status'));
        test_assert_true(str_contains($responseField($valid,'body'),'Studio &lt;North&gt; (service #10)'));
        test_assert_true(str_contains($responseField($valid,'body'),'#201') && !str_contains($responseField($valid,'body'),'#203'));
        test_assert_true(str_contains($responseField($valid,'body'),'Checkout needs review.'));
        test_assert_true(str_contains($responseField($valid,'body'),'href="#invoice-201"'));
        test_assert_true(!str_contains($responseField($valid,'body'),'href="#invoice-1000"'));
        $wrong=$send(['invoice_service'=>'20']);
        test_assert_same(404,$responseField($wrong,'status'));
        test_assert_same('Service invoices unavailable.',$responseField($wrong,'body'));
        test_assert_same('private, no-store',$responseField($wrong,'headers')['Cache-Control']);
        test_assert_same(422,$responseField($send(['invoice_service'=>['10']]),'status'));
        test_assert_same($before,(int)$app->db()->pdo()->query('SELECT total_changes()')->fetchColumn());
    },
    'staff can distinguish matching plans and step through visible checkout reviews in invoice order' => static function (): void {
        $hosting = ['product_name' => 'Hosting', 'plan_name' => 'Studio', 'status' => 'active', 'billing_status' => 'paid'];
        $renewal = ['order_type' => 'renewal', 'status' => 'unpaid', 'currency' => 'USD', 'total_amount' => '12.00', 'due_at' => null];
        $customer = [
            'id' => 77, 'name' => 'Same plan', 'billing_email' => 'staff@example.invalid',
            'services' => [['id' => 11, 'name' => '<North>'] + $hosting, ['id' => 12, 'name' => 'South'] + $hosting],
            'invoices' => [['id' => 53] + $renewal, ['id' => 32] + $renewal, ['id' => 21] + $renewal],
            'subscriptions' => [], 'domains' => [],
        ];
        $checkoutReview = [21 => true, 53 => true, 88 => true];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/admin/customer-detail.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new DOMXPath($doc);
        test_assert_same('<North>', $xpath->evaluate('string(//*[@id="customer-services"]//li[1]//h3)'));
        test_assert_same('South', $xpath->evaluate('string(//*[@id="customer-services"]//li[2]//h3)'));
        test_assert_same('#invoice-53', $xpath->evaluate('string(//aside//a/@href)'));
        test_assert_same('#invoice-21', $xpath->evaluate('string(//*[@id="invoice-53"]//a/@href)'));
        test_assert_same(2.0, $xpath->evaluate('count(//a[starts-with(@href, "#invoice-")])'));
        test_assert_same(2.0, $xpath->evaluate('count(//tr[@tabindex="-1" and contains(., "Checkout needs review.")])'));
        test_assert_same(0.0, $xpath->evaluate('count(//*[@id="customer-invoices"]//form)'));
        test_assert_true(!str_contains($html, '#invoice-88'));
    },
];
