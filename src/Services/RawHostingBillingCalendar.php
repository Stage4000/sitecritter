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
    /** The USD hosting policy applies to the rounded partial period only. */
    public static function waivesPeriod(string $kind, int $roundedCents): bool
    {
        return $kind === 'bridge' && $roundedCents >= 0 && $roundedCents < 50;
    }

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

    /**
     * Build the exact period to snapshot from the last covered end, never from
     * the time a worker runs or a late payment settles. A zero or subminimum
     * bridge is deliberately returned as-is; this does not authorize a charge.
     *
     * @return array{kind: 'bridge'|'monthly', starts_at: DateTimeImmutable, ends_at: DateTimeImmutable, amount_cents: int}
     */
    public static function nextPeriod(DateTimeImmutable $availableAt, DateTimeImmutable $coveredThrough, int $monthlyCents): array
    {
        $schedule = self::schedule($availableAt, $monthlyCents);
        $edge = $coveredThrough->setTimezone(new DateTimeZone('UTC'));
        if ($edge == $schedule['first_end'] && $edge < $schedule['bridge_end']) {
            return [
                'kind' => 'bridge',
                'starts_at' => $edge,
                'ends_at' => $schedule['bridge_end'],
                'amount_cents' => $schedule['bridge_cents'],
            ];
        }

        if ($edge < $schedule['bridge_end'] || $edge->format('j H:i:s.u') !== '1 00:00:00.000000') {
            throw new InvalidArgumentException('Paid coverage must end at the initial anniversary or a calendar-month boundary.');
        }

        return [
            'kind' => 'monthly',
            'starts_at' => $edge,
            'ends_at' => $edge->modify('first day of next month'),
            'amount_cents' => $monthlyCents,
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
