<?php

declare(strict_types=1);

use App\Services\DomainRenewalNotice;

return [
    'saved renewal notices include past and 30-day boundary dates without treating bad or external data as current' => static function (): void {
        $domain = static fn (int $id, ?string $date, ?string $registrar = 'namesilo', ?string $error = null): array => [
            'id' => $id, 'domain_name' => "test-{$id}.example.invalid", 'expires_at' => $date,
            'registrar_provider' => $registrar, 'registrar_last_error' => $error,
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
        ], new DateTimeImmutable('2026-12-01T17:30:00-08:00'));
        test_assert_same([3, 4, 1], array_column($notices, 'id'));
        test_assert_same(['2026-11-30', '2026-12-02', '2027-01-01'], array_column($notices, 'date'));
        test_assert_same([true, false, false], array_column($notices, 'past'));
    },
];
