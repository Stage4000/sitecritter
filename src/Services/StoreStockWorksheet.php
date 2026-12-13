<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Private saved inventory only. Counted values are intentionally blank and never applied. */
final class StoreStockWorksheet
{
    public const MAX_ROWS = 5_000;

    /** @param array<mixed> $context */
    public static function render(array $context): string
    {
        if (!is_array($context['website'] ?? null) || !is_array($context['product'] ?? null)
            || !is_array($context['variants'] ?? null)) {
            throw new RuntimeException('Saved inventory could not be verified.');
        }
        $website = $context['website'];
        $product = $context['product'];
        $variants = $context['variants'];

        $stream = fopen('php://temp', 'w+');
        if ($stream === false) throw new RuntimeException('The worksheet could not be opened.');
        try {
            if (fwrite($stream, "\xEF\xBB\xBF") === false) throw new RuntimeException('The worksheet could not be written.');
            $write = static function (array $cells) use ($stream): void {
                $safe = array_map(self::cell(...), $cells);
                if (fputcsv($stream, $safe, ',', '"', '', "\r\n") === false) {
                    throw new RuntimeException('The worksheet could not be written.');
                }
            };
            $write(['Recorded at UTC', 'Website', 'Product', 'Product SKU', 'Product saved availability',
                'Variant ID', 'Variant', 'Variant SKU', 'Variant revision', 'Recorded on hand',
                'Variant saved status', 'Low stock threshold', 'Counted units', 'Count notes']);
            $threshold = self::whole($context['lowStockThreshold'] ?? null, 0, StoreProducts::MAX_STOCK_QUANTITY);
            foreach (array_keys($variants) as $key) {
                if (!is_array($variants[$key])) {
                    throw new RuntimeException('Saved inventory could not be verified.');
                }
                $variant = $variants[$key];
                $quantity = self::whole($variant['stock_quantity'] ?? null, 0, StoreProducts::MAX_STOCK_QUANTITY);
                $available = self::whole($variant['available'] ?? null, 0, 1);
                $status = match (true) {
                    $available === 0 => 'Unavailable',
                    $quantity === 0 => 'Out of stock',
                    $quantity <= $threshold => 'Low stock',
                    default => 'Available',
                };
                $write([$context['recordedAt'] ?? null, $website['name'] ?? null, $product['name'] ?? null,
                    $product['sku'] ?? null, self::whole($product['available'] ?? null, 0, 1) === 1 ? 'Available' : 'Unavailable',
                    (string) self::whole($variant['id'] ?? null, 1, PHP_INT_MAX), $variant['name'] ?? null, $variant['sku'] ?? null,
                    (string) self::whole($variant['revision'] ?? null, 1, PHP_INT_MAX), (string) $quantity, $status,
                    (string) $threshold, '', '']);
            }
            if (!rewind($stream)) throw new RuntimeException('The worksheet could not be read.');
            $csv = stream_get_contents($stream);
            if ($csv === false) throw new RuntimeException('The worksheet could not be read.');
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    private static function whole(mixed $value, int $min, int $max): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/D', (string) $value)) {
            throw new RuntimeException('Saved inventory could not be verified.');
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min, 'max_range'=>$max]]);
        if ($number === false) throw new RuntimeException('Saved inventory could not be verified.');
        return $number;
    }

    private static function cell(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new RuntimeException('Saved worksheet text could not be verified.');
        }
        // CSV quoting alone does not prevent a spreadsheet from executing a formula.
        // Also neutralize leading control characters that spreadsheet importers may strip.
        return preg_match('/\A(?:[\p{Z}\x{FEFF}\x00-\x20]*[=+\-@]|[\t\r\n])/u', $value) === 1
            ? "'" . $value : $value;
    }
}
