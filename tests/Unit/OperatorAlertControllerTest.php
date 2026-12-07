<?php

declare(strict_types=1);

use Tests\Support\OperatorAlertQueueFixture;
use Tests\Support\OperatorAlertQueuePdo;

require_once dirname(__DIR__).'/Support/OperatorAlertQueueFixture.php';

function alert_controller_xpath(string $html): DOMXPath
{
    $dom=new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html); return new DOMXPath($dom);
}

/** @return array<string,string> */
function alert_controller_receipt(string $html,string $action='acknowledge'): array
{
    $x=alert_controller_xpath($html);
    $forms=$x->query('//form[input[@name="action" and @value="'.$action.'"]]');
    test_assert_same(1,$forms->length);
    $fields=[];
    foreach($x->query('.//input[@type="hidden"]',$forms->item(0)) as $field) { $fields[$field->getAttribute('name')]=$field->getAttribute('value'); }
    return $fields;
}

/** @return array<mixed> */
function alert_controller_state(OperatorAlertQueueFixture $f): array
{
    return [$f->rows('operator_alerts'),$f->rows('operator_alert_triage_heads'),$f->rows('operator_alert_triage_events'),$f->rows('audit_logs')];
}

return [
    'error references require direct super-admin access and their capture flag, without any writes' => static function (): void {
        $journal=OperatorAlertQueueFixture::referenceFixture();
        $f=new OperatorAlertQueueFixture(requestJournalRoot:$journal['root']);
        try {
            $stored=file_get_contents($journal['file']);
            $before=alert_controller_state($f);
            $route='/admin/alerts';
            $query=['request_ref'=>strtoupper($journal['reference'])];
            [$status,,$html]=$f->dispatch('GET',$route);
            test_assert_same(200,$status);
            test_assert_true(str_contains($html,'Look up an error reference'));
            [$status,$headers,$html]=$f->dispatch('GET',$route,[],$query);
            test_assert_same(200,$status);
            test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            test_assert_same('no-referrer',$headers['Referrer-Policy']);
            test_assert_true(str_contains($html,'Database error'));
            test_assert_true(str_contains($html,'2026-12-07 08:00:00 UTC'));
            test_assert_true(!str_contains($html,'Recorded alerts'));
            test_assert_true(!str_contains($html,'requests.jsonl'));
            [$status,,$html]=$f->dispatch('GET',$route,[],['request_ref'=>str_repeat('b',24)]);
            test_assert_same(404,$status);
            test_assert_true(str_contains($html,'Reference not found'));
            [$status,,$html]=$f->dispatch('GET',$route,[],['request_ref'=>['PRIVATE_INPUT']]);
            test_assert_same(422,$status);
            test_assert_true(!str_contains($html,'PRIVATE_INPUT'));
            foreach ([3,4,5,6] as $actor) {
                $f->actor=$actor;
                [$status,,$html]=$f->dispatch('GET',$route,[],$query);
                test_assert_true($status!==200);
                test_assert_true(!str_contains($html,'Database error'));
            }
            $f->actor=1;
            $_SESSION['admin_customer_preview']=true;
            [$status,,$html]=$f->dispatch('GET',$route,[],$query);
            test_assert_same(403,$status);
            test_assert_true(!str_contains($html,'Database error'));
            unset($_SESSION['admin_customer_preview']);
            test_assert_same($stored,file_get_contents($journal['file']));
            test_assert_same($before,alert_controller_state($f));
            file_put_contents($journal['file'],'{"corrupt":"PRIVATE_RAW"}'."\n");
            [$status,,$html]=$f->dispatch('GET',$route,[],$query);
            test_assert_same(503,$status);
            test_assert_true(!str_contains($html,'PRIVATE_RAW'));
        } finally {
            $f->close();
            OperatorAlertQueueFixture::closeReferenceFixture($journal['root'],$journal['file']);
        }
        $disabled=new OperatorAlertQueueFixture();
        try {
            [$status,,$html]=$disabled->dispatch('GET','/admin/alerts');
            test_assert_same(200,$status);
            test_assert_true(!str_contains($html,'Look up an error reference'));
            [$status]=$disabled->dispatch('GET','/admin/alerts',[],['request_ref'=>'']);
            test_assert_same(404,$status);
        } finally {$disabled->close();}
    },
    'operator queue and details read safe bounded projections without writing triage or leaking source records' => static function():void {
        $f=new OperatorAlertQueueFixture();
        try {
            $before=alert_controller_state($f);
            [$status,$headers,$html]=$f->dispatch('GET','/admin/alerts');
            test_assert_same(200,$status); test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            test_assert_true(str_contains($html,'Recorded alerts')); test_assert_true(str_contains($html,'/admin/alerts/100'));
            foreach([100,101,102,103] as $id) {
                [$status,$headers,$html]=$f->dispatch('GET','/admin/alerts/'.$id);
                test_assert_same(200,$status);test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
                $content=alert_controller_xpath($html)->query('//*[contains(concat(" ",normalize-space(@class)," ")," operator-alerts ")]')->item(0)->textContent;
                foreach(['PRIVATE_','unknown PRIVATE_SOURCE','Job #10 failed permanently','owner@example.invalid','Synthetic owner'] as $secret) { test_assert_true(!str_contains($content,$secret),$secret); }
            }
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/102');
            test_assert_true(str_contains($html,'Related job #999 is no longer available'));
            test_assert_true(!str_contains($html,'href="/admin/jobs/999"'));
            test_assert_same($before,alert_controller_state($f));
        } finally {$f->close();}
    },
    'legacy acknowledgement opens a fresh review and query-only mutation receipts never grant an action' => static function():void {
        $f=new OperatorAlertQueueFixture();
        try {
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100');$receipt=alert_controller_receipt($html);$before=alert_controller_state($f);
            [$status,$headers]=$f->dispatch('POST','/admin/alerts/100/acknowledge',['_csrf'=>'operator-alert-queue-fixture'],$receipt);
            test_assert_same(303,$status);test_assert_same('/admin/alerts/100',$headers['Location']);
            test_assert_same($before,alert_controller_state($f));
            [$status]=$f->dispatch('POST','/admin/alerts/100/triage',['_csrf'=>'operator-alert-queue-fixture'],$receipt);
            test_assert_same(422,$status);test_assert_same($before,alert_controller_state($f));
            [$status]=$f->dispatch('POST','/admin/alerts/100/triage',array_diff_key($receipt,['_csrf'=>true]),['_csrf'=>'operator-alert-queue-fixture']);
            test_assert_same(403,$status);test_assert_same($before,alert_controller_state($f));
        } finally {$f->close();}
    },
    'acknowledge resolve and reopen use explicit structured confirmations and preserve filtered return context' => static function():void {
        $f=new OperatorAlertQueueFixture();
        try {
            $query=['state'=>'open','severity'=>'error','source'=>'job_queue','number'=>'10','since'=>'all','before'=>'150'];
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100',[],$query);$ack=alert_controller_receipt($html);
            [$status,$headers]=$f->dispatch('POST','/admin/alerts/100/triage',$ack,['return'=>'https://elsewhere.invalid']);
            test_assert_same(303,$status);test_assert_same('/admin/alerts/100?state=open&severity=error&source=job_queue&number=10&before=150',$headers['Location']);
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100',[],$query);$resolve=alert_controller_receipt($html,'resolve');
            [$status,,$html]=$f->dispatch('POST','/admin/alerts/100/triage',$resolve+['reason'=>'fixed'],['confirm'=>'1']);
            test_assert_same(422,$status);test_assert_same(1,count($f->rows('operator_alert_triage_events')));
            test_assert_same(1,alert_controller_xpath($html)->query('//option[@value="fixed" and @selected]')->length);
            [$status]=$f->dispatch('POST','/admin/alerts/100/triage',$resolve+['reason'=>'fixed','confirm'=>'1']);
            test_assert_same(303,$status);
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100',[],$query);$reopen=alert_controller_receipt($html,'reopen');
            [$status]=$f->dispatch('POST','/admin/alerts/100/triage',$reopen+['confirm'=>'1']);
            test_assert_same(303,$status);
            test_assert_same(['acknowledge','resolve','reopen'],array_column($f->rows('operator_alert_triage_events'),'action'));
            test_assert_same('open',$f->rows('operator_alert_triage_heads')[0]['state']);
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100',[],$query);
            test_assert_true(str_contains($html,'href="/admin/alerts?state=open&amp;severity=error&amp;source=job_queue&amp;number=10&amp;before=150"'));
        } finally {$f->close();}
    },
    'stale decisions retain only enumerated intent and have no active retry form' => static function():void {
        $f=new OperatorAlertQueueFixture();
        try {
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100');$resolve=alert_controller_receipt($html,'resolve');
            $detail=$f->service()->detail(1,100);$a=$detail['alert'];
            $f->service()->act(1,100,'acknowledge',$a['revision'],$a['fingerprint'],null,false);
            [$status,,$html]=$f->dispatch('POST','/admin/alerts/100/triage',$resolve+['reason'=>'superseded','confirm'=>'1','note'=>'PRIVATE_NOTE']);
            test_assert_same(409,$status);test_assert_same(1,count($f->rows('operator_alert_triage_events')));
            $x=alert_controller_xpath($html);
            test_assert_same(0,$x->query('//form[@data-alert-decision]')->length);
            test_assert_true(str_contains($html,'Your selected decision'));test_assert_true(str_contains($html,'Superseded'));
            test_assert_true(!str_contains($html,'PRIVATE_NOTE'));test_assert_true(str_contains($html,'Open a fresh alert copy'));
        } finally {$f->close();}
    },
    'a committed unknown decision shows saved state separately and never retries automatically' => static function():void {
        $f=new OperatorAlertQueueFixture();
        try {
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100');$resolve=alert_controller_receipt($html,'resolve');
            if(!$f->pdo instanceof OperatorAlertQueuePdo) {throw new RuntimeException('Expected outcome-capable fixture.');}
            $f->pdo->commitFault='after';
            [$status,,$html]=$f->dispatch('POST','/admin/alerts/100/triage',$resolve+['reason'=>'no_action','confirm'=>'1']);
            test_assert_same(503,$status);
            test_assert_same('resolved',$f->rows('operator_alert_triage_heads')[0]['state']);
            test_assert_same(1,count($f->rows('operator_alert_triage_events')));
            test_assert_same(0,alert_controller_xpath($html)->query('//form[@data-alert-decision]')->length);
            test_assert_true(str_contains($html,'No action needed'));test_assert_true(str_contains($html,'outcome could not be confirmed'));
            test_assert_true(!str_contains($html,'Synthetic unconfirmed'));
        } finally {$f->close();}
    },
    'alert reads and mutations require a direct current active admin with full panel authority' => static function():void {
        $f=new OperatorAlertQueueFixture();
        try {
            [$status,,$html]=$f->dispatch('GET','/admin/alerts/100');$receipt=alert_controller_receipt($html);$before=alert_controller_state($f);
            foreach([null,3,4,5,6] as $actor) {
                $f->actor=$actor;
                foreach([['GET','/admin/alerts'],['GET','/admin/alerts/100'],['POST','/admin/alerts/100/triage']] as [$method,$path]) {
                    [$status,$headers,$body]=$f->dispatch($method,$path,$method==='POST'?$receipt:[]);
                    test_assert_same(403,$status);test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
                    test_assert_true(!str_contains($body,'Current recorded state'));
                }
            }
            $f->actor=2;[$status]=$f->dispatch('GET','/admin/alerts');test_assert_same(200,$status);
            $_SESSION['customer_support_session']=['grant_id'=>1];
            [$status]=$f->dispatch('GET','/admin/alerts');test_assert_same(403,$status);unset($_SESSION['customer_support_session']);
            $_SESSION['admin_customer_preview']=true;
            [$status]=$f->dispatch('POST','/admin/alerts/100/triage',$receipt);test_assert_same(403,$status);unset($_SESSION['admin_customer_preview']);
            $f->pdo->exec('DELETE FROM platform_super_admin_grants WHERE user_id=2');
            [$status]=$f->dispatch('GET','/admin/alerts');test_assert_same(403,$status);
            test_assert_same($before,alert_controller_state($f));
        } finally {$f->close();}
    },
];
