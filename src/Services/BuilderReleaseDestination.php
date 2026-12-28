<?php

declare(strict_types=1);

namespace App\Services;

use App\Hosting\ApacheSiteConfig;
use RuntimeException;

/** Shared binding and primary-domain checks for editor guidance and checked publication. */
final class BuilderReleaseDestination
{
    /**
     * Compare one primary row with the trusted destination. Editor hints use
     * the saved service summary. Publication re-reads the primary rows.
     * @param array<mixed> $primary
     */
    public static function matchesPrimary(array $primary, int $customer, string $host): bool
    {
        return CustomerSupportGrants::id($primary['customer_id'] ?? null) === $customer
            && ($primary['domain_name'] ?? null) === $host
            && in_array($primary['status'] ?? null, ['dns_ready', 'ssl_active'], true);
    }

    public static function host(mixed $binding, int $customer, int $website): ?string
    {
        // A numeric prefix, checkbox or rounded number must never name an account or site.
        if (!is_array($binding)
            || CustomerSupportGrants::id($binding['customer_id'] ?? null) !== $customer
            || CustomerSupportGrants::id($binding['website_id'] ?? null) !== $website
            || !is_string($binding['origin'] ?? null)) {
            return null;
        }

        $origin = $binding['origin'];
        $host = parse_url($origin, PHP_URL_HOST);
        if (!is_string($host)) {
            return null;
        }
        try {
            return $origin === 'https://' . (new ApacheSiteConfig())->hostname($host) ? $host : null;
        } catch (RuntimeException) {
            return null;
        }
    }
}
