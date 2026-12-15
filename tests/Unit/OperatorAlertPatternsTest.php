<?php

declare(strict_types=1);

use Tests\Support\OperatorAlertQueueFixture;

require_once dirname(__DIR__) . '/Support/OperatorAlertQueueFixture.php';

return [
    'recurring alert summary groups only known related job types on the authorized filtered page' => static function (): void {
        $f = new OperatorAlertQueueFixture();
        try {
            $f->pdo->exec("INSERT INTO jobs VALUES(11,'service.provision','failed','PRIVATE_PAYLOAD'),(12,'backup.create','failed','PRIVATE_PAYLOAD'),(13,'PRIVATE_UNKNOWN_TYPE','failed','PRIVATE_PAYLOAD')");
            $f->insertAlert(104,'open','error','job_queue',11,'2026-12-05 01:10:00');
            $f->insertAlert(105,'open','warning','job_queue',11,'2026-12-06 01:10:00');
            $f->insertAlert(106,'open','error','job_queue',12,'2026-12-05 01:10:00');
            $f->insertAlert(107,'open','error','job_queue',12,'2026-12-07 01:10:00');
            $f->insertAlert(108,'open','error','job_queue',13);
            $f->insertAlert(109,'open','error','job_queue',13);
            $f->insertAlert(110,'open','error','other',11);
            [$status,$headers,$html] = $f->dispatch('GET','/admin/alerts');
            test_assert_same(200,$status);
            test_assert_true(str_contains($headers['Cache-Control'],'no-store'));
            foreach (['Recurring job alerts on this page','Service setup','Backup creation','2 alerts',
                'Review alert #104','Review alert #107','First recorded: Dec 5, 2026 · 01:10 UTC',
                'Last recorded: Dec 7, 2026 · 01:10 UTC','not necessarily the same cause'] as $label) {
                test_assert_true(str_contains($html,$label),'Missing pattern label: '.$label);
            }
            foreach (['PRIVATE_UNKNOWN_TYPE','PRIVATE_PAYLOAD','Review alert #109','Review alert #110'] as $secret) {
                test_assert_true(!str_contains($html,$secret));
            }
            [$status,,$filtered] = $f->dispatch('GET','/admin/alerts',[],['severity'=>'warning']);
            test_assert_same(200,$status);
            test_assert_true(!str_contains($filtered,'Recurring job alerts on this page'));
            [$status,,$older] = $f->dispatch('GET','/admin/alerts',[],['before'=>'106']);
            test_assert_same(200,$status);
            test_assert_true(str_contains($older,'Review alert #104'));
            test_assert_true(!str_contains($older,'Backup creation'));
            $f->actor = 3;
            [$status,,$denied] = $f->dispatch('GET','/admin/alerts');
            test_assert_same(403,$status);
            test_assert_true(!str_contains($denied,'Recurring job alerts on this page'));
        } finally { $f->close(); }
    },
    'job group filters use exact known types, visible sources and the original queue constraints' => static function (): void {
        $f = new OperatorAlertQueueFixture();
        try {
            $f->pdo->exec("INSERT INTO jobs VALUES
                (11,'service.provision','failed','PRIVATE_JOB_PAYLOAD'),
                (12,'SERVICE.PROVISION','failed','PRIVATE_JOB_PAYLOAD'),
                (13,'PRIVATE_UNKNOWN_TYPE','failed','PRIVATE_JOB_PAYLOAD')");
            $f->insertAlert(104, job:11);
            $f->insertAlert(105, job:12);
            $f->insertAlert(106, job:13);
            $f->insertAlert(107, source:'other', job:10);
            $f->insertAlert(108, severity:'warning', job:10);
            $f->insertAlert(109, job:999);
            $f->pdo->exec('PRAGMA query_only=ON');
            $scope = ['source'=>'job:service.provision', 'severity'=>'error'];
            $listing = $f->service()->listing(2, $scope);
            test_assert_same([104, 100], array_column($listing['alerts'], 'id'));
            test_assert_same(['Service setup', 'Service setup'], array_column($listing['alerts'], 'jobLabel'));
            test_assert_same('job:service.provision', $listing['patterns'][0]['source']);
            test_assert_same([100], array_column($f->service()->listing(1, $scope + ['number'=>'10'])['alerts'], 'id'));
            test_assert_same([], $f->service()->listing(1, $scope + ['state'=>'resolved'])['alerts']);
            $detail = $f->service()->detail(1, 107, $scope);
            test_assert_same(null, $detail['alert']['jobLabel']);
            test_assert_same(null, $detail['navigation']['position']);
            test_assert_same(['id'=>104, 'before'=>null], $detail['navigation']['older']);
            foreach (['job:PRIVATE_UNKNOWN_TYPE','job:SERVICE.PROVISION','job:', ['job:service.provision']] as $invalid) {
                [$status,,$html] = $f->dispatch('GET', '/admin/alerts', [], ['source'=>$invalid]);
                test_assert_same(422, $status);
                test_assert_true(!str_contains($html, 'PRIVATE_') && !str_contains($html, 'Alert #104'));
            }
            $f->actor = 3;
            [$status,,$html] = $f->dispatch('GET', '/admin/alerts/100', [], $scope);
            test_assert_same(403, $status);
            test_assert_true(!str_contains($html, 'Service setup'));
        } finally { $f->close(); }
    },
    'reader neighbors retain filters when crossing pages and when a decision changes the results' => static function (): void {
        $f = new OperatorAlertQueueFixture();
        try {
            for ($id = 200; $id <= 229; ++$id) { $f->insertAlert($id); }
            $f->insertAlert(240, severity:'warning');
            $scope = ['state'=>'open', 'source'=>'job:service.provision', 'severity'=>'error'];
            $service = $f->service();
            $last = $service->detail(1, 205, $scope);
            test_assert_same(['count'=>25, 'position'=>25, 'newer'=>['id'=>206, 'before'=>null],
                'older'=>['id'=>204, 'before'=>205]], $last['navigation']);
            $first = $service->detail(1, 204, $scope, 205);
            test_assert_same(['count'=>6, 'position'=>1, 'newer'=>['id'=>205, 'before'=>null],
                'older'=>['id'=>203, 'before'=>205]], $first['navigation']);
            $alert = $service->detail(1, 203, $scope, 205)['alert'];
            $service->act(1, 203, 'acknowledge', $alert['revision'], $alert['fingerprint'], null, false);
            $changed = $service->detail(1, 203, $scope, 205);
            test_assert_same(['count'=>5, 'position'=>null, 'newer'=>['id'=>204, 'before'=>205],
                'older'=>['id'=>202, 'before'=>205]], $changed['navigation']);
            $empty = $service->detail(1, 203, $scope, 100);
            test_assert_same(['count'=>0, 'position'=>null, 'newer'=>null, 'older'=>null], $empty['navigation']);
            for ($id = 301; $id <= 325; ++$id) { $f->insertAlert($id); }
            $previous = $service->detail(1, 204, $scope, 205)['navigation']['newer'];
            test_assert_same(['id'=>205, 'before'=>301], $previous);
            $alert = $service->detail(1, 205)['alert'];
            $service->act(1, 205, 'acknowledge', $alert['revision'], $alert['fingerprint'], null, false);
            $previous = $service->detail(1, 204, $scope, 205)['navigation']['newer'];
            test_assert_same(['id'=>206, 'before'=>302], $previous);
            $page = $service->listing(1, $scope, $previous['before']);
            test_assert_same(206, $page['alerts'][24]['id']);
            test_assert_count(2, $f->rows('operator_alert_triage_events'));
        } finally { $f->close(); }
    },
];
