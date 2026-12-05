<?php
declare(strict_types=1);

function customer_dashboard_custom_hosting_render(bool $support = false): string
{
    $inCustomerSupport = $support;
    $services = [[
        'id' => 17, 'name' => 'Existing custom website', 'product_name' => 'Hosting',
        'plan_name' => 'Custom hosting', 'service_type' => 'website_hosting',
        'status' => 'active', 'billing_status' => 'paid', 'builder_enabled' => 0, 'website' => null,
    ], [
        'id' => 18, 'name' => 'Mail', 'product_name' => 'Email', 'plan_name' => 'Email',
        'service_type' => 'email_service', 'status' => 'active', 'billing_status' => 'paid',
    ]];
    $invoices = $subscriptions = $notifications = [];
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

return [
    'custom hosting dashboard reaches owned Statistics without requiring a Builder record' => static function (): void {
        $html = customer_dashboard_custom_hosting_render();
        test_assert_true(str_contains($html, 'href="/services/17/statistics"'));
        foreach (['/services/17/forms', '/services/17/builder', '/services/17/media', '/services/18/statistics'] as $path) {
            test_assert_true(!str_contains($html, 'href="' . $path . '"'), $path);
        }
        test_assert_true(str_contains($html, 'href="/services/17#backups"'));
    },
    'read-only support dashboard keeps its existing service-overview boundary' => static function (): void {
        $html = customer_dashboard_custom_hosting_render(true);
        test_assert_true(str_contains($html, 'href="/support/services/17"'));
        test_assert_true(!str_contains($html, 'href="/services/17/statistics"'));
        test_assert_true(!str_contains($html, '<form'));
    },
];
