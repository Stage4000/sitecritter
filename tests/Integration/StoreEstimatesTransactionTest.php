<?php

declare(strict_types=1);

use App\Application;
use App\Services\StoreProductConflict;

require dirname(__DIR__) . '/bootstrap.php';

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB server configuration is required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$connect=static fn(string $database):Application=>new Application(['db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>$user,'pass'=>$password,
    'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>3]]]);
if(($argv[1]??'')==='worker'){
    $input=json_decode((string)fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
    if(preg_match('/\Asitecritter_estimates_test_[a-f0-9]{16}\z/D',$input['database']??'')!==1)exit(2);
    $app=$connect($input['database']);$app->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=4');
    echo "ready\n";flush();if(trim((string)fgets(STDIN))!=='go')exit(2);
    try{
        $model=$app->storeEstimates();$key=hash('sha256',$input['key']);
        $result=match($input['action']){
            'add'=>$model->add(1,10,1,1,1,1,null,1,null,'2',$key),
            'draft'=>$model->saveDraft(1,10,1,1,$input['revision'],'Kit','',[1=>(string)$input['quantity']],$key),
            'copy'=>$model->saveCopy(1,10,1,1,$input['revision'],'Kit','',[1=>(string)$input['quantity']],$key),
        };
        echo json_encode(['state'=>'ok','result'=>$result],JSON_THROW_ON_ERROR)."\n";
    }catch(StoreProductConflict){echo "{\"state\":\"conflict\"}\n";}
    catch(Throwable $error){echo json_encode(['state'=>'error','type'=>get_class($error)],JSON_THROW_ON_ERROR)."\n";}
    exit(0);
}

$server=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_estimates_test_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');
$passed=0;
try{
    $app=$connect($database);$pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic estimate owner','owner@example.invalid',NOW(),NOW()),(2,'Other owner','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic estimate site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'Synthetic site','/synthetic-estimate-unused','draft','{}',1,NOW(),NOW());
        INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES(1,20,1,'Mug','MUG','',19.90,1,NOW(),NOW())");
    $model=$app->storeEstimates();$model->create(1,10,1,'Kit','',hash('sha256','create'));
    $state=static function()use($pdo):array{$result=[];foreach(['website_store_estimates','website_store_estimate_lines','website_store_estimate_copies',
        'website_store_estimate_copy_lines','website_store_estimate_operations','website_store_products','website_store_variants','website_store_checkout_drafts','audit_logs','jobs'] as $table){
        $result[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();}return $result;};
    $pair=static function(array $first,array $second)use($database):array{
        $workers=[];
        try{
            foreach([$first,$second] as $input){
                $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
                test_assert_true(is_resource($process));$workers[]=[$process,$pipes];
                fwrite($pipes[0],json_encode(['database'=>$database]+$input,JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
                test_assert_same("ready\n",fgets($pipes[1]));
            }
            foreach($workers as [$process,$pipes]){fwrite($pipes[0],"go\n");fflush($pipes[0]);}
            $results=[];
            foreach($workers as [$process,$pipes]){$results[]=json_decode((string)fgets($pipes[1]),true,32,JSON_THROW_ON_ERROR);}
            return $results;
        }finally{
            foreach($workers as [$process,$pipes]){fclose($pipes[0]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);test_assert_same(0,proc_close($process),$errors);}
        }
    };
    $results=$pair(['action'=>'add','key'=>'add-a'],['action'=>'add','key'=>'add-b']);$states=array_column($results,'state');sort($states);
    test_assert_same(['conflict','ok'],$states);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_store_estimate_lines')->fetchColumn());
    test_assert_same(2,(int)$pdo->query('SELECT revision FROM website_store_estimates')->fetchColumn());
    echo "[PASS] MariaDB concurrent additions serialize one expected revision without duplicate lines\n";++$passed;

    $results=$pair(['action'=>'draft','revision'=>2,'quantity'=>3,'key'=>'quantity-a'],['action'=>'draft','revision'=>2,'quantity'=>4,'key'=>'quantity-b']);
    $states=array_column($results,'state');sort($states);test_assert_same(['conflict','ok'],$states);
    $quantity=(int)$pdo->query('SELECT quantity FROM website_store_estimate_lines')->fetchColumn();test_assert_true(in_array($quantity,[3,4],true));
    test_assert_same(3,(int)$pdo->query('SELECT revision FROM website_store_estimates')->fetchColumn());
    echo "[PASS] MariaDB concurrent complete working forms cannot overwrite a newer quantity\n";++$passed;

    $results=$pair(['action'=>'copy','revision'=>3,'quantity'=>$quantity,'key'=>'copy-a'],['action'=>'copy','revision'=>3,'quantity'=>$quantity,'key'=>'copy-b']);
    test_assert_same(['ok','ok'],array_column($results,'state'));test_assert_same(1,$results[0]['result']['copy_id']);test_assert_same(1,$results[1]['result']['copy_id']);
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_store_estimate_copies')->fetchColumn());
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='store.estimate_copy_saved'")->fetchColumn());
    echo "[PASS] MariaDB simultaneous fixed-copy saves create one immutable copy and one audit event\n";++$passed;
    $savedText=$model->copyText(1,10,1,1);
    $fixedTotal=App\Services\StoreCheckoutDrafts::formatAmount($quantity*1990);
    test_assert_true(str_contains($savedText,'Fixed item total: '.$fixedTotal.' USD'));
    test_assert_true(str_contains($savedText,'Quantity: '.$quantity));
    test_assert_true(!str_contains($savedText,'Kit'));


    $results=$pair(['action'=>'draft','revision'=>3,'quantity'=>5,'key'=>'same-operation'],['action'=>'draft','revision'=>3,'quantity'=>6,'key'=>'same-operation']);
    $states=array_column($results,'state');sort($states);test_assert_same(['conflict','ok'],$states);
    test_assert_same(4,(int)$pdo->query('SELECT revision FROM website_store_estimates')->fetchColumn());
    $before=$state();
    echo "[PASS] MariaDB identical operation keys with changed payload cannot apply two changes\n";++$passed;

    $other=$connect($database);$other->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE'] as $lock){
        $pdo->beginTransaction();try{$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$other->storeEstimates()->create(1,10,1,'Blocked','',hash('sha256',$lock)),PDOException::class);}
        finally{$pdo->rollBack();}test_assert_same($before,$state());
    }
    echo "[PASS] MariaDB actor role and website lock contention refuses writes without partial state\n";++$passed;

    $pdo->exec("CREATE TRIGGER deny_estimate_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic estimate audit fault'");
    $quantity=(string)$pdo->query('SELECT quantity FROM website_store_estimate_lines')->fetchColumn();
    try{test_assert_throws(fn()=>$model->saveDraft(1,10,1,1,4,'Failed title','',[1=>$quantity],hash('sha256','audit-failure')),PDOException::class);}
    finally{$pdo->exec('DROP TRIGGER deny_estimate_audit');}test_assert_same($before,$state());
    echo "[PASS] MariaDB draft revision title audit and operation result roll back together\n";++$passed;

    $model->saveDraft(1,10,1,1,4,'Next title','',[1=>$quantity],hash('sha256','next-version'));$before=$state();
    $pdo->exec("CREATE TRIGGER deny_estimate_copy_line BEFORE INSERT ON website_store_estimate_copy_lines FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic copy line fault'");
    try{test_assert_throws(fn()=>$model->saveCopy(1,10,1,1,5,'Next title','',[1=>$quantity],hash('sha256','copy-line-failure')),PDOException::class);}
    finally{$pdo->exec('DROP TRIGGER deny_estimate_copy_line');}test_assert_same($before,$state());
    echo "[PASS] MariaDB frozen-copy line failure removes the header and all operation evidence atomically\n";++$passed;

    $pdo->exec('ALTER TABLE website_store_estimate_operations DROP FOREIGN KEY fk_store_estimate_operation_draft');
    $pdo->exec('ALTER TABLE website_store_estimate_operations ENGINE=MyISAM');
    try{test_assert_throws(fn()=>$model->create(1,10,1,'Untrusted engine','',hash('sha256','engine')),RuntimeException::class);}
    finally{$pdo->exec('ALTER TABLE website_store_estimate_operations ENGINE=InnoDB');$pdo->exec('ALTER TABLE website_store_estimate_operations ADD CONSTRAINT fk_store_estimate_operation_draft FOREIGN KEY(estimate_id,website_id,customer_id) REFERENCES website_store_estimates(id,website_id,customer_id) ON DELETE CASCADE');}
    test_assert_same($before,$state());
    echo "[PASS] MariaDB nontransactional operation storage fails closed before changing any estimate\n";++$passed;

    $pdo->beginTransaction();try{test_assert_throws(fn()=>$model->create(1,10,1,'Nested','',hash('sha256','nested')),RuntimeException::class);test_assert_true($pdo->inTransaction());}finally{$pdo->rollBack();}
    test_assert_same($before,$state());
    $pdo->exec('UPDATE users SET is_active=0 WHERE id=1');test_assert_throws(fn()=>$model->create(1,10,1,'Kit','',hash('sha256','create')),App\Services\StoreWritePermissionChanged::class);
    $pdo->exec('UPDATE users SET is_active=1 WHERE id=1');test_assert_same($before,$state());
    echo "[PASS] MariaDB outer transactions and revoked successful-replay actors cannot mutate state\n";++$passed;

    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same('19.90',$pdo->query('SELECT price_usd FROM website_store_products')->fetchColumn());
    $unicode=$model->create(1,10,1,str_repeat('界',150),str_repeat('📝',2000),hash('sha256','unicode'));
    test_assert_same(str_repeat('界',150),$model->workspace(1,10,$unicode['estimate_id'])['estimate']['title']);
    test_assert_same(str_repeat('📝',2000),$model->workspace(1,10,$unicode['estimate_id'])['estimate']['notes']);
    echo "[PASS] MariaDB stores full UTF-8 name and note limits without truncation\n";++$passed;
    $copyBefore=$pdo->query('SELECT * FROM website_store_estimate_copies ORDER BY id')->fetchAll();
    $reused=$model->reuseCopy(1,10,1,1,1,'Recovered from fixed copy','',hash('sha256','reuse'));
    $reusedView=$model->workspace(1,10,$reused['estimate_id']);test_assert_same(1,count($reusedView['lines']));
    test_assert_same($copyBefore,$pdo->query('SELECT * FROM website_store_estimate_copies ORDER BY id')->fetchAll());
    test_assert_same($reused,$model->reuseCopy(1,10,1,1,1,'Recovered from fixed copy','',hash('sha256','reuse')));
    echo "[PASS] MariaDB fixed-copy reuse and replay create one independent working estimate\n";++$passed;
    $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(11,2,1,'Other site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at)
        VALUES(21,11,'Other site','/synthetic-estimate-other','draft','{}',1,NOW(),NOW())");
    $before=$state();
    $lookup=$model->workspace(1,10,null,1,null,'#1');
    test_assert_same([1],array_map('intval',array_column($lookup['estimates'],'id')));
    test_assert_same(null,$lookup['before']);test_assert_same(null,$lookup['nextBefore']);
    test_assert_same([],$model->workspace(2,11,null,null,null,'#1')['estimates']);
    test_assert_same([],$model->workspace(1,10,null,null,null,'#9223372036854775808')['estimates']);
    test_assert_same($before,$state());
    echo "[PASS] MariaDB exact reference ignores stale pagination and stays private and read-only\n";++$passed;

    test_assert_same($savedText,$model->copyText(1,10,1,1));
    test_assert_throws(fn()=>$model->copyText(2,11,1,1),App\Services\StoreEstimateNotFound::class);
    test_assert_same($before,$state());
    echo "[PASS] MariaDB download retains exact frozen amounts and cannot cross website owners\n";++$passed;

    echo "Cases: $passed\n";
}finally{$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');}
