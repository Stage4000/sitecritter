<?php

declare(strict_types=1);

namespace App\Services;

/** Plan entitlement does not establish ownership of a website's files. */
class BuilderEnrollmentPolicy
{
    /** @param array<mixed> $service */
    public static function allows(array $service): bool
    {
        return ($service['service_type'] ?? null) === 'website_hosting'
            && !empty($service['builder_enabled'])
            && is_array($service['website'] ?? null)
            && in_array($service['website']['builder_enrolled'] ?? null, [1, '1', true], true);
    }
}
