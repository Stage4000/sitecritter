<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Controllers\AdminSignupTrialOffersController;
use App\Http\Request;
use App\Http\Response;
use App\Services\SignupTrialOffers;

$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn) || $dsn==='' || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB fixture configuration is required.\n");exit(1);
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_trial_offer_fixture_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');
$prior=$_SESSION??[];
$_SESSION=['_csrf_token'=>'synthetic-trial-csrf'];
try {
    $app=new Application(['name'=>'Synthetic trial config','paths'=>['views'=>dirname(__DIR__,2).'/views'],'url'=>'https://fixture.invalid','db'=>['dsn'=>$dsn.';dbname='.$database,
        'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]]);
    $pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration) $pdo->exec((string)file_get_contents($migration));
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO users(id,name,email,password_hash,is_active,created_at,updated_at) VALUES
        (1,'Owner','owner@example.invalid','synthetic',1,NOW(),NOW()),(2,'Delegate','delegate@example.invalid','synthetic',1,NOW(),NOW()),
        (3,'Ordinary','ordinary@example.invalid','synthetic',1,NOW(),NOW()),(4,'Customer','customer@example.invalid','synthetic',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW()),(3,1,NOW()),(4,2,NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO platform_super_admin_grants(user_id,granted_at) VALUES(2,NOW())");
    $_SESSION['auth_user_id']=1;
    $app->catalog()->createProductWithPlan(['product_name'=>'Synthetic website','plan_name'=>'Paid monthly','description'=>'Fixture only',
        'service_type'=>'website_hosting','price_monthly'=>'19.00','storage_gb'=>1,'email_accounts'=>1],1);
    $plan=(int)$pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $app->router()->get('/admin/trial-offers',[AdminSignupTrialOffersController::class,'index']);
    $app->router()->post('/admin/trial-offers/{id}',[AdminSignupTrialOffersController::class,'save']);
    $offers=new SignupTrialOffers($app);
    $status=static fn(Response $r):int=>(new ReflectionProperty(Response::class,'status'))->getValue($r);
    $request=static fn(array $body=[]):Response=>$app->router()->dispatch(new Request('POST','/admin/trial-offers/'.$plan,[], $body,'',[]),$app);
    $identity=static function(?int $id)use($app):void {$app->auth()->logout();if($id!==null)$_SESSION['auth_user_id']=$id;consume_flashes();};
    $counts=static function()use($pdo):array {$out=[];foreach(['plans','products','orders','invoices','services','subscriptions','jobs','notifications']as$table)$out[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);return$out;};
    $baseline=$counts();
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM signup_trial_offers')->fetchColumn());
    $first=$offers->adminOffers()[0];test_assert_same(0,$first['revision']);test_assert_same(false,$first['enabled']);
    test_assert_same(14,$first['trial_days']);
    $get=$app->router()->dispatch(new Request('GET','/admin/trial-offers',[],[],'',[]),$app);
    test_assert_same(200,$status($get));
    test_assert_true(str_contains((new ReflectionProperty(Response::class,'headers'))->getValue($get)['Cache-Control'],'private, no-store')); 
    echo "[PASS] Migration seeds no offers; absent offers are disabled\n";

    $input=['_csrf'=>'synthetic-trial-csrf','trial_days'=>'14','revision'=>'0','enabled'=>'1'];
    foreach([null,3,4]as$denied){$identity($denied);test_assert_same(403,$status($request($input)));test_assert_throws(fn()=>$offers->adminOffers(),RuntimeException::class);}
    $identity(1);
    foreach(['customer_support_session','admin_customer_preview']as$key){$_SESSION[$key]=['customer_id'=>1];test_assert_throws(fn()=>$offers->save($plan,14,true,0),RuntimeException::class);test_assert_same(403,$status($request($input))); unset($_SESSION[$key]);}
    test_assert_same(403,$status($request(['_csrf'=>'wrong']+$input)));
    test_assert_same(422,$status($request(['enabled'=>['1']]+$input)));
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM signup_trial_offers')->fetchColumn());
    echo "[PASS] Anonymous, customer, ordinary admin, switched sessions and malformed/CSRF inputs denied\n";

    test_assert_same(1,$offers->save($plan,'1',false,0));
    $identity(2);test_assert_same(2,$offers->save($plan,'90',true,1));
    test_assert_same(2,$offers->save($plan,'90',true,2));
    test_assert_same(2,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='signup.trial_offer_configured'")->fetchColumn());
    $last=$pdo->query("SELECT actor_user_id,context_json FROM audit_logs WHERE action='signup.trial_offer_configured' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    test_assert_same(2,(int)$last['actor_user_id']);
    $audit=json_decode($last['context_json'],true,flags:JSON_THROW_ON_ERROR);test_assert_same(1,$audit['previous_revision']);test_assert_same(false,$audit['previous_enabled']);
    test_assert_throws(fn()=>$offers->save($plan,7,false,1),RuntimeException::class,'changed');
    test_assert_throws(fn()=>$offers->save($plan,91,false,2),RuntimeException::class);
    echo "[PASS] Owner/delegate writes are versioned and audited; no-op and stale revisions cannot append changes\n";

    $pdo->exec('DELETE FROM platform_super_admin_grants WHERE user_id=2');
    test_assert_throws(fn()=>$offers->save($plan,7,false,2),RuntimeException::class);
    $identity(1);
    $pdo->exec("UPDATE plans SET is_active=0 WHERE id=$plan");
    test_assert_throws(fn()=>$offers->save($plan,7,true,2),RuntimeException::class,'active paid');
    test_assert_same(3,$offers->save($plan,7,false,2));
    $pdo->exec("UPDATE plans SET is_active=1 WHERE id=$plan");
    echo "[PASS] Revoked delegates and inactive enabled offers rejected; disabled retirement remains available\n";

    $before=$pdo->query('SELECT * FROM signup_trial_offers')->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("CREATE TRIGGER synthetic_trial_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action='signup.trial_offer_configured' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'; END IF; END");
    test_assert_throws(fn()=>$offers->save($plan,30,true,3),PDOException::class,'synthetic audit failure');
    test_assert_same($before,$pdo->query('SELECT * FROM signup_trial_offers')->fetchAll(PDO::FETCH_ASSOC));
    test_assert_true(!$pdo->inTransaction());$pdo->exec('DROP TRIGGER synthetic_trial_audit_failure');
    echo "[PASS] Late audit failure rolls back offer metadata and revision atomically\n";

    test_assert_same(303,$status($request(['revision'=>'3','trial_days'=>'30']+$input)));
    test_assert_same(4,(int)$pdo->query('SELECT revision FROM signup_trial_offers')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT enabled FROM signup_trial_offers')->fetchColumn());
    test_assert_same($baseline,$counts());
    foreach(['trial_days=0','trial_days=91','enabled=2','revision=0']as$invalid){
        test_assert_throws(fn()=>$pdo->exec('UPDATE signup_trial_offers SET '.$invalid),PDOException::class);
    }
    echo "[PASS] Native HTTP save and database checks work without catalog, invoice, service, job or subscription changes\n";
}finally{
    $_SESSION=$prior;
    $server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
