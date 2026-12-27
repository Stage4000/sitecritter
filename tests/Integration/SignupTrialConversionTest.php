<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Services\BillingService;
use App\Services\SignupTrialEnrollment;
use App\Services\SignupTrialTerms;
use App\Services\StripeService;

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB configuration is required.\n");exit(1);
}
$config=static fn(string $database):array=>['url'=>'https://fixture.invalid',
    'billing'=>['signup_trials_enabled'=>true,'invoice_due_days'=>2],
    'notifications'=>['email_transport'=>'log'],
    'db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]];
$clock="SET timestamp=UNIX_TIMESTAMP('2026-12-02 12:00:00')";
if(in_array($argv[1]??null,['--convert','--cancel'],true)){
    $app=new Application($config($argv[2]));$app->db()->pdo()->exec($clock);$_SESSION=['auth_user_id'=>(int)$argv[3]+100];
    $q=$app->db()->pdo()->prepare('SELECT terms_sha256 FROM signup_trial_enrollments WHERE customer_id=?');$q->execute([(int)$argv[3]]);$termsHash=$q->fetchColumn();
    file_put_contents($argv[4],'ready');
    try{echo json_encode($argv[1]==='--cancel'
        ? ['canceled'=>(new SignupTrialEnrollment($app))->cancel((int)$argv[3],1,(int)$argv[3]+100,'1',$termsHash)]
        : ['invoice_id'=>$app->billing()->convertExpiredSignupTrial((int)$argv[3])],JSON_THROW_ON_ERROR);}
    catch(Throwable $error){echo json_encode(['error'=>$error->getMessage()],JSON_THROW_ON_ERROR);}exit;
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_trial_conversion_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');
try{
    $app=new Application($config($database), new Tests\Support\BuilderOfferRuntime());$pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec($clock);
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO users(id,name,email,password_hash,created_at,updated_at) VALUES(1,'Owner','owner@example.invalid','fixture',NOW(),NOW());
        INSERT INTO user_roles VALUES(1,1,NOW());UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Recorded website','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Recorded plan',12.70,NOW(),NOW());
        INSERT INTO signup_trial_offers(plan_id,trial_days,revision,enabled,updated_by,created_at,updated_at) VALUES(1,14,1,1,1,NOW(),NOW())");
    $terms=SignupTrialTerms::fromPlan(['id'=>1,'name'=>'Recorded plan','product_name'=>'Recorded website','price_monthly'=>'12.70','currency'=>'USD',
        'service_type'=>'website_hosting','plan_active'=>1,'product_active'=>1],14,1);
    $hash=$terms->snapshot()['terms_sha256'];
    // Synthetic active states exercise billing only; this is not evidence of hosting admission.
    $fixture=static function(int $customer,int $endOffset=-1,string $status='active',string $serviceStatus='active')use($pdo,$app,$terms,$hash):int{
        $pdo->prepare('INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute([$customer,'Fixture '.$customer,'customer'.$customer.'@example.invalid']);
        $pdo->prepare('INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(?,?,?,?,?,NOW(),NOW())')->execute([$customer+100,$customer,'Fixture '.$customer,'user'.$customer.'@example.invalid','fixture']);
        $pdo->prepare('INSERT INTO user_roles VALUES(?,2,NOW())')->execute([$customer+100]);$_SESSION=['auth_user_id'=>$customer+100];
        $id=(new SignupTrialEnrollment($app))->start($customer,1,$customer+100,'1',$hash);
        $at=(new DateTimeImmutable('2026-12-02 12:00:00',new DateTimeZone('UTC')))->modify(($endOffset>=0?'+':'').$endOffset.' seconds')->modify('-14 days');
        $accepted=$terms->accept($customer,$customer+100,'1',$hash,$at);
        $pdo->prepare('UPDATE signup_trial_enrollments SET status=?,accepted_at=?,trial_starts_at=?,trial_ends_at=?,accepted_terms=? WHERE customer_id=?')
            ->execute([$status,$accepted['accepted_at'],$accepted['trial_starts_at'],$accepted['trial_ends_at'],json_encode($accepted,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$customer]);
        $pdo->prepare('UPDATE subscriptions SET current_period_starts_at=?,current_period_ends_at=?,next_invoice_at=? WHERE service_id=?')
            ->execute([$accepted['trial_starts_at'],$accepted['trial_ends_at'],$accepted['trial_ends_at'],$id]);
        $pdo->prepare('UPDATE services SET status=? WHERE id=?')->execute([$serviceStatus,$id]);return $id;
    };
    $counts=static function()use($pdo):array{
        $out=[];foreach(['orders','order_items','invoices','invoice_items','payments','notifications','jobs'] as $table){$out[$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();}return $out;
    };
    $snapshot=static function(int $customer)use($pdo):array{
        $e=$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id='.$customer)->fetch();
        return [$e,$pdo->query('SELECT * FROM subscriptions WHERE service_id='.(int)$e['service_id'])->fetch(),
            $pdo->query('SELECT * FROM services WHERE id='.(int)$e['service_id'])->fetch()];
    };
    $fixture(1,1);$fixture(2,-1,'pending','trial_pending');$fixture(3,-1,'canceled');$fixture(4,-1,'active','suspended');$fixture(5);$fixture(6);
    $pdo->exec("UPDATE customers SET status='suspended' WHERE id=5;UPDATE services SET suspension_reason='Manual hold' WHERE customer_id=6");
    $empty=$counts();
    foreach([1,2,3,4,5,6] as $customer){$before=$snapshot($customer);test_assert_same(null,$app->billing()->convertExpiredSignupTrial($customer));test_assert_same($before,$snapshot($customer));}
    test_assert_same(null,$app->billing()->convertExpiredSignupTrial(999));test_assert_same($empty,$counts());
    echo "Future, pending, canceled, suspended, inactive customer and manually held trials create no invoices.\n";

    $service=$fixture(7,0);$before=$snapshot(7);
    $pdo->exec("UPDATE plans SET price_monthly=99.00,name='Changed',is_active=0 WHERE id=1;UPDATE products SET name='Changed',is_active=0 WHERE id=1;UPDATE signup_trial_offers SET enabled=0,revision=2 WHERE plan_id=1");
    $invoice=$app->billing()->convertExpiredSignupTrial(7);test_assert_true(is_int($invoice)&&$invoice>0);
    $bill=$pdo->query('SELECT * FROM invoices WHERE id='.$invoice)->fetch();
    test_assert_same('12.70',$bill['total_amount']);test_assert_same('USD',$bill['currency']);test_assert_same('unpaid',$bill['status']);test_assert_same(null,$bill['paid_at']);
    test_assert_same('2026-12-04 12:00:00',$bill['due_at']);
    test_assert_same('After trial - Recorded website / Recorded plan',$pdo->query('SELECT description FROM invoice_items WHERE invoice_id='.$invoice)->fetchColumn());
    test_assert_same('12.70',$pdo->query('SELECT total_amount FROM orders WHERE id='.(int)$bill['order_id'])->fetchColumn());
    test_assert_same('renewal',$pdo->query('SELECT order_type FROM orders WHERE id='.(int)$bill['order_id'])->fetchColumn());
    $after=$snapshot(7);test_assert_same('converted',$after[0]['status']);test_assert_same($invoice,(int)$after[0]['converted_invoice_id']);
    foreach(['accepted_terms','terms_sha256','paid_amount','accepted_at','trial_starts_at','trial_ends_at'] as $column){test_assert_same($before[0][$column],$after[0][$column]);}
    test_assert_same('pending_activation',$after[1]['status']);test_assert_same(null,$after[1]['next_invoice_at']);test_assert_same(null,$after[1]['activated_at']);
    test_assert_same('unpaid',$after[2]['billing_status']);test_assert_same('active',$after[2]['status']);
    $once=$counts();test_assert_same(0,$once['payments']);test_assert_same(1,$once['notifications']);test_assert_same(1,$once['jobs']);
    test_assert_same('notification.deliver',$pdo->query('SELECT type FROM jobs')->fetchColumn());
    test_assert_same($invoice,$app->billing()->convertExpiredSignupTrial(7));test_assert_same($once,$counts());test_assert_same($after,$snapshot(7));
    $pdo->exec("UPDATE plans SET price_monthly=12.70,name='Recorded plan',is_active=1 WHERE id=1;UPDATE products SET name='Recorded website',is_active=1 WHERE id=1;UPDATE signup_trial_offers SET enabled=1,revision=1 WHERE plan_id=1");
    echo "Exact UTC expiry creates one unpaid accepted-price renewal despite catalog edits; repeat conversion changes nothing.\n";

    $fixture(8);$before=$snapshot(8);$baseline=$counts();
    foreach(['audit_logs','notifications','jobs'] as $table){
        $pdo->exec("CREATE TRIGGER fixture_refuse_trial_conversion BEFORE INSERT ON ".$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture conversion refusal'");
        test_assert_throws(static fn()=>$app->billing()->convertExpiredSignupTrial(8),PDOException::class,'Fixture conversion refusal');
        $pdo->exec('DROP TRIGGER fixture_refuse_trial_conversion');test_assert_same($baseline,$counts());test_assert_same($before,$snapshot(8));
    }
    $pdo->exec('UPDATE subscriptions SET current_amount=13.00 WHERE service_id='.(int)$before[0]['service_id']);
    test_assert_throws(static fn()=>$app->billing()->convertExpiredSignupTrial(8),RuntimeException::class,'subscription does not match');
    $pdo->exec('UPDATE subscriptions SET current_amount=12.70 WHERE service_id='.(int)$before[0]['service_id']);
    $accepted=json_decode($before[0]['accepted_terms'],true,512,JSON_THROW_ON_ERROR);$accepted['accepted_paid_conversion']=false;
    $pdo->prepare('UPDATE signup_trial_enrollments SET accepted_terms=? WHERE customer_id=8')->execute([json_encode($accepted,JSON_THROW_ON_ERROR)]);
    test_assert_throws(static fn()=>$app->billing()->convertExpiredSignupTrial(8),RuntimeException::class,'immutable terms');
    $pdo->prepare('UPDATE signup_trial_enrollments SET accepted_terms=? WHERE customer_id=8')->execute([$before[0]['accepted_terms']]);
    test_assert_same($baseline,$counts());test_assert_same($before,$snapshot(8));
    $pdo->exec('RENAME TABLE invoice_items TO fixture_saved_invoice_items');
    test_assert_throws(static fn()=>$app->billing()->convertExpiredSignupTrial(8),RuntimeException::class,'transactional');
    $pdo->exec('RENAME TABLE fixture_saved_invoice_items TO invoice_items');test_assert_same($baseline,$counts());
    $pdo->beginTransaction();test_assert_throws(static fn()=>$app->billing()->convertExpiredSignupTrial(8),RuntimeException::class,'available billing transaction');test_assert_true($pdo->inTransaction());$pdo->rollBack();
    echo "Audit/notification/job/storage failure and mismatched consent or subscription roll back every billing mutation.\n";

    $fixture(9);$tmp=sys_get_temp_dir().'/sc-trial-expiry-'.bin2hex(random_bytes(8));mkdir($tmp,0700);$children=[];
    $pdo->beginTransaction();$pdo->query('SELECT id FROM customers WHERE id=9 FOR UPDATE');
    try{
        for($index=0;$index<2;$index++){
            $pipes=[];$ready=$tmp.'/'.$index;$process=proc_open([PHP_BINARY,__FILE__,'--convert',$database,'9',$ready],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes,$ready];
        }
        $deadline=microtime(true)+10;while((!is_file($children[0][2])||!is_file($children[1][2]))&&microtime(true)<$deadline){usleep(10000);}
        test_assert_true(is_file($children[0][2])&&is_file($children[1][2]));$pdo->commit();$ids=[];
        foreach($children as [$process,$pipes,$ready]){
            stream_set_timeout($pipes[1],15);$output=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process),$err);
            $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);test_assert_true(isset($result['invoice_id']),$output);$ids[]=$result['invoice_id'];unlink($ready);
        }
        test_assert_same(1,count(array_unique($ids)));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id=9')->fetchColumn());
    }finally{
        if($pdo->inTransaction()){$pdo->rollBack();}foreach($children as [$process,$pipes,$ready]){if(is_resource($process)){proc_terminate($process);proc_close($process);}if(is_file($ready)){unlink($ready);}}rmdir($tmp);
    }
    echo "Simultaneous real expiry workers return the same invoice and create one billing order.\n";

    $fixture(10);$baseline=$counts();$app->billing()->handleRenewalSweep([]);
    test_assert_same($baseline['invoices']+2,$counts()['invoices']); // eligible8 and10 only; all excluded states stay excluded.
    $once=$counts();$app->billing()->handleRenewalSweep([]);test_assert_same($once,$counts());
    $pdo->exec('DELETE FROM invoices WHERE customer_id=10');
    test_assert_same(null,$app->billing()->convertExpiredSignupTrial(10));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM orders WHERE customer_id=10')->fetchColumn());
    echo "Existing recurring sweep converts due admitted trials once; deletion cannot reissue a converted invoice.\n";

    $broken=$fixture(16);$fixture(17);$regular=$fixture(18,-1,'canceled');
    $pdo->exec('UPDATE subscriptions SET current_amount=13.00 WHERE service_id='.$broken);
    $pdo->exec("UPDATE subscriptions SET status='active',current_amount=20.00,next_invoice_at='2026-12-01 00:00:00' WHERE service_id=".$regular);
    $pdo->exec("UPDATE services SET billing_status='current' WHERE id=".$regular);
    $baseline=$counts();test_assert_throws(static fn()=>$app->billing()->handleRenewalSweep([]),RuntimeException::class,'1 signup trial conversions failed');
    test_assert_same($baseline['invoices']+2,$counts()['invoices']);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id=16')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id=17')->fetchColumn());
    test_assert_same('20.00',$pdo->query('SELECT total_amount FROM invoices WHERE customer_id=18')->fetchColumn());
    $once=$counts();test_assert_throws(static fn()=>$app->billing()->handleRenewalSweep([]),RuntimeException::class,'1 signup trial conversions failed');test_assert_same($once,$counts());
    echo "A corrupt trial reports a retryable failure while healthy trials and existing paid renewals still complete once.\n";

    $pdo->exec('SET timestamp=DEFAULT');
    $billing=new BillingService($app,new StripeService('','whsec_trial_fixture',static function():array{throw new LogicException('No provider HTTP is permitted.');}));
    $deliver=static function(int $amount=1270,string $currency='usd')use($billing,$invoice):void{
        $payload=json_encode(['type'=>'checkout.session.completed','data'=>['object'=>['id'=>'cs_trial_fixture_'.$invoice,'object'=>'checkout.session',
            'mode'=>'payment','status'=>'complete','payment_status'=>'paid','amount_total'=>$amount,'currency'=>$currency,
            'client_reference_id'=>(string)$invoice,'metadata'=>['invoice_id'=>(string)$invoice,'customer_id'=>'7']]]],JSON_THROW_ON_ERROR);
        $time=time();$billing->handleStripeWebhook($payload,'t='.$time.',v1='.hash_hmac('sha256',$time.'.'.$payload,'whsec_trial_fixture'));
    };
    $baseline=$counts();test_assert_throws(static fn()=>$deliver(9900),RuntimeException::class,'does not match');test_assert_same($baseline,$counts());
    $deliver();$paid=$snapshot(7);test_assert_same('active',$paid[1]['status']);test_assert_true(is_string($paid[1]['activated_at']));
    test_assert_true($paid[1]['current_period_starts_at']>$paid[0]['trial_ends_at']);test_assert_same('current',$paid[2]['billing_status']);
    test_assert_same('paid',$pdo->query('SELECT status FROM invoices WHERE id='.$invoice)->fetchColumn());
    test_assert_same('12.70',$pdo->query('SELECT amount FROM payments WHERE invoice_id='.$invoice)->fetchColumn());
    $once=$counts();$deliver();test_assert_same($once,$counts());test_assert_same($paid,$snapshot(7));
    echo "Synthetic signed exact-amount webhook starts the first paid period once; wrong amount is denied and no provider is called.\n";
    $pdo->exec($clock);
    // A converted invoice is not canceled or waived through trial cancellation.
    $_SESSION=['auth_user_id'=>107];$before=$counts();
    test_assert_throws(static fn()=>(new SignupTrialEnrollment($app))->cancel(7,1,107,'1',$hash),RuntimeException::class,'already converted');
    test_assert_same($before,$counts());test_assert_same('paid',$pdo->query('SELECT status FROM invoices WHERE id='.$invoice)->fetchColumn());
    foreach([19=>['--cancel','--convert'],20=>['--cancel','--cancel']] as $customer=>$modes){
        $trialService=$fixture($customer);$tmp=sys_get_temp_dir().'/sc-trial-cancel-'.bin2hex(random_bytes(8));mkdir($tmp,0700);$children=[];
        $pdo->beginTransaction();$pdo->query('SELECT id FROM customers WHERE id='.$customer.' FOR UPDATE');
        try{
            foreach($modes as $index=>$mode){
                $ready=$tmp.'/'.$index;$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,$mode,$database,(string)$customer,$ready],
                    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes,$ready];
            }
            $deadline=microtime(true)+10;while((!is_file($children[0][2])||!is_file($children[1][2]))&&microtime(true)<$deadline){usleep(10000);}
            test_assert_true(is_file($children[0][2])&&is_file($children[1][2]));$pdo->commit();$results=[];
            foreach($children as [$process,$pipes,$ready]){
                stream_set_timeout($pipes[1],15);$output=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process),$err);
                $results[]=json_decode($output,true,512,JSON_THROW_ON_ERROR);unlink($ready);
            }
            $state=$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id='.$customer)->fetchColumn();
            $issued=(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id='.$customer)->fetchColumn();
            if($customer===19&&$state==='converted'){
                test_assert_same(1,$issued);test_assert_true(isset($results[0]['error']));test_assert_true(is_int($results[1]['invoice_id']));
            }else{
                test_assert_same('canceled',$state);test_assert_same(0,$issued);
                if($customer===20){$choices=array_column($results,'canceled');sort($choices);test_assert_same([false,true],$choices);}
                else{test_assert_same(true,$results[0]['canceled']);test_assert_same(null,$results[1]['invoice_id']);}
                test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=".$trialService." AND event_type='signup_trial_canceled'")->fetchColumn());
            }
        }finally{
            if($pdo->inTransaction()){$pdo->rollBack();}foreach($children as [$process,$pipes,$ready]){if(is_resource($process)){proc_terminate($process);proc_close($process);}if(is_file($ready)){unlink($ready);}}rmdir($tmp);
        }
    }
    $missing=$fixture(21);$pdo->exec('DELETE FROM services WHERE id='.$missing);$_SESSION=['auth_user_id'=>121];
    test_assert_same(true,(new SignupTrialEnrollment($app))->cancel(21,1,121,'1',$hash));
    test_assert_same('canceled',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=21')->fetchColumn());
    $foreign=$fixture(22);$pdo->exec('UPDATE services SET customer_id=1 WHERE id='.$foreign);$_SESSION=['auth_user_id'=>122];$before=$counts();
    test_assert_throws(static fn()=>(new SignupTrialEnrollment($app))->cancel(22,1,122,'1',$hash),RuntimeException::class,'binding changed');test_assert_same($before,$counts());
    test_assert_same('active',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=22')->fetchColumn());
    echo "Expiry/cancellation and duplicate-cancellation process races are exclusive; paid invoices, foreign bindings and missing-service consumption remain safe.\n";
}finally{
    if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollBack();}$server->exec('DROP DATABASE `'.$database.'`');
}
