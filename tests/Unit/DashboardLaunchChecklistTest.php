<?php

declare(strict_types=1);

return [
    'dashboard offers the selected website launch checklist without widening preview access' => static function (): void {
        $render = static function (bool $inCustomerSupport, bool $support_ordering_enabled): string {
            $services = [
                ['id' => 317, 'service_type' => 'website_hosting', 'status' => 'pending', 'billing_status' => 'pending',
                    'product_name' => 'Website hosting', 'plan_name' => 'Fixture'],
                ['id' => 318, 'service_type' => 'email_service', 'status' => 'pending', 'billing_status' => 'pending',
                    'product_name' => 'Email service', 'plan_name' => 'Fixture'],
            ];
            $invoices = $notifications = [];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            return (string) ob_get_clean();
        };

        foreach ([[false, false], [true, true]] as [$support, $workspace]) {
            $markup = $render($support, $workspace);
            test_assert_same(1, substr_count($markup, 'href="/services/317#site-health">Launch checklist</a>'));
            test_assert_true(!str_contains($markup, '/services/318#site-health'));
            test_assert_true(!str_contains($markup, '/support/services/317#site-health'));
        }

        $preview = $render(true, false);
        test_assert_true(str_contains($preview, 'href="/support/services/317">View service overview</a>'));
        test_assert_true(!str_contains($preview, '#site-health'));
        test_assert_true(!str_contains($preview, 'href="/services/317"'));
    },
];
