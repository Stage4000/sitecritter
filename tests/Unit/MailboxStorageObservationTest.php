<?php

declare(strict_types=1);

use App\Services\MailboxStorageObservation;

return [
    'Storage samples preserve exact observed units, equality and above-quota usage' => static function (): void {
        $now = new DateTimeImmutable('2026-12-08T08:00:00Z');
        $limit = 1024 * 1024;
        foreach ([0,1024,$limit,$limit+5] as $used) {
            $value = MailboxStorageObservation::validate($used,(string)$limit,'2026-12-08T07:00:00Z',1024,$now);
            test_assert_same(['usedBytes'=>$used*1024,'limitBytes'=>1073741824,
                'observedAt'=>'2026-12-08T07:00:00Z','stale'=>false],$value);
        }
    },
    'Storage samples label stale evidence and refuse future, mismatched or malformed observations' => static function (): void {
        $now = new DateTimeImmutable('2026-12-08T08:00:00Z');
        $limit = 1024 * 1024;
        test_assert_same(true,MailboxStorageObservation::validate(0,$limit,'2026-12-07T07:59:59Z',1024,$now)['stale']);
        test_assert_same(false,MailboxStorageObservation::validate(0,$limit,'2026-12-07T08:00:00Z',1024,$now)['stale']);
        foreach ([
            [-1,$limit,'2026-12-08T07:00:00Z',1024],['1e2',$limit,'2026-12-08T07:00:00Z',1024],
            [PHP_INT_MAX,$limit,'2026-12-08T07:00:00Z',1024],[0,0,'2026-12-08T07:00:00Z',1024],
            [0,$limit,'2026-12-08T08:00:01Z',1024],[0,$limit,'2026-02-30T07:00:00Z',1024],
            [0,$limit,'2026-12-08T07:00:00Z',2048],
        ] as [$used,$reportedLimit,$stamp,$quota]) {
            test_assert_same(null,MailboxStorageObservation::validate($used,$reportedLimit,$stamp,$quota,$now));
        }
    },
    'Storage warning freshness uses elapsed time across both Pacific clock changes' => static function (): void {
        $zone = new DateTimeZone('America/Los_Angeles');
        foreach ([
            ['2026-03-08 12:00:00','2026-03-07T19:00:00Z','2026-03-07T18:59:59Z'],
            ['2026-11-01 12:00:00','2026-10-31T20:00:00Z','2026-10-31T19:59:59Z'],
        ] as [$later,$exact,$older]) {
            $now = new DateTimeImmutable($later,$zone);
            $fresh = MailboxStorageObservation::validate(1010,1024,$exact,1,$now);
            $stale = MailboxStorageObservation::validate(1010,1024,$older,1,$now);
            test_assert_same(false,$fresh['stale']);
            test_assert_same('near',MailboxStorageObservation::capacityWarning($fresh));
            test_assert_same(true,$stale['stale']);
            test_assert_same(null,MailboxStorageObservation::capacityWarning($stale));
        }
    },
    'Capacity warnings use recent exact readings and integer thresholds' => static function (): void {
        $sample = ['usedBytes'=>0,'limitBytes'=>101,'observedAt'=>'2026-12-08T07:00:00Z','stale'=>false];
        foreach ([0=>null, 90=>null, 91=>'near', 100=>'near', 101=>'reached', 120=>'reached'] as $used=>$expected) {
            test_assert_same($expected, MailboxStorageObservation::capacityWarning(array_replace($sample,['usedBytes'=>$used])));
        }
        test_assert_same(null, MailboxStorageObservation::capacityWarning(array_replace($sample,['usedBytes'=>120,'stale'=>true])));
        test_assert_same(null, MailboxStorageObservation::capacityWarning(array_replace($sample,['limitBytes'=>0])));
        test_assert_same('near', MailboxStorageObservation::capacityWarning(array_replace($sample,[
            'limitBytes'=>PHP_INT_MAX,'usedBytes'=>PHP_INT_MAX-1,
        ])));
    },
];
