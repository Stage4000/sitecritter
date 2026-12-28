<?php

declare(strict_types=1);

namespace App\Services;

use App\Hosting\ApacheSiteConfig;
use RuntimeException;

/** Checks only the operator record. Publication still requires a matching, ready primary domain. */
final class BuilderReleaseDestination
{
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
