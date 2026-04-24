<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class ServiceHierarchyPolicy
{
    /**
     * @param array<mixed> $parentService
     */
    public function validateOrderParent(string $serviceType, ?array $parentService): void
    {
        if ($serviceType !== 'email_service') {
            if ($parentService !== null) {
                throw new RuntimeException('Only business email add-ons can be attached to a parent hosting service.');
            }

            return;
        }

        if ($parentService === null) {
            throw new RuntimeException('Business email add-ons must be attached to an active website hosting service.');
        }

        if (($parentService['service_type'] ?? null) !== 'website_hosting') {
            throw new RuntimeException('Business email add-ons must be attached to a website hosting service.');
        }

        if (($parentService['status'] ?? null) !== 'active') {
            throw new RuntimeException('The selected website hosting service must be active before adding business email.');
        }
    }

    /**
     * @param array<mixed> $service
     */
    public function domainAuthorityServiceId(array $service): int
    {
        if (($service['service_type'] ?? null) === 'email_service' && !empty($service['parent_service_id'])) {
            return (int) $service['parent_service_id'];
        }

        return (int) $service['id'];
    }

    /**
     * @param array<mixed> $children
     * @param array<mixed> $parentService
     * @return array<mixed>
     */
    public function cascadedChildServices(array $parentService, array $children): array
    {
        if (($parentService['service_type'] ?? null) !== 'website_hosting') {
            return [];
        }

        return array_values(array_filter(
            $children,
            static fn (array $child): bool => ($child['service_type'] ?? null) === 'email_service'
        ));
    }
}
