<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/**
 * Compare two aggregate reads with a fixed synthetic control; never imports or selects a source.
 * @psalm-api Private source-acceptance component, intentionally off the request path.
 */
final class StatisticsShadowDay
{
    private const MAX_ROUTES = 256;
    private const MAX_VIEWS = 100000000;

    /**
     * The caller pins identity and an opaque descriptor for one source, origin and counting policy
     * independently of the candidate results. Routes are synthetic opaque IDs, never URL paths.
     *
     * @param array<mixed> $authority
     * @return array{scope_sha256:string,start_utc:string,end_utc:string,routes:list<int>}
     */
    public static function plan(array $authority, DateTimeImmutable $now): array
    {
        if (!self::keys($authority,['service_id','customer_id','website_binding','reporting_zone','date','source_binding_sha256','routes'])
            || !is_int($authority['service_id']) || $authority['service_id'] < 1
            || !is_int($authority['customer_id']) || $authority['customer_id'] < 1
            || !is_int($authority['website_binding']) || $authority['website_binding'] < 0
            || !is_string($authority['reporting_zone']) || !StatisticsPeriod::allowsTimezone($authority['reporting_zone'])
            || !is_string($authority['date']) || strlen($authority['date']) !== 10
            || !is_string($authority['source_binding_sha256'])
            || preg_match('/\A[a-f0-9]{64}\z/D',$authority['source_binding_sha256']) !== 1
            || $authority['source_binding_sha256'] === str_repeat('0',64)
            || !is_array($authority['routes']) || !array_is_list($authority['routes'])
            || count($authority['routes']) < 1 || count($authority['routes']) > self::MAX_ROUTES) {
            self::refuse();
        }
        $zone = new DateTimeZone($authority['reporting_zone']);
        $start = DateTimeImmutable::createFromFormat('!Y-m-d',$authority['date'],$zone);
        if ($start === false || $start->format('Y-m-d') !== $authority['date'] || (int)$start->format('Y') < 2000) {
            self::refuse();
        }
        $end = $start->modify('tomorrow');
        if ($end > $now) { self::refuse(); }

        $seen = [];
        foreach ($authority['routes'] as $id) {
            if (!is_int($id) || $id < 1 || isset($seen[$id])) { self::refuse(); }
            $seen[$id] = true;
        }
        $routes = array_keys($seen);
        sort($routes,SORT_NUMERIC);
        $startUtc = self::utc($start);
        $endUtc = self::utc($end);
        return ['scope_sha256'=>hash('sha256',json_encode([
            'sitecritter-statistics-shadow-day-v1', $authority['service_id'], $authority['customer_id'],
            $authority['website_binding'], $authority['reporting_zone'], $authority['date'],
            $authority['source_binding_sha256'], $startUtc, $endUtc, $routes,
        ],JSON_THROW_ON_ERROR)), 'start_utc'=>$startUtc,'end_utc'=>$endUtc,'routes'=>$routes];
    }

    /**
     * Exact comparison is only a result for the supplied control, not proof of provider accuracy or approval.
     *
     * @param array<mixed> $authority
     * @param array<mixed> $control
     * @param array<mixed> $first
     * @param array<mixed> $second
     * @return array{result:'matches_control'|'counts_changed'|'does_not_match_control',route_count:int,source_approved:false,import_authorized:false}
     */
    public static function compare(array $authority, array $control, array $first, array $second, DateTimeImmutable $now): array
    {
        $scope = self::plan($authority,$now);
        $firstTime = self::at($first,$scope,$now);
        $secondTime = self::at($second,$scope,$now);
        if ($secondTime <= $firstTime) { self::refuse(); }
        $expected = self::counts($control,$scope['routes']);
        $one = self::counts($first['rows'],$scope['routes']);
        $two = self::counts($second['rows'],$scope['routes']);
        $result = $one !== $two ? 'counts_changed' : ($two !== $expected ? 'does_not_match_control' : 'matches_control');
        return ['result'=>$result,'route_count'=>count($scope['routes']),'source_approved'=>false,'import_authorized'=>false];
    }

    /**
     * @param array<mixed> $probe
     * @param array{scope_sha256:string,start_utc:string,end_utc:string,routes:list<int>} $scope
     * @phpstan-assert array{rows:array<mixed>} $probe
     * @psalm-assert array{rows:array<mixed>} $probe
     */
    private static function at(array $probe, array $scope, DateTimeImmutable $now): DateTimeImmutable
    {
        if (!self::keys($probe,['scope_sha256','start_utc','end_utc','observed_at_utc','coverage','quality','truncated','rows'])
            || $probe['scope_sha256'] !== $scope['scope_sha256'] || $probe['start_utc'] !== $scope['start_utc']
            || $probe['end_utc'] !== $scope['end_utc'] || $probe['coverage'] !== 'complete' || $probe['quality'] !== 'exact'
            || $probe['truncated'] !== false || !is_array($probe['rows'])) {
            self::refuse();
        }
        $at = SavedTimestamp::parse($probe['observed_at_utc']);
        if ($at === null || self::utc($at) !== $probe['observed_at_utc'] || $at > $now
            || self::utc($at) < $scope['end_utc']) {
            self::refuse();
        }
        return $at;
    }

    /**
     * @param array<mixed> $rows
     * @param list<int> $routes
     * @return array<int,int>
     */
    private static function counts(array $rows, array $routes): array
    {
        if (!array_is_list($rows) || count($rows) !== count($routes)) { self::refuse(); }
        $wanted = array_fill_keys($routes,true);
        $counts = [];
        $total = 0;
        foreach ($rows as $entry) {
            if (!is_array($entry) || !self::keys($entry,['route_id','views'])
                || !is_int($entry['route_id']) || !isset($wanted[$entry['route_id']])
                || isset($counts[$entry['route_id']]) || !is_int($entry['views']) || $entry['views'] < 0
                || $entry['views'] > self::MAX_VIEWS - $total) {
                self::refuse();
            }
            $counts[$entry['route_id']] = $entry['views'];
            $total += $entry['views'];
        }
        ksort($counts,SORT_NUMERIC);
        return $counts;
    }

    /**
     * @param array<mixed> $record
     * @param list<string> $names
     */
    private static function keys(array $record, array $names): bool
    {
        return count($record) === count($names) && array_diff_key(array_fill_keys($names,true),$record) === [];
    }

    private static function utc(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private static function refuse(): never
    {
        throw new DomainException('The synthetic statistics comparison is incomplete or outside the reviewed scope.');
    }
}
