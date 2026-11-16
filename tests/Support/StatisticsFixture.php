<?php
declare(strict_types=1);
use App\Services\StatisticsAggregate;
use App\Services\StatisticsPeriod;

/** All identifiers and traffic here are synthetic, never loaded by application code. */
function statistics_fixture(string $state = 'ready'): array
{
    $now = new DateTimeImmutable('2026-11-08T12:00:00Z');
    $period = new StatisticsPeriod(['period'=>'custom','start'=>'2026-11-01','end'=>'2026-11-07','timezone'=>'UTC'], $now);
    $identity = ['customer'=>1,'service'=>10,'website'=>20];
    $events = []; $counts = [2,4,3,7,6,10,8];
    foreach (array_merge($period->dates(true), $period->dates()) as $dayIndex=>$day) {
        $count = $dayIndex < 7 ? 1 : $counts[$dayIndex - 7];
        for ($i=0; $i<$count; $i++) {
            $events[] = ['identity'=>$identity,'id'=>'event-'.$dayIndex.'-'.$i,'visitorDay'=>'day-'.$dayIndex.'-browser-'.($i % 3),
                'at'=>$day.'T12:00:00Z','page'=>$i % 2 + 1,'bot'=>false,'internal'=>false];
        }
    }
    $events[] = $events[10];
    foreach (['bot','internal','private'] as $flag) {
        $events[] = ['identity'=>$identity,'id'=>$flag,'visitorDay'=>'excluded','at'=>'2026-11-03T12:00:00Z',
            'page'=>$flag === 'private' ? 999 : 1,'bot'=>$flag === 'bot','internal'=>$flag === 'internal'];
    }
    $source = ['identity'=>$identity,'timezone'=>'UTC','updated'=>'2026-11-08T11:00:00Z',
        'completeDates'=>array_merge($period->dates(true),$period->dates()),'events'=>$events];
    if ($state === 'empty') { $source['events'] = []; }
    if ($state === 'partial') { $source['completeDates'] = array_values(array_diff($source['completeDates'], ['2026-11-03'])); }
    if ($state === 'stale') { $now = new DateTimeImmutable('2026-11-10T12:00:00Z'); }
    $report = $state === 'unavailable' ? StatisticsAggregate::unavailable($period) : StatisticsAggregate::build($identity,[1,2],$period,$source,$now);
    return compact('now','period','identity','events','source','report');
}
