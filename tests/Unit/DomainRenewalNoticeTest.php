<?php

declare(strict_types=1);

use App\Services\DomainRenewalNotice;

return [
    'saved renewal notices include past and 30-day boundary dates without treating bad or external data as current' => static function (): void {
        $domain = static fn (int $id, ?string $date, ?string $registrar = 'namesilo', ?string $error = null, ?string $status = 'active'): array => [
            'id' => $id, 'domain_name' => "test-{$id}.example.invalid", 'expires_at' => $date,
            'registrar_provider' => $registrar, 'registrar_last_error' => $error, 'registrar_status'=>$status,
        ];
        $notices = DomainRenewalNotice::fromSavedDomains([
            $domain(1, '2027-01-01 00:00:00'),
            $domain(2, '2027-01-02 00:00:00'),
            $domain(3, '2026-11-30'),
            $domain(4, '2026-12-02 23:59:59'),
            $domain(5, '2026-12-02', null),
            $domain(6, '2026-12-04', 'namesilo', 'incomplete update'),
            $domain(7, '2026-11-31 00:00:00'),
            $domain(8, null),
            $domain(9, '2026-12-02 pending'),
            $domain(10, '2026-12-03', 'namesilo', null, 'pending'),
            $domain(11, '2026-12-03', 'namesilo', null, 'failed'),
            $domain(12, '2026-12-03', 'namesilo', null, 'external'),
            $domain(13, '2026-12-03', 'namesilo', null, null),
            $domain(14, '2026-12-03', 'namesilo', null, 'registered'),
            $domain(15, '2026-12-04', 'namesilo', null, 'expired'),
        ], new DateTimeImmutable('2026-12-01T17:30:00-08:00'));
        test_assert_same([3, 4, 15, 1], array_column($notices, 'id'));
        test_assert_same(['2026-11-30', '2026-12-02', '2026-12-04','2027-01-01'], array_column($notices, 'date'));
        test_assert_same([true, false, false, false], array_column($notices, 'past'));
    },
    'Only known managed domains need review for unusable dates or failed refresh' => static function (): void {
        $row = static fn(int $id,string $name,?string $date,?string $provider='namesilo',string $status='active',?string $error=null): array =>
            ['id'=>$id,'domain_name'=>$name,'expires_at'=>$date,'registrar_provider'=>$provider,
                'registrar_status'=>$status,'registrar_last_error'=>$error];
        $records = DomainRenewalNotice::needsRecordReview([
            $row(1,'later.example.invalid','2026-12-01 00:00:00','namesilo','expired','private diagnostic'),
            $row(2,'empty.example.invalid',null),
            $row(3,'malformed.example.invalid','2026-12-01 28:61:00'),
            $row(4,'valid.example.invalid','2026-12-31 00:00:00'),
            $row(5,'external.example.invalid',null,null),
            $row(6,'pending.example.invalid',null,'namesilo','pending'),
        ]);
        test_assert_same([2,1,3], array_column($records,'id'));
        test_assert_same([null,'2026-12-01',null], array_column($records,'date'));
        test_assert_same([false,true,false], array_column($records,'refreshFailed'));
        test_assert_true(!str_contains(json_encode($records, JSON_THROW_ON_ERROR),'private diagnostic'));
        test_assert_same(null, DomainRenewalNotice::savedDate('0000-00-00 00:00:00'));
        test_assert_same(null, DomainRenewalNotice::savedDate('2027-02-29 00:00:00'));
        test_assert_same('2028-02-29', DomainRenewalNotice::savedDate('2028-02-29 23:59:59'));
    },
];
