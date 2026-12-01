<?php

declare(strict_types=1);

return [
    'dashboard links to existing customer tools without offering an unentitled builder' => static function (): void {
        $services = [
            ['id' => 10, 'name' => 'Builder site', 'product_name' => 'Hosting', 'plan_name' => 'Plus',
                'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'paid',
                'builder_enabled' => 1, 'website' => ['builder_enrolled' => 1]],
            ['id' => 11, 'name' => 'Custom site', 'product_name' => 'Hosting', 'plan_name' => 'Starter',
                'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'paid',
                'builder_enabled' => 0, 'website' => ['builder_enrolled' => 0]],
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
        foreach (['/account', '#subscriptions', '#invoices', '/services/10#primary-domain',
            '/services/10/builder', '/services/10/media', '/services/10/articles', '/services/11/forms',
            '/services/11/statistics', '/services/12', '/services/12#forwarders'] as $href) {
            test_assert_true(str_contains($html, 'href="' . $href . '"'));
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
        foreach (['href="/services/', 'href="/account"', 'href="/catalog"', '<form',
            '/billing/checkout', 'Invoice #991', 'PRIVATE_SUBSCRIPTION', 'PRIVATE_NOTIFICATION'] as $excluded) {
            test_assert_true(!str_contains($html, $excluded));
        }
    },
];
