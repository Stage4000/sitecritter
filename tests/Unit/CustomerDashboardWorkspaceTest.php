<?php

declare(strict_types=1);

return [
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
            '/services/11/statistics', '/services/12', '/services/12#forwarders'] as $href) {
            test_assert_true(str_contains($html, 'href="' . $href . '"'));
        }
        test_assert_true(str_contains($html, '<li>customer.example.invalid</li>'));
        foreach (['websites', 'domains', 'email'] as $section) {
            test_assert_same(1, substr_count($html, 'id="' . $section . '"'));
        }
        foreach (['/services/11/builder', '/services/11/media', '/services/11/articles', '/services/12/builder', '/services/12/media',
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
        foreach (['/services/10/forms', '/services/10/media', '/account', '/services/12/builder'] as $href) {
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
