<?php

declare(strict_types=1);
use App\Services\StoreCatalogPublicationConflict;
use Tests\Support\StoreCatalogPublicationFixture;
use Tests\Support\StoreCatalogPublicationNativePdo;
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/StoreCatalogPublicationFixture.php';
$dsn=getenv('MIGRATION_TEST_DSN');if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){fwrite(STDERR,"Explicit disposable MariaDB server fixture configuration is required.\n");exit(1);}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$server=new PDO($dsn,$user,$password,$options);$database='sitecritter_catalog_publication_test_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');$passed=0;
$pass=static function(string$label)use(&$passed):void{++$passed;echo '[PASS] MariaDB '.$label."\n";};
try{
    $pdo=new StoreCatalogPublicationNativePdo($dsn.';dbname='.$database,$user,$password,$options);foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[]as$migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic','fixture@example.invalid',NOW(),NOW()),(2,'Other','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',1,NOW(),NOW()),(2,2,'Other owner','other@example.invalid','unused',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin'),(3,'support');INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Second site','website_hosting','active','paid',NOW(),NOW()),(12,2,1,'Other account','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'Synthetic catalog','/unused','draft','{\"accent\":\"#123456\"}',1,NOW(),NOW()),(21,11,'Second','/unused-second','draft','{}',1,NOW(),NOW()),(22,12,'Other account','/unused-third','draft','{}',1,NOW(),NOW())");
    $f=new StoreCatalogPublicationFixture($pdo,false);$f->photo();foreach([[100,'12.34',20],[101,'0.00',20],[102,'99999999.99',20],[103,'5.00',21],[104,'5.00',22]]as[$id,$price,$site]){$f->insertProduct($id,$price,$site);}
    $pdo->exec("UPDATE website_store_products SET image_asset_id=500,image_alt_text='Authored photo' WHERE id=100;UPDATE website_store_products SET image_asset_id=500,image_alt_text='' WHERE id=101");
    $q=$pdo->prepare('INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(?,20,100,1,?,?,0,1,NOW(),NOW())');for($id=200;$id<231;++$id){$q->execute([$id,'Option '.$id,'PRIVATE_SKU_'.$id]);}
    $peerPdo=new PDO($dsn.';dbname='.$database,$user,$password,$options);$peer=new StoreCatalogPublicationFixture($peerPdo,false,$f->root);$s=$f->service();$other=$peer->service();
    $state=static function()use($f):array{return[$f->rows('store_catalog_publications'),$f->rows('store_catalog_publication_media'),$f->rows('audit_logs')];};
    $private=static function(array$value):void{$json=json_encode($value,JSON_THROW_ON_ERROR);foreach(['PRIVATE','/uploads/','stock_quantity','owner@example.invalid','original_name','stored_name','"sku"']as$secret){test_assert_true(!str_contains($json,$secret),'Unapproved private catalog metadata entered a public projection.');}};
    $pdo->exec(file_get_contents(dirname(__DIR__,2).'/migrations/084_store_catalog_publication.sql'));test_assert_same([[],[],[]],$state());$pass('actual084 is repeatable and existing available catalog products remain private');

    $pdo->exec("CREATE TRIGGER deny_catalog_prepare_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit fault'");
    try{test_assert_throws(fn()=>$s->review(1,10,1,[100],0),PDOException::class);}finally{$pdo->exec('DROP TRIGGER deny_catalog_prepare_audit');}test_assert_same([[],[],[]],$state());test_assert_true(!$pdo->inTransaction());
    $pass('preparation metadata and audit fail atomically before public selection or media storage');

    $r=$s->review(1,10,1,[100,101,102],0);$private($r['snapshot']);test_assert_same(['12.34','0.00','99999999.99'],array_column($r['snapshot']['products'],'price'));test_assert_count(31,$r['snapshot']['products'][0]['options']);test_assert_same('',$r['snapshot']['products'][1]['photo']['alt']);
    $key=$r['publication']['key'];test_assert_same(null,$other->publicCatalog($key));$receipt=$s->publish(1,10,1,[100,101,102],0,$r['fingerprint'],true);test_assert_same(1,$receipt['revision']);test_assert_count(1,$f->rows('store_catalog_publication_media'));$photo=$r['snapshot']['products'][0]['photo'];$media=$other->publicMedia($key,$photo['sha256'],$photo['extension']);test_assert_true($media['bytes']===file_get_contents($f->photoPath()));test_assert_same($r['snapshot'],$other->publicCatalog($key)['snapshot']);
    $before=$state();test_assert_same($receipt,$other->publish(1,10,1,[100,101,102],0,$r['fingerprint'],true));test_assert_true($before===$state());$pass('native exact USD zero and maximum prices complete options and deduplicated approved image bytes commit across connections');

    $oldHash = (string) $pdo->query('SELECT snapshot_sha256 FROM store_catalog_publications WHERE website_id=20')->fetchColumn();
    $beforeComparison = $state();
    $replaceHash = $pdo->prepare('UPDATE store_catalog_publications SET snapshot_sha256=? WHERE website_id=20');
    try {
        $pdo->exec("UPDATE website_store_products SET price_usd='46.57',revision=2 WHERE id=100;
            UPDATE website_store_products SET price_usd='7.00',revision=2 WHERE id=101");
        $unchanged = $s->review(1, 10, 1, [102], 1);
        test_assert_same([], $unchanged['publishedPriceChanges']);
        $compared = $s->review(1, 10, 1, [100, 102], 1);
        test_assert_same([['id'=>100, 'name'=>$r['snapshot']['products'][0]['name'], 'published'=>'12.34', 'proposed'=>'46.57']],
            $compared['publishedPriceChanges']);
        test_assert_same($beforeComparison, $state());
        test_assert_same($r['snapshot'], $other->publicCatalog($key)['snapshot']);
        $replaceHash->execute([str_repeat('0', 64)]);
        $unverified = $state();
        test_assert_same(null, $s->review(1, 10, 1, [100, 102], 1)['publishedPriceChanges']);
        test_assert_same($unverified, $state());
    } finally {
        $replaceHash->execute([$oldHash]);
        $pdo->exec("UPDATE website_store_products SET price_usd='12.34',revision=1 WHERE id=100;
            UPDATE website_store_products SET price_usd='0.00',revision=1 WHERE id=101");
    }
    test_assert_same($beforeComparison, $state());
    $pass('exact replacement price comparisons exclude removed products, verify the old checksum and leave published data untouched');

    // A second real website isolates concurrent metadata preparation and distinct reviewed publications.
    $f->insertProduct(106,'6.00',21);
    $childCode='require '.var_export(dirname(__DIR__).'/bootstrap.php',true).';require '.var_export(dirname(__DIR__).'/Support/StoreCatalogPublicationFixture.php',true).';'. <<<'CHILD'
        $pdo=new PDO(getenv('STORE_CATALOG_CHILD_DSN'),getenv('STORE_CATALOG_CHILD_USER'),getenv('STORE_CATALOG_CHILD_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');$fixture=new Tests\Support\StoreCatalogPublicationFixture($pdo,false,getenv('STORE_CATALOG_CHILD_ROOT'));
        fwrite(STDOUT,"READY\n");fflush(STDOUT);
        try{$service=$fixture->service();if($argv[1]==='review'){$receipt=$service->review(1,11,1,[(int)$argv[2]],0);$result=['kind'=>'REVIEWED','key'=>$receipt['publication']['key']];}else{$receipt=$service->publish(1,11,1,[(int)$argv[2]],0,$argv[3],true);$result=['kind'=>'SAVED'];}fwrite(STDOUT,json_encode($result,JSON_THROW_ON_ERROR)."\n");}
        catch(App\Services\StoreCatalogPublicationConflict){fwrite(STDOUT,"{\"kind\":\"CONFLICT\"}\n");}
        catch(Throwable $error){fwrite(STDOUT,json_encode(['kind'=>'ERROR','class'=>$error::class],JSON_THROW_ON_ERROR)."\n");exit(1);}
        finally{$fixture->close();}
        CHILD;
    $childEnv=array_merge(getenv(),['STORE_CATALOG_CHILD_DSN'=>$dsn.';dbname='.$database,'STORE_CATALOG_CHILD_USER'=>$user,'STORE_CATALOG_CHILD_PASSWORD'=>$password,'STORE_CATALOG_CHILD_ROOT'=>$f->root]);
    $line=static function($pipe):string{$buffer='';$deadline=microtime(true)+15;stream_set_blocking($pipe,false);while(!str_contains($buffer,"\n")){test_assert_true(microtime(true)<$deadline,'Concurrent catalog fixture exceeded its bounded deadline.');$read=[$pipe];$write=null;$except=null;$ready=stream_select($read,$write,$except,1);test_assert_true($ready!==false);if($ready>0){$part=fread($pipe,4096);test_assert_true($part!==false&&$part!=='','Concurrent catalog child exited before its fixed outcome.');$buffer.=$part;}}return trim($buffer);};
    $compete=static function(string$lock,array$requests)use($pdo,$childCode,$childEnv,$line):array{
        $children=[];$pdo->beginTransaction();$pdo->query($lock)->fetchAll();try{
            foreach($requests as$request){$process=proc_open(array_merge([PHP_BINARY,'-r',$childCode],$request),[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,$childEnv);test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes[1],$pipes[2]];test_assert_same('READY',$line($pipes[1]));}
            $pdo->rollBack();$results=[];foreach($children as[$process,$output,$errors]){$results[]=json_decode($line($output),true,8,JSON_THROW_ON_ERROR);fclose($output);test_assert_same('',stream_get_contents($errors));fclose($errors);test_assert_same(0,proc_close($process));}$children=[];return$results;
        }finally{if($pdo->inTransaction()){$pdo->rollBack();}foreach($children as[$process,$output,$errors]){proc_terminate($process);fclose($output);fclose($errors);proc_close($process);}}
    };
    $auditCount=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();$results=$compete('SELECT id FROM websites WHERE id=21 FOR UPDATE',[['review','103'],['review','106']]);test_assert_same(['REVIEWED','REVIEWED'],array_column($results,'kind'));test_assert_same($results[0]['key'],$results[1]['key']);test_assert_same($auditCount+1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM store_catalog_publications WHERE website_id=21')->fetchColumn());
    $pass('simultaneous absent-metadata review requests produce one private key and one preparation audit');
    $one=$s->review(1,11,1,[103],0);$two=$other->review(1,11,1,[106],0);$auditCount=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();$results=$compete('SELECT website_id FROM store_catalog_publications WHERE website_id=21 FOR UPDATE',[['publish','103',$one['fingerprint']],['publish','106',$two['fingerprint']]]);$kinds=array_column($results,'kind');sort($kinds);test_assert_same(['CONFLICT','SAVED'],$kinds);test_assert_same($auditCount+1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());test_assert_same(1,(int)$pdo->query('SELECT revision FROM store_catalog_publications WHERE website_id=21')->fetchColumn());
    $pass('simultaneous distinct approved selections at the same revision produce one committed winner and one conflict');

    $old=$other->publicCatalog($key);$r=$s->review(1,10,1,[100,101,102],1);$pdo->exec("UPDATE website_store_products SET name='Private product edit',revision=2 WHERE id=100");test_assert_throws(fn()=>$other->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),StoreCatalogPublicationConflict::class);test_assert_same($old,$other->publicCatalog($key));
    $r=$s->review(1,10,1,[100,101,102],1);$pdo->exec("UPDATE website_store_variants SET name='Private option edit',revision=2 WHERE id=200");test_assert_throws(fn()=>$other->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),StoreCatalogPublicationConflict::class);
    $r=$s->review(1,10,1,[100,101,102],1);file_put_contents($f->photoPath(),$media['bytes'].'changed');test_assert_throws(fn()=>$other->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),StoreCatalogPublicationConflict::class);test_assert_same($media,$other->publicMedia($key,$photo['sha256'],$photo['extension']));
    $pass('product option and actual image byte drift invalidate reviewed requests without changing approved content');

    $r=$s->review(1,10,1,[100,101,102],1);$before=$state();foreach(['audit_logs','store_catalog_publication_media']as$table){$pdo->exec("CREATE TRIGGER deny_catalog_transaction BEFORE INSERT ON ".$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic catalog write fault'");try{test_assert_throws(fn()=>$other->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),PDOException::class);}finally{$pdo->exec('DROP TRIGGER deny_catalog_transaction');}test_assert_true($before===$state());test_assert_true(!$peerPdo->inTransaction());}
    $pass('audit and media insertion failures roll back snapshot replacement old image deletion and revision together');

    $pdo->beginFault=true;try{test_assert_throws(fn()=>$s->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),RuntimeException::class);}finally{$pdo->beginFault=false;}test_assert_true($before===$state());test_assert_true(!$pdo->inTransaction());
    $pdo->exec("CREATE TRIGGER deny_catalog_rollback_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit fault'");$pdo->rollbackFault=true;
    try{test_assert_throws(fn()=>$s->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),RuntimeException::class,'rollback');test_assert_true($pdo->inTransaction());test_assert_same($old,$other->publicCatalog($key));}
    finally{$pdo->rollbackFault=false;if($pdo->inTransaction()){$pdo->rollBack();}$pdo->exec('DROP TRIGGER deny_catalog_rollback_audit');}
    test_assert_true($before===$state());$pass('begin refusal and unconfirmed rollback emit no receipt and preserve the previously committed catalog');

    $peerPdo->exec('SET SESSION innodb_lock_wait_timeout=1');foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE','SELECT id FROM website_store_products WHERE id=100 FOR UPDATE','SELECT id FROM website_store_variants WHERE id=200 FOR UPDATE','SELECT id FROM website_assets WHERE id=500 FOR UPDATE','SELECT website_id FROM store_catalog_publications WHERE website_id=20 FOR UPDATE']as$lock){$pdo->beginTransaction();try{$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$other->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),PDOException::class);}finally{$pdo->rollBack();}test_assert_true($before===$state());test_assert_true(!$peerPdo->inTransaction());}
    $pass('overlapping authority site product option asset and publication locks refuse unconfirmed writes');

    foreach(['UPDATE users SET is_active=0 WHERE id=1','DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())','INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,3,NOW())','UPDATE services SET customer_id=2 WHERE id=10']as$change){$pdo->exec($change);test_assert_throws(fn()=>$other->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),DomainException::class);$pdo->exec('UPDATE users SET is_active=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());UPDATE services SET customer_id=1 WHERE id=10');test_assert_true($before===$state());}
    foreach([[103],[104]]as$ids){test_assert_throws(fn()=>$s->review(1,10,1,$ids,1),DomainException::class);}$pass('current active customer role and exact ownership prevent admin support revoked and foreign mutations');

    $pdo->commitFault='before';test_assert_throws(fn()=>$s->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),RuntimeException::class);test_assert_true($before===$state());test_assert_true(!$pdo->inTransaction());$pdo->commitFault='after';test_assert_throws(fn()=>$s->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true),RuntimeException::class);test_assert_true(!$pdo->inTransaction());$saved=$state();$next=$other->publish(1,10,1,[100,101,102],1,$r['fingerprint'],true);test_assert_same(2,$next['revision']);test_assert_true($saved===$state());
    $pass('precommit failure and committed unknown outcomes produce no false receipt or duplicate audited media publication');

    $photo=$other->publicCatalog($key)['snapshot']['products'][0]['photo'];$approvedMedia=$other->publicMedia($key,$photo['sha256'],$photo['extension']);unlink($f->photoPath());test_assert_same($approvedMedia,$other->publicMedia($key,$photo['sha256'],$photo['extension']));
    foreach(["UPDATE services SET status='suspended' WHERE id=10",'UPDATE services SET parent_hold_service_id=11 WHERE id=10','UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE services SET customer_id=2 WHERE id=10']as$change){$pdo->exec($change);test_assert_same(null,$other->publicCatalog($key));test_assert_same(null,$other->publicMedia($key,$photo['sha256'],$photo['extension']));$pdo->exec("UPDATE services SET status='active',parent_hold_service_id=NULL,customer_id=1 WHERE id=10;UPDATE websites SET builder_enrolled=1 WHERE id=20");}
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20;UPDATE services SET parent_hold_service_id=11 WHERE id=10');$cleanup=$other->workspace(1,10,1);test_assert_same(false,$cleanup['canPrepare']);test_assert_same([],$cleanup['candidates']);$before=$state();$pdo->exec("CREATE TRIGGER deny_catalog_withdraw_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit fault'");try{test_assert_throws(fn()=>$other->withdraw(1,10,1,2,true),PDOException::class);}finally{$pdo->exec('DROP TRIGGER deny_catalog_withdraw_audit');}test_assert_true($before===$state());
    $withdrawn=$other->withdraw(1,10,1,2,true);test_assert_same('withdrawn',$withdrawn['state']);test_assert_same([],$f->rows('store_catalog_publication_media'));test_assert_same(null,$other->publicMedia($key,$photo['sha256'],$photo['extension']));$saved=$state();test_assert_same($withdrawn,$s->withdraw(1,10,1,2,true));test_assert_true($saved===$state());
    $pass('source image deletion leaves approved bytes immutable while holds and de-enrollment allow atomic withdrawal that revokes media');

    $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20;UPDATE services SET parent_hold_service_id=NULL WHERE id=10');$before=$state();$pdo->exec('RENAME TABLE audit_logs TO fixture_saved_catalog_audit');try{$pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,actor_user_id BIGINT UNSIGNED NULL,action VARCHAR(150) NOT NULL,entity_type VARCHAR(100) NOT NULL,entity_id BIGINT UNSIGNED NULL,context_json LONGTEXT NOT NULL,created_at DATETIME NOT NULL) ENGINE=MyISAM');test_assert_throws(fn()=>$other->withdraw(1,10,1,2,true),RuntimeException::class,'transactional');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());}finally{$pdo->exec('DROP TABLE IF EXISTS audit_logs;RENAME TABLE fixture_saved_catalog_audit TO audit_logs');}test_assert_true($before===$state());test_assert_true(!$peerPdo->inTransaction());$pass('nontransactional participant is rejected before source selection media or audit changes');

    $managed=$f->managedUploads();$peer->uploadsOverride=$managed;$f->photo(501);$f->insertProduct(110,'7.89');$pdo->exec("UPDATE website_store_products SET image_asset_id=501,image_alt_text='' WHERE id=110");
    $review=$s->review(1,10,1,[110],3);$photo=$review['snapshot']['products'][0]['photo'];$reviewed=$other->reviewMedia(1,10,1,[110],3,$review['fingerprint'],$photo['sha256'],$photo['extension']);test_assert_true($reviewed['bytes']===file_get_contents($f->photoPath(501)));
    $published=$s->publish(1,10,1,[110],3,$review['fingerprint'],true);$bytes=$other->publicMedia($published['key'],$photo['sha256'],$photo['extension']);test_assert_true($bytes['bytes']===$reviewed['bytes']);
    $f->actor=null;$path='/store/'.$published['key'].'/media/'.$photo['sha256'].'.'.$photo['extension'];$get=$f->dispatch('GET',$path);$head=$f->dispatch('HEAD',$path);test_assert_same(200,$get[0]);test_assert_true($get[2]===$reviewed['bytes']);test_assert_same(200,$head[0]);test_assert_same('',$head[2]);
    $other->withdraw(1,10,1,4,true);test_assert_same(404,$f->dispatch('GET',$path)[0]);test_assert_same(null,$other->publicMedia($published['key'],$photo['sha256'],$photo['extension']));$pass('actual managed release uploads symlink supports native review pinned publication private and public photos and withdrawal');

    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn());test_assert_same('draft',$pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());$pass('public catalog publication creates no jobs notifications checkout or Builder activation');
    echo 'Passed: '.$passed."; Failed: 0\n";
}finally{
    if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollbackFault=false;$pdo->rollBack();}if(isset($peerPdo)&&$peerPdo->inTransaction()){$peerPdo->rollBack();}
    $server->exec('DROP DATABASE `'.$database.'`');if(isset($peer)){$peer->close();}if(isset($f)){$f->close();}
}
