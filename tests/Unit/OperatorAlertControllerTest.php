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
    'web release checks stay private and missing request evidence leaves alert triage usable' => static function (): void {
        $route = '/admin/alerts';
        foreach (['https://test.sitecritter.com.example.invalid', 'https://sitecritter.com', 'http://test.sitecritter.com'] as $url) {
            $f = new OperatorAlertQueueFixture(appUrl: $url);
            try {
                [$status, , $page] = $f->dispatch('GET', $route, [], ['web_request' => '1'], ['HTTP_HOST' => 'test.sitecritter.com']);
                test_assert_same(200, $status);
                test_assert_true(!str_contains($page, 'Check the web release'));
            } finally {
                $f->close();
            }
        }

        $f = new OperatorAlertQueueFixture(appUrl: 'https://test.sitecritter.com/');
        try {
            $before = alert_controller_state($f);
            foreach ([1, 2] as $actor) {
                $f->actor = $actor;
                [$status, $headers, $page] = $f->dispatch('GET', $route);
                test_assert_same(200, $status);
                test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
                test_assert_same('no-referrer', $headers['Referrer-Policy']);
                test_assert_true(str_contains($page, 'Check the web release'));
                // The test runner intentionally never loads the front controller.
                test_assert_true(str_contains($page, 'serving release couldn’t be identified'));
                test_assert_true(!str_contains($page, 'web-request-receipt'));
                test_assert_true(str_contains($page, 'Apply filters'));
            }
            foreach ([3, 4, 5, 6] as $actor) {
                $f->actor = $actor;
                [$status, , $page] = $f->dispatch('GET', $route);
                test_assert_same(403, $status);
                test_assert_true(!str_contains($page, 'Check the web release'));
            }
            $f->actor = 1;
            foreach (['customer_support_session', 'admin_customer_preview'] as $context) {
                $_SESSION[$context] = true;
                [$status, , $page] = $f->dispatch('GET', $route);
                unset($_SESSION[$context]);
                test_assert_same(403, $status);
                test_assert_true(!str_contains($page, 'Check the web release'));
            }
            test_assert_same($before, alert_controller_state($f));
        } finally {
            $f->close();
        }
    },
    'operator alerts distinguish error source coverage without revealing or changing evidence' => static function (): void {
        $route = '/admin/alerts';
        $disabled = new OperatorAlertQueueFixture();
        try {
            [$status, , $page] = $disabled->dispatch('GET', $route);
            test_assert_same(200, $status);
            test_assert_true(str_contains($page, 'Capture is off.'));
            test_assert_true(!str_contains($page, 'Look up an error reference'));
        } finally {
            $disabled->close();
        }

        $journal = OperatorAlertQueueFixture::referenceFixture();
        $f = new OperatorAlertQueueFixture(requestJournalRoot: $journal['root']);
        try {
            $before = alert_controller_state($f);
            foreach (['' => 'No errors in the current saved log.', 'incomplete' => 'Saved error log unavailable.'] as $contents => $label) {
                file_put_contents($journal['file'], $contents);
                [$status, $headers, $page] = $f->dispatch('GET', $route);
                test_assert_same(200, $status);
                test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
                test_assert_true(str_contains($page, $label));
                test_assert_same($contents, file_get_contents($journal['file']));
            }
            file_put_contents($journal['file'], '');
            $ref = (new \App\Services\PlatformFailureJournal($journal['root']))->record(new RuntimeException('PRIVATE_EXCEPTION'));
            test_assert_true(is_string($ref));
            $saved = file_get_contents($journal['file']);
            [$status, , $page] = $f->dispatch('GET', $route);
            test_assert_same(200, $status);
            foreach (['Current log contains saved errors.', '/admin/jobs?job_status=failed', 'A failure the worker could not save',
                'Runtime coverage not verified here.'] as $label) {
                test_assert_true(str_contains($page, $label));
            }
            foreach ([$ref, 'PRIVATE_EXCEPTION', 'requests.jsonl'] as $hidden) {
                test_assert_true(!str_contains($page, $hidden));
            }
            foreach ([3, 4, 5, 6] as $actor) {
                $f->actor = $actor;
                [$status, , $page] = $f->dispatch('GET', $route);
                test_assert_same(403, $status);
                test_assert_true(!str_contains($page, 'Error source coverage'));
            }
            test_assert_same($saved, file_get_contents($journal['file']));
            test_assert_same($before, alert_controller_state($f));
        } finally {
            $f->close();
            OperatorAlertQueueFixture::closeReferenceFixture($journal['root'], $journal['file']);
        }
    },
    'direct owners browse only redacted saved error references without changing journal or queue' => static function (): void {
        $journal=OperatorAlertQueueFixture::referenceFixture();
        $f=new OperatorAlertQueueFixture(requestJournalRoot:$journal['root']);
        try {
            $row=static fn(int $id):string=>json_encode(['version'=>1,'reference'=>sprintf('%024x',$id),
                'time'=>'2026-12-07T08:00:00Z','source'=>'platform_request','category'=>'application'],JSON_THROW_ON_ERROR)."\n";
            $saved=file_get_contents($journal['file']);
            for ($id=1; $id<=26; ++$id) {$saved.=$row($id);}
            file_put_contents($journal['file'],$saved);
            $before=alert_controller_state($f);
            $route='/admin/alerts';
            $browse=['request_ref'=>'','browse_error_refs'=>'1'];
            [$status,$headers,$html]=$f->dispatch('GET',$route,[],$browse);
            test_assert_same(200,$status);
            test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            test_assert_same('no-referrer',$headers['Referrer-Policy']);
            test_assert_true(str_contains($html,'Saved error references'));
            test_assert_true(str_contains($html,sprintf('%024x',26)));
            test_assert_true(!str_contains($html,$journal['reference']));
            test_assert_true(str_contains($html,'Older saved references'));
            test_assert_true(!str_contains($html,'PRIVATE_')&&!str_contains($html,'requests.jsonl'));
            [$status,,$older]=$f->dispatch('GET',$route,[],$browse+['before_ref'=>sprintf('%024x',2)]);
            test_assert_same(200,$status);
            test_assert_true(str_contains($older,sprintf('%024x',1)));
            test_assert_true(str_contains($older,$journal['reference']));
            test_assert_true(!str_contains($older,sprintf('%024x',26)));
            $returnCursor=sprintf('%024x',2);
            $selected=sprintf('%024x',1);
            test_assert_true(str_contains($older,'request_ref='.$selected.'&amp;return_before='.$returnCursor));
            [$detailStatus,$detailHeaders,$detail]=$f->dispatch('GET',$route,[],['request_ref'=>$selected,'return_before'=>$returnCursor]);
            test_assert_same(200,$detailStatus);
            test_assert_same('no-referrer',$detailHeaders['Referrer-Policy']);
            test_assert_true(str_contains($older,'id="saved-error-'.$selected.'"'));
            test_assert_true(str_contains($detail,'href="/admin/alerts?request_ref=&amp;browse_error_refs=1&amp;before_ref='.$returnCursor.'#saved-error-'.$selected.'"'));
            [$status,,$firstPage]=$f->dispatch('GET',$route,[],['request_ref'=>$selected,'return_before'=>'']);
            test_assert_same(200,$status);
            test_assert_true(str_contains($firstPage,'href="/admin/alerts?request_ref=&amp;browse_error_refs=1#saved-error-'.$selected.'"'));
            [$status,,$missing]=$f->dispatch('GET',$route,[],['request_ref'=>str_repeat('f',24),'return_before'=>$returnCursor]);
            test_assert_same(404,$status);
            test_assert_true(str_contains($missing,'href="/admin/alerts?request_ref=&amp;browse_error_refs=1&amp;before_ref='.$returnCursor.'"'));
            foreach ([null, ['wrong'], '//external.invalid/', '"><private>'] as $invalidReturn) {
                [$status,,$plain]=$f->dispatch('GET',$route,[],['request_ref'=>$selected,'return_before'=>$invalidReturn]);
                test_assert_same(200,$status);
                test_assert_true(!str_contains($plain,'Back to saved references'));
                test_assert_true(!str_contains($plain,'external.invalid')&&!str_contains($plain,'&lt;private&gt;'));
            }

            [$status,,$stale]=$f->dispatch('GET',$route,[],$browse+['before_ref'=>str_repeat('f',24)]);
            test_assert_same(409,$status);
            test_assert_true(str_contains($stale,'saved log changed'));
            test_assert_true(!str_contains($stale,$journal['reference']));
            [$status]=$f->dispatch('GET',$route,[],$browse+['before_ref'=>'../../secret']);
            test_assert_same(422,$status);
            foreach ([['browse_error_refs'=>'1'],
                ['request_ref'=>'','browse_error_refs'=>['1']],
                ['request_ref'=>$journal['reference'],'browse_error_refs'=>'1'],
                $browse+['download_error_summary'=>'1']] as $invalid) {
                [$status,,$denied]=$f->dispatch('GET',$route,[],$invalid);
                test_assert_same(422,$status);
                test_assert_true(!str_contains($denied,$journal['reference']));
            }
            foreach ([3,4,5,6] as $actor) {
                $f->actor=$actor;
                [$status,,$denied]=$f->dispatch('GET',$route,[],$browse);
                test_assert_same(403,$status);
                test_assert_true(!str_contains($denied,$journal['reference']));
            }
            $f->actor=1;
            test_assert_same($saved,file_get_contents($journal['file']));
            test_assert_same($before,alert_controller_state($f));
        } finally {
            $f->close();
            OperatorAlertQueueFixture::closeReferenceFixture($journal['root'],$journal['file']);
        }
        $disabled=new OperatorAlertQueueFixture();
        try {
            [$status]=$disabled->dispatch('GET','/admin/alerts',[],['request_ref'=>'','browse_error_refs'=>'1']);
            test_assert_same(404,$status);
        } finally {$disabled->close();}
    },
    'Stripe reconciliation shows only exact saved evidence to a direct super admin without writing' => static function (): void {
        $f = new OperatorAlertQueueFixture();
        try {
            $f->pdo->exec("CREATE TABLE invoices(id INTEGER PRIMARY KEY,status TEXT,total_amount TEXT,currency TEXT,paid_at TEXT);
                CREATE TABLE payments(id INTEGER PRIMARY KEY,invoice_id INTEGER,amount TEXT,gateway TEXT,reference TEXT,paid_at TEXT);
                INSERT INTO invoices VALUES(32,'paid','15.00','USD','2026-12-07 08:00:00'),(39,'paid','15.00','USD','2026-12-07 08:00:00');
                INSERT INTO payments VALUES(10,32,'15.00','stripe','cs_original','2026-12-07 08:00:00'),
                    (11,39,'15.00','stripe','cs_original','2026-12-07 08:00:00')");
            $f->insertAlert(260, severity:'warning', source:'billing_stripe_reconciliation', job:null);
            $f->insertAlert(261, severity:'warning', source:'billing_stripe_reconciliation', job:null);
            $f->insertAlert(262, severity:'warning', source:'job_queue', job:null);
            $f->insertAlert(263, severity:'warning', source:'billing_stripe_reconciliation', job:null);
            $f->pdo->exec("INSERT INTO audit_logs(id,action,entity_type,entity_id,context_json,created_at)
                VALUES (800,'billing.stripe_additional_payment','invoice',31,'INVALID_JSON','2026-12-07 09:00:00')");
            $insert = $f->pdo->prepare("INSERT INTO audit_logs(id,action,entity_type,entity_id,context_json,created_at)
                VALUES (?, ?, ?, ?, ?, '2026-12-07 09:00:00')");
            $good = ['operator_alert_id'=>260, 'settled_session'=>'cs_original', 'additional_session'=>'cs_extra',
                'amount_minor'=>1500, 'currency'=>'usd', 'private'=>'DO_NOT_RENDER_THIS'];
            $insert->execute([801,'billing.stripe_additional_payment','invoice',32,json_encode($good, JSON_THROW_ON_ERROR)]);
            $insert->execute([802,'billing.stripe_additional_payment','invoice',33,json_encode(array_replace($good,['operator_alert_id'=>261,'additional_session'=>'https://example.test/secret']), JSON_THROW_ON_ERROR)]);
            $insert->execute([803,'billing.stripe_additional_payment','invoice',34,json_encode(array_replace($good,['operator_alert_id'=>262]), JSON_THROW_ON_ERROR)]);
            $insert->execute([805,'billing.stripe_additional_payment','invoice',36,json_encode(array_replace($good,['operator_alert_id'=>263,'additional_session'=>'cs_test_valid_secret_DO_NOT_RENDER']), JSON_THROW_ON_ERROR)]);
            $before = alert_controller_state($f);
            [$status,$headers,$page] = $f->dispatch('GET','/admin/alerts/260');
            test_assert_same(200,$status);
            test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            foreach (['Saved Stripe reconciliation evidence','#32','#801','cs_original','cs_extra','1500 USD minor units','not a live Stripe check'] as $value) {
                test_assert_true(str_contains($page,$value));
            }
            test_assert_true(!str_contains($page,'DO_NOT_RENDER_THIS'));
            test_assert_true(!str_contains($page,'INVALID_JSON'));
            [$status,,$page] = $f->dispatch('GET','/admin/alerts/261');
            test_assert_same(200,$status);
            test_assert_true(str_contains($page,'No single matching payment audit record could be verified'));
            test_assert_true(!str_contains($page,'example.test/secret'));
            [$status,,$page] = $f->dispatch('GET','/admin/alerts/263');
            test_assert_same(200,$status);
            test_assert_true(str_contains($page,'No single matching payment audit record could be verified'));
            test_assert_true(!str_contains($page,'cs_test_valid_secret'));
            [$status,,$page] = $f->dispatch('GET','/admin/alerts/262');
            test_assert_same(200,$status);
            test_assert_true(!str_contains($page,'Saved Stripe reconciliation evidence'));
            test_assert_same($before,alert_controller_state($f));
            foreach ([3,4,5,6] as $actor) {
                $f->actor = $actor;
                [$status,,$page] = $f->dispatch('GET','/admin/alerts/260');
                test_assert_true($status !== 200);
                test_assert_true(!str_contains($page,'cs_extra'));
            }
            $f->actor = 1;
            foreach ([
                ["UPDATE invoices SET status='unpaid' WHERE id=32", "UPDATE invoices SET status='paid' WHERE id=32"],
                ["UPDATE invoices SET total_amount='15.01' WHERE id=32", "UPDATE invoices SET total_amount='15.00' WHERE id=32"],
                ["UPDATE payments SET amount='14.99' WHERE id=10", "UPDATE payments SET amount='15.00' WHERE id=10"],
                ["UPDATE payments SET reference='cs_other' WHERE id=10", "UPDATE payments SET reference='cs_original' WHERE id=10"],
                ["UPDATE payments SET paid_at=NULL WHERE id=10", "UPDATE payments SET paid_at='2026-12-07 08:00:00' WHERE id=10"],
                ["INSERT INTO payments VALUES(12,32,'15.00','stripe','cs_extra','2026-12-07 08:00:00')", "DELETE FROM payments WHERE id=12"],
                ["INSERT INTO payments VALUES(12,32,'15.00','manual','cs_extra','2026-12-07 08:00:00')", "DELETE FROM payments WHERE id=12"],
            ] as [$invalidate,$restore]) {
                $f->pdo->exec($invalidate);
                [$status,,$unconfirmed] = $f->dispatch('GET','/admin/alerts/260');
                test_assert_same(200,$status);
                test_assert_true(str_contains($unconfirmed,'No single matching payment audit record could be verified'));
                test_assert_true(!str_contains($unconfirmed,'cs_extra'));
                $f->pdo->exec($restore);
            }
            [$status,,$confirmed] = $f->dispatch('GET','/admin/alerts/260');
            test_assert_same(200,$status);
            test_assert_true(str_contains($confirmed,'cs_extra'));
            $insert->execute([804,'billing.stripe_additional_payment','invoice',35,json_encode($good, JSON_THROW_ON_ERROR)]);
            [$status,,$page] = $f->dispatch('GET','/admin/alerts/260');
            test_assert_same(200,$status);
            test_assert_true(str_contains($page,'No single matching payment audit record could be verified'));
            test_assert_true(!str_contains($page,'cs_extra'));
        } finally {
            $f->close();
        }
    },
    'error references require direct super-admin access and their capture flag, without any writes' => static function (): void {
        $journal=OperatorAlertQueueFixture::referenceFixture();
        $f=new OperatorAlertQueueFixture(requestJournalRoot:$journal['root']);
        try {
            $stored=file_get_contents($journal['file']);
            $before=alert_controller_state($f);
            $route='/admin/alerts';
            $query=['request_ref'=>strtoupper($journal['reference'])];
            $landing=['request_ref'=>''];
            [$status,$headers,$html]=$f->dispatch('GET',$route,[],$landing);
            test_assert_same(200,$status);
            test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            test_assert_true(str_contains($html,'Saved platform errors'));
            test_assert_true(str_contains($html,'Last 24 hours') && str_contains($html,'All retained'));
            test_assert_true(str_contains($html,'2026-12-07 08:00:00 UTC'));
            test_assert_true(!str_contains($html,$journal['reference']));
            test_assert_true(!str_contains($html,'requests.jsonl'));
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
                [$status,,$html]=$f->dispatch('GET',$route,[],$landing);
                test_assert_true($status!==200 && !str_contains($html,'Saved platform errors'));
            }
            $f->actor=1;
            $_SESSION['admin_customer_preview']=true;
            [$status,,$html]=$f->dispatch('GET',$route,[],$query);
            test_assert_same(403,$status);
            test_assert_true(!str_contains($html,'Database error'));
            unset($_SESSION['admin_customer_preview']);
            test_assert_same($stored,file_get_contents($journal['file']));
            test_assert_same($before,alert_controller_state($f));
            file_put_contents($journal['file'],'');
            [$status,,$html]=$f->dispatch('GET',$route,[],$landing);
            test_assert_same(200,$status);
            test_assert_true(str_contains($html,'No errors are in the current saved log.'));
            file_put_contents($journal['file'],'{"corrupt":"PRIVATE_RAW"}'."\n");
            [$status,,$html]=$f->dispatch('GET',$route,[],$query);
            test_assert_same(503,$status);
            test_assert_true(!str_contains($html,'PRIVATE_RAW'));
            [$status,,$html]=$f->dispatch('GET',$route,[],$landing);
            test_assert_same(200,$status);
            test_assert_true(str_contains($html,'The saved error log is unavailable.'));
            test_assert_true(!str_contains($html,'No errors are in the current saved log.'));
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
    'Platform error aggregate download rechecks authority and never sends raw records or partial files' => static function (): void {
        $journal=OperatorAlertQueueFixture::referenceFixture();
        $f=new OperatorAlertQueueFixture(requestJournalRoot:$journal['root']);
        try {
            $route='/admin/alerts'; $query=['request_ref'=>'','download_error_summary'=>'1'];
            $before=alert_controller_state($f); $fileBefore=file_get_contents($journal['file']);
            [$status,$headers,$body]=$f->dispatch('GET',$route,[],$query);
            test_assert_same(200,$status);
            test_assert_same('application/json; charset=utf-8',$headers['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-platform-error-counts.json"',$headers['Content-Disposition']);
            test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            test_assert_same('no-referrer',$headers['Referrer-Policy']);
            $report=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            test_assert_same('retained_platform_request_errors',$report['scope']);
            test_assert_same(false,$report['complete_telemetry']);
            test_assert_same(86400,strtotime($report['recent_window_ends_utc'])-strtotime($report['recent_window_starts_utc']));
            test_assert_same($report['checked_at_utc'],$report['recent_window_ends_utc']);
            test_assert_same(['application'=>0,'database'=>1,'type'=>0],$report['counts_all_retained']);
            foreach ([$journal['reference'],$journal['root'],'requests.jsonl','PRIVATE_JOB_PAYLOAD'] as $private) {
                test_assert_true(!str_contains($body,$private));
            }
            foreach ([['request_ref'=>$journal['reference'],'download_error_summary'=>'1'],
                ['request_ref'=>'','download_error_summary'=>['1']], ['download_error_summary'=>'1']] as $invalid) {
                [$status,$headers,]=$f->dispatch('GET',$route,[],$invalid);
                test_assert_same(422,$status);
                test_assert_true(!isset($headers['Content-Disposition']));
            }
            foreach ([3,4,5,6] as $actor) {
                $f->actor=$actor;
                [$status,$headers,]=$f->dispatch('GET',$route,[],$query);
                test_assert_same(403,$status);
                test_assert_true(!isset($headers['Content-Disposition']));
            }
            $f->actor=1;
            test_assert_same($before,alert_controller_state($f));
            test_assert_same($fileBefore,file_get_contents($journal['file']));
            file_put_contents($journal['file'],'{"corrupt":"PRIVATE_RAW"}'."\n");
            [$status,$headers,$body]=$f->dispatch('GET',$route,[],$query);
            test_assert_same(503,$status);
            test_assert_true(!isset($headers['Content-Disposition'])&&!str_contains($body,'PRIVATE_RAW'));
        } finally {
            $f->close();
            OperatorAlertQueueFixture::closeReferenceFixture($journal['root'],$journal['file']);
        }
        $disabled=new OperatorAlertQueueFixture();
        try {
            [$status,$headers,]=$disabled->dispatch('GET','/admin/alerts',[],['request_ref'=>'','download_error_summary'=>'1']);
            test_assert_same(404,$status);
            test_assert_true(!isset($headers['Content-Disposition']));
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
