<?php

declare(strict_types=1);

use App\Services\BuilderEnrollmentPolicy;

return [
    'Builder enrollment accepts only explicit boolean ownership plus plan entitlement' => static function (): void {
        $base = ['service_type' => 'website_hosting', 'builder_enabled' => 1, 'website' => []];
        foreach ([1, '1', true] as $value) {
            $service = $base;
            $service['website']['builder_enrolled'] = $value;
            test_assert_true(BuilderEnrollmentPolicy::allows($service));
        }
        foreach ([null, 0, '0', false, 2, 'yes', 'true', 1.0, [], ''] as $value) {
            $service = $base;
            $service['website']['builder_enrolled'] = $value;
            test_assert_true(!BuilderEnrollmentPolicy::allows($service));
        }
        test_assert_true(!BuilderEnrollmentPolicy::allows($base));
        test_assert_true(!BuilderEnrollmentPolicy::allows([]));
        test_assert_true(!BuilderEnrollmentPolicy::allows(['service_type' => 'website_hosting', 'builder_enabled' => 1, 'website' => 'builder']));
        foreach ([['builder_enabled' => 0], ['service_type' => 'email_service'], ['website' => null]] as $change) {
            test_assert_true(!BuilderEnrollmentPolicy::allows(array_replace($base, ['website' => ['builder_enrolled' => 1]], $change)));
        }
    },
];
