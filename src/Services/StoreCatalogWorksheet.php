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
        if (!is_array($context['website'] ?? null) || !is_string($context['website']['name'] ?? null)
            || !is_string($context['recordedAt'] ?? null) || !is_array($context['products'] ?? null)) {
            throw new RuntimeException('Catalog export unavailable.');
        }
        $recordedAt = $context['recordedAt'];
        $website = $context['website']['name'];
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
            $rows = array_map(static fn (mixed $row): array => self::cells($row, $recordedAt, $website), $context['products']);
            foreach ($rows as $row) {
                $write($row);
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) throw new RuntimeException('Catalog export unavailable.');
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    /** @return list<string> */
    private static function cells(mixed $product, string $recordedAt, string $website): array
    {
        if (!is_array($product) || !is_scalar($product['available'] ?? null)
            || !is_scalar($product['id'] ?? null) || !is_scalar($product['revision'] ?? null)
            || !is_string($product['name'] ?? null) || !is_string($product['sku'] ?? null)
            || !is_string($product['price_usd'] ?? null)) {
            throw new RuntimeException('Catalog export unavailable.');
        }
        $available = (int) $product['available'];
        if (!in_array($available, [0, 1], true)) throw new RuntimeException('Catalog export unavailable.');
        return [$recordedAt, $website, (string) $product['id'], (string) $product['revision'],
            $product['name'], $product['sku'], $product['price_usd'], $available === 1 ? 'Available' : 'Unavailable'];
    }

    private static function cell(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new RuntimeException('Catalog export unavailable.');
        return preg_match('/\A(?:[\p{Z}\p{Cc}\p{Cf}]*[=+\-@]|[\t\r\n])/u', $value) === 1
            ? "'" . $value : $value;
    }
}
