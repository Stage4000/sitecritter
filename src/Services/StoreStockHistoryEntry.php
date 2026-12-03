<?php

declare(strict_types=1);

namespace App\Services;

/** Projects only known inventory fields; arbitrary audit context never reaches the owner view. */
final class StoreStockHistoryEntry
{
    /** @param array<mixed> $row
     * @return array<mixed>|null
     */
    public static function fromRow(array $row, int $websiteId, int $productId): ?array
    {
        $context = is_string($row['context_json'] ?? null) ? json_decode($row['context_json'], true) : null;
        if (!is_array($context) || ($context['website_id'] ?? null) !== $websiteId || ($context['product_id'] ?? null) !== $productId) {
            return null;
        }
        $current = self::whole($context['stock_quantity'] ?? null, 0, StoreProducts::MAX_STOCK_QUANTITY);
        $previous = self::whole($context['previous_stock_quantity'] ?? null, 0, StoreProducts::MAX_STOCK_QUANTITY);
        $revision = self::whole($context['revision'] ?? null, 1, PHP_INT_MAX);
        $initial = array_key_exists('previous_stock_quantity', $context) && $context['previous_stock_quantity'] === null;
        $verified = $current !== null && $revision !== null && ($previous !== null || $initial);
        $name = $row['actor_name'] ?? null;
        return ['id'=>(int) $row['id'], 'recordedAt'=>is_string($row['created_at'] ?? null) ? $row['created_at'] : '',
            'actor'=>is_string($name) && mb_check_encoding($name, 'UTF-8') && trim($name) !== '' ? $name : 'Editor unavailable',
            'hasDetails'=>$verified, 'revision'=>$verified ? (string) $revision : null,
            'previous'=>$verified && !$initial ? (string) $previous : null,
            'current'=>$verified ? (string) $current : null,
            'change'=>$verified && !$initial ? (string) ($current - $previous) : null,
            'title'=>!$verified ? 'Saved record with incomplete details' : ($initial ? 'Initial stock recorded'
                : ($current === $previous ? 'Option saved without changing stock' : 'Stock changed'))];
    }

    private static function whole(mixed $value, int $min, int $max): ?int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A(?:0|[1-9][0-9]*)\z/D', (string) $value) !== 1) return null;
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min, 'max_range'=>$max]]);
        return $number === false ? null : $number;
    }
}
