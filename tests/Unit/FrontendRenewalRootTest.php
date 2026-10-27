<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendRenewalRootFixture.php';

return [
    'Legacy grant contract stays eight tables while activation profile is exactly readonly ten tables' => static function(): void {
        [$app,$pdo]=frontend_activation_fixture();[$factory,$context,$io]=renewal_read_factory($pdo);
        test_assert_same('activation-read-v1',$context->grantPolicy());$context->assertCurrent();
        test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate($pdo->grants,[],'synthetic_fixture','sitecritter_native','db'),RuntimeException::class);
        foreach (['INSERT','UPDATE','DELETE','ALL PRIVILEGES'] as $privilege) {
            $grants=$pdo->grants;$grants[]='GRANT '.$privilege.' ON `synthetic_fixture`.`hosting_frontend_activations` TO `sitecritter_native`@`localhost`';
            test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate($grants,[],'synthetic_fixture','sitecritter_native','db','activation-read-v1'),RuntimeException::class);
        }
        test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate($pdo->grants,[],'synthetic_fixture','sitecritter_native','admission','activation-read-v1'),RuntimeException::class);
        $grants=$pdo->grants;array_pop($grants);test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate($grants,[],'synthetic_fixture','sitecritter_native','db','activation-read-v1'),RuntimeException::class);
    },
    'Pinned readonly factory pending lease traverses actual PHP SQL Python channel and durable root floor' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();[$factory,$context,$io]=renewal_read_factory($pdo);
        $approval=json_decode($io->data['/etc/sitecritter/frontend-source.accepted.json'],true,16,JSON_THROW_ON_ERROR);
        $observer->inputOverrides=['source_sha256'=>$context->sourceSha256,'profile_sha256'=>$approval['profile_sha256'],'bundle_sha256'=>hash('sha256',SiteCritter\Native\FrontendSourceBridge::canonical($approval['files']))];$activation->run($job);$called=false;
        $observer->hook=static function(string $stage) use($factory,$context,$job,&$called): void {
            if ($stage!=='renewal-publish') { return; }$called=true;
            $request=['version'=>1,'operation'=>'renewal','activation_id'=>1,'job_id'=>(int)$job['id'],'attempt_id'=>(int)$job['attempt_id'],'sequence'=>1];$reply=$factory->dispatch($request);
            $fields=$request;unset($fields['version'],$fields['operation']);$done=renewal_root_child($factory,$fields,$reply['result'],$context->sourceSha256);
            test_assert_same(['sequence'=>1,'durable'=>true,'host_acceptance'=>false],$done);
        };
        test_assert_same(1,$activation->renew(1));test_assert_same(true,$called);test_assert_same('accepted',$activation->deliveryStatus(1));
        $read=['version'=>1,'operation'=>'renewal-check','activation_id'=>1,'job_id'=>(int)$job['id'],'attempt_id'=>(int)$job['attempt_id'],'sequence'=>1];
        test_assert_same(1,$factory->dispatch($read)['result']['lease']['sequence']);$read['operation']='renewal';test_assert_throws(static fn()=>$factory->dispatch($read),RuntimeException::class);
    },
    'Renewal primary projection refuses clear state wrong pair sequence extra fields and revocation' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$ledger=new SiteCritter\Native\FrontendActivationLedger($pdo);
        $request=['version'=>1,'operation'=>'renewal','activation_id'=>1,'job_id'=>(int)$job['id'],'attempt_id'=>(int)$job['attempt_id'],'sequence'=>1];
        test_assert_throws(static fn()=>$ledger->renewalState($request),RuntimeException::class);
        $observer->hook=static function(string $stage) use($ledger,$request,$pdo): void {
            if ($stage!=='renewal-publish') { return; }
            foreach (['job_id','attempt_id','sequence'] as $key) { $bad=$request;$bad[$key]++;test_assert_throws(static fn()=>$ledger->renewalState($bad),RuntimeException::class); }
            test_assert_throws(static fn()=>$ledger->renewalState($request+['accepted'=>true]),RuntimeException::class);
            $pdo->exec("UPDATE services SET status='suspending'");test_assert_throws(static fn()=>$ledger->renewalState($request),RuntimeException::class);
        };
        test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);
    },
    'Live readonly profile cannot retain legacy writes or survive source role and policy drift' => static function(): void {
        foreach (['write','role','policy'] as $case) {
            [$app,$pdo]=frontend_activation_fixture();[$factory,$context,$io]=renewal_read_factory($pdo);
            if ($case==='write') { $pdo->grants[]='GRANT UPDATE ON `synthetic_fixture`.`hosting_admission_fences` TO `sitecritter_native`@`localhost`'; }
            elseif ($case==='role') { $io->process['uid']=1003; }
            else { $config=json_decode($io->data['/etc/sitecritter/native.json'],true,16,JSON_THROW_ON_ERROR);$config['grant_policy']='legacy-v1';$io->data['/etc/sitecritter/native.json']=SiteCritter\Native\FrontendSourceBridge::canonical($config); }
            test_assert_throws(static fn()=>$context->assertCurrent(),RuntimeException::class);
        }
    },
];
