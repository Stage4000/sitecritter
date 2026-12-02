<?php
declare(strict_types=1);
use App\Services\StatisticsPeriod;

return [
    'Statistics adjacent periods preserve calendar length timezone and round trips through DST' => static function (): void {
        $now = new DateTimeImmutable('2026-11-10T12:00:00Z');
        $period = new StatisticsPeriod(['period'=>'custom','start'=>'2026-11-01','end'=>'2026-11-02','timezone'=>'America/New_York'], $now);
        parse_str((string) $period->adjacentQuery(false), $query);
        test_assert_same(['period'=>'custom','start'=>'2026-10-30','end'=>'2026-10-31','timezone'=>'America/New_York'], $query);
        $previous = new StatisticsPeriod($query, $now);
        parse_str((string) $previous->adjacentQuery(true), $return);
        $restored = new StatisticsPeriod($return, $now);
        test_assert_same($period->dates(), $restored->dates());
        test_assert_same(49*3600, $restored->end->modify('+1 day')->getTimestamp()-$restored->start->getTimestamp());
        parse_str((string) $period->adjacentQuery(true), $query);
        test_assert_same('2026-11-03', $query['start']);
        test_assert_same('2026-11-04', $query['end']);
    },
    'Statistics forward navigation never offers today including local midnight and partial adjacent ranges' => static function (): void {
        $now = new DateTimeImmutable('2026-11-02T16:00:00Z');
        foreach (['7', '30'] as $preset) {
            $period = new StatisticsPeriod(['period'=>$preset,'timezone'=>'Asia/Tokyo'], $now);
            test_assert_same(null, $period->adjacentQuery(true));
            parse_str((string) $period->adjacentQuery(false), $query);
            $previous = new StatisticsPeriod($query, $now);
            test_assert_same((int) $preset, $previous->days);
            test_assert_same('Asia/Tokyo', $previous->timezone);
        }
        $period = new StatisticsPeriod(['period'=>'custom','start'=>'2026-10-30','end'=>'2026-10-31','timezone'=>'UTC'], $now);
        test_assert_same(null, $period->adjacentQuery(true), 'The next two-day block would include November 2.');
    },
    'Statistics navigation respects the year 2000 floor and handles leap-month boundaries' => static function (): void {
        $now = new DateTimeImmutable('2026-11-10T12:00:00Z');
        $first = new StatisticsPeriod(['period'=>'custom','start'=>'2000-01-01','end'=>'2000-01-07'], $now);
        test_assert_same(null, $first->adjacentQuery(false));
        $period = new StatisticsPeriod(['period'=>'custom','start'=>'2024-03-01','end'=>'2024-03-31'], $now);
        parse_str((string) $period->adjacentQuery(false), $query);
        test_assert_same('2024-01-30', $query['start']);
        test_assert_same('2024-02-29', $query['end']);
        test_assert_same(31, (new StatisticsPeriod($query, $now))->days);
    },
];
