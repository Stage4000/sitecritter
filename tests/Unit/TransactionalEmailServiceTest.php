<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';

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
        test_assert_same('log-' . substr(hash('sha256', rtrim($contents, "\r\n")), 0, 40), $result['reference']);

        @unlink($logPath);
    },
    'transactional email service can delegate to php mail transport callback' => static function (): void {
        test_assert_true(class_exists(TransactionalEmailService::class), 'TransactionalEmailService class is missing.');

        $called = false;
        $service = \Tests\Support\SyntheticMail::notices(
            'mail',
            'no-reply@example.test',
            'Platform',
            sys_get_temp_dir() . '/unused.log',
            static function (string $to, string $subject, string $message, string $headers) use (&$called): bool {
                $called = true;

                return $to === 'owner@example.test'
                    && $subject === '=?UTF-8?B?SW52b2ljZSBwYWlk?='
                    && str_contains($headers, 'From:');
            }
        );

        $result = $service->send('owner@example.test', 'Invoice paid', 'Thanks for your payment.');

        test_assert_true($called, 'Expected custom mail sender callback to be invoked.');
        test_assert_same('php-mail', $result['provider']);
        test_assert_true(preg_match('/\Amail-[a-f0-9]{40}\z/', $result['reference']) === 1);
        $second = $service->send('owner@example.test', 'Invoice paid', 'Thanks for your payment.');
        test_assert_true($second['reference'] !== $result['reference']);
    },
    'php mail refuses invalid sender or header control characters before invoking transport' => static function (): void {
        $calls = 0;
        $sender = static function () use (&$calls): bool { $calls++; return true; };
        foreach ([
            ['not-an-address', 'Platform', 'Invoice paid', 'valid single-line sender'],
            ['notifications@example.test', "Platform\nPortal", 'Invoice paid', 'valid single-line sender'],
            ['notifications@example.test', 'Platform', "Invoice\npaid", 'single-line subject'],
        ] as [$address, $name, $subject, $error]) {
            $service = \Tests\Support\SyntheticMail::notices('mail', $address, $name, sys_get_temp_dir() . '/unused.log', $sender);
            test_assert_throws(
                static fn (): array => $service->send('owner@example.test', $subject, "A legitimate\nmultiline body"),
                \App\Services\NotificationTransportRefused::class,
                $error
            );
        }
        test_assert_same(0, $calls);
    },
    'php mail preserves legal quoted display names and multiline message bodies' => static function (): void {
        $called = false;
        $service = \Tests\Support\SyntheticMail::notices(
            'mail', 'no-reply@example.test', 'Support "Desk"', sys_get_temp_dir() . '/unused.log',
            static function (string $to, string $subject, string $body, string $headers) use (&$called): bool {
                $called = true;
                test_assert_same("First line\nSecond line", $body);
                test_assert_true(str_contains($headers, 'From: "Support \"Desk\"" <no-reply@example.test>'));
                return true;
            }
        );
        $service->send('owner@example.test', 'A message', "First line\nSecond line");
        test_assert_true($called);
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
    'Transactional native mail encodes a long multibyte subject as bounded ASCII words' => static function (): void {
        $original = 'Invoice paid ' . str_repeat('é 🚀 ', 15);
        $captured = null;
        $service = \Tests\Support\SyntheticMail::notices('mail', 'notifications@example.test', 'Platform', '/unused',
            static function (string $to, string $subject, string $body, string $headers) use (&$captured): bool {
                $captured = [$to, $subject];
                return true;
            });
        $service->send('owner+receipt@example.test', rtrim($original), 'Body');
        test_assert_same('owner+receipt@example.test', $captured[0]);
        test_assert_same(0, preg_match('/[^\x20-\x7e]/', $captured[1]));
        foreach (explode(' ', $captured[1]) as $word) {
            test_assert_true(strlen($word) <= 75);
        }
        test_assert_same(rtrim($original), iconv_mime_decode($captured[1], 0, 'UTF-8'));
    },
];
