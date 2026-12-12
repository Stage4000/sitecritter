<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

/**
 * Storage for the registered customer statistics route.
 *
 * @psalm-api
 */
final class StatisticsSavedDays
{
    /** Reads a maximum of 62 finalized daily rows tied to current ownership and website binding.
     * @return array<mixed>
     */
    public static function report(PDO $pdo, int $service, int $customer, int $website, StatisticsPeriod $period, DateTimeImmutable $now): array
    {
        $query = $pdo->prepare("SELECT a.local_date, a.views, a.visitor_days, a.finalized_at_utc
            FROM website_statistics_pilot_days a
            JOIN services s ON s.id=a.service_id AND s.customer_id=a.customer_id AND s.service_type='website_hosting'
            LEFT JOIN websites w ON w.service_id=s.id
            WHERE a.service_id=:service AND a.customer_id=:customer AND a.website_binding=:website
              AND a.website_binding=COALESCE(w.id,0) AND a.reporting_zone=:zone
              AND (SELECT COUNT(*) FROM websites exact_website WHERE exact_website.service_id=s.id)<=1
              AND a.local_date BETWEEN :first AND :last
            ORDER BY a.local_date LIMIT 63");
        $query->execute(['service'=>$service,'customer'=>$customer,'website'=>$website,'zone'=>$period->timezone,
            'first'=>$period->previousStart->format('Y-m-d'),'last'=>$period->end->format('Y-m-d')]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return self::emptyReport($period, 'noSavedDays');
        }
        $currentDates = $period->dates();
        $priorDates = $period->dates(true);
        $allowed = array_fill_keys(array_merge($currentDates, $priorDates), true);
        $utc = new DateTimeZone('UTC');
        $zone = $period->zone;
        $saved = [];
        $latest = null;
        foreach ($rows as $row) {
            $day = self::verifiedDay($row, $zone, $utc, $now);
            $date = $day['date'];
            if (!isset($allowed[$date]) || isset($saved[$date])) {
                throw new DomainException('Invalid saved daily statistics.');
            }
            $finalized = $day['finalized'];
            $saved[$date] = ['date'=>$date,'views'=>$day['views'],'visitors'=>$day['visitors'],
                'finalizedAt'=>$finalized->format('Y-m-d\TH:i:s\Z')];
            // The freshest saved selected day represents when this period was last finalized.
            if (in_array($date, $currentDates, true) && ($latest === null || $finalized > $latest)) {
                $latest = $finalized;
            }
        }
        $daily = static fn(array $dates): array => array_map(
            static fn (string $date): array => $saved[$date] ?? ['date'=>$date,'views'=>null,'visitors'=>null],
            $dates
        );
        $current = $daily($currentDates);
        $previous = $daily($priorDates);
        $complete = !in_array(null, array_column($current,'views'), true);
        $priorComplete = !in_array(null, array_column($previous,'views'), true);
        $visitorCounts = array_column($current, 'visitors');
        $priorVisitorCounts = array_column($previous, 'visitors');
        return ['state'=>!$complete ? 'partial' : ($latest !== null && $now->getTimestamp()-$latest->getTimestamp()>86400 ? 'stale' : 'ready'),
            'savedPilot'=>true,'updated'=>$latest?->format('Y-m-d\TH:i:s\Z'),'pages'=>[],
            'views'=>$complete ? array_sum(array_column($current,'views')) : null,
            'visitors'=>!in_array(null, $visitorCounts, true) ? array_sum($visitorCounts) : null,
            'previousViews'=>$priorComplete ? array_sum(array_column($previous,'views')) : null,
            'previousVisitors'=>!in_array(null, $priorVisitorCounts, true) ? array_sum($priorVisitorCounts) : null,
            'daily'=>$current,'previousDaily'=>$previous];
    }

    /** @return array{query:string,label:string}|null */
    public static function olderSavedDay(PDO $pdo, int $service, int $customer, int $website,
        StatisticsPeriod $period, DateTimeImmutable $now): ?array
    {
        return self::neighboringSavedDay($pdo, $service, $customer, $website, $period, $now, false);
    }

    /**
     * At most one indexed saved day in each direction, tied anew to the
     * current owner and exact website binding. Never fills a missing date.
     * @return array{query:string,label:string}|null
     */
    public static function neighboringSavedDay(PDO $pdo, int $service, int $customer, int $website,
        StatisticsPeriod $period, DateTimeImmutable $now, bool $newer): ?array
    {
        $boundary = ($newer ? $period->end : $period->previousStart)->format('Y-m-d');
        $today = $now->setTimezone($period->zone)->format('Y-m-d');
        if ($newer ? $boundary >= $today : $boundary <= '2000-01-01') { return null; }
        $dateBound = $newer ? 'a.local_date > :boundary' : 'a.local_date < :boundary';
        $direction = $newer ? 'ASC' : 'DESC';
        $query = $pdo->prepare("SELECT a.local_date,a.views,a.visitor_days,a.finalized_at_utc
            FROM website_statistics_pilot_days a
            JOIN services s ON s.id=a.service_id AND s.customer_id=a.customer_id AND s.service_type='website_hosting'
            LEFT JOIN websites w ON w.service_id=s.id
            WHERE a.service_id=:service AND a.customer_id=:customer AND a.website_binding=:website
              AND a.website_binding=COALESCE(w.id,0) AND a.reporting_zone=:zone
              AND (SELECT COUNT(*) FROM websites exact_website WHERE exact_website.service_id=s.id)<=1
              AND a.local_date >= '2000-01-01' AND a.local_date < :today AND $dateBound
            ORDER BY a.local_date $direction LIMIT 1");
        $query->execute(['service'=>$service,'customer'=>$customer,'website'=>$website,
            'zone'=>$period->timezone,'boundary'=>$boundary,'today'=>$today]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row === false) { return null; }
        try {
            $day = self::verifiedDay($row,$period->zone,new DateTimeZone('UTC'),$now);
        } catch (DomainException) {
            return null;
        }
        $date = $day['date'];
        return [
            'query'=>http_build_query(['period'=>'custom','start'=>$date,'end'=>$date,'timezone'=>$period->timezone], '', '&', PHP_QUERY_RFC3986),
            'label'=>$date,
        ];
    }

    /**
     * @param array<mixed> $row
     * @return array{date:string,views:int,visitors:int|null,finalized:DateTimeImmutable}
     */
    public static function verifiedDay(array $row, DateTimeZone $zone, DateTimeZone $utc, DateTimeImmutable $now): array
    {
        $date = $row['local_date'] ?? null;
        $views = filter_var($row['views'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>100000000]]);
        $visitors = array_key_exists('visitor_days', $row) && $row['visitor_days'] === null
            ? null
            : filter_var($row['visitor_days'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>100000000]]);
        $stamp = $row['finalized_at_utc'] ?? null;
        $boundary = is_string($date) && strlen($date) === 10 ? DateTimeImmutable::createFromFormat('!Y-m-d',$date,$zone) : false;
        $finalized = is_string($stamp) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stamp, $utc) : false;
        if (!is_string($date) || !$boundary || $boundary->format('Y-m-d') !== $date || $views === false
            || $visitors === false || ($visitors !== null && $visitors > $views) || !$finalized || $finalized->format('Y-m-d H:i:s') !== $stamp
            || $finalized > $now || $finalized < $boundary->modify('tomorrow')) {
            throw new DomainException('Invalid saved daily statistics.');
        }
        return ['date'=>$date,'views'=>$views,'visitors'=>$visitors,'finalized'=>$finalized];
    }

    /** @return array<mixed> */
    public static function emptyReport(StatisticsPeriod $period, string $state): array
    {
        return ['state'=>$state,'savedPilot'=>true] + StatisticsAggregate::unavailable($period);
    }
}
