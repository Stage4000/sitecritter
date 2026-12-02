<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

return [
    'Module recovery uses the actual response status and safe shared navigation in all seven workspaces' => static function (): void {
        with_builder_draft_controller(static function (App\Application $app): void {
            $views = ['articles-unavailable', 'forum-unavailable', 'messages-unavailable', 'store-products-unavailable',
                'paid-access-unavailable', 'media-unavailable', 'statistics-error'];
            foreach ($views as $view) {
                foreach ([403, 404, 503] as $status) {
                    // Stale caller flags and diagnostics must not override the HTTP status
                    // or turn an unavailable page into an exception/tenant-data display.
                    $response = builder_draft_response($app->render('customer/' . $view, [
                        'responseStatus' => 200, 'temporary' => $status !== 503, 'temporarilyUnavailable' => true,
                        'permissionChanged' => true,
                        'notice' => 'private SQL diagnostic <script>alert(1)</script>',
                        'website' => ['name' => 'Unverified external tenant'],
                    ], $status));
                    test_assert_same($status, $response['status']);
                    $html = $response['body'];
                    test_assert_same(1, preg_match('~<section class="site-workspace.*?</section>~s', $html, $section));
                    test_assert_same(1, substr_count($section[0], '<h1 '));
                    test_assert_true(str_contains($section[0], 'aria-labelledby="' . $view . '-heading"'));
                    test_assert_same(1, substr_count($section[0], 'href="/dashboard"'));
                    test_assert_true(!str_contains($section[0], '<form') && !str_contains($section[0], '<script'));
                    test_assert_true(!str_contains($html, 'private SQL diagnostic') && !str_contains($html, 'Unverified external tenant'));
                    test_assert_same($status === 503, str_contains($section[0], 'Temporarily unavailable'));
                    test_assert_same($status === 403, str_contains($section[0], 'permissions may have changed'));
                    test_assert_same($status === 404, str_contains($section[0], 'not available to your account'));
                    test_assert_same($view !== 'statistics-error', str_contains($section[0], 'Keep any draft edits open'));
                    test_assert_true(str_contains($html, '<title>') && str_contains($html, 'unavailable |'));
                }
            }
        });
    },
    'Routed Store recovery distinguishes missing access from database failure without replaying a write' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $path = '/services/10/store/products';
            test_assert_same('/login', $send('GET', $path, [], null)['headers']['Location']);
            foreach ([$send('GET', '/services/999/store/products'), $send('GET', $path, [], 2)] as $denied) {
                test_assert_same(404, $denied['status']);
                test_assert_true(str_contains($denied['body'], 'not available to your account'));
                test_assert_true(!str_contains($denied['body'], 'Temporarily unavailable'));
            }
            $db->exec('DROP TABLE website_store_products');
            $failed = $send('GET', $path);
            test_assert_same(503, $failed['status']);
            test_assert_true(str_contains($failed['body'], 'Temporarily unavailable'));
            test_assert_true(str_contains($failed['body'], 'check the latest saved version before trying it again'));
            test_assert_true(!str_contains($failed['body'], 'no such table') && !str_contains($failed['body'], 'website_store_products'));
            test_assert_true(!isset($failed['headers']['Location']));
        });
    },
    'Standalone Forum recovery tolerates an omitted temporary flag without a PHP warning' => static function (): void {
        set_error_handler(static function (int $severity, string $message): never { throw new ErrorException($message, 0, $severity); });
        try {
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/forum-unavailable.php';
            $html = (string) ob_get_clean();
            test_assert_true(str_contains($html, 'Access unavailable'));
        } finally {
            restore_error_handler();
        }
    },
];
