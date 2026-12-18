<?php
declare(strict_types=1);

require_once __DIR__ . '/StatisticsCustomHostingTest.php';
require_once dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';

use App\Services\StatisticsPeriod;

return [
    'Busiest day requires a positive, complete, non-flat period and an exact total' => static function (): void {
        $period = new StatisticsPeriod(['period'=>'custom', 'start'=>'2026-10-01', 'end'=>'2026-10-04'],
            new DateTimeImmutable('2026-11-03T12:00:00Z'));
        $rows = static fn(array $views): array => array_map(
            static fn(string $date, mixed $count): array => ['date'=>$date, 'views'=>$count, 'visitors'=>null],
            $period->dates(), $views
        );
        $verified = $rows([2, 7, 0, 7]);
        test_assert_same(['index'=>3, 'label'=>'Sun, 4 Oct', 'views'=>7, 'ties'=>2], $period->busiestDay($verified, 16));
        test_assert_same(['index'=>1, 'label'=>'Fri, 2 Oct', 'views'=>7, 'ties'=>1],
            $period->busiestDay($rows([2, 7, 0, 1]), 10));
        foreach ([
            [$verified, null], [$verified, 17], [array_reverse($verified), 16],
            [$rows([0, 0, 0, 0]), 0], [$rows([1, 1, 1, 1]), 4],
            [$rows([2, null, 0, 7]), 9], [$rows([1, -1, 2, 3]), 5],
            [$rows([2, '7', 0, 7]), 16], [array_slice($verified, 0, 2), 9],
        ] as [$bad, $total]) {
            test_assert_same(null, $period->busiestDay($bad, $total));
        }
    },
    'Individual reports follow local civil days across DST, a skipped date and a leap day' => static function (): void {
        $now = new DateTimeImmutable('2026-11-10T12:00:00Z');
        foreach ([
            ['Pacific/Apia','2011-12-29','2012-01-01','2011-12-31'],
            ['America/New_York','2026-10-31','2026-11-02','2026-11-01'],
            ['Europe/London','2024-02-28','2024-03-01','2024-02-29'],
        ] as [$zone,$start,$end,$expected]) {
            $range = new StatisticsPeriod(['period'=>'custom','start'=>$start,'end'=>$end,'timezone'=>$zone], $now);
            parse_str((string) $range->singleDayQuery(1), $query);
            test_assert_same(['period'=>'custom','start'=>$expected,'end'=>$expected,'timezone'=>$zone], $query);
            $single = new StatisticsPeriod($query, $now);
            test_assert_same([$expected], $single->dates());
            test_assert_same(null, $single->singleDayQuery(0));
            test_assert_same(null, $range->singleDayQuery(3));
            test_assert_same(null, $range->singleDayQuery(-1));
        }
    },
    'Comparison day links use their own civil dates and reject unsupported years' => static function (): void {
        $now = new DateTimeImmutable('2026-11-10T12:00:00Z');
        $range = new StatisticsPeriod(['period'=>'custom','start'=>'2012-01-01','end'=>'2012-01-02',
            'timezone'=>'Pacific/Apia'], $now);
        parse_str((string) $range->singleDayQuery(0, true), $query);
        test_assert_same(['period'=>'custom','start'=>'2011-12-29','end'=>'2011-12-29','timezone'=>'Pacific/Apia'], $query);
        parse_str((string) $range->singleDayQuery(1, true), $query);
        test_assert_same(['period'=>'custom','start'=>'2011-12-31','end'=>'2011-12-31','timezone'=>'Pacific/Apia'], $query);
        $earliest = new StatisticsPeriod(['period'=>'custom','start'=>'2000-01-01','end'=>'2000-01-02'], $now);
        test_assert_same(null, $earliest->singleDayQuery(0, true));
        test_assert_same(null, $range->singleDayQuery(2, true));
    },
    'Partial ranges recover verified page views even when a source does not estimate visitors' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            foreach (['2026-10-01'=>0, '2026-10-02'=>17, '2026-10-03'=>17] as $date => $views) {
                statistics_saved_day($db, $date, $views, null, '2026-10-05 10:00:00', zone:'America/New_York');
            }
            statistics_saved_day($db, '2026-10-04', 99773, 7, '2026-10-05 10:00:00', customer:2, zone:'America/New_York');
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only=ON');
            $report = $send(query:['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-04']);
            test_assert_same(200, $report['status']);
            test_assert_true(!str_contains($report['body'], 'Busiest day'));
            test_assert_true(!str_contains($report['body'], '99,773'));
            [$doc, $xpath] = statistics_custom_hosting_dom($report['body']);
            $range = $xpath->query('//a[text()="Show complete dates: 1 Oct 2026 to 3 Oct 2026"]/@href')->item(0)?->nodeValue;
            test_assert_same('/services/10/statistics?period=custom&start=2026-10-01&end=2026-10-03&timezone=America%2FNew_York', $range);
            parse_str((string) parse_url($range, PHP_URL_QUERY), $query);
            $complete = $send(query:$query);
            test_assert_same(200, $complete['status']);
            test_assert_true(str_contains($complete['body'], 'Latest of 2 tied days'));
            test_assert_true(str_contains($complete['body'], 'Page views are still available.'));
            test_assert_true(!str_contains($complete['body'], 'Compare visitor estimates day by day'));
            [$doc, $xpath] = statistics_custom_hosting_dom($complete['body']);
            $peak = $xpath->query('//a[text()="Open day report"]/@href')->item(0)?->nodeValue;
            test_assert_same('/services/10/statistics?period=custom&start=2026-10-03&end=2026-10-03&timezone=America%2FNew_York&range_start=2026-10-01&range_end=2026-10-03', $peak);
            parse_str((string) parse_url($peak, PHP_URL_QUERY), $day);
            $detail = $send(query:$day);
            test_assert_same(200, $detail['status']);
            test_assert_same('private, no-store', $detail['headers']['Cache-Control']);
            test_assert_true(!str_contains($detail['body'], 'Open day report'));
            test_assert_true(!str_contains($detail['body'], 'data-day-controls'));
            [$doc, $xpath] = statistics_custom_hosting_dom($detail['body']);
            $back = $xpath->query('//a[text()="Back to the original date range"]/@href')->item(0)?->nodeValue;
            test_assert_same($range . '#statistics-traffic-table', $back);
            test_assert_true(str_contains($detail['body'], 'class="stats-value">17<'));
            $fixture->actor = 2;
            test_assert_same(404, $send(query:$day)['status']);
            test_assert_same($before, $db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0, $fixture->observer->calls);
        }, ['statistics_pilot_service'=>10, 'statistics_pilot_timezone'=>'America/New_York']);
    },
    'A statistics day returns only to its valid completed selected or comparative range' => static function (): void {
        $now = new DateTimeImmutable('2026-11-16T12:00:00Z');
        $selected = ['period'=>'custom', 'start'=>'2026-11-01', 'end'=>'2026-11-03', 'timezone'=>'America/New_York'];
        $range = new StatisticsPeriod($selected, $now);
        foreach ([false, true] as $previous) {
            parse_str((string) $range->singleDayWithRangeQuery(0, $previous), $query);
            test_assert_same($selected['start'], $query['range_start']);
            test_assert_same($selected['end'], $query['range_end']);
            $day = new StatisticsPeriod($query, $now);
            parse_str((string) $day->sourceRangeQuery($query['range_start'], $query['range_end']), $back);
            test_assert_same($selected, $back);
            foreach ([[null, null], ['//bad.tld/', $selected['end']], [[$selected['start']], $selected['end']],
                ['2025-11-01', '2025-11-02'], ['2026-11-01', '2026-11-16'], ['2026-11-03', '2026-11-01'],
                ['2026-11-01', '2026-11-01']] as [$start, $end]) {
                test_assert_same(null, $day->sourceRangeQuery($start, $end));
            }
        }
        test_assert_same(null, $range->sourceRangeQuery($selected['start'], $selected['end']));
    },
];
