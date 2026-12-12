<?php
declare(strict_types=1);

use App\Services\StatisticsShadowDay;

$context = static fn (string $date = '2026-03-08', int $website = 812): array => [
    'service_id'=>17,'customer_id'=>22,'website_binding'=>$website,'reporting_zone'=>'America/Los_Angeles',
    'date'=>$date,'source_binding_sha256'=>hash('sha256','synthetic source, exact host, reviewed route set'),
    'routes'=>[42,41],
];
$rows = [['route_id'=>41,'views'=>6],['route_id'=>42,'views'=>0]];
$clock = new DateTimeImmutable('2026-12-11T15:00:00Z');
$probe = static function (array $plan, string $at, array $rows): array {
    unset($plan['routes']);
    return $plan + ['observed_at_utc'=>$at,'coverage'=>'complete','quality'=>'exact','truncated'=>false,'rows'=>$rows];
};
$first = static fn (array $plan, array $rows): array => $probe($plan,'2026-12-11T13:00:00Z',$rows);
$second = static fn (array $plan, array $rows): array => $probe($plan,'2026-12-11T14:00:00Z',$rows);

return [
    'Source shadow windows use the exact completed local day across daylight saving transitions' =>
        static function () use ($context,$clock): void {
            $spring=StatisticsShadowDay::plan($context(),$clock);
            $autumn=StatisticsShadowDay::plan($context('2026-11-01'),$clock);
            test_assert_same(['2026-03-08T08:00:00Z','2026-03-09T07:00:00Z'],[$spring['start_utc'],$spring['end_utc']]);
            test_assert_same(['2026-11-01T07:00:00Z','2026-11-02T08:00:00Z'],[$autumn['start_utc'],$autumn['end_utc']]);
            test_assert_same([41,42],$spring['routes']);
            test_assert_throws(static fn()=>StatisticsShadowDay::plan($context('2026-12-11'),$clock),DomainException::class);
            test_assert_throws(static fn()=>StatisticsShadowDay::plan($context('2026-02-31'),$clock),DomainException::class);
        },
    'Stable known counts including explicit zero match both Builder and raw hosting controls without approving import' =>
        static function () use ($context,$clock,$rows,$first,$second): void {
            foreach ([0,812] as $website) {
                $scope=$context('2026-03-08',$website);
                $plan=StatisticsShadowDay::plan($scope,$clock);
                $actual=StatisticsShadowDay::compare($scope,$rows,$first($plan,$rows),$second($plan,array_reverse($rows)),$clock);
                test_assert_same(['result'=>'matches_control','route_count'=>2,'source_approved'=>false,'import_authorized'=>false],$actual);
            }
            test_assert_true(StatisticsShadowDay::plan($context('2026-03-08',0),$clock)['scope_sha256']
                !== StatisticsShadowDay::plan($context('2026-03-08',812),$clock)['scope_sha256']);
        },
    'Stable wrong counts and revisions are separate shadow outcomes even when their totals are identical' =>
        static function () use ($context,$clock,$rows,$first,$second): void {
            $scope=$context();
            $plan=StatisticsShadowDay::plan($scope,$clock);
            $shifted=[['route_id'=>41,'views'=>5],['route_id'=>42,'views'=>1]];
            $stable=StatisticsShadowDay::compare($scope,$rows,$first($plan,$shifted),$second($plan,$shifted),$clock);
            $changed=StatisticsShadowDay::compare($scope,$rows,$first($plan,$rows),$second($plan,$shifted),$clock);
            test_assert_same('does_not_match_control',$stable['result']);
            test_assert_same('counts_changed',$changed['result']);
            test_assert_same(false,$changed['import_authorized']);
        },
    'Sampling, incomplete or duplicate route rows, changed identity and reused read times cannot be accepted' =>
        static function () use ($context,$clock,$rows,$first,$second): void {
            $scope=$context();
            $plan=StatisticsShadowDay::plan($scope,$clock);
            $baseline=$second($plan,$rows);
            foreach ([
                ['quality'=>'estimated'],['truncated'=>true],['coverage'=>'partial'],
                ['rows'=>[$rows[0]]],['rows'=>[$rows[0],$rows[0]]],
                ['rows'=>[$rows[0],['route_id'=>43,'views'=>0]]],
                ['rows'=>[$rows[0],['route_id'=>42,'views'=>'0']]],
                ['rows'=>[$rows[0],['route_id'=>42,'views'=>100000000]]],
                ['scope_sha256'=>StatisticsShadowDay::plan($context('2026-03-08',0),$clock)['scope_sha256']],
                ['start_utc'=>'2026-03-08T00:00:00Z'],['end_utc'=>'2026-03-09T08:00:00Z'],
                ['observed_at_utc'=>'2026-12-11T13:00:00Z'],['observed_at_utc'=>'2026-12-11T16:00:00Z'],
                ['observed_at_utc'=>'2026-03-09T06:59:59Z'],
            ] as $fault) {
                test_assert_throws(static fn()=>StatisticsShadowDay::compare($scope,$rows,$first($plan,$rows),
                    array_replace($baseline,$fault),$clock),DomainException::class);
            }
        },
];
