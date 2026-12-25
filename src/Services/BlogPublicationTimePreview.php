<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/**
 * Read-only wall-clock interpretation. This grants no scheduling or publication authority.
 */
final class BlogPublicationTimePreview
{
    /**
     * Derive the offset from the original saved clock pair, without consulting
     * present-day named timezone rules or changing the stored UTC instant.
     */
    public static function recordedOffsetSeconds(mixed $localTime, mixed $checkedUtc): ?int
    {
        if (!is_string($localTime) || !is_string($checkedUtc)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $localTime) !== 1
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D', $checkedUtc) !== 1
            || substr($localTime, 0, 4) === '0000' || substr($checkedUtc, 0, 4) === '0000') {
            return null;
        }

        $zone = new DateTimeZone('UTC');
        $wall = self::recordedClock($localTime, 'Y-m-d\TH:i', $zone);
        $instant = self::recordedClock($checkedUtc, 'Y-m-d\TH:i:s\Z', $zone);
        if ($wall === null || $instant === null) {
            return null;
        }

        $offset = $wall->getTimestamp() - $instant->getTimestamp();
        // A whole-day difference is not a possible civil clock offset.
        return $offset > -86400 && $offset < 86400 ? (int) $offset : null;
    }

    private static function recordedClock(string $value, string $format, DateTimeZone $zone): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $zone);
        $errors = DateTimeImmutable::getLastErrors();
        return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format($format) === $value ? $date : null;
    }

    /**
     * The caller must supply the intended named timezone and an explicit reference clock.
     * No browser, server or implicit site timezone is used.
     *
     * @return array{status: string, localTime: string, timezone: string, instants: list<array{utc: string, offsetSeconds: int}>, relativeToNow: ?string}
     */
    public function check(string $localTime, string $timezone, DateTimeImmutable $now): array
    {
        if (($timezone !== 'UTC' && !str_contains($timezone, '/'))
            || !in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new DomainException('Choose a named timezone, such as Europe/London or UTC.');
        }
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $localTime) !== 1
            || substr($localTime, 0, 4) === '0000'
        ) {
            throw new DomainException('Enter a valid date and time in YYYY-MM-DDTHH:MM format.');
        }

        $utc = new DateTimeZone('UTC');
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $localTime, $utc);
        $errors = DateTimeImmutable::getLastErrors();
        if ($wall === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $wall->format('Y-m-d\TH:i') !== $localTime
        ) {
            throw new DomainException('Enter a real calendar date and a time from 00:00 to 23:59.');
        }

        $zone = new DateTimeZone($timezone);
        $wallTimestamp = $wall->getTimestamp();
        // Include both sides of even a whole-day date-line change, not just one-hour DST.
        $transitions = $zone->getTransitions($wallTimestamp - 3 * 86400, $wallTimestamp + 3 * 86400);
        $offsets = [$zone->getOffset($wall)];
        foreach ($transitions as $transition) {
            $offsets[] = $transition['offset'];
        }

        $matches = [];
        foreach (array_unique($offsets) as $offset) {
            $timestamp = $wallTimestamp - $offset;
            $candidate = $wall->setTimestamp($timestamp);
            if ($candidate->setTimezone($zone)->format('Y-m-d\TH:i:s') !== $localTime . ':00') {
                continue;
            }
            if (strlen($candidate->format('Y')) !== 4 || $candidate->format('Y') === '0000') {
                throw new DomainException('The converted UTC date is outside the supported calendar.');
            }
            $matches[$timestamp] = ['utc' => $candidate->format('Y-m-d\TH:i:s\Z'), 'offsetSeconds' => $offset];
        }
        ksort($matches, SORT_NUMERIC);
        $count = count($matches);
        $relative = null;
        if ($count === 1) {
            $timestamp = array_key_first($matches);
            $instant = $wall->setTimestamp($timestamp);
            $relative = $instant < $now ? 'past' : ($instant == $now ? 'present' : 'future');
        }

        return [
            'status' => $count === 0 ? 'nonexistent' : ($count === 1 ? 'unique' : 'ambiguous'),
            'localTime' => $localTime,
            'timezone' => $timezone,
            'instants' => array_values($matches),
            'relativeToNow' => $relative,
        ];
    }
}
