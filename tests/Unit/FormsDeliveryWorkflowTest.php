<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FormsDeliveryFixture.php';
use App\Services\FormsDeliveryService;
use App\Services\FormsDeliveryTransport;

return [
    'Forms disabled defaults and explicit boolean activation never queue real email accidentally' => static function():void {
        foreach([false,'true','1',1] as $enabled){[$fixture,$app,$pdo,$request]=forms_delivery_fixture($enabled);try {
            $app->forms()->submit(20,$fixture->contactPageId,$request);test_assert_same('disabled',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            $app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);$app->forms()->submit(20,$fixture->contactPageId,$request);
            test_assert_same(['disabled','held'],$pdo->query('SELECT state FROM form_delivery_intents ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        }finally{$fixture->cleanup();}}
    },
    'Forms actual queue worker and fake mail handoff preserve recipient snapshot and never claim inbox delivery' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {
            $job=forms_delivery_queued($app,$fixture,$request);test_assert_same(['intent_id'=>1],$job['payload']);test_assert_same(1,(int)$job['max_attempts']);$calls=[];
            $transport=new FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function($to,$subject,$body,$headers)use(&$calls){$calls[]=[$to,$subject,$headers];return true;});
            $worker=new FormsDeliveryService($app,$transport);$worker->handle($job);$worker->handle($job);
            test_assert_same([['recipient@example.test','New website contact message',"MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: sender@example.test"]],$calls);
            test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_true(str_contains(FormsDeliveryService::statusLabel('accepted'),'not confirmed'));
            test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,1,1),DomainException::class);
        }finally{$fixture->cleanup();}
    },
    'Unchanged email settings are a no-op but stale settings revisions still conflict' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {
            $app->formDelivery()->saveSettings(1,10,'',false,0);test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
            $job=forms_delivery_queued($app,$fixture,$request);$before=$pdo->query('SELECT total_changes()')->fetchColumn();$app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,1);
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());test_assert_same('queued',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_throws(static fn()=>$app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0),App\Services\FormDeliveryConflict::class);
        }finally{$fixture->cleanup();}
    },
    'Forms log backend records locally and never invokes mail sender or claims delivery' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$calls=0;
            $worker=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'log','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));$worker->handle($job);
            test_assert_same('recorded',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());test_assert_same(0,$calls);
        }finally{$fixture->cleanup();}
    },
    'Forms recipient edits disable and ownership changes prevent unclaimed sends without rerouting snapshots' => static function():void {
        foreach(['edit','disable','owner'] as $change){[$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);
            if($change==='owner'){$pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');}else{$app->formDelivery()->saveSettings(1,10,'new@example.test',$change==='edit',1);}
            $calls=0;$worker=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));$worker->handle($job);
            test_assert_same(0,$calls);test_assert_same('cancelled',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());test_assert_same('recipient@example.test',$pdo->query('SELECT recipient FROM form_delivery_intents')->fetchColumn());
        }finally{$fixture->cleanup();}}
    },
    'Transferred websites do not expose or reuse the previous owners recipient for new submissions' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {
            $job=forms_delivery_queued($app,$fixture,$request);$pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
            $settings=$app->formDelivery()->settingsForCustomer(2,10);test_assert_same('',$settings['recipient']);test_assert_same(false,$settings['enabled']);test_assert_same(1,$settings['revision']);
            $app->forms()->submit(20,$fixture->contactPageId,$request);$latest=$pdo->query('SELECT * FROM form_delivery_intents ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);test_assert_same('disabled',$latest['state']);test_assert_same('',$latest['recipient']);
            $app->formDelivery()->saveSettings(2,10,'new-owner@example.test',true,1);$app->forms()->submit(20,$fixture->contactPageId,$request);
            $latest=$pdo->query('SELECT * FROM form_delivery_intents ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);test_assert_same('queued',$latest['state']);test_assert_same('new-owner@example.test',$latest['recipient']);
            test_assert_same('cancelled',$pdo->query('SELECT state FROM form_delivery_intents WHERE id=1')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Persisted sending after worker loss becomes unknown on replay without any adapter invocation' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {
            $job=forms_delivery_queued($app,$fixture,$request);$pdo->exec("UPDATE form_delivery_intents SET state='sending',claim_token='synthetic-persisted-claim'");$calls=0;
            $worker=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));$worker->handle($job);
            test_assert_same(0,$calls);test_assert_same('unknown',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Forms ambiguous handoff and duplicate in-flight claim become unknown with no safe retry' => static function():void {
        foreach(['throw','false','duplicate'] as $mode){[$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$calls=0;$worker=null;
            $transport=new FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls,&$worker,$job,$mode){$calls++;if($mode==='duplicate'){$worker->handle($job);return true;}if($mode==='throw'){throw new RuntimeException('PRIVATE-TRANSPORT-ERROR');}return false;});
            $worker=new FormsDeliveryService($app,$transport);$worker->handle($job);$worker->handle($job);
            test_assert_same(1,$calls);test_assert_same('unknown',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,1,1),DomainException::class);
        }finally{$fixture->cleanup();}}
    },
    'Forms known preflight failure supports scoped capped retry and never sends with invalid headers' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$calls=0;
            $worker=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'mail','from_address'=>"sender@example.test\r\nBcc: hidden@example.test"],static function()use(&$calls){$calls++;return true;}));
            for($i=1;$i<=3;$i++){$worker->handle($job);$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']);test_assert_same('failed_preflight',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());if($i<3){$app->formDelivery()->retryForCustomer(1,10,1,1);$job=$app->queue()->claimNext('retry-worker');}}
            test_assert_same(0,$calls);test_assert_same(3,(int)$pdo->query('SELECT attempts FROM form_delivery_intents')->fetchColumn());
            test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,1,1),DomainException::class);
        }finally{$fixture->cleanup();}
    },
    'Safe manual retry succeeds after sender preflight repair without changing recipient snapshot' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {
            $job=forms_delivery_queued($app,$fixture,$request);$bad=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'mail','from_address'=>'bad'],static function(){throw new RuntimeException('Unexpected sender invocation');}));$bad->handle($job);$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']);
            $app->formDelivery()->retryForCustomer(1,10,1,1);$next=$app->queue()->claimNext('safe-retry-worker');$calls=0;
            $good=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));$good->handle($next);
            test_assert_same(1,$calls);test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());test_assert_same('recipient@example.test',$pdo->query('SELECT recipient FROM form_delivery_intents')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Disabling settings cannot recall an already claimed handoff and never creates a second send' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$calls=0;
            $worker=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use($app,&$calls){$calls++;$app->formDelivery()->saveSettings(1,10,'recipient@example.test',false,1);return true;}));$worker->handle($job);$worker->handle($job);
            test_assert_same(1,$calls);test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());test_assert_same(0,(int)$pdo->query('SELECT enabled FROM form_delivery_settings')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Forms stale job claims and foreign settings retry operations cannot disclose or send' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$worker=new FormsDeliveryService($app,new FormsDeliveryTransport(['transport'=>'log','from_address'=>'sender@example.test'],static function(){throw new RuntimeException('Log sink must not invoke sender');}));
            $stale=$job;$stale['attempt_id']=999;test_assert_throws(static fn()=>$worker->handle($stale),RuntimeException::class);
            test_assert_throws(static fn()=>$app->formDelivery()->settingsForCustomer(2,10),DomainException::class);test_assert_throws(static fn()=>$app->formDelivery()->saveSettings(2,10,'other@example.test',true,1),DomainException::class);
            test_assert_throws(static fn()=>$app->formDelivery()->saveSettings(1,10,'other@example.test',true,0),App\Services\FormDeliveryConflict::class);
            test_assert_throws(static fn()=>$app->formDelivery()->saveSettings(1,10,"x@example.test\r\nBcc:y@example.test",true,1),DomainException::class);
            test_assert_same('queued',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Forms outbox or job insert failure rolls back submission event audit and unique intent together' => static function():void {
        foreach(['form_delivery_intents','jobs'] as $fail){[$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$app->formDelivery()->saveSettings(1,10,'recipient@example.test',true,0);$before=[];$tables=['website_form_submissions','service_events','audit_logs','form_delivery_intents','jobs'];foreach($tables as $t){$before[$t]=(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn();}
            $pdo->exec("CREATE TRIGGER reject_outbox BEFORE INSERT ON $fail BEGIN SELECT RAISE(FAIL,'synthetic outbox failure'); END");test_assert_throws(static fn()=>$app->forms()->submit(20,$fixture->contactPageId,$request),RuntimeException::class);
            foreach($tables as $t){test_assert_same($before[$t],(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn());}test_assert_same(false,$pdo->inTransaction());
        }finally{$fixture->cleanup();}}
    },
];
