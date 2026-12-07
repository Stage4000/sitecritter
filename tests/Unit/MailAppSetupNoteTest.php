<?php

declare(strict_types=1);

use App\Application;
use App\Services\MailAppSetupNote;

return [
    'mail app settings retain the shared mode and legacy ports unless explicitly configured' => static function (): void {
        $app = new Application(['mail' => ['host' => 'mail.example.test']]);
        $settings = $app->email()->connectionSettings();
        test_assert_same([
            'Incoming (IMAP)' => 'mail.example.test:993',
            'Incoming (POP)' => 'mail.example.test:995',
            'Outgoing (SMTP)' => 'mail.example.test:465',
            'Security' => 'SSL/TLS',
        ], MailAppSetupNote::connectionLines($settings));
        $note = MailAppSetupNote::text($settings);
        test_assert_true(str_contains($note, 'Username: your full mailbox address'));
        test_assert_true(!str_contains($note, '@'));
    },
    'explicit protocol TLS modes and disabled POP match the saved mail app note' => static function (): void {
        $app = new Application(['mail' => [
            'host' => '127.0.0.1', 'imap_port' => 11430, 'smtp_port' => 11587,
            'imap_security' => 'ssl/tls', 'smtp_security' => 'starttls', 'pop_enabled' => false,
        ]]);
        $settings = $app->email()->connectionSettings();
        $note = MailAppSetupNote::text($settings, 'owned.inbox@example.test');
        test_assert_true(str_contains($note, "Incoming (IMAP): 127.0.0.1:11430\nOutgoing (SMTP): 127.0.0.1:11587\nIMAP security: SSL/TLS\nSMTP security: STARTTLS\nUsername: owned.inbox@example.test\n"));
        test_assert_true(!str_contains($note, 'POP') && !str_contains($note, '995'));
        test_assert_true(str_contains($note, 'not a sign-in or delivery check'));
    },
];
