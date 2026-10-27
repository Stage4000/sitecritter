<?php
declare(strict_types=1);
require_once __DIR__.'/FrontendActivationFixture.php';

/** Synthetic metadata only: never creates users or applies SQL grants. */
function renewal_read_factory(ActivationFixturePDO $pdo): array
{
    [$old,$io]=native_factory_fixture_context($pdo);
    $config=json_decode($io->data['/etc/sitecritter/native.json'],true,16,JSON_THROW_ON_ERROR);$config['grant_policy']='activation-read-v1';
    $io->data['/etc/sitecritter/native.json']=SiteCritter\Native\FrontendSourceBridge::canonical($config);
    $accepted=json_decode($io->data['/etc/sitecritter/native.accepted.json'],true,16,JSON_THROW_ON_ERROR);$accepted['config_sha256']=hash('sha256',$io->data['/etc/sitecritter/native.json']);
    $io->data['/etc/sitecritter/native.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical($accepted);
    $pdo->grants=array_map(static fn(string $grant): string=>preg_replace('/GRANT [A-Z, ]+ ON /','GRANT SELECT ON ',$grant)??$grant,$pdo->grants);
    foreach (['hosting_frontend_activations','hosting_frontend_activation_notices'] as $table) { $pdo->grants[]='GRANT SELECT ON `synthetic_fixture`.`'.$table.'` TO `sitecritter_native`@`localhost`'; }
    $context=(new SiteCritter\Native\NativePrimaryFactory($io,new NativeFactoryFixtureConnector($pdo)))->open();
    return [new SiteCritter\Native\NativeFrontendSourceFactory($context,$io),$context,$io];
}
function renewal_root_child(SiteCritter\Native\NativeFrontendSourceFactory $factory,array $request,array $state,string $source): array
{
    $child=proc_open(['python3',dirname(__DIR__).'/Fixtures/FrontendRenewalRootFixture.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($child)) { throw new RuntimeException('synthetic_child'); }
    stream_set_timeout($pipes[1],10);stream_set_blocking($pipes[2],false);
    try {
        fwrite($pipes[0],json_encode(['request'=>$request,'state'=>$state,'source'=>$source],JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
        for ($n=0;$n<20;$n++) {
            $line=fgets($pipes[1],65537);if (!is_string($line)||stream_get_meta_data($pipes[1])['timed_out']) { throw new RuntimeException('synthetic_root_protocol: '.stream_get_contents($pipes[2])); }
            $message=json_decode($line,true,32,JSON_THROW_ON_ERROR);
            if (isset($message['done'])) { return $message['done']; }
            $reply=$factory->dispatch($message['request']);fwrite($pipes[0],json_encode(['result'=>$reply],JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
        }
        throw new RuntimeException('synthetic_root_limit');
    } finally {
        fclose($pipes[0]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);
        if (proc_get_status($child)['running']) { proc_terminate($child,9); }proc_close($child);
    }
}
