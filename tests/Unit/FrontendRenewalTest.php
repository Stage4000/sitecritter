<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendActivationFixture.php';
require_once dirname(__DIR__).'/Support/FrontendIntegrationFixture.php';

function reproof_maintenance(App\Application $app): SiteCritter\Native\FrontendMaintenance
{
    $executor=new class implements SiteCritter\Native\FrontendMaintenanceExecutor {
        public function assertAvailable(): void {}
        public function publish(App\Hosting\ClaimedJobAttempt $claim): array { throw new RuntimeException('unused_disabled_executor'); }
    };
    return new SiteCritter\Native\FrontendMaintenance($app,$executor);
}
function reproof_claim(App\Application $app,PDO $pdo,ActivationFixtureObserver $observer,int $previous=1): array
{
    $pdo->exec("INSERT INTO domains VALUES(2,'foreign.other.invalid',3,4,'dns_ready',1); DELETE FROM domains WHERE id=2");
    $observer->generation++;$id=reproof_maintenance($app)->enqueueReproof(1,$previous);$job=$app->queue()->claimNext('synthetic-explicit-reproof');test_assert_same($id,(int)$job['id']);return $job;
}

return [
    'Malformed runtime renewal clock samples cannot reserve or publish a lease' => static function(): void {
        foreach (['missing','extra','order','float','string','bool','boot'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
            $observer->renewalSampleTransform=static function(array $sample) use($case): array {
                if ($case==='missing') { unset($sample['now_ns']); }
                elseif ($case==='extra') { $sample['accepted']=true; }
                elseif ($case==='order') { $sample=array_reverse($sample,true); }
                elseif ($case==='float') { $sample['now_ns']=100000000000.0; }
                elseif ($case==='string') { $sample['now_ns']='100000000000'; }
                elseif ($case==='bool') { $sample['now_ns']=true; }
                else { $sample['boot_id']=123; }
                return $sample;
            };
            test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class,'activation_renewal_lease');
            test_assert_same(0,(int)$pdo->query('SELECT lease_sequence FROM hosting_frontend_activations')->fetchColumn());
            test_assert_same('clear',$pdo->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());
            test_assert_same(false,in_array('renewal-publish',$observer->events,true));
        }
    },
    'Default renewal refuses before any SQL floor or observation publication' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
        test_assert_throws(static fn()=>(new SiteCritter\Native\FrontendActivation($app))->renew(1),RuntimeException::class,'frontend_activation_unavailable');
        test_assert_same(0,(int)$pdo->query('SELECT lease_sequence FROM hosting_frontend_activations')->fetchColumn());test_assert_same('clear',$pdo->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());
    },
    'Changed running reproof worker cannot borrow the exact immutable attempt' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$next=reproof_claim($app,$pdo,$observer);
        $pdo->exec("UPDATE jobs SET reserved_by='foreign-worker' WHERE id=".(int)$next['id']);$before=count(array_filter($observer->events,static fn($e)=>$e==='hold'));
        test_assert_throws(static fn()=>$activation->run($next),RuntimeException::class);test_assert_same($before,count(array_filter($observer->events,static fn($e)=>$e==='hold')));
    },
    'Uncertain renewal reservation commit leaves durable pending and cannot replay root write' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$observer->hook=static function(string $stage) use($pdo): void { if ($stage==='renewal-observe') { $pdo->uncertainCommit=true; } };
        test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class,'synthetic_uncertain_commit');$observer->hook=null;
        test_assert_same('pending',$pdo->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());test_assert_same(false,in_array('renewal-publish',$observer->events,true));
        test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_same('held',$activation->deliveryStatus(1));
    },
    'Completed observation renewal refreshes expired lease with no config SQL acceptance generation or notice effects' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$before=$pdo->query('SELECT context_json,receipt_json FROM hosting_frontend_activations')->fetch(PDO::FETCH_ASSOC);
        $fpm=$pdo->query('SELECT * FROM hosting_admission_acceptance')->fetch(PDO::FETCH_ASSOC);$effects=count(array_filter($observer->events,static fn($e)=>in_array($e,['hold','refresh','observe','publish'],true)));
        $observer->expired=true;test_assert_same('held',$activation->deliveryStatus(1));test_assert_same(1,$activation->renew(1));test_assert_same('accepted',$activation->deliveryStatus(1));
        test_assert_same($before,$pdo->query('SELECT context_json,receipt_json FROM hosting_frontend_activations')->fetch(PDO::FETCH_ASSOC));test_assert_same($fpm,$pdo->query('SELECT * FROM hosting_admission_acceptance')->fetch(PDO::FETCH_ASSOC));
        test_assert_same($effects,count(array_filter($observer->events,static fn($e)=>in_array($e,['hold','refresh','observe','publish'],true))));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        $observer->now+=1000000000;test_assert_same(2,$activation->renew(1));test_assert_same('completed',$pdo->query('SELECT status FROM jobs WHERE id='.(int)$job['id'])->fetchColumn());test_assert_same([],$app->messages->notifications);
    },
    'A renewed lease expires and requires new observations rather than cached replay' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$activation->renew(1);$old=$observer->renewed;$observer->now=$old['expires_ns'];
        test_assert_same('held',$activation->deliveryStatus(1));test_assert_throws(static fn()=>$activation->admit(frontend_activation_request(),'panel.control.invalid',9),RuntimeException::class);
        $observer->renewalTransform=static fn(array $fresh): array=>$old;test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);$observer->renewalTransform=null;
        test_assert_same(2,$activation->renew(1));test_assert_same('accepted',$activation->deliveryStatus(1));
    },
    'Partial stale foreign boot or mixed renewal evidence cannot reserve a new lease' => static function(): void {
        foreach (['sequence','context','generation','boot','expiry','extra','profile'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
            if ($case==='profile') { $observer->profileChanged=true; } else {
                $observer->renewalTransform=static function(array $lease) use($case): array {
                    if ($case==='sequence') { $lease['sequence']=true; }elseif ($case==='context') { $lease['context_sha256']=str_repeat('0',64); }elseif ($case==='generation') { $lease['generation']=8; }
                    elseif ($case==='boot') { $lease['boot_id']='22222222-2222-4222-8222-222222222222'; }elseif ($case==='expiry') { $lease['expires_ns']--; }else { $lease['accepted']=true; }return $lease;
                };
            }
            test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_same(0,(int)$pdo->query('SELECT lease_sequence FROM hosting_frontend_activations')->fetchColumn());test_assert_same(false,in_array('renewal-publish',$observer->events,true));
        }
    },
    'Unknown renewal publication leaves pending floor and refuses retry or reproof' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$observer->hook=static function(string $stage): void { if ($stage==='renewal-publish') { throw new RuntimeException('synthetic_lease_write_unknown'); } };
        test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class,'synthetic_lease_write_unknown');$observer->hook=null;
        test_assert_same('pending',$pdo->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());test_assert_same('held',$activation->deliveryStatus(1));
        test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_throws(static fn()=>reproof_maintenance($app)->enqueueReproof(1,1),RuntimeException::class);test_assert_same(1,(int)$pdo->query('SELECT lease_sequence FROM hosting_frontend_activations')->fetchColumn());
    },
    'Renewal pending reservation excludes a second observer before any second publication' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$observer->hook=static function(string $stage) use($activation): void {
            if ($stage==='renewal-publish') { test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class); }
        };
        test_assert_same(1,$activation->renew(1));test_assert_same(1,count(array_filter($observer->events,static fn($e)=>$e==='renewal-publish')));
    },
    'Primary revocation suspension or deletion during renewal cannot finalize clear or notify' => static function(): void {
        foreach (['epoch','suspend','delete'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$observer->hook=static function(string $stage) use($case,$pdo,$app): void {
                if ($stage!=='renewal-publish') { return; }if ($case==='epoch') { $pdo->exec('UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1'); }
                elseif ($case==='delete') { $pdo->exec('DELETE FROM services'); }else { $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]); }
            };
            test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_same('held',$activation->deliveryStatus(1));test_assert_same('pending',$pdo->query('SELECT renewal_state FROM hosting_frontend_activations')->fetchColumn());test_assert_same([],$app->messages->notifications);
        }
    },
    'Global epoch revocation is reproved only by a new running exact maintenance claim' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$next=reproof_claim($app,$pdo,$observer);$epoch=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences')->fetchColumn();
        test_assert_same('held',$activation->deliveryStatus(1));test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);
        $result=$activation->run($next);test_assert_same(2,$result['activation_id']);$context=SiteCritter\Native\FrontendActivationLedger::decode($pdo->query('SELECT context_json FROM hosting_frontend_activations WHERE id=2')->fetchColumn());
        test_assert_same($epoch,$context['epoch_before']);test_assert_same($epoch,$context['epoch_after']);test_assert_same($epoch,(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences')->fetchColumn());
        test_assert_same(1,$context['reproof_of']['activation_id']);test_assert_same(1,$context['notice_activation_id']);test_assert_same(6,$context['fpm_binding']['generation']);
        test_assert_same('accepted',$activation->deliveryStatus(2));test_assert_same(2,$activation->admit(frontend_activation_request(),'panel.control.invalid',10)['activation_id']);
        test_assert_throws(static fn()=>$activation->admit(frontend_activation_request(),'panel.control.invalid',9),RuntimeException::class);
        $reader=new SiteCritter\Native\CurrentFrontendPublicationAuthority($pdo);test_assert_throws(static fn()=>$reader->claim((int)$job['id'],(int)$job['attempt_id'],false),RuntimeException::class);
        test_assert_same('completed',$reader->completedAncestor((int)$job['id'],(int)$job['attempt_id'],false)['job_status']);
    },
    'Real claimed active reproof traverses pinned source factory actual dispatcher provider and denied renderer' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$next=reproof_claim($app,$pdo,$observer);
        $result=frontend_cross_language('reproof-render',$pdo,['job_id'=>(int)$next['id'],'attempt_id'=>(int)$next['attempt_id']]);test_assert_same(true,$result['reproof_rendered']);test_assert_same(null,$result['serving_proof']);
        test_assert_same('held',$activation->deliveryStatus(1));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
    },
    'Renew then reproof then successor renewal retains per-core generation floors without collision' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);test_assert_same(1,$activation->renew(1));
        $next=reproof_claim($app,$pdo,$observer);$activation->run($next);$observer->now+=1000000000;test_assert_same(1,$activation->renew(2));
        test_assert_same(2,count($observer->renewalFloors));test_assert_same('accepted',$activation->deliveryStatus(2));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    },
    'Reproof coalesces pending initial notice and stable outbox key delivers current context once' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$next=reproof_claim($app,$pdo,$observer);$activation->run($next);
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());$notice=SiteCritter\Native\FrontendActivationLedger::decode($pdo->query('SELECT payload_json FROM hosting_frontend_activation_notices')->fetchColumn());
        test_assert_same(2,$notice['activation_id']);test_assert_same(1,$notice['notice_activation_id']);$sink=new ActivationFixtureNoticeSink();$activation->deliverNotice(1,$sink);test_assert_same(2,$sink->sent[0]['activation_id']);
        test_assert_throws(static fn()=>$activation->deliverNotice(2,$sink),RuntimeException::class);test_assert_same(1,count($sink->sent));
    },
    'Already sent initial notice is never duplicated by active-service reproof' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$sink=new ActivationFixtureNoticeSink();$activation->deliverNotice(1,$sink);
        $next=reproof_claim($app,$pdo,$observer);$activation->run($next);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());test_assert_same('sent',$pdo->query('SELECT status FROM hosting_frontend_activation_notices')->fetchColumn());
        test_assert_throws(static fn()=>$activation->deliverNotice(1,$sink),RuntimeException::class);test_assert_same(1,count($sink->sent));
    },
    'Reproof refuses unrevoked lineage route rebinding profile change and non-increasing generation' => static function(): void {
        foreach (['unrevoked','route','generation','profile','sending'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
            if ($case==='unrevoked') { test_assert_throws(static fn()=>reproof_maintenance($app)->enqueueReproof(1,1),RuntimeException::class);continue; }
            if ($case==='route') { $pdo->exec("UPDATE domains SET domain_name='changed.customer.invalid'");test_assert_throws(static fn()=>reproof_maintenance($app)->enqueueReproof(1,1),RuntimeException::class);continue; }
            if ($case==='sending') { $pdo->exec("UPDATE hosting_frontend_activation_notices SET status='sending'");test_assert_throws(static fn()=>reproof_maintenance($app)->enqueueReproof(1,1),RuntimeException::class);continue; }
            $next=reproof_claim($app,$pdo,$observer);
            if ($case==='generation') { $observer->generation=9; }else { $observer->inputOverrides=['profile_sha256'=>str_repeat('e',64)]; }
            $before=count(array_filter($observer->events,static fn($e)=>$e==='hold'));test_assert_throws(static fn()=>$activation->run($next),RuntimeException::class);
            test_assert_same($before,count(array_filter($observer->events,static fn($e)=>$e==='hold')));
        }
    },
    'Competing reproof claims cannot duplicate pending work or adopt an uncertain predecessor' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$next=reproof_claim($app,$pdo,$observer);
        test_assert_throws(static fn()=>reproof_maintenance($app)->enqueueReproof(1,1),RuntimeException::class);
        $observer->hook=static function(string $stage): void { if ($stage==='hold') { throw new RuntimeException('synthetic_reproof_unknown'); } };
        test_assert_throws(static fn()=>$activation->run($next),RuntimeException::class);$observer->hook=null;$app->queue()->fail((int)$next['id'],'Synthetic unknown reproof',true,(int)$next['attempt_id']);$pdo->exec("UPDATE jobs SET available_at='2000-01-01'");$retry=$app->queue()->claimNext('synthetic-reproof-retry');
        test_assert_throws(static fn()=>$activation->run($retry),RuntimeException::class);test_assert_same('held',$activation->deliveryStatus(2));
    },
    'Suspension or deletion supersedes the running reproof before any accepted result' => static function(): void {
        foreach (['suspend','delete'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$next=reproof_claim($app,$pdo,$observer);$observer->hook=static function(string $stage) use($case,$app,$pdo): void {
                if ($stage!=='observe') { return; }if ($case==='delete') { $pdo->exec('DELETE FROM services'); }else { $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]); }
            };
            test_assert_throws(static fn()=>$activation->run($next),RuntimeException::class);test_assert_same('held',$activation->deliveryStatus(2));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        }
    },
];
