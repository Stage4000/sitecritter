<?php

declare(strict_types=1);

use App\Services\ServiceOperationsService;
use Tests\Support\FakeApplication;
use Tests\Support\FakeAuditService;
use Tests\Support\FakeBuilderService;
use Tests\Support\FakeEmailService;
use Tests\Support\FakeNotificationService;
use Tests\Support\FakeQueue;
use Tests\Support\FakeServiceLifecycleService;
use Tests\Support\FakeServiceQueryService;

return [
    'hosting suspension cascades to child email add-ons' => static function (): void {
        $services = new FakeServiceQueryService();
        $services->servicesById = [
            10 => [
                'id' => 10,
                'service_type' => 'website_hosting',
                'builder_enabled' => 1,
                'website' => ['builder_enrolled' => 1],
                'status' => 'active',
            ],
        ];
        $services->childrenByParent = [
            10 => [
                [
                    'id' => 20,
                    'service_type' => 'email_service',
                    'status' => 'active',
                ],
            ],
        ];

        $lifecycle = new FakeServiceLifecycleService();
        $queue = new FakeQueue();
        $email = new FakeEmailService();
        $builder = new FakeBuilderService();
        $notifications = new FakeNotificationService();
        $audit = new FakeAuditService();

        $service = new ServiceOperationsService(new FakeApplication(
            $services,
            $lifecycle,
            $queue,
            $email,
            $builder,
            $notifications,
            $audit,
        ));

        $service->handleSuspend([
            'payload' => [
                'service_id' => 10,
                'reason' => 'Manual hold',
            ],
        ]);

        test_assert_same(
            [
                ['service_id' => 10, 'held' => true],
                ['service_id' => 20, 'held' => true],
            ],
            $email->holds,
            'Expected suspend to hold both the hosting service and its email child.'
        );

        test_assert_true(
            in_array(['method' => 'markSuspended', 'service_id' => 20, 'reason' => 'Manual hold'], $lifecycle->calls, true),
            'Expected child email service to be marked suspended when parent hosting is suspended.'
        );
    },
    'hosting reactivation cascades to child email add-ons' => static function (): void {
        $services = new FakeServiceQueryService();
        $services->servicesById = [
            10 => [
                'id' => 10,
                'service_type' => 'website_hosting',
                'builder_enabled' => 1,
                'website' => ['builder_enrolled' => 1],
                'status' => 'suspended',
            ],
        ];
        $services->childrenByParent = [
            10 => [
                [
                    'id' => 20,
                    'service_type' => 'email_service',
                    'status' => 'suspended',
                ],
            ],
        ];

        $lifecycle = new FakeServiceLifecycleService();
        $queue = new FakeQueue();
        $email = new FakeEmailService();
        $builder = new FakeBuilderService();
        $notifications = new FakeNotificationService();
        $audit = new FakeAuditService();

        $service = new ServiceOperationsService(new FakeApplication(
            $services,
            $lifecycle,
            $queue,
            $email,
            $builder,
            $notifications,
            $audit,
        ));

        $service->handleReactivate([
            'payload' => [
                'service_id' => 10,
            ],
        ]);

        test_assert_same(
            [
                ['service_id' => 10, 'held' => false],
                ['service_id' => 20, 'held' => false],
            ],
            $email->holds,
            'Expected reactivation to release holds on both the hosting service and its email child.'
        );

        test_assert_true(
            in_array(['method' => 'markReactivated', 'service_id' => 20], $lifecycle->calls, true),
            'Expected child email service to be reactivated when parent hosting is restored.'
        );
    },
];
