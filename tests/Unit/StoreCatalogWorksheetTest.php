<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

return [
    'Catalog CSV includes saved drafts across pages and neutralizes spreadsheet formulas' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $db->exec("INSERT INTO website_store_products (website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES (20,1,'=SUM(1,1)','@CSV','','10.00',1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)");
            $insert = $db->prepare("INSERT INTO website_store_products (website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES (20,1,?,?, '', '12.00',1,NOW(),NOW())");
            for ($i=0; $i<30; $i++) $insert->execute(['Item ' . $i, 'SKU-' . $i]);
            $reply = $send('GET', '/services/10/store/products/catalog.csv');
            test_assert_same(200, $reply['status']);
            test_assert_same('text/csv; charset=utf-8', $reply['headers']['Content-Type']);
            test_assert_same('private, no-store, max-age=0', $reply['headers']['Cache-Control']);
            test_assert_true(str_contains($reply['body'], "'=SUM(1,1)"));
            test_assert_true(str_contains($reply['body'], "'@CSV"));
            $stream = fopen('php://temp', 'w+');
            fwrite($stream, substr($reply['body'], 3)); rewind($stream);
            $count=0;
            while (($row=fgetcsv($stream, 0, ',', '"', '')) !== false) { test_assert_same(8, count($row)); $count++; }
            fclose($stream);
            test_assert_same(32, $count);
            $listing = $send('GET', '/services/10/store/products?q=SKU-2&availability=available');
            test_assert_same(200, $listing['status']);
            test_assert_true(str_contains($listing['body'], '/services/10/store/products/catalog.csv?q=SKU-2&amp;availability=available'));
            $filtered = $send('GET', '/services/10/store/products/catalog.csv?q=SKU-2');
            test_assert_same(200, $filtered['status']);
            test_assert_true(!str_contains($filtered['body'], 'SKU-19'));
            $other = $send('GET', '/services/12/store/products/catalog.csv');
            test_assert_same(404, $other['status']);
            $invalid = $send('GET', '/services/10/store/products/catalog.csv?availability=bogus');
            test_assert_same(422, $invalid['status']);
        });
    },
    'Product option stock filtering uses current available options and the same scope for pages and export' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $db->exec("INSERT INTO website_store_settings(website_id,revision,low_stock_threshold,updated_at) VALUES(20,1,3,NOW())");
            $add = $db->prepare("INSERT INTO website_store_products(website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES(20,1,?,?,'','12.00',?,NOW(),NOW())");
            $option = $db->prepare("INSERT INTO website_store_variants(website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(20,?,1,'Fixture option',?,?,?,NOW(),NOW())");
            for ($i = 1; $i <= 26; $i++) {
                $add->execute(['Stock match ' . $i, 'LOW-' . $i, 1]);
                $option->execute([(int) $db->lastInsertId(), 'OPTION-LOW-' . $i, 3, 1]);
            }
            foreach ([
                ['No recorded stock', 'NO-STOCK', null, 1, 1],
                ['Healthy option', 'HEALTHY', 4, 1, 1],
                ['Hidden zero option', 'HIDDEN-ZERO', 0, 0, 1],
                ['Sold out option', 'SOLD-OUT', 0, 1, 1],
                ['Unavailable draft', 'DRAFT-OFF', 1, 1, 0],
            ] as [$name, $sku, $count, $optionAvailable, $draftAvailable]) {
                $add->execute([$name, $sku, $draftAvailable]);
                if ($count !== null) {
                    $option->execute([(int) $db->lastInsertId(), 'OPTION-' . $sku, $count, $optionAvailable]);
                }
            }
            $path = '/services/10/store/products';
            $filters = '?availability=available&option_stock=low';
            $page = $send('GET', $path . $filters);
            test_assert_same(200, $page['status']);
            test_assert_true(str_contains($page['body'], 'Stock match 26'));
            test_assert_true(str_contains($page['body'], 'option_stock=low&amp;before=2'));
            test_assert_true(!str_contains($page['body'], 'LOW-1</div>'));
            test_assert_true(!str_contains($page['body'], 'DRAFT-OFF'));
            $older = $send('GET', $path . $filters . '&before=2');
            test_assert_true(str_contains($older['body'], 'LOW-1</div>'));
            test_assert_true(!str_contains($older['body'], 'LOW-2</div>'));
            $lowCsv = $send('GET', $path . '/catalog.csv' . $filters);
            test_assert_same(200, $lowCsv['status']);
            test_assert_same(27, substr_count($lowCsv['body'], "\n"));
            test_assert_true(str_contains($lowCsv['body'], 'LOW-1,'));
            test_assert_true(!str_contains($lowCsv['body'], 'HEALTHY'));
            test_assert_true(!str_contains($lowCsv['body'], 'DRAFT-OFF'));
            $outCsv = $send('GET', $path . '/catalog.csv?option_stock=out');
            test_assert_same(200, $outCsv['status']);
            test_assert_true(str_contains($outCsv['body'], 'SOLD-OUT'));
            test_assert_true(!str_contains($outCsv['body'], 'HIDDEN-ZERO'));
            test_assert_true(!str_contains($outCsv['body'], 'NO-STOCK'));
            test_assert_same(404, $send('GET', '/services/12/store/products/catalog.csv?option_stock=out')['status']);
            test_assert_same(422, $send('GET', $path . '/catalog.csv?option_stock=other')['status']);
            test_assert_same(422, $send('GET', $path . '?option_stock%5B%5D=low')['status']);
            $db->exec('UPDATE website_store_settings SET low_stock_threshold=0 WHERE website_id=20');
            test_assert_true(str_contains($send('GET', $path . '?option_stock=low')['body'], 'No matching drafts'));
        });
    },
];
