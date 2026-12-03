<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Native visitor search is bounded to the approved snapshot and never queries private products. */
final class StoreCatalogQuery
{
    public const PAGE_SIZE = 12;

    /** @return array{q:string,page:int} */
    public static function normalize(mixed $q = null, mixed $page = null): array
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
        return ['q' => trim($q), 'page' => (int) $page];
    }
}
