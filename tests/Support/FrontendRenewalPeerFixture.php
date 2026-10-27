<?php
declare(strict_types=1);
require_once __DIR__.'/FrontendActivationFixture.php';
require_once dirname(__DIR__,2).'/native/frontend-renewal-peer.php';

function coexist_fixture_io(string $role): NativeFactoryFixtureIO
{
    $io=new NativeFactoryFixtureIO();$io->accounts=['sitecritter-native-db'=>['uid'=>1002,'gid'=>1002],'sitecritter-admission'=>['uid'=>1003,'gid'=>1003],
        'sitecritter-frontend-read'=>['uid'=>1004,'gid'=>1004],'sitecritter-worker'=>['uid'=>1001,'gid'=>1001],'www-data'=>['uid'=>33,'gid'=>33]];
    $config=json_decode($io->data['/etc/sitecritter/native.json'],true,16,JSON_THROW_ON_ERROR);$config+=['worker_uid'=>1001,'frontend_uid'=>1004,'frontend_read_version'=>1];
    $io->data['/etc/sitecritter/native.json']=SiteCritter\Native\FrontendSourceBridge::canonical($config);
    foreach (['db'=>'sitecritter_native','admission'=>'sitecritter_admission','frontend'=>'sitecritter_frontend'] as $name=>$user) {
        $io->data['/etc/sitecritter/native-'.$name.'-db.json']=SiteCritter\Native\FrontendSourceBridge::canonical(['database'=>'synthetic_fixture','user'=>$user,'password'=>'synthetic-unusable-'.$name]);
    }
    $accepted=json_decode($io->data['/etc/sitecritter/native.accepted.json'],true,16,JSON_THROW_ON_ERROR);$accepted['config_sha256']=hash('sha256',$io->data['/etc/sitecritter/native.json']);
    foreach (['db','admission','frontend'] as $name) { $accepted['db_configs'][$name]=hash('sha256',$io->data['/etc/sitecritter/native-'.$name.'-db.json']); }
    $io->data['/etc/sitecritter/native.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical($accepted);
    if ($role==='frontend') { $io->process=['uid'=>1004,'gid'=>1004,'groups'=>[1004,2002]]; }
    return $io;
}
function coexist_fixture_context(ActivationFixturePDO $pdo,string $role,?NativeFactoryFixtureIO $io=null): array
{
    $io??=coexist_fixture_io($role);$user=$role==='frontend'?'sitecritter_frontend':'sitecritter_native';$pdo->grants=[];
    $tables=['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance'];
    if ($role==='frontend') { $tables=[...$tables,'hosting_frontend_activations','hosting_frontend_activation_notices']; }
    foreach ($tables as $table) {
        $privilege=$role==='frontend'?'SELECT':($table==='hosting_admission_acceptance'?'SELECT, INSERT, UPDATE':($table==='hosting_admission_fences'?'SELECT, UPDATE':'SELECT'));
        $pdo->grants[]='GRANT '.$privilege.' ON `synthetic_fixture`.`'.$table.'` TO `'.$user.'`@`localhost`';
    }
    $context=(new SiteCritter\Native\NativePrimaryFactory($io,new NativeFactoryFixtureConnector($pdo)))->open();return [$context,$io];
}

/** Fixture pipes + owned socketpair peer: no production connector or socket. */
final class FrontendPeerFixture implements SiteCritter\Native\FrontendRenewalPeer
{
    private mixed $child=null;
    private array $pipes=[];
    public array $requests=[];
    public bool $wrongReply=false;
    public function __construct(private readonly SiteCritter\Native\NativeFrontendSourceFactory $source,private readonly SiteCritter\Native\NativePrimaryContext $context,private readonly PDO $writer) {}
    public function assertAvailable(): void {}
    public function exchange(array $request): array
    {
        if ($this->child===null) {
            $projection=['version'=>1,'operation'=>'renewal','activation_id'=>$request['activation_id'],'job_id'=>$request['job_id'],'attempt_id'=>$request['attempt_id'],'sequence'=>$request['sequence']];
            $state=(new SiteCritter\Native\FrontendActivationLedger($this->writer))->renewalState($projection);
            $this->child=proc_open(['python3',dirname(__DIR__).'/Fixtures/FrontendRenewalPeerFixture.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$this->pipes);
            if (!is_resource($this->child)) { throw new RuntimeException('synthetic_peer_child'); }
            stream_set_timeout($this->pipes[1],10);stream_set_blocking($this->pipes[2],false);
            $this->write(['state'=>$state,'source'=>$this->context->sourceSha256]);
        }
        $this->requests[]=$request;$this->write(['request'=>$request]);
        for ($n=0;$n<30;$n++) {
            $line=fgets($this->pipes[1],65537);if (!is_string($line)||stream_get_meta_data($this->pipes[1])['timed_out']) { throw new RuntimeException('synthetic_peer_protocol: '.stream_get_contents($this->pipes[2])); }
            $message=json_decode($line,true,32,JSON_THROW_ON_ERROR);
            if (isset($message['reply'])) { $reply=$message['reply'];if ($this->wrongReply) { $reply['sequence']++; }return $reply; }
            try { $result=$this->source->dispatch($message['read']);$this->write(['result'=>$result]); }
            catch (Throwable) { $this->write(['unavailable'=>true]); }
        }
        throw new RuntimeException('synthetic_peer_limit');
    }
    private function write(array $value): void { fwrite($this->pipes[0],json_encode($value,JSON_THROW_ON_ERROR)."\n");fflush($this->pipes[0]); }
    public function close(): void
    {
        if (!is_resource($this->child)) { return; }fclose($this->pipes[0]);$deadline=microtime(true)+2;
        do { $status=proc_get_status($this->child);if (!$status['running']) { break; }usleep(1000); } while (microtime(true)<$deadline);
        if ($status['running']) { proc_terminate($this->child,9); }
        fclose($this->pipes[1]);fclose($this->pipes[2]);proc_close($this->child);$this->child=null;
    }
    public function __destruct() { $this->close(); }
}
