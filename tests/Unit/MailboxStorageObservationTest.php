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
];
