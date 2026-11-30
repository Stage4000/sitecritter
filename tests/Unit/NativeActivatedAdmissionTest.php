<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/Support/FrontendActivationFixture.php';

/** Synthetic SQLite primary and metadata, with the actual native authority. */
function native_activated_admission_fixture(): array
{
    [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
    $activation->run($job);
    $io=new NativeFactoryFixtureIO('activated-admission','admission');
    $config=json_decode($io->data['/etc/sitecritter/native.json'],true,16,JSON_THROW_ON_ERROR);
    $config['admission_policy']='activation-v2';
    $io->data['/etc/sitecritter/native.json']=SiteCritter\Native\FrontendSourceBridge::canonical($config);
    $accepted=json_decode($io->data['/etc/sitecritter/native.accepted.json'],true,16,JSON_THROW_ON_ERROR);
    $accepted['config_sha256']=hash('sha256',$io->data['/etc/sitecritter/native.json']);
    $io->data['/etc/sitecritter/native.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical($accepted);
    $pdo->grants=[];
    foreach (['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance','hosting_frontend_activations'] as $table) {
        $pdo->grants[]="GRANT SELECT ON `synthetic_fixture`.`$table` TO `sitecritter_admission`@`localhost`";
    }
    $context=(new SiteCritter\Native\NativePrimaryFactory($io,new NativeFactoryFixtureConnector($pdo)))->open();
    $bridge=new SiteCritter\Native\NativeSqlBridge($pdo,$context->role,'panel.control.invalid',4,
        SiteCritter\Native\native_root_readiness($pdo),$context->grantPolicy());
    return [$bridge,$context,$io,$pdo];
}

return [
    'Activated native SQL admission requires the accepted ledger and returns its current projection' => static function(): void {
        [$bridge,$context,$io,$pdo]=native_activated_admission_fixture();
        $request=frontend_activation_request();$request['operation']='admit-activated';
        $before=$pdo->query('SELECT * FROM hosting_frontend_activations')->fetchAll(PDO::FETCH_ASSOC);
        $result=$bridge->dispatch($request);
        test_assert_same((new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid'))->currentActivated(frontend_activation_request()),$result);
        test_assert_same('activation-admission-v2',$context->grantPolicy());
        test_assert_same(1,$result['activation_id']);
        test_assert_same('completed',$result['activation_claim_status']);
        test_assert_same($before,$pdo->query('SELECT * FROM hosting_frontend_activations')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same(false,$pdo->inTransaction());
        test_assert_throws(static fn()=>$bridge->dispatch(frontend_activation_request()),RuntimeException::class);
    },
    'Activated native SQL admission refuses pending renewal revoked epochs and failed maintenance claims' => static function(): void {
        foreach ([
            "UPDATE hosting_frontend_activations SET renewal_state='pending'",
            "UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1",
            "UPDATE services SET status='suspended'",
            "UPDATE hosting_frontend_activations SET phase='prepared'",
            "UPDATE jobs SET status='failed' WHERE type='service.frontend_publish'",
        ] as $change) {
            [$bridge,$context,$io,$pdo]=native_activated_admission_fixture();
            $pdo->exec($change);
            $request=frontend_activation_request();$request['operation']='admit-activated';
            test_assert_throws(static fn()=>$bridge->dispatch($request),RuntimeException::class);
        }
    },
    'Activated native SQL admission rejects caller selected activation and legacy fallback fields' => static function(): void {
        [$bridge,$context,$io,$pdo]=native_activated_admission_fixture();
        foreach ([
            ['activation_id'=>1],['frontend_generation'=>9],['operation'=>'admit'],
            ['service_id'=>true],['customer_id'=>'2'],['version'=>1.0],
        ] as $change) {
            $request=array_replace(frontend_activation_request(),['operation'=>'admit-activated'],$change);
            test_assert_throws(static fn()=>$bridge->dispatch($request),RuntimeException::class);
        }
        $legacy=new SiteCritter\Native\NativeSqlBridge($pdo,'admission','panel.control.invalid',4,SiteCritter\Native\native_root_readiness($pdo));
        $request=frontend_activation_request();$request['operation']='admit-activated';
        test_assert_throws(static fn()=>$legacy->dispatch($request),RuntimeException::class);
    },
    'Activated native primary requires exact readonly grants and rechecks code and grant changes' => static function(): void {
        foreach (['missing','write','notices','code','policy'] as $case) {
            [$bridge,$context,$io,$pdo]=native_activated_admission_fixture();
            if ($case==='missing') { array_pop($pdo->grants); }
            if ($case==='write') { $pdo->grants[]='GRANT UPDATE ON `synthetic_fixture`.`hosting_frontend_activations` TO `sitecritter_admission`@`localhost`'; }
            if ($case==='notices') { $pdo->grants[]='GRANT SELECT ON `synthetic_fixture`.`hosting_frontend_activation_notices` TO `sitecritter_admission`@`localhost`'; }
            if ($case==='code') { $io->data['/usr/lib/sitecritter/native/frontend-activation.php'].=' '; }
            if ($case==='policy') { $io->data['/etc/sitecritter/native.json'].=' '; }
            test_assert_throws(static fn()=>$context->assertCurrent(),RuntimeException::class);
        }
    },
];
