<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendRenewalPeerFixture.php';

function coexist_connected_fixture(): array
{
    $path=tempnam(sys_get_temp_dir(),'sitecritter-coexist-');if ($path===false) { throw new RuntimeException('synthetic_temp'); }chmod($path,0600);
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STATEMENT_CLASS=>[FrontendInventoryFixtureStatement::class]];
    $writer=new ActivationFixturePDO('sqlite:'.$path,null,null,$options);[$app,$writer,$observer,$job,$initial]=frontend_activation_fixture($writer);
    $reader=new ActivationFixturePDO('sqlite:'.$path,null,null,$options);frontend_primary_functions($reader);$reader->sqliteCreateFunction('NOW',static fn()=>date('Y-m-d H:i:s'));
    [$writerContext,$writerIO]=coexist_fixture_context($writer,'db');[$readContext,$readIO]=coexist_fixture_context($reader,'frontend');
    $approval=json_decode($readIO->data['/etc/sitecritter/frontend-source.accepted.json'],true,16,JSON_THROW_ON_ERROR);
    $observer->inputOverrides=['source_sha256'=>$readContext->sourceSha256,'profile_sha256'=>$approval['profile_sha256'],'bundle_sha256'=>hash('sha256',SiteCritter\Native\FrontendSourceBridge::canonical($approval['files']))];
    $initial->run($job);$source=new SiteCritter\Native\NativeFrontendSourceFactory($readContext,$readIO);$peer=new FrontendPeerFixture($source,$readContext,$writer);
    $adapter=new SiteCritter\Native\PeerFrontendActivationObserver($writer,$observer,$peer);$activation=new SiteCritter\Native\FrontendActivation($app,$adapter);
    return [$app,$writer,$reader,$observer,$job,$activation,$peer,$path,$writerContext,$readContext,$readIO];
}

return [
    'Coexisting writer and reader keep independent fixed identities credentials groups and grant policies' => static function(): void {
        [$app,$pdo]=frontend_activation_fixture();[$writer,$wio]=coexist_fixture_context($pdo,'db');test_assert_same('legacy-v1',$writer->grantPolicy());$writer->assertCurrent();
        test_assert_same(0,count(array_filter($pdo->grants,static fn(string $grant): bool=>str_contains($grant,'hosting_frontend_activations'))));
        [$reader,$rio]=coexist_fixture_context($pdo,'frontend');test_assert_same('activation-read-v1',$reader->grantPolicy());test_assert_same('frontend',$reader->role);
        test_assert_true($reader->sourceSha256!==$writer->sourceSha256);test_assert_same([1004,2002],$rio->process['groups']);
        test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate($pdo->grants,[],'synthetic_fixture','sitecritter_frontend','frontend','legacy-v1'),RuntimeException::class);
    },
    'Real PHP reservation through distinct reader root socketpair floor and SQL clear validates current without duplicate notice' => static function(): void {
        [$app,$writer,$reader,$observer,$job,$activation,$peer,$path,$writerContext,$readContext]=coexist_connected_fixture();
        try {
            test_assert_same(1,$activation->renew(1));test_assert_same('clear',$writer->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());
            test_assert_same('accepted',$activation->deliveryStatus(1));test_assert_same(1,(int)$reader->query('SELECT lease_sequence FROM hosting_frontend_activations')->fetchColumn());
            test_assert_same(1,(int)$writer->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());test_assert_same([],$app->messages->notifications);
            $operations=array_column($peer->requests,'operation');test_assert_same('frontend-renewal-write',$operations[0]);test_assert_true(in_array('frontend-renewal-pending',$operations,true));test_assert_true(in_array('frontend-renewal-current',$operations,true));
            $writerContext->assertCurrent();$readContext->assertCurrent();
        } finally { $peer->close();unlink($path); }
    },
    'Wrong root reply after durable write retains pending SQL and cannot automatically replay the sequence' => static function(): void {
        [$app,$writer,$reader,$observer,$job,$activation,$peer,$path]=coexist_connected_fixture();
        try {
            $peer->wrongReply=true;test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class,'activation_renewal_peer_binding');
            test_assert_same('pending',$writer->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());test_assert_same('held',$activation->deliveryStatus(1));
            $count=count($peer->requests);test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_same($count,count($peer->requests));
            test_assert_same([],$app->messages->notifications);
        } finally { $peer->close();unlink($path); }
    },
    'Partial coexistence aliases frontend excess groups and source substitution fail closed' => static function(): void {
        foreach (['partial','boolean','alias','group','source','principal','writer-policy'] as $case) {
            [$app,$pdo]=frontend_activation_fixture();$io=coexist_fixture_io('frontend');
            if ($case==='group') { $io->process['groups'][]=2001; }
            elseif ($case==='alias') { $io->accounts['sitecritter-frontend-read']['gid']=1002; }
            elseif ($case==='source') { $io->data['/etc/sitecritter/native-frontend-db.json'].=' '; }
            else {
                $config=json_decode($io->data['/etc/sitecritter/native.json'],true,16,JSON_THROW_ON_ERROR);
                if ($case==='partial') { unset($config['frontend_uid']); }elseif ($case==='boolean') { $config['frontend_read_version']=true; }elseif ($case==='writer-policy') { $config['grant_policy']='activation-read-v1'; }
                if ($case==='principal') { $db=json_decode($io->data['/etc/sitecritter/native-frontend-db.json'],true,16,JSON_THROW_ON_ERROR);$db['user']='sitecritter_native';$io->data['/etc/sitecritter/native-frontend-db.json']=SiteCritter\Native\FrontendSourceBridge::canonical($db); }
                $io->data['/etc/sitecritter/native.json']=SiteCritter\Native\FrontendSourceBridge::canonical($config);
                $accepted=json_decode($io->data['/etc/sitecritter/native.accepted.json'],true,16,JSON_THROW_ON_ERROR);$accepted['config_sha256']=hash('sha256',$io->data['/etc/sitecritter/native.json']);
                if ($case==='principal') { $accepted['db_configs']['frontend']=hash('sha256',$io->data['/etc/sitecritter/native-frontend-db.json']); }
                $io->data['/etc/sitecritter/native.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical($accepted);
            }
            test_assert_throws(static fn()=>coexist_fixture_context($pdo,'frontend',$io),RuntimeException::class);
        }
    },
    'Default protected renewal client remains unavailable before reservation or root publication' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
        $adapter=new SiteCritter\Native\PeerFrontendActivationObserver($pdo,$observer);
        test_assert_throws(static fn()=>(new SiteCritter\Native\FrontendActivation($app,$adapter))->renew(1),RuntimeException::class,'frontend_renewal_peer_unavailable');
        test_assert_same(0,(int)$pdo->query('SELECT lease_sequence FROM hosting_frontend_activations')->fetchColumn());
    },
];
