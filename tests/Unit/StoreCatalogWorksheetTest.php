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
];
