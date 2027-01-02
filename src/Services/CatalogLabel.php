<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Display snapshots only. Keep the original catalog names, IDs and billing terms intact. */
final class CatalogLabel
{
    // services.name, order_items.description and invoice_items.description are VARCHAR(255).
    private const LIMIT = 255;

    public static function service(string $first, string $second, bool $trial = false): string
    {
        return self::join($first, ' - ', $second, $trial ? 'Trial: ' : '', '');
    }

    /** @param array{quantity:int,unit:string,total:string}|null $inboxes Validated recurring price snapshot. */
    public static function charge(string $product, string $plan, string $prefix = '', ?array $inboxes = null): string
    {
        $terms = $inboxes === null ? '' : sprintf(' (%d × $%s per inbox/month)', $inboxes['quantity'], $inboxes['unit']);
        return self::join($product, ' / ', $plan, $prefix, $terms);
    }

    private static function join(string $left, string $separator, string $right, string $prefix, string $suffix): string
    {
        $label = $prefix . $left . $separator . $right . $suffix;
        if (mb_strlen($label, 'UTF-8') <= self::LIMIT) {
            return $label;
        }

        // Reserve the exact invoice terms first. A short name leaves its unused
        // space to the other name, so a long product never hides an entire plan.
        $room = self::LIMIT - mb_strlen($prefix . $separator . $suffix, 'UTF-8');
        if ($room < 2) {
            throw new RuntimeException('The billing terms do not fit the saved label.');
        }
        $leftLimit = min(mb_strlen($left, 'UTF-8'), max(intdiv($room, 2), $room - mb_strlen($right, 'UTF-8')));
        return $prefix . self::shorten($left, $leftLimit) . $separator
            . self::shorten($right, $room - $leftLimit) . $suffix;
    }

    private static function shorten(string $text, int $limit): string
    {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }

        // Keep distinguishing endings (e.g. region or plan tier). Count database
        // characters while cutting only at complete user-visible characters.
        if (preg_match_all('/\X/u', $text, $matches) === false) {
            throw new RuntimeException('The catalog label could not be read.');
        }
        $tail = '';
        $remaining = $limit - 1;
        $end = intdiv($remaining, 3);
        foreach (array_reverse($matches[0]) as $cluster) {
            $size = mb_strlen($cluster, 'UTF-8');
            if ($size > $end) {
                break;
            }
            $tail = $cluster . $tail;
            $end -= $size;
            $remaining -= $size;
        }
        $head = '';
        foreach ($matches[0] as $cluster) {
            $size = mb_strlen($cluster, 'UTF-8');
            if ($size > $remaining) {
                break;
            }
            $head .= $cluster;
            $remaining -= $size;
        }
        return rtrim($head) . '…' . ltrim($tail);
    }
}
