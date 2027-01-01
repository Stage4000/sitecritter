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

        return [
            'first_end' => $firstEnd,
            'bridge_end' => $bridgeEnd,
            'bridge_cents' => self::partialCents($firstEnd, $bridgeEnd, $monthlyCents),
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

    /**
     * Prorate in UTC calendar time, preserving every microsecond of a receipt.
     * Round half up once, after accounting for the whole interval.
     */
    private static function partialCents(DateTimeImmutable $start, DateTimeImmutable $end, int $monthlyCents): int
    {
        $monthSeconds = (int) $start->format('t') * 86400;
        $monthMicros = $monthSeconds * 1_000_000;
        // The next billing boundary is exactly midnight.
        $remaining = ($end->getTimestamp() - $start->getTimestamp()) * 1_000_000 - (int) $start->format('u');

        // Multiplying cents by a month of microseconds can overflow even at
        // supported prices. Remove whole cents per microsecond first, then
        // split the interval into seconds and the trailing fraction. The
        // largest intermediate product is below 31 days in µs × 31 days in s.
        $wholeCents = intdiv($monthlyCents, $monthMicros) * $remaining;
        $rate = $monthlyCents % $monthMicros;
        $weightedSeconds = $rate * intdiv($remaining, 1_000_000);
        $wholeCents += intdiv($weightedSeconds, $monthSeconds);
        $fraction = ($weightedSeconds % $monthSeconds) * 1_000_000 + $rate * ($remaining % 1_000_000);

        return $wholeCents + intdiv($fraction + intdiv($monthMicros, 2), $monthMicros);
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
