<?php

declare(strict_types=1);

use App\Services\RegistrarDomainPolicy;

return [
    'registrar domain policy normalizes and validates domains' => static function (): void {
        test_assert_true(class_exists(RegistrarDomainPolicy::class), 'RegistrarDomainPolicy class is missing.');

        $policy = new RegistrarDomainPolicy();
        $normalized = $policy->assertValidDomain(' HTTPS://Example.COM/ ');

        test_assert_same('example.com', $normalized);
    },
    'registrar domain policy rejects invalid domains and years' => static function (): void {
        test_assert_true(class_exists(RegistrarDomainPolicy::class), 'RegistrarDomainPolicy class is missing.');

        $policy = new RegistrarDomainPolicy();

        test_assert_throws(
            static fn (): string => $policy->assertValidDomain('not-a-domain'),
            RuntimeException::class,
            'valid domain name'
        );
        test_assert_throws(
            static fn (): int => $policy->normalizeRegistrationYears(0),
            RuntimeException::class,
            'at least 1 year'
        );
        test_assert_throws(
            static fn (): int => $policy->normalizeRegistrationYears(11),
            RuntimeException::class,
            'cannot exceed 10 years'
        );
    },
    'registrar domain policy normalizes registrar status values' => static function (): void {
        test_assert_true(class_exists(RegistrarDomainPolicy::class), 'RegistrarDomainPolicy class is missing.');

        $policy = new RegistrarDomainPolicy();

        test_assert_same('active', $policy->normalizeRegistrarStatus('ACTIVE'));
        test_assert_same('expired', $policy->normalizeRegistrarStatus('expired'));
        test_assert_same('pending', $policy->normalizeRegistrarStatus('unexpected-status'));
    },
];
