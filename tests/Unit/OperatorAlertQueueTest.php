<?php

declare(strict_types=1);

use App\Services\OperatorAlertConflict;
use Tests\Support\OperatorAlertQueueFixture;
use Tests\Support\OperatorAlertQueuePdo;

require_once dirname(__DIR__).'/Support/OperatorAlertQueueFixture.php';

/** Snapshot only synthetic SQL state; never print authored source content in test names/logs. */
function operator_alert_queue_test_state(OperatorAlertQueueFixture $f):array
{
    $tables=$f->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND (name LIKE 'operator_alert%' OR name='audit_logs') ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    $state=[];foreach($tables as $table){$state[$table]=$f->rows($table);}return $state;
}
function operator_alert_queue_assert_private(array $value):void
{
    $json=json_encode($value,JSON_THROW_ON_ERROR);
    foreach(['PRIVATE','owner@example.invalid','delegate@example.invalid','SQLSTATE','password=','Bearer '] as $secret) {
        test_assert_true(!str_contains($json,$secret),'Unexpected private diagnostic value in the projected record.');
    }
}
function operator_alert_queue_test_act(OperatorAlertQueueFixture $f,string $action,int $id=100,int $actor=1,?string $reason=null,bool $confirmed=true):array
{
    $row=$f->service()->detail($actor,$id)['alert'];
    return $f->service()->act($actor,$id,$action,$row['revision'],$row['fingerprint'],$reason,$confirmed);
}
return [
    'Recorded alert queue reads require current direct active admin plus owner or delegated full-panel authority' => static function():void {
        $f=new OperatorAlertQueueFixture();try{
            test_assert_count(4,$f->service()->listing(1)['alerts']);test_assert_count(4,$f->service()->listing(2)['alerts']);
            foreach([3,4,5,6,999] as $actor){test_assert_throws(fn()=>$f->service()->listing($actor),DomainException::class);test_assert_throws(fn()=>$f->service()->detail($actor,100),DomainException::class);}
            foreach(['customer_support_session','admin_customer_preview'] as $key){$_SESSION[$key]=[];test_assert_throws(fn()=>$f->service()->listing(1),DomainException::class);unset($_SESSION[$key]);}
            $f->pdo->exec('DELETE FROM user_roles WHERE user_id=1');test_assert_throws(fn()=>$f->service()->listing(1),DomainException::class);
            $f->pdo->exec('INSERT INTO user_roles VALUES(1,1);DELETE FROM platform_super_admin_grants WHERE user_id=2');test_assert_throws(fn()=>$f->service()->listing(2),DomainException::class);
        }finally{$f->close();}
    },
    'Recorded alert projections withhold historical secrets while preserving independently safe structural correlation' => static function():void {
        $f=new OperatorAlertQueueFixture();try{
            $before=operator_alert_queue_test_state($f);$listing=$f->service()->listing(1);operator_alert_queue_assert_private($listing);
            foreach([100,101,102,103] as $id){$detail=$f->service()->detail(1,$id);operator_alert_queue_assert_private($detail);$row=$detail['alert'];
                foreach(['title','message','context','context_json','acknowledged_by_name'] as $raw){test_assert_true(!array_key_exists($raw,$row));}
                test_assert_true(preg_match('/^[a-f0-9]{64}$/D',$row['fingerprint'])===1);test_assert_same(0,$row['revision']);test_assert_same([],$detail['history']);
            }
            $known=$f->service()->detail(1,100)['alert'];test_assert_same('job_queue',$known['source']);test_assert_same(10,$known['jobId']);test_assert_same(true,$known['jobAvailable']);
            $unknown=$f->service()->detail(1,101)['alert'];test_assert_same('other',$unknown['source']);
            $missing=$f->service()->detail(1,102)['alert'];test_assert_same(999,$missing['jobId']);test_assert_same(false,$missing['jobAvailable']);
            test_assert_same($before,operator_alert_queue_test_state($f));
        }finally{$f->close();}
    },
    'Additional Stripe payments show a fixed action hint without exposing either payment reference' => static function():void {
        $f = new OperatorAlertQueueFixture();
        try {
            $f->insertAlert(200, 'open', 'warning', 'billing_stripe_reconciliation', null);
            $statement = $f->pdo->prepare('UPDATE operator_alerts SET context_json = ? WHERE id = 200');
            $statement->execute(['{"settled_session":"cs_PRIVATE_ORIGINAL","additional_session":"cs_PRIVATE_EXTRA"}']);
            $detail = $f->service()->detail(1, 200);
            test_assert_same('other', $detail['alert']['source']);
            test_assert_same('An additional Stripe payment needs reconciliation. A super admin can match this alert ID in the audit log.', $detail['alert']['summary']);
            operator_alert_queue_assert_private($detail);
        } finally {
            $f->close();
        }
    },
    'Recorded alert queue bounds huge malformed and secret-bearing context without reading job payloads into its output' => static function():void {
        $f=new OperatorAlertQueueFixture();try{
            $q=$f->pdo->prepare('UPDATE operator_alerts SET context_json=?,title=?,message=? WHERE id=100');
            foreach(['{',json_encode(['job_id'=>['nested'=>'PRIVATE_CONTEXT_SECRET'],'attempt_id'=>'PRIVATE_CONTEXT_SECRET']),str_repeat('PRIVATE_CONTEXT_SECRET',150000)] as $context){
                $q->execute([$context,'PRIVATE_TITLE_SECRET','PRIVATE_MESSAGE_SECRET']);$row=$f->service()->detail(1,100);operator_alert_queue_assert_private($row);
                test_assert_same(10,$row['alert']['jobId']);test_assert_same(true,$row['alert']['jobAvailable']);
            }
            $f->pdo->exec("UPDATE operator_alerts SET severity='PRIVATE_SEVERITY',source='PRIVATE_SOURCE' WHERE id=100");
            $row=$f->service()->detail(1,100)['alert'];test_assert_same('unknown',$row['severity']);test_assert_same('other',$row['source']);operator_alert_queue_assert_private($row);
        }finally{$f->close();}
    },
    'Recorded alert queue filters precede bounded pagination so old open alerts are not hidden by newer reviewed rows' => static function():void {
        $f=new OperatorAlertQueueFixture();try{
            for($id=200;$id<230;++$id){$f->insertAlert($id,'acknowledged','info','job_queue',10);}
            $s=$f->service();$open=$s->listing(1,['state'=>'open']);test_assert_same([103,101,100],array_column($open['alerts'],'id'));
            $all=$s->listing(1,['state'=>'all']);test_assert_count(25,$all['alerts']);test_assert_same(205,$all['nextBefore']);
            $older=$s->listing(1,['state'=>'all'],205);test_assert_same([204,203,202,201,200,103,102,101,100],array_column($older['alerts'],'id'));test_assert_same(null,$older['nextBefore']);
            test_assert_same([101],array_column($s->listing(1,['source'=>'other'])['alerts'],'id'));
            test_assert_same([101],array_column($s->listing(1,['severity'=>'critical'])['alerts'],'id'));
            test_assert_same([102],array_column($s->listing(1,['number'=>'999'])['alerts'],'id'));
            test_assert_same([100],array_column($s->listing(1,['number'=>'100'])['alerts'],'id'));
            test_assert_true(!in_array(102,array_column($s->listing(1,['since'=>'7d'])['alerts'],'id'),true));
            foreach([['state'=>['open']],['state'=>'pending'],['severity'=>'fatal'],['source'=>'PRIVATE'],['number'=>'0100'],['number'=>'+1'],['number'=>str_repeat('9',30)],['since'=>'yesterday']] as $filters){test_assert_throws(fn()=>$s->listing(1,$filters),InvalidArgumentException::class);}
            test_assert_throws(fn()=>$s->listing(1,[],0),InvalidArgumentException::class);
        }finally{$f->close();}
    },
    'Newer queue pages use the nearest filtered IDs even when a decision removes the boundary' => static function (): void {
        $fixture = new OperatorAlertQueueFixture();
        try {
            for ($id = 401; $id <= 520; ++$id) {
                $fixture->insertAlert($id, 'open', $id % 2 === 0 ? 'error' : 'warning');
            }
            $service = $fixture->service();
            $filters = ['state'=>'open', 'severity'=>'error', 'source'=>'job:service.provision', 'number'=>'10'];
            $first = $service->listing(1, $filters);
            $second = $service->listing(1, $filters, $first['nextBefore']);
            $last = $service->listing(1, $filters, $second['nextBefore']);
            test_assert_same(null, $first['previousBefore']);
            test_assert_same(null, $second['previousBefore']);
            test_assert_same(472, $last['previousBefore']);
            test_assert_same(null, $last['nextBefore']);
            test_assert_same($second, $service->listing(1, $filters, $last['previousBefore']));

            operator_alert_queue_test_act($fixture, 'acknowledge', 422);
            $state = operator_alert_queue_test_state($fixture);
            $changed = $service->listing(1, $filters, 422);
            test_assert_same(474, $changed['previousBefore']);
            $detail = $service->detail(1, 420, $filters, 422);
            test_assert_same(['id'=>424, 'before'=>474], $detail['navigation']['newer']);
            $adjacent = $service->listing(1, $filters, $changed['previousBefore']);
            test_assert_same(range(472, 424, -2), array_column($adjacent['alerts'], 'id'));
            test_assert_same($changed['alerts'], $service->listing(1, $filters, $adjacent['nextBefore'])['alerts']);
            test_assert_same($state, operator_alert_queue_test_state($fixture));
        } finally {
            $fixture->close();
        }
    },
    'Recorded alert acknowledgement resolution and reopen preserve first legacy acknowledgement and structured history' => static function():void {
        $f=new OperatorAlertQueueFixture();try{
            $a=operator_alert_queue_test_act($f,'acknowledge');test_assert_same('acknowledged',$a['status']);test_assert_same(1,$a['revision']);
            $first=$f->pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=100')->fetch(PDO::FETCH_ASSOC);
            $resolved=operator_alert_queue_test_act($f,'resolve',100,2,'fixed');test_assert_same('resolved',$resolved['status']);test_assert_same('fixed',$resolved['resolutionCode']);test_assert_same(2,$resolved['revision']);
            test_assert_same('acknowledged',$f->pdo->query('SELECT status FROM operator_alerts WHERE id=100')->fetchColumn());
            $reopened=operator_alert_queue_test_act($f,'reopen',100,1,'needs_review');test_assert_same('open',$reopened['status']);test_assert_same(3,$reopened['revision']);
            test_assert_same('open',$f->pdo->query('SELECT status FROM operator_alerts WHERE id=100')->fetchColumn());
            operator_alert_queue_test_act($f,'acknowledge',100,2);
            test_assert_same($first,$f->pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=100')->fetch(PDO::FETCH_ASSOC));
            $detail=$f->service()->detail(1,100);test_assert_same(['acknowledge','reopen','resolve','acknowledge'],array_column($detail['history'],'action'));
            test_assert_same(['acknowledged','open','resolved','acknowledged'],array_column($detail['history'],'toState'));operator_alert_queue_assert_private($detail);
            $old=$f->pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=102')->fetch(PDO::FETCH_ASSOC);
            operator_alert_queue_test_act($f,'resolve',102,2,'no_action');operator_alert_queue_test_act($f,'reopen',102,2,'needs_review');operator_alert_queue_test_act($f,'acknowledge',102,2);
            test_assert_same($old,$f->pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=102')->fetch(PDO::FETCH_ASSOC));
        }finally{$f->close();}
    },
    'Recorded alert actions reject missing confirmation invalid transitions reasons and stale source receipts without writes' => static function():void {
        $f=new OperatorAlertQueueFixture();try{
            $s=$f->service();$a=$s->detail(1,100)['alert'];$before=operator_alert_queue_test_state($f);
            foreach([['resolve','fixed',false],['resolve','PRIVATE_NOTE',true],['reopen','needs_review',true],['acknowledge','fixed',true],['delete',null,true]] as [$action,$reason,$confirmed]){
                test_assert_throws(fn()=>$s->act(1,100,$action,0,$a['fingerprint'],$reason,$confirmed),InvalidArgumentException::class);
            }
            test_assert_throws(fn()=>$s->act(1,100,'acknowledge',1,$a['fingerprint'],null,true),OperatorAlertConflict::class);
            test_assert_throws(fn()=>$s->act(1,100,'acknowledge',0,str_repeat('f',64),null,true),OperatorAlertConflict::class);
            test_assert_same($before,operator_alert_queue_test_state($f));
            $f->pdo->exec("UPDATE operator_alerts SET status='acknowledged',acknowledged_at='2026-12-02 01:00:00',acknowledged_by_user_id=2 WHERE id=100");$drift=operator_alert_queue_test_state($f);
            test_assert_throws(fn()=>$s->act(1,100,'acknowledge',0,$a['fingerprint'],null,true),OperatorAlertConflict::class);test_assert_same($drift,operator_alert_queue_test_state($f));
            $fresh=$s->detail(1,100)['alert'];test_assert_same('acknowledged',$fresh['status']);test_assert_true($fresh['fingerprint']!==$a['fingerprint']);
            test_assert_throws(fn()=>$s->detail(1,999),DomainException::class);
        }finally{$f->close();}
    },
    'Recorded alert bound replays do not duplicate decisions and stale legacy drift cannot produce a false success receipt' => static function():void {
        $f=new OperatorAlertQueueFixture();try{
            $s=$f->service();$a=$s->detail(1,100)['alert'];$receipt=$s->act(1,100,'acknowledge',0,$a['fingerprint'],null,true);$before=operator_alert_queue_test_state($f);
            test_assert_same($receipt,$s->act(1,100,'acknowledge',0,$a['fingerprint'],null,true));test_assert_same($before,operator_alert_queue_test_state($f));
            test_assert_throws(fn()=>$s->act(2,100,'acknowledge',0,$a['fingerprint'],null,true),OperatorAlertConflict::class);
            $f->pdo->exec("UPDATE operator_alerts SET acknowledged_at='2026-12-02 02:00:00' WHERE id=100");$drift=operator_alert_queue_test_state($f);
            test_assert_throws(fn()=>$s->act(1,100,'acknowledge',0,$a['fingerprint'],null,true),OperatorAlertConflict::class);test_assert_same($drift,operator_alert_queue_test_state($f));
        }finally{$f->close();}
    },
    'Recorded alert mutation refreshes authority and cannot retain revoked delegate or owner role access' => static function():void {
        foreach(['DELETE FROM user_roles WHERE user_id=1','UPDATE users SET is_active=0 WHERE id=1','UPDATE platform_owner SET user_id=2 WHERE singleton=1'] as $change){
            $f=new OperatorAlertQueueFixture();try{$a=$f->service()->detail(1,100)['alert'];$before=operator_alert_queue_test_state($f);$f->pdo->exec($change);test_assert_throws(fn()=>$f->service()->act(1,100,'acknowledge',0,$a['fingerprint'],null,true),DomainException::class);test_assert_same($before,operator_alert_queue_test_state($f));}finally{$f->close();}
        }
        $f=new OperatorAlertQueueFixture();try{$a=$f->service()->detail(2,100)['alert'];$f->pdo->exec('DELETE FROM platform_super_admin_grants WHERE user_id=2');$before=operator_alert_queue_test_state($f);test_assert_throws(fn()=>$f->service()->act(2,100,'acknowledge',0,$a['fingerprint'],null,true),DomainException::class);test_assert_same($before,operator_alert_queue_test_state($f));}finally{$f->close();}
    },
    'Recorded alert audit failure rolls back status first-ack head history and audit together' => static function():void {
        $f=new OperatorAlertQueueFixture();try{$a=$f->service()->detail(1,100)['alert'];$before=operator_alert_queue_test_state($f);
            $f->pdo->exec("CREATE TRIGGER deny_alert_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'Synthetic audit fault'); END");
            test_assert_throws(fn()=>$f->service()->act(1,100,'acknowledge',0,$a['fingerprint'],null,true),PDOException::class);
            test_assert_same($before,operator_alert_queue_test_state($f));test_assert_true(!$f->pdo->inTransaction());
        }finally{$f->close();}
    },
    'Recorded alert begin and commit failures yield no false receipt and postcommit uncertainty supports only bound reconciliation' => static function():void {
        foreach(['begin','before','after'] as $fault){$f=new OperatorAlertQueueFixture();try{$a=$f->service()->detail(1,100)['alert'];$before=operator_alert_queue_test_state($f);test_assert_true($f->pdo instanceof OperatorAlertQueuePdo);
            if($fault==='begin'){$f->pdo->beginFault=true;}else{$f->pdo->commitFault=$fault;}
            test_assert_throws(fn()=>$f->service()->act(1,100,'acknowledge',0,$a['fingerprint'],null,true),RuntimeException::class);
            $f->pdo->beginFault=false;test_assert_true(!$f->pdo->inTransaction());
            if($fault!=='after'){test_assert_same($before,operator_alert_queue_test_state($f));}
            else{$saved=operator_alert_queue_test_state($f);$receipt=$f->service()->act(1,100,'acknowledge',0,$a['fingerprint'],null,true);test_assert_same(1,$receipt['revision']);test_assert_same($saved,operator_alert_queue_test_state($f));}
        }finally{$f->close();}}
    },
];
