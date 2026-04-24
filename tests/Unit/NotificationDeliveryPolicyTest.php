<?php

declare(strict_types=1);

use App\Services\NotificationDeliveryPolicy;

return [
    'notification delivery policy queues email channel notifications' => static function (): void {
        test_assert_true(class_exists(NotificationDeliveryPolicy::class), 'NotificationDeliveryPolicy class is missing.');

        $policy = new NotificationDeliveryPolicy();

        test_assert_true($policy->shouldQueueDelivery('email'));
        test_assert_same('queued', $policy->statusOnCreate('email'));
        test_assert_same('logged', $policy->statusOnCreate('in_app'));
    },
    'notification delivery policy marks final attempt failures as failed' => static function (): void {
        test_assert_true(class_exists(NotificationDeliveryPolicy::class), 'NotificationDeliveryPolicy class is missing.');

        $policy = new NotificationDeliveryPolicy();

        test_assert_same('queued', $policy->statusOnDeliveryFailure(1, 5));
        test_assert_same('failed', $policy->statusOnDeliveryFailure(5, 5));
    },
];
