<?php
declare(strict_types=1);
use App\Application;
use App\Database\Database;
use App\Services\StoreVariantBatches;
use App\Services\StoreProductConflict;
use App\Services\StoreVariantBatchValidation;
use App\Services\StoreWritePermissionChanged;
/** Pure admission only: no schema, socket, duplicate option or non-loopback target. */
function variant_batch_native_server_dsn(mixed $dsn):bool
{
    if(!is_string($dsn)||!str_starts_with($dsn,'mysql:')||preg_match('/\s/',$dsn))return false;
    $options=[];
    foreach(explode(';',substr($dsn,6)) as $part) {
        if(!preg_match('/\A(host|port|charset)=([^;=]+)\z/D',$part,$match)||isset($options[$match[1]]))return false;
        $options[$match[1]]=$match[2];
    }
    return count($options)===3&&($options['host']??null)==='127.0.0.1'
        &&($options['charset']??null)==='utf8mb4'&&preg_match('/\A[1-9][0-9]{0,4}\z/D',$options['port']??'')===1
        &&(int)$options['port']<=65535;
}
$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!variant_batch_native_server_dsn($dsn)){fwrite(STDERR,"Explicit disposable MariaDB server fixture configuration is required.\n");exit(1);}
require dirname(__DIR__).'/bootstrap.php';
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>3];
final class StoreVariantBatchNativePdo extends PDO
{
 public string $commitFault='';public bool $beginFault=false;public bool $rollbackFault=false;
 public function beginTransaction():bool{return $this->beginFault?false:parent::beginTransaction();}
 public function commit():bool{$fault=$this->commitFault;$this->commitFault='';if($fault==='before')return false;$value=parent::commit();if($fault==='after')throw new RuntimeException('Synthetic batch acknowledgement loss.');return $value;}
 public function rollBack():bool{return $this->rollbackFault?false:parent::rollBack();}
}
function native_variant_batch_app(PDO $pdo):Application{return new class($pdo)extends Application{
 public function __construct(private readonly PDO $pdo){parent::__construct([]);}
 public function db():Database{return new class($this->pdo)extends Database{public function __construct(private readonly PDO $pdo){parent::__construct([]);}public function pdo():PDO{return $this->pdo;}};}
};}
if(($argv[1]??'')==='--worker'){
 $input=json_decode((string)fgets(STDIN),true,32,JSON_THROW_ON_ERROR);if(!is_array($input)||!is_string($input['database']??null)||preg_match('/\Asitecritter_variant_batches_[a-f0-9]{16}\z/D',$input['database'])!==1)exit(2);
 $pdo=new PDO($dsn.';dbname='.$input['database'],$user,$password,$options);$pdo->exec('SET NAMES utf8mb4');$pdo->exec('SET SESSION innodb_lock_wait_timeout=5');$model=new StoreVariantBatches(native_variant_batch_app($pdo));echo "ready\n";flush();if(trim((string)fgets(STDIN))!=='go')exit(2);
 try{$r=$input['request'];$result=$model->create(1,10,100,1,$r['rows'],1,$r['key'],$r['fingerprint'],true);echo json_encode(['state'=>'saved','result'=>$result],JSON_THROW_ON_ERROR)."\n";}
 catch(StoreProductConflict){echo "{\"state\":\"conflict\"}\n";}
 catch(Throwable $error){echo json_encode(['state'=>'error','class'=>$error::class],JSON_THROW_ON_ERROR)."\n";exit(1);}exit;
}
$server=new PDO($dsn,$user,$password,$options);$database='sitecritter_variant_batches_'.bin2hex(random_bytes(8));$created=false;$passed=0;
try{
 $server->exec('CREATE DATABASE `'.$database.'`');$created=true;$pdo=new StoreVariantBatchNativePdo($dsn.';dbname='.$database,$user,$password,$options);$pdo->exec('SET NAMES utf8mb4');$pdo->exec('SET SESSION innodb_lock_wait_timeout=2');
 $files=glob(dirname(__DIR__,2).'/migrations/*.sql')?:[];sort($files);foreach($files as $file){$sql=file_get_contents($file);test_assert_true(is_string($sql));$pdo->exec($sql);}
 $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic owner','owner@example.invalid',NOW(),NOW()),(2,'Other owner','other@example.invalid',NOW(),NOW());
 INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,'Synthetic editor','editor@example.invalid','unused',1,NOW(),NOW()),(2,2,'Other editor','othereditor@example.invalid','unused',1,NOW(),NOW()),(3,1,'Second editor','second@example.invalid','unused',1,NOW(),NOW());
 INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW()),(3,1,NOW());
 INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
 INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
 INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,2,1,'Other site','website_hosting','active','paid',NOW(),NOW());
 INSERT INTO websites(id,service_id,name,site_path,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'Synthetic site','/synthetic-unused','{}',1,NOW(),NOW()),(21,11,'Other site','/synthetic-unused-other','{}',1,NOW(),NOW());
 INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES(100,20,1,'Synthetic shirt','SHIRT','Saved source',12.50,1,NOW(),NOW()),(101,21,1,'Other shirt','SHIRT','Other source',12.50,1,NOW(),NOW());
 INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(200,20,100,1,'Existing option','EXISTING',7,1,NOW(),NOW());");
 $pdo->exec("INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES(102,20,1,'Another owned product','OTHER-PRODUCT','Other catalog source',3.00,1,NOW(),NOW());
 INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(201,20,102,1,'Other owned option','OTHER-VARIANT',11,1,NOW(),NOW());
 UPDATE website_store_products SET sku='FOREIGN-ONLY' WHERE id=101");
 // A nonempty, valid approved catalog and actual frozen media make accidental
 // publication deletion observable, rather than comparing two empty tables.
 $image=(string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=',true);$imageHash=hash('sha256',$image);
 $snapshot=App\Services\StoreCatalogPublicationSnapshot::encode(['schema'=>1,'site'=>['name'=>'Approved synthetic catalog','accent'=>'#123456'],
  'products'=>[['id'=>100,'name'=>'Previously approved shirt','description'=>'Frozen approved text','currency'=>'USD','price'=>'12.50','options'=>[['id'=>200,'name'=>'Previously approved option']],
   'photo'=>['sha256'=>$imageHash,'extension'=>'png','alt'=>'Approved fixture photo']]]]);
 $publishedKey=str_repeat('a',32);$now=gmdate('Y-m-d H:i:s');$q=$pdo->prepare('INSERT INTO store_catalog_publications(website_id,service_id,customer_id,public_key,revision,state,snapshot_json,snapshot_sha256,last_operation,last_expected_revision,last_fingerprint,last_actor_user_id,created_at,updated_at,published_at) VALUES(20,10,1,?,1,\'published\',?,?,\'publish\',0,?,1,?,?,?)');
 $q->execute([$publishedKey,$snapshot,hash('sha256',$snapshot),str_repeat('b',64),$now,$now,$now]);
 $q=$pdo->prepare('INSERT INTO store_catalog_publication_media(website_id,sha256,extension,mime,byte_count,content) VALUES(20,?,\'png\',\'image/png\',?,?)');$q->execute([$imageHash,strlen($image),$image]);
 $app=native_variant_batch_app($pdo);$model=new StoreVariantBatches($app);$peerPdo=new PDO($dsn.';dbname='.$database,$user,$password,$options);$peerPdo->exec('SET NAMES utf8mb4');$peerPdo->exec('SET SESSION innodb_lock_wait_timeout=1');$peer=new StoreVariantBatches(native_variant_batch_app($peerPdo));
 $key=static fn(string $label):string=>hash('sha256','native-variant-batch-'.$label);
 $rows=static fn(string $prefix):array=>[['name'=>'Blue '.$prefix,'sku'=>$prefix.'-BLUE'],['name'=>'Green '.$prefix,'sku'=>$prefix.'-GREEN']];
 $state=static function()use($pdo):array{$result=[];foreach(['website_store_products','website_store_variants','website_store_variant_batch_operations','audit_logs','website_pages','website_page_revisions','store_catalog_publications','store_catalog_publication_media','jobs'] as $table)$result[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll();return $result;};
 $request=static function(string $prefix,string $label)use($model,$rows,$key):array{$r=$rows($prefix);$k=$key($label);$review=$model->review(1,10,100,1,$r,1,$k);return ['rows'=>$r,'key'=>$k,'fingerprint'=>$review['fingerprint']];};
 $save=static fn(array $r):array=>$model->create(1,10,100,1,$r['rows'],1,$r['key'],$r['fingerprint'],true);
 $pass=static function(string $label)use(&$passed):void{++$passed;echo '[PASS] MariaDB '.$label."\n";};
 $sheetState = $state();
 $store = new App\Services\StoreProducts($app);
 $sheet = "name,sku,price_usd,description\nA,OTHER-PRODUCT,0.00,\nB,OTHER-VARIANT,9.50,\nC,FOREIGN-ONLY,99999999.99,";
 $pdo->exec('START TRANSACTION READ ONLY');
 try {
  $preview = $store->draftSheetPreview(1,10,$sheet);
  test_assert_same(['0.00','9.50','99999999.99'],array_column($preview['rows'],'price'));
  test_assert_same(['A saved product or option in this Store already uses this SKU.','A saved product or option in this Store already uses this SKU.',null],array_column($preview['rows'],'issue'));
  test_assert_throws(fn()=>$store->draftSheetPreview(1,11,$sheet),DomainException::class);
  test_assert_same($sheetState,$state());
 } finally {
  $pdo->rollBack();
 }
 $pass('read-only draft sheet checks owned product and option SKUs without borrowing a foreign match');
 $pair=static function(array $left,array $right)use($database,$pdo,$server):array{
  $workers=[];$results=[];$pdo->beginTransaction();try{$pdo->query('SELECT id FROM websites WHERE id=20 FOR UPDATE')->closeCursor();
   foreach([$left,$right] as $r){$process=proc_open([PHP_BINARY,__FILE__,'--worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);test_assert_true(is_resource($process));stream_set_timeout($pipes[1],10);stream_set_timeout($pipes[2],10);$workers[]=[$process,$pipes];fwrite($pipes[0],json_encode(['database'=>$database,'request'=>$r],JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);test_assert_same("ready\n",fgets($pipes[1]));}
   foreach($workers as [$process,$pipes]){fwrite($pipes[0],"go\n");fflush($pipes[0]);}
   $q=$server->prepare('SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB=? AND INFO LIKE ?');$deadline=microtime(true)+3;do{$q->execute([$database,'%FOR UPDATE']);$count=(int)$q->fetchColumn();$q->closeCursor();if($count===2)break;usleep(10000);}while(microtime(true)<$deadline);test_assert_same(2,$count,'Both real workers must reach held actor/site SQL locks.');$pdo->commit();
   foreach($workers as [$process,$pipes]){$line=fgets($pipes[1]);test_assert_true(is_string($line));$results[]=json_decode($line,true,32,JSON_THROW_ON_ERROR);}return $results;
  }finally{if($pdo->inTransaction())$pdo->rollBack();foreach($workers as [$process,$pipes]){fclose($pipes[0]);fclose($pipes[1]);$until=microtime(true)+2;do{$status=proc_get_status($process);if(!$status['running'])break;usleep(10000);}while(microtime(true)<$until);if($status['running']){proc_terminate($process);$until=microtime(true)+1;do{$status=proc_get_status($process);if(!$status['running'])break;usleep(10000);}while(microtime(true)<$until);}if($status['running']){proc_terminate($process,9);$until=microtime(true)+1;do{$status=proc_get_status($process);if(!$status['running'])break;usleep(10000);}while(microtime(true)<$until);}test_assert_same(false,$status['running']);$error=stream_get_contents($pipes[2],65536);fclose($pipes[2]);$exit=proc_close($process);test_assert_true($exit===0||($exit===-1&&$status['exitcode']===0));test_assert_same('',$error);}}
 };
 $catalog=new App\Services\StoreCatalogPublicationService($app);$publicBefore=$catalog->publicCatalog($publishedKey);test_assert_true(is_array($publicBefore));test_assert_same($image,$catalog->publicMedia($publishedKey,$imageHash,'png')['bytes']);
 $before=$state();$r=$request('INITIAL','initial');test_assert_same($before,$state());$first=$save($r);test_assert_same(false,$first['replayed']);test_assert_same(2,count($first['receipt']['rows']));test_assert_same($before['website_store_variants'][0],$state()['website_store_variants'][0]);foreach(['website_store_products','website_pages','website_page_revisions','store_catalog_publications','store_catalog_publication_media','jobs'] as $table)test_assert_same($before[$table],$state()[$table]);test_assert_same($publicBefore,$catalog->publicCatalog($publishedKey));test_assert_same($image,$catalog->publicMedia($publishedKey,$imageHash,'png')['bytes']);$pass('real creation preserves nonempty approved catalog media existing inventory prices and jobs');
 $pdo->exec("UPDATE website_store_variants SET name='Later edit',stock_quantity=9,revision=2 WHERE sku='INITIAL-BLUE';UPDATE website_store_products SET revision=2 WHERE id=100");$before=$state();test_assert_same(true,$save($r)['replayed']);test_assert_same($first['receipt'],$model->operation(1,10,100,1,$r['key'])['receipt']);test_assert_same($before,$state());$pdo->exec('UPDATE website_store_products SET revision=1 WHERE id=100');$changed=$r;$changed['rows'][0]['name']='Changed';test_assert_throws(fn()=>$save($changed),StoreProductConflict::class);test_assert_throws(fn()=>$model->create(1,10,100,3,$r['rows'],1,$r['key'],$r['fingerprint'],true),StoreProductConflict::class);$pass('exact actor payload bound replay survives later catalog and option edits');
 $r=$request('SAME','same');$before=$state();$out=$pair($r,$r);test_assert_same(['saved','saved'],array_column($out,'state'));$flags=array_column(array_column($out,'result'),'replayed');sort($flags);test_assert_same([false,true],$flags);test_assert_same($out[0]['result']['receipt'],$out[1]['result']['receipt']);test_assert_same(count($before['website_store_variants'])+2,count($state()['website_store_variants']));$pass('two real PHP workers create one durable same-key batch');
 $left=$request('COMPETE','left');$right=$request('COMPETE','right');$before=$state();$out=array_column($pair($left,$right),'state');sort($out);test_assert_same(['conflict','saved'],$out);test_assert_same(count($before['website_store_variants'])+2,count($state()['website_store_variants']));test_assert_same(count($before['website_store_variant_batch_operations'])+1,count($state()['website_store_variant_batch_operations']));$pass('competing keys and website unique SKUs admit only one complete batch');
 foreach(['audit_logs','website_store_variant_batch_operations'] as $table){$r=$request('FAIL'.($table==='audit_logs'?'A':'R'),$table);$before=$state();$pdo->exec("CREATE TRIGGER batch_native_fail BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");try{test_assert_throws(fn()=>$save($r),PDOException::class);}finally{$pdo->exec('DROP TRIGGER batch_native_fail');}test_assert_same($before,$state());}$pass('audit and final receipt insert failures roll back every new option');
 foreach(['before','after'] as $fault){$r=$request('COMMIT'.strtoupper($fault),$fault);$before=$state();$pdo->commitFault=$fault;test_assert_throws(fn()=>$save($r),RuntimeException::class);if($fault==='before')test_assert_same($before,$state());test_assert_same($fault==='after',$save($r)['replayed']);}$pass('lost commit acknowledgement uses original request and never duplicates options');
 $r=$request('STALE','stale');$pdo->exec('UPDATE website_store_products SET revision=2 WHERE id=100');$before=$state();test_assert_throws(fn()=>$save($r),StoreProductConflict::class);test_assert_same($before,$state());$pdo->exec('UPDATE website_store_products SET revision=1 WHERE id=100');foreach(['SHIRT','EXISTING','OTHER-PRODUCT','OTHER-VARIANT'] as $sku)test_assert_throws(fn()=>$model->review(1,10,100,1,[['name'=>'Collision','sku'=>$sku]],1,$key($sku)),StoreProductConflict::class);
 $foreignRows=[['name'=>'Owned option sharing foreign code','sku'=>'FOREIGN-ONLY']];$foreignReview=$model->review(1,10,100,1,$foreignRows,1,$key('foreign-code'));$foreignResult=$model->create(1,10,100,1,$foreignRows,1,$key('foreign-code'),$foreignReview['fingerprint'],true);test_assert_same('FOREIGN-ONLY',$foreignResult['receipt']['rows'][0]['sku']);$pass('source revision and same-site cross-product SKU collisions refuse while foreign site codes remain separate');
 $r=$request('ROLLBACK','rollback');$before=$state();$pdo->exec("CREATE TRIGGER batch_rollback_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback failure'");$pdo->rollbackFault=true;
 try{test_assert_throws(fn()=>$save($r),RuntimeException::class);test_assert_true($pdo->inTransaction());}finally{$pdo->rollbackFault=false;if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP TRIGGER batch_rollback_failure');}test_assert_same($before,$state());$pass('failed rollback acknowledgement pauses and explicit fixture cleanup restores every row');
 $r=$request('LOCK','lock');$before=$state();foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE','SELECT id FROM roles WHERE id=1 FOR UPDATE','SELECT id FROM services WHERE id=10 FOR UPDATE','SELECT id FROM plans WHERE id=1 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE','SELECT id FROM website_store_products WHERE id=100 FOR UPDATE'] as $lock){$pdo->beginTransaction();try{$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$peer->create(1,10,100,1,$r['rows'],1,$r['key'],$r['fingerprint'],true),RuntimeException::class);}finally{$pdo->rollBack();}test_assert_same($before,$state());}$pass('current actor role service plan site and product rows are real SQL barriers');
 foreach([['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1',StoreWritePermissionChanged::class],['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,1,NOW())',StoreWritePermissionChanged::class],['UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE websites SET builder_enrolled=1 WHERE id=20',DomainException::class]] as [$change,$undo,$error]){$pdo->exec($change);try{test_assert_throws(fn()=>$save($r),$error);}finally{$pdo->exec($undo);}}test_assert_throws(fn()=>$model->workspace(1,10,101,1),DomainException::class);test_assert_throws(fn()=>$model->receipt(2,11,101,2,$first['receiptId']),DomainException::class);$pass('current authority source tenant and receipt privacy never use cached browser permissions');
 $pdo->beginFault=true;try{test_assert_throws(fn()=>$model->workspace(1,10,100,1),RuntimeException::class);}finally{$pdo->beginFault=false;}$pdo->beginTransaction();try{test_assert_throws(fn()=>$model->workspace(1,10,100,1),RuntimeException::class);test_assert_true($pdo->inTransaction());}finally{$pdo->rollBack();}
 $pdo->exec('ALTER TABLE website_store_variant_batch_operations DROP FOREIGN KEY fk_store_variant_batch_product');$pdo->exec('ALTER TABLE website_store_variant_batch_operations ENGINE=MyISAM');try{test_assert_throws(fn()=>$model->workspace(1,10,100,1),RuntimeException::class);}finally{$pdo->exec('ALTER TABLE website_store_variant_batch_operations ENGINE=InnoDB');$pdo->exec('ALTER TABLE website_store_variant_batch_operations ADD CONSTRAINT fk_store_variant_batch_product FOREIGN KEY(website_id,product_id) REFERENCES website_store_products(website_id,id) ON DELETE CASCADE');}$pass('ambient begin and nontransactional ledger failures close before any batch write');
 echo 'Cases:'.$passed."\n";
}finally{unset($model,$peer,$app,$pdo,$peerPdo);if($created)$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');}
