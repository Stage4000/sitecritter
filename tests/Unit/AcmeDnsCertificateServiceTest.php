<?php

declare(strict_types=1);

use App\Services\AcmeDnsCertificateService;

require_once dirname(__DIR__) . '/Support/AcmeCertificateFixture.php';

return [
    'acme dns certificate service builds certbot dns-01 command with wildcard coverage' => static function (): void {
        test_assert_true(class_exists(AcmeDnsCertificateService::class), 'AcmeDnsCertificateService class is missing.');

        $capturedCommand = '';
        $fixture = new AcmeCertificateFixture('example.com');
        $leaf = AcmeCertificateFixture::pem(8, 'example.com');
        $fixture->write($leaf . AcmeCertificateFixture::pem(30));
        $service = new AcmeDnsCertificateService([
            'certbot_bin' => '/usr/bin/certbot',
            'acme_email' => 'ops@example.test',
            'dns_credentials_file' => '/etc/letsencrypt/rfc2136.ini',
            'dns_propagation_seconds' => 45,
            'acme_server' => 'https://acme-staging-v02.api.letsencrypt.org/directory',
        ], static function (string $command) use (&$capturedCommand, $fixture): array {
            $capturedCommand = $command;

            return $fixture->certbotResult();
        }, $fixture->directory);

        $result = $service->issue('example.com', true);

        test_assert_true(str_contains($capturedCommand, '/usr/bin/certbot'));
        test_assert_true(str_contains($capturedCommand, '--dns-rfc2136'));
        test_assert_true(str_contains($capturedCommand, '--dns-rfc2136-credentials'));
        test_assert_true(str_contains($capturedCommand, '/etc/letsencrypt/rfc2136.ini'));
        test_assert_true(str_contains($capturedCommand, "--cert-name' 'example.com") || str_contains($capturedCommand, '--cert-name'));
        test_assert_true(str_contains($capturedCommand, '*.example.com'));
        test_assert_same('acme-dns01-certbot', $result['provider']);
        test_assert_same($fixture->fullchain, $result['fullchain_path']);
        $validity = openssl_x509_parse($leaf);
        test_assert_same(gmdate('Y-m-d H:i:s', $validity['validFrom_time_t']), $result['issued_at']);
        test_assert_same(gmdate('Y-m-d H:i:s', $validity['validTo_time_t']), $result['expires_at']);
    },
    'acme dns certificate service renewal command forces renewal for managed cert name' => static function (): void {
        test_assert_true(class_exists(AcmeDnsCertificateService::class), 'AcmeDnsCertificateService class is missing.');

        $capturedCommand = '';
        $fixture = new AcmeCertificateFixture('example.com');
        $fixture->write(AcmeCertificateFixture::pem(4, 'example.com'));
        $service = new AcmeDnsCertificateService([
            'acme_email' => 'ops@example.test',
            'dns_credentials_file' => '/etc/letsencrypt/rfc2136.ini',
        ], static function (string $command) use (&$capturedCommand, $fixture): array {
            $capturedCommand = $command;

            return $fixture->certbotResult();
        }, $fixture->directory);

        $service->renew('example.com', ['example.com', '*.example.com']);

        test_assert_true(str_contains($capturedCommand, '--cert-name'));
        test_assert_true(str_contains($capturedCommand, '--force-renewal'));
        test_assert_true(str_contains($capturedCommand, '*.example.com'));
    },
    'Successful Certbot exit cannot substitute for missing corrupt oversized or expired leaf validity' => static function (): void {
        $fixture = new AcmeCertificateFixture();
        $service = new AcmeDnsCertificateService([
            'acme_email' => 'ops@example.invalid', 'dns_credentials_file' => '/unused-synthetic.ini',
        ], static fn (string $command): array => $fixture->certbotResult(), $fixture->directory);
        test_assert_throws(static fn () => $service->issue('example.invalid', false), RuntimeException::class, 'validity');
        $validOther = AcmeCertificateFixture::pem(7);
        foreach (['', 'not a certificate', "-----BEGIN CERTIFICATE-----\nAAA=\n-----END CERTIFICATE-----\n" . $validOther,
            $validOther . str_repeat('x', 131072), AcmeCertificateFixture::pem(0)] as $content) {
            $fixture->write($content);
            test_assert_throws(static fn () => $service->renew('example.invalid', ['example.invalid']), RuntimeException::class, 'validity');
        }
    },
    'Certbot output cannot select local material outside the requested lineage' => static function (): void {
        $requested = new AcmeCertificateFixture();
        $other = new AcmeCertificateFixture();
        $other->write(AcmeCertificateFixture::pem(10));
        $calls = 0;
        $service = new AcmeDnsCertificateService([
            'acme_email'=>'ops@example.invalid', 'dns_credentials_file'=>'/unused-synthetic.ini',
        ], static function (string $command) use (&$calls, $other): array {
            $calls++;
            return $other->certbotResult();
        }, $requested->directory);
        test_assert_throws(static fn () => $service->issue('example.invalid', false), RuntimeException::class, 'validity');
        test_assert_throws(static fn () => $service->issue('../example.invalid', false), RuntimeException::class, 'valid DNS hostname');
        test_assert_same(1, $calls);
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
