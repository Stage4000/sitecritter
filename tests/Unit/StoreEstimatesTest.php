<?php

declare(strict_types=1);

use App\Services\StoreEstimateMath;
use App\Services\StoreProductConflict;

require_once dirname(__DIR__) . '/Support/StoreEstimatesFixture.php';

return [
    'Working estimate search scopes literal names before paging and returns to the same list' => static function (): void {
        with_store_estimates_fixture(static function (callable $send, PDO $db, object $fixture, App\Application $app): void {
            $model = $app->storeEstimates();
            $path = '/services/10/store/estimates';
            for ($i = 1; $i <= 26; $i++) {
                $model->create(1, 10, 1, sprintf('Bulk %%_! estimate %02d', $i), '', hash('sha256', 'literal-' . $i));
            }
            $model->create(1, 10, 1, 'Unmatched title', '%_! is only in notes', hash('sha256', 'notes'));
            $model->create(1, 11, 1, 'Private %_! second site', '', hash('sha256', 'other-site'));
            $before = estimate_database_state($db);
            $query = '?q=%25_%21';
            $first = $send('GET', $path . $query);
            test_assert_same(200, $first['status']);
            foreach (['Unmatched title', 'Private %_! second site', 'Bulk %_! estimate 01'] as $absent) {
                test_assert_true(!str_contains($first['body'], $absent));
            }
            test_assert_true(str_contains($first['body'], 'Bulk %_! estimate 26'));
            test_assert_true(str_contains($first['body'], $path . $query . '&amp;before=2">Older estimates'));
            $older = $send('GET', $path . $query . '&before=2');
            test_assert_true(str_contains($older['body'], 'Bulk %_! estimate 01'));
            test_assert_true(str_contains($older['body'], $path . '/1' . $query . '&amp;before=2'));
            $detail = $send('GET', $path . '/1' . $query . '&before=2');
            test_assert_true(str_contains($detail['body'], $path . $query . '&amp;before=2">Back to estimate results'));
            $none = $send('GET', $path . '?q=missing');
            test_assert_true(str_contains($none['body'], 'No matching estimates'));
            test_assert_same(404, $send('GET', $path . '?q[]=bad')['status']);
            test_assert_same(404, $send('GET', $path . '?q=' . str_repeat('x', 81))['status']);
            test_assert_same(404, $send('GET', $path . $query, [], 2)['status']);
            test_assert_same($before, estimate_database_state($db));
        });
    },
    'Working estimate list exposes older and newest cursors beyond the first 25' => static function (): void {
        with_store_estimates_fixture(static function (callable $send, PDO $db, object $fixture, App\Application $app): void {
            $path = '/services/10/store/estimates';
            for ($i = 1; $i <= 26; $i++) {
                $app->storeEstimates()->create(1, 10, 1, sprintf('Paged estimate %02d', $i), '', hash('sha256', 'estimate-page-' . $i));
            }
            $before = estimate_database_state($db);
            $first = $send('GET', $path);
            test_assert_same(200, $first['status']);
            test_assert_true(str_contains($first['body'], 'Paged estimate 26') && !str_contains($first['body'], 'Paged estimate 01'));
            test_assert_true(str_contains($first['body'], 'href="' . $path . '?before=2">Older estimates'));
            $older = $send('GET', $path . '?before=2');
            test_assert_same(200, $older['status']);
            test_assert_true(str_contains($older['body'], 'Paged estimate 01') && !str_contains($older['body'], 'Paged estimate 02'));
            test_assert_true(str_contains($older['body'], 'href="' . $path . '">Newest estimates') && !str_contains($older['body'], '>Older estimates'));
            $empty = $send('GET', $path . '?before=1');
            test_assert_same(200, $empty['status']);
            test_assert_true(str_contains($empty['body'], 'No older working estimates') && str_contains($empty['body'], '>Newest estimates'));
            test_assert_same($before, estimate_database_state($db));
        });
    },
    'Owners assemble products and options, save all quantities and freeze an immutable multi-item copy' => static function (): void {
        with_store_estimates_fixture(static function (callable $send, PDO $db, object $fixture, App\Application $app, App\Services\AuthService $auth): void {
            $base='/services/10/store'; $path=$base.'/estimates/1'; $model=$app->storeEstimates();
            test_assert_same(302,$send('POST',$base.'/products/new',store_product_draft())['status']);
            test_assert_same(302,$send('POST',$base.'/products/new',store_product_draft(['name'=>'Pen','sku'=>'PEN','price'=>'0.10']))['status']);
            test_assert_same(302,$send('POST',$base.'/products/1/variants/new',store_variant_draft(['stock_quantity'=>'8']))['status']);
            $create=$send('POST',$base.'/estimates/new',estimate_create_fields());
            test_assert_same(302,$create['status']);test_assert_same($path,$create['headers']['Location']);
            $add=['_csrf'=>'store-fixture-token','operation_key'=>hash('sha256','add-blue'),'revision'=>'1','product_id'=>'1','variant_id'=>'1',
                'product_revision'=>'1','variant_revision'=>'1','quantity'=>'2'];
            test_assert_same(302,$send('POST',$path.'/items/new',$add)['status']);
            $model->add(1,10,1,1,2,2,null,1,null,'3',hash('sha256','add-pen'));
            $working=$send('GET',$path);test_assert_same(200,$working['status']);
            test_assert_true(str_contains($working['body'],'Office kit') && str_contains($working['body'],'40.10 USD'));
            $save=['_csrf'=>'store-fixture-token','operation_key'=>hash('sha256','freeze'),'revision'=>'3','title'=>'Office <b>kit</b>',
                'notes'=>"Private\nnotes",'quantities'=>[1=>'3',2=>'4'],'intent'=>'copy'];
            $saved=$send('POST',$path,$save);test_assert_same(302,$saved['status']);test_assert_same($path.'/copies/1',$saved['headers']['Location']);
            $copy=$send('GET',$path.'/copies/1');test_assert_same(200,$copy['status']);
            test_assert_true(str_contains($copy['body'],'Office &lt;b&gt;kit&lt;/b&gt;') && str_contains($copy['body'],'60.10 USD'));
            $before=estimate_database_state($db);
            $textPath=$path.'/copies/1?download=text';
            $file=$send('GET',$textPath);
            test_assert_same(200,$file['status']);
            test_assert_same('attachment; filename="sitecritter-estimate-1.txt"',$file['headers']['Content-Disposition']);
            test_assert_same('text/plain; charset=utf-8',$file['headers']['Content-Type']);
            test_assert_same('private, no-store, max-age=0',$file['headers']['Cache-Control']);
            test_assert_same('no-referrer',$file['headers']['Referrer-Policy']);
            test_assert_true(str_contains($file['body'],"Pen\n  Quantity: 4\n  Unit price: 0.10 USD\n  Line subtotal: 0.40 USD"));
            test_assert_true(str_contains($file['body'],'Fixed item total: 60.10 USD'));
            foreach (['Office <b>kit</b>','Private','PEN'] as $private) {
                test_assert_true(!str_contains($file['body'],$private));
            }
            // The fixture resets the session on dispatch; install the flag when auth loads.
            $auth->onRead=static function (): void { $_SESSION['admin_customer_preview']=true; };
            try {
                $denied=$send('GET',$textPath);
                test_assert_same(404,$denied['status']);
                test_assert_true(!isset($denied['headers']['Content-Disposition']));
            } finally { $auth->onRead=null; }
            foreach ([[$textPath,2],[str_replace('/10/','/11/',$textPath),1],[str_replace('/copies/1','/copies/999',$textPath),1]] as [$foreign,$actor]) {
                $denied=$send('GET',$foreign,[],$actor);
                test_assert_same(404,$denied['status']);
                test_assert_true(!isset($denied['headers']['Content-Disposition']) && !str_contains($denied['body'],'60.10'));
            }
            test_assert_same($before,estimate_database_state($db));
            test_assert_same(302,$send('POST',$path,$save)['status']);test_assert_same($before,estimate_database_state($db));
            $model->remove(1,10,1,1,4,2,hash('sha256','remove-pen'));
            test_assert_same(200,$send('GET',$path.'/copies/1')['status']);
            test_assert_true(str_contains($send('GET',$path.'/copies/1')['body'],'60.10 USD'));
            test_assert_same($file['body'],$send('GET',$textPath)['body']);
            test_assert_same(8,(int)$db->query('SELECT stock_quantity FROM website_store_variants WHERE id=1')->fetchColumn());
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn());
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn());test_assert_same(['.','..'],scandir($fixture->root.'/published'));
        });
    },
    'Estimate arithmetic is integer exact at zero, decimal cents and native integer boundaries' => static function (): void {
        test_assert_same(0,StoreEstimateMath::unitPrice('0.00'));test_assert_same(10,StoreEstimateMath::unitPrice('0.10'));
        test_assert_same(3,StoreEstimateMath::quantity('0003'));
        test_assert_same(PHP_INT_MAX,StoreEstimateMath::total([['unit_price_minor'=>PHP_INT_MAX,'quantity'=>1,'subtotal_minor'=>PHP_INT_MAX]]));
        foreach (['0','-1','1.5','1e2','2147483648',[],true] as $bad) { test_assert_throws(fn()=>StoreEstimateMath::quantity($bad),DomainException::class); }
        test_assert_throws(fn()=>StoreEstimateMath::subtotal(PHP_INT_MAX,2),DomainException::class);
        test_assert_throws(fn()=>StoreEstimateMath::total([['unit_price_minor'=>PHP_INT_MAX,'quantity'=>1,'subtotal_minor'=>PHP_INT_MAX],['unit_price_minor'=>1,'quantity'=>1,'subtotal_minor'=>1]]),DomainException::class);
        test_assert_throws(fn()=>StoreEstimateMath::total([['unit_price_minor'=>10,'quantity'=>2,'subtotal_minor'=>21]]),DomainException::class);
    },
    'Catalog changes require explicit line review and never rewrite an earlier fixed copy' => static function (): void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$product='/services/10/store/products/1';
            $send('POST','/services/10/store/products/new',store_product_draft());
            $model->create(1,10,1,'Kit','',hash('sha256','create'));
            $model->add(1,10,1,1,1,1,null,1,null,'2',hash('sha256','add'));
            $model->saveCopy(1,10,1,1,2,'Kit','',[1=>'2'],hash('sha256','old-copy'));
            $old=$db->query('SELECT * FROM website_store_estimate_copy_lines')->fetchAll();
            $send('POST',$product,store_product_draft(['revision'=>'1','name'=>'Renamed mug','sku'=>'NEW','price'=>'25']));
            test_assert_same('changed',$model->workspace(1,10,1)['lines'][0]['source_status']);
            test_assert_throws(fn()=>$model->saveCopy(1,10,1,1,2,'New kit','',[1=>'2'],hash('sha256','stale-copy')),StoreProductConflict::class);
            test_assert_throws(fn()=>$model->saveDraft(1,10,1,1,2,'Kit','',[1=>'3'],hash('sha256','stale-quantity')),StoreProductConflict::class);
            test_assert_same('Kit',$db->query('SELECT title FROM website_store_estimates')->fetchColumn());
            $review=$send('GET','/services/10/store/estimates/1/items/1/review');
            test_assert_same(200,$review['status']);test_assert_true(str_contains($review['body'],'19.90 USD')&&str_contains($review['body'],'25.00 USD'));
            $model->acceptTerms(1,10,1,1,2,1,2,null,'3',hash('sha256','accept-current'));
            test_assert_same('current',$model->workspace(1,10,1)['lines'][0]['source_status']);
            $new=$model->saveCopy(1,10,1,1,3,'New kit','',[1=>'3'],hash('sha256','new-copy'));
            test_assert_same(2,$new['copy_id']);test_assert_same(7500,$model->copy(1,10,1,2)['totalMinor']);
            test_assert_same(3980,$model->copy(1,10,1,1)['totalMinor']);test_assert_same($old,$db->query('SELECT * FROM website_store_estimate_copy_lines WHERE copy_id=1')->fetchAll());
            $send('POST',$product,store_product_draft(['revision'=>'2','available'=>'0']));
            test_assert_same('unavailable',$model->workspace(1,10,1)['lines'][0]['source_status']);
            $state=estimate_database_state($db);
            test_assert_throws(fn()=>$model->saveCopy(1,10,1,1,4,'Another kit','',[1=>'3'],hash('sha256','unavailable-copy')),StoreProductConflict::class);
            test_assert_same($state,estimate_database_state($db));
            $db->exec("UPDATE website_store_products SET price_usd='invalid' WHERE id=1");
            test_assert_same(200,$send('GET','/services/10/store/estimates/1')['status']);
            test_assert_true(!str_contains($send('GET','/services/10/store/estimates/1/items/1/review')['body'],'Accept current terms for this item'));
            $model->remove(1,10,1,1,4,1,hash('sha256','remove-broken'));
            test_assert_same([],$model->workspace(1,10,1)['lines']);test_assert_same(7500,$model->copy(1,10,1,2)['totalMinor']);
        });
    },
    'All entered quantities and details commit together or remain completely unchanged' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$base='/services/10/store';
            foreach([['Mug','MUG','19.90'],['Pen','PEN','0.10']] as [$name,$sku,$price])$send('POST',$base.'/products/new',store_product_draft(compact('name','sku','price')));
            $model->create(1,10,1,'Old title','Old notes',hash('sha256','create'));
            $model->add(1,10,1,1,1,1,null,1,null,'2',hash('sha256','first'));
            $model->add(1,10,1,1,2,2,null,1,null,'3',hash('sha256','second'));
            $before=estimate_database_state($db);
            $fields=['_csrf'=>'store-fixture-token','operation_key'=>hash('sha256','form'),'revision'=>'3','title'=>'Keep my new title','notes'=>'Keep my private note','quantities'=>[1=>'4',2=>'bad'],'intent'=>'draft'];
            $invalid=$send('POST',$base.'/estimates/1',$fields);test_assert_same(422,$invalid['status']);
            foreach(['Keep my new title','Keep my private note','value="4"','value="bad"','data-workspace-unsaved="true"'] as $retained)test_assert_true(str_contains($invalid['body'],$retained));
            test_assert_same($before,estimate_database_state($db));
            $fields['quantities'][2]='5';test_assert_same(302,$send('POST',$base.'/estimates/1',$fields)['status']);
            $draft=$model->workspace(1,10,1);test_assert_same(4,(int)$draft['estimate']['revision']);test_assert_same(8010,$draft['totalMinor']);
            test_assert_same('Keep my new title',$draft['estimate']['title']);test_assert_same([4,5],array_map(static fn(array $line):int=>(int)$line['quantity'],$draft['lines']));
            $after=estimate_database_state($db);test_assert_same(302,$send('POST',$base.'/estimates/1',$fields)['status']);test_assert_same($after,estimate_database_state($db));
            test_assert_throws(fn()=>$model->saveDraft(1,10,1,1,4,'Sneaky','',[1=>'1'],hash('sha256','missing-line')),StoreProductConflict::class);
            test_assert_throws(fn()=>$model->saveDraft(1,10,1,1,4,'Sneaky','',[1=>'1',2=>'1',999=>'1'],hash('sha256','extra-line')),StoreProductConflict::class);
            foreach (['01', '+1', '1 ', '9999999999999999999999'] as $invalidLine) {
                test_assert_throws(fn()=>$model->saveDraft(1,10,1,1,4,'Old title','',[$invalidLine=>'1',2=>'5'],hash('sha256','corrupt-key')),DomainException::class);
                test_assert_same($after,estimate_database_state($db));
            }
            test_assert_same($after,estimate_database_state($db));
            $model->saveDraft(1,10,1,1,4,'Keep my new title','Keep my private note',[2=>'5',1=>'4'],hash('sha256','no-op'));
            test_assert_same(4,(int)$db->query('SELECT revision FROM website_store_estimates')->fetchColumn());
        });
    },
    'Operation replay binds actor action revision target and complete payload before any second mutation' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$send('POST','/services/10/store/products/new',store_product_draft());
            $key=hash('sha256','create');$first=$model->create(1,10,1,'Kit','Line one\r\nLine two',$key);
            test_assert_same($first,$model->create(1,10,1,' Kit ','Line one\r\nLine two',$key));
            $state=estimate_database_state($db);
            test_assert_throws(fn()=>$model->create(1,10,1,'Changed','',$key),StoreProductConflict::class);
            test_assert_throws(fn()=>$model->create(1,10,1,'Kit','','not-a-key'),StoreProductConflict::class);test_assert_same($state,estimate_database_state($db));
            $addKey=hash('sha256','add');$added=$model->add(1,10,1,1,1,1,null,1,null,'2',$addKey);
            $model->saveDraft(1,10,1,1,2,'Kit','',[1=>'3'],hash('sha256','quantity'));
            $state=estimate_database_state($db);test_assert_same($added,$model->add(1,10,1,1,1,1,null,1,null,'2',$addKey));
            test_assert_same($state,estimate_database_state($db));
            test_assert_throws(fn()=>$model->add(1,10,1,1,1,1,null,1,null,'3',$addKey),StoreProductConflict::class);
            test_assert_throws(fn()=>$model->remove(1,10,1,1,3,1,$addKey),StoreProductConflict::class);
            $copyKey=hash('sha256','copy');$copied=$model->saveCopy(1,10,1,1,3,'Kit','',[1=>'3'],$copyKey);
            $model->remove(1,10,1,1,3,1,hash('sha256','remove'));
            $state=estimate_database_state($db);test_assert_same($copied,$model->saveCopy(1,10,1,1,3,'Kit','',[1=>'3'],$copyKey));
            test_assert_same($state,estimate_database_state($db));
            $again=$model->create(1,11,1,'Second site','',$key);test_assert_true($again['estimate_id']!==$first['estimate_id']);
        });
    },
    'Current actor and website authority is rechecked even for a matching successful replay' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$key=hash('sha256','authority');$model->create(1,10,1,'Private kit','',$key);
            $state=estimate_database_state($db);
            foreach([
                ['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1'],
                ['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,1)'],
                ['INSERT INTO user_roles VALUES(1,2)','DELETE FROM user_roles WHERE user_id=1 AND role_id=2'],
                ['UPDATE users SET customer_id=2 WHERE id=1','UPDATE users SET customer_id=1 WHERE id=1'],
            ] as [$revoke,$restore]){
                $db->exec($revoke);test_assert_throws(fn()=>$model->create(1,10,1,'Private kit','',$key),App\Services\StoreWritePermissionChanged::class);
                test_assert_same($state,estimate_database_state($db));$db->exec($restore);
            }
            $db->exec('UPDATE services SET customer_id=2 WHERE id=10');
            test_assert_throws(fn()=>$model->create(1,10,1,'Private kit','',$key),DomainException::class);
            test_assert_throws(fn()=>$model->workspace(2,10,1),App\Services\StoreEstimateNotFound::class);
            test_assert_same($state,estimate_database_state($db));
        });
    },
    'Every estimate read and write remains bound to its customer website and parent record' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$base='/services/10/store/estimates';
            $send('POST','/services/10/store/products/new',store_product_draft());
            $model->create(1,10,1,'Secret first site','',hash('sha256','one'));
            $model->add(1,10,1,1,1,1,null,1,null,'2',hash('sha256','line'));
            $model->saveCopy(1,10,1,1,2,'Secret first site','',[1=>'2'],hash('sha256','copy'));
            $model->create(1,11,1,'Second site','',hash('sha256','two'));
            $before=estimate_database_state($db);
            foreach([$base,$base.'/new',$base.'/1',$base.'/1/items/new',$base.'/1/items/1/review',$base.'/1/items/1/remove',$base.'/1/copies/1'] as $path){
                test_assert_same('/login',$send('GET',$path,[],null)['headers']['Location']);
                foreach([[2,['customer']],[1,['support']]] as [$customer,$roles]){
                    $denied=$send('GET',$path,[],$customer,$roles);test_assert_same(404,$denied['status']);test_assert_true(!str_contains($denied['body'],'Secret first site'));
                }
                test_assert_same('/admin',$send('GET',$path,[],1,['admin','customer'])['headers']['Location']);
            }
            foreach(['/services/11/store/estimates/1','/services/10/store/estimates/2','/services/11/store/estimates/2/items/1/review','/services/11/store/estimates/2/copies/1'] as $path)test_assert_same(404,$send('GET',$path)['status']);
            $post=['_csrf'=>'store-fixture-token','operation_key'=>hash('sha256','foreign'),'revision'=>'2','title'=>'No','notes'=>'','quantities'=>[1=>'9'],'intent'=>'draft'];
            foreach([$base.'/1',$base.'/1/items/new',$base.'/1/items/1/review',$base.'/1/items/1/remove'] as $path){
                test_assert_same(404,$send('POST',$path,$post,2)['status']);test_assert_same(404,$send('POST',$path,$post,1,['support'])['status']);
            }
            test_assert_same(404,$send('POST','/services/11/store/estimates/2/items/1/remove',['revision'=>'1']+$post)['status']);
            test_assert_same(404,$send('GET',$base.'/1/items/new?product=999')['status']);
            test_assert_same(404,$send('GET',$base.'/1/items/new?product[]=1')['status']);
            test_assert_same($before,estimate_database_state($db));
            $blocked=$send('POST',$base.'/1',['_csrf'=>'bad']+$post);test_assert_same(422,$blocked['status']);test_assert_true(str_contains($blocked['body'],'session needs refreshing'));
            test_assert_same($before,estimate_database_state($db));
        });
    },
    'Stale tabs pause with retained entries and no silently rebound edit form' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$send('POST','/services/10/store/products/new',store_product_draft());
            $model->create(1,10,1,'Kit','',hash('sha256','one'));
            $model->add(1,10,1,1,1,1,null,1,null,'2',hash('sha256','two'));
            $model->saveDraft(1,10,1,1,2,'Saved elsewhere','',[1=>'3'],hash('sha256','other-tab'));
            $before=estimate_database_state($db);
            $result=$send('POST','/services/10/store/estimates/1',['_csrf'=>'store-fixture-token','operation_key'=>hash('sha256','stale'),
                'revision'=>'2','title'=>'Keep my <b>entry</b>','notes'=>'Private retained','quantities'=>[1=>'7'],'intent'=>'copy']);
            test_assert_same(409,$result['status']);test_assert_true(str_contains($result['body'],'Keep my &lt;b&gt;entry&lt;/b&gt;')&&str_contains($result['body'],'Private retained'));
            test_assert_true(str_contains($result['body'],'Item line 1: 7')&&str_contains($result['body'],'target="_blank" rel="noopener"'));
            test_assert_true(!str_contains($result['body'],'name="intent"'));
            test_assert_same($before,estimate_database_state($db));
            $db->exec('ALTER TABLE website_store_estimate_operations RENAME TO held_estimate_operations');
            try{$unknown=$send('POST','/services/10/store/estimates/1',['_csrf'=>'store-fixture-token','operation_key'=>hash('sha256','storage'),
                'revision'=>'3','title'=>'Retained after storage failure','notes'=>'','quantities'=>[1=>'3'],'intent'=>'draft']);
                test_assert_same(503,$unknown['status']);test_assert_true(str_contains($unknown['body'],'could not confirm the save')&&str_contains($unknown['body'],'Retained after storage failure'));
                test_assert_true(!str_contains($unknown['body'],'held_estimate_operations')&&!str_contains($unknown['body'],'name="intent"'));
            }finally{$db->exec('ALTER TABLE held_estimate_operations RENAME TO website_store_estimate_operations');}
            test_assert_same($before,estimate_database_state($db));
        });
    },
    'Audit and operation failures roll back each mutation including all frozen copy lines' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$send('POST','/services/10/store/products/new',store_product_draft());
            $model->create(1,10,1,'Kit','',hash('sha256','one'));
            $model->add(1,10,1,1,1,1,null,1,null,'2',hash('sha256','two'));
            $before=estimate_database_state($db);
            $actions=[
                fn()=>$model->create(1,10,1,'New','',hash('sha256','new')),
                fn()=>$model->saveDraft(1,10,1,1,2,'Changed','',[1=>'3'],hash('sha256','edit')),
                fn()=>$model->remove(1,10,1,1,2,1,hash('sha256','remove')),
                fn()=>$model->saveCopy(1,10,1,1,2,'Kit','',[1=>'2'],hash('sha256','copy')),
            ];
            foreach(['audit_logs','website_store_estimate_operations'] as $table){
                $db->exec("CREATE TRIGGER deny_estimate_write BEFORE INSERT ON $table BEGIN SELECT RAISE(ABORT,'synthetic-estimate-fault'); END");
                try{foreach($actions as $action){test_assert_throws($action,PDOException::class);test_assert_same($before,estimate_database_state($db));}}
                finally{$db->exec('DROP TRIGGER deny_estimate_write');}
            }
            $db->exec("CREATE TRIGGER deny_copy_line BEFORE INSERT ON website_store_estimate_copy_lines BEGIN SELECT RAISE(ABORT,'synthetic-copy-line-fault'); END");
            try{test_assert_throws($actions[3],PDOException::class);test_assert_same($before,estimate_database_state($db));}finally{$db->exec('DROP TRIGGER deny_copy_line');}
            $db->beginTransaction();try{test_assert_throws($actions[0],RuntimeException::class);test_assert_true($db->inTransaction());}finally{$db->rollBack();}
            test_assert_same($before,estimate_database_state($db));
        });
    },
    'Fifty distinct lines and native integer total bounds are enforced without partial additions' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$seed=$db->prepare('INSERT INTO website_store_products(website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES(20,1,:name,:sku,\'\',:price,1,NOW(),NOW())');
            foreach(range(1,53) as $id)$seed->execute(['name'=>'Item '.$id,'sku'=>'ITEM-'.$id,'price'=>$id>51?'99999999.99':'0.01']);
            $model->create(1,10,1,'Fifty lines','',hash('sha256','fifty'));
            foreach(range(1,50) as $id)$model->add(1,10,1,1,$id,$id,null,1,null,'1',hash('sha256','line-'.$id));
            $before=estimate_database_state($db);
            test_assert_throws(fn()=>$model->add(1,10,1,1,51,51,null,1,null,'1',hash('sha256','line-51')),DomainException::class);
            test_assert_same($before,estimate_database_state($db));
            $quantities=array_fill_keys(range(1,50),'1');$copy=$model->saveCopy(1,10,1,1,51,'Fifty lines','',$quantities,hash('sha256','fifty-copy'));
            test_assert_same(50,count($model->copy(1,10,1,$copy['copy_id']??0)['lines']));test_assert_same(50,$model->copy(1,10,1,$copy['copy_id']??0)['totalMinor']);
            $model->create(1,10,1,'Bounded total','',hash('sha256','bound'));
            $units=(string)intdiv(PHP_INT_MAX,9_999_999_999);
            $model->add(1,10,1,2,1,52,null,1,null,$units,hash('sha256','large-one'));
            $before=estimate_database_state($db);
            test_assert_throws(fn()=>$model->add(1,10,1,2,2,53,null,1,null,'1',hash('sha256','overflow-total')),DomainException::class);
            test_assert_same($before,estimate_database_state($db));
            test_assert_throws(fn()=>$model->add(1,10,1,2,2,52,null,1,null,'1',hash('sha256','duplicate')),DomainException::class);
            test_assert_same($before,estimate_database_state($db));
        });
    },
    'Fixed copy history pages remain readable and detect altered snapshot content' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$send('POST','/services/10/store/products/new',store_product_draft());
            $model->create(1,10,1,'Kit','Saved note',hash('sha256','one'));$model->add(1,10,1,1,1,1,null,1,null,'1',hash('sha256','two'));
            $model->saveCopy(1,10,1,1,2,'Kit','Saved note',[1=>'1'],hash('sha256','copy'));
            foreach(range(2,28) as $id){
                $insert=$db->prepare('INSERT INTO website_store_estimate_copies(id,estimate_id,website_id,customer_id,draft_revision,title,notes,currency,total_minor,content_hash,created_at)
                    SELECT :id,estimate_id,website_id,customer_id,:revision,title,notes,currency,total_minor,content_hash,created_at FROM website_store_estimate_copies WHERE id=1');$insert->execute(['id'=>$id,'revision'=>$id+100]);
                $insert=$db->prepare('INSERT INTO website_store_estimate_copy_lines(copy_id,website_id,customer_id,line_number,product_id,product_revision,variant_id,variant_revision,product_name,variant_name,sku,quantity,unit_price_minor,subtotal_minor)
                    SELECT :copy,website_id,customer_id,line_number,product_id,product_revision,variant_id,variant_revision,product_name,variant_name,sku,quantity,unit_price_minor,subtotal_minor FROM website_store_estimate_copy_lines WHERE copy_id=1');$insert->execute(['copy'=>$id]);
            }
            $page=$model->workspace(1,10,1);test_assert_same(25,count($page['copies']));test_assert_same(4,$page['nextCopyBefore']);
            test_assert_same([3,2,1],array_map(static fn(array $copy):int=>(int)$copy['id'],$model->workspace(1,10,1,copyBefore:4)['copies']));
            test_assert_same(200,$send('GET','/services/10/store/estimates/1/copies/1')['status']);
            $db->exec("UPDATE website_store_estimate_copies SET notes='Altered' WHERE id=1");
            test_assert_same(503,$send('GET','/services/10/store/estimates/1/copies/1')['status']);
            test_assert_same(200,$send('GET','/services/10/store/estimates/1/copies/2')['status']);
            $db->exec('UPDATE website_store_estimate_copy_lines SET subtotal_minor=subtotal_minor+1 WHERE copy_id=2');
            test_assert_true($send('GET','/services/10/store/estimates/1/copies/2')['status']>=400);
        });
    },
    'A fixed copy can recover removed lines into a separate working estimate without silently adopting changed prices' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$send('POST','/services/10/store/products/new',store_product_draft());
            $model->create(1,10,1,'Original','Saved note',hash('sha256','one'));
            $model->add(1,10,1,1,1,1,null,1,null,'2',hash('sha256','two'));
            $model->saveCopy(1,10,1,1,2,'Original','Saved note',[1=>'2'],hash('sha256','copy'));
            $model->remove(1,10,1,1,2,1,hash('sha256','remove'));
            $send('POST','/services/10/store/products/1',store_product_draft(['revision'=>'1','price'=>'25']));
            $original=$db->query('SELECT * FROM website_store_estimate_copies')->fetchAll();
            $key=hash('sha256','reuse');$reused=$model->reuseCopy(1,10,1,1,1,'Recovered','Saved note',$key);
            test_assert_same(2,$reused['estimate_id']);$new=$model->workspace(1,10,2);
            test_assert_same('changed',$new['lines'][0]['source_status']);test_assert_same(3980,$new['totalMinor']);
            test_assert_same([],$model->workspace(1,10,1)['lines']);test_assert_same($original,$db->query('SELECT * FROM website_store_estimate_copies')->fetchAll());
            $line=(int)$new['lines'][0]['id'];$before=estimate_database_state($db);
            test_assert_same($reused,$model->reuseCopy(1,10,1,1,1,'Recovered','Saved note',$key));test_assert_same($before,estimate_database_state($db));
            test_assert_throws(fn()=>$model->saveCopy(1,10,1,2,1,'Recovered','Saved note',[$line=>'2'],hash('sha256','unsafe-copy')),StoreProductConflict::class);
            test_assert_same($before,estimate_database_state($db));
            test_assert_same(404,$send('POST','/services/11/store/estimates/2/copies/1/reuse',estimate_create_fields())['status']);
            $model->acceptTerms(1,10,1,2,1,$line,2,null,'2',hash('sha256','adopt'));
            $copy=$model->saveCopy(1,10,1,2,2,'Recovered','Saved note',[$line=>'2'],hash('sha256','new-copy'));
            test_assert_same(5000,$model->copy(1,10,2,$copy['copy_id']??0)['totalMinor']);test_assert_same(3980,$model->copy(1,10,1,1)['totalMinor']);
        });
    },
    'Option stock and zero-price lines remain bounded without reservations or duplicate source lines' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$base='/services/10/store';
            $send('POST',$base.'/products/new',store_product_draft());
            $send('POST',$base.'/products/1/variants/new',store_variant_draft(['stock_quantity'=>'3']));
            $send('POST',$base.'/products/1/variants/new',store_variant_draft(['name'=>'Red','sku'=>'RED','stock_quantity'=>'2']));
            $send('POST',$base.'/products/new',store_product_draft(['name'=>'Free insert','sku'=>'FREE','price'=>'0']));
            $model->create(1,10,1,'Stock bounds','',hash('sha256','create'));
            $model->add(1,10,1,1,1,1,1,1,1,'3',hash('sha256','blue'));
            $before=estimate_database_state($db);
            test_assert_throws(fn()=>$model->add(1,10,1,1,2,1,1,1,1,'1',hash('sha256','duplicate')),DomainException::class);
            test_assert_same($before,estimate_database_state($db));
            $model->add(1,10,1,1,2,1,2,1,1,'2',hash('sha256','red'));
            $send('POST',$base.'/products/1/variants/1',store_variant_draft(['revision'=>'1','stock_quantity'=>'2']));
            $before=estimate_database_state($db);
            test_assert_throws(fn()=>$model->saveCopy(1,10,1,1,3,'Stock bounds','',[1=>'3',2=>'2'],hash('sha256','stale-copy')),StoreProductConflict::class);
            test_assert_throws(fn()=>$model->acceptTerms(1,10,1,1,3,1,1,2,'3',hash('sha256','too-many')),DomainException::class);
            test_assert_same($before,estimate_database_state($db));
            $model->acceptTerms(1,10,1,1,3,1,1,2,'2',hash('sha256','current-stock'));
            $model->add(1,10,1,1,4,2,null,1,null,(string)App\Services\StoreProducts::MAX_STOCK_QUANTITY,hash('sha256','zero'));
            $copy=$model->saveCopy(1,10,1,1,5,'Stock bounds','',[1=>'2',2=>'2',3=>(string)App\Services\StoreProducts::MAX_STOCK_QUANTITY],hash('sha256','copy'));
            $saved=$model->copy(1,10,1,$copy['copy_id']??0);test_assert_same(7960,$saved['totalMinor']);test_assert_same(0,(int)$saved['lines'][2]['subtotal_minor']);
            test_assert_same([2,2],array_map('intval',$db->query('SELECT stock_quantity FROM website_store_variants ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn());test_assert_same(['.','..'],scandir($fixture->root.'/published'));
        });
    },
    'UTF-8 field limits and normalized multiline notes preserve logical replay without accepting malformed values' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $before=estimate_database_state($db);$path='/services/10/store/estimates/new';
            foreach([['title'=>str_repeat('界',151)],['notes'=>str_repeat('📝',2001)],['title'=>['array']],['notes'=>['array']],['title'=>"Bad\nname"],['notes'=>"Bad\0note"],['title'=>"\xff"]] as $bad){
                $result=$send('POST',$path,$bad+estimate_create_fields());test_assert_same(422,$result['status']);test_assert_same($before,estimate_database_state($db));
            }
            $name=str_repeat('界',150);$notes=str_repeat('📝',2000);
            $result=$send('POST',$path,estimate_create_fields(['title'=>$name,'notes'=>$notes]));test_assert_same(302,$result['status']);
            test_assert_same($name,$db->query('SELECT title FROM website_store_estimates WHERE id=1')->fetchColumn());test_assert_same($notes,$db->query('SELECT notes FROM website_store_estimates WHERE id=1')->fetchColumn());
            $model=$app->storeEstimates();$key=hash('sha256','newlines');$first=$model->create(1,10,1,'Line note',"One\r\nTwo\rThree",$key);
            $before=estimate_database_state($db);test_assert_same($first,$model->create(1,10,1,' Line note ',"One\nTwo\nThree",$key));test_assert_same($before,estimate_database_state($db));
            test_assert_same("One\nTwo\nThree",$db->query('SELECT notes FROM website_store_estimates WHERE id=2')->fetchColumn());
        });
    },
    'An actor revoked after the route check cannot mutate or replay an estimate operation' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app,App\Services\AuthService $auth):void {
            $model=$app->storeEstimates();$key=hash('sha256','previous');$model->create(1,10,1,'Saved','',$key);$before=estimate_database_state($db);
            $next=$auth->reads+1;$auth->onRead=static function(int $reads)use($db,$next):void{if($reads===$next)$db->exec('UPDATE users SET is_active=0 WHERE id=1');};
            try{$result=$send('POST','/services/10/store/estimates/new',estimate_create_fields(['operation_key'=>$key,'title'=>'Saved','notes'=>'']));
                test_assert_same(409,$result['status']);test_assert_true(str_contains($result['body'],'permissions changed'));test_assert_same($before,estimate_database_state($db));
            }finally{$auth->onRead=null;$db->exec('UPDATE users SET is_active=1 WHERE id=1');}
            $next=$auth->reads+1;$auth->onRead=static function(int $reads)use($db,$next):void{if($reads===$next)$db->exec('INSERT INTO user_roles VALUES(1,2)');};
            try{$result=$send('POST','/services/10/store/estimates/1',['_csrf'=>'store-fixture-token','operation_key'=>hash('sha256','late-admin'),
                'revision'=>'1','title'=>'Retained but not saved','notes'=>'','quantities'=>[],'intent'=>'draft']);
                test_assert_same(409,$result['status']);test_assert_same($before,estimate_database_state($db));
            }finally{$auth->onRead=null;$db->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=2');}
        });
    },
    'Composite database keys reject foreign-scope children and duplicate no-option sources' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $model=$app->storeEstimates();$send('POST','/services/10/store/products/new',store_product_draft());
            $model->create(1,10,1,'First','',hash('sha256','one'));$model->create(1,11,1,'Second','',hash('sha256','two'));
            $model->add(1,10,1,1,1,1,null,1,null,'1',hash('sha256','line'));$model->saveCopy(1,10,1,1,2,'First','',[1=>'1'],hash('sha256','copy'));
            $before=estimate_database_state($db);
            $foreign=[
                "INSERT INTO website_store_estimate_lines(estimate_id,website_id,customer_id,source_key,product_id,product_revision,product_name,sku,quantity,unit_price_minor,subtotal_minor) VALUES(1,21,1,'9:0',9,1,'Foreign','X',1,1,1)",
                "INSERT INTO website_store_estimate_copies(estimate_id,website_id,customer_id,draft_revision,title,notes,currency,total_minor,content_hash,created_at) VALUES(1,21,1,99,'Foreign','','USD',1,'invalid',NOW())",
                "INSERT INTO website_store_estimate_copy_lines(copy_id,website_id,customer_id,line_number,product_id,product_revision,product_name,sku,quantity,unit_price_minor,subtotal_minor) VALUES(1,21,1,2,9,1,'Foreign','X',1,1,1)",
                "INSERT INTO website_store_estimate_operations(estimate_id,website_id,customer_id,actor_id,operation_key_hash,request_hash,action,result_revision,created_at) VALUES(1,21,1,1,'foreign','foreign','create',1,NOW())",
                "INSERT INTO website_store_estimate_lines(estimate_id,website_id,customer_id,source_key,product_id,product_revision,product_name,sku,quantity,unit_price_minor,subtotal_minor) VALUES(1,20,1,'1:0',1,1,'Duplicate','MUG',1,1,1)",
            ];
            foreach($foreign as $sql){test_assert_throws(fn()=>$db->exec($sql),PDOException::class);test_assert_same($before,estimate_database_state($db));}
        });
    },
    'Private responses keep cache and referrer protections on success redirect validation and denial' => static function():void {
        with_store_estimates_fixture(static function(callable $send,PDO $db,object $fixture,App\Application $app):void {
            $created=$send('POST','/services/10/store/estimates/new',estimate_create_fields());
            $responses=[$created,$send('GET','/services/10/store/estimates/1'),
                $send('POST','/services/10/store/estimates/new',estimate_create_fields(['title'=>''])),
                $send('GET','/services/10/store/estimates/1',[],2),$send('GET','/services/10/store/estimates/1',[],null)];
            foreach($responses as $response){
                test_assert_same('private, no-store, max-age=0',$response['headers']['Cache-Control']);
                test_assert_same('no-referrer',$response['headers']['Referrer-Policy']);
                test_assert_same('nosniff',$response['headers']['X-Content-Type-Options']);
            }
        });
    },
];
