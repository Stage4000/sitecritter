<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Exact USD values for the existing DECIMAL(10,2) catalog and payment boundary. */
final class UsdAmount
{
    public static function currency(mixed $currency): string
    {
        if (!is_string($currency) || strtolower($currency) !== 'usd') {
            throw new RuntimeException('Billing currently supports USD prices only.');
        }
        return 'usd';
    }

    public static function decimal(mixed $amount, mixed $currency = 'USD'): string
    {
        self::currency($currency);
        if ((!is_int($amount) && !is_float($amount) && !is_string($amount))
            || (is_float($amount) && (!is_finite($amount) || (float) (string) $amount !== $amount))) {
            throw new RuntimeException('Price must be an exact nonnegative USD decimal with at most two decimal places.');
        }
        if (preg_match('/\A(0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?\z/D', (string) $amount, $parts) !== 1) {
            throw new RuntimeException('Price must be an exact nonnegative USD decimal within the catalog storage range.');
        }
        return $parts[1] . '.' . str_pad($parts[2] ?? '', 2, '0');
    }

    public static function minorUnits(mixed $amount, mixed $currency = 'USD'): int
    {
        [$whole, $fraction] = explode('.', self::decimal($amount, $currency));
        // Bound before multiplication, including on platforms with narrower ints.
        if (strlen($whole) > 6) {
            throw new RuntimeException('Invoice amount must be between 1 and 99999999 USD cents.');
        }
        $cents = (int) $whole * 100 + (int) $fraction;
        if ($cents < 1 || $cents > 99_999_999) {
            throw new RuntimeException('Invoice amount must be between 1 and 99999999 USD cents.');
        }
        return $cents;
    }
}
