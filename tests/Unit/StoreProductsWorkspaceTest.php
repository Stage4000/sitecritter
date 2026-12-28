<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

return [
    'Variant stock triage filters before pagination and stays on the owned product' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $products = '/services/10/store/products';
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            $variants = $products . '/1/variants';
            for ($i = 1; $i <= 27; $i++) {
                $stock = $i === 1 ? '0' : ($i === 2 ? '3' : '8');
                test_assert_same(302, $send('POST', $variants . '/new', store_variant_draft([
                    'name' => 'Option ' . $i, 'sku' => 'OPTION-' . $i, 'stock_quantity' => $stock, 'available' => '1',
                ]))['status']);
            }
            test_assert_same(302, $send('POST', $variants . '/new', store_variant_draft([
                'name' => 'Disabled option', 'sku' => 'DISABLED', 'stock_quantity' => '0', 'available' => '0',
            ]))['status']);
            $db->exec('INSERT INTO website_store_settings (website_id, revision, low_stock_threshold, updated_at) VALUES (20,1,5,CURRENT_TIMESTAMP)');
            $before = $db->query('SELECT id,stock_quantity,available FROM website_store_variants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $out = $send('GET', $variants . '?stock=out');
            test_assert_same(200, $out['status']);
            test_assert_true(str_contains($out['body'], 'Option 1') && !str_contains($out['body'], 'Disabled option'), 'stock assertion 1');
            test_assert_true(str_contains($out['body'], $variants . '/1?stock=out'), 'stock assertion 2');
            $low = $send('GET', $variants . '?stock=low');
            test_assert_true(str_contains($low['body'], 'Option 2') && !str_contains($low['body'], 'Option 1'), 'stock assertion 3');
            $disabled = $send('GET', $variants . '?stock=unavailable');
            test_assert_true(str_contains($disabled['body'], 'Disabled option') && !str_contains($disabled['body'], 'Option 1'), 'stock assertion 4');
            $edit = $send('GET', $variants . '/2?stock=low');
            test_assert_true(str_contains($edit['body'], 'href="' . $variants . '?stock=low"'));
            $all = $send('GET', $variants);
            test_assert_true(str_contains($all['body'], 'before=4'), 'Filtered list should retain the latest-page cursor.');
            $searched = $send('GET', $variants . '?q=option-2&stock=low');
            test_assert_same(200, $searched['status']);
            test_assert_true(str_contains($searched['body'], 'Option 2') && !str_contains($searched['body'], 'Option 1'));
            test_assert_true(str_contains($searched['body'], $variants . '/2?stock=low&amp;q=option-2'));
            $searchedEdit = $send('GET', $variants . '/2?stock=low&q=option-2');
            test_assert_true(str_contains($searchedEdit['body'], 'href="' . $variants . '?stock=low&amp;q=option-2"'));
            $literal = $send('GET', $variants . '?q=option%25');
            test_assert_true(str_contains($literal['body'], 'No matching variants'));
            foreach (['q%5B%5D=blue', 'stock%5B%5D=low', 'q=Option&stock=invalid&before=99',
                'q=' . str_repeat('a',81), 'q=%0AOption'] as $invalidQuery) {
                $rejected=$send('GET', $variants . '?' . $invalidQuery);
                test_assert_same(422,$rejected['status']);
                test_assert_true(str_contains($rejected['body'],'Correct the variant filters'));
                test_assert_true(!str_contains($rejected['body'],'Option 27'));
                test_assert_true(!str_contains($rejected['body'],'Disabled option'));
                test_assert_true(!str_contains($rejected['body'],'Older variants'));
                test_assert_true(!str_contains($rejected['body'],'Download stock count worksheet (CSV)'));
            }
            test_assert_same(404, $send('GET', $variants . '?q=Option', [], 2)['status']);
            test_assert_same(404, $send('GET', $variants . '?stock=out', [], 2)['status']);
            test_assert_same($before, $db->query('SELECT id,stock_quantity,available FROM website_store_variants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        });
    },
    'Product draft availability filters before paging, with search, and never changes saved state' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            for ($i = 1; $i <= 26; $i++) {
                test_assert_same(302, $send('POST', $base . '/new', store_product_draft([
                    'sku' => 'DRAFT-' . $i, 'name' => 'Available sample ' . $i, 'available' => '1',
                ]))['status']);
            }
            foreach ([[$base, 'DRAFT-HIDDEN', 'Unavailable sample', '0'], [$base, 'OTHER-SKU', 'Different row', '1'],
                ['/services/11/store/products', 'DRAFT-FOREIGN', 'Other site row', '1']] as [$path, $sku, $name, $available]) {
                test_assert_same(302, $send('POST', $path . '/new', store_product_draft(compact('sku', 'name', 'available')))['status']);
            }
            $before = $db->query('SELECT id,revision,available FROM website_store_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $first = $send('GET', $base . '?q=draft&availability=available');
            test_assert_same(200, $first['status']);
            test_assert_true(str_contains($first['body'], 'q=draft&amp;availability=available&amp;before=2'));
            test_assert_true(!str_contains($first['body'], 'DRAFT-HIDDEN') && !str_contains($first['body'], 'OTHER-SKU') && !str_contains($first['body'], 'DRAFT-FOREIGN'));
            test_assert_true(str_contains($first['body'], 'Availability setting: Available'));
            test_assert_true(str_contains($first['body'], 'href="' . $base . '?availability=available">Clear search'));
            test_assert_true(str_contains($first['body'], 'href="' . $base . '?q=draft">Clear availability filter'));
            $older = $send('GET', $base . '?q=draft&availability=available&before=2');
            test_assert_true(str_contains($older['body'], 'DRAFT-1') && !str_contains($older['body'], 'DRAFT-2'));
            test_assert_true(str_contains($older['body'], 'href="' . $base . '?q=draft&amp;availability=available">Newest drafts'));
            $disabled = $send('GET', $base . '?availability=unavailable');
            test_assert_true(str_contains($disabled['body'], 'DRAFT-HIDDEN') && str_contains($disabled['body'], 'Availability setting: Unavailable'));
            test_assert_true(str_contains($send('GET', $base . '?q=OTHER&availability=unavailable')['body'], 'No matching drafts'));
            foreach (['availability=stock', 'availability%5B%5D=available', 'q%5B%5D=sample',
                'q=sample&option_stock=invalid&before=99', 'q=' . str_repeat('a',81), 'q=%0Asample'] as $query) {
                $rejected=$send('GET', $base . '?' . $query);
                test_assert_same(422, $rejected['status']);
                test_assert_true(str_contains($rejected['body'],'Correct the product filters'));
                test_assert_true(!str_contains($rejected['body'],'Unavailable sample'));
                test_assert_true(!str_contains($rejected['body'],'Available sample 26'));
                test_assert_true(!str_contains($rejected['body'],'Older drafts'));
                test_assert_true(!str_contains($rejected['body'],'Download matching product drafts (CSV)'));
            }
            test_assert_same(404, $send('GET', $base . '?availability=available', [], 2)['status']);
            test_assert_same($before, $db->query('SELECT id,revision,available FROM website_store_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        });
    },
    'Editor return state accepts only bounded filters and stays on the authorized site' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft())['status']);
            $before = $db->query('SELECT id,revision FROM website_store_products')->fetchAll(PDO::FETCH_ASSOC);
            $suffix = '?q=MUG&amp;availability=available&amp;before=2';
            $edit = $send('GET', $base . '/1?q=MUG&availability=available&before=2&return=%2Fservices%2F11%2Fstore%2Fproducts');
            test_assert_same(200, $edit['status']);
            test_assert_true(str_contains($edit['body'], 'href="' . $base . $suffix . '">Back to filtered products'));
            test_assert_true(str_contains($edit['body'], 'method="post" action="' . $base . '/1' . $suffix . '"'));
            foreach (['', '?return=https%3A%2F%2Fexample.invalid%2F', '?q%5B%5D=MUG', '?q=' . str_repeat('a', 81),
                '?q=%0AMUG', '?q=MUG&availability=stock', '?q=MUG&before=999999999999999999999999999999',
                '?q=MUG&before%5B%5D=2'] as $query) {
                $plain = $send('GET', $base . '/1' . $query);
                test_assert_same(200, $plain['status']);
                test_assert_true(str_contains($plain['body'], 'href="' . $base . '">Back to products'));
            }
            $olderOnly = $send('GET', $base . '/1?before=2');
            test_assert_true(str_contains($olderOnly['body'], 'href="' . $base . '?before=2">Back to older products'));
            test_assert_same(404, $send('GET', $base . '/1?q=MUG&before=2', [], 2)['status']);
            test_assert_same(404, $send('GET', '/services/11/store/products/1?q=MUG&before=2')['status']);
            test_assert_same($before, $db->query('SELECT id,revision FROM website_store_products')->fetchAll(PDO::FETCH_ASSOC));
            $saved = $send('POST', $base . '/1?q=MUG&availability=available&before=2',
                store_product_draft(['name' => 'Updated draft', 'revision' => '1']));
            test_assert_same(302, $saved['status']);
            test_assert_same($base . '/1?q=MUG&availability=available&before=2', $saved['headers']['Location']);
        });
    },
    'Product draft search preserves site scope and filters before paging' => static function (): void {
        with_store_products_fixture(static function (callable $send): void {
            $base = '/services/10/store/products';
            for ($i = 1; $i <= 26; $i++) {
                test_assert_same(302, $send('POST', $base . '/new', store_product_draft([
                    'sku' => 'MATCH-' . $i, 'name' => 'Matching item ' . $i,
                ]))['status']);
            }
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft(['sku' => 'OTHER', 'name' => 'Last shown unfiltered']))['status']);
            test_assert_same(302, $send('POST', '/services/11/store/products/new', store_product_draft([
                'sku' => 'MATCH-SECRET', 'name' => 'Another website matching item',
            ]))['status']);
            $first = $send('GET', $base . '?q=match');
            test_assert_same(200, $first['status']);
            test_assert_true(str_contains($first['body'], 'q=match&amp;before=2'));
            test_assert_true(!str_contains($first['body'], 'Another website matching item') && !str_contains($first['body'], 'Last shown unfiltered'));
            $older = $send('GET', $base . '?q=match&before=2');
            test_assert_true(str_contains($older['body'], 'MATCH-1') && !str_contains($older['body'], 'MATCH-2'));
            test_assert_true(str_contains($older['body'], 'href="' . $base . '?q=match">Newest drafts'));
            foreach (['%25', '%5F', '%21'] as $literal) {
                test_assert_true(str_contains($send('GET', $base . '?q=' . $literal)['body'], 'No matching drafts'));
            }
            test_assert_same(422, $send('GET', $base . '?q%5B%5D=match')['status']);
            test_assert_same(404, $send('GET', $base . '?q=match', [], 2)['status']);
        });
    },
    'Website overview leads to a private product draft list, save, edit and preview' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base = '/services/10/store/products';
            $overview = $send('GET', '/services/10');
            test_assert_same(200, $overview['status']);
            test_assert_true(str_contains($overview['body'], 'href="' . $base . '"'));
            $request = $send('GET', $base);
            test_assert_same(200, $request['status']);
            test_assert_true(str_contains($request['body'], 'No product drafts yet'));
            $form = $send('GET', $base . '/new');
            test_assert_true(str_contains($form['body'], 'Price in USD') && str_contains($form['body'], 'name="_csrf"'));

            $created = $send('POST', $base . '/new', store_product_draft());
            test_assert_same(302, $created['status']);
            test_assert_same($base . '/1', $created['headers']['Location']);
            $list = $send('GET', $base);
            test_assert_true(str_contains($list['body'], 'Sample &lt;b&gt;mug&lt;/b&gt;') && str_contains($list['body'], '19.90 USD'));
            $updated = $send('POST', $base . '/1', store_product_draft([
                'revision' => '1', 'price' => '29.03', 'available' => '0',
            ]));
            test_assert_same(302, $updated['status']);
            $preview = $send('GET', $base . '/1/preview');
            test_assert_same(200, $preview['status']);
            test_assert_true(str_contains($preview['body'], 'Product draft preview') && str_contains($preview['body'], '29.03 USD'));
            test_assert_true(str_contains($preview['body'], 'Unavailable') && str_contains($preview['body'], "First line\nSecond line"));
            test_assert_true(!str_contains($preview['body'], 'Sample <b>mug</b>') && !str_contains($preview['body'], 'Add to cart'));
            test_assert_same(2, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'store.product_draft_saved'")->fetchColumn());
            test_assert_same('draft', $db->query('SELECT publish_status FROM websites WHERE id = 20')->fetchColumn());
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
        });
    },
    'Draft reads and writes are isolated by website and current customer' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft())['status']);
            foreach ([
                ['GET', $base . '/1', [], 2],
                ['GET', $base . '/1/preview', [], 2],
                ['GET', '/services/11/store/products/1', [], 1],
                ['POST', '/services/11/store/products/1', store_product_draft(['revision' => '1']), 1],
                ['POST', $base . '/1', store_product_draft(['revision' => '1']), 2],
            ] as [$method, $path, $fields, $customer]) {
                $denied = $send($method, $path, $fields, $customer);
                test_assert_same(404, $denied['status']);
                test_assert_true(!str_contains($denied['body'], 'Sample &lt;b&gt;mug&lt;/b&gt;'));
            }
            test_assert_same('/login', $send('GET', $base, [], null)['headers']['Location']);
            $db->exec('UPDATE websites SET builder_enrolled = 0 WHERE id = 20');
            test_assert_same(404, $send('GET', $base)['status']);
            test_assert_same(1, (int) $db->query('SELECT revision FROM website_store_products')->fetchColumn());
            test_assert_same(302, $send('POST', '/services/11/store/products/new', store_product_draft())['status']);
            test_assert_same(2, (int) $db->query('SELECT COUNT(*) FROM website_store_products')->fetchColumn());
        });
    },
    'Invalid prices, reused site SKUs, stale edits and uncertain writes preserve the saved draft' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $base = '/services/10/store/products';
            foreach (['19.999', '-1', '1e3', '999999999.00', '19,99'] as $price) {
                test_assert_same(422, $send('POST', $base . '/new', store_product_draft(['price' => $price]))['status']);
            }
            test_assert_same(422, $send('POST', $base . '/new', store_product_draft(['_csrf' => 'bad']))['status']);
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_store_products')->fetchColumn());
            test_assert_same(302, $send('POST', $base . '/new', store_product_draft())['status']);
            test_assert_same(422, $send('POST', $base . '/new', store_product_draft(['sku' => 'MUG-01']))['status']);
            $unsaved = store_product_draft(['revision' => '0', 'name' => 'Keep my unsaved name']);
            $conflict = $send('POST', $base . '/1', $unsaved);
            test_assert_same(409, $conflict['status']);
            test_assert_true(str_contains($conflict['body'], 'Keep my unsaved name') && str_contains($conflict['body'], 'Open saved product draft (new tab)'));
            test_assert_true(!str_contains($conflict['body'], '>Save draft<'));
            $db->exec("CREATE TRIGGER reject_store_fixture_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'fixture-audit'); END");
            $failed = $send('POST', $base . '/1', ['revision' => '1'] + $unsaved);
            test_assert_same(503, $failed['status']);
            test_assert_true(str_contains($failed['body'], 'Keep my unsaved name') && !str_contains($failed['body'], 'fixture-audit'));
            test_assert_true(!str_contains($failed['body'], '>Save draft<'));
            test_assert_same('Sample <b>mug</b>', $db->query('SELECT name FROM website_store_products WHERE id = 1')->fetchColumn());
            test_assert_same(1, (int) $db->query('SELECT revision FROM website_store_products WHERE id = 1')->fetchColumn());
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'store.product_draft_saved'")->fetchColumn());
        });
    },
    'Product, variant and settings saves require a current active Store customer' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $store = '/services/10/store';
            $products = $store . '/products';
            $variants = $products . '/1/variants';
            $settings = $store . '/settings';
            $threshold = ['settings_identity' => '1:1:10:20', 'low_stock_threshold' => '5', 'revision' => '0', '_csrf' => 'store-fixture-token'];
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $variants . '/new', store_variant_draft())['status']);
            test_assert_same(302, $send('POST', $settings, $threshold)['status']);

            $writes = [
                [$products . '/new', store_product_draft(['sku' => 'new-product'])],
                [$products . '/1', store_product_draft(['revision' => '1', 'name' => 'Updated product'])],
                [$variants . '/new', store_variant_draft(['sku' => 'new-variant'])],
                [$variants . '/1', store_variant_draft(['revision' => '1', 'stock_quantity' => '9'])],
                [$settings, ['low_stock_threshold' => '8', 'revision' => '1'] + $threshold],
            ];
            foreach ([
                ['DELETE FROM user_roles WHERE user_id = 1', 'INSERT INTO user_roles VALUES (1,1)'],
                ['INSERT INTO user_roles VALUES (1,2)', 'DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2'],
                ['UPDATE users SET is_active = 0 WHERE id = 1', 'UPDATE users SET is_active = 1 WHERE id = 1'],
                ['UPDATE users SET customer_id = 2 WHERE id = 1', 'UPDATE users SET customer_id = 1 WHERE id = 1'],
            ] as [$revoke, $restore]) {
                // Keep the route's auth snapshot intact while changing the current database authority.
                $db->exec($revoke);
                foreach ($writes as [$route, $fields]) {
                    $denied = $send('POST', $route, $fields);
                    test_assert_same(403, $denied['status']);
                    test_assert_true(str_contains($denied['body'], 'Your website permissions may have changed.'));
                    test_assert_true(!str_contains($denied['body'], 'Sample &lt;b&gt;mug&lt;/b&gt;') && !str_contains($denied['body'], 'action="' . $route . '"'));
                    test_assert_true(!isset($denied['headers']['Location']));
                }
                $db->exec($restore);
            }
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_store_products')->fetchColumn());
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_store_variants')->fetchColumn());
            foreach (['website_store_products', 'website_store_variants', 'website_store_settings'] as $table) {
                test_assert_same(1, (int) $db->query('SELECT revision FROM ' . $table)->fetchColumn());
            }
            test_assert_same(3, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'store.%'")->fetchColumn());

            test_assert_same(200, $send('GET', $products . '/1', [], 1, ['support'])['status']);
            test_assert_same('/admin', $send('GET', $products . '/1', [], 1, ['admin', 'customer'])['headers']['Location']);
            foreach ($writes as [$route, $fields]) {
                test_assert_same(302, $send('POST', $route, $fields)['status']);
            }
            test_assert_same(8, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'store.%'")->fetchColumn());
        });
    },
];
