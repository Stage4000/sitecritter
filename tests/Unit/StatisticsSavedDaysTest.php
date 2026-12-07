<?php
declare(strict_types=1);

require_once __DIR__ . '/StatisticsCustomHostingTest.php';
require_once dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';

use App\Services\StatisticsPeriod;
use App\Services\StatisticsSavedDays;

return [
    'Saved Statistics is opt-in only, including when valid rows exist and the query asks for the pilot' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            statistics_saved_days_schema($fixture->pdo);
            statistics_saved_day($fixture->pdo, '2026-10-01', 77777, 4, '2026-10-02 00:00:00');
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $res = $send(query: ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-01','pilot'=>10]);
            test_assert_same(200,$res['status']);
            test_assert_same('private, no-store',$res['headers']['Cache-Control']);
            test_assert_true(str_contains($res['body'],'Collection not connected') && !str_contains($res['body'],'77,777'));
        });
    },
    'The real custom hosting route displays finalized zero and exact previous totals without writes, disclosure or rank claims' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-10-01',0,0,'2026-10-02 00:00:00');
            statistics_saved_day($db,'2026-09-30',12,7,'2026-10-01 00:00:00');
            statistics_saved_day($db,'2026-10-01',99119,12,'2026-10-02 00:00:00',10,2);
            statistics_saved_day($db,'2026-10-01',88118,12,'2026-10-02 08:00:00',10,1,20,'America/Los_Angeles');
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $q = ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-01'];
            $res = $send(query:$q+['service'=>999,'customer'=>2,'website'=>20]);
            test_assert_same(200,$res['status']);
            test_assert_same('private, no-store',$res['headers']['Cache-Control']);
            foreach (['12 fewer vs previous period','7 fewer vs previous period','This pilot saves only daily totals','Sampling: Not supplied'] as $text) {
                test_assert_true(str_contains($res['body'],$text),$text);
            }
            foreach (['99,119','88,118','No eligible page views','None in this contract'] as $text) {
                test_assert_true(!str_contains($res['body'],$text),$text);
            }
            $fixture->actor = 2;
            test_assert_same(404,$send(query:$q)['status']);
            $fixture->actor = 1;
            $missing = $send(query:$q+['timezone'=>'America/Los_Angeles']);
            test_assert_true(str_contains($missing['body'],'No saved totals for these dates'));
            test_assert_true(!str_contains($missing['body'],'88,118'));
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$fixture->observer->calls);
        }, ['statistics_pilot_service'=>10]);
    },
    'Missing and invalid saved days never become zero or fall back to a fabricated result' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-10-01',9,5,'2026-10-02 00:00:00');
            $q = ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-02'];
            $partial = $send(query:$q);
            test_assert_same(200,$partial['status']);
            test_assert_true(str_contains($partial['body'],'History incomplete'));
            test_assert_true(str_contains($partial['body'],'1 of 2 selected days has verified data'));
            $db->exec("UPDATE website_statistics_pilot_days SET visitor_days=10");
            $invalid = $send(query:$q);
            test_assert_same(503,$invalid['status']);
            test_assert_true(str_contains($invalid['body'],'Saved totals are temporarily unavailable'));
            test_assert_true(!str_contains($invalid['body'],'Invalid saved daily statistics'));
            $db->exec('DROP TABLE website_statistics_pilot_days');
            $unavailable = $send(query:$q);
            test_assert_same(503,$unavailable['status']);
            test_assert_true(!str_contains($unavailable['body'],'website_statistics_pilot_days'));
            test_assert_same(422,$send(query:['timezone'=>[]])['status']);
        }, ['statistics_pilot_service'=>10]);
    },
    'Saved counts require local completion after DST, known timestamps and current website binding' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            $now = new DateTimeImmutable('2026-03-09T12:00:00Z');
            $p = new StatisticsPeriod(['period'=>'custom','start'=>'2026-03-08','end'=>'2026-03-08','timezone'=>'America/Los_Angeles'],$now);
            $read = static fn(int $website = 0):array => StatisticsSavedDays::report($db,10,1,$website,$p,$now);
            statistics_saved_day($db,'2026-03-08',30,19,'2026-03-09 06:59:59',zone:'America/Los_Angeles');
            try { $read(); throw new RuntimeException('Pre-midnight result was accepted.'); }
            catch (DomainException) {}
            $db->exec("UPDATE website_statistics_pilot_days SET finalized_at_utc='2026-03-09 07:00:00'");
            test_assert_same('ready',$read()['state']);
            test_assert_same(30,$read()['views']);
            test_assert_same(null,$read()['previousViews']);
            $db->exec("UPDATE website_statistics_pilot_days SET finalized_at_utc='2026-03-09 12:00:01'");
            try { $read(); throw new RuntimeException('A future finalization was accepted.'); }
            catch (DomainException) {}
            $db->exec("UPDATE website_statistics_pilot_days SET finalized_at_utc='2026-03-09 07:00:00';
                INSERT INTO websites(id,service_id,name,builder_enrolled) VALUES(20,10,'Exact website',0)");
            test_assert_same('noSavedDays',$read()['state']);
            test_assert_same('noSavedDays',$read(20)['state']);
            statistics_saved_day($db,'2026-03-08',50,29,'2026-03-09 07:00:00',website:20,zone:'America/Los_Angeles');
            test_assert_same(50,$read(20)['views']);
            $db->exec('UPDATE services SET customer_id=2 WHERE id=10');
            test_assert_same('noSavedDays',$read(20)['state']);
        });
    },
];
