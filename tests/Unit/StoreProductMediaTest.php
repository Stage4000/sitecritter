<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

return [
    'Older product forms preserve a saved photo while explicit No photo removes only the binding' => static function (): void {
        with_store_products_fixture(static function ($send, PDO $pdo, $fixture): void {
            $asset = seed_store_product_photo($pdo, $fixture);
            $path = '/services/10/store/products';
            test_assert_same(302, $send('POST', $path . '/new', store_product_draft([
                'image_asset_id' => (string) $asset['id'], 'image_alt_text' => 'Authored image description.',
            ]))['status']);
            test_assert_same(302, $send('POST', $path . '/1', store_product_draft(['revision' => '1', 'name' => 'Later product name']))['status']);
            $row = $pdo->query('SELECT * FROM website_store_products WHERE id=1')->fetch(PDO::FETCH_ASSOC);
            test_assert_same($asset['id'], (int) $row['image_asset_id']);
            test_assert_same('Authored image description.', $row['image_alt_text']);
            test_assert_same('Later product name', $row['name']);
            test_assert_same(2, (int) $row['revision']);
            test_assert_same(302, $send('POST', $path . '/1', store_product_draft(['revision' => '2', 'image_asset_id' => '']))['status']);
            $row = $pdo->query('SELECT image_asset_id,image_alt_text FROM website_store_products WHERE id=1')->fetch(PDO::FETCH_ASSOC);
            test_assert_same(null, $row['image_asset_id']); test_assert_same('', $row['image_alt_text']);
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_assets')->fetchColumn());
            test_assert_true(is_file($asset['disk']));
        });
    },
    'Product photo writes require a body CSRF token and reject structured IDs without side effects' => static function (): void {
        with_store_products_fixture(static function ($send, PDO $pdo, $fixture): void {
            $asset = seed_store_product_photo($pdo, $fixture);
            $fields = store_product_draft(['image_asset_id' => (string) $asset['id']]); unset($fields['_csrf']);
            test_assert_same(422, $send('POST', '/services/10/store/products/new?_csrf=store-fixture-token', $fields)['status']);
            test_assert_same(422, $send('POST', '/services/10/store/products/new', store_product_draft(['image_asset_id' => ['1']]))['status']);
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM website_store_products')->fetchColumn());
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='store.product_draft_saved'")->fetchColumn());
            test_assert_true(is_file($asset['disk']));
        });
    },
    'Corrupt and symlinked product image references do not read or save foreign file contents' => static function (): void {
        with_store_products_fixture(static function ($send, PDO $pdo, $fixture): void {
            $asset = seed_store_product_photo($pdo, $fixture);
            $pdo->prepare('UPDATE website_assets SET public_path=? WHERE id=?')->execute(['//foreign.example.test/secret.png', $asset['id']]);
            $fields = store_product_draft(['image_asset_id' => (string) $asset['id']]);
            $result = $send('POST', '/services/10/store/products/new', $fields);
            test_assert_same(422, $result['status']); test_assert_true(!str_contains($result['body'], 'foreign.example.test'));
            $pdo->prepare('UPDATE website_assets SET public_path=? WHERE id=?')->execute([$asset['public_path'], $asset['id']]);
            unlink($asset['disk']); file_put_contents($fixture->root . '/outside-image.txt', 'private-outside-file-marker');
            symlink($fixture->root . '/outside-image.txt', $asset['disk']);
            $result = $send('POST', '/services/10/store/products/new', $fields);
            test_assert_same(422, $result['status']); test_assert_true(!str_contains($result['body'], 'private-outside-file-marker'));
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM website_store_products')->fetchColumn());
            test_assert_same('private-outside-file-marker', file_get_contents($fixture->root . '/outside-image.txt'));
        });
    },
];
