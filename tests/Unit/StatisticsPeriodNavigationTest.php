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
    'Statistics counts both calendar labels when the first midnight was skipped' => static function (): void {
        $zone = 'America/Sao_Paulo';
        $now = new DateTimeImmutable('2018-11-08T12:00:00Z');
        $period = new StatisticsPeriod(['period'=>'custom', 'start'=>'2018-11-04', 'end'=>'2018-11-05', 'timezone'=>$zone], $now);
        test_assert_same(['2018-11-04','2018-11-05'], $period->dates());
        test_assert_same(['2018-11-02','2018-11-03'], $period->dates(true));
        parse_str((string) $period->adjacentQuery(true), $next);
        test_assert_same(['2018-11-06','2018-11-07'], (new StatisticsPeriod($next, $now))->dates());
        $preset = new StatisticsPeriod(['timezone'=>$zone], new DateTimeImmutable('2018-11-04T04:00:00Z'));
        test_assert_same(['2018-10-28','2018-10-29','2018-10-30','2018-10-31','2018-11-01','2018-11-02','2018-11-03'], $preset->dates());
        test_assert_same(null, $preset->adjacentQuery(true));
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
    'Partial saved statistics offers the longest complete calendar run including known zero and favors later ties' => static function (): void {
        $now = new DateTimeImmutable('2026-11-15T12:00:00Z');
        $period = new StatisticsPeriod(['period'=>'custom','start'=>'2026-10-30','end'=>'2026-11-06','timezone'=>'America/New_York'], $now);
        $make = static fn(array $values): array => array_map(static fn(string $date, ?int $count): array =>
            ['date'=>$date,'views'=>$count,'visitors'=>$count], $period->dates(), $values);
        $range = $period->completeSubrange($make([3, null, 0, 0, 4, null, 2, 1]));
        test_assert_same('1 Nov 2026 to 3 Nov 2026', $range['label'] ?? null);
        parse_str($range['query'] ?? '', $query);
        test_assert_same(['period'=>'custom','start'=>'2026-11-01','end'=>'2026-11-03','timezone'=>'America/New_York'], $query);
        $tie = $period->completeSubrange($make([1,0,null,null,0,2,null,0]));
        test_assert_same('3 Nov 2026 to 4 Nov 2026', $tie['label'] ?? null);
        $one = $period->completeSubrange($make([null,null,null,null,null,null,null,0]));
        test_assert_same('6 Nov 2026', $one['label'] ?? null);
        test_assert_same(null, $period->completeSubrange($make(array_fill(0, 8, 0))));
        test_assert_same(null, $period->completeSubrange($make(array_fill(0, 8, null))));
        test_assert_same(null, $period->completeSubrange(array_reverse($make([3,null,0,0,4,null,2,1]))));
        test_assert_same(null, $period->completeSubrange([]));
    },
];
