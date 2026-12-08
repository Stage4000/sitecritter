<?php

declare(strict_types=1);

use App\Services\CertificateRenewalPolicy;

return [
    'Adaptive renewal uses the recorded lifetime at exact UTC boundaries' => static function (): void {
        $policy = new CertificateRenewalPolicy();
        $issued = new DateTimeImmutable('2027-02-10T00:00:00Z');
        foreach ([[90,30*86400],[64,1843200],[45,15*86400],[30,10*86400],[6,3*86400]] as [$days,$lead]) {
            $expiry = $issued->modify('+' . $days . ' days');
            $threshold = $expiry->setTimestamp($expiry->getTimestamp() - $lead);
            $record = ['status'=>'active', 'issued_at'=>$issued->format('Y-m-d H:i:s'),
                'expires_at'=>$expiry->format('Y-m-d H:i:s')];
            test_assert_true(!$policy->shouldQueueRenewal($record,$threshold->modify('-1 second')));
            test_assert_true($policy->shouldQueueRenewal($record,$threshold));
            test_assert_true($policy->shouldQueueRenewal($record,$expiry));
        }
    },
    'Ten-day legacy fallback and numeric overrides keep exact expiry semantics' => static function (): void {
        $policy = new CertificateRenewalPolicy();
        $now = new DateTimeImmutable('2026-12-08T12:00:00-08:00');
        $record = ['status'=>'active','expires_at'=>'2026-12-18 20:00:00'];
        test_assert_true($policy->shouldQueueRenewal($record,$now));
        test_assert_true(!$policy->shouldQueueRenewal($record,$now->modify('-1 second')));
        test_assert_true(!$policy->shouldQueueRenewal($record,$now,'9'));
        test_assert_true($policy->shouldQueueRenewal($record,$now,'11'));
        test_assert_true(!$policy->shouldQueueRenewal(['status'=>'active','expires_at'=>'tomorrow'],$now));
        test_assert_true(!$policy->shouldQueueRenewal(['status'=>'active','expires_at'=>'2026-02-30 19:00:00'],$now));
    },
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
