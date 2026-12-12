<?php
declare(strict_types=1);

require_once __DIR__ . '/StatisticsCustomHostingTest.php';
require_once dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';

use App\Services\StatisticsPeriod;
use App\Services\StatisticsSavedDays;

return [
    'owner sees and exports finalized page views while absent visitor estimates stay blank' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-09-30',3,0,'2026-10-01 00:00:00');
            statistics_saved_day($db,'2026-10-01',19,null,'2026-10-02 00:00:00');
            $db->exec('PRAGMA query_only=ON');
            $q = ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-01'];
            $html = $send(query:$q);
            test_assert_same(200,$html['status']);
            test_assert_true(str_contains($html['body'],'Page views are still available.'));
            test_assert_true(!str_contains($html['body'],'Compare visitor estimates day by day'));
            $current = $send(query:$q+['download_daily'=>'1']);
            test_assert_same(200,$current['status']);
            test_assert_true(str_contains($current['body'],"2026-10-01,UTC,,19\r\n"));
            $both = $send(query:$q+['download_daily'=>'comparison']);
            test_assert_same(200,$both['status']);
            test_assert_true(str_contains($both['body'],"Selected,2026-10-01,UTC,,19\r\nPrevious,2026-09-30,UTC,0,3\r\n"));
            $fixture->actor = 2;
            test_assert_same(404,$send(query:$q+['download_daily'=>'1'])['status']);
        }, ['statistics_pilot_service'=>10]);
    },
    'Ambiguous website bindings do not render saved statistics or export either record' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            $db->exec("INSERT INTO websites(id,service_id,name,builder_enrolled) VALUES
                (41,10,'Private first binding',1),(42,10,'Private second binding',1)");
            statistics_saved_day($db,'2026-10-01',97123,11,'2026-10-02 00:00:00',10,1,41);
            statistics_saved_day($db,'2026-10-01',98124,12,'2026-10-02 00:00:00',10,1,42);
            $db->exec('PRAGMA query_only=ON');
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $query=['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-01','timezone'=>'UTC'];
            foreach ([$query,$query+['download_daily'=>'1'],$query+['download_daily'=>'comparison']] as $input) {
                $res=$send(query:$input);
                test_assert_same(503,$res['status']);
                test_assert_same('private, no-store',$res['headers']['Cache-Control']);
                test_assert_true(!isset($res['headers']['Content-Disposition']));
                foreach (['Private first binding','Private second binding','97,123','98,124','97123','98124'] as $secret) {
                    test_assert_true(!str_contains($res['body'],$secret));
                }
            }
            $now=new DateTimeImmutable('2026-10-03T12:00:00Z');
            $period=new StatisticsPeriod($query,$now);
            foreach ([41,42] as $website) {
                test_assert_same('noSavedDays',StatisticsSavedDays::report($db,10,1,$website,$period,$now)['state']);
            }
            $fixture->actor=2;
            test_assert_same(404,$send(query:$query)['status']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
        },['statistics_pilot_service'=>10]);
    },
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
    'Timezone recovery keeps valid custom dates and 30-day presets without exporting until the source is selected' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db, '2026-10-01', 42, 11, '2026-10-02 07:00:00', zone:'America/Los_Angeles');
            $db->exec('PRAGMA query_only=ON');
            $custom = ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-01'];
            $wrong = $send(query:$custom + ['timezone'=>'UTC']);
            test_assert_same(422,$wrong['status']);
            [$page,$xpath] = statistics_custom_hosting_dom($wrong['body']);
            $recovery = $xpath->query('//a[text()="Show the selected dates in America/Los_Angeles"]');
            test_assert_same(1,$recovery->length);
            parse_str((string) parse_url($recovery->item(0)->getAttribute('href'), PHP_URL_QUERY), $query);
            test_assert_same($custom + ['timezone'=>'America/Los_Angeles'], array_replace($custom, $query));
            test_assert_same(4,count($query));
            test_assert_true(!str_contains($wrong['body'],'Download daily totals (CSV)'));
            $csv = $send(query:$query + ['download_daily'=>'1']);
            test_assert_same(200,$csv['status']);
            test_assert_true(str_contains($csv['body'],'2026-10-01,America/Los_Angeles,11,42'));
            $invalidCsv = $send(query:$custom + ['timezone'=>'UTC','download_daily'=>'1']);
            test_assert_same(422,$invalidCsv['status']);
            test_assert_true(!isset($invalidCsv['headers']['Content-Disposition']));
            $preset = $send(query:['period'=>'30','timezone'=>'UTC']);
            test_assert_same(422,$preset['status']);
            test_assert_true(str_contains($preset['body'],'period=30&amp;timezone=America%2FLos_Angeles'));
            test_assert_true(str_contains($preset['body'],'Show the last 30 days in America/Los_Angeles'));
            test_assert_same(0,$fixture->observer->calls);
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'America/Los_Angeles']);
    },
    'Timezone recovery offers a labeled preset when a selected date never existed in the source timezone' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $wrong = $send(query:['period'=>'custom','start'=>'2011-12-30','end'=>'2011-12-30','timezone'=>'UTC']);
            test_assert_same(422,$wrong['status']);
            test_assert_true(str_contains($wrong['body'],'period=7&amp;timezone=Pacific%2FApia'));
            test_assert_true(str_contains($wrong['body'],'Show the last 7 days in Pacific/Apia'));
            test_assert_true(!str_contains($wrong['body'],'Show the selected dates in Pacific/Apia'));
            test_assert_same(0,$fixture->observer->calls);
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'Pacific/Apia']);
    },
    'The real custom hosting route displays finalized zero and exact previous totals without writes, disclosure or rank claims' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-10-01',0,0,'2026-10-02 00:00:00');
            statistics_saved_day($db,'2026-09-30',12,7,'2026-10-01 00:00:00');
            statistics_saved_day($db,'2026-10-01',99119,12,'2026-10-03 01:02:03',10,2);
            statistics_saved_day($db,'2026-10-01',88118,12,'2026-10-02 08:00:00',10,1,20,'America/Los_Angeles');
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $q = ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-01'];
            $res = $send(query:$q+['service'=>999,'customer'=>2,'website'=>20]);
            test_assert_same(200,$res['status']);
            test_assert_same('private, no-store',$res['headers']['Cache-Control']);
            foreach (['12 fewer vs previous period','7 fewer vs previous period','Page rankings need a complete, currently verified public-page breakdown','Sampling: Not supplied'] as $text) {
                test_assert_true(str_contains($res['body'],$text),$text);
            }
            test_assert_true(str_contains($res['body'], '<time datetime="2026-10-02T00:00:00Z">02 Oct 2026 00:00:00 UTC</time>'));
            test_assert_true(str_contains($res['body'], '<time datetime="2026-10-01T00:00:00Z">01 Oct 2026 00:00:00 UTC</time>'));
            foreach (['2026-10-03T01:02:03Z','99,119','88,118','No eligible page views','None in this contract'] as $text) {
                test_assert_true(!str_contains($res['body'],$text),$text);
            }
            $fixture->actor = 2;
            test_assert_same(404,$send(query:$q)['status']);
            $fixture->actor = 1;
            $missing = $send(query:$q+['timezone'=>'America/Los_Angeles']);
            test_assert_same(422,$missing['status']);
            test_assert_true(str_contains($missing['body'],'Choose the source reporting timezone'));
            test_assert_true(!str_contains($missing['body'],'88,118'));
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$fixture->observer->calls);
        }, ['statistics_pilot_service'=>10]);
    },
    'Saved daily CSV exports an exact complete owned period without counts from another account' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-10-01',0,0,'2026-10-02 00:00:00');
            statistics_saved_day($db,'2026-10-02',19,11,'2026-10-03 00:00:00');
            statistics_saved_day($db,'2026-10-02',99119,12,'2026-10-03 00:00:00',10,2);
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $range = ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-02'];
            $query = ['download_daily'=>'1'] + $range;
            $response = $send(query:$query);
            test_assert_same(200,$response['status']);
            test_assert_same('private, no-store',$response['headers']['Cache-Control']);
            test_assert_same('attachment; filename="sitecritter-saved-daily-statistics.csv"',$response['headers']['Content-Disposition']);
            test_assert_same("Local date,Reporting timezone,Estimated visitors (daily),Page views\r\n2026-10-01,UTC,0,0\r\n2026-10-02,UTC,11,19\r\n",$response['body']);
            $partial = $send(query:array_replace($query,['end'=>'2026-10-03']));
            test_assert_same(422,$partial['status']);
            test_assert_true(!isset($partial['headers']['Content-Disposition']) && !str_contains($partial['body'],'2026-10-01'));
            test_assert_same(422,$send(query:$query+['timezone'=>'America/Los_Angeles'])['status']);
            test_assert_same(422,$send(query:array_replace($query,['download_daily'=>['1']]))['status']);
            $fixture->actor=2;
            test_assert_same(404,$send(query:$query)['status']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$fixture->observer->calls);
        }, ['statistics_pilot_service'=>10]);
    },
    'Comparison export requires two complete authorized periods and preserves zeros and labels' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture,$send): void {
            $db=$fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-09-29',6,4,'2026-09-30 00:00:00');
            statistics_saved_day($db,'2026-09-30',9,5,'2026-10-01 00:00:00',10,2);
            statistics_saved_day($db,'2026-10-01',0,0,'2026-10-02 00:00:00');
            statistics_saved_day($db,'2026-10-02',19,11,'2026-10-03 00:00:00');
            $range=['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-02'];
            $query=['download_daily'=>'comparison'] + $range;
            $missing=$send(query:$query);
            test_assert_same(422,$missing['status']);
            test_assert_true(!isset($missing['headers']['Content-Disposition']));
            test_assert_true(str_contains($send(query:$range)['body'],'Download daily totals (CSV)'));
            test_assert_true(!str_contains($send(query:$range)['body'],'Download both periods (CSV)'));
            statistics_saved_day($db,'2026-09-30',0,0,'2026-10-01 00:00:00');
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $complete=$send(query:$query);
            test_assert_same(200,$complete['status']);
            test_assert_same('attachment; filename="sitecritter-daily-statistics-comparison.csv"',$complete['headers']['Content-Disposition']);
            test_assert_same('private, no-store',$complete['headers']['Cache-Control']);
            test_assert_same("Period,Local date,Reporting timezone,Estimated visitors (daily),Page views\r\n"
                . "Selected,2026-10-01,UTC,0,0\r\nSelected,2026-10-02,UTC,11,19\r\n"
                . "Previous,2026-09-29,UTC,4,6\r\nPrevious,2026-09-30,UTC,0,0\r\n",$complete['body']);
            test_assert_true(str_contains($send(query:$range)['body'],'Download both periods (CSV)'));
            test_assert_same(422,$send(query:$query+['timezone'=>'America/Los_Angeles'])['status']);
            $fixture->actor=2;
            test_assert_same(404,$send(query:$query)['status']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$fixture->observer->calls);
        }, ['statistics_pilot_service'=>10]);
    },
    'The owner report and comparison CSV agree on actual dates when the reporting zone skipped a whole day' => static function (): void {
        $zone = 'Pacific/Apia';
        statistics_custom_hosting_fixture(static function ($fixture,$send) use ($zone): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            foreach ([
                ['2011-12-28',5,'2011-12-29 12:00:00'],
                ['2011-12-29',7,'2011-12-30 10:00:00'],
                ['2011-12-31',11,'2011-12-31 12:00:00'],
                ['2012-01-01',13,'2012-01-01 12:00:00'],
            ] as [$date,$total,$stamp]) {
                statistics_saved_day($db,$date,$total,2,$stamp,zone:$zone);
            }
            $db->exec('PRAGMA query_only=ON');
            $range = ['period'=>'custom','start'=>'2011-12-31','end'=>'2012-01-01'];
            $report = $send(query:$range);
            test_assert_same(200,$report['status']);
            test_assert_true(str_contains($report['body'],'28 Dec 2011 – 29 Dec 2011'));
            test_assert_true(str_contains($report['body'],'12 more vs previous period'));
            $csv = $send(query:['download_daily'=>'comparison'] + $range);
            test_assert_same(200,$csv['status']);
            test_assert_same("Period,Local date,Reporting timezone,Estimated visitors (daily),Page views\r\n"
                . "Selected,2011-12-31,Pacific/Apia,2,11\r\nSelected,2012-01-01,Pacific/Apia,2,13\r\n"
                . "Previous,2011-12-28,Pacific/Apia,2,5\r\nPrevious,2011-12-29,Pacific/Apia,2,7\r\n",$csv['body']);
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>$zone]);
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
    'A range without selected data links only to consecutive earlier verified dates' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db, '2026-10-01', 0, 0, '2026-10-02 07:00:00', zone:'America/Los_Angeles');
            statistics_saved_day($db, '2026-10-02', 5, 4, '2026-10-03 07:00:00', zone:'America/Los_Angeles');
            statistics_saved_day($db, '2026-10-03', 909, 50, '2026-10-04 00:00:00', 10, 2);
            $db->exec('PRAGMA query_only=ON');
            $range = ['period'=>'custom','start'=>'2026-10-04','end'=>'2026-10-06'];
            $res = $send(query:$range);
            test_assert_same(200, $res['status']);
            test_assert_true(str_contains($res['body'], 'No saved totals for the selected dates'));
            test_assert_true(str_contains($res['body'], 'Show earlier complete dates: 1 Oct 2026 to 2 Oct 2026'));
            test_assert_true(str_contains($res['body'], 'start=2026-10-01&amp;end=2026-10-02&amp;timezone=America%2FLos_Angeles'));
            test_assert_true(!str_contains($res['body'], 'Download daily totals (CSV)'));
            test_assert_same(422, $send(query:$range + ['download_daily'=>'1'])['status']);
            $fixture->actor = 2;
            test_assert_same(404, $send(query:$range)['status']);
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'America/Los_Angeles']);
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
    'A plain authorized Statistics visit uses its declared source zone and never relabels UTC data' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db=$fixture->pdo;
            statistics_saved_days_schema($db);
            $zone='America/Los_Angeles';
            $today=(new DateTimeImmutable('now',new DateTimeZone($zone)))->setTime(0,0);
            $stamp=$today->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            for ($day=1; $day<=7; $day++) {
                $date=$today->modify('-'.$day.' day')->format('Y-m-d');
                statistics_saved_day($db,$date,$day===1?3:0,$day===1?2:0,$stamp,zone:$zone);
            }
            $date=$today->modify('-1 day')->format('Y-m-d');
            statistics_saved_day($db,$date,99811,4,$stamp,zone:'UTC');
            $db->exec('PRAGMA query_only=ON');
            $plain=$send();
            test_assert_same(200,$plain['status']);
            test_assert_true(str_contains($plain['body'],'7 of 7 selected days have verified data'));
            test_assert_true(str_contains($plain['body'],'America/Los_Angeles calendar days'));
            test_assert_true(!str_contains($plain['body'],'99,811'));
            $wrong=$send(query:['timezone'=>'UTC']);
            test_assert_same(422,$wrong['status']);
            test_assert_true(str_contains($wrong['body'],'Show the last 7 days in America/Los_Angeles'));
            test_assert_true(str_contains($wrong['body'],'timezone=America%2FLos_Angeles'));
            test_assert_true(!str_contains($wrong['body'],'99,811'));
            $fixed=$send(query:['timezone'=>$zone]);
            test_assert_same($plain['body'],$fixed['body']);
        },['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'America/Los_Angeles']);
    },
    'An invalid source timezone does not silently enable UTC or affect an unpinned service' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture,$send):void {
            $res=$send();
            test_assert_same(503,$res['status']);
            test_assert_true(str_contains($res['body'],'Saved totals are temporarily unavailable'));
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'Invalid/Zone']);
        statistics_custom_hosting_fixture(static function ($fixture,$send):void {
            $res=$send();
            test_assert_same(200,$res['status']);
            test_assert_true(str_contains($res['body'],'Collection not connected'));
        }, ['statistics_pilot_service'=>999,'statistics_pilot_timezone'=>'Invalid/Zone']);
    },
    'The declared Pacific source does not finalize a 25-hour fall-back day early' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture): void {
            $db=$fixture->pdo;
            statistics_saved_days_schema($db);
            $now=new DateTimeImmutable('2026-11-02T09:00:00Z');
            $p=new StatisticsPeriod(['period'=>'custom','start'=>'2026-11-01','end'=>'2026-11-01',
                'timezone'=>'America/Los_Angeles'],$now);
            statistics_saved_day($db,'2026-11-01',18,9,'2026-11-02 07:59:59',zone:'America/Los_Angeles');
            $read=static fn():array => StatisticsSavedDays::report($db,10,1,0,$p,$now);
            try { $read(); throw new RuntimeException('Fall-back date finalized before local midnight.'); }
            catch (DomainException) {}
            $db->exec("UPDATE website_statistics_pilot_days SET finalized_at_utc='2026-11-02 08:00:00'");
            test_assert_same(18,$read()['views']);
            test_assert_same(null,$read()['previousViews']);
        });
    },
    'An empty Statistics range offers its nearest older verified day without filling missing dates' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            statistics_saved_day($db,'2026-09-29',15,7,'2026-09-30 07:00:00',zone:'America/Los_Angeles');
            statistics_saved_day($db,'2026-10-01',0,0,'2026-10-02 07:00:00',zone:'America/Los_Angeles');
            statistics_saved_day($db,'2026-10-02',91404,15,'2026-10-03 07:00:00',10,2,0,'America/Los_Angeles');
            statistics_saved_day($db,'2026-10-03',91808,37,'2026-10-04 07:00:00',10,1,40,'America/Los_Angeles');
            statistics_saved_day($db,'2026-10-04',91909,70,'2026-10-05 00:00:00');
            $noData=['period'=>'custom','start'=>'2026-10-09','end'=>'2026-10-10','timezone'=>'America/Los_Angeles'];
            $link='Open an older saved day: 2026-10-01';
            $db->exec('PRAGMA query_only=ON');
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            $res=$send(query:$noData);
            test_assert_same(200,$res['status']);
            test_assert_true(str_contains($res['body'],'No saved totals for these dates'));
            test_assert_true(str_contains($res['body'],$link));
            test_assert_true(str_contains($res['body'],'start=2026-10-01&amp;end=2026-10-01&amp;timezone=America%2FLos_Angeles'));
            test_assert_true(!str_contains($res['body'],'Download daily totals (CSV)'));
            test_assert_true(!str_contains($res['body'],'91,404') && !str_contains($res['body'],'91,808') && !str_contains($res['body'],'91,909'));
            $day=array_replace($noData,['start'=>'2026-10-01','end'=>'2026-10-01']);
            test_assert_true(str_contains($send(query:$day)['body'],'Historical saved totals'));
            test_assert_true(!str_contains($send(query:$day)['body'],$link));
            test_assert_same(422,$send(query:$noData+['download_daily'=>'1'])['status']);
            $fixture->actor=2;
            test_assert_same(404,$send(query:$noData)['status']);
            $fixture->actor=1;
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$fixture->observer->calls);
            $db->exec('PRAGMA query_only=OFF');
            $db->exec("UPDATE website_statistics_pilot_days SET finalized_at_utc='2026-10-02 06:59:59' WHERE customer_id=1 AND local_date='2026-10-01'");
            $invalid=$send(query:$noData);
            test_assert_same(200,$invalid['status']);
            test_assert_true(!str_contains($invalid['body'],'Open an older saved day'));
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'America/Los_Angeles']);
    },
];
