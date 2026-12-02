<?php

declare(strict_types=1);

namespace App\Services;

/** Searches the dashboard's already authorized service records; this does not load any data. */
final class DashboardServiceSearch
{
    public static function query(mixed $input): string
    {
        if (!is_string($input) || strlen($input) > 480) {
            return '';
        }

        $input = trim($input);

        return preg_match('/\A[^\p{Cc}]{1,120}\z/u', $input) === 1 ? $input : '';
    }

    /** @param array<mixed> $service */
    public static function matches(array $service, string $query): bool
    {
        if ($query === '') {
            return true;
        }

        $name = $service['name'] ?? $service['product_name'] ?? '';
        $pattern = '~' . preg_quote($query, '~') . '~iu';
        if (is_string($name) && preg_match($pattern, $name) === 1) {
            return true;
        }

        foreach ($service['dashboard_domains'] ?? [] as $domain) {
            if (is_string($domain) && preg_match($pattern, $domain) === 1) {
                return true;
            }
        }

        return false;
    }
}
