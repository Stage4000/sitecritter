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
];
