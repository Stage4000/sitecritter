<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/** Pure bounded presentation contract. No storage, ingestion, network or live adapter. */
final class StatisticsAggregate
{
    /** @return array<mixed> */
    public static function unavailable(StatisticsPeriod $period): array
    {
        return ['state'=>'unavailable', 'updated'=>null, 'views'=>null, 'visitors'=>null,
            'previousViews'=>null, 'previousVisitors'=>null, 'pages'=>[],
            'daily'=>array_map(static fn(string $date): array => ['date'=>$date, 'views'=>null, 'visitors'=>null], $period->dates()),
            'previousDaily'=>[]];
    }

    /** The caller must supply server-verified site identity and a public page-ID allowlist.
     * All event fields are synthetic in this slice. Unknown coverage is never zero.
     * @param array{customer:int,service:int,website:int} $identity
     * @param list<int> $publicPages
     * @param array<mixed> $source
     * @return array<mixed>
     */
    public static function build(array $identity, array $publicPages, StatisticsPeriod $period, array $source, DateTimeImmutable $now): array
    {
        if (min($identity) < 1 || ($source['identity'] ?? null) !== $identity || ($source['timezone'] ?? null) !== $period->timezone) {
            throw new DomainException('Statistics source identity mismatch.');
        }
        $events = $source['events'] ?? null; $coverage = $source['completeDates'] ?? null;
        if (!is_array($events) || count($events) > 10000 || !is_array($coverage) || count($coverage) > 62 || count($publicPages) > 500) {
            throw new DomainException('Statistics source exceeds the bounded contract.');
        }
        $stamp = $source['updated'] ?? null;
        if (!is_string($stamp) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $stamp)) { throw new DomainException('Invalid update time.'); }
        $updated = new DateTimeImmutable($stamp);
        if ($updated->format('Y-m-d\TH:i:s\Z') !== $stamp || $updated > $now) { throw new DomainException('Invalid update time.'); }
        $dates = array_merge($period->dates(true), $period->dates());
        foreach ($coverage as $date) { if (!is_string($date) || !in_array($date, $dates, true)) { throw new DomainException('Invalid coverage date.'); } }
        $buckets = []; $seen = []; $pages = [];
        foreach ($dates as $date) { $buckets[$date] = ['date'=>$date, 'views'=>0, 'tokens'=>[]]; }
        foreach ($events as $event) {
            if (!is_array($event) || ($event['identity'] ?? null) !== $identity) { throw new DomainException('Cross-site event refused.'); }
            if (array_diff(array_keys($event), ['identity','id','visitorDay','at','page','bot','internal']) !== []) {
                throw new DomainException('Unexpected event fields; URLs and identifying metadata are not accepted.');
            }
            $id = $event['id'] ?? null; $token = $event['visitorDay'] ?? null; $time = $event['at'] ?? null; $page = $event['page'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $id)
                || !is_string($token) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $token)
                || !is_int($page) || !is_string($time) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $time)
                || !is_bool($event['bot'] ?? null) || !is_bool($event['internal'] ?? null)) { throw new DomainException('Invalid statistics event.'); }
            $instant = new DateTimeImmutable($time);
            if ($instant->format('Y-m-d\TH:i:s\Z') !== $time || $instant > $updated) { throw new DomainException('Invalid event time.'); }
            $date = $instant->setTimezone(new DateTimeZone($period->timezone))->format('Y-m-d');
            if (!isset($buckets[$date])) { throw new DomainException('Event outside requested coverage.'); }
            // Compare canonical accepted fields, independent of input key order.
            $value = [$token,$time,$page,$event['bot'],$event['internal']];
            if (isset($seen[$id])) {
                if ($seen[$id] !== $value) { throw new DomainException('Conflicting duplicate event.'); }
                continue;
            }
            $seen[$id] = $value;
            if ($event['bot'] || $event['internal'] || !in_array($page, $publicPages, true) || !in_array($date, $coverage, true)) { continue; }
            $buckets[$date]['views']++;
            $buckets[$date]['tokens'][$token] = true;
            if (in_array($date, $period->dates(), true)) { $pages[$page] = ($pages[$page] ?? 0) + 1; }
        }
        $daily = [];
        foreach ($dates as $date) {
            $known = in_array($date, $coverage, true);
            $daily[$date] = ['date'=>$date, 'views'=>$known ? $buckets[$date]['views'] : null,
                'visitors'=>$known ? count($buckets[$date]['tokens']) : null];
        }
        $current = array_map(static fn(string $d): array => $daily[$d], $period->dates());
        $previous = array_map(static fn(string $d): array => $daily[$d], $period->dates(true));
        $complete = !in_array(null, array_column($current, 'views'), true);
        $previousComplete = !in_array(null, array_column($previous, 'views'), true);
        $ranked = [];
        if ($complete) { foreach ($pages as $page=>$views) { $ranked[] = ['page'=>$page, 'views'=>$views]; } }
        usort($ranked, static fn(array $a, array $b): int => ($b['views'] <=> $a['views']) ?: ($a['page'] <=> $b['page']));
        return ['state'=>!$complete ? 'partial' : ($now->getTimestamp() - $updated->getTimestamp() > 86400 ? 'stale' : 'ready'),
            'updated'=>$stamp, 'views'=>$complete ? array_sum(array_column($current, 'views')) : null,
            'visitors'=>$complete ? array_sum(array_column($current, 'visitors')) : null,
            'previousViews'=>$previousComplete ? array_sum(array_column($previous, 'views')) : null,
            'previousVisitors'=>$previousComplete ? array_sum(array_column($previous, 'visitors')) : null,
            'daily'=>$current, 'previousDaily'=>$previous, 'pages'=>$ranked];
    }
}
