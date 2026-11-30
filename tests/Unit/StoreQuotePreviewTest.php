<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

return [
    'Saved quote presentation keeps immutable amounts and only a safe current site accent without writes' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $product='/services/10/store/products/1';$quote='/services/10/store/quotes/1';
            $send('POST','/services/10/store/products/new',store_product_draft(['name'=>'Recorded <script> mug']));
            $send('POST',$product.'/variants/new',store_variant_draft(['name'=>'Recorded <script> option']));
            $fields=['_csrf'=>'store-fixture-token','operation_key'=>str_repeat('a',64),
                'product_revision'=>'1','variant_revision'=>'1','quantity'=>'2'];
            test_assert_same(302,$send('POST',$product.'/variants/1/quote',$fields)['status']);
            $saved=$db->query('SELECT * FROM website_store_checkout_drafts')->fetchAll(PDO::FETCH_ASSOC);
            $send('POST',$product,store_product_draft(['revision'=>'1','name'=>'Changed current product','price'=>'99','available'=>'0']));
            $send('POST',$product.'/variants/1',store_variant_draft(['revision'=>'1','name'=>'Changed option','stock_quantity'=>'0']));
            foreach (['{"accent":"#F0A","business_phone":"PRIVATE-THEME-DATA"}'=>'#f0a',
                '{"accent":"#fff; background:url(https://attacker.test)"}'=>'#0d6efd','{'=>'#0d6efd'] as $theme=>$accent) {
                $db->prepare('UPDATE websites SET theme_json=? WHERE id=20')->execute([$theme]);
                $before=$db->query('SELECT total_changes()')->fetchColumn();
                for ($i=0;$i<2;$i++) {
                    $response=$send('GET',$quote);
                    test_assert_same(200,$response['status']);
                    $html=$response['body'];
                    foreach (['Private quote preview — not published.','Recorded &lt;script&gt; mug',
                        'Recorded &lt;script&gt; option','39.80 USD','19.90 USD','No stock is reserved',
                        'Taxes, delivery and a final checkout total are not calculated','--store-quote-accent:'.$accent] as $text) {
                        test_assert_true(str_contains($html,$text),$text);
                    }
                    test_assert_true(!str_contains($html,'PRIVATE-THEME-DATA') && !str_contains($html,'<script> mug'));
                    test_assert_true(!str_contains($html,'99.00 USD'));
                    $dom=new DOMDocument();@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
                    test_assert_same(0,$xpath->query("//*[contains(concat(' ',normalize-space(@class),' '),' store-quote-preview ')]//form")->length);
                }
                test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
                test_assert_same($saved,$db->query('SELECT * FROM website_store_checkout_drafts')->fetchAll(PDO::FETCH_ASSOC));
            }
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            test_assert_same(['.','..'],scandir($fixture->root.'/published'));
        });
    },
    'Quote preview retains tenant role eligibility and unavailable recovery boundaries' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $quotes='/services/10/store/quotes';$product='/services/10/store/products/1';
            test_assert_true(str_contains($send('GET',$quotes)['body'],'No saved quotes yet'));
            $send('POST','/services/10/store/products/new',store_product_draft());
            $send('POST',$product.'/quote',['_csrf'=>'store-fixture-token','operation_key'=>str_repeat('b',64),
                'product_revision'=>'1','quantity'=>'1']);
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            test_assert_same(404,$send('GET','/services/11/store/quotes/1')['status']);
            test_assert_same(404,$send('GET',$quotes.'/1',[],2)['status']);
            test_assert_same(404,$send('GET',$quotes.'/1',[],1,['support'])['status']);
            test_assert_same('/login',$send('GET',$quotes.'/1',[],null)['headers']['Location']);
            test_assert_same('/admin',$send('GET',$quotes.'/1',[],1,['admin'])['headers']['Location']);
            test_assert_same(404,$send('GET',$quotes.'/999')['status']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            $db->exec('ALTER TABLE website_store_checkout_drafts RENAME TO held_quote_preview');
            $failed=$send('GET',$quotes.'/1');
            test_assert_same(503,$failed['status']);
            test_assert_true(str_contains($failed['body'],'Products unavailable') && !str_contains($failed['body'],'held_quote_preview'));
            $db->exec('ALTER TABLE held_quote_preview RENAME TO website_store_checkout_drafts');
            test_assert_same(200,$send('GET',$quotes.'/1')['status']);
            $db->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_same(404,$send('GET',$quotes.'/1')['status']);
        });
    },
    'Product drafts link to saved quote previews in a separate tab without changing save controls' => static function (): void {
        with_store_products_fixture(static function (callable $send): void {
            $html=$send('GET','/services/10/store/products/new')['body'];
            test_assert_true(str_contains($html,'target="_blank" rel="noopener" href="/services/10/store/quotes">Preview saved quotes (new tab)'));
            test_assert_true(str_contains($html,'data-store-draft') && str_contains($html,'>Save draft<'));
            test_assert_true(str_contains($html,'your unsaved edits stay here'));
        });
    },
];
