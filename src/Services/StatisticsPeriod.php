<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class StatisticsPeriod
{
    /** @param array<mixed> $input */
    public function __construct(array $input, DateTimeImmutable $now)
    {
        $zone = $input['timezone'] ?? 'UTC';
        if (!self::allowsTimezone($zone)) {
            throw new DomainException('Choose a valid reporting timezone.');
        }
        $this->timezone = $zone;
        $tz = new DateTimeZone($zone);
        $this->zone = $tz;
        $today = $now->setTimezone($tz)->setTime(0, 0);
        $this->today = $today;
        $preset = $input['period'] ?? '7';
        if (!in_array($preset, ['7', '30', 'custom'], true)) { throw new DomainException('Choose a date preset.'); }
        $this->preset = $preset;
        if ($preset === 'custom') {
            $this->start = self::date($input['start'] ?? null, $tz);
            $this->end = self::date($input['end'] ?? null, $tz);
        } else {
            // Completed local calendar days, never silently include today's partial day.
            $this->end = $today->modify('-1 day');
            $this->start = $this->end->modify('-' . ((int) $preset - 1) . ' days');
        }
        // Compare calendar labels independently of their actual local start hours.
        // A date with a skipped midnight can start at 01:00 and still count as one day.
        $calendarZone = new DateTimeZone('UTC');
        $firstLabel = new DateTimeImmutable($this->start->format('Y-m-d'), $calendarZone);
        $lastLabel = new DateTimeImmutable($this->end->format('Y-m-d'), $calendarZone);
        $days = (int) $firstLabel->diff($lastLabel)->format('%r%a') + 1;
        if ($days < 1 || $days > 31 || $this->end >= $today || (int) $this->start->format('Y') < 2000) {
            throw new DomainException('Choose 1–31 completed days from year 2000 onward.');
        }
        $this->days = $days;
        $this->previousStart = $this->start->modify('-' . $days . ' days');
    }

    private readonly DateTimeImmutable $today;
    public readonly string $timezone;
    public readonly DateTimeZone $zone;
    public readonly string $preset;
    public readonly DateTimeImmutable $start;
    public readonly DateTimeImmutable $end;
    public readonly DateTimeImmutable $previousStart;
    public readonly int $days;

    /**
     * @phpstan-assert-if-true string $zone
     * @psalm-assert-if-true non-empty-string $zone
     */
    public static function allowsTimezone(mixed $zone): bool
    {
        return is_string($zone) && in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }

    /** A same-length completed calendar period, preserving the reporting timezone. */
    public function adjacentQuery(bool $forward): ?string
    {
        $start = $forward ? $this->end->modify('+1 day') : $this->previousStart;
        $end = $start->modify('+' . ($this->days - 1) . ' days');
        if ((int) $start->format('Y') < 2000 || $end >= $this->today) {
            return null;
        }
        return http_build_query(['period' => 'custom', 'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'), 'timezone' => $this->timezone], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Pick the longest complete run inside this selection; on ties prefer the newer run.
     * A zero total is complete. Never combine runs across a missing day.
     * @return array{query:string,label:string}|null
     */
    public function completeSubrange(mixed $daily, bool $previous = false): ?array
    {
        if (!is_array($daily) || !array_is_list($daily) || count($daily) !== $this->days) {
            return null;
        }
        $dates = $this->dates($previous);
        $length = 0;
        $bestLength = 0;
        $bestEnd = 0;
        foreach ($daily as $index => $row) {
            if (!is_array($row) || ($row['date'] ?? null) !== $dates[$index]) {
                return null;
            }
            if ($dates[$index] < '2000-01-01' || !is_int($row['views'] ?? null) || !is_int($row['visitors'] ?? null)) {
                $length = 0;
                continue;
            }
            $length++;
            if ($length >= $bestLength) {
                $bestLength = $length;
                $bestEnd = $index;
            }
        }
        if ($bestLength === 0 || $bestLength === $this->days) {
            return null;
        }
        $base = $previous ? $this->previousStart : $this->start;
        $start = $base->modify('+' . ($bestEnd - $bestLength + 1) . ' days');
        $end = $base->modify('+' . $bestEnd . ' days');
        $label = $bestLength === 1 ? $start->format('j M Y') : $start->format('j M Y') . ' to ' . $end->format('j M Y');
        return ['query' => http_build_query(['period'=>'custom', 'start'=>$start->format('Y-m-d'),
            'end'=>$end->format('Y-m-d'), 'timezone'=>$this->timezone], '', '&', PHP_QUERY_RFC3986), 'label' => $label];
    }

    private static function date(mixed $value, DateTimeZone $tz): DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) { throw new DomainException('Enter valid dates.'); }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
        if (!$date || $date->format('Y-m-d') !== $value) { throw new DomainException('Enter valid dates.'); }
        return $date;
    }

    /** @return list<string> */
    public function dates(bool $previous = false): array
    {
        $out = []; $day = $previous ? $this->previousStart : $this->start;
        for ($i = 0; $i < $this->days; $i++) { $out[] = $day->format('Y-m-d'); $day = $day->modify('+1 day'); }
        return $out;
    }
}
