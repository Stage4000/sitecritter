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
            $first = self::date($input['start'] ?? null, $tz);
            $last = self::date($input['end'] ?? null, $tz);
            $cursor = self::calendar($first);
            $upper = self::calendar($last);
            $span = (int) $cursor->diff($upper)->format('%r%a') + 1;
            if ($span < 1 || $span > 38 || $last >= $today || (int) $first->format('Y') < 2000) {
                throw new DomainException('Choose 1–31 completed days from year 2000 onward.');
            }
            $selected = [];
            for ($i = 0; $i < $span; $i++, $cursor = $cursor->modify('+1 day')) {
                $day = self::atLocalStart($cursor->format('Y-m-d'), $tz);
                if ($day !== null) { $selected[] = $day; }
            }
            if (count($selected) > 31) {
                throw new DomainException('Choose 1–31 completed days from year 2000 onward.');
            }
            $this->start = $first;
            $this->end = $last;
        } else {
            $selected = $this->neighborDates($today, (int) $preset, false);
            $this->start = $selected[0];
            $this->end = $selected[count($selected) - 1];
        }
        $this->days = count($selected);
        $this->selected = $selected;
        $this->previous = $this->neighborDates($this->start, $this->days, false);
        $this->previousStart = $this->previous[0];
    }

    private readonly DateTimeImmutable $today;
    public readonly string $timezone;
    public readonly DateTimeZone $zone;
    public readonly string $preset;
    public readonly DateTimeImmutable $start;
    public readonly DateTimeImmutable $end;
    public readonly DateTimeImmutable $previousStart;
    /** @var list<DateTimeImmutable> */
    private readonly array $selected;
    /** @var non-empty-list<DateTimeImmutable> */
    private readonly array $previous;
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
        $start = $this->previousStart;
        $end = $this->previous[array_key_last($this->previous)];
        if ($forward) {
            $dates = $this->neighborDates($this->end, $this->days, true);
            $start = $dates[0];
            $end = $dates[array_key_last($dates)];
        }
        if ((int) $start->format('Y') < 2000 || $end >= $this->today) {
            return null;
        }
        return http_build_query(['period' => 'custom', 'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'), 'timezone' => $this->timezone], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Compare only complete rows belonging to this exact period, never a subset.
     * @psalm-api Used by the customer statistics view for the selected date range.
     * Prefer the most recent of multiple peaks and expose the tie to the reader.
     * @param array<mixed> $daily
     * @return array{index:int, label:string, views:int, ties:int}|null
     */
    public function busiestDay(array $daily, ?int $total): ?array
    {
        $counts = $this->verifiedCounts($daily, $total);
        if ($counts === null || $this->days < 2) {
            return null;
        }
        $peak = max($counts);
        $peaks = array_keys($counts, $peak, true);
        $ties = count($peaks);
        if ($peaks === [] || $ties === $this->days) {
            return null;
        }
        $position = $peaks[array_key_last($peaks)];
        return ['index'=>$position, 'label'=>$this->selected[$position]->format('D, j M'), 'views'=>$peak, 'ties'=>$ties];
    }

    /**
     * Use the local calendar, including when a timezone skipped an entire date.
     * Require two observations of every weekday before showing a pattern.
     * @psalm-api Used in the customer Statistics report.
     * @param array<mixed> $daily
     * @return array<int, array{name:string, views:int, average:float, samples:list<array{index:int, date:string, label:string, views:int}>}>
     */
    public function weekdayViews(array $daily, ?int $total, bool $previous = false): array
    {
        if ($this->days < 14) {
            return [];
        }
        $counts = $this->verifiedCounts($daily, $total, $previous);
        if ($counts === null) {
            return [];
        }
        $groups = [];
        foreach ($previous ? $this->previous : $this->selected as $index => $date) {
            $weekday = (int) $date->format('N');
            $groups[$weekday] ??= ['name'=>$date->format('l'), 'views'=>0, 'samples'=>[]];
            $groups[$weekday]['views'] += $counts[$index];
            $groups[$weekday]['samples'][] = [
                'index'=>$index, 'date'=>$date->format('Y-m-d'), 'label'=>$date->format('j M Y'), 'views'=>$counts[$index],
            ];
        }
        $result = [];
        for ($weekday = 1; $weekday <= 7; $weekday++) {
            $group = $groups[$weekday] ?? null;
            if ($group === null || count($group['samples']) < 2) {
                return [];
            }
            $group['average'] = (float) ($group['views'] / count($group['samples']));
            $result[$weekday] = $group;
        }
        return $result;
    }

    /**
     * Peaks and weekday averages must reconcile to the same complete period.
     * @param array<mixed> $daily
     * @return non-empty-list<int>|null
     */
    private function verifiedCounts(array $daily, ?int $total, bool $previous = false): ?array
    {
        if ($total === null || $total < 0 || !array_is_list($daily) || count($daily) !== $this->days) {
            return null;
        }
        $counts = [];
        foreach ($previous ? $this->previous : $this->selected as $index => $date) {
            $row = $daily[$index];
            if (!is_array($row) || ($row['date'] ?? null) !== $date->format('Y-m-d')
                || !is_int($row['views'] ?? null) || $row['views'] < 0) {
                return null;
            }
            $counts[] = $row['views'];
        }
        return $counts !== [] && array_sum($counts) === $total ? $counts : null;
    }

    /**
     * Use the same local date label as the report, even across skipped civil days.
     * @psalm-api Used for links to individual days in the customer statistics view.
     */
    public function singleDayQuery(int $index, bool $previous = false): ?string
    {
        $dates = $previous ? $this->previous : $this->selected;
        if ($this->days < 2 || !isset($dates[$index])) {
            return null;
        }
        $label = $dates[$index]->format('Y-m-d');
        if ($label < '2000-01-01') {
            return null;
        }
        return http_build_query(['period'=>'custom', 'start'=>$label, 'end'=>$label, 'timezone'=>$this->timezone],
            '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Open a day while retaining only the fixed local dates of this report.
     * @psalm-api Called by the customer statistics view's day links.
     */
    public function singleDayWithRangeQuery(int $index, bool $previous = false): ?string
    {
        $day = $this->singleDayQuery($index, $previous);
        return $day === null ? null : $day . '&' . http_build_query([
            'range_start'=>$this->start->format('Y-m-d'), 'range_end'=>$this->end->format('Y-m-d'),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** The origin must be a completed multi-day range containing this sample or its comparator. */
    public function sourceRangeQuery(mixed $first, mixed $last): ?string
    {
        if ($this->days !== 1 || !is_string($first) || !is_string($last)
            || strlen($first) !== 10 || strlen($last) !== 10) {
            return null;
        }
        $query = ['period'=>'custom', 'start'=>$first, 'end'=>$last, 'timezone'=>$this->timezone];
        try {
            $range = new self($query, $this->today);
        } catch (DomainException) {
            return null;
        }
        $day = $this->start->format('Y-m-d');
        if ($range->days < 2 || !(in_array($day, $range->dates(), true) || in_array($day, $range->dates(true), true))) {
            return null;
        }
        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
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
            // Verified page views can stand alone when the source omits visitor estimates.
            if ($dates[$index] < '2000-01-01' || !is_int($row['views'] ?? null) || $row['views'] < 0
                || !array_key_exists('visitors', $row)
                || ($row['visitors'] !== null && (!is_int($row['visitors']) || $row['visitors'] < 0 || $row['visitors'] > $row['views']))) {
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
        $range = $previous ? $this->previous : $this->selected;
        $start = $range[$bestEnd - $bestLength + 1];
        $end = $range[$bestEnd];
        $label = $bestLength === 1 ? $start->format('j M Y') : $start->format('j M Y') . ' to ' . $end->format('j M Y');
        return ['query' => http_build_query(['period'=>'custom', 'start'=>$start->format('Y-m-d'),
            'end'=>$end->format('Y-m-d'), 'timezone'=>$this->timezone], '', '&', PHP_QUERY_RFC3986), 'label' => $label];
    }

    private static function date(mixed $value, DateTimeZone $tz): DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) { throw new DomainException('Enter valid dates.'); }
        return self::atLocalStart($value, $tz) ?? throw new DomainException('Enter valid dates.');
    }

    private static function atLocalStart(string $label, DateTimeZone $zone): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $label, $zone);
        return $date !== false && $date->format('Y-m-d') === $label ? $date : null;
    }

    private static function calendar(DateTimeImmutable $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone('UTC'));
    }

    /** Walk Gregorian labels, but include only civil dates that existed in this zone.
     * @return non-empty-list<DateTimeImmutable>
     */
    private function neighborDates(DateTimeImmutable $anchor, int $days, bool $forward): array
    {
        $cursor = self::calendar($anchor);
        $dates = [];
        for ($i = 0; $i < $days + 7 && count($dates) < $days; $i++) {
            $cursor = $cursor->modify($forward ? '+1 day' : '-1 day');
            $day = self::atLocalStart($cursor->format('Y-m-d'), $this->zone);
            if ($day !== null) { $dates[] = $day; }
        }
        if ($dates === [] || count($dates) !== $days) {
            throw new DomainException('Choose another comparison period for this timezone.');
        }
        return $forward ? $dates : array_reverse($dates);
    }

    /** @return list<string> */
    public function dates(bool $previous = false): array
    {
        return array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m-d'), $previous ? $this->previous : $this->selected);
    }
}
