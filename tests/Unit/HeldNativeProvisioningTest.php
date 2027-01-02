<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/InterruptedRecoveryFixture.php';
require_once dirname(__DIR__).'/Support/HeldProvisioningFixture.php';

return [
    'Queued PHP provision traverses composed broker artifact start and completed acceptance while visibly held' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            test_assert_same(false,is_dir($root.'/tenants/service-1'));
            $job=$app->queue()->claimNext('synthetic-held-worker');test_assert_true(is_array($job));
            $app->provisioning()->handle($job);
            test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            foreach (['public','data','backups'] as $dir) { test_assert_true(is_dir($root.'/tenants/service-1/'.$dir)); }
            $events=json_decode((string)file_get_contents($root.'/virtual.json'),true,16,JSON_THROW_ON_ERROR)['events'];
            test_assert_true(array_search('prepared',$events,true)<array_search('artifact-reload',$events,true));
            test_assert_true(array_search('artifact-reload',$events,true)<array_search('fpm:start',$events,true));
            test_assert_true(array_search('fpm:start',$events,true)<array_search('healthy',$events,true));
            $types=array_column($app->messages->notifications,'type');test_assert_true(in_array('service.runtime_ready',$types,true));test_assert_same(false,in_array('service.active',$types,true));
            test_assert_true($app->queue()->complete((int)$job['id'],(int)$job['attempt_id']));
            $bridge=new SiteCritter\Native\NativeSqlBridge($pdo,'db','panel.control.invalid',4,$transport);
            test_assert_same([['job_id'=>(int)$job['id'],'attempt_id'=>(int)$job['attempt_id']]],$bridge->dispatch(['version'=>1,'operation'=>'candidates']));
            $pdo->syntheticMysql=true;
            try { $binding=(new SiteCritter\Native\ConditionalAdmissionAcceptance($pdo,$transport,true,$root.'/tenants'))->publish((int)$job['id'],(int)$job['attempt_id']); }
            finally { $pdo->syntheticMysql=false; }
            test_assert_same((int)$job['attempt_id'],$binding['attempt_id']);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_admission_acceptance')->fetchColumn());
            test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid'))->current(['version'=>1,'operation'=>'admit','service_id'=>1,'customer_id'=>1,'host'=>'site.customer.invalid']),RuntimeException::class);
            test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            // SQL-only positive control uses the canonical native namespace. No
            // filesystem access is made there. Otherwise temporary-path rejection
            // would make a generic held-denial assertion vacuous.
            $canonical='/var/lib/sitecritter/tenants/service-1';
            $q=$pdo->prepare('UPDATE websites SET site_path=:path WHERE service_id=1');$q->execute(['path'=>$canonical.'/public']);
            $fingerprint=hash('sha256',json_encode([1,1,$canonical.'/public',$canonical.'/data'],JSON_THROW_ON_ERROR));
            $q=$pdo->prepare('UPDATE hosting_admission_acceptance SET target_fingerprint=:fp WHERE service_id=1');$q->execute(['fp'=>$fingerprint]);
            $pdo->exec("UPDATE services SET status='active' WHERE id=1; UPDATE hosting_admission_acceptance SET intent_epoch=(SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1) WHERE service_id=1");
            $request=['version'=>1,'operation'=>'admit','service_id'=>1,'customer_id'=>1,'host'=>'site.customer.invalid'];
            $reader=new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid');
            test_assert_same(1,$reader->current($request)['service_id']);
            $pdo->exec("UPDATE services SET status='runtime_ready' WHERE id=1; UPDATE hosting_admission_acceptance SET intent_epoch=(SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1) WHERE service_id=1");
            test_assert_throws(static fn()=>$reader->current($request),RuntimeException::class);
            test_assert_same([],$transport->sqlErrors);
        });
    },
    'Lost confirmed reply retries by fresh observation without adopting or reloading running artifacts' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $job=$app->queue()->claimNext('synthetic-held-worker');$once=true;
            $transport->afterReply=static function($reply) use(&$once): void { if ($once && ($reply['status']??null)==='confirmed') { $once=false;throw new RuntimeException('synthetic_lost_reply'); } };
            test_assert_throws(static fn()=>$app->provisioning()->handle($job),RuntimeException::class);
            test_assert_same('failed',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
            $transport->afterReply=null;$app->provisioning()->handle($job);
            $events=json_decode((string)file_get_contents($root.'/virtual.json'),true,16,JSON_THROW_ON_ERROR)['events'];
            test_assert_same(1,count(array_filter($events,static fn($e)=>$e==='prepared')));test_assert_same(1,count(array_filter($events,static fn($e)=>$e==='artifact-reload')));
            test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
        });
    },
    'Unknown post-start effect remains held across newly claimed retry and never replays start' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $job=$app->queue()->claimNext('synthetic-held-worker');$injected=false;
            $transport->atSql=static function($request) use($root,&$injected): void {
                $path=$root.'/virtual.json';
                if (!$injected && $request['operation']==='start' && is_file($path) && json_decode((string)file_get_contents($path),true)['running']) { $injected=true;throw new RuntimeException('synthetic_after_start'); }
            };
            test_assert_throws(static fn()=>$app->provisioning()->handle($job),RuntimeException::class);$transport->atSql=null;
            test_assert_true($app->queue()->fail((int)$job['id'],'Synthetic interrupted native result',true,(int)$job['attempt_id']));
            $pdo->exec("UPDATE jobs SET available_at=NOW()");$retry=$app->queue()->claimNext('synthetic-held-worker');test_assert_true((int)$retry['attempt_id']!==(int)$job['attempt_id']);
            test_assert_throws(static fn()=>$app->provisioning()->handle($retry),RuntimeException::class);
            $events=json_decode((string)file_get_contents($root.'/virtual.json'),true,16,JSON_THROW_ON_ERROR)['events'];test_assert_same(1,count(array_filter($events,static fn($e)=>$e==='fpm:start')));
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
        });
    },
    'Suspension superseding confirmed runtime prevents stale metadata and permits the later exact stop' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $job=$app->queue()->claimNext('synthetic-held-worker');$suspend=null;
            $transport->afterReply=static function($reply) use($app,&$suspend): void {
                if (($reply['status']??null)==='confirmed' && $suspend===null) { $suspend=$app->operations()->queueSuspend(1,'Synthetic later hold',null); }
            };
            test_assert_throws(static fn()=>$app->provisioning()->handle($job),App\Hosting\HostingIntentChanged::class);
            $transport->afterReply=null;test_assert_same('suspending',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
            $next=$app->queue()->claimNext('synthetic-held-worker');test_assert_same($suspend,(int)$next['id']);$app->operations()->handleSuspend($next);
            test_assert_same('suspended',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());test_assert_same(false,json_decode((string)file_get_contents($root.'/virtual.json'),true)['running']);
            test_assert_throws(static fn()=>$app->provisioning()->handle($job),App\Hosting\HostingIntentChanged::class);
        });
    },
    'Interrupted completion gap reclaims a new exact attempt without re-preparing known tenant resources' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $job=$app->queue()->claimNext('synthetic-held-worker');$app->provisioning()->handle($job);
            test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same('queued',recover_fixture_attempt($app, (int)$job['id'],(int)$job['attempt_id'],true));
            $retry=$app->queue()->claimNext('synthetic-held-worker');test_assert_true((int)$retry['attempt_id']!==(int)$job['attempt_id']);
            $app->provisioning()->handle($retry);test_assert_true($app->queue()->complete((int)$retry['id'],(int)$retry['attempt_id']));
            test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            $events=json_decode((string)file_get_contents($root.'/virtual.json'),true)['events'];test_assert_same(1,count(array_filter($events,static fn($e)=>$e==='prepared')));
            test_assert_same(false,in_array('service.active',array_column($app->messages->notifications,'type'),true));
        });
    },
    'Missing ready domain prerequisite fails before broker effects instead of fabricating runtime readiness' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $pdo->exec('DELETE FROM domains');$job=$app->queue()->claimNext('synthetic-held-worker');
            test_assert_throws(static fn()=>$app->provisioning()->handle($job),RuntimeException::class);
            test_assert_same(false,is_dir($root.'/tenants/service-1'));test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
            test_assert_same(false,in_array('service.active',array_column($app->messages->notifications,'type'),true));
        });
    },
    'Manual and default native calls stay unavailable and broker strategy cannot silently use legacy wrapper' => static function(): void {
        test_assert_same(false,(new App\Hosting\HeldNativeHostingRuntime())->capabilities()->supports('provision'));
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $before=$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn();
            test_assert_throws(static fn()=>$app->provisioning()->provisionWebsiteService(1),App\Hosting\HostingIntentChanged::class);
            test_assert_same($before,$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());test_assert_same(false,is_dir($root.'/tenants/service-1'));
            test_assert_throws(static fn()=>new App\Hosting\SerializedHostingRuntime($root,new App\Hosting\HeldNativeHostingRuntime($transport->exchange(...),$root.'/tenants')),RuntimeException::class);
        });
    },
    'Composed client refuses foreign missing coercible duplicate and oversized response evidence' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $target=App\Hosting\RuntimeTarget::fromService(['id'=>1,'customer_id'=>1,'service_type'=>'website_hosting'],$root.'/tenants');
            $binding=['service_id'=>1,'customer_id'=>1,'job_id'=>10,'attempt_id'=>20,'generation'=>1,'intent_epoch'=>1,'target_fingerprint'=>$target->fingerprint(),'hosts_sha256'=>hash('sha256','[]')];
            $reply=['version'=>1,'status'=>'confirmed','binding'=>$binding];$responses=[];
            foreach (['attempt_id'=>21,'job_id'=>11,'customer_id'=>2,'service_id'=>2,'generation'=>true,'intent_epoch'=>1.0,'target_fingerprint'=>str_repeat('a',64),'path'=>'/unexpected'] as $key=>$value) {
                $bad=$reply;$bad['binding'][$key]=$value;$responses[]=json_encode($bad,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)."\n";
            }
            $bad=$reply;unset($bad['binding']['attempt_id']);$responses[]=json_encode($bad,JSON_THROW_ON_ERROR)."\n";
            $valid=json_encode($reply,JSON_THROW_ON_ERROR)."\n";
            $responses[]=str_replace('"version":1','"version":1,"version":1',$valid);$responses[]=$valid."\n";$responses[]=str_repeat('x',4097);
            foreach ($responses as $raw) {
                $runtime=new App\Hosting\HeldNativeHostingRuntime(static fn($request)=>$raw,$root.'/tenants');
                test_assert_throws(static fn()=>$runtime->reconcile($target,'runtime_ready','hosting:1:provision:job-10',new App\Hosting\ClaimedJobAttempt(10,20)),RuntimeException::class);
            }
        });
    },
    'Collections passes an owned runtime-ready held site to atomic suspension admission' => static function(): void {
        held_fixture(static function($app,$pdo,$transport,$root): void {
            $job=$app->queue()->claimNext('synthetic-held-worker');$app->provisioning()->handle($job);$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']);
            $pdo->exec("CREATE TABLE invoices(id INTEGER,order_id INTEGER,customer_id INTEGER,status TEXT,due_at TEXT);
                CREATE TABLE orders(id INTEGER,customer_id INTEGER); CREATE TABLE order_items(order_id INTEGER,service_id INTEGER);
                INSERT INTO orders VALUES(1,1); INSERT INTO order_items VALUES(1,1); INSERT INTO invoices VALUES(1,1,1,'overdue','2000-01-01 00:00:00')");
            $candidates = [];
            $admit = static function (int $service, int $invoice, int $customer, int $grace) use (&$candidates): bool {
                $candidates[] = [$service, $invoice, $customer, $grace];
                return true;
            };
            (new ReflectionMethod(App\Services\BillingService::class,'collectBillingSuspensions'))
                ->invoke(new App\Services\BillingService($app), $admit);
            test_assert_same([[1,1,1,7]],$candidates);
            test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.suspend'")->fetchColumn());
        });
    },
];
