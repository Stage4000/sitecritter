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
    $tests['Provisioning never infers builder ownership or creates revisions from plan entitlement, enabled=' . $enabled] = static function () use ($enabled): void {
        provisioning_fixture(static function ($service, $public, $root, $app): void {
            file_put_contents($public . '/index.php', '<?php echo "Customer";');
            $service->provisionWebsiteService(1);
            $service->provisionWebsiteService(1);
            $queries = implode("\n", $app->database->pdo()->executed);
            test_assert_true(!str_contains($queries, 'INSERT INTO website_pages'));
            test_assert_true(!str_contains($queries, 'INSERT INTO website_page_revisions'));
            test_assert_same(0, $app->database->pdo()->websiteRecord['builder_enrolled']);
            test_assert_same('draft', $app->database->pdo()->websiteRecord['publish_status']);
            test_assert_same(null, $app->database->pdo()->websiteRecord['published_at']);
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
    $tests['Provisioning leaves a new site empty for explicit enrollment, builder=' . $builderEnabled] = static function () use ($builderEnabled): void {
        provisioning_fixture(static function ($service, $public): void {
            $service->provisionWebsiteService(1);
            test_assert_same(['.', '..'], scandir($public));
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
$tests['Provisioning creates the exact missing website directories and reuses them on retry'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root): void {
        $site = dirname($public);
        rmdir($public);
        rmdir($site);
        mkdir($root . '/service-2', 0700);
        $service->provisionWebsiteService(1);
        $identity = [];
        foreach ([$site, $public, $site . '/data', $site . '/backups'] as $path) {
            test_assert_same($path, realpath($path));
            test_assert_true(is_dir($path));
            $identity[$path] = fileinode($path);
        }
        $service->provisionWebsiteService(1);
        foreach ($identity as $path => $inode) {
            test_assert_same($inode, fileinode($path));
        }
        test_assert_same(['.', '..'], scandir($root . '/service-2'));
    });
};
$tests['Provisioning does not write to an existing read-only public directory'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root, $app): void {
        // Run the suite as a non-root user so filesystem permissions are enforced.
        chmod($public, 0500);
        try {
            $service->provisionWebsiteService(1);
            test_assert_true(!file_exists($public . '/index.html'));
            test_assert_true(in_array('markActive', array_column($app->lifecycle->calls, 'method'), true));
        } finally {
            chmod($public, 0700);
        }
    });
};
$tests['Provisioning retries preserve legacy metadata and explicit enrollment without republishing'] = static function (): void {
    provisioning_fixture(static function ($service, $public, $root, $app): void {
        $pdo = $app->database->pdo();
        $pdo->websiteId = 10;
        $pdo->websiteRecord = ['id' => 10, 'service_id' => 1, 'site_path' => $public, 'builder_enrolled' => 1, 'publish_status' => 'published', 'published_at' => '2020-01-01', 'name' => 'Legacy'];
        $before = $pdo->websiteRecord;
        file_put_contents($public . '/index.html', 'Legacy output');
        for ($i = 0; $i < 20; $i++) { $service->provisionWebsiteService(1); }
        test_assert_same($before, $pdo->websiteRecord);
        test_assert_same('Legacy output', file_get_contents($public . '/index.html'));
        test_assert_true(!str_contains(implode("\n", $pdo->executed), 'INSERT INTO website'));
        test_assert_true(!str_contains(implode("\n", $pdo->executed), 'UPDATE website'));
        test_assert_same([], glob($root . '/service-1/data/.provision-*'));
    }, 1);
};
return $tests;
