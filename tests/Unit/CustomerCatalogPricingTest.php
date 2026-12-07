<?php

declare(strict_types=1);

return [
    'catalog shows per-inbox pricing and explicit seat quantity, and avoids generic domain checkout' => static function (): void {
        $email_parent_services = [['id' => 12, 'name' => 'Fixture hosting', 'plan_name' => 'Eligible plan']];
        $plans = [
            ['id' => 18, 'name' => 'Team Mail', 'product_name' => 'Business email', 'service_type' => 'email_service',
                'price_monthly' => 4, 'billing_unit_amount' => '3.25', 'billing_model' => 'email_per_inbox_month', 'currency' => 'USD',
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
        test_assert_same(1, substr_count($html, 'data-inbox-unit-cents="325"'));
        test_assert_same(1, substr_count($html, 'data-inbox-monthly-estimate'));
        test_assert_same(1, substr_count($html, '/assets/catalog-inbox-estimate.js'));
        test_assert_true(str_contains($html, 'for="plan-18-inboxes">Number of inboxes'));
        test_assert_true(str_contains($html, 'name="inbox_quantity" min="1" max="6" step="1"'));
        test_assert_true(str_contains($html, '24.00<span'));
        test_assert_true(str_contains($html, ' / year'));
        test_assert_true(str_contains($html, 'Standalone checkout isn’t available here.'));
        test_assert_same(1, substr_count($html, 'method="post" action="/orders"'));
        test_assert_same(1, preg_match('/name="purchase_request_key" value="[a-f0-9]{32}"/', $html));
        test_assert_true(!str_contains($html, 'name="plan_id" value="19"'));
        test_assert_true(!str_contains($html, 'name="plan_id" value="20"'));
    },
    'email catalog retains an eligible older website without silently choosing for a multi-site customer' => static function (): void {
        $render = static function (array $email_parent_services, mixed $email_website_hint = null): string {
            $plans = [['id' => 18, 'name' => 'Team Mail', 'product_name' => 'Business email', 'service_type' => 'email_service',
                'price_monthly' => '4.00', 'storage_gb' => 10, 'email_accounts' => 6]];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/catalog.php';
            return (string) ob_get_clean();
        };
        $parents = [['id' => 42, 'name' => 'New website', 'plan_name' => 'Hosting'],
            ['id' => 12, 'name' => 'Older <website>', 'plan_name' => 'Hosting']];
        $linked = $render($parents, '12');
        test_assert_true(str_contains($linked, '<option value="12" selected>'));
        test_assert_true(str_contains($linked, 'Initially selected: Older &lt;website&gt;.'));
        test_assert_true(str_contains($linked, '<option value="42">'));
        foreach ([null, '999', ['12']] as $hint) {
            $view = $render($parents, $hint);
            test_assert_true(str_contains($view, '<option value="" selected>Choose a website'));
            test_assert_true(!str_contains($view, '<option value="42" selected>'));
            test_assert_true(preg_match('/<select[^>]+name="parent_service_id"[^>]+required/', $view) === 1);
        }
        test_assert_true(str_contains($render([$parents[1]]), '<option value="12" selected>'));
        test_assert_true(str_contains($render([$parents[1]], '999'), 'That website is not available'));
        test_assert_true(str_contains($render([$parents[1]], '999'), '<option value="" selected>Choose a website'));
    },
    'email estimate respects the exact invoice ceiling and invalid price settings' => static function (): void {
        $email_parent_services = [['id' => 12, 'name' => 'Fixture hosting', 'plan_name' => 'Eligible plan']];
        $base = ['name' => 'Mail', 'product_name' => 'Business email', 'service_type' => 'email_service',
            'price_monthly' => '0.00', 'billing_model' => 'email_per_inbox_month', 'currency' => 'USD',
            'storage_gb' => 10, 'email_accounts' => 50];
        $plans = [
            array_replace($base, ['id' => 31, 'billing_unit_amount' => '500000.00']),
            array_replace($base, ['id' => 32, 'billing_unit_amount' => '0.00']),
            array_replace($base, ['id' => 33, 'billing_unit_amount' => '4.17', 'currency' => 'CAD']),
        ];
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/catalog.php';
        $html = (string) ob_get_clean();
        test_assert_same(1, substr_count($html, 'data-inbox-unit-cents="50000000"'));
        test_assert_same(1, substr_count($html, 'name="inbox_quantity" min="1" max="1" step="1"'));
        test_assert_same(2, substr_count($html, 'This email plan can’t be ordered right now.'));
    },
];
