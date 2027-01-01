<?php

declare(strict_types=1);

namespace App\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/** Display the calendar threshold used by BillingService. This never decides to suspend. */
final class RenewalGraceWindow
{
    /**
     * DATETIME has no time zone. Add calendar days in the saved invoice clock,
     * without converting to the browser zone or treating a missing time as precise.
     *
     * @return array{due:string,from:string,datetime:string,days:int}|null
     */
    public static function describe(string $dueAt, int $days): ?array
    {
        $dateOnly = strlen($dueAt) === 10;
        $format = $dateOnly ? 'Y-m-d' : 'Y-m-d H:i:s';
        // No interval larger than the full DATETIME range can be displayed.
        if ($days < 0 || $days > 9000 * 366 || str_contains($dueAt, "\0")) {
            return null;
        }
        $due = DateTimeImmutable::createFromFormat('!' . $format, $dueAt, new DateTimeZone('UTC'));
        if (!$due || $due->format($format) !== $dueAt || (int) $due->format('Y') < 1000) {
            return null;
        }
        $edge = $due->add(new DateInterval('P' . $days . 'D'));
        if ((int) $edge->format('Y') > 9999) {
            return null;
        }
        $display = $dateOnly ? 'M j, Y' : 'M j, Y · H:i:s';
        return [
            'due' => $due->format($display),
            'from' => $edge->format($display),
            'datetime' => $edge->format($dateOnly ? 'Y-m-d' : 'Y-m-d\TH:i:s'),
            'days' => $days,
        ];
    }
}
