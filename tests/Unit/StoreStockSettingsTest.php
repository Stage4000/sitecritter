<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

/** @return array<string,string> */
function store_threshold_input(string $value, string $revision = '0', string $token = 'store-fixture-token'): array
{
    return ['low_stock_threshold' => $value, 'revision' => $revision, '_csrf' => $token, 'settings_identity' => '1:1:10:20'];
}

return [
    'Store settings label only positive available quantities at or below the saved threshold' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $products = '/services/10/store/products';
            $settings = '/services/10/store/settings';
            $variants = $products . '/1/variants';
            $productsBody = $send('GET', $products)['body'];
            test_assert_true(str_contains($productsBody, 'aria-label="Store navigation"'));
            test_assert_true(str_contains($productsBody, 'href="' . $settings . '">Settings'));
            $form = $send('GET', $settings);
            test_assert_same(200, $form['status']);
            test_assert_true(str_contains($form['body'], 'Price currency</strong> USD'));
            test_assert_true(str_contains($form['body'], 'name="low_stock_threshold" value="0"'));
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_store_settings')->fetchColumn());
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            foreach ([['2', '1'], ['5', '1'], ['0', '1'], ['6', '1'], ['2', '0']] as $index => [$quantity, $available]) {
                test_assert_same(302, $send('POST', $variants . '/new', store_variant_draft([
                    'sku' => 'variant-' . $index, 'stock_quantity' => $quantity, 'available' => $available,
                ]))['status']);
            }
            // The filter menu shares these labels; count only the rendered variant statuses.
            $statusCount = static fn (string $body, string $label): int => substr_count($body, '<div class="fw-semibold">' . $label . '</div>');
            test_assert_same(0, $statusCount($send('GET', $variants)['body'], 'Low stock'));
            $saved = $send('POST', $settings, store_threshold_input('5'));
            test_assert_same(302, $saved['status']);
            test_assert_same($settings, $saved['headers']['Location']);
            $list = $send('GET', $variants)['body'];
            test_assert_same(2, $statusCount($list, 'Low stock'));
            test_assert_same(1, $statusCount($list, 'Available'));
            test_assert_same(1, $statusCount($list, 'Out of stock'));
            test_assert_same(1, $statusCount($list, 'Unavailable'));
            test_assert_true(str_contains($list, '19.90 USD per variant'));
            test_assert_same(302, $send('POST', $settings, store_threshold_input('0', '1'))['status']);
            $off = $send('GET', $variants)['body'];
            test_assert_same(0, $statusCount($off, 'Low stock'));
            test_assert_same(3, $statusCount($off, 'Available'));
            test_assert_same(302, $send('POST', $settings, store_threshold_input('0', '2'))['status']);
            test_assert_same(2, (int) $db->query('SELECT revision FROM website_store_settings WHERE website_id = 20')->fetchColumn());
            test_assert_same(2, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'store.stock_threshold_saved'")->fetchColumn());
        });
    },
    'Store threshold validation, optimistic revision, ownership and audit failure preserve saved settings' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $path = '/services/10/store/settings';
            foreach (['', '-1', '0.5', '2147483648'] as $bad) {
                test_assert_same(422, $send('POST', $path, store_threshold_input($bad))['status']);
            }
            test_assert_same(422, $send('POST', $path, store_threshold_input('3', '0', 'invalid'))['status']);
            test_assert_same('/login', $send('GET', $path, [], null)['headers']['Location']);
            test_assert_same(302, $send('POST', $path, store_threshold_input('5'))['status']);
            $otherSite = $send('GET', '/services/11/store/settings');
            test_assert_same(200, $otherSite['status']);
            test_assert_true(str_contains($otherSite['body'], 'name="low_stock_threshold" value="0"'));
            test_assert_same(404, $send('GET', $path, [], 2)['status']);
            test_assert_same(404, $send('POST', $path, store_threshold_input('9', '1'), 2)['status']);
            $stale = $send('POST', $path, store_threshold_input('9'));
            test_assert_same(409, $stale['status']);
            test_assert_true(str_contains($stale['body'], 'name="low_stock_threshold" value="9"'));
            test_assert_true(!str_contains($stale['body'], '>Save settings<'));
            $db->exec("CREATE TRIGGER reject_threshold_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'threshold-fixture-fault'); END");
            $failed = $send('POST', $path, store_threshold_input('9', '1'));
            test_assert_same(503, $failed['status']);
            test_assert_true(!str_contains($failed['body'], 'threshold-fixture-fault'));
            test_assert_same(5, (int) $db->query('SELECT low_stock_threshold FROM website_store_settings WHERE website_id = 20')->fetchColumn());
            test_assert_same(1, (int) $db->query('SELECT revision FROM website_store_settings WHERE website_id = 20')->fetchColumn());
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'store.stock_threshold_saved'")->fetchColumn());
        });
    },
];
