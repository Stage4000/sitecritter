<?php

declare(strict_types=1);

use App\Services\DashboardRecentPages;

$recentSite = static fn (int $id, array $pages): array => [
    'id' => $id, 'name' => 'Studio & co', 'product_name' => 'Hosting', 'plan_name' => 'Plus',
    'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'not_required',
    'builder_enabled' => 1, 'website' => ['id' => 100 + $id, 'service_id' => (string) $id,
        'builder_enrolled' => 1, 'pages' => $pages],
];
$recentRow = ['id' => 52, 'title' => 'Contact', 'updated_at' => '2026-11-12 11:00:00'];

return [
    'dashboard recent pages rank across websites by instant and prefer the homepage on ties' => static function () use ($recentSite, $recentRow): void {
        $older = [];
        foreach (range(1, 25) as $id) {
            $older[] = ['id' => $id, 'updated_at' => '2026-11-12 10:31:00'] + $recentRow;
        }
        $result = DashboardRecentPages::forWebsites([
            $recentSite(12, [...$older, $recentRow]),
            $recentSite(13, [
                ['id' => 38, 'is_homepage' => 1] + $recentRow,
                ['id' => '40', 'updated_at' => '2026-11-12T14:30:00+03:00'] + $recentRow,
            ]),
        ]);
        test_assert_same([40, 38, 52, 25, 24], array_column($result, 'page'));
        test_assert_same([13, 13, 12, 12, 12], array_column($result, 'service'));
        test_assert_same('2026-11-12T11:30:00+00:00', $result[0]['updated']->format(DATE_ATOM));
    },
    'dashboard recent pages require eligible active hosting and saved page metadata' => static function () use ($recentSite, $recentRow): void {
        $site = $recentSite(12, [$recentRow]);
        $invalid = [
            ['id' => 0], ['status' => 'suspended'], ['status' => 'runtime_ready'], ['parent_hold_service_id' => 1],
            ['service_type' => 'email_service'], ['builder_enabled' => 0], ['website' => null],
            ['website' => ['builder_enrolled' => 0]], ['website' => ['service_id' => 14]],
        ];
        foreach ($invalid as $change) {
            test_assert_same([], DashboardRecentPages::forWebsites([array_replace_recursive($site, $change)]));
        }
        test_assert_same([], DashboardRecentPages::forWebsites([$recentSite(12, [
            null, ['id' => 'bad'] + $recentRow, ['title' => []] + $recentRow,
            ['updated_at' => '2026-02-31 12:00:00'] + $recentRow, ['updated_at' => null] + $recentRow,
        ])]));
    },
    'dashboard recent pages escape saved labels and stay out of support and admin previews' => static function () use ($recentSite, $recentRow): void {
        $services = [$recentSite(12, [['title' => '<b>About us</b>'] + $recentRow])];
        $render = static function (bool $inCustomerSupport = false) use ($services): string {
            $invoices = $subscriptions = $notifications = [];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $before = $_SESSION ?? [];
        try {
            unset($_SESSION['admin_customer_preview'], $_SESSION['customer_support_session']);
            $html = $render();
            test_assert_true(str_contains($html, 'Billing: Not required'));
            test_assert_true(str_contains($html, '&lt;b&gt;About us&lt;/b&gt;'));
            test_assert_true(str_contains($html, 'Studio &amp; co'));
            test_assert_true(str_contains($html, 'href="/services/12/builder/pages/52/preview"'));
            test_assert_true(!str_contains($render(true), 'dashboard-recent'));
            foreach (['admin_customer_preview', 'customer_support_session'] as $key) {
                $_SESSION[$key] = [];
                test_assert_true(!str_contains($render(), 'dashboard-recent'));
                unset($_SESSION[$key]);
            }
        } finally {
            $_SESSION = $before;
        }
    },
];
