<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Date/amount calculator for the approved raw-hosting cadence. This class does
 * not issue invoices or start service: only verified runtime availability may
 * supply the activation instant.
 */
final class RawHostingBillingCalendar
{
    /**
     * @return array{first_end: DateTimeImmutable, bridge_end: DateTimeImmutable, bridge_cents: int}
     */
    public static function schedule(DateTimeImmutable $availableAt, int $monthlyCents): array
    {
        if ($monthlyCents < 0) {
            throw new InvalidArgumentException('Monthly price must not be negative.');
        }

        $start = $availableAt->setTimezone(new DateTimeZone('UTC'));
        $firstEnd = self::addCalendarMonth($start);
        $bridgeEnd = $firstEnd->modify('first day of next month')->setTime(0, 0);
        if ((int) $firstEnd->format('j') === 1 && $firstEnd->format('H:i:s.u') === '00:00:00.000000') {
            $bridgeEnd = $firstEnd;
        }

        // The bridge is a fraction of its own calendar month, not a fixed
        // 30-day month. Round once at the invoice line to the nearest cent.
        $monthEnd = $firstEnd->modify('first day of next month')->setTime(0, 0);
        $monthStart = $monthEnd->modify('-1 month');
        $monthSeconds = (float) $monthEnd->format('U.u') - (float) $monthStart->format('U.u');
        $bridgeSeconds = (float) $bridgeEnd->format('U.u') - (float) $firstEnd->format('U.u');
        $bridgeCents = (int) round($monthlyCents * $bridgeSeconds / $monthSeconds, 0, PHP_ROUND_HALF_UP);

        return [
            'first_end' => $firstEnd,
            'bridge_end' => $bridgeEnd,
            'bridge_cents' => $bridgeCents,
        ];
    }

    private static function addCalendarMonth(DateTimeImmutable $start): DateTimeImmutable
    {
        $day = (int) $start->format('j');
        $nextMonth = $start->modify('first day of next month');
        $lastDay = (int) $nextMonth->format('t');
        return $nextMonth->setDate(
            (int) $nextMonth->format('Y'),
            (int) $nextMonth->format('n'),
            min($day, $lastDay)
        );
    }
}
