<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Application;
use App\Controllers\SignupTrialController;
use App\Http\Request;
use App\Http\Response;

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB configuration is required.\n");exit(1);
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_trial_review_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');
try{
    $config=['url'=>'https://fixture.invalid','name'=>'Fixture','paths'=>['views'=>dirname(__DIR__,2).'/views'],
        'billing'=>['signup_trials_enabled'=>true], 'db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>(string)getenv('MIGRATION_TEST_USER'),
        'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]];
    $app=new Application($config, new Tests\Support\BuilderOfferRuntime());$pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'One','one@example.invalid',NOW(),NOW()),(2,'Two','two@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES
            (1,NULL,'Owner','owner@example.invalid','fixture',NOW(),NOW()),(2,1,'One','one@example.invalid','fixture',NOW(),NOW()),(3,2,'Two','two@example.invalid','fixture',NOW(),NOW());
        INSERT INTO user_roles VALUES(1,1,NOW()),(2,2,NOW()),(3,2,NOW());UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Website <script>unsafe()</script>','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Monthly <b>plan</b>',12.70,NOW(),NOW());
        INSERT INTO signup_trial_offers(plan_id,trial_days,revision,enabled,updated_by,created_at,updated_at) VALUES(1,14,1,1,1,NOW(),NOW())");
    $app->router()->get('/trials/{id}',[SignupTrialController::class,'show']);$app->router()->post('/trials/{id}',[SignupTrialController::class,'accept']);
    $app->router()->post('/trials/{id}/cancel',[SignupTrialController::class,'cancel']);
    $app->router()->get('/catalog',[\App\Controllers\CustomerController::class,'catalog']);
    $catalog=static function()use($app):string{
        $r=$app->router()->dispatch(new Request('GET','/catalog',[],[],'',[]),$app);
        test_assert_same(200,(new ReflectionProperty(Response::class,'status'))->getValue($r));
        return (new ReflectionProperty(Response::class,'body'))->getValue($r);
    };
    $dispatch=static function(string $method='GET',array $body=[],string $id='1',bool $cancel=false)use($app):array{
        $r=$app->router()->dispatch(new Request($method,'/trials/'.$id.($cancel?'/cancel':''),[],$body,'',[]),$app);
        return [(new ReflectionProperty(Response::class,'status'))->getValue($r),(new ReflectionProperty(Response::class,'body'))->getValue($r),
            (new ReflectionProperty(Response::class,'headers'))->getValue($r)];
    };
    $signIn=static function(?int $id)use($app):void{$app->auth()->logout();$_SESSION=['_csrf_token'=>'trial-review-fixture'];if($id!==null){$_SESSION['auth_user_id']=$id;}};
    $counts=static function()use($pdo):array{$out=[];foreach(['services','subscriptions','signup_trial_enrollments','service_events','audit_logs','jobs','orders','invoices','payments'] as $t){$out[$t]=(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn();}return $out;};
    $signIn(null);test_assert_same(302,$dispatch()[0]);$signIn(1);test_assert_same(403,$dispatch()[0]);
    $signIn(2);$_SESSION['admin_customer_preview']=[];test_assert_same(403,$dispatch()[0]);unset($_SESSION['admin_customer_preview']);
    $pdo->exec("UPDATE customers SET status='suspended' WHERE id=1");test_assert_same(403,$dispatch()[0]);$pdo->exec("UPDATE customers SET status='active' WHERE id=1");
    $empty=$counts();$page=$dispatch();test_assert_same(200,$page[0]);test_assert_same($empty,$counts());
    test_assert_true(str_contains($catalog(),'Review trial terms'));test_assert_same($empty,$counts());
    test_assert_true(str_contains($page[2]['Cache-Control'],'no-store'));test_assert_same('noindex',$page[2]['X-Robots-Tag']);
    test_assert_true(str_contains($page[1],'&lt;script&gt;unsafe()&lt;/script&gt;'));test_assert_true(!str_contains($page[1],'<script>unsafe()'));
    test_assert_true(str_contains($page[1],'$12.70 USD per month'));test_assert_true(str_contains($page[1],'14-day trial'));
    test_assert_true(preg_match('/name="terms_sha256" value="([a-f0-9]{64})"/',$page[1],$m)===1);$hash=$m[1];
    $body=['_csrf'=>'trial-review-fixture','trial_identity'=>'2:1','accept_paid_conversion'=>'1','terms_sha256'=>$hash];
    test_assert_same(403,$dispatch('POST',array_replace($body,['_csrf'=>['bad']]))[0]);
    test_assert_same(403,$dispatch('POST',array_replace($body,['trial_identity'=>'3:2']))[0]);
    foreach([null,true,1,'yes',['1']] as $consent){test_assert_same(409,$dispatch('POST',array_replace($body,['accept_paid_conversion'=>$consent]))[0]);}
    $signIn(3);test_assert_same(403,$dispatch('POST',$body)[0]);$signIn(2);test_assert_same($empty,$counts());
    echo "Private read-only terms, escaped names, explicit consent, active direct authority, CSRF and account binding verified.\n";
    $pdo->exec('UPDATE plans SET price_monthly=99.00 WHERE id=1');$stale=$dispatch('POST',$body);test_assert_same(409,$stale[0]);
    test_assert_true(str_contains($stale[1],'<a href="/trials/1">'));test_assert_true(!str_contains($stale[1],'accept_paid_conversion'));test_assert_same($empty,$counts());
    $pdo->exec('UPDATE plans SET price_monthly=12.70 WHERE id=1;UPDATE signup_trial_offers SET enabled=0 WHERE plan_id=1');
    test_assert_same(404,$dispatch()[0]);test_assert_same(409,$dispatch('POST',$body)[0]);$pdo->exec('UPDATE signup_trial_offers SET enabled=1 WHERE plan_id=1');
    test_assert_same(404,$dispatch('GET',[],'x')[0]);
    $htmlDir=getenv('SIGNUP_TRIAL_HTML_DIR');if(is_string($htmlDir)&&$htmlDir!==''){file_put_contents($htmlDir.'/review.html',$dispatch()[1]);}
    $pdo->exec("CREATE TRIGGER fixture_refuse_trial_review BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture refusal'");
    $uncertain=$dispatch('POST',$body);test_assert_same(503,$uncertain[0]);test_assert_true(str_contains($uncertain[1],'<a href="/trials/1">'));
    $pdo->exec('DROP TRIGGER fixture_refuse_trial_review');test_assert_same($empty,$counts());
    $result=$dispatch('POST',$body);test_assert_same(303,$result[0]);test_assert_same('/trials/1',$result[2]['Location']);$once=$counts();
    test_assert_same(303,$dispatch('POST',$body)[0]);test_assert_same($once,$counts());
    foreach(['orders','invoices','payments','jobs'] as $t){test_assert_same(0,$once[$t]);}
    $pdo->exec("UPDATE plans SET price_monthly=99.00,name='Edited' WHERE id=1;UPDATE signup_trial_offers SET enabled=0,revision=2 WHERE plan_id=1");
    $confirmed=$dispatch();test_assert_same(200,$confirmed[0]);test_assert_true(str_contains($confirmed[1],'$12.70 USD per month'));
    test_assert_true(str_contains($catalog(),'View your recorded trial terms and dates'));test_assert_true(!str_contains($catalog(),'Review trial terms'));
    test_assert_true(str_contains($confirmed[1],'Website setup has not started.'));test_assert_true(!str_contains($confirmed[1],'name="accept_paid_conversion"'));
    $end=$pdo->query('SELECT trial_ends_at FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn();test_assert_true(str_contains($confirmed[1],$end.' UTC'));
    if(is_string($htmlDir)&&$htmlDir!==''){file_put_contents($htmlDir.'/confirmed.html',$confirmed[1]);}
    test_assert_same(303,$dispatch('POST',$body)[0]);test_assert_same($once,$counts());
    $signIn(3);test_assert_same(404,$dispatch()[0]);test_assert_true(!str_contains($dispatch()[1],$end.' UTC'));
    $off=new SignupTrialController(new Application(['billing'=>['signup_trials_enabled'=>false]]));
    test_assert_same(404,(new ReflectionProperty(Response::class,'status'))->getValue($off->show(new Request('GET','/trials/1',[],[],'',[]))));
    echo "Stale/disabled terms, rollback and idempotent confirmation verified; original accepted price/dates remain private after offer edits; default gate stays off.\n";
    $signIn(2);$cancelBody=['_csrf'=>'trial-review-fixture','trial_identity'=>'2:1','terms_sha256'=>$hash,'cancel_trial'=>'1'];
    $cancel=static fn(array $values):array=>$dispatch('POST',$values,'1',true);
    $before=$counts();$acceptedBefore=$pdo->query('SELECT accepted_terms FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn();
    test_assert_same(403,$cancel(array_replace($cancelBody,['_csrf'=>'wrong']))[0]);
    test_assert_same(403,$cancel(array_replace($cancelBody,['trial_identity'=>'3:2']))[0]);
    test_assert_same(409,$cancel(array_replace($cancelBody,['terms_sha256'=>str_repeat('a',64)]))[0]);
    foreach([null,true,1,'yes',['1']] as $confirmation){test_assert_same(409,$cancel(array_replace($cancelBody,['cancel_trial'=>$confirmation]))[0]);}
    $signIn(3);test_assert_same(403,$cancel($cancelBody)[0]);
    test_assert_throws(static fn()=>(new \App\Services\SignupTrialEnrollment($app))->cancel(1,1,3,'1',$hash),RuntimeException::class,'active direct customer');
    $signIn(2);test_assert_same($before,$counts());
    $pdo->exec("CREATE TRIGGER fixture_refuse_cancel BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture cancellation refusal'");
    test_assert_same(503,$cancel($cancelBody)[0]);$pdo->exec('DROP TRIGGER fixture_refuse_cancel');test_assert_same($before,$counts());
    test_assert_same('pending',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    test_assert_same('trialing',$pdo->query('SELECT status FROM subscriptions WHERE customer_id=1')->fetchColumn());
    test_assert_same(303,$cancel($cancelBody)[0]);$canceled=$counts();
    test_assert_same('canceled',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    test_assert_same('canceled',$pdo->query('SELECT status FROM subscriptions WHERE customer_id=1')->fetchColumn());
    test_assert_same(null,$pdo->query('SELECT next_invoice_at FROM subscriptions WHERE customer_id=1')->fetchColumn());
    test_assert_same('trial_canceled',$pdo->query('SELECT billing_status FROM services WHERE customer_id=1')->fetchColumn());
    test_assert_same('trial_pending',$pdo->query('SELECT status FROM services WHERE customer_id=1')->fetchColumn());
    test_assert_same($acceptedBefore,$pdo->query('SELECT accepted_terms FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    test_assert_same(303,$cancel($cancelBody)[0]);test_assert_same($canceled,$counts());
    test_assert_same(null,$app->billing()->convertExpiredSignupTrial(1));test_assert_same($canceled,$counts());
    $canceledPage=$dispatch();test_assert_true(str_contains($canceledPage[1],'No invoice will be created from this trial.'));
    test_assert_true(!str_contains($canceledPage[1],'name="cancel_trial"'));
    if(is_string($htmlDir)&&$htmlDir!==''){file_put_contents($htmlDir.'/canceled.html',$canceledPage[1]);}
    test_assert_same(303,$dispatch('POST',$body)[0]);test_assert_same($canceled,$counts());
    test_assert_same('canceled',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    $offResponse=$off->cancel(new Request('POST','/trials/1/cancel',[],[],'',[]));test_assert_same(404,(new ReflectionProperty(Response::class,'status'))->getValue($offResponse));
    echo "Customer cancellation requires explicit bound confirmation, rolls back on audit failure, stops conversion once, preserves consent and does not restart through a signup retry.\n";
}finally{if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollBack();}$server->exec('DROP DATABASE `'.$database.'`');}
