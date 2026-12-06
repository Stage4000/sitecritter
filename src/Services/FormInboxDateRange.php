<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/** A filter on the saved calendar dates, not a timezone conversion. */
final class FormInboxDateRange
{
    private function __construct(public readonly ?string $from, public readonly ?string $through) {}

    public static function fromInput(mixed $from, mixed $through): ?self
    {
        foreach ([$from, $through] as $date) {
            if ($date === null || $date === '') { continue; }
            if (!is_string($date) || preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/D', $date) !== 1
                || $date > '9998-12-31' || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
                return null;
            }
        }
        $from = is_string($from) && $from !== '' ? $from : null;
        $through = is_string($through) && $through !== '' ? $through : null;
        return $from !== null && $through !== null && $from > $through ? null : new self($from, $through);
    }

    public function active(): bool { return $this->from !== null || $this->through !== null; }

    public function endExclusive(): ?string
    {
        if ($this->through === null) { return null; }
        return (new DateTimeImmutable($this->through, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d 00:00:00');
    }

    public function includes(string $savedTimestamp): bool
    {
        $date = substr($savedTimestamp, 0, 10);
        return ($this->from === null || $date >= $this->from) && ($this->through === null || $date <= $this->through);
    }
}
