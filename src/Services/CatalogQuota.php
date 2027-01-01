<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Storage and included-count columns in plans are unsigned INTs. Paid seats have a separate order limit. */
final class CatalogQuota
{
    public const MAXIMUM = 4_294_967_295;

    public static function storage(mixed $value): int
    {
        $amount = self::quantity($value);
        if ($amount === null || $amount < 1) {
            throw new RuntimeException('Enter storage in whole GB, starting at 1.');
        }
        if ($amount > self::MAXIMUM) {
            throw new RuntimeException('The storage amount is too large. Enter fewer GB.');
        }
        return $amount;
    }

    public static function includedMail(mixed $value): int
    {
        $accounts = self::quantity($value);
        if ($accounts === null) {
            throw new RuntimeException('Enter a whole email account count, or 0 for none.');
        }
        if ($accounts > self::MAXIMUM) {
            throw new RuntimeException('Enter a smaller number of included email accounts.');
        }
        return $accounts;
    }

    private static function quantity(mixed $value): ?int
    {
        return (is_string($value) || is_int($value)) && preg_match('/\A[0-9]{1,10}\z/', (string) $value) === 1
            ? (int) $value : null;
    }
}
