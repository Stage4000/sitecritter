<?php

declare(strict_types=1);

return [
    'assisted results keep recovery links to excluded sites without granting access to more data' => static function (): void {
        $inCustomerSupport = $support_ordering_enabled = true;
        $serviceSearch = '#10';
        $websiteStatus = 'active';
        $invoiceFilterInput = 'paid';
        $invoices = [['id' => 48, 'status' => 'unpaid', 'currency' => 'USD', 'total_amount' => '18.00']];
        $site = ['product_name' => 'Website', 'plan_name' => 'Pro', 'service_type' => 'website_hosting'];
        $services = [
            ['id' => 10, 'name' => 'First site', 'status' => 'active'] + $site,
            ['id' => 17, 'name' => 'Studio <&>', 'status' => 'failed'] + $site,
            ['id' => 12, 'name' => 'Mailbox', 'status' => 'active', 'service_type' => 'email_service'] + $site,
        ];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        foreach (['Find by service name or number', 'id="dashboard-service-10"', '1 matching service',
            'No matching services in this section.', 'href="/dashboard?invoice_status=paid#dashboard-service-17"',
            'Review 1 open invoice', 'href="/dashboard?service_search=%2310&amp;website_status=active&amp;invoice_status=needs_payment#invoices"',
            'Studio &lt;&amp;&gt;', 'name="invoice_status" value="paid"', 'name="website_status" value="active"'] as $expected) {
            test_assert_true(str_contains($html, $expected), $expected);
        }
        foreach (['No email services on this account.', 'id="dashboard-service-17"', 'id="dashboard-service-12"',
            'No saved pages', 'href="/websites"', 'connected domain', 'href="#dashboard-service-17"'] as $excluded) {
            test_assert_true(!str_contains($html, $excluded), $excluded);
        }
    },
    'a switched dashboard prioritizes current Builder sites and keeps larger queues reachable' => static function (): void {
        $inCustomerSupport = $support_ordering_enabled = true;
        $services = $invoices = [];
        foreach (['active', 'active', 'active', 'failed', 'suspended', 'on_hold', 'active'] as $index => $state) {
            $services[] = [
                'id' => 31 + $index, 'name' => 'Studio ' . $index, 'status' => $state,
                'service_type' => 'website_hosting', 'product_name' => 'Hosting', 'plan_name' => 'Studio',
                'builder_enabled' => 1, 'website' => ['builder_enrolled' => $index === 6 ? 0 : 1],
            ];
        }
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $summary = explode('aria-label="Direct access"', $html, 2)[0];
        test_assert_true(str_contains($summary, 'Continue in Builder'));
        test_assert_true(str_contains($summary, '<summary>View 1 more site</summary>'));
        foreach ([31, 32, 33] as $id) {
            test_assert_true(str_contains($summary, 'href="/services/' . $id . '/builder#builder-pages"'));
        }
        foreach ([34, 35, 36, 37] as $id) {
            test_assert_true(!str_contains($summary, 'href="/services/' . $id . '/builder'));
        }
        test_assert_true(str_contains($summary, 'href="/dashboard?website_status=attention#websites">Review all 3 flagged websites'));
    },
    'support banner uses the admitted account, mode and bounded UTC deadline' => static function (): void {
        $render = static function (array $identity): string {
            $template = 'support/session-context';
            $scope = new \App\View\ViewScope($template, ['authUser' => $identity + [
                'customer_id' => 4, 'customer_name' => '<a>Studio</a>', 'support_ends_at' => 1800000000,
            ]]);
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/support/session-context.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $workspace = $render(['id' => null, 'support_mode' => 'admin_switch']);
        test_assert_true(str_contains($workspace, 'Admin access') && str_contains($workspace, 'Workspace only'));
        test_assert_true(str_contains($workspace, 'Account #4') && str_contains($workspace, '&lt;a&gt;Studio&lt;/a&gt;'));
        test_assert_true(str_contains($workspace, 'datetime="2027-01-15T08:00:00Z"'));
        $named = $render(['id' => 12, 'name' => 'A & B', 'support_mode' => 'consent']);
        test_assert_true(str_contains($named, 'Read-only support') && str_contains($named, 'Authorized by') && str_contains($named, 'A &amp; B'));
        test_assert_true(!str_contains($named, 'Workspace only') && !str_contains($named, 'Admin access'));
    },
    'only the first eligible website gets the shortcut to the shared design gallery' => static function (): void {
        $render = static function (array $step, bool $support = false): string {
            $subscriptions = $invoices = $notifications = [];
            $inCustomerSupport = $support;
            $services = [[
                'id' => 17, 'service_type' => 'website_hosting', 'product_name' => 'Hosting', 'plan_name' => 'Studio',
                'status' => 'active', 'billing_status' => 'paid', 'builder_enabled' => 1, 'website' => ['builder_enrolled' => 1],
            ]];
            $dashboard_onboarding = $step;
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $step = ['homepage_service_id' => 17, 'homepages' => [], 'action_url' => '/services/17#primary-domain'];
        $html = $render($step);
        test_assert_same(1, substr_count($html, 'href="/services/17/builder#builder-designs"'));
        test_assert_true(str_contains($html, 'action="/services/17/builder/pages/create#design" method="get"'));
        test_assert_true(str_contains($html, 'href="/services/17#primary-domain"'));
        $catalog = \App\Services\BuilderPageDesigns::directory();
        test_assert_true(str_contains($html, 'Browse ' . count($catalog) . ' one-page designs'));
        foreach (array_slice(array_keys($catalog), 0, 3) as $key) {
            $path = '/assets/builder-demos/start-' . $key . '.webp';
            test_assert_true(str_contains($html, 'src="' . $path . '"'));
            test_assert_true(is_file(dirname(__DIR__, 2) . '/public' . $path));
        }
        foreach ([$render($step, true), $render([])] as $other) {
            test_assert_true(!str_contains($other, '/builder#builder-designs'));
            test_assert_true(!str_contains($other, '/assets/builder-demos/start-'));
        }
    },
    'first-visit guide never replaces billing recovery or saved account activity' => static function (): void {
        $render = static function (array $notifications, mixed $invoiceSearchInput = null): string {
            $subscriptions = $invoices = $services = [];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        test_assert_true(str_contains($render([]), 'id="first-website-guide"'));
        $filtered = $render([], 'Studio & Co.');
        test_assert_true(!str_contains($filtered, 'id="first-website-guide"'));
        test_assert_true(str_contains($filtered, 'value="Studio &amp; Co."'));
        $activity = $render([['subject' => 'Welcome', 'message' => 'Saved message', 'created_at' => '2026-12-01 10:00:00']]);
        test_assert_true(str_contains($activity, 'Saved message'));
        test_assert_true(!str_contains($activity, 'id="first-website-guide"'));
    },
    'payment reminder stays visible when invoice history is filtered and resets to the payment queue' => static function (): void {
        $services = $subscriptions = $notifications = [];
        $invoices = [
            ['id'=>41, 'status'=>'unpaid', 'order_type'=>'renewal', 'total_amount'=>'19.00', 'currency'=>'USD', 'due_at'=>'2026-12-10'],
            ['id'=>42, 'status'=>'paid', 'order_type'=>'renewal', 'total_amount'=>'19.00', 'currency'=>'USD', 'due_at'=>'2026-12-10', 'paid_at'=>'2026-12-01'],
        ];
        $invoiceFilterInput = 'paid';
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, '1 invoice needs payment.'));
        test_assert_true(str_contains($html, 'href="/dashboard#invoices-payment-heading"'));
        test_assert_true(!str_contains($html, 'id="invoices-payment-heading"'), 'The filtered history has no payment group until the reminder clears the filter.');
    },
    'dashboard links to existing customer tools without offering an unentitled builder' => static function (): void {
        $services = [
            ['id' => 10, 'name' => 'Builder site', 'product_name' => 'Hosting', 'plan_name' => 'Plus',
                'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'paid',
                'builder_enabled' => 1, 'website' => ['builder_enrolled' => 1]],
            ['id' => 11, 'name' => 'Custom site', 'product_name' => 'Hosting', 'plan_name' => 'Starter',
                'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'paid',
                'builder_enabled' => 0, 'website' => ['builder_enrolled' => 0], 'dashboard_domains' => ['customer.example.invalid']],
            ['id' => 12, 'name' => 'Mail', 'product_name' => 'Email', 'plan_name' => 'Standard',
                'service_type' => 'email_service', 'status' => 'active', 'billing_status' => 'paid'],
        ];
        $invoices = $subscriptions = $notifications = [];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        foreach (['#websites', '#domains', '#email', '/services/11#backups', '/services/11#dns-records',
            '/services/11#ssl', '/services/12#business-email', '/account', '#subscriptions', '#invoices', '/services/10#primary-domain',
            '/services/10/builder', '/services/10/media', '/services/10/articles', '/services/11/forms',
            '/services/10/builder#builder-pages', '/services/10/builder/pages/create', '/services/10/store/estimates',
            '/services/10/forum', '/services/10/builder/releases', '/services/10/paid-access',
            '/services/11/statistics', '/services/12', '/services/12#forwarders'] as $href) {
            test_assert_true(str_contains($html, 'href="' . $href . '"'));
        }
        test_assert_true(str_contains($html, '<li>customer.example.invalid</li>'));
        foreach (['websites', 'domains', 'email'] as $section) {
            test_assert_same(1, substr_count($html, 'id="' . $section . '"'));
        }
        foreach (['/services/11/store/estimates', '/services/11/builder/pages/create', '/services/11/builder', '/services/11/media', '/services/11/articles', '/services/12/builder', '/services/12/media',
            '/services/12#primary-domain'] as $href) {
            test_assert_true(!str_contains($html, 'href="' . $href . '"'));
        }
    },
    'support dashboard only links to the read-only service overview and hides private billing and actions' => static function (): void {
        $inCustomerSupport = true;
        $services = [['id' => 21, 'name' => 'Consent site', 'product_name' => 'Hosting', 'plan_name' => 'Plus',
            'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'paid',
            'builder_enabled' => 1, 'website' => ['builder_enrolled' => 1]]];
        $invoices = [['id' => 991, 'status' => 'unpaid', 'total_amount' => 123.45]];
        $subscriptions = [['product_name' => 'PRIVATE_SUBSCRIPTION']];
        $notifications = [['subject' => 'PRIVATE_NOTIFICATION']];
        $stripe_checkout_enabled = true;
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, 'Consent site'));
        test_assert_true(str_contains($html, 'href="/support/services/21"'));
        test_assert_true(!str_contains($html, 'Media library'));
        test_assert_true(!str_contains($html, 'Payment reminder'));
        foreach (['href="/services/', 'href="/account"', 'href="/catalog"', '<form',
            '/billing/checkout', '#websites', '#domains', '#email', 'Invoice #991', 'PRIVATE_SUBSCRIPTION', 'PRIVATE_NOTIFICATION'] as $excluded) {
            test_assert_true(!str_contains($html, $excluded));
        }
    },
    'direct admin switch shows useful management links without offering unavailable modules' => static function (): void {
        $inCustomerSupport = $support_ordering_enabled = true;
        $services = [
            ['id' => 10, 'name' => 'Switched website', 'product_name' => 'Hosting', 'plan_name' => 'Pro',
                'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'paid',
                'builder_enabled' => 1, 'website' => ['builder_enrolled' => 1]],
            ['id' => 12, 'name' => 'Switched email', 'product_name' => 'Email', 'plan_name' => 'Standard',
                'service_type' => 'email_service', 'status' => 'active', 'billing_status' => 'paid'],
        ];
        $invoices = [];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        foreach (['#websites', '#domains', '#email', '/services/10#site-health', '/services/10/builder',
            '/services/10/statistics', '/services/12#business-email', '/support/services/10'] as $href) {
            test_assert_true(str_contains($html, 'href="' . $href . '"'));
        }
        test_assert_true(!str_contains($html, 'active mailboxes') && !str_contains($html, 'Connected domains'));
        test_assert_true(str_contains($html, 'Customer sign-in required'));
        test_assert_true(str_contains($html, 'href="/services/10/builder/pages/create"'));
        foreach (['/services/10/forms', '/services/10/media', '/account', '/services/12/builder',
            '/services/10/store/estimates', '/services/10/paid-access', '/services/10/articles', '/services/10/forum',
            '/services/10/builder/releases', '/websites'] as $href) {
            test_assert_true(!str_contains($html, 'href="' . $href . '"'));
        }
    },
    'service navigation reaches the correct owned settings with focusable targets' => static function (): void {
        $render = static function (string $type): string {
            $service = [
                'id' => 10, 'name' => 'Fixture', 'product_name' => 'Fixture', 'service_type' => $type,
                'status' => 'pending', 'billing_status' => 'pending', 'storage_gb' => 1, 'email_accounts' => 0,
                'suspension_reason' => null, 'suspended_at' => null, 'parent_service' => null, 'website' => null,
                'mail_settings' => ['hostname' => 'mail.invalid', 'imap_port' => 993, 'pop_port' => 995,
                    'smtp_port' => 465, 'security' => 'Fixture'],
            ];
            foreach (['backup_restores','backups','certificates','child_services','dns_nameservers','dns_records',
                'domains','events','mail_forwarders','mailboxes','provisioning_steps'] as $key) {
                $service[$key] = [];
            }
            $onboarding = ['completed' => 0, 'total' => 1, 'progress' => 0, 'status_label' => 'Fixture', 'steps' => []];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        foreach (['website_hosting', 'email_service'] as $type) {
            $html = $render($type);
            $anchors = ['dns-records' => 'DNS records', 'ssl' => 'SSL certificates',
                'business-email' => $type === 'email_service' ? 'Mailboxes' : 'Linked email services'];
            if ($type === 'email_service') {
                $anchors['forwarders'] = 'Forwarders';
            } else {
                $anchors['backups'] = 'Backups';
            }
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new DOMXPath($dom);
            foreach ($anchors as $id => $heading) {
                $href = ($type === 'website_hosting' ? '/services/10' : '') . '#' . $id;
                $navigation = $type === 'website_hosting' ? 'Website navigation' : 'Service sections';
                test_assert_true($xpath->query('//nav[@aria-label="' . $navigation . '"]//a[@href="' . $href . '"]')->length > 0,
                    $type . ': navigation must target the selected service section ' . $id);
                $targets = $xpath->query('//*[@id="' . $id . '"]');
                test_assert_same(1, $targets->length, $type . ': unique target ' . $id);
                $target = $targets->item(0);
                test_assert_true($target instanceof DOMElement);
                test_assert_same('-1', $target->getAttribute('tabindex'), $type . ': focusable target ' . $id);
                test_assert_same(1, $xpath->query('.//h2[normalize-space(.)="' . $heading . '"]', $target)->length,
                    $type . ': the link must not land on another settings section');
            }
        }
    },
];
