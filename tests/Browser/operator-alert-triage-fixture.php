<?php

declare(strict_types=1);

if(PHP_SAPI!=='cli') {exit(1);}
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/OperatorAlertQueueFixture.php';
$journal=getenv('SC_OPERATOR_JOURNAL_FIXTURE')==='1' ? \Tests\Support\OperatorAlertQueueFixture::referenceFixture() : null;
$fixture=new \Tests\Support\OperatorAlertQueueFixture(requestJournalRoot:$journal['root']??null);
echo "{\"ready\":true}\n";
try {
    while(($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        $fixture->actor=array_key_exists('actor',$input)?$input['actor']:1;
        if (($input['futureOnly'] ?? false) === true && $journal !== null) {
            file_put_contents($journal['file'], json_encode([
                'version'=>1, 'reference'=>str_repeat('d',24), 'time'=>'2098-01-01T00:00:00Z',
                'source'=>'platform_request', 'category'=>'application',
            ], JSON_THROW_ON_ERROR)."\n");
        }
        if (($input['utcDayFixture'] ?? false) === true && $journal !== null) {
            $data = '';
            $asOf = time();
            for ($id=1; $id<=28; ++$id) {
                $data .= json_encode(['version'=>1,'reference'=>sprintf('%024x',$id),
                    'time'=>gmdate('Y-m-d\TH:i:s\Z',$asOf-($id===28?86400:0)),
                    'source'=>'platform_request','category'=>$id===27?'type':'database'],JSON_THROW_ON_ERROR)."\n";
            }
            file_put_contents($journal['file'],$data);
        }
        $journalSize = $input['journalSize'] ?? null;
        if (in_array($journalSize, ['near', 'limited', 'full'], true) && $journal !== null) {
            $shortestLine = strlen(json_encode(['version'=>1,'reference'=>str_repeat('0',24),
                'time'=>'2026-12-07T08:00:00Z','source'=>'platform_request','category'=>'type'], JSON_THROW_ON_ERROR)) + 1;
            $bytes = match ($journalSize) {'near'=>61000, 'limited'=>65536-$shortestLine, default=>65536};
            $data = '';
            for ($id = 1; strlen($data) + $shortestLine <= $bytes; ++$id) {
                $data .= json_encode(['version'=>1,'reference'=>sprintf('%024x',$id),
                    'time'=>'2026-12-07T08:00:00Z','source'=>'platform_request','category'=>'type'], JSON_THROW_ON_ERROR)."\n";
            }
            file_put_contents($journal['file'], substr($data, 0, -1).str_repeat(' ', $bytes - strlen($data))."\n");
        }
        if (!empty($input['collectionReview'])) {
            $fixture->insertAlert(601, 'open', 'warning', 'billing_collection_review', null);
            $fixture->app->audit()->log(null, 'billing.collection_review', 'invoice', 315, ['operator_alert_id'=>601]);
            $fixture->app->audit()->log(null, 'billing.other', 'invoice', 316, ['operator_alert_id'=>602]);
        }
        if(!empty($input['seedMany'])) {for($id=200;$id<230;$id++) {$fixture->insertAlert($id);}}
        if (($input['seedPages'] ?? false) === true) {
            // Non-matching alerts between every result make arithmetic cursors incorrect.
            for ($id = 401; $id <= 520; ++$id) {
                $fixture->insertAlert($id, 'open', $id % 2 === 0 ? 'error' : 'warning');
            }
        }
        if(isset($input['commitFault'])) {
            if(!$fixture->pdo instanceof \Tests\Support\OperatorAlertQueuePdo) {throw new RuntimeException('Outcome-capable fixture required.');}
            $fixture->pdo->commitFault=$input['commitFault'];
        }
        if(!empty($input['compete'])) {
            $fixture->actor=2;$current=$fixture->service()->detail(2,100)['alert'];
            $fixture->service()->act(2,100,'acknowledge',$current['revision'],$current['fingerprint'],null,false);
            $fixture->actor=1;
        }
        $url=parse_url($input['path']??'/admin/alerts');parse_str($url['query']??'',$query);parse_str($input['formEncoded']??'',$body);
        [$status,$headers,$html]=$fixture->dispatch($input['method']??'GET',$url['path'],$body,$query);
        echo json_encode(['status'=>$status,'headers'=>$headers,'body'=>$html,
            'heads'=>$fixture->rows('operator_alert_triage_heads'),'events'=>$fixture->rows('operator_alert_triage_events'),
            'audits'=>$fixture->rows('audit_logs'),'source'=>$fixture->rows('operator_alerts')],JSON_THROW_ON_ERROR)."\n";
    }
} finally {
    $fixture->close();
    if($journal!==null){\Tests\Support\OperatorAlertQueueFixture::closeReferenceFixture($journal['root'],$journal['file']);}
}
