<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

/** @return array<string,string> */
function store_quote_fields(array $overrides = []): array
{
    return $overrides + [
        '_csrf' => 'store-fixture-token', 'operation_key' => str_repeat('a', 64), 'product_revision' => '1', 'quantity' => '3',
    ];
}

return [
    'store quote retries only retain the canonical operation key' => static function (): void {
        $key = str_repeat('a1', 32);
        test_assert_same($key, App\Services\StoreCheckoutDrafts::validOperationKey($key));
        foreach (['', strtoupper($key), substr($key, 1), str_repeat('g', 64), [$key], null] as $value) {
            test_assert_same(null, App\Services\StoreCheckoutDrafts::validOperationKey($value));
        }
    },
    'Owners step back through filtered saved quote pages with stable cursors and scoped descending results' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $quotes='/services/10/store/quotes';
            test_assert_same(302,$send('POST','/services/10/store/products/new',store_product_draft())['status']);
            $seed=$db->prepare('INSERT INTO website_store_checkout_drafts
                (id,website_id,customer_id,operation_key_hash,request_hash,product_id,product_revision,product_name,sku,quantity,currency,unit_price_minor,subtotal_minor,created_at)
                VALUES (:id,:website,:customer,:key,:request,1,1,:name,:sku,1,\'USD\',1990,1990,NOW())');
            foreach(range(1,67) as $id) {
                $seed->execute(['id'=>$id,'website'=>20,'customer'=>1,'key'=>hash('sha256','page-'.$id),'request'=>hash('sha256','request-'.$id),
                    'name'=>$id<=65?'Needle%_! recorded item':'Other item','sku'=>$id<=65?'RECORDED':'OTHER']);
            }
            foreach([[1000,21,1],[1001,22,2]] as [$id,$website,$customer]) {
                $seed->execute(['id'=>$id,'website'=>$website,'customer'=>$customer,'key'=>hash('sha256','page-'.$id),'request'=>hash('sha256','request-'.$id),
                    'name'=>'Needle%_! foreign item','sku'=>'FOREIGN']);
            }
            $snapshot=static fn(): array=>[$db->query('SELECT * FROM website_store_checkout_drafts ORDER BY id')->fetchAll(),
                $db->query('SELECT * FROM audit_logs')->fetchAll(),$db->query('SELECT * FROM jobs')->fetchAll()];
            $before=$snapshot();
            $ids=static function(array $result): array {
                test_assert_same(200,$result['status']);preg_match_all('~>Quote ([0-9]+)</a>~',$result['body'],$matches);
                return array_map('intval',$matches[1]);
            };
            $q='?q=Needle%25_%21';
            $newest=$send('GET',$quotes.$q);test_assert_same(range(65,41),$ids($newest));
            test_assert_true(!str_contains($newest['body'],'>Newer quotes</a>'));
            $middle=$send('GET',$quotes.$q.'&before=41');test_assert_same(range(40,16),$ids($middle));
            test_assert_true(str_contains($middle['body'],'q=Needle%25_%21&amp;after=40">Newer quotes'));
            $oldest=$send('GET',$quotes.$q.'&before=16');test_assert_same(range(15,1),$ids($oldest));
            test_assert_true(!str_contains($oldest['body'],'>Older quotes</a>'));
            $back=$send('GET',$quotes.$q.'&after=15');test_assert_same(range(40,16),$ids($back));
            test_assert_true(str_contains($back['body'],'q=Needle%25_%21&amp;before=16">Older quotes'));
            test_assert_true(str_contains($back['body'],'/40?q=Needle%25_%21&amp;after=15">Quote 40'));
            test_assert_same(range(65,41),$ids($send('GET',$quotes.$q.'&after=40')));
            test_assert_same(range(65,41),$ids($send('GET',$quotes.$q.'&before=999')));
            test_assert_true(!str_contains($send('GET',$quotes.$q.'&before=999')['body'],'>Newer quotes</a>'));
            test_assert_same([65],$ids($send('GET',$quotes.$q.'&after=64')));
            $empty=$send('GET',$quotes.$q.'&after=65');test_assert_same([],$ids($empty));
            test_assert_true(str_contains($empty['body'],'No newer matching quotes') && str_contains($empty['body'],'q=Needle%25_%21">Newest quotes'));
            $detail=$send('GET',$quotes.'/40'.$q.'&after=15');
            test_assert_true(str_contains($detail['body'],$quotes.'?q=Needle%25_%21&amp;after=15">Back to checkout drafts'));
            foreach(['after[]=15','after=0','after=-1','after=1e2','after=9223372036854775808','before=41&after=15'] as $bad) {
                test_assert_same(404,$send('GET',$quotes.'?'.$bad)['status']);
                $safeDetail=$send('GET',$quotes.'/40?q=Needle&'.$bad);
                test_assert_same(200,$safeDetail['status']);
                test_assert_true(str_contains($safeDetail['body'],$quotes.'">Back to checkout drafts'));
            }
            test_assert_same(404,$send('GET',$quotes.$q.'&after=15',[],2)['status']);
            test_assert_same(404,$send('GET',$quotes.$q.'&after=15',[],1,['support'])['status']);
            test_assert_same([],$ids($send('GET','/services/11/store/quotes'.$q.'&after=1000')));
            test_assert_same($before,$snapshot());test_assert_same(['.','..'],scandir($fixture->root.'/published'));
        });
    },

    'Related quote history follows the owned recorded product and exact option across renames and deleted sources' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $quotes='/services/10/store/quotes';
            test_assert_same(302,$send('POST','/services/10/store/products/new',store_product_draft())['status']);
            $seed=$db->prepare('INSERT INTO website_store_checkout_drafts
                (id,website_id,customer_id,operation_key_hash,request_hash,product_id,product_revision,variant_id,variant_revision,product_name,variant_name,sku,quantity,currency,unit_price_minor,subtotal_minor,created_at)
                VALUES (:id,:website,1,:key,:request,:product,1,:variant,:variant_revision,:name,:variant_name,:sku,1,\'USD\',1990,1990,NOW())');
            $add=static function(int $id,int $product,?int $variant,string $name,string $sku,int $website=20) use($seed):void {
                $seed->execute(['id'=>$id,'website'=>$website,'key'=>hash('sha256','related-'.$id),'request'=>hash('sha256','request-'.$id),
                    'product'=>$product,'variant'=>$variant,'variant_revision'=>$variant===null?null:1,'name'=>$name,'variant_name'=>$variant===null?null:'Option '.$variant,'sku'=>$sku]);
            };
            foreach(range(1,27) as $id) { $add($id,1,null,$id===1?'Original <b>mug</b>':'Renamed recorded mug',$id===1?'OLD-SKU':'NEW-SKU'); }
            $add(28,1,6,'Original option product','BLUE-OLD');$add(29,1,6,'Renamed option product','BLUE-NEW');
            $add(30,1,7,'Renamed recorded mug','NEW-SKU');$add(31,2,null,'Renamed recorded mug','NEW-SKU');
            $add(100,1,null,'Foreign website','NEW-SKU',21);
            $snapshot=static fn():array=>[$db->query('SELECT * FROM website_store_checkout_drafts ORDER BY id')->fetchAll(),
                $db->query('SELECT * FROM audit_logs')->fetchAll(),$db->query('SELECT * FROM jobs')->fetchAll()];
            $before=$snapshot();
            $ids=static function(array $result):array {test_assert_same(200,$result['status']);preg_match_all('~>Quote ([0-9]+)</a>~',$result['body'],$match);return array_map('intval',$match[1]);};
            $related=$send('GET',$quotes.'?related=1');test_assert_same(range(27,3),$ids($related));
            test_assert_true(str_contains($related['body'],'Same recorded item as Quote 1') && str_contains($related['body'],'Original &lt;b&gt;mug&lt;/b&gt;'));
            test_assert_true(str_contains($related['body'],'related=1&amp;before=3">Older quotes'));
            test_assert_same([2,1],$ids($send('GET',$quotes.'?related=1&before=3')));
            $datedRelated='?related=1&saved_from=2020-01-01&after=2';
            test_assert_same(range(27,3),$ids($send('GET',$quotes.$datedRelated)));
            $returned=$send('GET',$quotes.'/3'.$datedRelated);
            test_assert_true(str_contains($returned['body'],$quotes.'?related=1&amp;saved_from=2020-01-01&amp;after=2">Back to checkout drafts'));
            test_assert_same([1],$ids($send('GET',$quotes.'?related=1&q=OLD-SKU')));
            test_assert_same([],$ids($send('GET',$quotes.'?related=1&q=BLUE')));
            test_assert_same([29,28],$ids($send('GET',$quotes.'?related=28')));
            test_assert_same([30],$ids($send('GET',$quotes.'?related=30')));
            test_assert_same([31],$ids($send('GET',$quotes.'?related=31')));
            $search=$send('GET',$quotes.'?related=1&q=NEW-SKU&before=3');
            test_assert_true(str_contains($search['body'],'name="related" value="1"'));
            test_assert_true(str_contains($search['body'],'href="'.$quotes.'?related=1">Clear search'));
            test_assert_true(str_contains($search['body'],'href="'.$quotes.'?q=NEW-SKU">Clear recorded item filter'));
            $detail=$send('GET',$quotes.'/2?related=1&q=NEW-SKU&before=3');
            test_assert_true(str_contains($detail['body'],$quotes.'?q=NEW-SKU&amp;related=1&amp;before=3">Back to checkout drafts'));
            test_assert_true(str_contains($detail['body'],$quotes.'?related=2">Saved estimates for this recorded item'));
            foreach(['related=100','related=999','related[]=1','related=0','related=-1','related=1e2','related=9223372036854775808'] as $bad) {
                test_assert_same(404,$send('GET',$quotes.'?'.$bad)['status']);
            }
            test_assert_same(404,$send('GET',$quotes.'?related=1',[],2)['status']);
            test_assert_same(404,$send('GET',$quotes.'?related=1',[],1,['support'])['status']);
            test_assert_same(404,$send('GET','/services/11/store/quotes?related=1')['status']);
            test_assert_same(200,$send('GET',$quotes.'/1?related[]=1')['status']);
            test_assert_same($before,$snapshot());test_assert_same(['.','..'],scandir($fixture->root.'/published'));
            $db->exec('DELETE FROM website_store_products WHERE id=1');
            test_assert_same(range(27,3),$ids($send('GET',$quotes.'?related=1')));
        });
    },

    'Saved quote text downloads retain ownership and recorded values without writes' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $product = '/services/10/store/products/1';
            $quote = '/services/10/store/quotes/1';
            test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $product . '/quote', store_quote_fields())['status']);
            $createdAt = (string) $db->query('SELECT created_at FROM website_store_checkout_drafts WHERE id = 1')->fetchColumn();
            test_assert_same(302, $send('POST', $product, store_product_draft([
                'revision' => '1', 'name' => 'Changed product', 'price' => '25', 'available' => '0',
            ]))['status']);
            $snapshot = static fn(): array => [
                $db->query('SELECT * FROM website_store_checkout_drafts')->fetchAll(),
                $db->query('SELECT * FROM website_store_products')->fetchAll(),
                $db->query('SELECT * FROM audit_logs')->fetchAll(),
                $db->query('SELECT * FROM jobs')->fetchAll(),
            ];
            $before = $snapshot();
            test_assert_true(str_contains($send('GET', $quote)['body'], 'href="' . $quote . '?download=text">Download saved quote (.txt)'));
            $download = $send('GET', $quote . '?download=text&q=ignored&before=broken');
            test_assert_same(200, $download['status']);
            test_assert_same('text/plain; charset=utf-8', $download['headers']['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-quote-1.txt"', $download['headers']['Content-Disposition']);
            test_assert_same('private, no-store, max-age=0', $download['headers']['Cache-Control']);
            test_assert_same('nosniff', $download['headers']['X-Content-Type-Options']);
            test_assert_same('no-referrer', $download['headers']['Referrer-Policy']);
            foreach (['Item: Sample <b>mug</b>', 'Quantity: 3', 'Estimated item subtotal: 59.70 USD', 'Saved (recorded time): ' . $createdAt] as $expected) {
                test_assert_true(str_contains($download['body'], $expected), $expected);
            }
            test_assert_true(!str_contains($download['body'], 'Changed product'));
            foreach ([$quote . '?download[]=text', $quote . '?download=unknown'] as $normal) {
                test_assert_true(str_contains($send('GET', $normal)['body'], '<h1>Checkout quote 1</h1>'));
            }
            foreach ([$send('GET', $quote . '?download=text', [], 2),
                $send('GET', $quote . '?download=text', [], 1, ['support']),
                $send('GET', '/services/11/store/quotes/1?download=text'),
                $send('GET', '/services/10/store/quotes/999?download=text')] as $denied) {
                test_assert_same(404, $denied['status']);
                test_assert_true(!isset($denied['headers']['Content-Disposition']));
                test_assert_true(!str_contains($denied['body'], '59.70 USD'));
            }
            test_assert_same('/login', $send('GET', $quote . '?download=text', [], null)['headers']['Location']);
            test_assert_same($before, $snapshot());
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
        });
    },
    'Saved date ranges include whole recorded days before scoped search counts and paging' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $quotes='/services/10/store/quotes';
            test_assert_same(302,$send('POST','/services/10/store/products/new',store_product_draft())['status']);
            $seed=$db->prepare('INSERT INTO website_store_checkout_drafts
                (id,website_id,customer_id,operation_key_hash,request_hash,product_id,product_revision,product_name,sku,quantity,currency,unit_price_minor,subtotal_minor,created_at)
                VALUES (:id,:website,1,:key,:request,1,1,:name,:sku,1,\'USD\',1990,1990,:created)');
            foreach(range(1,31) as $id) {
                $created=match($id){1=>'2026-12-01 23:59:59',2=>'2026-12-02 00:00:00',27=>'2026-12-02 23:59:59',28=>'2026-12-03 00:00:00',29=>'2024-02-29 12:00:00',default=>'2026-12-02 12:00:00'};
                $seed->execute(['id'=>$id,'website'=>$id===31?21:20,'key'=>hash('sha256','dates-'.$id),'request'=>hash('sha256','request-'.$id),
                    'name'=>$id===30?'Other item':'Recorded mug','sku'=>$id===30?'BAG':'MUG','created'=>$created]);
            }
            $snapshot=static fn():array=>[$db->query('SELECT * FROM website_store_checkout_drafts ORDER BY id')->fetchAll(),
                $db->query('SELECT * FROM audit_logs')->fetchAll(),$db->query('SELECT * FROM jobs')->fetchAll()];$before=$snapshot();
            $ids=static function(array $result):array {test_assert_same(200,$result['status']);preg_match_all('~>Quote ([0-9]+)</a>~',$result['body'],$match);return array_map('intval',$match[1]);};
            $filter='?q=MUG&saved_from=2026-12-02&saved_through=2026-12-02';
            $first=$send('GET',$quotes.$filter);test_assert_same(range(27,3),$ids($first));
            test_assert_true(str_contains($first['body'],'<strong>26 matching saved quotes</strong>'));
            test_assert_true(str_contains($first['body'],'saved_from=2026-12-02&amp;saved_through=2026-12-02&amp;before=3">Older quotes'));
            $older=$send('GET',$quotes.$filter.'&before=3');test_assert_same([2],$ids($older));
            test_assert_true(str_contains($older['body'],'<strong>26 matching saved quotes</strong>') && str_contains($older['body'],'· 1 on this page'));
            test_assert_true(str_contains($older['body'],'href="'.$quotes.'?q=MUG&amp;saved_from=2026-12-02&amp;saved_through=2026-12-02">Newest quotes'));
            $detail=$send('GET',$quotes.'/2'.$filter.'&before=3');
            test_assert_true(str_contains($detail['body'],'?q=MUG&amp;saved_from=2026-12-02&amp;saved_through=2026-12-02&amp;before=3">Back to checkout drafts'));
            test_assert_true(str_contains($first['body'],'href="'.$quotes.'?saved_from=2026-12-02&amp;saved_through=2026-12-02">Clear search'));
            test_assert_true(str_contains($first['body'],'href="'.$quotes.'?q=MUG">Clear saved dates'));
            test_assert_same([28],$ids($send('GET',$quotes.'?q=MUG&saved_from=2026-12-03')));
            test_assert_same([29,1],$ids($send('GET',$quotes.'?q=MUG&saved_through=2026-12-01')));
            test_assert_same([29],$ids($send('GET',$quotes.'?saved_from=2024-02-29&saved_through=2024-02-29')));
            test_assert_same(200,$send('GET',$quotes.'?saved_from=1000-01-01&saved_through=9999-12-31')['status']);
            $empty=$send('GET',$quotes.'?saved_from=2025-01-01&saved_through=2025-01-01');test_assert_same([],$ids($empty));
            test_assert_true(str_contains($empty['body'],'No matching quotes') && str_contains($empty['body'],'0 matching saved quotes'));
            foreach(['saved_from[]=2026-12-02','saved_from=2026-02-29','saved_through=2026-02-30','saved_from=2026-2-02',
                'saved_from=2026-12-02%0A','saved_from=0000-01-01','saved_from=10000-01-01','saved_from=2026-12-03&saved_through=2026-12-02',
                'saved_through=%3Cscript%3E','saved_from=%FF'] as $bad) {
                $rejected=$send('GET',$quotes.'?q=MUG&'.$bad);test_assert_same(422,$rejected['status']);
                test_assert_true(str_contains($rejected['body'],'id="quote-dates-error"') && str_contains($rejected['body'],'aria-invalid="true"'));
                test_assert_true(!str_contains($rejected['body'],'data-quote-result-summary') && !str_contains($rejected['body'],'>Quote 27</a>'));
                test_assert_true(str_contains($rejected['body'],$quotes.'?q=MUG">Clear saved dates'));
                test_assert_same(200,$send('GET',$quotes.'/2?'.$bad)['status']);
            }
            $zone=date_default_timezone_get();try{date_default_timezone_set('Pacific/Apia');test_assert_same(200,$send('GET',$quotes.'?saved_from=2011-12-30&saved_through=2011-12-30')['status']);}finally{date_default_timezone_set($zone);}
            test_assert_same(404,$send('GET',$quotes.$filter,[],2)['status']);
            test_assert_same(404,$send('GET',$quotes.$filter,[],1,['support'])['status']);
            test_assert_same($before,$snapshot());test_assert_same(['.','..'],scandir($fixture->root.'/published'));
        });
    },

    'Owners can explicitly prepare a fresh current-price estimate from recorded quantity without changing the original' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $product = '/services/10/store/products/1'; $quote = '/services/10/store/quotes/1';
            test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $product . '/quote', store_quote_fields())['status']);
            test_assert_same(302, $send('POST', $product, store_product_draft(['revision' => '1', 'price' => '25']))['status']);
            $state = static fn(): array => [$db->query('SELECT * FROM website_store_checkout_drafts')->fetchAll(),
                $db->query('SELECT * FROM audit_logs')->fetchAll(), $db->query('SELECT * FROM jobs')->fetchAll()];
            $before = $state();
            test_assert_true(str_contains($send('GET', $quote)['body'], 'href="' . $product . '/quote?quantity=3">Prepare another estimate with this quantity'));
            $editor = $send('GET', $product . '/quote?quantity=0003');
            test_assert_same(200, $editor['status']);
            test_assert_true(str_contains($editor['body'], 'name="quantity" value="3"') && str_contains($editor['body'], '25.00 USD per unit'));
            test_assert_true(str_contains($editor['body'], 'Quantity was prefilled') && str_contains($editor['body'], 'original saved quote has not changed'));
            test_assert_same(1, preg_match('/name="operation_key" value="([a-f0-9]{64})"/', $editor['body'], $key));
            test_assert_true($key[1] !== str_repeat('a', 64));
            foreach (['0', '-1', '1.5', '2147483648', '99999999999', '%3Cscript%3E', '1%0A', 'bad'] as $invalid) {
                $normal = $send('GET', $product . '/quote?quantity=' . $invalid);
                test_assert_same(200, $normal['status']);
                test_assert_true(str_contains($normal['body'], 'name="quantity" value="1"') && !str_contains($normal['body'], 'Quantity was prefilled'));
            }
            test_assert_true(str_contains($send('GET', $product . '/quote?quantity[]=3')['body'], 'name="quantity" value="1"'));
            test_assert_same(404, $send('GET', $product . '/quote?quantity=3', [], 2)['status']);
            test_assert_same(404, $send('GET', $product . '/quote?quantity=3', [], 1, ['support'])['status']);
            test_assert_same($before, $state());
            test_assert_same(302, $send('POST', $product . '/quote', store_quote_fields(['operation_key' => $key[1], 'product_revision' => '2']))['status']);
            test_assert_same(5970, (int) $db->query('SELECT subtotal_minor FROM website_store_checkout_drafts WHERE id=1')->fetchColumn());
            test_assert_same(7500, (int) $db->query('SELECT subtotal_minor FROM website_store_checkout_drafts WHERE id=2')->fetchColumn());
            test_assert_same(302, $send('POST', $product, store_product_draft(['revision' => '2', 'available' => '0']))['status']);
            test_assert_same(422, $send('GET', $product . '/quote?quantity=3')['status']);
        });
    },
    'Suggested quantities survive newly required variant choice pages without silently replacing a removed option' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $product='/services/10/store/products/1';
            test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $product . '/quote', store_quote_fields())['status']);
            foreach(range(1,26) as $id) {
                test_assert_same(302, $send('POST', $product . '/variants/new', store_variant_draft(['name'=>'Option '.$id,'sku'=>'OPT-'.$id]))['status']);
            }
            $picker=$send('GET',$product.'/quote?quantity=3');
            test_assert_true(str_contains($picker['body'], '/variants/26/quote?quantity=3'));
            test_assert_true(str_contains($picker['body'], '/quote?quantity=3&amp;before=2'));
            $older=$send('GET',$product.'/quote?quantity=3&before=2');
            test_assert_true(str_contains($older['body'], '/variants/1/quote?choices_before=2&amp;quantity=3'));
            $editor=$send('GET',$product.'/variants/1/quote?choices_before=2&quantity=3');
            test_assert_true(str_contains($editor['body'],'name="quantity" value="3"'));
            test_assert_true(str_contains($editor['body'],'/quote?before=2&amp;quantity=3">Back to these variant choices'));
            test_assert_same(302,$send('POST',$product.'/variants/1/quote',store_quote_fields(['variant_revision'=>'1','operation_key'=>str_repeat('b',64)]))['status']);
            test_assert_true(str_contains($send('GET','/services/10/store/quotes/2')['body'],'/variants/1/quote?quantity=3">Prepare another estimate'));
            test_assert_same(302,$send('POST',$product.'/variants/1',store_variant_draft(['revision'=>'1','stock_quantity'=>'2']))['status']);
            $limited=$send('GET',$product.'/variants/1/quote?quantity=3');
            test_assert_same(200,$limited['status']);
            test_assert_true(str_contains($limited['body'],'name="quantity" value="3"') && str_contains($limited['body'],'recorded stock of 2 units'));
            test_assert_same(422,$send('POST',$product.'/variants/1/quote',store_quote_fields(['variant_revision'=>'2','operation_key'=>str_repeat('c',64)]))['status']);
            test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn());
            $db->exec('DELETE FROM website_store_variants WHERE id=1');
            test_assert_true(!str_contains($send('GET','/services/10/store/quotes/2')['body'],'Prepare another estimate'));
            $db->exec('DELETE FROM website_store_products WHERE id=1');
            test_assert_true(!str_contains($send('GET','/services/10/store/quotes/1')['body'],'Prepare another estimate'));
        });
    },

    'Owners create and reopen an exact immutable checkout estimate from an eligible draft' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $products = '/services/10/store/products';
            $quotes = '/services/10/store/quotes';
            $formPath = $products . '/1/quote';
            $productsBody = $send('GET', $products)['body'];
            test_assert_true(str_contains($productsBody, 'aria-label="Store navigation"'));
            test_assert_true(str_contains($productsBody, 'href="' . $quotes . '">Quotes'));
            test_assert_true(str_contains($send('GET', $quotes)['body'], 'No saved quotes yet'));
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            test_assert_true(str_contains($send('GET', $products . '/1')['body'], 'href="' . $formPath . '">Prepare quote'));
            $form = $send('GET', $formPath);
            test_assert_same(200, $form['status']);
            test_assert_true(str_contains($form['body'], '19.90 USD per unit'));
            test_assert_true(str_contains($form['body'], 'data-quote-unit-price="19.90"'));
            test_assert_true(str_contains($form['body'], 'data-quote-max-quantity="'.\App\Services\StoreProducts::MAX_STOCK_QUANTITY.'"'));
            test_assert_true(str_contains($form['body'], 'data-quote-max-minor="'.PHP_INT_MAX.'"'));

            test_assert_same(1, preg_match('/name="operation_key" value="([a-f0-9]{64})"/', $form['body'], $key));
            $fields = store_quote_fields(['operation_key' => $key[1], 'quantity' => '0003']);
            $saved = $send('POST', $formPath, $fields);
            test_assert_same(302, $saved['status']);
            test_assert_same($quotes . '/1', $saved['headers']['Location']);
            $draft = $send('GET', $quotes . '/1');
            test_assert_same(200, $draft['status']);
            test_assert_true(str_contains($draft['body'], '59.70 USD') && str_contains($draft['body'], 'Sample &lt;b&gt;mug&lt;/b&gt;'));
            test_assert_true(!str_contains($draft['body'], 'Place order') && !str_contains($draft['body'], 'Buy now'));
            test_assert_true(str_contains($send('GET', $quotes)['body'], 'Quote 1'));
            test_assert_same(302, $send('POST', $products . '/1', store_product_draft([
                'revision' => '1', 'name' => 'Changed product', 'price' => '25', 'available' => '0',
            ]))['status']);
            $replay = $send('POST', $formPath, ['quantity' => '3'] + $fields);
            test_assert_same($quotes . '/1', $replay['headers']['Location']);
            $changed = $send('POST', $formPath, ['quantity' => '4'] + $fields);
            test_assert_same(409, $changed['status']);
            test_assert_true(str_contains($changed['body'], 'already saved a different quote') && !str_contains($changed['body'], '>Save quote<'));
            $stale = $send('POST', $formPath, ['operation_key' => str_repeat('c', 64)] + $fields);
            test_assert_same(409, $stale['status']);
            test_assert_same(5970, (int) $db->query('SELECT subtotal_minor FROM website_store_checkout_drafts')->fetchColumn());
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'store.checkout_quote_saved'")->fetchColumn());
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
        });
    },
    'Quotes require current available product or variant, stock bounds and exact integer subtotals' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $products = '/services/10/store/products';
            $product = $products . '/1';
            $variant = $product . '/variants/1';
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $product . '/variants/new', store_variant_draft(['stock_quantity' => '2']))['status']);
            test_assert_true(str_contains($send('GET', $product)['body'], 'href="' . $product . '/quote">Prepare quote'));
            $picker = $send('GET', $product . '/quote');
            test_assert_same(200, $picker['status']);
            test_assert_true(str_contains($picker['body'], 'Choose a variant for your quote'));
            test_assert_true(str_contains($picker['body'], 'href="' . $variant . '/quote">Blue &lt;b&gt;glaze&lt;/b&gt;'));
            test_assert_true(str_contains($send('GET', $variant . '/quote')['body'], 'href="' . $product . '/quote">Choose variant'));
            test_assert_same(422, $send('POST', $product . '/quote', store_quote_fields())['status']);
            test_assert_true(str_contains($send('GET', $variant)['body'], 'href="' . $variant . '/quote">Prepare quote'));
            $inputs = store_quote_fields(['variant_revision' => '1', 'quantity' => '2']);
            foreach (['0', '3', '-1', '1.5', '1e2'] as $value) {
                $invalid = $send('POST', $variant . '/quote', ['quantity' => $value] + $inputs);
                test_assert_same(422, $invalid['status']);
                test_assert_true(str_contains($invalid['body'], 'aria-describedby="store-quote-count-help store-quote-quantity-error" aria-invalid="true"'));
                test_assert_true(str_contains($invalid['body'], 'id="store-quote-quantity-error"'));
            }
            $csrfFailure = $send('POST', $variant . '/quote', ['_csrf' => 'bad'] + $inputs);
            test_assert_same(422, $csrfFailure['status']);
            test_assert_true(str_contains($csrfFailure['body'], 'id="store-quote-notice"') && !str_contains($csrfFailure['body'], 'aria-invalid="true"'));
            test_assert_same(302, $send('POST', $variant . '/quote', $inputs)['status']);
            test_assert_same(2, (int) $db->query('SELECT stock_quantity FROM website_store_variants WHERE id = 1')->fetchColumn());
            test_assert_same(3980, (int) $db->query('SELECT subtotal_minor FROM website_store_checkout_drafts WHERE id = 1')->fetchColumn());
            test_assert_same(302, $send('POST', $variant, store_variant_draft(['revision' => '1', 'stock_quantity' => '0']))['status']);
            test_assert_same(422, $send('GET', $variant . '/quote')['status']);
            $emptyPicker = $send('GET', $product . '/quote');
            test_assert_same(200, $emptyPicker['status']);
            test_assert_true(str_contains($emptyPicker['body'], 'No variants are available to quote'));
            test_assert_true(!str_contains($emptyPicker['body'], 'href="' . $variant . '/quote"'));
            test_assert_same(422, $send('POST', $variant . '/quote', [
                'variant_revision' => '2', 'quantity' => '1', 'operation_key' => str_repeat('b', 64),
            ] + $inputs)['status']);
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft(['sku' => 'large', 'price' => '99999999.99']))['status']);
            test_assert_same(422, $send('POST', $products . '/2/quote', store_quote_fields([
                'quantity' => '2147483647', 'operation_key' => str_repeat('d', 64),
            ]))['status']);
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft(['sku' => 'zero', 'price' => '0']))['status']);
            test_assert_same(302, $send('POST', $products . '/3/quote', store_quote_fields([
                'quantity' => '2', 'operation_key' => str_repeat('e', 64),
            ]))['status']);
            test_assert_true(str_contains($send('GET', '/services/10/store/quotes/2')['body'], '0.00 USD'));
        });
    },
    'The quote picker pages only eligible variants within the owner’s product' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $products = '/services/10/store/products';
            $picker = $products . '/1/quote';
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', '/services/11/store/products/new', store_product_draft())['status']);
            $seed = $db->prepare('INSERT INTO website_store_variants
                (id, website_id, product_id, revision, name, sku, stock_quantity, available, created_at, updated_at)
                VALUES (:id, :website, :product, 1, :name, :sku, :stock, :available, NOW(), NOW())');
            foreach (range(1, 27) as $id) {
                $seed->execute(['id' => $id, 'website' => 20, 'product' => 1,
                    'name' => 'Finish ' . $id, 'sku' => 'SKU-' . $id, 'stock' => 2, 'available' => 1]);
            }
            foreach ([
                [28, 20, 1, 'Out of stock option', 0, 1],
                [29, 20, 1, 'Unavailable option', 10, 0],
                [30, 21, 2, 'Different product option', 10, 1],
            ] as [$id, $site, $product, $name, $stock, $available]) {
                $seed->execute(['id' => $id, 'website' => $site, 'product' => $product,
                    'name' => $name, 'sku' => 'SKU-' . $id, 'stock' => $stock, 'available' => $available]);
            }
            $first = $send('GET', $picker);
            test_assert_same(200, $first['status']);
            test_assert_same(25, preg_match_all('~href="/services/10/store/products/1/variants/\d+/quote"~', $first['body']));
            foreach (['Out of stock option', 'Unavailable option', 'Different product option', '>Finish 2<'] as $excluded) {
                test_assert_true(!str_contains($first['body'], $excluded));
            }
            test_assert_true(str_contains($first['body'], 'href="' . $picker . '?before=3">Older choices'));
            $older = $send('GET', $picker . '?before=3');
            test_assert_same(200, $older['status']);
            test_assert_same(2, preg_match_all('~href="/services/10/store/products/1/variants/\d+/quote\?choices_before=3"~', $older['body']));
            foreach ([2, 1] as $id) {
                test_assert_true(str_contains($older['body'], 'href="/services/10/store/products/1/variants/' . $id . '/quote?choices_before=3">Finish ' . $id . '</a>'));
            }
            test_assert_true(str_contains($older['body'], 'href="' . $picker . '">Newest choices'));

            $filtered=$send('GET',$picker.'?q=Finish');
            test_assert_same(25,preg_match_all('~>Finish [0-9]+</a>~',$filtered['body']));
            test_assert_true(str_contains($filtered['body'],'?q=Finish&amp;before=3">Older choices'));
            $filteredOlder=$send('GET',$picker.'?q=Finish&before=3');
            test_assert_true(str_contains($filteredOlder['body'],'choices_before=3&amp;choices_q=Finish">Finish 1'));
            test_assert_true(str_contains($filteredOlder['body'],$picker.'?q=Finish">Newest choices'));
            foreach (['SKU-28','SKU-29','SKU-30'] as $excludedSearch) {
                test_assert_true(str_contains($send('GET',$picker.'?q='.$excludedSearch)['body'],'No matching available variants'));
            }
            $db->exec("UPDATE website_store_variants SET sku='100%_!' WHERE id=1");
            $literal=$send('GET',$picker.'?q=100%25_%21');
            test_assert_true(str_contains($literal['body'],'>Finish 1</a>'));
            test_assert_same(1,preg_match_all('~>Finish [0-9]+</a>~',$literal['body']));
            foreach (['q[]=Finish','q=bad%0Avalue','q='.str_repeat('a',81)] as $invalidSearch) {
                $rejected=$send('GET',$picker.'?'.$invalidSearch);
                test_assert_same(422,$rejected['status']);
                test_assert_true(str_contains($rejected['body'],'Clear choice search'));
            }
            $choiceForm=$send('GET',$products.'/1/variants/1/quote?choices_before=3&choices_q=Finish');
            test_assert_true(str_contains($choiceForm['body'],$picker.'?before=3&amp;q=Finish'));
            test_assert_true(str_contains($choiceForm['body'],'choices_before=3&amp;choices_q=Finish'));
            $invalidQuantity=$send('POST',$products.'/1/variants/1/quote?choices_before=3&choices_q=Finish',store_quote_fields(['variant_revision'=>'1','quantity'=>'3']));
            test_assert_same(422,$invalidQuantity['status']);
            test_assert_true(str_contains($invalidQuantity['body'],$picker.'?before=3&amp;q=Finish'));
            test_assert_same(404, $send('GET', $picker . '?before[]=3')['status']);
            test_assert_same(404, $send('GET', $picker, [], 2)['status']);
            test_assert_same(404, $send('GET', $picker, [], 1, ['support'])['status']);
            $db->exec('UPDATE website_store_products SET available = 0 WHERE id = 1');
            test_assert_same(422, $send('GET', $picker)['status']);
        });
    },
    'Quote data follows current owner, site and audit rollback boundaries' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $quotes = '/services/10/store/quotes';
            $product = '/services/10/store/products/1';
            $form = $product . '/quote';
            test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $form, store_quote_fields())['status']);
            test_assert_same('/login', $send('GET', $quotes, [], null)['headers']['Location']);
            test_assert_same(404, $send('GET', $quotes . '/1', [], 2)['status']);
            test_assert_same(404, $send('POST', $form, store_quote_fields(), 2)['status']);
            test_assert_same(404, $send('GET', '/services/11/store/quotes/1')['status']);
            $db->exec("CREATE TRIGGER fail_quote_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'quote-fixture-fault'); END");
            $failed = $send('POST', $form, store_quote_fields(['operation_key' => str_repeat('f', 64)]));
            test_assert_same(503, $failed['status']);
            test_assert_true(!str_contains($failed['body'], 'quote-fixture-fault') && !str_contains($failed['body'], '>Save quote<'));
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn());
            $db->exec('UPDATE services SET customer_id = 2 WHERE id = 10');
            test_assert_same(404, $send('GET', $quotes . '/1')['status']);
            test_assert_same(404, $send('GET', $quotes . '/1', [], 2)['status']);
            test_assert_true(str_contains($send('GET', $quotes, [], 2)['body'], 'No saved quotes yet'));
        });
    },
    'Quote writes and replays require current actor authority after the route check' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $products = '/services/10/store/products';
            $form = $products . '/1/quote';
            $quotes = '/services/10/store/quotes';
            $existing = store_quote_fields();
            $new = store_quote_fields(['operation_key' => str_repeat('b', 64)]);
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $form, $existing)['status']);
            foreach ([
                ['DELETE FROM user_roles WHERE user_id = 1', 'INSERT INTO user_roles VALUES (1,1)'],
                ['INSERT INTO user_roles VALUES (1,2)', 'DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2'],
                ['UPDATE users SET is_active = 0 WHERE id = 1', 'UPDATE users SET is_active = 1 WHERE id = 1'],
                ['UPDATE users SET customer_id = 2 WHERE id = 1', 'UPDATE users SET customer_id = 1 WHERE id = 1'],
            ] as [$revoke, $restore]) {
                $db->exec($revoke);
                foreach ([$existing, $new] as $fields) {
                    $result = $send('POST', $form, $fields);
                    test_assert_same(409, $result['status']);
                    test_assert_true(str_contains($result['body'], 'Your website permissions changed'));
                    test_assert_true(!str_contains($result['body'], '>Save quote<') && !isset($result['headers']['Location']));
                }
                $db->exec($restore);
            }
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn());
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'store.checkout_quote_saved'")->fetchColumn());
            test_assert_same($quotes . '/1', $send('POST', $form, $existing)['headers']['Location']);
            test_assert_same($quotes . '/2', $send('POST', $form, $new)['headers']['Location']);
        });
    },
    'A same-customer support role cannot open private quote routes' => static function (): void {
        with_store_products_fixture(static function (callable $send): void {
            $quotes = '/services/10/store/quotes';
            $products = '/services/10/store/products';
            $form = $products . '/1/quote';
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft())['status']);
            test_assert_same(302, $send('POST', $form, store_quote_fields())['status']);
            foreach ([$quotes, $quotes . '/1', $form] as $path) {
                $result = $send('GET', $path, [], 1, ['support']);
                test_assert_same(404, $result['status']);
                test_assert_true(!str_contains($result['body'], '59.70 USD'));
            }
            test_assert_same(404, $send('POST', $form, store_quote_fields(), 1, ['support'])['status']);
            test_assert_same('/admin', $send('GET', $quotes, [], 1, ['admin', 'customer'])['headers']['Location']);
            test_assert_same(200, $send('GET', $quotes . '/1')['status']);
        });
    },
    'Saved quote search filters recorded names and SKU literally before paging without crossing websites' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $products = '/services/10/store/products';
            $quotes = '/services/10/store/quotes';
            $foreign = '/services/11/store/products';
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft([
                'name' => 'Ceramic 100%_!', 'sku' => 'STONE-1',
            ]))['status']);
            foreach (range(1, 26) as $id) {
                test_assert_same(302, $send('POST', $products . '/1/quote', store_quote_fields([
                    'operation_key' => hash('sha256', 'old-quote-' . $id),
                ]))['status']);
            }
            test_assert_same(302, $send('POST', $products . '/new', store_product_draft(['name' => 'Paper', 'sku' => 'PAPER']))['status']);
            test_assert_same(302, $send('POST', $products . '/2/variants/new', store_variant_draft([
                'name' => 'Gloss finish', 'sku' => 'GLOSS-1',
            ]))['status']);
            test_assert_same(302, $send('POST', $products . '/2/variants/1/quote', store_quote_fields([
                'operation_key' => hash('sha256', 'gloss'), 'variant_revision' => '1',
            ]))['status']);
            test_assert_same(302, $send('POST', $foreign . '/new', store_product_draft([
                'name' => 'Ceramic different website', 'sku' => 'OUTSIDE',
            ]))['status']);
            test_assert_same(302, $send('POST', $foreign . '/3/quote', store_quote_fields([
                'operation_key' => hash('sha256', 'other-site'),
            ]))['status']);
            test_assert_same(302, $send('POST', $products . '/1', store_product_draft([
                'name' => 'Changed live draft', 'sku' => 'NEW-STONE', 'revision' => '1',
            ]))['status']);
            $counts = static fn(): array => [
                (int) $db->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn(),
                (int) $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
                (int) $db->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
            ];
            $before = $counts();
            $find = $send('GET', $quotes . '?q=ceramic');
            test_assert_same(200, $find['status']);
            test_assert_same(25, preg_match_all('~>Quote [0-9]+</a>~', $find['body']));
            test_assert_true(str_contains($find['body'], '<strong>26 matching saved quotes</strong>') && str_contains($find['body'], '· 25 on this page'));
            $all = $send('GET', $quotes);
            test_assert_true(str_contains($all['body'], '<strong>27 saved quotes</strong>'));
            $emptyPage = $send('GET', $quotes . '?q=ceramic&before=1');
            test_assert_true(str_contains($emptyPage['body'], '<strong>26 matching saved quotes</strong>') && str_contains($emptyPage['body'], '· 0 on this page'));
            $noMatches = $send('GET', $quotes . '?q=unrecorded');
            test_assert_true(str_contains($noMatches['body'], '<strong>0 matching saved quotes</strong>') && str_contains($noMatches['body'], '· 0 on this page'));
            test_assert_true(str_contains($find['body'], '?q=ceramic&amp;before=2">Older quotes'));
            foreach (['different website', 'Changed live draft', '>Quote 27</a>', '>Quote 1</a>'] as $notFound) {
                test_assert_true(!str_contains($find['body'], $notFound));
            }
            $older = $send('GET', $quotes . '?q=ceramic&before=2');
            test_assert_true(str_contains($older['body'], $quotes . '/1?q=ceramic&amp;before=2">Quote 1'));
            test_assert_true(str_contains($older['body'], '<strong>26 matching saved quotes</strong>') && str_contains($older['body'], '· 1 on this page'));
            test_assert_true(str_contains($older['body'], $quotes . '?q=ceramic">Newest quotes'));
            $detail = $send('GET', $quotes . '/1?q=ceramic&before=2');
            test_assert_true(str_contains($detail['body'], $quotes . '?q=ceramic&amp;before=2">Back to checkout drafts'));
            foreach (['Gloss', 'GLOSS-1'] as $query) {
                $variant = $send('GET', $quotes . '?q=' . $query);
                test_assert_true(str_contains($variant['body'], '>Quote 27</a>') && !str_contains($variant['body'], '>Quote 26</a>'));
                test_assert_true(str_contains($variant['body'], '<strong>1 matching saved quote</strong>'));
            }
            test_assert_true(str_contains($send('GET', $quotes . '?q=STONE-1')['body'], '>Quote 26</a>'));
            $reference=$send('GET',$quotes.'?q=%2327');
            test_assert_true(str_contains($reference['body'],'>Quote 27</a>'));
            test_assert_true(!str_contains($reference['body'],'>Quote 26</a>'));
            test_assert_true(str_contains($send('GET',$quotes.'?q=%231')['body'],'>Quote 1</a>'));
            foreach (['%2328','%230','%23999999999999999999999999999','%231%27%20OR%201%3D1'] as $missingReference) {
                test_assert_true(str_contains($send('GET',$quotes.'?q='.$missingReference)['body'],'No matching quotes'));
            }

            $literal = $send('GET', $quotes . '?q=%25_%21');
            test_assert_true(str_contains($literal['body'], '>Quote 26</a>') && str_contains($literal['body'], '<strong>26 matching saved quotes</strong>'));
            $otherWebsite = $send('GET', '/services/11/store/quotes?q=ceramic');
            test_assert_true(str_contains($otherWebsite['body'], '<strong>1 matching saved quote</strong>'));
            test_assert_true(str_contains($send('GET', $quotes . '?q=%25missing')['body'], 'No matching quotes'));
            foreach (['q%5B%5D=ceramic', 'q=ceramic%0Ainvalid', 'q=%FF', 'q=' . str_repeat('a', 81)] as $invalid) {
                $rejected = $send('GET', $quotes . '?' . $invalid);
                test_assert_same(422, $rejected['status']);
                test_assert_true(!str_contains($rejected['body'], 'data-quote-result-summary'));
                test_assert_true(str_contains($rejected['body'], 'Clear search') && !str_contains($rejected['body'], '>Quote 26</a>'));
            }
            test_assert_true(str_contains($send('GET', $quotes . '/1?q=ceramic&before=broken')['body'], $quotes . '">Back to checkout drafts'));
            test_assert_same(404, $send('GET', $quotes . '?q=ceramic', [], 2)['status']);
            test_assert_same($before, $counts());
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
        });
    },
    'Saved quote comparison links require current source items in the same website and never change the estimate' => static function (): void {
        with_store_products_fixture(static function (callable $send, PDO $db): void {
            $products='/services/10/store/products';$quote='/services/10/store/quotes/1';
            test_assert_same(302,$send('POST',$products.'/new',store_product_draft())['status']);
            test_assert_same(302,$send('POST',$products.'/1/variants/new',store_variant_draft())['status']);
            test_assert_same(302,$send('POST',$products.'/1/variants/1/quote',store_quote_fields(['variant_revision'=>'1']))['status']);
            $saved=$db->query('SELECT * FROM website_store_checkout_drafts WHERE id=1')->fetch(PDO::FETCH_ASSOC);
            $html=$send('GET',$quote)['body'];
            test_assert_true(str_contains($html,'target="_blank" rel="noopener" href="'.$products.'/1/variants/1"'));
            test_assert_true(str_contains($html,'Review current variant draft (new tab)'));
            test_assert_same(302,$send('POST',$products.'/new',store_product_draft(['sku'=>'SECOND']))['status']);
            $db->exec('UPDATE website_store_variants SET product_id=2 WHERE id=1');
            $html=$send('GET',$quote)['body'];
            test_assert_true(str_contains($html,'Review current product draft (new tab)'));
            test_assert_true(!str_contains($html,$products.'/1/variants/1'));
            $db->exec('UPDATE website_store_products SET website_id=21 WHERE id=1');
            $html=$send('GET',$quote)['body'];
            test_assert_true(!str_contains($html,'Review current product draft (new tab)'));
            test_assert_true(!str_contains($html,'Review current variant draft (new tab)'));
            test_assert_true(str_contains($html,'The original item is not available in this website'));
            test_assert_true(str_contains($html,'href="'.$products.'">Review current products'));
            test_assert_same($saved,$db->query('SELECT * FROM website_store_checkout_drafts WHERE id=1')->fetch(PDO::FETCH_ASSOC));
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            test_assert_same(404,$send('GET',$quote,[],2)['status']);
        });
    },
];
