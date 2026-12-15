<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/StoreProductsFixture.php';

function store_product_inline_fields(array $changes=[]):array
{
    return $changes+store_product_draft(['revision'=>'1','draft_identity'=>'1:1:10:20:1','draft_request_id'=>str_repeat('c',32),
        'image_asset_id'=>'','image_alt_text'=>'']);
}
function store_product_inline_post(callable $send,array $fields,string $path='/services/10/store/products/1',?int $customer=1,array $roles=['customer']):array
{
    return $send('POST',$path,$fields,$customer,$roles,['HTTP_ACCEPT'=>'application/json']);
}

return [
    'Inline Store receipts describe only the committed canonical product and preserve quotes stock and public files'=>static function():void {
        with_store_products_fixture(static function($send,PDO $pdo,$fixture,$app):void {
            test_assert_same(302,$send('POST','/services/10/store/products/new',store_product_draft())['status']);
            $asset=seed_store_product_photo($pdo,$fixture);
            $r=store_product_inline_post($send,store_product_inline_fields(['name'=>' Canonical mug ','sku'=>' calm-01 ','price'=>' 14.5 ',
                'description'=>" First paragraph.\n\nSecond paragraph. ",'image_asset_id'=>(string)$asset['id'],'image_alt_text'=>' Blue glaze ']));
            test_assert_same(200,$r['status']);test_assert_same('private, no-store',$r['headers']['Cache-Control']);
            $body=json_decode($r['body'],true,32,JSON_THROW_ON_ERROR);test_assert_same(true,$body['ok']);
            test_assert_same(str_repeat('c',32),$body['request_id']);test_assert_same('1:1:10:20:1',$body['identity']);$receipt=$body['receipt'];
            test_assert_same(['service_id'=>'10','product_id'=>'1','previous_revision'=>'1','revision'=>'2','values'=>[
                'name'=>'Canonical mug','sku'=>'CALM-01','description'=>"First paragraph.\n\nSecond paragraph.",'price'=>'14.50','available'=>'1',
                'image_asset_id'=>(string)$asset['id'],'image_alt_text'=>'Blue glaze']],$receipt);
            $app->storeProducts()->saveDraft(1,10,1,2,store_product_draft(['name'=>'Peer later']),1);
            test_assert_same('2',$receipt['revision']);test_assert_same('Canonical mug',$receipt['values']['name']);
            test_assert_same(409,store_product_inline_post($send,store_product_inline_fields())['status']);
            foreach(['jobs','website_store_variants','website_store_checkout_drafts'] as $table)test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
            test_assert_same(['.','..'],scandir($fixture->root.'/published'));test_assert_true(is_file($asset['disk']));
        });
    },
    'Inline Store gives exact guidance for ordinary invalid prices without returning internal notices'=>static function():void {
        $diagnostic = new App\Services\StoreProductValidation('Internal diagnostic reference 42');
        test_assert_same('Check the product details and try again. Your edits have not been saved.', $diagnostic->draftNotice());
        test_assert_same('Internal diagnostic reference 42', $diagnostic->getMessage());
        with_store_products_fixture(static function($send, PDO $pdo):void {
            test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
            $before = $pdo->query('SELECT * FROM website_store_products')->fetchAll();
            $response = store_product_inline_post($send, store_product_inline_fields(['price'=>'1.001']));
            test_assert_same(422, $response['status']);
            $body = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
            test_assert_same('Enter a valid USD price with up to two decimal places, such as 19.99.', $body['errors']['draft']);
            test_assert_same($before, $pdo->query('SELECT * FROM website_store_products')->fetchAll());
        });
    },
    'Inline Store validation malformed bindings and query CSRF never alter the saved product'=>static function():void {
        with_store_products_fixture(static function($send,PDO $pdo):void {
            $send('POST','/services/10/store/products/new',store_product_draft());
            $before=$pdo->query('SELECT * FROM website_store_products')->fetchAll();
            foreach([['name'=>''],['name'=>[]],['sku'=>'../unsafe'],['price'=>'1.001'],['description'=>str_repeat('é',2001)],
                ['image_asset_id'=>['1']],['image_asset_id'=>'999'],['available'=>'yes'],['revision'=>'01'],['revision'=>'0'],['revision'=>''],
                ['draft_identity'=>'2:1:10:20:1'],['draft_request_id'=>[]],['draft_request_id'=>''],['_csrf'=>'wrong']] as $change){
                $r=store_product_inline_post($send,store_product_inline_fields($change));test_assert_true(in_array($r['status'],[403,409,419,422],true));
                $body=json_decode($r['body'],true,32,JSON_THROW_ON_ERROR);test_assert_same(false,$body['ok']);test_assert_true(!isset($body['receipt']));
                test_assert_same($before,$pdo->query('SELECT * FROM website_store_products')->fetchAll());
            }
            $values=store_product_inline_fields();unset($values['_csrf']);
            test_assert_same(419,store_product_inline_post($send,$values,'/services/10/store/products/1?_csrf=store-fixture-token')['status']);
            test_assert_same($before,$pdo->query('SELECT * FROM website_store_products')->fetchAll());
        });
    },
    'Inline Store update audit and deferred commit failures roll back without an acknowledgement'=>static function():void {
        foreach(['product','audit','commit'] as $failure)with_store_products_fixture(static function($send,PDO $pdo)use($failure):void {
            $send('POST','/services/10/store/products/new',store_product_draft());$before=[];
            foreach(['website_store_products','audit_logs'] as $table)$before[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
            if($failure==='commit'){
                $pdo->exec('CREATE TABLE store_inline_commit_probe(customer_id INTEGER REFERENCES customers(id) DEFERRABLE INITIALLY DEFERRED)');
                $pdo->exec('CREATE TRIGGER deny_inline_product AFTER INSERT ON audit_logs BEGIN INSERT INTO store_inline_commit_probe VALUES(999); END');
            }else{
                [$verb,$table]=$failure==='product'?['UPDATE','website_store_products']:['INSERT','audit_logs'];
                $pdo->exec('CREATE TRIGGER deny_inline_product BEFORE '.$verb.' ON '.$table." BEGIN SELECT RAISE(ABORT,'PRIVATE-SQL-DETAIL'); END");
            }
            $r=store_product_inline_post($send,store_product_inline_fields(['name'=>'Unconfirmed write']));test_assert_same(503,$r['status']);
            test_assert_true(!str_contains($r['body'],'PRIVATE-SQL-DETAIL')&&!isset(json_decode($r['body'],true)['receipt']));test_assert_same(false,$pdo->inTransaction());
            foreach($before as $table=>$rows)test_assert_same($rows,$pdo->query('SELECT * FROM '.$table)->fetchAll());
        });
    },
    'Inline Store session actor site and enrollment changes cannot save a draft'=>static function():void {
        foreach(['guest','admin','other-customer','other-site','other-actor','during-write','inactive','revoked','transferred'] as $case){
            with_store_products_fixture(static function($send,PDO $pdo,$fixture,$app,$auth)use($case):void {
                $send('POST','/services/10/store/products/new',store_product_draft());$before=$pdo->query('SELECT * FROM website_store_products')->fetchAll();
                $customer=1;$roles=['customer'];$path='/services/10/store/products/1';
                if($case==='guest')$customer=null;
                elseif($case==='admin')$roles=['customer','admin'];
                elseif($case==='other-customer')$customer=2;
                elseif($case==='other-site')$path='/services/11/store/products/1';
                elseif($case==='other-actor')$auth->actorId=2;
                elseif($case==='during-write'){$auth->reads=0;$auth->onRead=static function(int $n)use($auth):void{if($n===2)$auth->actorId=2;};}
                elseif($case==='inactive')$pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
                elseif($case==='revoked')$pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
                else $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
                $r=store_product_inline_post($send,store_product_inline_fields(),$path,$customer,$roles);
                test_assert_true(in_array($r['status'],[401,403,404],true),$case);test_assert_same($before,$pdo->query('SELECT * FROM website_store_products')->fetchAll());
                test_assert_same(false,$pdo->inTransaction());
            });
        }
    },
];
