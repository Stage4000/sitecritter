<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Application;
use App\Services\{CatalogService,PlatformSuperAdmin};

$dsn=(string)getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!str_starts_with($dsn,'mysql:')||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    throw new RuntimeException('Explicit disposable database creation authority required.');
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
$server=new PDO($dsn,$user,$password,$options);$name='sc_catalog_edit_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$name.'`');$prior=$_SESSION??[];
try{
    $app=new Application(['name'=>'Synthetic catalog','paths'=>['views'=>dirname(__DIR__,2).'/views'],'url'=>'https://fixture.invalid','db'=>['dsn'=>$dsn.';dbname='.$name,'user'=>$user,'pass'=>$password,'options'=>$options]]);$db=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[]as$file){$sql=file_get_contents($file);test_assert_true(is_string($sql));$db->exec($sql);}
    $db->exec("INSERT INTO roles(id,name) VALUES(1,'admin');
        INSERT INTO users(id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,'Synthetic owner','owner@example.invalid','synthetic-unused-hash',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW())");
    $db->beginTransaction();PlatformSuperAdmin::bindFirstActiveAdmin($db,1,'owner@example.invalid',true);$db->commit();$_SESSION=['auth_user_id'=>1];
    $catalog=$app->catalog();$catalog->createProductWithPlan(['product_name'=>'Synthetic website','description'=>'Fixture description','plan_name'=>'Fixture plan','service_type'=>'website_hosting','price_monthly'=>'12.50','email_accounts'=>1,'storage_gb'=>10],1);
    $before=$catalog->plansForManagement()[0];$plan=(int)$before['id'];
    $input=['product_name'=>'Updated synthetic website','description'=>'Updated fixture description','plan_name'=>'Updated fixture plan','price'=>'19.99','edit_version'=>CatalogService::productEditVersion($before)];
    test_assert_true($catalog->updateProductPlan($plan,$input,1));$saved=$catalog->plansForManagement()[0];test_assert_same('19.99',$saved['price_monthly']);test_assert_same('Updated synthetic website',$saved['product_name']);
    $audits=(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();$same=$input;$same['edit_version']=CatalogService::productEditVersion($saved);
    test_assert_same(false,$catalog->updateProductPlan($plan,$same,1));test_assert_same($audits,(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_throws(fn()=>$catalog->updateProductPlan($plan,$input,1),RuntimeException::class,'changed');test_assert_same($saved,$catalog->plansForManagement()[0]);
    echo "[PASS] Real MariaDB catalog edits preserve exact price, audit once, keep no-op receipts clean and refuse stale versions\n";
    $db->exec("CREATE TRIGGER reject_catalog_edit_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic catalog edit audit failure'");
    $failed=$same;$failed['price']='25.00';$failed['product_name']='Must roll back';
    test_assert_throws(fn()=>$catalog->updateProductPlan($plan,$failed,1),PDOException::class);
    test_assert_true(!$db->inTransaction());test_assert_same($saved,$catalog->plansForManagement()[0]);test_assert_same($audits,(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    $db->exec('DROP TRIGGER reject_catalog_edit_audit');echo "[PASS] A late audit exception rolls back product and plan changes without retaining an owned transaction\n";
    $db->beginTransaction();test_assert_throws(fn()=>$catalog->updateProductPlan($plan,$same,1),RuntimeException::class,'transactional');test_assert_true($db->inTransaction());$db->rollBack();
    echo "[PASS] An ambient caller transaction is refused without taking ownership\n";
    $db->exec('DROP TABLE platform_super_admin_grants');
    test_assert_throws(fn()=>$catalog->updateProductPlan($plan,$failed,1),RuntimeException::class,'not currently authorized');
    test_assert_true(!$db->inTransaction());test_assert_same($saved,$catalog->plansForManagement()[0]);
    echo "[PASS] Missing authority storage refuses before catalog writes and releases the owned transaction\n";
}finally{$_SESSION=$prior;$server->exec('DROP DATABASE `'.$name.'`');}
