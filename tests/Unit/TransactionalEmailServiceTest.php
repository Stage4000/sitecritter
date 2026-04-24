<?php

declare(strict_types=1);

use App\Services\TransactionalEmailService;

return [
    'transactional email service writes log transport entries' => static function (): void {
        test_assert_true(class_exists(TransactionalEmailService::class), 'TransactionalEmailService class is missing.');

        $logPath = sys_get_temp_dir() . '/uhp-transactional-email-' . uniqid('', true) . '.log';
        $service = new TransactionalEmailService('log', 'no-reply@example.test', 'Platform', $logPath);

        $result = $service->send('owner@example.test', 'Subject', 'Body');

        test_assert_same('log', $result['provider']);
        test_assert_true(is_file($logPath), 'Expected transactional log file to exist.');

        $contents = file_get_contents($logPath) ?: '';
        test_assert_true(str_contains($contents, '"to":"owner@example.test"'));

        @unlink($logPath);
    },
    'transactional email service can delegate to php mail transport callback' => static function (): void {
        test_assert_true(class_exists(TransactionalEmailService::class), 'TransactionalEmailService class is missing.');

        $called = false;
        $service = new TransactionalEmailService(
            'mail',
            'no-reply@example.test',
            'Platform',
            sys_get_temp_dir() . '/unused.log',
            static function (string $to, string $subject, string $message, string $headers) use (&$called): bool {
                $called = true;

                return $to === 'owner@example.test'
                    && $subject === 'Invoice paid'
                    && str_contains($headers, 'From:');
            }
        );

        $result = $service->send('owner@example.test', 'Invoice paid', 'Thanks for your payment.');

        test_assert_true($called, 'Expected custom mail sender callback to be invoked.');
        test_assert_same('php-mail', $result['provider']);
    },
    'transactional email service rejects unsupported transports' => static function (): void {
        test_assert_true(class_exists(TransactionalEmailService::class), 'TransactionalEmailService class is missing.');

        $service = new TransactionalEmailService('smtp', 'no-reply@example.test', 'Platform', sys_get_temp_dir() . '/unused.log');

        test_assert_throws(
            static fn (): array => $service->send('owner@example.test', 'Subject', 'Body'),
            RuntimeException::class,
            'Unsupported notification email transport'
        );
    },
];
