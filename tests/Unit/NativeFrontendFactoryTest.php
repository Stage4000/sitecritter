<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/NativePrimaryFactoryFixture.php';

function frontend_source_factory_fixture(): array
{
    $pdo=frontend_primary_fixture(native_factory_fixture_pdo());[$context,$io,$connector]=native_factory_fixture_context($pdo);
    return [new SiteCritter\Native\NativeFrontendSourceFactory($context,$io),$context,$io,$pdo,$connector];
}
function frontend_factory_request(string $operation='inventory'): array { return ['version'=>1,'operation'=>$operation,'mode'=>'start','job_id'=>10,'attempt_id'=>20]; }

return [
    'Pinned readiness implementation is constructed lazily without invoking host transport' => static function(): void {
        $pdo=native_factory_fixture_pdo();
        test_assert_true(SiteCritter\Native\native_root_readiness($pdo) instanceof SiteCritter\Native\RootReadiness);
    },
    'Verified primary factory composes exact same-PDO inventory and denied renderer without application bootstrap' => static function(): void {
        [$factory,$context,$io,$pdo,$connector]=frontend_source_factory_fixture();$read=$factory->dispatch(frontend_factory_request());test_assert_same(1,$connector->calls);test_assert_same($pdo,$context->pdo);
        test_assert_same(hash('sha256',$io->data['/etc/sitecritter/native-db-db.json']),$read['source_sha256']);
        $request=frontend_factory_request('render')+['expected_authority'=>$read['result']['authority'],'inventory_sha256'=>hash('sha256',SiteCritter\Native\FrontendSourceBridge::canonical($read['result']['inventory'])),
            'profile_sha256'=>$read['profile_sha256'],'bundle_sha256'=>$read['bundle_sha256'],'generation'=>1,'retained_routes'=>[]];
        $result=$factory->dispatch($request,SiteCritter\Native\FrontendSourceBridge::canonical($request));test_assert_same(false,$result['result']['candidate']['activation_allowed']);
        foreach ($result['result']['candidate']['fragments'] as $text) { test_assert_true(str_contains($text,'Require all denied')); }
    },
    'Primary context config identity required groups and DB byte substitution refuse' => static function(): void {
        foreach (['config','accepted','db','uid','gid','extra-group','missing-group'] as $case) {
            [$factory,$context,$io]=frontend_source_factory_fixture();
            if ($case==='config') { $io->data['/etc/sitecritter/native.json'].=' '; }
            if ($case==='accepted') { $io->data['/etc/sitecritter/native.accepted.json'].=' '; }
            if ($case==='db') { $io->data['/etc/sitecritter/native-db-db.json'].=' '; }
            if ($case==='uid') { $io->process['uid']=1004; }
            if ($case==='gid') { $io->process['gid']=1004; }
            if ($case==='extra-group') { $io->process['groups'][]=1004; }
            if ($case==='missing-group') { $io->process['groups']=[1002]; }
            test_assert_throws(static fn()=>$factory->dispatch(frontend_factory_request()),RuntimeException::class);
        }
    },
    'Live grant widening active roles ambient and mid-query snapshots refuse the primary factory' => static function(): void {
        foreach (['grants','role','snapshot','mid-snapshot'] as $case) {
            [$factory,$context,$io,$pdo]=frontend_source_factory_fixture();
            if ($case==='grants') { $pdo->grants[]='GRANT ALL PRIVILEGES ON *.* TO `sitecritter_native`@`localhost`'; }
            if ($case==='role') { $pdo->activeRole='unaccepted_role'; }
            if ($case==='snapshot') { $pdo->beginTransaction(); }
            if ($case==='mid-snapshot') { $pdo->afterMetadata=static function() use($pdo): void { if (!$pdo->inTransaction()) { $pdo->beginTransaction(); } }; }
            try { test_assert_throws(static fn()=>$factory->dispatch(frontend_factory_request()),RuntimeException::class); }
            finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
        }
    },
    'Admission primary cannot borrow frontend DB-role source authority' => static function(): void {
        $pdo=frontend_primary_fixture(native_factory_fixture_pdo());[$context,$io]=native_factory_fixture_context($pdo,new NativeFactoryFixtureIO('admission','admission'));
        test_assert_throws(static fn()=>(new SiteCritter\Native\NativeFrontendSourceFactory($context,$io))->dispatch(frontend_factory_request()),RuntimeException::class,'frontend_primary_role');
    },
    'Partial source approval malformed revisions profile and bundle drift refuse' => static function(): void {
        foreach (['missing','purpose','revision','profile','bundle','encoding'] as $case) {
            [$factory,$context,$io]=frontend_source_factory_fixture();$path='/etc/sitecritter/frontend-source.accepted.json';$approval=json_decode($io->data[$path],true,16,JSON_THROW_ON_ERROR);
            if ($case==='missing') { unset($approval['files']['RuntimeTarget.php']); }
            if ($case==='purpose') { $approval['purpose']='observed-serving'; }
            if ($case==='revision') { $approval['revision']=true; }
            if ($case==='profile') { $io->data['/etc/sitecritter/frontend-source-profile.json'].=' '; }
            if ($case==='bundle') { $io->data[SiteCritter\Native\NativeFrontendSourceFactory::BUNDLE.'/ApacheSiteConfig.php'].=' '; }
            $io->data[$path]=SiteCritter\Native\FrontendSourceBridge::canonical($approval).($case==='encoding'?"\n":'');
            test_assert_throws(static fn()=>$factory->dispatch(frontend_factory_request()),RuntimeException::class);
        }
    },
    'Frontend and native current-FPM sources cannot disagree or load a foreign declared class' => static function(): void {
        [$factory,$context,$io]=frontend_source_factory_fixture();$path=SiteCritter\Native\NativeFrontendSourceFactory::BUNDLE.'/current-fpm.php';$io->data[$path].="\n";
        $approval=json_decode($io->data['/etc/sitecritter/frontend-source.accepted.json'],true,16,JSON_THROW_ON_ERROR);$approval['files']['current-fpm.php']=hash('sha256',$io->data[$path]);$io->data['/etc/sitecritter/frontend-source.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical($approval);
        test_assert_throws(static fn()=>$factory->dispatch(frontend_factory_request()),RuntimeException::class,'frontend_source_bundle');
        [$factory,$context,$io]=frontend_source_factory_fixture();test_assert_true(class_exists(App\Hosting\ApacheSiteConfig::class));$io->paths[SiteCritter\Native\NativeFrontendSourceFactory::BUNDLE.'/ApacheSiteConfig.php']='/workspace/synthetic-foreign-code.php';
        test_assert_throws(static fn()=>$factory->dispatch(frontend_factory_request()),RuntimeException::class,'frontend_source_loaded');
    },
    'Duplicate and noncanonical request framing is rejected before inventory and source drift rejects result' => static function(): void {
        [$factory,$context,$io,$pdo]=frontend_source_factory_fixture();$raw='{"version":1,"operation":"current","operation":"inventory","mode":"start","job_id":10,"attempt_id":20}';
        test_assert_throws(static fn()=>$factory->dispatch(json_decode($raw,true,16,JSON_THROW_ON_ERROR),$raw),RuntimeException::class,'frontend_source_request_encoding');
        $pdo->afterInventory=static function() use($io): void { $io->data['/etc/sitecritter/frontend-source-profile.json'].=' '; };
        test_assert_throws(static fn()=>$factory->dispatch(frontend_factory_request()),RuntimeException::class,'frontend_source_changed');
    },
    'Disabled local SQL frontend entry refuses before any primary or host access' => static function(): void {
        foreach ([[],['frontend-source','current']] as $arguments) {
            $process=proc_open([PHP_BINARY,'-n',dirname(__DIR__,2).'/native/sql-bridge.php',...$arguments],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            test_assert_true(is_resource($process));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(78,proc_close($process));test_assert_same('',$out);
        }
    },
];
