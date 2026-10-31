<?php
declare(strict_types=1);
namespace App\Services;
/** Trusted application composition only; never populated from request flags. */
interface ManagedPathRegistry
{
    /** @return list<string> Canonical reserved subtree roots; errors must throw. */
    public function rootsForService(int $serviceId, int $customerId): array;
}
