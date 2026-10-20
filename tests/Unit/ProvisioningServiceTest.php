<?php

declare(strict_types=1);

use App\Services\ProvisioningService;
use Tests\Support\ProvisioningApplication;

require_once dirname(__DIR__) . '/Support/ProvisioningFakes.php';

function provisioning_fixture(callable $test, int $builderEnabled = 0): void
{
    $root = sys_get_temp_dir() . '/sitecritter-provision-' . bin2hex(random_bytes(8));
    mkdir($root . '/service-1/public', 0700, true);
    try {
        $app = new ProvisioningApplication($root, $builderEnabled);
        $test(new ProvisioningService($app), $root . '/service-1/public', $root, $app);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

$tests = [];
foreach ([0, 1] as $enabled) {
    $tests['Provisioning creates builder pages only when the plan includes the builder, enabled=' . $enabled] = static function () use ($enabled): void {
        provisioning_fixture(static function ($service, $public, $root, $app) use ($enabled): void {
            file_put_contents($public . '/index.php', '<?php echo "Customer";');
            $service->provisionWebsiteService(1);
            $service->provisionWebsiteService(1);
            $queries = implode("\n", $app->database->pdo()->executed);
            test_assert_same($enabled === 1, str_contains($queries, 'INSERT INTO website_pages'));
            test_assert_same($enabled === 1, str_contains($queries, 'INSERT INTO website_page_revisions'));
            test_assert_same('<?php echo "Customer";', file_get_contents($public . '/index.php'));
            test_assert_true(!file_exists($public . '/index.html'));
        }, $enabled);
    };
}
foreach ([0, 1] as $builderEnabled) {
    $tests['Provisioning preserves an existing homepage on 20 retries, builder=' . $builderEnabled] = static function () use ($builderEnabled): void {
        provisioning_fixture(static function ($service, $public): void {
            file_put_contents($public . '/index.html', 'Customer homepage');
            for ($i = 0; $i < 20; $i++) { $service->provisionWebsiteService(1); }
            test_assert_same('Customer homepage', file_get_contents($public . '/index.html'));
        }, $builderEnabled);
    };
    $tests['Provisioning creates a starter page only on an empty site, builder=' . $builderEnabled] = static function () use ($builderEnabled): void {
        provisioning_fixture(static function ($service, $public): void {
            $service->provisionWebsiteService(1);
            $initial = file_get_contents($public . '/index.html');
            test_assert_true(str_contains($initial, 'Fixture'));
            file_put_contents($public . '/index.html', 'Published replacement');
            $service->provisionWebsiteService(1);
            test_assert_same('Published replacement', file_get_contents($public . '/index.html'));
        }, $builderEnabled);
    };
}
foreach (['index.php', '.htaccess', 'assets'] as $existing) {
    $tests['Provisioning does not insert a placeholder into a site containing ' . $existing] = static function () use ($existing): void {
        provisioning_fixture(static function ($service, $public) use ($existing): void {
            if ($existing === 'assets') { mkdir($public . '/assets'); file_put_contents($public . '/assets/site.css', 'body{}'); }
            else { file_put_contents($public . '/' . $existing, 'Original content'); }
            $service->provisionWebsiteService(1);
            test_assert_true(!file_exists($public . '/index.html'), 'Custom site must not acquire a starter homepage.');
            $path = $existing === 'assets' ? '/assets/site.css' : '/' . $existing;
            test_assert_same($existing === 'assets' ? 'body{}' : 'Original content', file_get_contents($public . $path));
        });
    };
}
$tests['Provisioning rejects a symlinked public directory without changing another tenant'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root): void {
        mkdir($root . '/service-2/public', 0700, true);
        file_put_contents($root . '/service-2/public/index.html', 'Other tenant');
        rmdir($public);
        symlink($root . '/service-2/public', $public);
        test_assert_throws(static fn () => $service->provisionWebsiteService(1), RuntimeException::class);
        test_assert_same('Other tenant', file_get_contents($root . '/service-2/public/index.html'));
    });
};
$tests['Provisioning preserves a dangling homepage symlink without writing its target'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root): void {
        symlink($root . '/outside.html', $public . '/index.html');
        $service->provisionWebsiteService(1);
        test_assert_true(is_link($public . '/index.html'));
        test_assert_true(!file_exists($root . '/outside.html'));
    });
};
$tests['Provisioning rejects a symlinked service directory before creating data or backups'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root): void {
        mkdir($root . '/service-2/public', 0700, true);
        file_put_contents($root . '/service-2/public/index.html', 'Other tenant');
        rmdir($public);
        rmdir(dirname($public));
        symlink($root . '/service-2', dirname($public));
        test_assert_throws(static fn () => $service->provisionWebsiteService(1), RuntimeException::class);
        test_assert_true(!file_exists($root . '/service-2/data'));
        test_assert_true(!file_exists($root . '/service-2/backups'));
        test_assert_same('Other tenant', file_get_contents($root . '/service-2/public/index.html'));
    });
};
$tests['Provisioning fails safely when the empty public directory is not writable'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root, $app): void {
        // Run the suite as a non-root user so filesystem permissions are enforced.
        chmod($public, 0500);
        try {
            test_assert_throws(static fn () => $service->provisionWebsiteService(1), RuntimeException::class);
            test_assert_true(!file_exists($public . '/index.html'));
            test_assert_true(!in_array('markActive', array_column($app->lifecycle->calls, 'method'), true));
        } finally {
            chmod($public, 0700);
        }
    });
};
$tests['Provisioning retries safely after a partial write failure without publishing broken output'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root): void {
        $script = $root . '/failed-write.php';
        $bootstrap = dirname(__DIR__) . '/bootstrap.php';
        $fakes = dirname(__DIR__) . '/Support/ProvisioningFakes.php';
        file_put_contents($script, '<?php require ' . var_export($bootstrap, true) . '; require_once ' . var_export($fakes, true) . ';'
            . '$app = new \\Tests\\Support\\ProvisioningApplication(' . var_export($root, true) . ', 0);'
            . 'try { (new \\App\\Services\\ProvisioningService($app))->provisionWebsiteService(1); }'
            . 'catch (Throwable $e) { if (!in_array($e->getMessage(), ["Failed to write starter website output.", "Failed to flush starter website output."], true)) { fwrite(STDERR, $e->getMessage()); exit(13); } exit(file_exists(' . var_export($public . '/index.html', true) . ') ? 12 : 0); } exit(11);');
        // Linux appliance/CI regression: cap one file at 1024 bytes and ignore SIGXFSZ
        // so PHP reports the real failed write instead of terminating the child.
        $command = ['bash', '-c', 'ulimit -f 1; trap "" XFSZ; exec "$@"', 'provision-test', PHP_BINARY, $script];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        test_assert_true(is_resource($process), 'Failed to launch write-failure fixture.');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        test_assert_same(0, proc_close($process), 'Failed write must leave no published output. ' . $stdout . $stderr);
        test_assert_true(!file_exists($public . '/index.html'));
        $service->provisionWebsiteService(1);
        test_assert_true(str_contains(file_get_contents($public . '/index.html'), '</html>'));
        test_assert_same([], glob($root . '/service-1/data/.provision-*'));
    });
};
return $tests;
