<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use PDO;
use RuntimeException;

if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) { fwrite(STDERR,"Frontend renewal unavailable.\n");exit(78); }

/** Trusted protected client composition only. No connector/CLI is registered. */
interface FrontendRenewalPeer
{
    public function assertAvailable(): void;
    /** @param array<string,int|string> $request
     * @return array<mixed>
     */
    public function exchange(array $request): array;
}
final class UnavailableFrontendRenewalPeer implements FrontendRenewalPeer
{
    public function assertAvailable(): void { throw new RuntimeException('frontend_renewal_peer_unavailable'); }
    public function exchange(array $request): array { $this->assertAvailable();return []; }
}

/** Fixed process boundary; injection is trusted fixture composition only. */
interface FrontendRenewalProcess
{
    public function assertAvailable(): void;
    /** @param list<string> $argv */
    public function run(array $argv,string $payload): string;
}
class LocalFrontendRenewalProcess implements FrontendRenewalProcess
{
    public const COMMAND=['/usr/bin/python3.12','-I','-S','-B','/usr/lib/sitecritter/native/control_plane.py','client-frontend-renewal'];
    public function assertAvailable(): void
    {
        if (!function_exists('proc_open')||!function_exists('hrtime')) { throw new RuntimeException('frontend_renewal_peer_unavailable'); }
    }
    /** Trusted test subclass seam; argv is checked before reaching this method.
     * @param list<string> $argv
     * @param array<int,resource> $pipes
     * @return resource|false
     */
    protected function open(array $argv,array &$pipes): mixed
    {
        return proc_open($argv,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/sbin:/usr/bin','LANG'=>'C','LC_ALL'=>'C']);
    }
    public function run(array $argv,string $payload): string
    {
        $this->assertAvailable();if ($argv!==self::COMMAND||strlen($payload)<1||strlen($payload)>4096) { throw new RuntimeException('frontend_renewal_process'); }
        $deadline=hrtime(true)+4_500_000_000;$pipes=[];$child=$this->open($argv,$pipes);
        if (!is_resource($child)) { throw new RuntimeException('frontend_renewal_process'); }
        $output='';$error='';$offset=0;$exit=null;
        try {
            foreach ($pipes as $pipe) { stream_set_blocking($pipe,false); }
            while (true) {
                if (hrtime(true)>=$deadline) { throw new RuntimeException('frontend_renewal_process'); }
                $read=[];$write=[];$except=[];
                foreach ([1,2] as $n) {
                    if (is_resource($pipes[$n])) {
                        if (feof($pipes[$n])) { fclose($pipes[$n]); }else { $read[]=$pipes[$n]; }
                    }
                }
                if (is_resource($pipes[0])) { $write[]=$pipes[0]; }
                if ($read!==[]||$write!==[]) {
                    if (stream_select($read,$write,$except,0,10000)===false) { throw new RuntimeException('frontend_renewal_process'); }
                    foreach ($write as $pipe) {
                        $n=fwrite($pipe,substr($payload,$offset));if ($n===false||$n<1) { throw new RuntimeException('frontend_renewal_process'); }$offset+=$n;
                        if ($offset===strlen($payload)) { fclose($pipes[0]); }
                    }
                    foreach ($read as $pipe) {
                        $raw=fread($pipe,4097);if ($raw===false) { throw new RuntimeException('frontend_renewal_process'); }
                        if ($pipe===$pipes[1]) { $output.=$raw; }else { $error.=$raw; }
                        if (strlen($output)+strlen($error)>4096) { throw new RuntimeException('frontend_renewal_process'); }
                    }
                } else { usleep(1000); }
                $status=proc_get_status($child);
                if (!$status['running']&&$exit===null) { $exit=$status['exitcode']; }
                if ($exit!==null&&!is_resource($pipes[1])&&!is_resource($pipes[2])) { break; }
            }
            if ($exit!==0||$error!==''||$offset!==strlen($payload)) { throw new RuntimeException('frontend_renewal_process'); }
            return $output;
        } finally {
            $status=proc_get_status($child);if ($status['running']) { proc_terminate($child,9); }
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }proc_close($child);
        }
    }
}

