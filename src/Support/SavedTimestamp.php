<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Interpret a saved SQL or explicit-offset timestamp without relative or normalized dates. */
final class SavedTimestamp
{
    public static function parse(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})?$/D', $value)) {
            return null;
        }
        try {
            $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            $errors = DateTimeImmutable::getLastErrors();
            return $errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0) ? null : $date;
        } catch (\Throwable) {
            return null;
        }
    }
}
