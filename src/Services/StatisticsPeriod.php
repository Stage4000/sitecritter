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
        if (!is_string($zone) || !in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new DomainException('Choose a valid reporting timezone.');
        }
        $this->timezone = $zone;
        $tz = new DateTimeZone($zone);
        $today = $now->setTimezone($tz)->setTime(0, 0);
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
        $days = (int) $this->start->diff($this->end)->format('%r%a') + 1;
        if ($days < 1 || $days > 31 || $this->end >= $today || (int) $this->start->format('Y') < 2000) {
            throw new DomainException('Choose 1–31 completed days from year 2000 onward.');
        }
        $this->days = $days;
        $this->previousStart = $this->start->modify('-' . $days . ' days');
    }

    public readonly string $timezone;
    public readonly string $preset;
    public readonly DateTimeImmutable $start;
    public readonly DateTimeImmutable $end;
    public readonly DateTimeImmutable $previousStart;
    public readonly int $days;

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
