<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';

use App\Services\FormInboxDateRange;

return [
    'Forms date filter accepts open-ended and inclusive saved date ranges' => static function (): void {
        $day = FormInboxDateRange::fromInput('2024-02-29', '2024-02-29');
        test_assert_true($day !== null && $day->active());
        test_assert_same('2024-03-01 00:00:00', $day?->endExclusive());
        test_assert_same(true, $day?->includes('2024-02-29 23:59:59'));
        test_assert_same(false, $day?->includes('2024-03-01 00:00:00'));
        test_assert_same(false, $day?->includes('2024-02-28 23:59:59'));
        test_assert_same(false, FormInboxDateRange::fromInput(null, '')?->active());
        test_assert_same('2026-01-01 00:00:00', FormInboxDateRange::fromInput('', '2025-12-31')?->endExclusive());
        test_assert_same(null, FormInboxDateRange::fromInput('2026-01-01', null)?->endExclusive());
        foreach ([['2026-02-29', null], ['2026-12-02', '2026-12-01'], [['2026-12-01'], null],
            ['2026-1-10', null], ['2026-12-01 00:00:00', null], [null, '9999-12-31']] as [$from, $to]) {
            test_assert_same(null, FormInboxDateRange::fromInput($from, $to));
        }
    },
    'Forms date filter scopes and filters saved receipts before paging without changing folder totals or detail access' => static function (): void {
        [$fixture,$app,$pdo] = forms_delivery_fixture(false);
        try {
            $insert = $pdo->prepare('INSERT INTO website_form_submissions
                (id,website_id,page_id,submitted_name,submitted_email,submitted_phone,submitted_message,created_at,inbox_archived_at)
                VALUES (:id,20,:page,:name,:email,NULL,:message,:created,:archived)');
            for ($id=1; $id<=33; $id++) {
                $insert->execute(['id'=>$id,'page'=>$fixture->contactPageId,'name'=>$id===2 ? 'Different' : 'Matching',
                    'email'=>'visitor@example.test','message'=>'Fixture message',
                    'created'=>match ($id) {1 => '2026-12-05 00:00:00', 2 => '2026-12-05 05:00:00', 3, 4 => '2026-12-05 23:59:59', default => '2026-12-06 00:00:00'},
                    'archived'=>$id===4 ? '2026-12-06 08:00:00' : null]);
            }
            $dates=FormInboxDateRange::fromInput('2026-12-05','2026-12-05');
            $results=$app->forms()->workspace(1,10,null,null,false,false,'Matching',$fixture->contactPageId,$dates);
            test_assert_same([3,1],array_map('intval',array_column($results['messages'],'id')));
            test_assert_same(['inbox'=>32,'archive'=>1],$results['folderCounts']);
            test_assert_same(null,$results['nextBefore']);
            test_assert_same([1],array_map('intval',array_column($app->forms()->workspace(1,10,3,null,false,false,'Matching',null,$dates)['messages'],'id')));
            test_assert_same([4],array_map('intval',array_column($app->forms()->workspace(1,10,null,null,true,false,'Matching',null,$dates)['messages'],'id')));
            test_assert_same(5,(int)$app->forms()->workspace(1,10,null,5,false,false,'',null,$dates)['message']['id']);
            test_assert_throws(static fn()=>$app->forms()->workspace(2,10,null,null,false,false,'',null,$dates),RuntimeException::class);
            test_assert_same(33,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
        } finally {
            $fixture->cleanup();
        }
    },
    'Formatted phone search shares exact saved filters with inbox navigation and CSV' => static function (): void {
        [$fixture,$app,$pdo] = forms_delivery_fixture(false);
        try {
            $insert = $pdo->prepare("INSERT INTO website_form_submissions
                (id,website_id,page_id,submitted_name,submitted_email,submitted_phone,submitted_message,created_at,inbox_archived_at)
                VALUES (?,20,?,'Fixture sender','visitor@example.test',?,'Fixture text','2026-12-05 00:00:00',?)");
            foreach ([1=>['(503) 555-0183',null],2=>['503.555.0183',null],
                3=>['503-555-0183','2026-12-06 08:00:00'],4=>['503-555-0184',null],5=>['+1 503 555 0183',null]] as $id=>[$phone,$archive]) {
                $insert->execute([$id,$fixture->contactPageId,$phone,$archive]);
            }
            $pdo->exec('PRAGMA query_only=ON');
            $dates=FormInboxDateRange::fromInput('2026-12-05','2026-12-05');
            test_assert_true($dates instanceof FormInboxDateRange);
            $forms=$app->forms();
            $ids=static fn(array $rows): array => array_map('intval',array_column($rows,'id'));
            test_assert_same([2,1],$ids($forms->workspace(1,10,null,null,false,false,'503 555 0183',null,$dates)['messages']));
            test_assert_same([1],$ids($forms->workspace(1,10,2,null,false,false,'5035550183',null,$dates)['messages']));
            test_assert_same([3],$ids($forms->workspace(1,10,null,null,true,false,'5035550183',null,$dates)['messages']));
            test_assert_same([5],$ids($forms->workspace(1,10,null,null,false,false,'+1-503-555-0183',null,$dates)['messages']));
            test_assert_same([],$ids($forms->workspace(1,10,null,null,false,false,'0183',null,$dates)['messages']));
            test_assert_same([2,1],$ids($forms->exportMessages(1,10,false,false,'5035550183',null,$dates,'')));
            test_assert_throws(fn()=>$forms->workspace(2,10,null,null,false,false,'5035550183'),RuntimeException::class);
        } finally {
            $fixture->cleanup();
        }
    },
];
