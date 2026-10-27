<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendPrimaryFixture.php';
require_once dirname(__DIR__,2).'/native/current-fpm.php';
require_once dirname(__DIR__,2).'/native/current-frontend-inventory.php';
require_once dirname(__DIR__,2).'/native/frontend-bridge.php';
require_once dirname(__DIR__,2).'/native/conditional-acceptance.php';
require_once dirname(__DIR__,2).'/native/current-admission.php';
require_once dirname(__DIR__,2).'/native/current-authority.php';
require_once dirname(__DIR__,2).'/native/sql-bridge.php';

function frontend_cross_language(string $case): array
{
    $pdo=frontend_primary_fixture();$secondary=frontend_primary_fixture();
    $pdo->exec('ALTER TABLE hosting_admission_fences ADD COLUMN generation_floor INTEGER DEFAULT 0; CREATE TABLE hosting_admission_acceptance(service_id INTEGER PRIMARY KEY,customer_id INTEGER,job_id INTEGER,attempt_id INTEGER,generation INTEGER,target_fingerprint TEXT,hosts_sha256 TEXT,intent_epoch INTEGER)');
    if ($case==='completed') { $pdo->exec("UPDATE services SET status='runtime_ready'; UPDATE jobs SET status='completed'; UPDATE job_attempts SET status='completed'"); }
    if ($case==='large') {
        $q=$pdo->prepare("INSERT INTO domains VALUES(:id,:name,3,4,'dns_ready',:primary)");
        for ($n=0;$n<99;$n++) { $q->execute(['id'=>$n+2,'name'=>str_repeat('h',60).$n.'.'.str_repeat('h',60).'.other.invalid','primary'=>(int)($n===0)]); }
    }
    $profile=['version'=>1,'panel_host'=>'panel.control.invalid','panel_public'=>'/panel/app/public','panel_socket'=>'/run/sitecritter-panel/control.sock'];
    $paths=['ApacheAdmissionConfig.php','ApacheFrontendCandidate.php','ApacheRenderTarget.php','ApacheSiteConfig.php','RuntimeTarget.php','current-frontend-inventory.php','current-fpm.php','frontend-bridge.php'];$hashes=[];
    foreach ($paths as $name) { $path=dirname(__DIR__,2).(in_array($name,['ApacheAdmissionConfig.php','ApacheFrontendCandidate.php','ApacheRenderTarget.php','ApacheSiteConfig.php','RuntimeTarget.php'],true)?'/src/Hosting/':'/native/').$name;$hashes[$name]=hash_file('sha256',$path); }
    $pins=['profile_sha256'=>hash('sha256',SiteCritter\Native\FrontendSourceBridge::canonical($profile)),'bundle_sha256'=>hash('sha256',SiteCritter\Native\FrontendSourceBridge::canonical($hashes)),'source_sha256'=>str_repeat('d',64)];
    $bridge=new SiteCritter\Native\FrontendSourceBridge(new SiteCritter\Native\CurrentFrontendInventory($pdo),$profile,$pins);
    $otherPins=$pins;$otherPins['source_sha256']=str_repeat('f',64);$other=new SiteCritter\Native\FrontendSourceBridge(new SiteCritter\Native\CurrentFrontendInventory($secondary),$profile,$otherPins);
    $root=new class implements SiteCritter\Native\RootReadiness { public function refresh(int $jobId,int $attemptId): array { throw new RuntimeException('unused_root'); } };
    $admission=new SiteCritter\Native\NativeSqlBridge($pdo,'admission','panel.control.invalid',4,$root);
    if ($case==='stale-epoch') { $pdo->afterInventory=static function() use($pdo): void { $pdo->exec("INSERT INTO domains VALUES(2,'foreign.other.invalid',3,4,'dns_ready',1); DELETE FROM domains WHERE id=2"); }; }
    $process=proc_open(['python3',dirname(__DIR__).'/Fixtures/FrontendIntegrationRoot.py',$case],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) { throw new RuntimeException('synthetic_child'); }
    stream_set_timeout($pipes[1],20);stream_set_blocking($pipes[2],false);$errors=[];$large=false;
    try {
        for ($i=0;$i<1000;$i++) {
            $line=fgets($pipes[1],9*1024*1024);
            if (!is_string($line) || stream_get_meta_data($pipes[1])['timed_out']) { throw new RuntimeException('synthetic_protocol: '.stream_get_contents($pipes[2])); }
            $message=json_decode($line,true,32,JSON_THROW_ON_ERROR);
            if (isset($message['done'])) { $message['done']['large_inventory']=$large;return $message['done']; }
            try {
                if (isset($message['fixture_call'])) {
                    $request=$message['fixture_call'];$op=$request['operation'];$limit=$op==='current'?4096:8388608;test_assert_same($limit,$message['limit']);
                    $result=($case==='mixed-source' && $op==='inventory'?$other:$bridge)->dispatch($request);
                    if ($op==='inventory' && strlen(json_encode($result,JSON_THROW_ON_ERROR))>16384) { $large=true; }
                } elseif (isset($message['fixture_stop'])) {
                    $payload=json_encode(['service_id'=>1,'expected_customer_id'=>2],JSON_THROW_ON_ERROR);
                    $pdo->exec("UPDATE services SET status='suspending'; UPDATE jobs SET status='completed'; UPDATE job_attempts SET status='completed'; DELETE FROM domains");
                    $q=$pdo->prepare("INSERT INTO jobs VALUES(11,'service.suspend','running',:payload,1,'synthetic-worker')");$q->execute(['payload'=>$payload]);
                    $q=$pdo->prepare("INSERT INTO job_attempts VALUES(21,11,'running',1,'synthetic-worker',:payload)");$q->execute(['payload'=>$payload]);
                    if ($message['fixture_stop']==='rebind') { $pdo->exec("INSERT INTO domains VALUES(1,'site.customer.invalid',3,4,'dns_ready',1)"); }
                    $result=true;
                } elseif (isset($message['fixture_transition'])) {
                    $pdo->exec("UPDATE services SET status='active'; UPDATE jobs SET status='completed',reserved_by=NULL; UPDATE job_attempts SET status='completed'; UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1; INSERT INTO websites VALUES(1,'/var/lib/sitecritter/tenants/service-1/public')");$result=true;
                } elseif (isset($message['fixture_accept'])) {
                    $b=$message['fixture_accept'];$q=$pdo->prepare('INSERT INTO hosting_admission_acceptance VALUES(:service_id,:customer_id,:job_id,:attempt_id,:generation,:target_fingerprint,:hosts_sha256,:intent_epoch)');$q->execute($b);$pdo->exec('UPDATE hosting_admission_fences SET generation_floor=5');$result=true;
                } elseif (isset($message['fixture_admit'])) { $result=$admission->dispatch($message['fixture_admit']); }
                else { throw new RuntimeException('synthetic_message'); }
                $reply=['result'=>$result];
            } catch (Throwable $error) { $errors[]=$error->getMessage();$reply=['error'=>true]; }
            fwrite($pipes[0],json_encode($reply,JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
        }
        throw new RuntimeException('synthetic_limit');
    } finally {
        fclose($pipes[0]);fclose($pipes[1]);fclose($pipes[2]);if (proc_get_status($process)['running']) { proc_terminate($process); }proc_close($process);
    }
}

return [
    'Actual source dispatcher provider renderer and FastCGI decision integrate without enabling public rendering' => static function(): void {
        $result=frontend_cross_language('normal');test_assert_same(true,$result['rendering_denied']);test_assert_same(true,$result['fastcgi_positive']);test_assert_same(4,$result['negative_checks']);
    },
    'Completed held provision flows through readonly render refresh without a new claimed start' => static function(): void { test_assert_same(true,frontend_cross_language('completed')['rendering_denied']); },
    'Dedicated global inventory crosses ordinary SQL16KiB while preserving limits' => static function(): void { test_assert_same(true,frontend_cross_language('large')['large_inventory']); },
    'Coincident identifiers on a different primary config cannot borrow the verified channel' => static function(): void { test_assert_same(true,frontend_cross_language('mixed-source')['rejected']); },
    'Foreign-domain ABA rejects the actual combined PDO source snapshot' => static function(): void { test_assert_same(true,frontend_cross_language('stale-epoch')['rejected']); },
    'Profile and bundle replacement during the source call reject the entire render' => static function(): void {
        foreach (['profile-drift','bundle-drift'] as $case) { test_assert_same(true,frontend_cross_language($case)['rejected']); }
    },
    'Actual renderer coordinator retains last tenant tombstone through guarded reload and retirement without serving proof' => static function(): void {
        $result=frontend_cross_language('generation');test_assert_same(true,$result['generation_held']);test_assert_same(true,$result['tombstone']);test_assert_same(true,$result['retired']);test_assert_same(true,$result['no_serving_proof']);
    },
    'Retained old host ownership cannot be rebound by current SQL during stop generation rendering' => static function(): void {
        test_assert_same(true,frontend_cross_language('generation-rebind')['rebinding_refused']);
    },
    'Direct PHP frontend source entry refuses without an accepted production factory' => static function(): void {
        $process=proc_open([PHP_BINARY,'-n',dirname(__DIR__,2).'/native/frontend-bridge.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($process));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(78,proc_close($process));test_assert_same('',$out);
    },
];
