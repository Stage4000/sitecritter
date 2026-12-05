<?php
declare(strict_types=1);
use App\Services\StoreVariantBatches;
use App\Services\StoreVariantBatchValidation;
use App\Services\StoreProductConflict;
use App\Services\StoreWritePermissionChanged;
require_once dirname(__DIR__).'/Support/StoreVariantBatchFixture.php';
function variant_batch_key(string $name):string{return hash('sha256','batch-test-'.$name);}
function variant_batch_rows(int $count=6):array{$rows=[];for($i=0;$i<$count;$i++)$rows[]=['name'=>'Option <'.$i.'>','sku'=>'NEW-'.$i];return $rows;}
function variant_batch_review_input(array $rows,string $key):array{return ['_csrf'=>'store-fixture-token','action'=>'review','rows'=>$rows,'operation_key'=>$key,'product_revision'=>'1'];}
function variant_batch_fingerprint(string $html):string{preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$html,$m);test_assert_true(isset($m[1]));return $m[1];}
return [
 'Variant batch review and explicit creation are routed private atomic and discoverable'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $base='/services/10/store/products/'.$ids['product'].'/variant-batches';$before=store_variant_batch_state($pdo);
   $entry=$send('GET',$base.'/new');test_assert_same(200,$entry['status']);test_assert_same('private, no-store, max-age=0',$entry['headers']['Cache-Control']);
   $input=variant_batch_review_input(variant_batch_rows(),variant_batch_key('route'));$review=$send('POST',$base.'/new',$input);test_assert_same(200,$review['status']);test_assert_true(str_contains($review['body'],'Option &lt;0&gt;'));test_assert_same($before,store_variant_batch_state($pdo));
   $input['action']='create';$input['fingerprint']=variant_batch_fingerprint($review['body']);test_assert_same(422,$send('POST',$base.'/new',$input)['status']);test_assert_same($before,store_variant_batch_state($pdo));
   $input['confirm']='1';$created=$send('POST',$base.'/new',$input);test_assert_same(303,$created['status']);$receipt=$send('GET',$created['headers']['Location']);test_assert_same(200,$receipt['status']);test_assert_true(str_contains($receipt['body'],'6 variants were added'));
   $rows=$pdo->query('SELECT * FROM website_store_variants WHERE sku LIKE \'NEW-%\' ORDER BY id')->fetchAll();test_assert_count(6,$rows);test_assert_same([0],array_values(array_unique(array_map('intval',array_column($rows,'stock_quantity')))));test_assert_same([0],array_values(array_unique(array_map('intval',array_column($rows,'available')))));
   $after=store_variant_batch_state($pdo);test_assert_same($before['website_store_variants'][0],$after['website_store_variants'][0]);foreach(['website_store_products','website_pages','website_page_revisions','website_builder_releases','jobs'] as $table)test_assert_same($before[$table],$after[$table]);
   test_assert_same($after,store_variant_batch_state($pdo));test_assert_true(str_contains($send('GET',$base.'/new')['body'],'Recent batch receipts'));
   $history=$app->storeProducts()->stockHistoryWorkspace(1,10,$ids['product'],(int)$rows[0]['id'],1);test_assert_same('Initial stock recorded',$history['history'][0]['title']);test_assert_same('0',$history['history'][0]['current']);
  });
 },
 'Variant batch validation ignores whole blank rows but rejects partial malformed duplicate and oversized sets'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);test_assert_same([['name'=>'Blue','sku'=>'BLUE']],$model->rows([['name'=>' ','sku'=>''],['name'=>' Blue ','sku'=>'blue']]));
   foreach([[],[['name'=>'Blue','sku'=>'']],[["name"=>['bad'],'sku'=>'ONE']],[['name'=>"bad\xff",'sku'=>'ONE']],[['name'=>str_repeat('界',51),'sku'=>'ONE']],[['name'=>'One','sku'=>'same'],['name'=>'Two','sku'=>'SAME']],array_fill(0,51,['name'=>'Too many','sku'=>'ONE']),['wrong'=>'shape']] as $rows)test_assert_throws(fn()=>$model->rows($rows),StoreVariantBatchValidation::class);
   test_assert_count(50,$model->rows(variant_batch_rows(50)));$base='/services/10/store/products/'.$ids['product'].'/variant-batches/new';$input=variant_batch_review_input([['name'=>'Retained author text','sku'=>'bad space']],variant_batch_key('invalid'));$before=store_variant_batch_state($pdo);$r=$send('POST',$base,$input);test_assert_same(422,$r['status']);test_assert_true(str_contains($r['body'],'Retained author text'));test_assert_true(str_contains($r['body'],'aria-invalid="true"'));test_assert_same($before,store_variant_batch_state($pdo));
  });
 },
 'Variant batch refuses existing product variant and in-flight SKU collisions without partial writes'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);foreach(['shirt','existing'] as $sku)test_assert_throws(fn()=>$model->review(1,10,$ids['product'],1,[['name'=>'Collision','sku'=>$sku]],1,variant_batch_key($sku)),StoreProductConflict::class);
   $rows=variant_batch_rows();$key=variant_batch_key('late-sku');$review=$model->review(1,10,$ids['product'],1,$rows,1,$key);$app->storeProducts()->saveVariant(1,10,$ids['product'],null,0,store_variant_draft(['sku'=>'NEW-3']),1);$before=store_variant_batch_state($pdo);
   test_assert_throws(fn()=>$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true),StoreProductConflict::class);test_assert_same($before,store_variant_batch_state($pdo));
  });
 },
 'Variant batch exact replay survives later source and option editing but rejects changed actor or rows'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);$rows=variant_batch_rows();$key=variant_batch_key('replay');$review=$model->review(1,10,$ids['product'],1,$rows,1,$key);$first=$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true);
   $pdo->exec('UPDATE website_store_products SET revision=revision+1 WHERE id='.$ids['product']);$pdo->exec("UPDATE website_store_variants SET name='Later name',stock_quantity=9,revision=2 WHERE sku='NEW-0'");$before=store_variant_batch_state($pdo);
   test_assert_same($first['receipt'],$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true)['receipt']);test_assert_same(true,$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true)['replayed']);
   $changed=$rows;$changed[0]['name']='Changed';test_assert_throws(fn()=>$model->create(1,10,$ids['product'],1,$changed,1,$key,$review['fingerprint'],true),StoreProductConflict::class);
   $pdo->exec("INSERT INTO users(id,name,customer_id,is_active) VALUES(5,'Second editor',1,1);INSERT INTO user_roles VALUES(5,1)");test_assert_throws(fn()=>$model->create(1,10,$ids['product'],5,$rows,1,$key,$review['fingerprint'],true),StoreProductConflict::class);test_assert_throws(fn()=>$model->receipt(1,10,$ids['product'],5,$first['receiptId']),DomainException::class);test_assert_same($before,store_variant_batch_state($pdo));
  });
 },
 'Variant batch stale product and altered review fingerprints retain all original rows and request identity'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);$rows=variant_batch_rows();$key=variant_batch_key('stale');$review=$model->review(1,10,$ids['product'],1,$rows,1,$key);$input=variant_batch_review_input($rows,$key)+['fingerprint'=>$review['fingerprint'],'confirm'=>'1'];$input['action']='create';$pdo->exec('UPDATE website_store_products SET revision=2 WHERE id='.$ids['product']);$before=store_variant_batch_state($pdo);
   $r=$send('POST','/services/10/store/products/'.$ids['product'].'/variant-batches/new',$input);test_assert_same(409,$r['status']);foreach($rows as $row)test_assert_true(str_contains($r['body'],htmlspecialchars($row['name'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')));test_assert_true(str_contains($r['body'],'name="product_revision" value="1"'));test_assert_true(str_contains($r['body'],$key));test_assert_same($before,store_variant_batch_state($pdo));
   $pdo->exec('UPDATE website_store_products SET revision=1 WHERE id='.$ids['product']);test_assert_throws(fn()=>$model->create(1,10,$ids['product'],1,$rows,1,$key,str_repeat('0',64),true),StoreProductConflict::class);
  });
 },
 'Variant batch current actor tenant enrollment CSRF and request-body fences preserve existing Store held-site policy'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);$base='/services/10/store/products/'.$ids['product'].'/variant-batches/new';$input=variant_batch_review_input(variant_batch_rows(),variant_batch_key('guard'));$before=store_variant_batch_state($pdo);
   foreach([['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1'],['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,1)'],['INSERT INTO user_roles VALUES(1,2)','DELETE FROM user_roles WHERE user_id=1 AND role_id=2']] as [$change,$undo]){$pdo->exec($change);try{test_assert_throws(fn()=>$model->workspace(1,10,$ids['product'],1),StoreWritePermissionChanged::class);}finally{$pdo->exec($undo);}}
   test_assert_throws(fn()=>$model->workspace(1,11,$ids['product'],1),DomainException::class);test_assert_throws(fn()=>$model->workspace(2,10,$ids['product'],2),DomainException::class);
   $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');try{test_assert_throws(fn()=>$model->workspace(1,10,$ids['product'],1),DomainException::class);}finally{$pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');}
   $body=$input;unset($body['_csrf']);test_assert_same(403,$send('POST',$base.'?_csrf=store-fixture-token',$body)['status']);$body=$input;unset($body['rows']);test_assert_same(422,$send('POST',$base.'?rows[0][name]=Query&rows[0][sku]=QUERY',$body)['status']);
   $pdo->exec('UPDATE services SET parent_hold_service_id=99 WHERE id=10');test_assert_same(200,$send('GET',$base)['status']);$pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=10');test_assert_same($before,store_variant_batch_state($pdo));
  });
 },
 'Variant batch audit and receipt faults roll back all new options and exact commit replay recovers uncertainty'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);$rows=variant_batch_rows();
   foreach(['audit_logs','website_store_variant_batch_operations'] as $table){$key=variant_batch_key('fail-'.$table);$review=$model->review(1,10,$ids['product'],1,$rows,1,$key);$before=store_variant_batch_state($pdo);$pdo->exec('CREATE TRIGGER batch_failure BEFORE INSERT ON '.$table." BEGIN SELECT RAISE(ABORT,'Synthetic failure'); END");try{test_assert_throws(fn()=>$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true),PDOException::class);}finally{$pdo->exec('DROP TRIGGER batch_failure');}test_assert_same($before,store_variant_batch_state($pdo));}
   foreach(['before','after'] as $fault){$rows=[['name'=>'Commit '.$fault,'sku'=>'COMMIT-'.strtoupper($fault)]];$key=variant_batch_key($fault);$review=$model->review(1,10,$ids['product'],1,$rows,1,$key);$before=store_variant_batch_state($pdo);$pdo->commitFault=$fault;test_assert_throws(fn()=>$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true),RuntimeException::class);if($fault==='before')test_assert_same($before,store_variant_batch_state($pdo));$retry=$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true);test_assert_same($fault==='after',$retry['replayed']);test_assert_same($retry['receipt'],$model->operation(1,10,$ids['product'],1,$key)['receipt']);}
  });
 },
 'Variant batch receipts remain private after reassignment and corrupted or missing receipt storage fails closed'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);$rows=variant_batch_rows();$key=variant_batch_key('private');$review=$model->review(1,10,$ids['product'],1,$rows,1,$key);$result=$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true);
   $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');test_assert_throws(fn()=>$model->receipt(2,10,$ids['product'],2,$result['receiptId']),DomainException::class);test_assert_throws(fn()=>$model->operation(2,10,$ids['product'],2,$key),DomainException::class);$pdo->exec('UPDATE services SET customer_id=1 WHERE id=10');
   $pdo->exec("UPDATE website_store_variant_batch_operations SET receipt_json='{}'");test_assert_throws(fn()=>$model->receipt(1,10,$ids['product'],1,$result['receiptId']),RuntimeException::class);$r=$send('GET','/services/10/store/products/'.$ids['product'].'/variant-batches/receipts/'.$result['receiptId']);test_assert_same(503,$r['status']);test_assert_true(!str_contains($r['body'],'NEW-0'));test_assert_same('private, no-store, max-age=0',$r['headers']['Cache-Control']);
   $pdo->exec('DROP TABLE website_store_variant_batch_operations');test_assert_same(503,$send('GET','/services/10/store/products/'.$ids['product'].'/variant-batches/new')['status']);
  });
 },
 'Variant batch accepts all fifty rows atomically and bounds discoverable receipt pagination'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $model=new StoreVariantBatches($app);$rows=variant_batch_rows(50);$key=variant_batch_key('fifty');$review=$model->review(1,10,$ids['product'],1,$rows,1,$key);$before=store_variant_batch_state($pdo);$saved=$model->create(1,10,$ids['product'],1,$rows,1,$key,$review['fingerprint'],true);test_assert_count(50,$saved['receipt']['rows']);test_assert_same(count($before['audit_logs'])+50,count(store_variant_batch_state($pdo)['audit_logs']));
   for($i=0;$i<26;$i++){$row=[['name'=>'Receipt '.$i,'sku'=>'PAGE-'.$i]];$key=variant_batch_key('page-'.$i);$review=$model->review(1,10,$ids['product'],1,$row,1,$key);$model->create(1,10,$ids['product'],1,$row,1,$key,$review['fingerprint'],true);}
   $before=store_variant_batch_state($pdo);$first=$model->workspace(1,10,$ids['product'],1);test_assert_count(25,$first['recentReceipts']);$older=$model->workspace(1,10,$ids['product'],1,$first['nextBefore']);test_assert_count(2,$older['recentReceipts']);test_assert_same([],array_intersect(array_column($first['recentReceipts'],'id'),array_column($older['recentReceipts'],'id')));test_assert_same($before,store_variant_batch_state($pdo));
  });
 },
 'Variant batch actual postcommit recovery retains the exact original request and reports storage failures honestly'=>static function():void{
  with_store_variant_batch_fixture(static function($send,$pdo,$fixture,$app,$auth,$ids):void{
   $base='/services/10/store/products/'.$ids['product'].'/variant-batches/new';$input=variant_batch_review_input(variant_batch_rows(),variant_batch_key('controller-unknown'));$review=$send('POST',$base,$input);$input['fingerprint']=variant_batch_fingerprint($review['body']);$input['action']='create';$input['confirm']='1';$pdo->commitFault='after';$response=$send('POST',$base,$input);test_assert_same(503,$response['status']);test_assert_true(str_contains($response['body'],'Retry this exact confirmed request'));test_assert_true(str_contains($response['body'],'name="operation_key" value="'.$input['operation_key'].'"'));$before=store_variant_batch_state($pdo);$lookup=$input;$lookup['action']='lookup';test_assert_same(303,$send('POST',$base,$lookup)['status']);test_assert_same(303,$send('POST',$base,$input)['status']);test_assert_same($before,store_variant_batch_state($pdo));
   $pdo->exec('DROP TABLE website_store_variant_batch_operations');$response=$send('POST',$base,$input);test_assert_same(503,$response['status']);test_assert_true(!str_contains($response['body'],'permissions changed'));
  });
 },
];
