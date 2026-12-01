<?php

declare(strict_types=1);

return [
    'catalog shows per-inbox pricing and explicit seat quantity, and avoids generic domain checkout' => static function (): void {
        $email_parent_services = [['id' => 12, 'name' => 'Fixture hosting', 'plan_name' => 'Eligible plan']];
        $plans = [
            ['id' => 18, 'name' => 'Team Mail', 'product_name' => 'Business email', 'service_type' => 'email_service',
                'price_monthly' => 4, 'billing_unit_amount' => '3.25', 'billing_model' => 'email_per_inbox_month',
                'storage_gb' => 10, 'email_accounts' => 6],
            ['id' => 19, 'name' => 'Annual Domain', 'product_name' => 'Domain', 'service_type' => 'domain_service',
                'price_monthly' => 4, 'billing_unit_amount' => '24.00', 'billing_model' => 'domain_annual'],
            ['id' => 20, 'name' => 'Old Domain', 'product_name' => 'Domain', 'service_type' => 'domain_service',
                'price_monthly' => 4, 'billing_unit_amount' => null, 'billing_model' => null],
        ];
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/catalog.php';
        $html = (string) ob_get_clean();
        test_assert_true(str_contains($html, '3.25<span'));
        test_assert_true(str_contains($html, 'per inbox / month'));
        test_assert_true(str_contains($html, 'for="plan-18-inboxes">Number of inboxes'));
        test_assert_true(str_contains($html, 'name="inbox_quantity" min="1" max="6" step="1"'));
        test_assert_true(str_contains($html, '24.00<span'));
        test_assert_true(str_contains($html, ' / year'));
        test_assert_true(str_contains($html, 'Standalone checkout isn’t available here.'));
        test_assert_same(1, substr_count($html, 'method="post" action="/orders"'));
        test_assert_true(!str_contains($html, 'name="plan_id" value="19"'));
        test_assert_true(!str_contains($html, 'name="plan_id" value="20"'));
    },
];
