<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** A read-only, private inventory of saved product draft metadata. */
final class StoreCatalogWorksheet
{
    /** @param array<mixed> $context */
    public static function render(array $context): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) throw new RuntimeException('Catalog export unavailable.');
        try {
            if (fwrite($stream, "\xEF\xBB\xBF") === false) throw new RuntimeException('Catalog export unavailable.');
            $write = static function (array $cells) use ($stream): void {
                if (fputcsv($stream, array_map(self::cell(...), $cells), ',', '"', '', "\r\n") === false) {
                    throw new RuntimeException('Catalog export unavailable.');
                }
            };
            $write(['Recorded at UTC', 'Website', 'Product ID', 'Revision', 'Product name', 'SKU', 'Saved price USD', 'Saved availability']);
            foreach ($context['products'] as $product) {
                $available = (int) $product['available'];
                if (!in_array($available, [0, 1], true)) throw new RuntimeException('Catalog export unavailable.');
                $write([$context['recordedAt'], $context['website']['name'], (string) $product['id'],
                    (string) $product['revision'], $product['name'], $product['sku'], $product['price_usd'],
                    $available === 1 ? 'Available' : 'Unavailable']);
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) throw new RuntimeException('Catalog export unavailable.');
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    private static function cell(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new RuntimeException('Catalog export unavailable.');
        return preg_match('/\A(?:[\p{Z}\x{FEFF}\x00-\x20]*[=+\-@]|[\t\r\n])/u', $value) === 1
            ? "'" . $value : $value;
    }
}
