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
];
