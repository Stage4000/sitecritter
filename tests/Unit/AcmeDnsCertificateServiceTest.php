<?php

declare(strict_types=1);

use App\Services\AcmeDnsCertificateService;

return [
    'acme dns certificate service builds certbot dns-01 command with wildcard coverage' => static function (): void {
        test_assert_true(class_exists(AcmeDnsCertificateService::class), 'AcmeDnsCertificateService class is missing.');

        $capturedCommand = '';
        $service = new AcmeDnsCertificateService([
            'certbot_bin' => '/usr/bin/certbot',
            'acme_email' => 'ops@example.test',
            'dns_credentials_file' => '/etc/letsencrypt/rfc2136.ini',
            'dns_propagation_seconds' => 45,
            'acme_server' => 'https://acme-staging-v02.api.letsencrypt.org/directory',
        ], static function (string $command) use (&$capturedCommand): array {
            $capturedCommand = $command;

            return [
                'exit_code' => 0,
                'stdout' => "Certificate is saved at: /etc/letsencrypt/live/example.com/cert.pem\nKey is saved at: /etc/letsencrypt/live/example.com/privkey.pem",
                'stderr' => '',
            ];
        });

        $result = $service->issue('example.com', true);

        test_assert_true(str_contains($capturedCommand, '/usr/bin/certbot'));
        test_assert_true(str_contains($capturedCommand, '--dns-rfc2136'));
        test_assert_true(str_contains($capturedCommand, '--dns-rfc2136-credentials'));
        test_assert_true(str_contains($capturedCommand, '/etc/letsencrypt/rfc2136.ini'));
        test_assert_true(str_contains($capturedCommand, "--cert-name' 'example.com") || str_contains($capturedCommand, '--cert-name'));
        test_assert_true(str_contains($capturedCommand, '*.example.com'));
        test_assert_same('acme-dns01-certbot', $result['provider']);
        test_assert_same('/etc/letsencrypt/live/example.com/fullchain.pem', $result['fullchain_path']);
    },
    'acme dns certificate service renewal command forces renewal for managed cert name' => static function (): void {
        test_assert_true(class_exists(AcmeDnsCertificateService::class), 'AcmeDnsCertificateService class is missing.');

        $capturedCommand = '';
        $service = new AcmeDnsCertificateService([
            'acme_email' => 'ops@example.test',
            'dns_credentials_file' => '/etc/letsencrypt/rfc2136.ini',
        ], static function (string $command) use (&$capturedCommand): array {
            $capturedCommand = $command;

            return [
                'exit_code' => 0,
                'stdout' => '',
                'stderr' => '',
            ];
        });

        $service->renew('example.com', ['example.com', '*.example.com']);

        test_assert_true(str_contains($capturedCommand, '--cert-name'));
        test_assert_true(str_contains($capturedCommand, '--force-renewal'));
        test_assert_true(str_contains($capturedCommand, '*.example.com'));
    },
    'acme dns certificate service requires configured acme email and credentials file' => static function (): void {
        test_assert_true(class_exists(AcmeDnsCertificateService::class), 'AcmeDnsCertificateService class is missing.');

        $service = new AcmeDnsCertificateService([
            'acme_email' => '',
            'dns_credentials_file' => '',
        ], static function (string $command): array {
            return [
                'exit_code' => 0,
                'stdout' => '',
                'stderr' => '',
            ];
        });

        test_assert_throws(
            static fn (): array => $service->issue('example.com', true),
            RuntimeException::class,
            'ACME email'
        );
    },
];
