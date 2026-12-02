<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

return [
    'Saved product preview includes safe options stock and private quote boundaries without writes' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            $send('POST', $base . '/new', store_product_draft(['available' => '1']));
            $empty = $send('GET', $base . '/1/preview');
            test_assert_same(200, $empty['status']);
            test_assert_true(str_contains($empty['body'], 'No saved options yet'));
            foreach ([['In stock <script>', 'YES', '7', '1'], ['Empty option', 'ZERO', '0', '1'], ['Paused option', 'OFF', '9', '0'], ['Plenty option', 'PLENTY', '8', '1']] as [$name, $sku, $quantity, $available]) {
                test_assert_same(302, $send('POST', $base . '/1/variants/new', store_variant_draft([
                    'name' => $name, 'sku' => $sku, 'stock_quantity' => $quantity, 'available' => $available,
                ]))['status']);
            }
            $send('POST', '/services/10/store/settings', ['settings_identity' => '1:1:10:20', '_csrf' => 'store-fixture-token', 'revision' => '0', 'low_stock_threshold' => '7']);
            $snapshot = $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            $preview = $send('GET', $base . '/1/preview');
            test_assert_same(200, $preview['status']);
            foreach (['Low stock', 'Out of stock', 'Unavailable', 'In stock &lt;script&gt;', '/variants/1/quote', '/variants/4/quote', 'Available · Stock on hand 8', 'Checkout is not enabled.', '19.90 USD per unit'] as $text) {
                test_assert_true(str_contains($preview['body'], $text), $text);
            }
            test_assert_true(!str_contains($preview['body'], '/variants/2/quote') && !str_contains($preview['body'], '/variants/3/quote'));
            test_assert_true(!str_contains($preview['body'], 'In stock <script>'));
            test_assert_same($snapshot, $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            $send('POST', $base . '/1', store_product_draft(['revision' => '1', 'available' => '0']));
            $disabled = $send('GET', $base . '/1/preview');
            test_assert_true(str_contains($disabled['body'], 'including its options') && !str_contains($disabled['body'], '/variants/1/quote'));
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn());
        });
    },
    'Product option preview pages retain product site and current role scope' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            $send('POST', $base . '/new', store_product_draft());
            for ($i = 1; $i <= 26; $i++) {
                $send('POST', $base . '/1/variants/new', store_variant_draft(['name' => 'Option ' . $i, 'sku' => 'V-' . $i]));
            }
            $send('POST', '/services/11/store/products/new', store_product_draft(['sku' => 'FOREIGN-PRODUCT']));
            $send('POST', '/services/11/store/products/2/variants/new', store_variant_draft(['name' => 'FOREIGN-OPTION-SECRET', 'sku' => 'FOREIGN-VARIANT']));
            $first = $send('GET', $base . '/1/preview');
            test_assert_same(25, substr_count($first['body'], '<li class="store-product-preview__card'));
            test_assert_true(str_contains($first['body'], '/preview?before=2'));
            test_assert_true(!str_contains($first['body'], 'FOREIGN-OPTION-SECRET'));
            $older = $send('GET', $base . '/1/preview?before=2');
            test_assert_same(1, substr_count($older['body'], '<li class="store-product-preview__card'));
            test_assert_true(str_contains($older['body'], 'Newest options'));
            test_assert_true(str_contains($send('GET', $base . '/1/preview?before=1')['body'], 'No older options'));
            test_assert_same(404, $send('GET', '/services/11/store/products/1/preview')['status']);
            test_assert_same(404, $send('GET', $base . '/1/preview', [], 2)['status']);
            // Preserve the pre-existing customer-scoped catalog read contract.
            test_assert_same(200, $send('GET', $base . '/1/preview', [], 1, ['support'])['status']);
            test_assert_same(404, $send('GET', $base . '/1/variants/26/quote', [], 1, ['support'])['status']);
            $db->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_same(404, $send('GET', $base . '/1/preview')['status']);
        });
    },
    'Product preview projects only a strict decorative saved accent' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $send('POST', '/services/10/store/products/new', store_product_draft());
            foreach (['{"accent":"#F0A","business_phone":"PRIVATE-THEME-DATA"}' => '#f0a', '{"accent":"#fff; color:red"}' => '#0d6efd', '{' => '#0d6efd'] as $source => $expected) {
                $db->prepare('UPDATE websites SET theme_json=? WHERE id=20')->execute([$source]);
                $preview = $send('GET', '/services/10/store/products/1/preview');
                test_assert_same(200, $preview['status']);
                test_assert_true(str_contains($preview['body'], 'style="--accent:' . $expected . '"'));
                test_assert_true(!str_contains($preview['body'], 'PRIVATE-THEME-DATA') && !str_contains($preview['body'], 'color:red'));
            }
        });
    },
    'Missing option storage fails closed rather than previewing an empty catalog and recovers on a fresh read' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $send('POST', '/services/10/store/products/new', store_product_draft());
            $db->exec('ALTER TABLE website_store_variants RENAME TO held_options');
            $response = $send('GET', '/services/10/store/products/1/preview');
            test_assert_same(503, $response['status']);
            test_assert_true(!str_contains($response['body'], 'No saved options yet') && !str_contains($response['body'], 'held_options'));
            $db->exec('ALTER TABLE held_options RENAME TO website_store_variants');
            test_assert_same(200, $send('GET', '/services/10/store/products/1/preview')['status']);
        });
    },
];
