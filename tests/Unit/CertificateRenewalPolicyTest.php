<?php

declare(strict_types=1);

use App\Services\CertificateRenewalPolicy;

return [
    'active certificates inside the renewal window are eligible' => static function (): void {
        test_assert_true(class_exists(CertificateRenewalPolicy::class), 'CertificateRenewalPolicy class is missing.');

        $policy = new CertificateRenewalPolicy();
        $now = new DateTimeImmutable('2026-04-22 09:00:00');

        test_assert_true($policy->shouldQueueRenewal([
            'status' => 'active',
            'expires_at' => '2026-05-10 00:00:00',
        ], $now, 30), 'Expected an active certificate inside the 30-day window to be eligible.');
    },
    'non-active or missing-expiry certificates are not eligible' => static function (): void {
        test_assert_true(class_exists(CertificateRenewalPolicy::class), 'CertificateRenewalPolicy class is missing.');

        $policy = new CertificateRenewalPolicy();
        $now = new DateTimeImmutable('2026-04-22 09:00:00');

        test_assert_true(!$policy->shouldQueueRenewal([
            'status' => 'pending',
            'expires_at' => '2026-05-10 00:00:00',
        ], $now, 30), 'Pending certificates should not enter the renewal sweep.');

        test_assert_true(!$policy->shouldQueueRenewal([
            'status' => 'active',
            'expires_at' => null,
        ], $now, 30), 'Certificates without an expiry cannot be renewed predictably.');
    },
    'certificates outside the renewal window stay out of the queue' => static function (): void {
        test_assert_true(class_exists(CertificateRenewalPolicy::class), 'CertificateRenewalPolicy class is missing.');

        $policy = new CertificateRenewalPolicy();
        $now = new DateTimeImmutable('2026-04-22 09:00:00');

        test_assert_true(!$policy->shouldQueueRenewal([
            'status' => 'active',
            'expires_at' => '2026-07-01 00:00:00',
        ], $now, 30), 'Certificates well outside the renewal window should not be queued.');
    },
    'renewal failure preserves active certificate status' => static function (): void {
        test_assert_true(class_exists(CertificateRenewalPolicy::class), 'CertificateRenewalPolicy class is missing.');

        $policy = new CertificateRenewalPolicy();

        test_assert_same('active', $policy->failureStatusForAttempt(true, 'active'));
        test_assert_same('failed', $policy->failureStatusForAttempt(false, 'pending'));
    },
];
