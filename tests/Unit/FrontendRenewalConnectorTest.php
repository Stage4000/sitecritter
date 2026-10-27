<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendRenewalPeerFixture.php';

function connector_request(): array { return ['version'=>1,'operation'=>'frontend-renewal-write','activation_id'=>1,'job_id'=>11,'attempt_id'=>21,'sequence'=>1]; }
function connector_reply(array $request): string
{
    return json_encode([...$request,'purpose'=>'frontend-renewal-confirmation','context_sha256'=>str_repeat('a',64),'receipt_sha256'=>str_repeat('b',64),'generation'=>9],JSON_THROW_ON_ERROR)."\n";
}
final class ConnectorReplyProcess implements SiteCritter\Native\FrontendRenewalProcess
{
    public int $calls=0;
    public string $reply='';
    public ?FrontendPeerFixture $peer=null;
    public function assertAvailable(): void {}
    public function run(array $argv,string $payload): string
    {
        test_assert_same(SiteCritter\Native\LocalFrontendRenewalProcess::COMMAND,$argv);$this->calls++;
        if ($this->peer!==null) { return json_encode($this->peer->exchange(json_decode($payload,true,16,JSON_THROW_ON_ERROR)),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n"; }
        return $this->reply;
    }
}
final class ConnectorOwnedProcess extends SiteCritter\Native\LocalFrontendRenewalProcess
{
    public function __construct(private readonly string $mode) {}
    protected function open(array $argv,array &$pipes): mixed
    {
        test_assert_same(self::COMMAND,$argv);
        $code='$mode=$argv[1];if($mode==="timeout"){usleep(6000000);}if($mode==="stderr"){fwrite(STDERR,"synthetic warning");}if($mode==="oversize"){echo str_repeat("x",10000);exit;} $raw="";while(!feof(STDIN)){$part=fread(STDIN,7);if($part===false){exit(2);}$raw.=$part;}echo $raw;if($mode==="nonzero"){exit(2);}';
        return proc_open([PHP_BINARY,'-r',$code,$this->mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/bin','LANG'=>'C','LC_ALL'=>'C']);
    }
}

return [
    'Fixed native renewal adapter accepts one exact bounded identity confirmation' => static function(): void {
        $request=connector_request();$process=new ConnectorReplyProcess();$process->reply=connector_reply($request);$peer=new SiteCritter\Native\NativeFrontendRenewalPeer($process);
        test_assert_same(9,$peer->exchange($request)['generation']);test_assert_same(1,$process->calls);
        foreach (['role','path','lease','observer'] as $key) { test_assert_throws(static fn()=>$peer->exchange($request+[$key=>'untrusted']),RuntimeException::class); }
        $bad=$request;$bad['sequence']=true;test_assert_throws(static fn()=>$peer->exchange($bad),RuntimeException::class);test_assert_same(1,$process->calls);
    },
    'Malformed duplicate excess stale and boolean subprocess replies never become confirmations' => static function(): void {
        $request=connector_request();$valid=connector_reply($request);
        $badReplies=[$valid."\n",rtrim($valid),str_replace('"sequence":1','"sequence":1,"sequence":1',$valid),str_replace('"sequence":1','"sequence":true',$valid),str_replace('"generation":9','"generation":0',$valid),str_replace('"job_id":11','"job_id":12',$valid),str_repeat('x',4097),"{}\n"];
        foreach ($badReplies as $raw) { $process=new ConnectorReplyProcess();$process->reply=$raw;test_assert_throws(static fn()=>(new SiteCritter\Native\NativeFrontendRenewalPeer($process))->exchange($request),Throwable::class); }
    },
    'Owned child process handles bounded fragmented input and refuses stderr exit oversize and timeout' => static function(): void {
        $payload=str_repeat('x',4000)."\n";$argv=SiteCritter\Native\LocalFrontendRenewalProcess::COMMAND;
        test_assert_same($payload,(new ConnectorOwnedProcess('echo'))->run($argv,$payload));
        foreach (['stderr','nonzero','oversize','timeout'] as $mode) { test_assert_throws(static fn()=>(new ConnectorOwnedProcess($mode))->run($argv,$payload),RuntimeException::class); }
        test_assert_throws(static fn()=>(new ConnectorOwnedProcess('echo'))->run(['/unapproved'],"{}\n"),RuntimeException::class);
    },
    'Actual PHP activation renewal traverses concrete adapter Python connector root floor and clear revalidation' => static function(): void {
        [$app,$writer,$reader,$observer,$job,$old,$peer,$path]=coexist_connected_fixture();
        try {
            $process=new ConnectorReplyProcess();$process->peer=$peer;$adapter=new SiteCritter\Native\PeerFrontendActivationObserver($writer,$observer,new SiteCritter\Native\NativeFrontendRenewalPeer($process));$activation=new SiteCritter\Native\FrontendActivation($app,$adapter);
            test_assert_same(1,$activation->renew(1));test_assert_same('accepted',$activation->deliveryStatus(1));test_assert_true($process->calls>=3);
            test_assert_same('clear',$writer->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());test_assert_same(1,(int)$reader->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());test_assert_same([],$app->messages->notifications);
        } finally { $peer->close();unlink($path); }
    },
    'Unconfirmed concrete-adapter reply after root write retains SQL pending and blocks automatic retry' => static function(): void {
        [$app,$writer,$reader,$observer,$job,$old,$peer,$path]=coexist_connected_fixture();
        try {
            $peer->wrongReply=true;$process=new ConnectorReplyProcess();$process->peer=$peer;$adapter=new SiteCritter\Native\PeerFrontendActivationObserver($writer,$observer,new SiteCritter\Native\NativeFrontendRenewalPeer($process));$activation=new SiteCritter\Native\FrontendActivation($app,$adapter);
            test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_same('pending',$writer->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());
            test_assert_same('held',$activation->deliveryStatus(1));$calls=$process->calls;test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_same($calls,$process->calls);
        } finally { $peer->close();unlink($path); }
    },
];
