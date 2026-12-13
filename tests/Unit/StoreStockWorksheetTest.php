<?php

declare(strict_types=1);

use App\Services\StoreStockWorksheet;

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

/** @return list<list<string|null>> */
function stock_worksheet_rows(string $csv): array
{
    test_assert_true(str_starts_with($csv, "\xEF\xBB\xBF"));
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, substr($csv, 3)); rewind($stream);
    $rows = [];
    while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) $rows[] = $row;
    fclose($stream);
    foreach ($rows as $row) test_assert_same(14, count($row));
    return $rows;
}

function stock_worksheet_seed(PDO $db, int $count, string $prefix = 'Option'): void
{
    $insert = $db->prepare('INSERT INTO website_store_variants (website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at)
        VALUES(20,1,1,?,?,?,1,NOW(),NOW())');
    $db->beginTransaction();
    try {
        for ($n = 1; $n <= $count; $n++) $insert->execute([$prefix . ' ' . $n, 'OPTION-' . $n, $n]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function stock_worksheet_state(PDO $db): array
{
    $state = [];
    foreach (['website_store_products','website_store_variants','website_store_settings','website_store_checkout_drafts','audit_logs','jobs'] as $table) {
        $state[$table] = $db->query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $state;
}

return [
    'Malformed saved worksheet records fail rather than returning a partial spreadsheet' => static function (): void {
        $valid = ['recordedAt' => '2026-12-13 12:00:00 UTC', 'website' => ['name' => 'Sample site'],
            'product' => ['name' => 'Mug', 'sku' => 'MUG', 'available' => 1], 'lowStockThreshold' => 0,
            'variants' => [['id' => 1, 'name' => 'Blue', 'sku' => 'BLUE', 'available' => 1, 'revision' => 1, 'stock_quantity' => 1]]];
        foreach ([['website' => null], ['product' => 'gone'], ['variants' => null],
            ['variants' => [$valid['variants'][0], false]], ['variants' => [['id' => 1]]]] as $input) {
            test_assert_throws(static fn () => StoreStockWorksheet::render($input + $valid),
                RuntimeException::class, 'Saved inventory could not be verified.');
        }
    },
    'Stock worksheets download all saved matching options across pages without changing state' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $send('POST', '/services/10/store/products/new', store_product_draft());
            stock_worksheet_seed($db, 29);
            $before = stock_worksheet_state($db);
            $reply = $send('GET', '/services/10/store/products/1/variants/stock-count?before=2');
            test_assert_same(200, $reply['status']);
            test_assert_same('text/csv; charset=utf-8', $reply['headers']['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-stock-count-1.csv"', $reply['headers']['Content-Disposition']);
            test_assert_same('private, no-store, max-age=0', $reply['headers']['Cache-Control']);
            test_assert_same('no-referrer', $reply['headers']['Referrer-Policy']);
            test_assert_same('nosniff', $reply['headers']['X-Content-Type-Options']);
            $rows = stock_worksheet_rows($reply['body']);
            test_assert_same(30, count($rows));
            test_assert_same('Variant ID', $rows[0][5]);
            test_assert_same('29', $rows[1][5]); test_assert_same('1', $rows[29][5]);
            test_assert_same('Sample <b>mug</b>', $rows[1][2]);
            test_assert_same(['', ''], array_slice($rows[1], -2));
            test_assert_true(preg_match('/\A[0-9-]{10} [0-9:]{8} UTC\z/', $rows[1][0]) === 1);
            test_assert_same($before, stock_worksheet_state($db));
            test_assert_true(str_contains($reply['body'], "\r\n"));
        });
    },
    'Worksheet statuses and literal name SKU filters agree with saved inventory settings' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture, App\Application $app): void {
            $send('POST', '/services/10/store/products/new', store_product_draft(['available'=>'0']));
            foreach ([['name'=>'Count %_!','sku'=>'LOW','stock_quantity'=>'2'], ['name'=>'Count other','sku'=>'ZERO','stock_quantity'=>'0'],
                ['name'=>'Count hidden','sku'=>'OFF','stock_quantity'=>'2','available'=>'0'], ['name'=>'Count plenty','sku'=>'HIGH','stock_quantity'=>'9']] as $item) {
                $send('POST', '/services/10/store/products/1/variants/new', store_variant_draft($item));
            }
            $app->storeProducts()->saveStockThreshold(1, 10, 0, '2', 1);
            $path = '/services/10/store/products/1/variants/stock-count';
            foreach (['low'=>['LOW','Low stock'], 'out'=>['ZERO','Out of stock'], 'unavailable'=>['OFF','Unavailable']] as $filter=>$expected) {
                $rows = stock_worksheet_rows($send('GET', $path . '?stock=' . $filter . '&q=count')['body']);
                test_assert_same(2, count($rows));
                test_assert_same($expected[0], $rows[1][7]); test_assert_same($expected[1], $rows[1][10]);
                test_assert_same('Unavailable', $rows[1][4]); test_assert_same('2', $rows[1][11]);
            }
            $literal = stock_worksheet_rows($send('GET', $path . '?q=%25_%21')['body']);
            test_assert_same(2, count($literal)); test_assert_same('LOW', $literal[1][7]);
            $app->storeProducts()->saveStockThreshold(1, 10, 1, '0', 1);
            test_assert_same(1, count(stock_worksheet_rows($send('GET', $path . '?stock=low')['body'])));
            test_assert_same(5, count(stock_worksheet_rows($send('GET', $path . '?q=COUNT')['body'])));
        });
    },
    'Worksheet CSV round trips Unicode commas quotes and neutralizes spreadsheet formula prefixes' => static function (): void {
        $context = ['recordedAt'=>'2026-12-03 01:00:00 UTC', 'website'=>['name'=>" =1+1"],
            'product'=>['name'=>'Mug, "crème"', 'sku'=>'MUG-01', 'available'=>1], 'lowStockThreshold'=>0, 'variants'=>[]];
        foreach (['=SUM(1,2)', '+cmd', '-1+2', '@SUM(1)', "\t=1", "\ntext", "\u{00A0}\u{FEFF}=1", 'Björk, "large"', 'Back\\slash'] as $n=>$name) {
            $context['variants'][] = ['id'=>$n+1, 'revision'=>'9007199254740993', 'name'=>$name, 'sku'=>'OPT-' . $n,
                'stock_quantity'=>App\Services\StoreProducts::MAX_STOCK_QUANTITY, 'available'=>1];
        }
        $rows = stock_worksheet_rows(StoreStockWorksheet::render($context));
        test_assert_same("' =1+1", $rows[1][1]); test_assert_same('Mug, "crème"', $rows[1][2]);
        for ($n=1; $n<=7; $n++) test_assert_same("'" . $context['variants'][$n-1]['name'], $rows[$n][6]);
        test_assert_same('Björk, "large"', $rows[8][6]); test_assert_same('Back\\slash', $rows[9][6]);
        test_assert_same('9007199254740993', $rows[1][8]); test_assert_same('2147483647', $rows[1][9]);
    },
    'Empty inventory yields a header-only worksheet and no invented stock rows' => static function (): void {
        with_store_products_fixture(static function (callable $send): void {
            $send('POST', '/services/10/store/products/new', store_product_draft());
            $r = $send('GET', '/services/10/store/products/1/variants/stock-count');
            test_assert_same(200, $r['status']); test_assert_same(1, count(stock_worksheet_rows($r['body'])));
        });
    },
    'Malformed worksheet filters retain a native recovery link and do not become broad downloads' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $send('POST', '/services/10/store/products/new', store_product_draft()); stock_worksheet_seed($db, 1);
            $before = stock_worksheet_state($db);
            foreach (['stock=unknown','stock[]=low','q[]=x','q=' . str_repeat('x',81),'q=line%0Abreak','q=%FF'] as $query) {
                $r = $send('GET', '/services/10/store/products/1/variants/stock-count?' . $query);
                test_assert_same(422, $r['status'], $query); test_assert_true(!isset($r['headers']['Content-Disposition']));
                test_assert_true(str_contains($r['body'], 'Back to variants and stock'));
                test_assert_same('private, no-store, max-age=0', $r['headers']['Cache-Control']);
            }
            test_assert_same($before, stock_worksheet_state($db));
        });
    },
    'Worksheet owner site enrollment and customer role fences protect downloads' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $send('POST', '/services/10/store/products/new', store_product_draft()); stock_worksheet_seed($db, 1);
            $url = '/services/10/store/products/1/variants/stock-count';
            foreach ([[$url,2,['customer'],404], ['/services/11/store/products/1/variants/stock-count',1,['customer'],404],
                [$url,1,['support'],403], [$url,1,['admin','customer'],302], [$url,null,['customer'],302]] as [$path,$customer,$roles,$status]) {
                $r=$send('GET',$path,[],$customer,$roles); test_assert_same($status,$r['status']);
                test_assert_true(!isset($r['headers']['Content-Disposition']));
                test_assert_same('private, no-store, max-age=0',$r['headers']['Cache-Control']);
            }
            foreach (["UPDATE websites SET builder_enrolled=0 WHERE id=20", "UPDATE plans SET builder_enabled=0 WHERE id=1",
                "UPDATE services SET service_type='email' WHERE id=10"] as $sql) {
                $db->beginTransaction(); $db->exec($sql);
                test_assert_same(404,$send('GET',$url)['status']); $db->rollBack();
            }
        });
    },
    'Revoked database actors cannot download even when a stale session advertises customer access' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $send('POST','/services/10/store/products/new',store_product_draft());
            foreach (["UPDATE users SET is_active=0 WHERE id=1", "DELETE FROM user_roles WHERE user_id=1",
                "UPDATE users SET customer_id=2 WHERE id=1", "INSERT INTO user_roles VALUES(1,2)"] as $sql) {
                $db->beginTransaction();$db->exec($sql);
                $r=$send('GET','/services/10/store/products/1/variants/stock-count');
                test_assert_same(403,$r['status']); test_assert_true(!isset($r['headers']['Content-Disposition'])); $db->rollBack();
            }
        });
    },
    'Worksheet cap accepts exactly five thousand rows and refuses a partial oversized export' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $send('POST','/services/10/store/products/new',store_product_draft()); stock_worksheet_seed($db,StoreStockWorksheet::MAX_ROWS);
            $path='/services/10/store/products/1/variants/stock-count';
            $full=$send('GET',$path); test_assert_same(200,$full['status']); test_assert_same(5001,count(stock_worksheet_rows($full['body'])));
            $db->exec("INSERT INTO website_store_variants(website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(20,1,1,'Extra','EXTRA',0,1,NOW(),NOW())");
            $before=stock_worksheet_state($db); $large=$send('GET',$path);
            test_assert_same(422,$large['status']); test_assert_true(str_contains($large['body'],'No partial worksheet'));
            test_assert_true(!isset($large['headers']['Content-Disposition']));
            $narrow=$send('GET',$path.'?q=extra');test_assert_same(200,$narrow['status']);test_assert_same(2,count(stock_worksheet_rows($narrow['body'])));
            test_assert_same($before,stock_worksheet_state($db));
        });
    },
    'Unavailable storage or unverifiable saved counts return private HTML recovery without partial CSV' => static function (): void {
        with_store_products_fixture(static function (callable $send,PDO $db):void {
            $send('POST','/services/10/store/products/new',store_product_draft()); stock_worksheet_seed($db,1);
            $path='/services/10/store/products/1/variants/stock-count';
            foreach (['-1','1.5','2147483648'] as $quantity) {
                $db->prepare('UPDATE website_store_variants SET stock_quantity=?')->execute([$quantity]);
                $r=$send('GET',$path);test_assert_same(503,$r['status']);test_assert_true(!isset($r['headers']['Content-Disposition']));
                test_assert_true(str_contains($r['body'],'No stock was changed'));
            }
            $db->exec('ALTER TABLE website_store_variants RENAME TO held_worksheet_variants');
            $r=$send('GET',$path);test_assert_same(503,$r['status']);test_assert_same('nosniff',$r['headers']['X-Content-Type-Options']);
        });
    },
    'Worksheet entry preserves applied filters but always includes older pages and disables invalid downloads' => static function ():void {
        with_store_products_fixture(static function(callable $send,PDO $db):void {
            $send('POST','/services/10/store/products/new',store_product_draft());stock_worksheet_seed($db,29);
            $url='/services/10/store/products/1/variants';
            $r=$send('GET',$url.'?before=3&stock=low&q=Option');
            test_assert_same(200,$r['status']);
            test_assert_true(str_contains($r['body'],'href="'.$url.'/stock-count?stock=low&amp;q=Option"'));
            test_assert_true(str_contains($r['body'],'Your saved stock stays unchanged'));
            $bad=$send('GET',$url.'?stock=bad');test_assert_same(422,$bad['status']);
            test_assert_true(!str_contains($bad['body'],'/stock-count'));
            test_assert_true(str_contains($bad['body'],'Correct the filters'));
        });
    },
];
