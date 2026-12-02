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
            test_assert_true(str_contains($output, 'Next renewal 2026-12-15'));
        }
    },
];
