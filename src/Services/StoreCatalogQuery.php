<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Native visitor search is bounded to the approved snapshot and never queries private products. */
final class StoreCatalogQuery
{
    public const PAGE_SIZE = 12;
    public const SORT_LABELS = [
        'catalog'=>'Catalog order',
        'name'=>'Name: A to Z',
        'price-low'=>'Price: low to high',
        'price-high'=>'Price: high to low',
    ];

    /** @return array{q:string,page:int,sort:string} */
    public static function normalize(mixed $q = null, mixed $page = null, mixed $sort = null): array
    {
        if ($q === null) { $q = ''; }
        if (!is_string($q) || strlen($q) > 480 || !mb_check_encoding($q, 'UTF-8') || mb_strlen($q, 'UTF-8') > 120
            || preg_match('/[\x00-\x1f\x7f]/', $q) === 1) {
            throw new InvalidArgumentException('Search product names with up to 120 characters.');
        }
        if ($page === null || $page === '') { $page = 1; }
        if ((!is_int($page) && !is_string($page)) || preg_match('/\A[1-5]\z/D', (string) $page) !== 1) {
            throw new InvalidArgumentException('Choose a valid catalog page.');
        }
        if ($sort === null || $sort === '') { $sort = 'catalog'; }
        if (!is_string($sort) || !array_key_exists($sort, self::SORT_LABELS)) {
            throw new InvalidArgumentException('Choose one of the listed catalog sort orders.');
        }
        return ['q' => trim($q), 'page' => (int) $page, 'sort' => $sort];
    }

    /** Sort the published list before pagination; returning zero keeps snapshot order on a tie.
     * @template T of array<mixed>
     * @param list<T> $products
     * @return list<T>
     */
    public static function sorted(array $products, string $sort): array
    {
        if (!array_key_exists($sort, self::SORT_LABELS)) { throw new InvalidArgumentException('Unknown catalog sort order.'); }
        if ($sort === 'catalog') { return $products; }

        if ($sort === 'name') {
            usort($products, static fn(array $a, array $b): int =>
                strnatcmp(mb_strtolower((string)$a['name'],'UTF-8'), mb_strtolower((string)$b['name'],'UTF-8')));
        } else {
            // Canonical published USD amounts include two decimals and at most eight whole digits.
            // Compare fixed-width strings exactly, including zero and values above the invoice limit.
            $key = static fn(array $item): string => str_pad((string)$item['price'], 11, '0', STR_PAD_LEFT);
            usort($products, static fn(array $a,array $b): int =>
                $sort === 'price-low' ? strcmp($key($a),$key($b)) : strcmp($key($b),$key($a)));
        }

        return $products;
    }
}
