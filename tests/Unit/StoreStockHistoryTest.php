<?php

declare(strict_types=1);

use App\Services\StoreStockHistoryEntry;

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

function stock_history_seed(callable $send): void
{
    test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
    test_assert_same(302, $send('POST', '/services/10/store/products/1/variants/new', store_variant_draft())['status']);
}

function stock_history_audit(PDO $db, array|string $context, string $action = 'store.variant_draft_saved', string $type = 'website_store_variant', int $entity = 1, int $actor = 1): int
{
    $insert=$db->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,context_json,created_at) VALUES(?,?,?,?,?,NOW())');
    $insert->execute([$actor,$action,$type,$entity,is_string($context)?$context:json_encode($context,JSON_THROW_ON_ERROR)]);
    return (int)$db->lastInsertId();
}

function stock_history_context(array $overrides = []): array
{
    return $overrides + ['website_id'=>20,'product_id'=>1,'revision'=>2,'stock_quantity'=>3,'previous_stock_quantity'=>7];
}

function stock_history_state(PDO $db): array
{
    $result=[];
    foreach(['website_store_products','website_store_variants','website_store_checkout_drafts','audit_logs','jobs'] as $table) {
        $result[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $result;
}

return [
    'Saved option stock history explains initial changed and unchanged counts without writing' => static function():void {
        with_store_products_fixture(static function(callable $send,PDO $db):void {
            stock_history_seed($send);
            $variant='/services/10/store/products/1/variants/1';
            foreach ([['revision'=>'1','stock_quantity'=>'0'],['revision'=>'2','stock_quantity'=>'3'],['revision'=>'3','stock_quantity'=>'3','name'=>'Other detail']] as $fields) {
                test_assert_same(302,$send('POST',$variant,store_variant_draft($fields))['status']);
            }
            $before=stock_history_state($db);$reply=$send('GET',$variant.'/stock-history');
            test_assert_same(200,$reply['status']);test_assert_same('private, no-store, max-age=0',$reply['headers']['Cache-Control']);
            test_assert_same('no-referrer',$reply['headers']['Referrer-Policy']);test_assert_same('nosniff',$reply['headers']['X-Content-Type-Options']);
            foreach(['Initial stock recorded','Stock changed','Option saved without changing stock','Currently saved stock on hand: 3','+3','-7'] as $label) {
                test_assert_true(str_contains($reply['body'],$label),$label);
            }
            test_assert_true(str_contains($reply['body'],'Not recorded yet'));
            test_assert_same($before,stock_history_state($db));
        });
    },
    'Stock history filters scope before paging and old cursors remain stable after a new save' => static function():void {
        with_store_products_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            stock_history_seed($send);$db->beginTransaction();
            for($n=2;$n<=35;$n++)stock_history_audit($db,stock_history_context(['revision'=>$n]));
            for($n=0;$n<30;$n++)stock_history_audit($db,stock_history_context(['website_id'=>21]));
            $db->commit();$store=$app->storeProducts();
            $first=$store->stockHistoryWorkspace(1,10,1,1,1);
            test_assert_same(25,count($first['history']));test_assert_true($first['historyNextBefore']!==null);
            $older=$store->stockHistoryWorkspace(1,10,1,1,1,$first['historyNextBefore']);
            test_assert_same(10,count($older['history']));test_assert_same(null,$older['historyNextBefore']);
            test_assert_same([],array_intersect(array_column($first['history'],'id'),array_column($older['history'],'id')));
            stock_history_audit($db,stock_history_context(['revision'=>36]));
            test_assert_same($older['history'],$store->stockHistoryWorkspace(1,10,1,1,1,$first['historyNextBefore'])['history']);
            $path='/services/10/store/products/1/variants/1/stock-history?list_before=4&stock=low&q=Blue&before='.$first['historyNextBefore'];
            $body=$send('GET',$path)['body'];
            test_assert_true(str_contains($body,'/variants/1?before=4&amp;stock=low&amp;q=Blue'));
            test_assert_true(str_contains($body,'/stock-history?stock=low&amp;q=Blue&amp;list_before=4'));
            test_assert_true(str_contains($body,'Newest stock records'));
            $downloadPath='/services/10/store/products/1/variants/1/stock-history?download=1&before='.$first['historyNextBefore'];
            test_assert_true(str_contains($body,str_replace('&','&amp;',$downloadPath)));
            $beforeExport=stock_history_state($db);
            $file=$send('GET',$downloadPath);
            test_assert_same(200,$file['status']);
            test_assert_same('text/plain; charset=UTF-8',$file['headers']['Content-Type']);
            test_assert_same('attachment; filename="store-stock-history-1.txt"',$file['headers']['Content-Disposition']);
            test_assert_same('private, no-store, max-age=0',$file['headers']['Cache-Control']);
            test_assert_true(str_contains($file['body'],'Saved variant version: 10'));
            test_assert_true(!str_contains($file['body'],'Saved variant version: 11'));
            test_assert_true(!str_contains($file['body'],'Other owner'));
            test_assert_same($beforeExport,stock_history_state($db));
            $foreign=$send('GET',$downloadPath,[],2);
            test_assert_same(404,$foreign['status']);
            test_assert_true(!isset($foreign['headers']['Content-Disposition']));
        });
    },
    'Stock history download keeps the viewed records after another save and refuses a pruned page' => static function():void {
        with_store_products_fixture(static function(callable $send,PDO $db):void {
            stock_history_seed($send);
            $variant='/services/10/store/products/1/variants/1';
            $history=$variant.'/stock-history';
            for($revision=1;$revision<=26;$revision++) {
                test_assert_same(302,$send('POST',$variant,store_variant_draft(['revision'=>(string)$revision,'stock_quantity'=>(string)$revision]))['status']);
            }
            $return = '?stock=low&q=Blue&list_before=4';
            $viewed=$send('GET',$history.$return);
            test_assert_same(200,$viewed['status']);
            $matched=preg_match('/href="([^"]+)">Download these stock records/', $viewed['body'], $download);
            test_assert_same(1,$matched);
            $path=html_entity_decode($download[1],ENT_QUOTES,'UTF-8');
            test_assert_true(str_ends_with($path,'&stock=low&q=Blue&list_before=4'));
            test_assert_same(302,$send('POST',$variant,store_variant_draft(['revision'=>'27','stock_quantity'=>'27']))['status']);
            $state=stock_history_state($db);
            $export=$send('GET',$path);
            test_assert_same(200,$export['status']);
            test_assert_true(str_contains($export['body'],'Saved variant version: 27'));
            test_assert_true(str_contains($export['body'],'Saved variant version: 3'));
            test_assert_true(!str_contains($export['body'],'Saved variant version: 28'));
            test_assert_true(str_contains($export['body'],'Stock on hand when downloaded: 27'));
            test_assert_same($state,stock_history_state($db));
            test_assert_same(404,$send('GET',$path,[],2)['status']);
            $db->exec("DELETE FROM audit_logs WHERE id IN (SELECT id FROM audit_logs WHERE action='store.variant_draft_saved' ORDER BY id DESC LIMIT 2)");
            $pruned=stock_history_state($db);
            $afterPrune=$send('GET',$path);
            test_assert_same(409,$afterPrune['status']);
            test_assert_true(!isset($afterPrune['headers']['Content-Disposition']));
            test_assert_true(str_contains($afterPrune['body'],'No file was downloaded.'));
            test_assert_true(str_contains($afterPrune['body'],'href="'.$history.'?stock=low&amp;q=Blue&amp;list_before=4"'));
            $resumed=$send('GET',$history.$return);
            test_assert_same(200,$resumed['status']);
            test_assert_true(str_contains($resumed['body'],'href="'.$variant.'?before=4&amp;stock=low&amp;q=Blue"'));
            test_assert_same($pruned,stock_history_state($db));
        });
    },
    'Only audit records for the owned website product option and action can appear' => static function():void {
        with_store_products_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            stock_history_seed($send);
            stock_history_audit($db,stock_history_context(['website_id'=>21]));stock_history_audit($db,stock_history_context(['product_id'=>99]));
            stock_history_audit($db,stock_history_context(),'store.product_draft_saved');
            stock_history_audit($db,stock_history_context(),'store.variant_draft_saved','website_store_product');
            stock_history_audit($db,stock_history_context(),'store.variant_draft_saved','website_store_variant',99);
            stock_history_audit($db,'{broken');stock_history_audit($db,[]);
            $history=$app->storeProducts()->stockHistoryWorkspace(1,10,1,1,1)['history'];
            test_assert_same(1,count($history));test_assert_same('Initial stock recorded',$history[0]['title']);
            foreach([['/services/11/store/products/1/variants/1/stock-history',1],['/services/10/store/products/1/variants/1/stock-history',2],
                ['/services/10/store/products/1/variants/99/stock-history',1]] as [$path,$customer])test_assert_same(404,$send('GET',$path,[],$customer)['status']);
        });
    },
    'Incomplete legacy records never invent zero counts and projection preserves exact bounds' => static function():void {
        $row=['id'=>1,'actor_name'=>'Owner','created_at'=>'2026-12-03 00:00:00','context_json'=>json_encode(stock_history_context())];
        foreach([['stock_quantity'=>-1],['stock_quantity'=>'1.5'],['stock_quantity'=>'2147483648'],['revision'=>'0'],['previous_stock_quantity'=>'unknown']] as $bad) {
            $entry=StoreStockHistoryEntry::fromRow(array_replace($row,['context_json'=>json_encode(stock_history_context($bad))]),20,1);
            test_assert_same(false,$entry['hasDetails']);test_assert_same(null,$entry['current']);
        }
        $context=stock_history_context();unset($context['previous_stock_quantity']);
        $missing=StoreStockHistoryEntry::fromRow(array_replace($row,['context_json'=>json_encode($context)]),20,1);
        test_assert_same(false,$missing['hasDetails']);
        $exact=StoreStockHistoryEntry::fromRow(array_replace($row,['context_json'=>json_encode(stock_history_context([
            'stock_quantity'=>2147483647,'previous_stock_quantity'=>0,'revision'=>'9007199254740993']))]),20,1);
        test_assert_same('2147483647',$exact['current']);test_assert_same('2147483647',$exact['change']);test_assert_same('9007199254740993',$exact['revision']);
        test_assert_same(null,StoreStockHistoryEntry::fromRow($row,21,1));
        test_assert_same(null,StoreStockHistoryEntry::fromRow(array_replace($row,['context_json'=>'broken']),20,1));
    },
    'History hides unrelated actor identities and escapes current option and editor names' => static function():void {
        with_store_products_fixture(static function(callable $send,PDO $db):void {
            stock_history_seed($send);$db->exec("UPDATE users SET name='<script>owner</script>' WHERE id=1");
            stock_history_audit($db,stock_history_context(),'store.variant_draft_saved','website_store_variant',1,2);
            $reply=$send('GET','/services/10/store/products/1/variants/1/stock-history');
            test_assert_same(200,$reply['status']);test_assert_true(str_contains($reply['body'],'&lt;script&gt;owner&lt;/script&gt;'));
            test_assert_true(!str_contains($reply['body'],'<script>owner</script>'));test_assert_true(str_contains($reply['body'],'Editor unavailable'));
            test_assert_true(!str_contains($reply['body'],'Other owner'));test_assert_true(str_contains($reply['body'],'Blue &lt;b&gt;glaze&lt;/b&gt;'));
        });
    },
    'Stock history rejects stale actor authority enrollment and unsupported roles with private responses' => static function():void {
        with_store_products_fixture(static function(callable $send,PDO $db):void {
            stock_history_seed($send);$path='/services/10/store/products/1/variants/1/stock-history';
            foreach(["UPDATE users SET is_active=0 WHERE id=1","DELETE FROM user_roles WHERE user_id=1","INSERT INTO user_roles VALUES(1,2)","UPDATE users SET customer_id=2 WHERE id=1"] as $change){
                $db->beginTransaction();$db->exec($change);test_assert_same(403,$send('GET',$path)['status']);$db->rollBack();
            }
            foreach([[null,['customer'],302],[1,['support'],403],[1,['admin','customer'],302]] as [$customer,$roles,$status]) {
                $reply=$send('GET',$path,[],$customer,$roles);test_assert_same($status,$reply['status']);test_assert_same('private, no-store, max-age=0',$reply['headers']['Cache-Control']);
            }
            $db->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');test_assert_same(404,$send('GET',$path)['status']);
        });
    },
    'History keeps safe editor context and rejects malformed history cursors without trusting destinations' => static function():void {
        with_store_products_fixture(static function(callable $send):void {
            stock_history_seed($send);$path='/services/10/store/products/1/variants/1/stock-history';
            foreach(['before=0','before[]=1','before=https%3A%2F%2Fexample.invalid','before=9999999999999999999999999'] as $query) {
                $reply=$send('GET',$path.'?'.$query);test_assert_same(404,$reply['status']);test_assert_same('nosniff',$reply['headers']['X-Content-Type-Options']);
            }
            $reply=$send('GET',$path.'?list_before=https%3A%2F%2Fexample.invalid&stock[]=low&q[]=bad&return=https%3A%2F%2Fevil.invalid');
            test_assert_same(200,$reply['status']);test_assert_true(!str_contains($reply['body'],'evil.invalid'));test_assert_true(!str_contains($reply['body'],'example.invalid'));
            test_assert_true(str_contains($reply['body'],'href="/services/10/store/products/1/variants/1">Back to saved variant'));
            $edit=$send('GET','/services/10/store/products/1/variants/1?before=4&stock=low&q=Blue');
            test_assert_true(str_contains($edit['body'],'/stock-history?stock=low&amp;q=Blue&amp;list_before=4" target="_blank" rel="noopener noreferrer"'));
        });
    },
    'History empty and unavailable storage states remain read only and give native recovery' => static function():void {
        with_store_products_fixture(static function(callable $send,PDO $db):void {
            stock_history_seed($send);$db->exec("DELETE FROM audit_logs WHERE action='store.variant_draft_saved'");
            $path='/services/10/store/products/1/variants/1/stock-history';$before=stock_history_state($db);
            $empty=$send('GET',$path);test_assert_same(200,$empty['status']);test_assert_true(str_contains($empty['body'],'No stock records to show'));
            test_assert_same($before,stock_history_state($db));
            $db->exec('ALTER TABLE audit_logs RENAME TO held_history_audits');$failed=$send('GET',$path);
            test_assert_same(503,$failed['status']);test_assert_same('private, no-store, max-age=0',$failed['headers']['Cache-Control']);
            test_assert_true(str_contains($failed['body'],'Viewing history does not change your stock'));
        });
    },
];
