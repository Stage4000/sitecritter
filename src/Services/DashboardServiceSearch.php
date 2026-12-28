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

    /**
     * @param array<mixed> $service
     * @psalm-api Used by the service list in the customer dashboard view.
     */
    public static function matches(array $service, string $query): bool
    {
        if ($query === '') {
            return true;
        }

        if (preg_match('/\A#[1-9][0-9]*\z/', $query) === 1) {
            /** @var mixed $id */
            $id = $service['id'] ?? null;
            return (is_int($id) || is_string($id)) && (string) $id === substr($query, 1);
        }

        $site = self::websiteName($service);
        /** @var mixed $name */
        $name = $service['name'] ?? $service['product_name'] ?? '';
        return (is_string($name) && self::contains($name, $query))
            || ($site !== null && self::contains($site, $query))
            || self::matchingDomain($service, $query) !== null;
    }

    /** @param array<mixed> $service */
    public static function websiteName(array $service): ?string
    {
        if (($service['service_type'] ?? '') !== 'website_hosting' || !is_array($service['website'] ?? null)) {
            return null;
        }
        /** @var mixed $name */
        $name = $service['website']['name'] ?? null;
        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    /**
     * Use the same literal match for the result and its address link.
     * An unfiltered card shows the first saved address, which may be an alias.
     * @param array<mixed> $service
     * @psalm-api Used by the address shortcut in the customer dashboard view.
     */
    public static function matchingDomain(array $service, string $query): ?string
    {
        $domains = $service['dashboard_domains'] ?? null;
        if (!is_array($domains)) {
            return null;
        }
        /** @var mixed $domain */
        foreach ($domains as $domain) {
            if (is_string($domain) && trim($domain) !== '' && ($query === '' || self::contains($domain, $query))) {
                return $domain;
            }
        }

        return null;
    }

    private static function contains(string $value, string $query): bool
    {
        return preg_match('~' . preg_quote($query, '~') . '~iu', $value) === 1;
    }
}
