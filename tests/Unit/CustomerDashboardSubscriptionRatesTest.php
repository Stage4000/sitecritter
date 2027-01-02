<?php

declare(strict_types=1);

function render_customer_subscription_rates(array $subscriptions): string
{
    $_SESSION = [];
    $services = $invoices = $notifications = [];
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function customer_subscription_rate_fixture(array $overrides = []): array
{
    return array_replace([
        'product_name' => 'Fixture <plan>', 'plan_name' => 'Fixture terms',
        'status' => 'active', 'service_status' => 'active',
        'current_period_ends_at' => '2026-12-15 00:00:00', 'next_invoice_at' => '2026-12-15 00:00:00',
        'current_amount' => '19.00', 'currency' => 'USD', 'billing_interval' => 'month', 'interval_count' => '1',
        'billing_model' => null, 'billing_unit_amount' => null, 'billing_quantity' => null,
    ], $overrides);
}

return [
    'Service invoice shortcuts and review guidance are owner-only, even with a paid filter' => static function (): void {
        $render = static function (bool $inCustomerSupport, bool $support_ordering_enabled): string {
            $_SESSION = [];
            $services = $notifications = [];
            $invoiceFilterInput = 'paid';
            $subscriptions = [
                customer_subscription_rate_fixture(['service_id'=>10, 'bound_last_invoice_id'=>40]),
                customer_subscription_rate_fixture(['service_id'=>11]),
            ];
            $terms = ['order_type'=>'renewal', 'due_at'=>'2026-12-15', 'total_amount'=>'19.00',
                'currency'=>'USD', 'paid_at'=>null, 'billed_service_id'=>10];
            $invoices = [
                ['id'=>42, 'status'=>'overdue', 'saved_payment'=>1] + $terms,
                ['id'=>41, 'status'=>'unpaid'] + $terms,
                ['id'=>40, 'status'=>'paid', 'paid_at'=>'2026-11-15'] + $terms,
            ];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $customer = $render(false, false);
        test_assert_true(str_contains($customer, '2 open invoices for service #10'));
        test_assert_true(!str_contains($customer, 'open invoices for service #11'));
        test_assert_true(str_contains($customer, 'Review invoice #40'));
        test_assert_true(str_contains($customer, '1 needs review.'));
        test_assert_true(!str_contains($customer, '2 invoices need payment'));
        foreach ([false, true] as $canOrder) {
            $assisted = $render(true, $canOrder);
            test_assert_true(!str_contains($assisted, 'open invoices for service #10'));
            test_assert_true(!str_contains($assisted, 'Review invoice #40'));
            test_assert_true(!str_contains($assisted, '1 needs review.'));
        }
    },
    'dashboard shows saved website and per-inbox subscription terms without a catalog or checkout' => static function (): void {
        $output = render_customer_subscription_rates([
            customer_subscription_rate_fixture(),
            customer_subscription_rate_fixture([
                'current_amount' => '12.51', 'billing_model' => 'email_per_inbox_month',
                'billing_unit_amount' => '4.17', 'billing_quantity' => '3', 'price_monthly' => '99.99',
            ]),
        ]);
        test_assert_true(str_contains($output, 'Saved billing rate: <strong>$19.00</strong> each month'));
        test_assert_true(str_contains($output, 'Saved billing rate: <strong>$12.51</strong> each month'));
        test_assert_true(str_contains($output, '(3 inboxes at $4.17 each)'));
        test_assert_true(!str_contains($output, '$99.99'));
        test_assert_true(!str_contains($output, 'action="/billing/checkout"'));
        test_assert_true(str_contains($output, 'Fixture &lt;plan&gt;'));
    },
    'Builder orders show their saved monthly rate only for an intact price snapshot' => static function (): void {
        $saved = customer_subscription_rate_fixture([
            'current_amount'=>'28.00', 'billing_unit_amount'=>'28.00', 'billing_quantity'=>1,
            'billing_model'=>'builder_month_from_ready', 'price_monthly'=>'75.00',
        ]);
        $output = render_customer_subscription_rates([$saved]);
        test_assert_true(str_contains($output, 'Saved billing rate: <strong>$28.00</strong> each month'));
        test_assert_true(!str_contains($output, '$75.00'));
        $bad = render_customer_subscription_rates([['billing_unit_amount'=>'1.00'] + $saved]);
        test_assert_true(!str_contains($bad, 'Saved billing rate'));
    },
    'dashboard describes annual terms and a singular inbox accurately' => static function (): void {
        $output = render_customer_subscription_rates([
            customer_subscription_rate_fixture(['current_amount' => '96.00', 'billing_interval' => 'year', 'interval_count' => 2]),
            customer_subscription_rate_fixture([
                'current_amount' => '4.17', 'billing_model' => 'email_per_inbox_month',
                'billing_unit_amount' => '4.17', 'billing_quantity' => 1,
            ]),
        ]);
        test_assert_true(str_contains($output, 'Saved billing rate: <strong>$96.00</strong> every 2 years'));
        test_assert_true(str_contains($output, '(1 inbox at $4.17 each)'));
    },
    'dashboard leaves unverified or inconsistent saved rates out without hiding subscriptions' => static function (): void {
        foreach ([
            ['currency' => 'CAD'], ['interval_count' => '1e1'], ['billing_interval' => 'daily'],
            ['current_amount' => null], ['current_amount' => '0.00'],
            ['billing_model' => 'email_per_inbox_month', 'billing_unit_amount' => '4.17', 'billing_quantity' => '3'],
        ] as $overrides) {
            $output = render_customer_subscription_rates([customer_subscription_rate_fixture($overrides)]);
            test_assert_true(!str_contains($output, 'Saved billing rate:'));
            test_assert_true(str_contains($output, 'Fixture terms'));
            test_assert_true(str_contains($output, 'Next invoice date on record:'));
            test_assert_true(str_contains($output, '2026-12-15 00:00 UTC'));
        }
    },
    'subscription links use verified invoice and service references, and do not imply a cancelled schedule' => static function (): void {
        $output = render_customer_subscription_rates([customer_subscription_rate_fixture([
            'service_id'=>10, 'service_name'=>'Owned <website>', 'last_invoice_id'=>999, 'bound_last_invoice_id'=>'122',
            'current_period_ends_at'=>'2026-12-12T18:00:00-08:00',
            'status'=>'cancelled', 'next_invoice_at'=>'2027-01-15 00:00:00',
        ])]);
        test_assert_true(str_contains($output, 'Owned &lt;website&gt;'));
        test_assert_true(str_contains($output, 'href="/services/10">Open billed service #10'));
        test_assert_true(str_contains($output, 'href="/dashboard?invoice_search=%23122#invoice-122">Review invoice #122'));
        test_assert_true(!str_contains($output, '#999'));
        test_assert_true(str_contains($output, '2026-12-13T02:00:00Z'));
        test_assert_true(str_contains($output, 'Not scheduled'));
        test_assert_true(!str_contains($output, '2027-01-15'));
        $missing = render_customer_subscription_rates([customer_subscription_rate_fixture([
            'service_id'=>'01', 'last_invoice_id'=>999, 'bound_last_invoice_id'=>null,
            'current_period_ends_at'=>'2026-02-30 01:01:01', 'service_status'=>'terminated',
        ])]);
        test_assert_true(!str_contains($missing, 'Open billed service'));
        test_assert_true(!str_contains($missing, 'Review invoice'));
        test_assert_true(str_contains($missing, 'Not recorded'));
        test_assert_true(str_contains($missing, 'Not scheduled'));
    },
    'customer subscriptions bind the exact invoice to both its owning customer and its billed service' => static function (): void {
        $app = new App\Application(['db'=>['dsn'=>'sqlite::memory:', 'user'=>null, 'pass'=>null, 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, customer_id INTEGER, service_id INTEGER, last_invoice_id INTEGER);
            CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, name TEXT, status TEXT, billing_status TEXT);
            CREATE TABLE plans (id INTEGER PRIMARY KEY, product_id INTEGER, name TEXT);
            CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE invoices (id INTEGER PRIMARY KEY, order_id INTEGER, customer_id INTEGER);
            CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER);
            CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, service_id INTEGER);
            INSERT INTO products VALUES (1,'Synthetic hosting');
            INSERT INTO plans VALUES (1,1,'Web and mail');
            INSERT INTO services VALUES (10,1,1,'First website','active','paid'),(11,1,1,'Second website','active','paid'),
                (12,2,1,'Foreign website','active','paid'),(13,1,1,'Inbox service','active','paid');
            INSERT INTO subscriptions VALUES (1,1,10,81),(2,1,11,81),(3,1,12,82),(4,1,13,83);
            INSERT INTO invoices VALUES (81,501,1),(82,502,2),(83,503,1);
            INSERT INTO orders VALUES (501,1),(502,2),(503,2);
            INSERT INTO order_items VALUES (1,501,10),(2,501,10),(3,502,12),(4,503,13)");
        $billing = new App\Services\BillingService($app);
        $rows = $billing->listSubscriptionsForCustomer(1);
        test_assert_same([13,11,10], array_map('intval', array_column($rows, 'service_id')));
        test_assert_same(null, $rows[0]['bound_last_invoice_id']);
        test_assert_same(null, $rows[1]['bound_last_invoice_id']);
        test_assert_same(81, (int) $rows[2]['bound_last_invoice_id']);
        test_assert_same([], $billing->listSubscriptionsForCustomer(2));
        $pdo->exec('UPDATE subscriptions SET last_invoice_id=82 WHERE id=4');
        $rows = $billing->listSubscriptionsForCustomer(1);
        test_assert_same(null, $rows[0]['bound_last_invoice_id']);
    },
];
