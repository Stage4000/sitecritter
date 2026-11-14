<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

/** @return array<string,string> */
function store_variant_draft(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Blue <b>glaze</b>', 'sku' => 'mug-blue', 'stock_quantity' => '7', 'available' => '1',
        '_csrf' => 'store-fixture-token', 'revision' => '0',
    ];
}

return [
    'Product owners follow the normal menu to add a variant and record its stock and availability' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $product = '/services/10/store/products/1';
            $variants = $product . '/variants';
            test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
            test_assert_true(str_contains($send('GET', $product)['body'], 'href="' . $variants . '"'));
            test_assert_true(str_contains($send('GET', $variants)['body'], 'No variants yet'));
            $new = $send('GET', $variants . '/new');
            test_assert_same(200, $new['status']);
            test_assert_true(str_contains($new['body'], 'Stock on hand') && str_contains($new['body'], 'name="_csrf"'));
            $saved = $send('POST', $variants . '/new', store_variant_draft(['stock_quantity' => '0007']));
            test_assert_same(302, $saved['status']);
            test_assert_same($variants . '/1', $saved['headers']['Location']);
            $list = $send('GET', $variants)['body'];
            test_assert_true(str_contains($list, 'Blue &lt;b&gt;glaze&lt;/b&gt;') && !str_contains($list, 'Blue <b>glaze</b>'));
            test_assert_true(str_contains($list, '19.90 USD per variant') && str_contains($list, 'Stock on hand 7'));
            test_assert_true(str_contains($list, '>Available<'));
            test_assert_same(302, $send('POST', $variants . '/1', store_variant_draft(['revision' => '1', 'stock_quantity' => '0']))['status']);
            test_assert_true(str_contains($send('GET', $variants)['body'], 'Out of stock'));
            test_assert_same(302, $send('POST', $variants . '/1', store_variant_draft(['revision' => '2', 'stock_quantity' => '5', 'available' => '0']))['status']);
            test_assert_true(str_contains($send('GET', $variants)['body'], '>Unavailable<'));
            $entries = $db->query("SELECT context_json FROM audit_logs WHERE action = 'store.variant_draft_saved' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
            test_assert_same([null, 7, 0], array_map(static fn (string $entry): ?int => json_decode($entry, true)['previous_stock_quantity'], $entries));
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
        });
    },
    'Variants share site-local SKU uniqueness with products and accept bounded whole quantities' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            $variants = $base . '/1/variants';
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft())['status']);
            foreach (['-1', '1.2', '1e2', '2147483648', ''] as $quantity) {
                test_assert_same(422, $send('POST', $variants . '/new', store_variant_draft(['stock_quantity' => $quantity]))['status']);
            }
            test_assert_same(422, $send('POST', $variants . '/new', store_variant_draft(['_csrf' => 'invalid']))['status']);
            test_assert_same(422, $send('POST', $variants . '/new', store_variant_draft(['sku' => 'MUG-01']))['status']);
            test_assert_same(302, $send('POST', $variants . '/new', store_variant_draft(['stock_quantity' => '2147483647']))['status']);
            test_assert_same(422, $send('POST', $variants . '/new', store_variant_draft(['sku' => 'MUG-BLUE']))['status']);
            test_assert_same(422, $send('POST', $base . '/new', store_product_draft(['sku' => 'mug-blue']))['status']);
            test_assert_same(422, $send('POST', $base . '/1', store_product_draft(['sku' => 'mug-blue', 'revision' => '1']))['status']);
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft(['sku' => 'second-product']))['status']);
            test_assert_same(422, $send('POST', $base . '/2/variants/new', store_variant_draft())['status']);
            test_assert_same(302, $send('POST', '/services/11/store/products/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', '/services/11/store/products/3/variants/new', store_variant_draft())['status']);
            test_assert_same(2147483647, (int) $db->query('SELECT stock_quantity FROM website_store_variants WHERE id = 1')->fetchColumn());
            test_assert_same(2, (int) $db->query('SELECT COUNT(*) FROM website_store_variants')->fetchColumn());
        });
    },
    'Stock edits reject stale revisions and foreign product or website IDs and roll back failing audit writes' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            $variants = $base . '/1/variants';
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft(['sku' => 'second-product']))['status']);
            test_assert_same(302, $send('POST', $variants . '/new', store_variant_draft())['status']);
            test_assert_same(302, $send('POST', '/services/11/store/products/new', store_product_draft())['status']);
            foreach ([
                ['GET', $variants . '/1', [], 2],
                ['POST', $variants . '/1', store_variant_draft(['revision' => '1']), 2],
                ['GET', $base . '/2/variants/1', [], 1],
                ['POST', '/services/11/store/products/3/variants/1', store_variant_draft(['revision' => '1']), 1],
            ] as [$method, $path, $fields, $customer]) {
                $result = $send($method, $path, $fields, $customer);
                test_assert_same(404, $result['status']);
                test_assert_true(!str_contains($result['body'], 'MUG-BLUE'));
            }
            $stale = $send('POST', $variants . '/1', store_variant_draft(['stock_quantity' => '11']));
            test_assert_same(409, $stale['status']);
            test_assert_true(str_contains($stale['body'], 'name="stock_quantity" value="11"') && !str_contains($stale['body'], '>Save variant draft<'));
            $db->exec("CREATE TRIGGER reject_variant_fixture_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'stock-fixture-failure'); END");
            $failed = $send('POST', $variants . '/1', store_variant_draft(['stock_quantity' => '11', 'revision' => '1']));
            test_assert_same(503, $failed['status']);
            test_assert_true(!str_contains($failed['body'], 'stock-fixture-failure'));
            test_assert_same(7, (int) $db->query('SELECT stock_quantity FROM website_store_variants WHERE id = 1')->fetchColumn());
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'store.variant_draft_saved'")->fetchColumn());
            test_assert_throws(static fn () => $db->exec('UPDATE website_store_variants SET website_id = 21 WHERE id = 1'), PDOException::class);
        });
    },
];
