<?php
declare(strict_types=1);
namespace App\Services;
/** Explicit feature-not-enrolled implementation, not an error fallback. */
final class NoManagedPathEnrollment implements ManagedPathRegistry
{
    public function rootsForService(int $serviceId, int $customerId): array { return []; }
}
