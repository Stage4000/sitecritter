<?php
declare(strict_types=1);

use App\Hosting\PhpFpmPoolConfig;
use App\Hosting\RuntimeTarget;

function with_pool_root(callable $test, string $suffix = ''): void
{
    $root = sys_get_temp_dir() . '/sitecritter-pool-' . bin2hex(random_bytes(8)) . $suffix;
    mkdir($root, 0700);
    try { $test($root); }
    finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}
function pool_target(string $root, int $service = 1, int $customer = 2): RuntimeTarget
{
    return RuntimeTarget::fromService(['id' => $service, 'customer_id' => $customer, 'service_type' => 'website_hosting'], $root);
}

return [
    'Native PHP pool INI binds distinct tenant identities sockets jails and private paths without effects' => static function(): void {
        with_pool_root(static function(string $root): void {
            $renderer = new PhpFpmPoolConfig(); $configs = [];
            foreach ([1, 2] as $id) {
                $target = pool_target($root, $id, $id + 10);
                $config = $renderer->render($target);
                test_assert_same($config, $renderer->render($target));
                $parsed = parse_ini_string($config, true, INI_SCANNER_RAW);
                test_assert_true(is_array($parsed)); test_assert_count(1, $parsed);
                $pool = $parsed['sitecritter_' . $id]; $configs[] = $pool;
                test_assert_same('scsite_' . $id, $pool['user']);
                test_assert_same($pool['user'], $pool['group']);
                test_assert_same('/run/sitecritter-fpm/scsite_' . $id . '.sock', $pool['listen']);
                test_assert_same('www-data', $pool['listen.owner']); test_assert_same('0600', $pool['listen.mode']);
                test_assert_same($root . '/service-' . $id, $pool['chroot']);
                test_assert_same('/public', $pool['chdir']); test_assert_same('yes', $pool['clear_env']);
                test_assert_same('.php', $pool['security.limit_extensions']);
                test_assert_same('/data/sessions', $pool['php_admin_value']['session.save_path']);
                test_assert_same('files', $pool['php_admin_value']['session.save_handler']);
                test_assert_same('/data/tmp', $pool['php_admin_value']['upload_tmp_dir']);
                test_assert_same('/data/tmp', $pool['php_admin_value']['sys_temp_dir']);
                test_assert_same('off', $pool['php_admin_flag']['opcache.enable']);
                test_assert_true(str_contains($config, $target->fingerprint()));
            }
            foreach (['user', 'group', 'listen', 'chroot'] as $key) { test_assert_true($configs[0][$key] !== $configs[1][$key]); }
            test_assert_same([], array_values(array_diff(scandir($root), ['.', '..'])));
        });
    },
    'Configuration rejects injection characters and path replacement after target construction' => static function(): void {
        foreach ([";include=evil", '$EVIL', '[evil]', ' bad', '"bad'] as $suffix) {
            with_pool_root(static function(string $root): void {
                test_assert_throws(static fn() => (new PhpFpmPoolConfig())->render(pool_target($root)), RuntimeException::class);
            }, $suffix);
        }
        with_pool_root(static function(string $root): void {
            $target = pool_target($root);
            mkdir($root . '/foreign'); symlink($root . '/foreign', $root . '/service-1');
            test_assert_throws(static fn() => (new PhpFpmPoolConfig())->render($target), RuntimeException::class);
        });
    },
    'Mismatched tenant website paths and nonhosting targets cannot become native pool configuration' => static function(): void {
        with_pool_root(static function(string $root): void {
            foreach ([['service_id' => 2, 'site_path' => $root . '/service-1/public'],
                ['service_id' => 1, 'site_path' => $root . '/service-2/public'],
                ['service_id' => 1, 'site_path' => $root . '/service-1/../service-2/public']] as $website) {
                test_assert_throws(static fn() => RuntimeTarget::fromService(['id' => 1, 'customer_id' => 2, 'service_type' => 'website_hosting'], $root, $website), RuntimeException::class);
            }
            test_assert_throws(static fn() => RuntimeTarget::fromService(['id' => 1, 'customer_id' => 2, 'service_type' => 'email_service'], $root), RuntimeException::class);
        });
    },
    'Native source configuration does not grant runtime capabilities or create shared environment directives' => static function(): void {
        with_pool_root(static function(string $root): void {
            $config = (new PhpFpmPoolConfig())->render(pool_target($root));
            test_assert_same(false, str_contains($config, 'env['));
            test_assert_same(false, str_contains($config, 'include='));
            test_assert_same(false, str_contains($config, 'password'));
            test_assert_same(false, (new App\Hosting\UnavailableHostingRuntime())->capabilities()->supports('provision'));
        });
    },
];