/** Explicit concrete client, never selected by the default observer/factory. */
final class NativeFrontendRenewalPeer implements FrontendRenewalPeer
{
    private readonly FrontendRenewalProcess $process;
    public function __construct(?FrontendRenewalProcess $process=null) { $this->process=$process??new LocalFrontendRenewalProcess(); }
    public function assertAvailable(): void { $this->process->assertAvailable(); }
    public function exchange(array $request): array
    {
        $this->assertAvailable();$keys=array_keys($request);sort($keys);
        if ($keys!==['activation_id','attempt_id','job_id','operation','sequence','version']||$request['version']!==1
            ||!in_array($request['operation'],['frontend-renewal-write','frontend-renewal-pending','frontend-renewal-current'],true)) { throw new RuntimeException('frontend_renewal_request'); }
        foreach (['activation_id','attempt_id','job_id','sequence'] as $key) { if (!is_int($request[$key])||$request[$key]<1) { throw new RuntimeException('frontend_renewal_request'); } }
        $payload=json_encode($request,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
        $raw=$this->process->run(LocalFrontendRenewalProcess::COMMAND,$payload);
        if (strlen($raw)>4096||!str_ends_with($raw,"\n")||substr_count($raw,"\n")!==1) { throw new RuntimeException('frontend_renewal_reply'); }
        $reply=json_decode(substr($raw,0,-1),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($reply)||json_encode($reply,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n"!==$raw) { throw new RuntimeException('frontend_renewal_reply'); }
        $expectedKeys=[...array_keys($request),'purpose','context_sha256','receipt_sha256','generation'];sort($expectedKeys);$actualKeys=array_keys($reply);sort($actualKeys);
        if ($actualKeys!==$expectedKeys||($reply['purpose']??null)!=='frontend-renewal-confirmation'||!is_int($reply['generation'])||$reply['generation']<1) { throw new RuntimeException('frontend_renewal_reply'); }
        foreach ($request as $key=>$value) { if ($reply[$key]!==$value) { throw new RuntimeException('frontend_renewal_reply'); } }
        foreach (['context_sha256','receipt_sha256'] as $key) { if (!is_string($reply[$key])||preg_match('/\A[a-f0-9]{64}\z/D',$reply[$key])!==1) { throw new RuntimeException('frontend_renewal_reply'); } }
        return $reply;
    }
}

/** Keeps observation trust separate from the identity-only protected write path.
 * Missing real observations/client stays unavailable. This is not a producer.
 */
final class PeerFrontendActivationObserver implements FrontendActivationObserver,FrontendObservationRenewal
{
    private readonly FrontendRenewalPeer $peer;
    public function __construct(private readonly PDO $pdo,private readonly FrontendActivationObserver $observations,?FrontendRenewalPeer $peer=null)
    { $this->peer=$peer??new UnavailableFrontendRenewalPeer(); }
    private function renewal(): FrontendObservationRenewal
    {
        if (!$this->observations instanceof FrontendObservationRenewal) { throw new RuntimeException('activation_renewal_unavailable'); }return $this->observations;
    }
    public function assertAvailable(): void { $this->observations->assertAvailable();$this->peer->assertAvailable(); }
    public function refresh(int $jobId,int $attemptId): array { return $this->observations->refresh($jobId,$attemptId); }
    public function inputs(array $authority): array { return $this->observations->inputs($authority); }
    public function hold(array $context): void { $this->observations->hold($context); }
    public function observe(array $context): array { return $this->observations->observe($context); }
    public function publish(array $context,array $observation): array { return $this->observations->publish($context,$observation); }
    public function assertCurrent(array $context,array $receipt): void { $this->observations->assertCurrent($context,$receipt); }
    public function renewalSample(): array { return $this->renewal()->renewalSample(); }
    public function observeRenewal(array $context,array $receipt,int $sequence): array { return $this->renewal()->observeRenewal($context,$receipt,$sequence); }
    public function publishRenewal(array $context,array $receipt,array $lease): void { $this->invoke($context,$receipt,$lease,'frontend-renewal-write'); }
    public function assertRenewalCurrent(array $context,array $receipt,array $lease): void
    {
        $row=(new FrontendActivationLedger($this->pdo))->record((int)$context['activation_id']);
        $operation=match ($row['renewal_state']) { 'pending'=>'frontend-renewal-pending','clear'=>'frontend-renewal-current',default=>throw new RuntimeException('activation_renewal_reconciliation') };
        $this->invoke($context,$receipt,$lease,$operation);
    }
    /** @param array<mixed> $context
     * @param array<mixed> $receipt
     * @param array<mixed> $lease
     */
    private function invoke(array $context,array $receipt,array $lease,string $operation): void
    {
        if ($this->pdo->inTransaction()) { throw new RuntimeException('activation_snapshot'); }$this->peer->assertAvailable();
        $fields=['activation_id'=>$context['activation_id'],'job_id'=>$context['job_id'],'attempt_id'=>$context['attempt_id'],'sequence'=>$lease['sequence']];
        foreach ($fields as $value) { if (!is_int($value)||$value<1) { throw new RuntimeException('activation_renewal_request'); } }
        $projection=['version'=>1,'operation'=>$operation==='frontend-renewal-current'?'renewal-check':'renewal',...$fields];$ledger=new FrontendActivationLedger($this->pdo);
        $expected=['context'=>$context,'receipt'=>$receipt,'lease'=>$lease];if ($ledger->renewalState($projection)!==$expected) { throw new RuntimeException('activation_renewal_changed'); }
        $request=['version'=>1,'operation'=>$operation,...$fields];$reply=$this->peer->exchange($request);
        $binding=[...$request,'purpose'=>'frontend-renewal-confirmation','context_sha256'=>hash('sha256',FrontendActivationLedger::json($context)),
            'receipt_sha256'=>hash('sha256',FrontendActivationLedger::json($receipt)),'generation'=>$context['pins']['generation']];
        // Object member order is transport-independent; all values/types and the
        // complete key set are exact. No extra acceptance flags are permitted.
        ksort($reply);ksort($binding);
        if ($reply!==$binding||$ledger->renewalState($projection)!==$expected) { throw new RuntimeException('activation_renewal_peer_binding'); }
    }
}
