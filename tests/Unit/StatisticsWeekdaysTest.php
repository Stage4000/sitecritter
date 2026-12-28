<?php
declare(strict_types=1);

require_once __DIR__ . '/StatisticsCustomHostingTest.php';
require_once dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';

use App\Services\StatisticsPeriod;

return [
    'Weekday averages compare the same local weekdays in uneven ranges and retain every source date' => static function (): void {
        $period = new StatisticsPeriod(['period'=>'custom', 'start'=>'2026-10-01', 'end'=>'2026-10-15', 'timezone'=>'Asia/Tokyo'],
            new DateTimeImmutable('2026-11-01T00:00:00Z'));
        $rows = static fn(array $dates): array => array_map(static fn(string $date, int $index): array =>
            ['date'=>$date, 'views'=>$index, 'visitors'=>null], $dates, array_keys($dates));
        $current = $rows($period->dates());
        $previous = $rows($period->dates(true));
        $now = $period->weekdayViews($current, 105);
        $before = $period->weekdayViews($previous, 105, true);
        test_assert_same(range(1, 7), array_keys($now));
        test_assert_same('Thursday', $now[4]['name']);
        test_assert_same(21, $now[4]['views']);
        test_assert_same(7.0, $now[4]['average']);
        test_assert_same([0,7,14], array_column($now[4]['samples'], 'index'));
        test_assert_same([0,7,14], array_column($now[4]['samples'], 'views'));
        test_assert_same(['2026-09-17','2026-09-24'], array_column($before[4]['samples'], 'date'));
        test_assert_same(4.5, $before[4]['average']);
        test_assert_same(105, array_sum(array_column($now, 'views')));
        test_assert_same([], $period->weekdayViews($previous, 105));
        test_assert_same([], $period->weekdayViews($current, 105, true));
        test_assert_same([], $period->weekdayViews($current, 104));
        test_assert_same([], $period->weekdayViews($current, null));
        test_assert_same([], $period->weekdayViews(array_reverse($current), 105));
        test_assert_same([], $period->weekdayViews(array_slice($current, 1), 105));
        foreach ([null, '0', -1, 0.0, false] as $invalid) {
            $current[0]['views'] = $invalid;
            test_assert_same([], $period->weekdayViews($current, $invalid === -1 ? 104 : 105));
        }
    },
    'Weekday patterns require two real samples per weekday, including across clock and civil date changes' => static function (): void {
        foreach ([
            ['America/New_York', '2025-03-02', '2025-03-15', 7],
            ['America/New_York', '2025-10-26', '2025-11-08', 7],
            ['UTC', '2026-01-01', '2026-01-13', 0],
            // Apia skipped Friday, 30 December. Fourteen real dates contain just one Friday.
            ['Pacific/Apia', '2011-12-23', '2012-01-05', 0],
            ['Pacific/Apia', '2011-12-22', '2012-01-05', 0],
            ['Pacific/Apia', '2011-12-22', '2012-01-06', 7],
        ] as [$zone, $start, $end, $expected]) {
            $period = new StatisticsPeriod(['period'=>'custom','start'=>$start,'end'=>$end,'timezone'=>$zone],
                new DateTimeImmutable('2026-02-01T12:00:00Z'));
            $rows = array_map(static fn(string $date): array => ['date'=>$date, 'views'=>0], $period->dates());
            $weekdays = $period->weekdayViews($rows, 0);
            test_assert_same($expected, count($weekdays));
            if ($expected > 0) {
                test_assert_same(0.0, $weekdays[5]['average']);
                test_assert_same(2, count($weekdays[5]['samples']));
            }
        }
    },
    'The weekday report uses only the authorized complete period and safe return targets' => static function (): void {
        statistics_custom_hosting_fixture(static function ($fixture, $send): void {
            $db = $fixture->pdo;
            statistics_saved_days_schema($db);
            for ($day = 1; $day <= 14; $day++) {
                statistics_saved_day($db, sprintf('2026-10-%02d', $day), $day, null, '2026-10-17 09:00:00');
            }
            statistics_saved_day($db, '2026-10-15', 99773, null, '2026-10-17 09:00:00', customer:2);
            $db->exec('PRAGMA query_only=ON');
            $range = ['period'=>'custom','start'=>'2026-10-01','end'=>'2026-10-14','timezone'=>'UTC'];
            $complete = $send(query:$range + ['table'=>'weekday-4']);
            test_assert_same(200, $complete['status']);
            [, $xpath] = statistics_custom_hosting_dom($complete['body']);
            test_assert_same(7, $xpath->query('//*[@id="statistics-weekdays"]/details')->length);
            test_assert_same(1, $xpath->query('//details[@open]/summary[@id="statistics-weekday-4"]')->length);
            test_assert_same(14, $xpath->query('//*[@id="statistics-weekdays"]//a')->length);
            test_assert_true(!str_contains($complete['body'], '99,773'));
            $partial = $send(query:['end'=>'2026-10-15','table'=>'weekday-4'] + $range);
            test_assert_true(!str_contains($partial['body'], 'id="statistics-weekdays"'));
            test_assert_true(str_contains($partial['body'], 'id="statistics-weekday-4" tabindex="-1"'));
            test_assert_true(!str_contains($partial['body'], '99,773'));
            $single = ['period'=>'custom', 'start'=>'2026-10-01', 'end'=>'2026-10-01',
                'range_start'=>$range['start'], 'range_end'=>$range['end'], 'timezone'=>'UTC'];
            foreach (['weekday-0', 'weekday-8', 'weekday-4&jump=1', 'weekday-4' . "\n", ['weekday-2']] as $bad) {
                $result = $send(query:$single + ['range_table'=>$bad]);
                test_assert_true(str_contains($result['body'], '#statistics-traffic-table">Back to the original date range'));
                test_assert_true(!str_contains($result['body'], 'jump='));
            }
        }, ['statistics_pilot_service'=>10,'statistics_pilot_timezone'=>'UTC']);
    },
];
