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
    'Only a direct public chain or the exact local Certbot archive lineage can supply validity' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-certbot-link-' . bin2hex(random_bytes(12));
        $live = $root . '/live/example.invalid';
        $exactArchive = $root . '/archive/example.invalid';
        $otherArchive = $root . '/archive/other.invalid';
        mkdir($live, 0700, true);
        mkdir($exactArchive, 0700, true);
        mkdir($otherArchive, 0700, true);
        $path = $live . '/fullchain.pem';
        $legitimate = $exactArchive . '/fullchain2.pem';
        $outside = $otherArchive . '/fullchain2.pem';
        $pem = AcmeCertificateFixture::pem(7);
        file_put_contents($legitimate, $pem);
        file_put_contents($outside, $pem);
        try {
            $service = new AcmeDnsCertificateService([
                'acme_email'=>'ops@example.invalid', 'dns_credentials_file'=>'/unused-synthetic.ini',
            ], static fn (string $command): array => ['exit_code'=>0,'stdout'=>'','stderr'=>''], $root . '/live');
            symlink('../../archive/example.invalid/fullchain2.pem', $path);
            $issued = $service->issue('example.invalid', false);
            test_assert_same($path, $issued['fullchain_path']);
            unlink($path);
            symlink('../../archive/other.invalid/fullchain2.pem', $path);
            test_assert_throws(static fn () => $service->renew('example.invalid', ['example.invalid']), RuntimeException::class, 'validity');

            unlink($path);
            test_assert_true(link($outside, $path), 'Could not create local hard-link fixture.');
            test_assert_throws(static fn () => $service->renew('example.invalid', ['example.invalid']), RuntimeException::class, 'validity');

            $invalidRoot = new AcmeDnsCertificateService([
                'acme_email'=>'ops@example.invalid', 'dns_credentials_file'=>'/unused-synthetic.ini',
            ], static fn (string $command): never => throw new LogicException('Must not invoke Certbot'), $root . '/%2e%2e');
            test_assert_throws(static fn () => $invalidRoot->issue('example.invalid', false), RuntimeException::class, 'directory');
        } finally {
            if (is_link($path) || is_file($path)) { unlink($path); }
            unlink($legitimate);
            unlink($outside);
            foreach ([$live,$exactArchive,$otherArchive,$root . '/live',$root . '/archive',$root] as $path) {
                rmdir($path);
            }
        }
    },
    'Certbot stderr and stdout are drained concurrently and retain a bounded diagnostic' => static function (): void {
        if (!function_exists('proc_open')) {
            return;
        }
        $dir = sys_get_temp_dir() . '/sc-acme-output-' . bin2hex(random_bytes(12));
        mkdir($dir,0700);
        $binary = $dir . '/certbot';
        $script = <<<'FIXTURE'
#!/usr/bin/env php
<?php
fwrite(STDERR, str_repeat('e', 250000));
fwrite(STDOUT, str_repeat('o', 250000));
fwrite(STDERR, "\nsynthetic-certificate-diagnostic\n");
exit(47);
FIXTURE;
        try {
            file_put_contents($binary,$script);
            chmod($binary,0700);
            $service = new AcmeDnsCertificateService([
                'certbot_bin' => $binary,
                'acme_email' => 'ops@example.invalid',
                'dns_credentials_file' => '/unused-synthetic.ini',
            ], null, $dir);
            $failure = null;
            try {
                $service->issue('example.invalid', false);
            } catch (RuntimeException $error) {
                $failure = $error->getMessage();
            }
            test_assert_true(is_string($failure));
            test_assert_true(strlen($failure) <= 4096);
            test_assert_true(str_ends_with($failure, 'synthetic-certificate-diagnostic'));
        } finally {
            unlink($binary);
            rmdir($dir);
        }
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
