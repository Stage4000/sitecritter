<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';
require_once dirname(__DIR__).'/Support/FormsDeliveryFixture.php';
use App\Services\FormsDeliveryService;
use App\Services\FormsDeliveryTransport;

return [
    'Owner settings distinguish a configured sender, a hosting hold and local recording without changing job eligibility' => static function (): void {
        foreach (['configured', 'hold', 'log'] as $mode) {
            [$fixture, $app, $pdo, $request] = forms_delivery_fixture(recordOnly: $mode === 'log');
            try {
                $delivery = $app->formDelivery();
                test_assert_same(true, $delivery->platformEnabled());
                test_assert_same('off', FormsDeliveryService::inboxAlertStatus($delivery->settingsForCustomer(1, 10)));
                if ($mode === 'hold') {
                    $pdo->exec("UPDATE services SET parent_hold_service_id=7 WHERE id=10");
                }
                $canSend = $mode === 'configured';
                $receipt = $delivery->saveSettings(1, 10, 'sample@example.test', true, 0);
                test_assert_same($canSend, $receipt['sending_active']);
                $settings = $delivery->settingsForCustomer(1, 10);
                test_assert_same($canSend, App\Services\FormsSettingsSnapshot::forSettings($settings, 1)['sending_active']);
                test_assert_same($canSend ? 'requested' : 'paused', FormsDeliveryService::inboxAlertStatus($settings));
                $app->forms()->submit(20, $fixture->contactPageId, $request);
                test_assert_same($mode === 'hold' ? 'held' : 'queued', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
                test_assert_same($mode === 'hold' ? 0 : 1, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
                if ($mode === 'hold') {
                    $pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=10');
                    test_assert_same('requested', FormsDeliveryService::inboxAlertStatus($delivery->settingsForCustomer(1, 10)));
                    test_assert_same('held', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
                }
                $pdo->exec("UPDATE form_delivery_settings SET recipient='incomplete' WHERE website_id=20");
                test_assert_same('address', FormsDeliveryService::inboxAlertStatus($delivery->settingsForCustomer(1, 10)));
                test_assert_throws(static fn() => $delivery->settingsForCustomer(2, 10), DomainException::class);
            } finally {
                $fixture->cleanup();
            }
        }
    },

    'A local recorder cannot consume an owner retry after a hold clears' => static function (): void {
        [$fixture, $app, $pdo, $request] = forms_delivery_fixture(recordOnly: true);
        try {
            $delivery = $app->formDelivery();
            $delivery->saveSettings(1, 10, 'sample@example.test', true, 0);
            $pdo->exec("UPDATE services SET suspension_reason='fixture hold' WHERE id=10");
            $app->forms()->submit(20, $fixture->contactPageId, $request);
            $pdo->exec('UPDATE services SET suspension_reason=NULL WHERE id=10');
            $message = $app->forms()->workspace(1, 10, submissionId: 1)['message'];
            test_assert_same(false, $message['email_can_retry']);
            test_assert_throws(static fn() => $delivery->retryForCustomer(1, 10, 1, 1), DomainException::class);
            test_assert_same('held', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='form.email_retry_requested'")->fetchColumn());
        } finally {
            $fixture->cleanup();
        }
    },

    'An exact queued or newly saved Forms alert stays unsent during a hosting hold and only retries deliberately after resume' => static function (): void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();
        try {
            $job=forms_delivery_queued($app,$fixture,$request);
            $sent=0;
            $worker=new FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],
                static function () use (&$sent): bool { ++$sent; return true; }));
            $pdo->exec("UPDATE services SET suspension_reason='fixture hold' WHERE id=10");
            $worker->handle($job);
            test_assert_same(0,$sent);
            test_assert_same(['state'=>'held','attempts'=>0],$pdo->query('SELECT state,attempts FROM form_delivery_intents WHERE submission_id=1')->fetch());
            test_assert_same(true,$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']));
            test_assert_same(false,$app->forms()->workspace(1,10,submissionId:1)['message']['email_can_retry']);
            test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,1,1),DomainException::class);
            $app->forms()->submit(20,$fixture->contactPageId,$request);
            test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            test_assert_same('held',$pdo->query('SELECT state FROM form_delivery_intents WHERE submission_id=2')->fetchColumn());
            $pdo->exec('UPDATE services SET suspension_reason=NULL WHERE id=10');
            test_assert_same(null,$app->queue()->claimNext('no-automatic-replay'));
            test_assert_same(true,$app->forms()->workspace(1,10,submissionId:1)['message']['email_can_retry']);
            $app->formDelivery()->retryForCustomer(1,10,1,1);
            $resumed = $app->queue()->claimNext('deliberate-synthetic-retry');
            test_assert_true(is_array($resumed));
            $worker->handle($resumed);
            $worker->handle($resumed);
            test_assert_same(1,$sent);
            test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents WHERE submission_id=1')->fetchColumn());
            test_assert_same('held',$pdo->query('SELECT state FROM form_delivery_intents WHERE submission_id=2')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },

    'A missing platform sender holds alerts without losing the inquiry or offering a doomed retry' => static function (): void {
        [$fixture, $app, $pdo, $request] = forms_delivery_fixture(true, false);
        try {
            $delivery = $app->formDelivery();
            $result = $delivery->saveSettings(1, 10, 'recipient@example.test', true, 0);
            test_assert_same(false, $result['sending_active']);
            test_assert_same(false, $delivery->settingsForCustomer(1, 10)['platform_enabled']);
            $app->forms()->submit(20, $fixture->contactPageId, $request);
            $message = $app->forms()->workspace(1, 10, submissionId: 1)['message'];
            test_assert_same(false, $message['email_can_retry']);
            test_assert_same(false, array_key_exists('email_retry_block', $message));
            test_assert_same(false, array_key_exists('email_saved_recipient', $message));
            $intent = $pdo->query('SELECT * FROM form_delivery_intents WHERE submission_id=1')->fetch(PDO::FETCH_ASSOC);
            test_assert_same('sending_paused', $delivery->retryBlockReason($intent, $delivery->settingsForCustomer(1, 10)));
            test_assert_throws(static fn() => $delivery->retryForCustomer(1, 10, 1, 1), DomainException::class);
            test_assert_same('held', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        } finally {
            $fixture->cleanup();
        }
    },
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
            $transport=\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function($to,$subject,$body,$headers)use(&$calls){$calls[]=[$to,$subject,$headers];return true;});
            $worker=new FormsDeliveryService($app,$transport);$worker->handle($job);$worker->handle($job);
            test_assert_same([['recipient@example.test','New website contact message',"MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: sender@example.test"]],$calls);
            test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_true(str_contains(FormsDeliveryService::statusLabel('accepted'),'not confirmed'));
            test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,1,1),DomainException::class);
        }finally{$fixture->cleanup();}
    },
    'A detached receipt still delivers once to its saved recipient' => static function (): void {
        [$fixture, $app, $pdo, $request] = forms_delivery_fixture();
        try {
            $job = forms_delivery_queued($app, $fixture, $request);
            $pdo->exec('UPDATE website_form_submissions SET page_id = NULL');
            $pdo->prepare('DELETE FROM website_pages WHERE id = :page')->execute(['page' => $fixture->contactPageId]);
            $receipt = $pdo->query('SELECT page_id, source_page_id, source_page_title FROM website_form_submissions')->fetch(PDO::FETCH_ASSOC);
            test_assert_same(null, $receipt['page_id']);
            test_assert_same($fixture->contactPageId, (int) $receipt['source_page_id']);
            test_assert_same('Contact', $receipt['source_page_title']);
            $messages = [];
            $transport = \Tests\Support\SyntheticMail::forms(['transport' => 'mail', 'from_address' => 'sender@example.test'],
                static function (string $to, string $subject, string $body) use (&$messages): bool {
                    $messages[] = [$to, $body];
                    return true;
                });
            $worker = new FormsDeliveryService($app, $transport);
            $worker->handle($job);
            $worker->handle($job);
            test_assert_same(1, count($messages));
            test_assert_same('recipient@example.test', $messages[0][0]);
            test_assert_true(str_contains($messages[0][1], 'Synthetic message'));
            test_assert_same('accepted', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
        } finally {
            unset($pdo, $app, $worker);
            $fixture->cleanup();
        }
    },
    'Foreign, unverified and inconsistent receipt bindings cannot queue a retry or send' => static function (): void {
        foreach ([
            'page_id = 101',
            'page_id = NULL, source_page_id = NULL',
            'page_id = NULL, source_page_title = NULL',
            'source_page_id = 101',
        ] as $brokenBinding) {
            [$fixture, $app, $pdo, $request] = forms_delivery_fixture();
            try {
                $job = forms_delivery_queued($app, $fixture, $request);
                $pdo->exec("INSERT INTO services (id, customer_id, plan_id, name, service_type, status)
                        VALUES (11, 2, 1, 'Foreign site', 'website_hosting', 'active');
                    INSERT INTO websites (id, service_id, name) VALUES (21, 11, 'Foreign site');
                    INSERT INTO website_pages (id, website_id, title, slug)
                        VALUES (101, 21, 'Foreign form', '/contact')");
                $pdo->exec('UPDATE website_form_submissions SET ' . $brokenBinding);
                $pdo->exec("UPDATE form_delivery_intents SET state = 'held'");
                test_assert_throws(static fn () => $app->formDelivery()->retryForCustomer(1, 10, 1, 1), DomainException::class);
                test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
                test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'form.email_retry_requested'")->fetchColumn());
                $pdo->exec("UPDATE form_delivery_intents SET state = 'queued'");
                $sends = 0;
                $transport = \Tests\Support\SyntheticMail::forms(['transport' => 'mail', 'from_address' => 'sender@example.test'],
                    static function () use (&$sends): bool {
                        ++$sends;
                        return true;
                    });
                (new FormsDeliveryService($app, $transport))->handle($job);
                test_assert_same(0, $sends);
                test_assert_same('cancelled', $pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
                test_assert_same('recipient@example.test', $pdo->query('SELECT recipient FROM form_delivery_intents')->fetchColumn());
            } finally {
                unset($pdo, $app);
                $fixture->cleanup();
            }
        }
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
    'Forms recipient edits, disabling and ownership changes prevent sends even after detachment' => static function():void {
        foreach(['edit','disable','owner'] as $change){[$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);
            $pdo->exec('UPDATE website_form_submissions SET page_id = NULL');
            if($change==='owner'){$pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');}else{$app->formDelivery()->saveSettings(1,10,'new@example.test',$change==='edit',1);}
            $calls=0;$worker=new FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));$worker->handle($job);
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
            $worker=new FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));$worker->handle($job);
            test_assert_same(0,$calls);test_assert_same('unknown',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Forms ambiguous handoff and duplicate in-flight claim become unknown with no safe retry' => static function():void {
        foreach(['throw','false','duplicate'] as $mode){[$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$calls=0;$worker=null;
            $transport=\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls,&$worker,$job,$mode){$calls++;if($mode==='duplicate'){$worker->handle($job);return true;}if($mode==='throw'){throw new RuntimeException('PRIVATE-TRANSPORT-ERROR');}return false;});
            $worker=new FormsDeliveryService($app,$transport);$worker->handle($job);$worker->handle($job);
            test_assert_same(1,$calls);test_assert_same('unknown',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());
            test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,1,1),DomainException::class);
        }finally{$fixture->cleanup();}}
    },
    'Forms known preflight failure supports scoped capped retry and never sends with invalid headers' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$calls=0;
            $worker=new FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>"sender@example.test\r\nBcc: hidden@example.test"],static function()use(&$calls){$calls++;return true;}));
            for($i=1;$i<=3;$i++){$worker->handle($job);$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']);test_assert_same('failed_preflight',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());if($i<3){$app->formDelivery()->retryForCustomer(1,10,1,1);$job=$app->queue()->claimNext('retry-worker');}}
            test_assert_same(0,$calls);test_assert_same(3,(int)$pdo->query('SELECT attempts FROM form_delivery_intents')->fetchColumn());
            test_assert_throws(static fn()=>$app->formDelivery()->retryForCustomer(1,10,1,1),DomainException::class);
        }finally{$fixture->cleanup();}
    },
    'Safe manual retry of a detached receipt succeeds after sender preflight repair without changing recipient snapshot' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {
            $job=forms_delivery_queued($app,$fixture,$request);$bad=new FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'bad'],static function(){throw new RuntimeException('Unexpected sender invocation');}));$bad->handle($job);$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']);
            $pdo->exec('UPDATE website_form_submissions SET page_id = NULL');
            $pdo->prepare('DELETE FROM website_pages WHERE id = :page')->execute(['page' => $fixture->contactPageId]);
            $app->formDelivery()->retryForCustomer(1,10,1,1);$next=$app->queue()->claimNext('safe-retry-worker');$calls=0;
            $good=new FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use(&$calls){$calls++;return true;}));$good->handle($next);
            test_assert_same(1,$calls);test_assert_same('accepted',$pdo->query('SELECT state FROM form_delivery_intents')->fetchColumn());test_assert_same('recipient@example.test',$pdo->query('SELECT recipient FROM form_delivery_intents')->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'form.email_retry_requested'")->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Disabling settings cannot recall an already claimed handoff and never creates a second send' => static function():void {
        [$fixture,$app,$pdo,$request]=forms_delivery_fixture();try {$job=forms_delivery_queued($app,$fixture,$request);$calls=0;
            $worker=new FormsDeliveryService($app,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'sender@example.test'],static function()use($app,&$calls){$calls++;$app->formDelivery()->saveSettings(1,10,'recipient@example.test',false,1);return true;}));$worker->handle($job);$worker->handle($job);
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
