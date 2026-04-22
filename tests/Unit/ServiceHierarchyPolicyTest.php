<?php

declare(strict_types=1);

use App\Services\ServiceHierarchyPolicy;

return [
    'email add-on orders require an active hosting parent' => static function (): void {
        test_assert_true(class_exists(ServiceHierarchyPolicy::class), 'ServiceHierarchyPolicy class is missing.');

        $policy = new ServiceHierarchyPolicy();

        test_assert_throws(
            static fn (): bool => $policy->validateOrderParent('email_service', null),
            RuntimeException::class,
            'active website hosting service'
        );
    },
    'email add-on parents must be active website hosting services' => static function (): void {
        test_assert_true(class_exists(ServiceHierarchyPolicy::class), 'ServiceHierarchyPolicy class is missing.');

        $policy = new ServiceHierarchyPolicy();

        test_assert_throws(
            static fn (): bool => $policy->validateOrderParent('email_service', [
                'id' => 41,
                'service_type' => 'email_service',
                'status' => 'active',
            ]),
            RuntimeException::class,
            'website hosting service'
        );

        test_assert_throws(
            static fn (): bool => $policy->validateOrderParent('email_service', [
                'id' => 42,
                'service_type' => 'website_hosting',
                'status' => 'suspended',
            ]),
            RuntimeException::class,
            'must be active'
        );
    },
    'email add-on domain authority follows the hosting parent' => static function (): void {
        test_assert_true(class_exists(ServiceHierarchyPolicy::class), 'ServiceHierarchyPolicy class is missing.');

        $policy = new ServiceHierarchyPolicy();

        test_assert_same(12, $policy->domainAuthorityServiceId([
            'id' => 27,
            'service_type' => 'email_service',
            'parent_service_id' => 12,
        ]));

        test_assert_same(27, $policy->domainAuthorityServiceId([
            'id' => 27,
            'service_type' => 'website_hosting',
            'parent_service_id' => null,
        ]));
    },
];
