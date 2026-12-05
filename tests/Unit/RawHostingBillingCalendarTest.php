<?php

declare(strict_types=1);

use App\Services\RawHostingBillingCalendar;

return [
    'First paid month begins at verified availability; second bridge aligns renewal to the first' => static function (): void {
        $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable('2026-12-04T12:00:00Z'), 9000);
        test_assert_same('2027-01-04 12:00:00', $schedule['first_end']->format('Y-m-d H:i:s'));
        test_assert_same('2027-02-01 00:00:00', $schedule['bridge_end']->format('Y-m-d H:i:s'));
        test_assert_same(7984, $schedule['bridge_cents']);
    },
    'Start on first at midnight requires no bridging charge' => static function (): void {
        $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable('2026-12-01T00:00:00Z'), 9000);
        test_assert_same('2027-01-01 00:00:00', $schedule['first_end']->format('Y-m-d H:i:s'));
        test_assert_same($schedule['first_end'], $schedule['bridge_end']);
        test_assert_same(0, $schedule['bridge_cents']);
    },
    'Month-end anniversary clamps instead of rolling into another month' => static function (): void {
        $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable('2027-01-31T00:00:00Z'), 9000);
        test_assert_same('2027-02-28 00:00:00', $schedule['first_end']->format('Y-m-d H:i:s'));
        test_assert_same('2027-03-01 00:00:00', $schedule['bridge_end']->format('Y-m-d H:i:s'));
        test_assert_same(321, $schedule['bridge_cents']);
    },
    'Tiny partial months keep the same next first regardless of amount' => static function (): void {
        $cases = [
            '2027-01-31T23:59:59Z' => 0,
            '2027-01-31T22:00:00Z' => 27,
            '2027-01-31T20:16:00Z' => 50,
        ];
        foreach ($cases as $available => $cents) {
            $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable($available), 9000);
            test_assert_same('2027-03-01 00:00:00', $schedule['bridge_end']->format('Y-m-d H:i:s'));
            test_assert_true($schedule['first_end'] < $schedule['bridge_end']);
            test_assert_same($cents, $schedule['bridge_cents']);
        }
    },
    'Renewals use covered dates and not the date a late payment arrives' => static function (): void {
        $available = new DateTimeImmutable('2027-01-20T00:00:00Z');
        $bridge = RawHostingBillingCalendar::nextPeriod($available, new DateTimeImmutable('2027-02-20T00:00:00Z'), 9000);
        test_assert_same('bridge', $bridge['kind']);
        test_assert_same('2027-02-20T00:00:00+00:00', $bridge['starts_at']->format(DATE_ATOM));
        test_assert_same('2027-03-01T00:00:00+00:00', $bridge['ends_at']->format(DATE_ATOM));
        test_assert_same(2893, $bridge['amount_cents']);
        $renewal = RawHostingBillingCalendar::nextPeriod($available, $bridge['ends_at'], 9000);
        test_assert_same('monthly', $renewal['kind']);
        test_assert_same('2027-03-01T00:00:00+00:00', $renewal['starts_at']->format(DATE_ATOM));
        test_assert_same('2027-04-01T00:00:00+00:00', $renewal['ends_at']->format(DATE_ATOM));
        test_assert_same(9000, $renewal['amount_cents']);
        try {
            RawHostingBillingCalendar::nextPeriod($available, new DateTimeImmutable('2027-03-03T00:00:00Z'), 9000);
            throw new RuntimeException('A payment date must not silently become a coverage boundary.');
        } catch (InvalidArgumentException $e) {
            test_assert_true(str_contains($e->getMessage(), 'coverage'));
        }
    },
    'An aligned anniversary starts a full month without an empty bridge' => static function (): void {
        $available = new DateTimeImmutable('2026-12-31T16:00:00-08:00');
        $next = RawHostingBillingCalendar::nextPeriod($available, new DateTimeImmutable('2027-02-01T00:00:00Z'), 9000);
        test_assert_same('monthly', $next['kind']);
        test_assert_same('2027-03-01T00:00:00+00:00', $next['ends_at']->format(DATE_ATOM));
        test_assert_same(9000, $next['amount_cents']);
    },
    'A subminimum bridge remains a coverage period and is not rounded up to a payable invoice' => static function (): void {
        $available = new DateTimeImmutable('2027-01-31T22:00:00Z');
        $edge = RawHostingBillingCalendar::schedule($available, 9000)['first_end'];
        $plan = RawHostingBillingCalendar::nextPeriod($available, $edge, 9000);
        test_assert_same('bridge', $plan['kind']);
        test_assert_same(27, $plan['amount_cents']);
        test_assert_same('2027-03-01T00:00:00+00:00', $plan['ends_at']->format(DATE_ATOM));
    },
];
