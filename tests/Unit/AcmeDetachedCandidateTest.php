<?php
declare(strict_types=1);

use App\Services\AcmeDnsCertificateService;

require_once dirname(__DIR__) . '/Support/AcmeCertificateFixture.php';

return [
    'Detached issuance uses private Certbot directories and never reports publication' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-acme-candidate-' . bin2hex(random_bytes(12));
        $path = $root . '/config/live/example.invalid';
        $legacy = new AcmeCertificateFixture();
        $old = AcmeCertificateFixture::pem(5);
        $legacy->write($old);
        $config = ['acme_email'=>'ops@example.invalid', 'dns_credentials_file'=>'/fixture-only.ini',
            'acme_server'=>'https://ca.example.invalid/directory'];
        $calls = 0;
        $runner = static function (string $command) use (&$calls, $root, $path): array {
            ++$calls;
            foreach (['--config'=>$root . '/empty.ini', '--config-dir'=>$root . '/config',
                '--work-dir'=>$root . '/work', '--logs-dir'=>$root . '/logs'] as $flag=>$value) {
                test_assert_true(str_contains($command, "'" . $flag . "' '" . $value . "'"));
            }
            test_assert_true(str_contains($command, "'--no-directory-hooks'"));
            test_assert_same('', file_get_contents($root . '/empty.ini'));
            mkdir($path, 0700, true);
            file_put_contents($path . '/fullchain.pem', AcmeCertificateFixture::pem(6));
            return ['exit_code'=>0, 'stdout'=>''];
        };
        $service = new AcmeDnsCertificateService($config, $runner, $legacy->directory);
        mkdir($root, 0700);
        try {
            $default = new AcmeDnsCertificateService(array_diff_key($config, ['acme_server'=>true]), $runner, $legacy->directory);
            test_assert_throws(static fn () => $default->issueDetachedCandidate('example.invalid', false, $root),
                RuntimeException::class, 'explicit ACME directory');
            test_assert_throws(static fn () => $service->issueDetachedCandidate('example.invalid', false, $root . '/.'),
                RuntimeException::class, 'canonical private');
            chmod($root, 0755);
            test_assert_throws(static fn () => $service->issueDetachedCandidate('example.invalid', false, $root),
                RuntimeException::class, 'canonical private');
            chmod($root, 0700);
            $protected = $legacy->directory . '/candidate';
            mkdir($protected, 0700);
            try {
                test_assert_throws(static fn () => $service->issueDetachedCandidate('example.invalid', false, $protected),
                    RuntimeException::class, 'serving certificate workspace');
            } finally {
                rmdir($protected);
            }
            test_assert_same(0, $calls);
            $receipt = $service->issueDetachedCandidate('example.invalid', false, $root);
            test_assert_same('not_published', $receipt['publication']);
            test_assert_same($path . '/fullchain.pem', $receipt['fullchain_path']);
            test_assert_same($old, file_get_contents($legacy->fullchain));
            test_assert_true(!array_key_exists('command', $receipt));
            test_assert_throws(static fn () => $service->issueDetachedCandidate('example.invalid', false, $root),
                RuntimeException::class, 'canonical private');
            test_assert_same(1, $calls);
        } finally {
            foreach ([$path . '/fullchain.pem', $root . '/empty.ini'] as $file) {
                if (is_file($file)) { unlink($file); }
            }
            foreach ([$path, $root . '/config/live', $root . '/config', $root . '/work', $root . '/logs', $root] as $directory) {
                if (is_dir($directory)) { rmdir($directory); }
            }
        }
    },
];
