<?php
declare(strict_types=1);

require_once __DIR__ . '/StatisticsCustomHostingTest.php';
require_once dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';

return [
    'Empty Statistics periods link only to the nearest newer finalized day for the exact source' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            $zone = 'America/Los_Angeles';
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-10-05',4,2,'2026-10-06 07:00:00',zone:$zone);
            statistics_saved_day($db,'2026-10-11',31,17,'2026-10-12 07:00:00',10,2,0,$zone);
            statistics_saved_day($db,'2026-10-12',32,18,'2026-10-13 07:00:00',10,1,99,$zone);
            statistics_saved_day($db,'2026-10-13',33,19,'2026-10-14 00:00:00');
            statistics_saved_day($db,'2026-10-14',0,0,'2026-10-15 07:00:00',zone:$zone);
            statistics_saved_day($db,'2026-10-15',9,5,'2026-10-16 07:00:00',zone:$zone);
            $range = ['period'=>'custom','start'=>'2026-10-09','end'=>'2026-10-10'];
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $response=$send(query:$range);
            test_assert_same(200,$response['status']);
            test_assert_same('private, no-store',$response['headers']['Cache-Control']);
            [$doc,$xpath]=statistics_custom_hosting_dom($response['body']);
            $links=$xpath->query('//nav[@aria-label="Saved days outside this period"]//a');
            test_assert_same(['Open an older saved day: 2026-10-05','Open a newer saved day: 2026-10-14'],
                array_map(static fn (DOMNode $node): string => $node->textContent,iterator_to_array($links)));
            parse_str((string) parse_url($links->item(1)->getAttribute('href'),PHP_URL_QUERY),$query);
            test_assert_same(['period'=>'custom','start'=>'2026-10-14','end'=>'2026-10-14','timezone'=>$zone],$query);
            $csv=$send(query:$query+['download_daily'=>'1']);
            test_assert_same(200,$csv['status']);
            test_assert_true(str_contains($csv['body'],'2026-10-14,America/Los_Angeles,0,0'));
            test_assert_true(!str_contains($csv['body'],'2026-10-15'));
            test_assert_same(422,$send(query:$range+['download_daily'=>'1'])['status']);
            $fixture->actor=2;
            test_assert_same(404,$send(query:$range)['status']);
            $fixture->actor=1;
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$fixture->observer->calls);
            $db->exec('PRAGMA query_only=OFF');
            $db->exec("UPDATE website_statistics_pilot_days SET finalized_at_utc='2026-10-15 06:59:59' WHERE local_date='2026-10-14'");
            $corrupt=$send(query:$range);
            test_assert_true(!str_contains($corrupt['body'],'Open a newer saved day'));
            test_assert_true(str_contains($corrupt['body'],'Open an older saved day: 2026-10-05'));
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'America/Los_Angeles']);
    },
];
