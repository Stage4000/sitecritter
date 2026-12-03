<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use RuntimeException;

/** Integer-only estimate math; this is not the hosting invoice/payment limit. */
final class StoreEstimateMath
{
    public static function quantity(mixed $input): int
    {
        if (is_string($input) && preg_match('/\A[0-9]{1,10}\z/D', $input) === 1) {
            $count = filter_var(ltrim($input, '0'), FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => StoreProducts::MAX_STOCK_QUANTITY]]);
            if ($count !== false) { return $count; }
        }
        throw new DomainException('Enter a positive whole number of units.');
    }

    public static function unitPrice(mixed $input): int
    {
        try { $decimal = UsdAmount::decimal($input); }
        catch (RuntimeException $error) { throw new DomainException('The current item price could not be verified.', 0, $error); }
        return self::minor(ltrim(str_replace('.', '', $decimal), '0') ?: '0');
    }

    public static function minor(mixed $input): int
    {
        if ((!is_int($input) && !is_string($input)) || preg_match('/\A(?:0|[1-9][0-9]*)\z/D', (string) $input) !== 1) {
            throw new DomainException('An estimate amount could not be verified.');
        }
        $minor = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($minor === false) { throw new DomainException('The estimate is too large. Reduce a quantity.'); }
        return $minor;
    }

    public static function subtotal(int $unit, int $quantity): int
    {
        if ($unit < 0 || $quantity < 1 || $quantity > StoreProducts::MAX_STOCK_QUANTITY
            || ($unit !== 0 && $quantity > intdiv(PHP_INT_MAX, $unit))) {
            throw new DomainException('The estimate is too large. Reduce a quantity.');
        }
        return $unit * $quantity;
    }

    /** @param list<array<mixed>> $lines */
    public static function total(array $lines): int
    {
        $total = 0;
        foreach ($lines as $line) {
            $quantity = self::quantity((string) $line['quantity']);
            $subtotal = self::subtotal(self::minor($line['unit_price_minor']), $quantity);
            if ($subtotal !== self::minor($line['subtotal_minor'])) { throw new DomainException('A saved line amount could not be verified.'); }
            if ($subtotal > PHP_INT_MAX - $total) { throw new DomainException('The estimate is too large. Reduce a quantity.'); }
            $total += $subtotal;
        }
        return $total;
    }
}
