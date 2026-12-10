<?php
declare(strict_types=1);

use App\Hosting\ApacheSiteConfig;
use App\Hosting\RuntimeTarget;

function with_apache_target(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-apache-' . bin2hex(random_bytes(8)); mkdir($root, 0700);
    try {
        $target = RuntimeTarget::fromService(['id' => 1, 'customer_id' => 2, 'service_type' => 'website_hosting'], $root);
        $test($target, $root);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}
function apache_domains(): array
{
    return [['service_id' => 1, 'customer_id' => 2, 'domain_name' => 'site.customer.invalid', 'status' => 'dns_ready', 'is_primary' => 1],
        ['service_id' => 1, 'customer_id' => 2, 'domain_name' => 'www.site.customer.invalid', 'status' => 'dns_ready', 'is_primary' => 0]];
}

return [
    'Native Apache output binds canonical public root exact hosts and a fixed chroot PHP socket mapping' => static function(): void {
        with_apache_target(static function($target, $root): void {
            $renderer = new ApacheSiteConfig();
            $config = $renderer->render($target, apache_domains(), 'panel.control.invalid', 'active');
            test_assert_true(str_contains($config, 'DocumentRoot "' . $root . '/service-1/public"'));
            test_assert_true(str_contains($config, 'ServerName site.customer.invalid'));
            test_assert_true(str_contains($config, 'ServerAlias www.site.customer.invalid'));
            test_assert_true(str_contains($config, 'unix:/run/sitecritter-fpm/scsite_1.sock|fcgi://localhost/public/$1'));
            test_assert_true(str_contains($config, "tolower(req('Host')) in {"));
            test_assert_true(str_contains($config, 'AllowOverride None'));
            test_assert_true(str_contains($config, 'AllowOverrideList None'));
            test_assert_true(str_contains($config, 'Options None'));
            test_assert_true(str_contains($config, 'ProxyPassInherit Off'));
            test_assert_true(str_contains($config, 'ProxyFCGIBackendType FPM'));
            test_assert_true(str_contains($config, '<IfModule !proxy_fcgi_module>'));
            test_assert_true(str_contains($config, '<IfModule php_module>'));
            test_assert_same(false, str_contains($config, 'AllowOverride All'));
            test_assert_same(false, str_contains($config, 'enablereuse=on'));
            test_assert_same($config, $renderer->render($target, array_reverse(apache_domains()), 'panel.control.invalid', 'active'));
        });
    },
    'Suspension removes PHP forwarding and reactivation reproduces the exact active configuration' => static function(): void {
        with_apache_target(static function($target): void {
            $renderer = new ApacheSiteConfig();
            $active = $renderer->render($target, apache_domains(), 'panel.control.invalid', 'active');
            $hold = $renderer->render($target, apache_domains(), 'panel.control.invalid', 'suspended');
            test_assert_same(false, str_contains($hold, 'ProxyPassMatch'));
            test_assert_same(false, str_contains($hold, '.sock'));
            test_assert_true(str_contains($hold, 'ErrorDocument 403 "Service temporarily unavailable."'));
            test_assert_true(str_contains($hold, '<Location "/">'));
            test_assert_same($active, $renderer->render($target, apache_domains(), 'panel.control.invalid', 'active'));
            $pending = apache_domains(); $pending[0]['status'] = 'pending_dns';
            test_assert_same(false, str_contains($renderer->render($target, $pending, 'panel.control.invalid', 'suspended'), 'ProxyPassMatch'));
            test_assert_throws(static fn() => $renderer->render($target, apache_domains(), 'panel.control.invalid', 'unknown'), RuntimeException::class);
        });
    },
    'Standalone preview cannot open static or PHP serving for an active binding' => static function(): void {
        with_apache_target(static function($target): void {
            $renderer = new ApacheSiteConfig();
            $active = $renderer->render($target, apache_domains(), 'panel.control.invalid', 'active');
            $preview = $renderer->renderPreview($target, apache_domains(), 'panel.control.invalid', 'active');
            test_assert_true(str_contains($preview, 'ServerName site.customer.invalid'));
            test_assert_true(str_contains($preview, 'Require all denied'));
            foreach (['Require expr', 'ProxyPassMatch', '.sock'] as $forbidden) {
                test_assert_true(!str_contains($preview, $forbidden));
            }
            $pending = apache_domains(); $pending[0]['status'] = 'pending_dns';
            test_assert_throws(static fn () => $renderer->renderPreview($target, $pending, 'panel.control.invalid', 'active'),
                RuntimeException::class, 'readiness');
            test_assert_same($active, $renderer->render($target, apache_domains(), 'panel.control.invalid', 'active'));
        });
    },
    'Foreign stale duplicate or ambiguous domain records never produce a site mapping' => static function(): void {
        with_apache_target(static function($target): void {
            foreach ([['customer_id' => 3], ['customer_id' => ['2']], ['service_id' => 2], ['status' => 'pending_dns'], ['is_primary' => 2],
                ['domain_name' => "evil.invalid\nInclude /evil"], ['domain_name' => '*.customer.invalid'], ['domain_name' => 'https://site.customer.invalid'],
                ['domain_name' => 'site.customer.invalid:80'], ['domain_name' => 'site.customer.invalid.'], ['domain_name' => "evil\0.invalid"],
                ['domain_name' => '-evil.invalid'], ['domain_name' => '127.0.0.1']] as $change) {
                $domains = apache_domains(); $domains[0] = array_replace($domains[0], $change);
                test_assert_throws(static fn() => (new ApacheSiteConfig())->render($target, $domains, 'panel.control.invalid', 'active'), RuntimeException::class);
            }
            foreach ([[], [apache_domains()[1]], array_merge(apache_domains(), [apache_domains()[0]]), [42]] as $domains) {
                test_assert_throws(static fn() => (new ApacheSiteConfig())->render($target, $domains, 'panel.control.invalid', 'active'), RuntimeException::class);
            }
        });
    },
    'Control plane and cross-service cookie origins are rejected even for different exact hostnames' => static function(): void {
        with_apache_target(static function($target): void {
            foreach (['panel.control.invalid', 'control.invalid', 'sibling.control.invalid'] as $name) {
                $domains = [array_replace(apache_domains()[0], ['domain_name' => $name])];
                test_assert_throws(static fn() => (new ApacheSiteConfig())->render($target, $domains, 'panel.control.invalid', 'active'), RuntimeException::class);
            }
            $foreign = array_replace(apache_domains()[0], ['service_id' => 9, 'customer_id' => 8, 'domain_name' => 'foreign.customer.invalid']);
            test_assert_throws(static fn() => (new ApacheSiteConfig())->render($target, array_merge(apache_domains(), [$foreign]), 'panel.control.invalid', 'active'), RuntimeException::class);
            $foreign['domain_name'] = 'foreign.separate.invalid';
            $config = (new ApacheSiteConfig())->render($target, array_merge(apache_domains(), [$foreign]), 'panel.control.invalid', 'active');
            test_assert_same(false, str_contains($config, 'foreign.separate.invalid'));
        });
    },
    'PHP URL captures cannot inject backend authorities escape public paths or forward alternate script types' => static function(): void {
        foreach (['/index.php', '/app/index.php', '/a-b/file.name.php'] as $path) {
            test_assert_same(1, preg_match('~' . ApacheSiteConfig::PHP_PATH . '~', $path, $parts));
            test_assert_same('/public' . $path, '/public/' . $parts[1]);
        }
        foreach (['//evil/index.php', '/../index.php', '/a/../b.php', '/%2e%2e/index.php', '/.hidden.php', '/.secret/index.php',
            '/index.php/path', '/index.PHP', '/a.phtml', '/a.phar', '/a.php.txt', "/index.php\n", '/dir.with.dot/index.php', '/http://evil/x.php'] as $path) {
            test_assert_same(0, preg_match('~' . ApacheSiteConfig::PHP_PATH . '~', $path));
        }
    },
    'Changed service paths fail before Apache output and rendering leaves runtime availability disabled' => static function(): void {
        with_apache_target(static function($target, $root): void {
            mkdir($root . '/foreign'); symlink($root . '/foreign', $root . '/service-1');
            test_assert_throws(static fn() => (new ApacheSiteConfig())->render($target, apache_domains(), 'panel.control.invalid', 'active'), RuntimeException::class);
            test_assert_same(false, (new App\Hosting\UnavailableHostingRuntime())->capabilities()->supports('reactivate'));
        });
    },
];
