<?php

declare(strict_types=1);

return [
    'checkout returns use the saved invoice state and only show beside the matching invoice' => static function (): void {
        $_SESSION = [];
        $services = $subscriptions = $notifications = [];
        $stripe_checkout_enabled = true;
        $defaults = ['order_type' => 'renewal', 'due_at' => '2026-12-10', 'currency' => 'USD', 'total_amount' => '19.00', 'paid_at' => null];
        $invoices = [
            ['id' => 61, 'status' => 'overdue'] + $defaults,
            ['id' => 62, 'status' => 'paid', 'paid_at' => '2026-12-05'] + $defaults,
            ['id' => 63, 'status' => 'waived'] + $defaults,
        ];

        $cases = [
            [['checkout_invoice' => '61', 'payment' => 'review'], 61, 'Review the updated invoice total before paying.'],
            [['checkout_invoice' => '61', 'payment' => 'success'], 61, 'Payment has not been confirmed yet.'],
            [['checkout_invoice' => '61', 'payment' => 'cancelled'], 61, 'You left Stripe checkout.'],
            [['checkout_invoice' => '62', 'payment' => 'success'], 62, 'Payment confirmed.'],
            [['checkout_invoice' => '62', 'payment' => 'cancelled'], 62, 'Payment confirmed.'],
            [['checkout_invoice' => '63', 'payment' => 'success'], null, ''],
            [['checkout_invoice' => '999', 'payment' => 'success'], null, ''],
            [['checkout_invoice' => '61', 'payment' => ['success']], null, ''],
            [['checkout_invoice' => ['61'], 'payment' => 'success'], null, ''],
            [['payment' => 'success'], null, ''],
        ];
        foreach ($cases as [$checkoutReturn, $expectedId, $message]) {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                $output = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $output);
            $xpath = new DOMXPath($dom);
            $notices = $xpath->query('//div[starts-with(@id,"invoice-")]/p[@role="status"]');
            test_assert_same($expectedId === null ? 0 : 1, $notices->length);
            if ($expectedId !== null) {
                $notice = $notices->item(0);
                test_assert_same('invoice-' . $expectedId, $notice->parentNode->getAttribute('id'));
                test_assert_true(str_starts_with($notice->textContent, $message));
            }
        }
    },
    'checkout describes service setup only for a matching initial paid invoice with an exact linked service' => static function (): void {
        $_SESSION = [];
        $services = $subscriptions = $notifications = [];
        $stripe_checkout_enabled = true;
        $defaults = ['id'=>62,'order_type'=>'initial','status'=>'paid','due_at'=>'2026-12-10','total_amount'=>'19.00',
            'paid_at'=>'2026-12-05','billed_service_id'=>10,'billed_service_name'=>'Fixture site'];
        foreach ([
            ['queued', 'Service setup is queued.'],
            ['provisioning', 'Service setup is in progress.'],
            ['runtime_ready', 'Setup is prepared, but public access is still on hold.'],
            ['active', 'The service is marked active.'],
            ['suspended', 'Service access is on hold.'],
            ['failed', 'Setup needs attention.'],
            ['PRIVATE RAW STATE', 'The saved service status does not confirm that setup has started yet.'],
        ] as [$state, $expected]) {
            $invoices = [['billed_service_status'=>$state] + $defaults, ['id'=>63,'billed_service_status'=>'failed'] + $defaults];
            $checkoutReturn = ['checkout_invoice'=>'62','payment'=>'success'];
            ob_start();
            try { require dirname(__DIR__,2).'/views/customer/dashboard.php'; $html=(string) ob_get_contents(); }
            finally { ob_end_clean(); }
            test_assert_true(str_contains(strtolower($html),strtolower($expected)), $expected);
            test_assert_true(!str_contains($html,'PRIVATE RAW STATE') && !str_contains($html,'service is live'));
            test_assert_same($state==='failed'?1:0,substr_count($html,'Setup needs attention.'));
        }
        foreach ([
            [['order_type'=>'renewal'],false,'62'],
            [['status'=>'unpaid'],false,'62'],
            [['status'=>'waived'],false,'62'],
            [['billed_service_id'=>null],false,'62'],
            [[],true,'62'],
            [[],false,'61'],
        ] as [$changes,$support,$returnedId]) {
            $invoices = [$changes + ['billed_service_status'=>'failed'] + $defaults];
            $inCustomerSupport = $support;
            $checkoutReturn = ['checkout_invoice'=>$returnedId,'payment'=>'success'];
            ob_start();
            try { require dirname(__DIR__,2).'/views/customer/dashboard.php'; $html=(string) ob_get_contents(); }
            finally { ob_end_clean(); }
            test_assert_true(!str_contains($html,'Setup needs attention.'));
        }
    },
    'customer dashboard summarizes hosting service state without counting email or claiming public delivery' => static function (): void {
        $_SESSION = [];
        $subscriptions = $notifications = $invoices = $dashboard_onboarding = [];
        $mailbox_metrics = ['active_mailboxes' => 0, 'total_mailboxes' => 0];
        $stripe_checkout_enabled = false;
        $services = [];
        foreach (['active', 'runtime_ready', 'queued', 'suspended', 'failed'] as $index => $status) {
            $services[] = ['id' => $index + 1, 'service_type' => 'website_hosting', 'product_name' => 'Hosting',
                'plan_name' => 'Fixture', 'status' => $status, 'billing_status' => 'paid'];
        }
        $services[] = ['id' => 9, 'service_type' => 'email_service', 'product_name' => 'Email',
            'plan_name' => 'Fixture', 'status' => 'active', 'billing_status' => 'paid'];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $output = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $output);
        $xpath = new DOMXPath($dom);
        $websiteSummary = $xpath->query('//dl[@aria-label="Workspace summary"]/div[dt/a[@href="#websites"]]')->item(0);
        $emailSummary = $xpath->query('//dl[@aria-label="Workspace summary"]/div[dt/a[@href="#email"]]')->item(0);
        test_assert_true($websiteSummary instanceof DOMElement && $emailSummary instanceof DOMElement);
        test_assert_same('5', trim($xpath->evaluate('string(./dd/text()[1])', $websiteSummary)), 'The website count excludes the active email service.');
        test_assert_same('1', trim($xpath->evaluate('string(./dd/text()[1])', $emailSummary)));
        test_assert_same('1 active · 2 in setup · 2 need attention', trim($xpath->evaluate('string(./dd/span)', $websiteSummary)));
        test_assert_true(str_contains($output, '6 services'), 'The complete service list still includes all five websites and the email service.');
        test_assert_true(str_contains($output, 'href="#services"'));
        test_assert_true(str_contains($output, 'id="services"'));
        test_assert_true(!str_contains($output, 'live services'));
        test_assert_true(!str_contains($output, 'Launch checklist complete.'));
        test_assert_true(str_contains($output, 'Review setup details'));
    },
    'customer dashboard shows builder links only for eligible explicitly enrolled websites' => static function (): void {
        $_SESSION = [];
        $subscriptions = $notifications = $invoices = [];
        $mailbox_metrics = ['active_mailboxes'=>0,'total_mailboxes'=>0];
        $stripe_checkout_enabled = false;
        $dashboard_onboarding = [];
        foreach ([[0, 1], [1, 1], [1, 0], [1, null]] as [$enabled, $enrolled]) {
            $website = $enrolled === null ? [] : ['builder_enrolled' => $enrolled];
            $services = [['id'=>1,'service_type'=>'website_hosting','product_name'=>'Hosting','plan_name'=>'Fixture','status'=>'active','billing_status'=>'paid','builder_enabled'=>$enabled,'website'=>$website]];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $output = (string) ob_get_clean();
            test_assert_same($enabled === 1 && $enrolled === 1, str_contains($output, '/services/1/builder'));
            test_assert_true(str_contains($output, 'View details'));
        }
    },
    'customer dashboard shows stripe checkout button for unpaid invoices when stripe is configured' => static function (): void {
        $_SESSION = [];

        $services = [];
        $subscriptions = [];
        $mailbox_metrics = ['active_mailboxes' => 0, 'total_mailboxes' => 0];
        $notifications = [];
        $stripe_checkout_enabled = true;
        $dashboard_onboarding = [
            'title' => 'Connect your domain',
            'description' => 'Finish the next launch task.',
            'action_label' => 'Open service',
            'action_url' => '/services/101',
            'service_name' => 'Starter Site',
        ];
        $invoices = [[
            'id' => 101,
            'order_type' => 'initial',
            'due_at' => '2026-04-25 00:00:00',
            'status' => 'unpaid',
            'currency' => 'USD', 'total_amount' => '19.00',
            'paid_at' => null,
        ]];

        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
        $output = (string) ob_get_clean();

        test_assert_true(str_contains($output, '/billing/checkout'));
        test_assert_true(str_contains($output, 'name="invoice_review" value="101:USD:1900"'));
        test_assert_true(str_contains($output, 'Pay with Stripe'));
    },
    'customer dashboard does not expose manual payment recording when stripe checkout is unavailable' => static function (): void {
        $_SESSION = [];

        $services = [];
        $subscriptions = [];
        $mailbox_metrics = ['active_mailboxes' => 0, 'total_mailboxes' => 0];
        $notifications = [];
        $stripe_checkout_enabled = false;
        $dashboard_onboarding = [
            'title' => 'Choose or pay for a plan',
            'description' => 'Start with a plan.',
            'action_label' => 'Browse plans',
            'action_url' => '/catalog',
            'service_name' => '',
        ];
        $invoices = [[
            'id' => 202,
            'order_type' => 'initial',
            'due_at' => '2026-04-25 00:00:00',
            'status' => 'unpaid',
            'total_amount' => '39.00',
            'paid_at' => null,
        ]];

        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
        $output = (string) ob_get_clean();

        test_assert_true(!str_contains($output, '/billing/pay'));
        test_assert_true(!str_contains($output, 'Record manual payment'));
        test_assert_true(str_contains($output, 'Stripe checkout is temporarily unavailable.'));
    },
    'payment-needed invoices appear before history with stable anchors and no extra checkout actions' => static function (): void {
        $_SESSION = [];
        $subscriptions = $services = $notifications = [];
        $stripe_checkout_enabled = true;
        $defaults = ['order_type' => 'renewal', 'due_at' => '2026-04-25 00:00:00',
            'currency' => 'USD', 'total_amount' => '19.00', 'paid_at' => null];
        $invoices = [
            ['id' => 406, 'status' => 'paid', 'paid_at' => '2026-04-24 00:00:00'] + $defaults,
            ['id' => 405, 'status' => 'overdue'] + $defaults,
            ['id' => 404, 'status' => 'waived'] + $defaults,
            ['id' => 403, 'status' => 'unpaid'] + $defaults,
            ['id' => 402, 'status' => 'cancelled'] + $defaults,
        ];
        $render = static function () use ($services, $subscriptions, $notifications, $invoices, $stripe_checkout_enabled): string {
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            return (string) ob_get_clean();
        };

        $output = $render();
        preg_match_all('/id="invoice-([0-9]+)"/', $output, $seen);
        test_assert_same(['405', '403', '406', '404', '402'], $seen[1]);
        test_assert_same(2, substr_count($output, 'action="/billing/checkout"'));
        test_assert_true(preg_match('/<h3\b[^>]*\sid="invoices-payment-heading"[^>]*>Needs payment<\/h3>/', $output) === 1);
        test_assert_true(preg_match('/<h3\b[^>]*\sid="invoices-history-heading"[^>]*>Invoice history<\/h3>/', $output) === 1);
        test_assert_true(str_contains($output, 'No payment was collected for this invoice.'));
        test_assert_true(str_contains($output, 'Paid 2026-04-24 00:00:00'));
    },
];
