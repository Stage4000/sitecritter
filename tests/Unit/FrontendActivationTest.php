<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendActivationFixture.php';

return [
    'Activated SQL projection binds exact serving receipt bytes without changing legacy admission' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
        $reader=new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.sitecritter.invalid');
        $receipt=(string)$pdo->query('SELECT receipt_json FROM hosting_frontend_activations WHERE id=1')->fetchColumn();
        $current=$reader->currentActivated(frontend_activation_request());
        test_assert_same(hash('sha256',$receipt),$current['activation_receipt_sha256']);
        test_assert_same(false,array_key_exists('activation_receipt_sha256',$reader->current(frontend_activation_request())));
        $changed=SiteCritter\Native\FrontendActivationLedger::decode($receipt);$changed['manifest_sha256']=str_repeat('1',64);
        $json=SiteCritter\Native\FrontendActivationLedger::json($changed);
        $q=$pdo->prepare('UPDATE hosting_frontend_activations SET receipt_json=:receipt WHERE id=1');$q->execute(['receipt'=>$json]);
        $after=$reader->currentActivated(frontend_activation_request());
        test_assert_same(hash('sha256',$json),$after['activation_receipt_sha256']);
        test_assert_true($current['activation_receipt_sha256']!==$after['activation_receipt_sha256']);
    },

    'Prepared inventory binds the entire current primary inventory to its pinned bytes' => static function(): void {
        require_once dirname(__DIR__,2).'/native/current-frontend-inventory.php';
        require_once dirname(__DIR__,2).'/native/frontend-bridge.php';
        foreach ([true,false] as $correctPin) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
            $reader=new SiteCritter\Native\CurrentFrontendInventory($pdo);
            $inventory=$reader->read((int)$job['id'],(int)$job['attempt_id'],'start')['inventory'];
            $canonical=SiteCritter\Native\FrontendSourceBridge::canonical($inventory);
            $observer->inputOverrides=['inventory_sha256'=>$correctPin?hash('sha256',$canonical):str_repeat('a',64)];
            $observer->hook=static function(string $stage): void {
                if ($stage==='hold') { throw new RuntimeException('hold_inventory_test_stop'); }
            };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'hold_inventory_test_stop');
            $ledger=new SiteCritter\Native\FrontendActivationLedger($pdo);$row=$ledger->record(1);
            $ids=[(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],hash('sha256',$row['context_json'])];
            if ($correctPin) {
                test_assert_same(['context_json'=>$row['context_json'],'inventory_json'=>$canonical],$reader->readPreparedHold(...$ids));
            } else {
                test_assert_throws(static fn()=>$reader->readPreparedHold(...$ids),RuntimeException::class,'frontend_inventory_prepared_hold_changed');
            }
            test_assert_same($row,$ledger->record(1));
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        }
    },

    'Prepared root hold projects only exact unmodified initial claim and gives no public operation' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
        $observer->hook=static function(string $stage): void {
            if ($stage==='hold') { throw new RuntimeException('hold_test_stop'); }
        };
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'hold_test_stop');
        $ledger=new SiteCritter\Native\FrontendActivationLedger($pdo);
        $row=$ledger->record(1);
        $context=SiteCritter\Native\FrontendActivationLedger::decode($row['context_json']);
        $identity=[(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],hash('sha256',$row['context_json'])];
        test_assert_same('prepared',$row['phase']);
        test_assert_same($row['context_json'],$ledger->currentPreparedHold(...$identity));
        test_assert_same($row,$ledger->record(1));
        foreach ($identity as $slot=>$value) {
            $wrong=$identity;$wrong[$slot]=is_int($value)?$value+1:str_repeat('f',64);
            test_assert_throws(static fn()=>$ledger->currentPreparedHold(...$wrong),RuntimeException::class);
        }
        $pdo->beginTransaction();
        try {
            test_assert_throws(static fn()=>$ledger->currentPreparedHold(...$identity),RuntimeException::class,'prepared_hold_refused');
        } finally { $pdo->rollBack(); }
        require_once dirname(__DIR__,2).'/native/sql-bridge.php';
        $bridge=new SiteCritter\Native\NativeSqlBridge($pdo,'admission','panel.sitecritter.invalid',4,
            SiteCritter\Native\native_root_readiness($pdo),'activation-admission-v2');
        test_assert_throws(static fn()=>$bridge->dispatch(array_replace(frontend_activation_request(),
            ['operation'=>'prepared-hold'])),RuntimeException::class,'native_sql');
        $pdo->exec("UPDATE hosting_frontend_activations SET lease_sequence=1 WHERE id=1");
        test_assert_throws(static fn()=>$ledger->currentPreparedHold(...$identity),RuntimeException::class,'prepared_hold_refused');
        $pdo->exec("UPDATE hosting_frontend_activations SET lease_sequence=0 WHERE id=1");
        $pdo->exec("UPDATE services SET status='suspended'");
        test_assert_throws(static fn()=>$ledger->currentPreparedHold(...$identity),RuntimeException::class);
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        test_assert_same('prepared',$ledger->record($context['activation_id'])['phase']);
    },

    'Private armed projection binds the exact held observation without making public admission available' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
        $observer->hook=static function(string $stage): void {
            if ($stage==='publish') { throw new RuntimeException('probe_test_stop'); }
        };
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'probe_test_stop');
        $row=$pdo->query('SELECT * FROM hosting_frontend_activations')->fetch(PDO::FETCH_ASSOC);
        $context=SiteCritter\Native\FrontendActivationLedger::decode($row['context_json']);
        $receipt=SiteCritter\Native\FrontendActivationLedger::decode($row['receipt_json']);
        test_assert_same('armed',$row['phase']);
        $reader=new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.sitecritter.invalid');
        $req=frontend_activation_request();
        $identity=[(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],$receipt['generation'],
            hash('sha256',$row['context_json']),hash('sha256',$row['receipt_json'])];
        $evidence=$reader->currentArmedProbe($req,...$identity);
        test_assert_same($context['activation_id'],$evidence['activation_id']);
        test_assert_same($context['pins']['generation'],$evidence['frontend_generation']);
        test_assert_same($context['runtime_attempt_id'],$evidence['attempt_id']);
        test_assert_same('running',$evidence['activation_claim_status']);
        test_assert_same(0,$evidence['activation_lease_sequence']);
        test_assert_same($identity[4],$evidence['activation_context_sha256']);
        test_assert_same($identity[5],$evidence['activation_receipt_sha256']);
        test_assert_throws(static fn()=>$reader->currentActivated($req),RuntimeException::class,'admission_denied');
        require_once dirname(__DIR__,2).'/native/sql-bridge.php';
        $bridge=new SiteCritter\Native\NativeSqlBridge($pdo,'admission','panel.sitecritter.invalid',4,
            SiteCritter\Native\native_root_readiness($pdo),'activation-admission-v2');
        test_assert_throws(static fn()=>$bridge->dispatch(array_replace($req,['operation'=>'admit-activated'])),RuntimeException::class,'admission_denied');
        test_assert_throws(static fn()=>$bridge->dispatch(array_replace($req,['operation'=>'admit-armed-probe'])),RuntimeException::class,'native_sql');
        test_assert_same('held',$activation->deliveryStatus((int)$row['id']));
        test_assert_same($row,$pdo->query('SELECT * FROM hosting_frontend_activations')->fetch(PDO::FETCH_ASSOC));
        foreach ($identity as $slot=>$value) {
            $wrong=$identity;$wrong[$slot]=is_int($value)?$value+1:str_repeat('f',64);
            test_assert_throws(static fn()=>$reader->currentArmedProbe($req,...$wrong),RuntimeException::class,'armed_probe_denied');
        }
        test_assert_throws(static fn()=>$reader->currentArmedProbe(array_replace($req,['host'=>'foreign.invalid']),...$identity),RuntimeException::class);
        $pdo->exec("UPDATE services SET status='suspended'");
        test_assert_throws(static fn()=>$reader->currentArmedProbe($req,...$identity),RuntimeException::class);
    },
    'An accepted public row cannot be used as an armed private projection' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
        $row=$pdo->query('SELECT * FROM hosting_frontend_activations')->fetch(PDO::FETCH_ASSOC);
        $receipt=SiteCritter\Native\FrontendActivationLedger::decode($row['receipt_json']);
        $reader=new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.sitecritter.invalid');
        $request=frontend_activation_request();
        test_assert_same((int)$row['id'],$reader->currentActivated($request)['activation_id']);
        test_assert_throws(static fn()=>$reader->currentArmedProbe($request,(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],
            $receipt['generation'],$receipt['context_sha256'],hash('sha256',$row['receipt_json'])),RuntimeException::class,'admission_denied');
    },
    'Activation SQLite adapter preserves digit-bearing hashes across conditional acceptance insert and update' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
        $before=$pdo->query('SELECT * FROM hosting_admission_acceptance')->fetch(PDO::FETCH_ASSOC);
        $next=$before;$next['generation']=(int)$before['generation']+1;$next['hosts_sha256']=str_repeat('1',64);
        $q=$pdo->prepare('INSERT INTO hosting_admission_acceptance(service_id,customer_id,job_id,attempt_id,generation,target_fingerprint,hosts_sha256,intent_epoch)
            VALUES(:service_id,:customer_id,:job_id,:attempt_id,:generation,:target_fingerprint,:hosts_sha256,:intent_epoch)
            ON DUPLICATE KEY UPDATE generation=VALUES(generation),hosts_sha256=VALUES(hosts_sha256)');
        $q->execute($next);$after=$pdo->query('SELECT * FROM hosting_admission_acceptance')->fetch(PDO::FETCH_ASSOC);
        test_assert_same($next,$after);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_admission_acceptance')->fetchColumn());
        test_assert_same('held',$activation->deliveryStatus(1));
    },
    'Standalone activation entry refuses without loading native dependencies or host operations' => static function(): void {
        $child=proc_open([PHP_BINARY,dirname(__DIR__,2).'/native/frontend-activation.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($child));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(78,proc_close($child),$err);test_assert_same('',$out);
    },
    'Malformed foreign context version purpose generation or extra observation fields refuse activation' => static function(): void {
        foreach (['context_sha256','version','purpose','generation','extra','artifact_sha256'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$observer->observationTransform=static function(array $receipt) use($case): array {
                if ($case==='context_sha256') { $receipt[$case]=str_repeat('0',64); } elseif ($case==='version') { $receipt[$case]=true; } elseif ($case==='purpose') { $receipt[$case]='accepted'; }
                elseif ($case==='generation') { $receipt[$case]=8; } elseif ($case==='extra') { $receipt['accepted']=true; } else { $receipt[$case]=str_repeat('A',64); }return $receipt;
            };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        }
    },
    'Old server-set frontend generation cannot borrow a current activation receipt' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
        test_assert_throws(static fn()=>$activation->admit(frontend_activation_request(),'panel.control.invalid',8),RuntimeException::class,'activation_proof');
        test_assert_same(1,$activation->admit(frontend_activation_request(),'panel.control.invalid',9)['service_id']);
    },
    'Activation default refuses before ledger or status mutation' => static function(): void {
        [$app,$pdo,$observer,$job]=frontend_activation_fixture();
        test_assert_throws(static fn()=>(new SiteCritter\Native\FrontendActivation($app))->run($job),RuntimeException::class,'frontend_activation_unavailable');
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services')->fetchColumn());test_assert_same([],$app->messages->notifications);
    },
    'Paid raw hosting without its billing adapter refuses before frontend effects' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
        $pdo->exec("INSERT INTO service_events(service_id,event_type) VALUES(1,'raw_hosting_prepaid')");
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'raw_hosting_activation_billing_unavailable');
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services')->fetchColumn());
        test_assert_same(false,in_array('hold',$observer->events,true));
        test_assert_same(false,in_array('publish',$observer->events,true));
    },
    'An explicit raw plan with missing or duplicate paid admission never starts frontend effects' => static function(): void {
        foreach ([0,2] as $markers) {
            foreach ([false,true] as $clockAvailable) {
                [$app,$pdo,$observer,$job]=frontend_activation_fixture();
                $pdo->exec('UPDATE plans SET raw_hosting_pilot=1');
                for ($i=0;$i<$markers;$i++) {
                    $pdo->exec("INSERT INTO service_events(service_id,event_type) VALUES(1,'raw_hosting_prepaid')");
                }
                $clock = $clockAvailable ? new App\Services\RawHostingAvailabilityBilling() : null;
                $activation = new SiteCritter\Native\FrontendActivation($app,$observer,rawBilling:$clock);
                test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'one exact paid admission');
                test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
                test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services')->fetchColumn());
                test_assert_same([],array_values(array_intersect($observer->events,['inputs','hold','publish'])));
            }
        }
    },
    'Raw plan reclassification during a hold refuses progress before delivery can open' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
        $observer->hook=static function(string $stage) use($pdo): void {
            if ($stage==='hold') { $pdo->exec('UPDATE plans SET raw_hosting_pilot=1'); }
        };
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'one exact paid admission');
        test_assert_same('prepared',$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services')->fetchColumn());
        test_assert_true(!in_array('publish',$observer->events,true));
    },
    'Classification is rechecked at the final admission edge after a staged proof' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
        $observer->hook=static function(string $stage) use($pdo): void {
            if ($stage==='publish') { $pdo->exec('UPDATE plans SET raw_hosting_pilot=1'); }
        };
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'one exact paid admission');
        test_assert_same('proof-published',$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same('held',$activation->deliveryStatus(1));
        test_assert_same([], $app->messages->notifications);
    },
    'Wrong ledger engine metadata refuses before durable activation or effects' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$pdo->badEngine=true;
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'activation_requires_innodb');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());test_assert_same(false,in_array('hold',$observer->events,true));
    },
    'Supersession at prepared commit is rechecked before the first hold effect' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$observer->hook=static function(string $stage) use($pdo,$app,$job): void {
            if ($stage==='inputs') { $pdo->commitHook=static function() use($app,$job): void { $app->queue()->dispatch('service.frontend_publish',$job['payload']); }; }
        };
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same(false,in_array('hold',$observer->events,true));test_assert_same([],$app->messages->notifications);
    },
    'Real queued activation rotates actual epoch reproves conditional acceptance and notifies only completed exact claim' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$before=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences')->fetchColumn();
        $observer->hook=static function(string $stage) use($app,$pdo): void {
            if ($stage==='refresh'||$stage==='observe'||$stage==='publish') { test_assert_same('active',$pdo->query('SELECT status FROM services')->fetchColumn());test_assert_same([],$app->messages->notifications); }
        };
        $result=$activation->run($job);$id=$result['activation_id'];test_assert_same('accepted',$result['public_delivery']);
        test_assert_same($before+1,(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences')->fetchColumn());
        $context=SiteCritter\Native\FrontendActivationLedger::decode($pdo->query('SELECT context_json FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same($before,$context['payload']['intent_epoch']);test_assert_same($before+1,$context['epoch_after']);test_assert_same(10,$context['runtime_job_id']);test_assert_same(20,$context['runtime_attempt_id']);
        test_assert_same('completed',$pdo->query('SELECT status FROM jobs WHERE id='.(int)$job['id'])->fetchColumn());test_assert_same([],$app->messages->notifications);
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());test_assert_same('accepted',$activation->deliveryStatus($id));
        test_assert_same($id,$activation->admit(frontend_activation_request(),'panel.control.invalid',9)['activation_id']);
        $activation->releaseNotice($id);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        test_assert_throws(static fn()=>$activation->deliverNotice($id),RuntimeException::class,'activation_notice_unavailable');
        $sink=new ActivationFixtureNoticeSink();$activation->deliverNotice($id,$sink);test_assert_same(1,count($sink->sent));
        test_assert_throws(static fn()=>$activation->deliverNotice($id,$sink),RuntimeException::class,'activation_notice_reconciliation');test_assert_same(1,count($sink->sent));
    },
    'Activation phase failures remain held without automatic retry or active notice' => static function(): void {
        foreach (['hold','refresh','observe','publish'] as $fail) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$observer->hook=static function(string $stage) use($fail): void { if ($stage===$fail) { throw new RuntimeException('synthetic_crash_'.$fail); } };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same([],$app->messages->notifications);
            test_assert_same('held',$activation->deliveryStatus(1));test_assert_throws(static fn()=>$activation->admit(frontend_activation_request(),'panel.control.invalid',9),Throwable::class);
            $effects=count($observer->events);$observer->hook=null;test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_true(count($observer->events)<$effects+10);
        }
    },
    'Activation refuses foreign missing interrupted completed and superseded claims before root effects' => static function(): void {
        foreach (['missing','foreign','payload','interrupted','completed','newer','builder','origin'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
            if ($case==='missing') { unset($job['attempt_id']); }
            if ($case==='foreign') { $job['attempt_id']=20; }
            if ($case==='payload') { $job['payload']['intent_epoch']++; }
            if ($case==='interrupted') { $pdo->exec("UPDATE job_attempts SET status='interrupted' WHERE job_id=".(int)$job['id']); }
            if ($case==='completed') { $app->queue()->complete((int)$job['id'],(int)$job['attempt_id']); }
            if ($case==='newer') { $app->queue()->dispatch('service.frontend_publish',$job['payload']); }
            if ($case==='builder') { $pdo->exec('UPDATE websites SET builder_enrolled=1'); }
            if ($case==='origin') { $pdo->exec("UPDATE job_attempts SET status='interrupted' WHERE id=20"); }
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same(false,in_array('hold',$observer->events,true));test_assert_same([],$app->messages->notifications);
        }
    },
    'Post-transition epoch revocation and customer or route rebinding deny result publication' => static function(): void {
        foreach (['epoch','customer','domain','delete','suspend','newer'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$observer->hook=static function(string $stage) use($case,$pdo,$app,$job): void {
                if ($stage!=='observe') { return; }
                if ($case==='epoch') { $pdo->exec('UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1'); }
                if ($case==='customer') { $pdo->exec('UPDATE services SET customer_id=3'); }
                if ($case==='domain') { $pdo->exec("UPDATE domains SET domain_name='other.customer.invalid'"); }
                if ($case==='delete') { $pdo->exec('DELETE FROM services'); }
                if ($case==='suspend') { $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]); }
                if ($case==='newer') { $app->queue()->dispatch('service.frontend_publish',$job['payload']); }
            };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same([],$app->messages->notifications);test_assert_same('held',$activation->deliveryStatus(1));
        }
    },
    'Expiry missing evidence and profile drift refuse before acceptance and after completion' => static function(): void {
        foreach (['expire-observe','profile-publish','expire-complete','profile-complete'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
            if ($case==='expire-observe'||$case==='profile-publish') {
                $observer->hook=static function(string $stage,$observer) use($case): void { if ($case==='expire-observe'&&$stage==='observe') { $observer->expired=true; }if ($case==='profile-publish'&&$stage==='publish') { $observer->profileChanged=true; } };
                test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same([],$app->messages->notifications);
            } else {
                $activation->run($job);if ($case==='expire-complete') { $observer->expired=true; } else { $observer->profileChanged=true; }
                test_assert_same('held',$activation->deliveryStatus(1));test_assert_throws(static fn()=>$activation->admit(frontend_activation_request(),'panel.control.invalid',9),RuntimeException::class);
                test_assert_throws(static fn()=>$activation->releaseNotice(1),RuntimeException::class);
            }
        }
    },
    'Activated SQL admission cannot use FPM acceptance while ledger is only armed' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$checked=false;$observer->hook=static function(string $stage) use($pdo,&$checked): void {
            if ($stage!=='publish') { return; }$reader=new SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid');
            test_assert_same(1,$reader->current(frontend_activation_request())['service_id']);
            test_assert_throws(static fn()=>$reader->currentActivated(frontend_activation_request()),RuntimeException::class);$checked=true;
        };
        $activation->run($job);test_assert_same(true,$checked);
    },
    'Synthetic uncertain SQL commit preserves durable ledger but never replays or announces' => static function(): void {
        foreach (['prepared','active-held','armed','accepted'] as $phase) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$observer->hook=static function(string $stage) use($pdo,$phase): void {
                $row=$pdo->query('SELECT phase FROM hosting_frontend_activations ORDER BY id DESC LIMIT 1')->fetchColumn();
                $previous=['prepared'=>false,'active-held'=>'prepared','armed'=>'reproved','accepted'=>'proof-published'][$phase];
                if (($phase==='prepared'&&$stage==='inputs')||($row===$previous&&$stage==='available')) { $pdo->uncertainCommit=true; }
            };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);$observer->hook=null;
            test_assert_same([],$app->messages->notifications);$events=count($observer->events);test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_true(count($observer->events)<$events+10);
        }
    },
    'Supersession between postcheck and exact queue completion records no success notice' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$armed=false;
        $observer->hook=static function(string $stage) use($pdo,$app,&$armed): void {
            if ($armed||$stage!=='current'||$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn()!=='accepted') { return; }
            $armed=true;$pdo->commitHook=static function() use($app): void { $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]); };
        };
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same('completed',$pdo->query('SELECT status FROM jobs WHERE id='.(int)$job['id'])->fetchColumn());
        test_assert_same([],$app->messages->notifications);test_assert_same('held',$activation->deliveryStatus(1));
    },
    'Claim retry after uncertain effects cannot adopt a prior activation or approval' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$observer->hook=static function(string $stage): void { if ($stage==='hold') { throw new RuntimeException('synthetic_hold_unknown'); } };
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);$observer->hook=null;
        test_assert_true($app->queue()->fail((int)$job['id'],'Synthetic unknown effect',true,(int)$job['attempt_id']));$pdo->exec("UPDATE jobs SET available_at='2000-01-01'");$retry=$app->queue()->claimNext('synthetic-new-attempt');
        test_assert_true($retry['attempt_id']!==$job['attempt_id']);test_assert_throws(static fn()=>$activation->run($retry),RuntimeException::class,'activation_reconciliation_required');test_assert_same([],$app->messages->notifications);
    },
    'Exact FPM SQL acceptance deletion or replacement blocks activation result and notice' => static function(): void {
        foreach (['delete','replace','floor'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$observer->hook=static function(string $stage) use($pdo,$case): void {
                if ($stage!=='publish') { return; }
                if ($case==='delete') { $pdo->exec('DELETE FROM hosting_admission_acceptance'); }
                if ($case==='replace') { $pdo->exec('UPDATE hosting_admission_acceptance SET generation=generation+1; UPDATE hosting_admission_fences SET generation_floor=generation_floor+1'); }
                if ($case==='floor') { $pdo->exec('UPDATE hosting_admission_fences SET generation_floor=generation_floor+1'); }
            };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        }
    },
    'Dedicated activation outbox suppresses queued notice after revoke expiry or FPM acceptance loss' => static function(): void {
        foreach (['epoch','expiry','fpm'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$sink=new ActivationFixtureNoticeSink();
            if ($case==='epoch') { $pdo->exec('UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1'); }
            if ($case==='expiry') { $observer->expired=true; }
            if ($case==='fpm') { $pdo->exec('DELETE FROM hosting_admission_acceptance'); }
            test_assert_throws(static fn()=>$activation->deliverNotice(1,$sink),RuntimeException::class);test_assert_same([],$sink->sent);test_assert_same([],$app->messages->notifications);
        }
    },
    'Persisted notice identities types event and extra fields cannot reroute a guarded delivery' => static function(): void {
        foreach (['customer_id','service_id','activation_id','job_id','attempt_id','intent_epoch','event','extra','typed'] as $case) {
            [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$sink=new ActivationFixtureNoticeSink();
            $notice=SiteCritter\Native\FrontendActivationLedger::decode($pdo->query('SELECT payload_json FROM hosting_frontend_activation_notices')->fetchColumn());
            if ($case==='event') { $notice['event']='other.event'; } elseif ($case==='extra') { $notice['extra']='foreign'; } elseif ($case==='typed') { $notice['customer_id']=(string)$notice['customer_id']; } else { $notice[$case]=999; }
            $q=$pdo->prepare('UPDATE hosting_frontend_activation_notices SET payload_json=:payload');$q->execute(['payload'=>SiteCritter\Native\FrontendActivationLedger::json($notice)]);
            test_assert_throws(static fn()=>$activation->deliverNotice(1,$sink),RuntimeException::class,'activation_notice_binding');test_assert_same([],$sink->sent);
        }
    },
    'Unknown notice send stays sending and cannot be replayed automatically' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);$sink=new ActivationFixtureNoticeSink();$sink->hook=static function(): void { throw new RuntimeException('synthetic_send_uncertain'); };
        test_assert_throws(static fn()=>$activation->deliverNotice(1,$sink),RuntimeException::class,'synthetic_send_uncertain');test_assert_same('sending',$pdo->query('SELECT status FROM hosting_frontend_activation_notices')->fetchColumn());
        $sink->hook=null;test_assert_throws(static fn()=>$activation->deliverNotice(1,$sink),RuntimeException::class,'activation_notice_reconciliation');test_assert_same([],$sink->sent);
    },
    'Global domain mutation revokes completed activation without automatic active recovery or renewal' => static function(): void {
        [$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();$activation->run($job);
        $pdo->exec("INSERT INTO domains VALUES(2,'foreign.other.invalid',3,4,'dns_ready',1); DELETE FROM domains WHERE id=2");
        test_assert_same('held',$activation->deliveryStatus(1));test_assert_throws(static fn()=>$activation->admit(frontend_activation_request(),'panel.control.invalid',9),RuntimeException::class);
        test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);
    },
];
