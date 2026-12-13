<?php

declare(strict_types=1);

return [
    'staff directory does not present missing or unsupported unit rates as free plans' => static function (): void {
        $email = ['product_name' => 'Mail', 'service_type' => 'email_service', 'billing_model' => 'email_per_inbox_month',
            'price_monthly' => '0.00', 'storage_gb' => 10, 'email_accounts' => 10, 'currency' => 'USD'];
        $plans = [
            ['id' => 1, 'name' => 'No rate', 'billing_unit_amount' => null] + $email,
            ['id' => 2, 'name' => 'Unavailable', 'billing_unit_amount' => '2.50', 'currency' => 'EUR'] + $email,
            ['id' => 3, 'name' => '<Large>', 'billing_unit_amount' => '300000.00'] + $email,
            ['id' => 4, 'name' => 'Legacy', 'product_name' => 'Domain', 'service_type' => 'domain_service',
                'billing_model' => null, 'price_monthly' => '9.75', 'storage_gb' => 1, 'email_accounts' => 0],
        ];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/admin/products.php';
            $dom = new DOMDocument();
            $dom->loadHTML((string) ob_get_contents(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            ob_end_clean();
        }
        $xpath = new DOMXPath($dom);
        foreach ([1, 2] as $id) {
            $summary = $xpath->evaluate('string(//li[@data-plan="' . $id . '"])');
            test_assert_true(str_contains($summary, 'Rate unavailable'));
            test_assert_true(!str_contains($summary, '$') && !str_contains($summary, 'Free by approval'));
        }
        $limited = $xpath->evaluate('string(//li[@data-plan="3"])');
        test_assert_true(str_contains($limited, '<Large>'));
        test_assert_true(str_contains($limited, '$300,000.00'));
        test_assert_true(str_contains($limited, 'Up to 3 inboxes per order'));
        $legacy = $xpath->evaluate('string(//li[@data-plan="4"])');
        test_assert_true(str_contains($legacy, 'Legacy flat / month'));
        test_assert_true(str_contains($legacy, 'Catalog only'));
        test_assert_true(!str_contains($legacy, 'GB storage'));
    },
    'the approval flag distinguishes a free signup from an ordinary zero rate' => static function (): void {
        $base = ['product_name' => 'Hosted sites', 'service_type' => 'website_hosting', 'currency' => 'USD',
            'price_monthly' => '0.00', 'storage_gb' => 10, 'email_accounts' => 0, 'builder_enabled' => 0];
        $plans = [
            ['id' => 1, 'name' => 'Community', 'free_website_signup' => 1] + $base,
            ['id' => 2, 'name' => 'Legacy', 'free_website_signup' => 0] + $base,
        ];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/admin/products.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_same(1, substr_count($html, 'Free by approval'));
        test_assert_same(2, substr_count($html, 'No Builder'));
        test_assert_true(str_contains($html, 'data-billing="monthly" data-plan="2"'));
        test_assert_true(!str_contains($html, '/remove-from-sale'));
    },
];
