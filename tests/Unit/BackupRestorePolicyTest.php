<?php

declare(strict_types=1);

use App\Application;
use App\Services\BackupRestorePolicy;
use App\Services\BackupService;

require_once dirname(__DIR__) . '/Support/BackupRestoreFakes.php';

function restore_fixture(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-restore-' . bin2hex(random_bytes(8));
    mkdir($root . '/service-1/public', 0700, true);
    $root = str_replace('\\', '/', (string) realpath($root));
    $snapshot = ['version' => 1, 'service' => ['id' => 1], 'website' => [
        'site_path' => $root . '/service-1/public', 'pages' => [['slug' => '/about/team']],
    ]];
    try {
        $test($root, $snapshot);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

/** Exercise the real restore entry before DB access, not just the policy. */
function reject_restore(string $root, array $snapshot, string $message): void
{
    $app = new Application(['paths' => ['sites' => $root]]);
    $restore = new ReflectionMethod(BackupService::class, 'websiteFromRestoreSnapshot');
    test_assert_throws(static fn () => $restore->invoke(new BackupService($app), 1, $snapshot), RuntimeException::class, $message);
}

$tests = [
    'Valid restore commits website metadata using the checked path' => static function (): void {
        restore_fixture(static function ($root, $snapshot): void {
            $snapshot['website']['pages'] = [];
            $snapshot['website']['published_at'] = null;
            $app = new Tests\Support\RestoreBindingApplication(['paths' => ['sites' => $root]]);
            $service = new BackupService($app);
            $website = (new ReflectionMethod(BackupService::class, 'websiteFromRestoreSnapshot'))->invoke($service, 1, $snapshot);
            (new ReflectionMethod(BackupService::class, 'restoreWebsiteSnapshot'))->invoke($service, 1, $website);
            test_assert_true($app->database->connection->committed);
            test_assert_same($root . '/service-1/public', $app->database->connection->mutations[0]['params']['site_path']);
        });
    },
    'Restore worker rejects mismatched database ownership before reading a snapshot or changing state' => static function (): void {
        $app = new Tests\Support\RestoreBindingApplication();
        test_assert_throws(static fn () => (new BackupService($app))->handleRestore([
            'payload' => ['backup_restore_id' => 10, 'backup_id' => 20],
        ]), RuntimeException::class, 'different services');
        test_assert_same([], $app->database->connection->mutations);
    },
    'Restore accepts current service paths and safe nested pages without creating files' => static function (): void {
        restore_fixture(static function ($root, $snapshot): void {
            foreach ([1, '1'] as $id) {
                $snapshot['service']['id'] = $id;
                test_assert_same($root . '/service-1/public', (new BackupRestorePolicy())->sitePath(1, $snapshot, $root));
            }
            test_assert_true(!file_exists($root . '/service-1/public/about'));
        });
    },
    'Restore rejects ambiguous address aliases and duplicate homepages before creating output' => static function (): void {
        restore_fixture(static function ($root, $snapshot): void {
            $home=$snapshot['website']['site_path'].'/index.html';
            file_put_contents($home, 'Keep current homepage');
            foreach ([
                [[['slug'=>'/team'],['slug'=>'/team']], 'same website address'],
                [[['slug'=>'/team'],['slug'=>'/team/']], 'same website address'],
                [[['slug'=>'/About/Team/'],['slug'=>'/about/team']], 'same website address'],
                [[['slug'=>'/'],['slug'=>'/']], 'same website address'],
                [[['slug'=>'/','is_homepage'=>true],['slug'=>'/team','is_homepage'=>'1']], 'more than one homepage'],
            ] as [$pages,$expected]) {
                $snapshot['website']['pages']=$pages;
                reject_restore($root,$snapshot,$expected);
                test_assert_same('Keep current homepage',file_get_contents($home));
                test_assert_true(!file_exists($snapshot['website']['site_path'].'/team'));
            }
            $snapshot['website']['pages'] = [['slug'=>'/','is_homepage'=>1],['slug'=>'/about/'],['slug'=>'/about/team'],['slug'=>'/team','is_homepage'=>'0']];
            test_assert_same($snapshot['website']['site_path'],(new BackupRestorePolicy())->sitePath(1,$snapshot,$root));
            test_assert_same('Keep current homepage',file_get_contents($home));
        });
    },
    'Restore rejects another service snapshot before database or file mutations' => static function (): void {
        restore_fixture(static function ($root, $snapshot): void {
            $snapshot['service']['id'] = 2;
            reject_restore($root, $snapshot, 'does not belong');
        });
    },
    'Restore rejects a missing snapshot service identity' => static function (): void {
        restore_fixture(static function ($root, $snapshot): void {
            unset($snapshot['service']);
            reject_restore($root, $snapshot, 'does not belong');
        });
    },
    'Restore preserves an existing regular homepage during validation' => static function (): void {
        restore_fixture(static function ($root, $snapshot): void {
            file_put_contents($snapshot['website']['site_path'] . '/index.html', 'Customer PHP hosting');
            (new BackupRestorePolicy())->sitePath(1, $snapshot, $root);
            test_assert_same('Customer PHP hosting', file_get_contents($snapshot['website']['site_path'] . '/index.html'));
        });
    },
];
foreach (['/service-2/public', '/service-1/public/../../service-2/public', '/outside'] as $suffix) {
    $tests['Restore rejects foreign or traversing site path ' . $suffix] = static function () use ($suffix): void {
        restore_fixture(static function ($root, $snapshot) use ($suffix): void {
            $snapshot['website']['site_path'] = $root . $suffix;
            reject_restore($root, $snapshot, 'does not match');
            test_assert_true(!file_exists($root . '/service-2'));
        });
    };
}
foreach (['/../../service-2/public', '/about/../private', '/about\\..\\private', '//server/share', '/a:b', '/%2e%2e', '', null] as $slug) {
    $tests['Restore rejects unsafe page slug ' . var_export($slug, true)] = static function () use ($slug): void {
        restore_fixture(static function ($root, $snapshot) use ($slug): void {
            $snapshot['website']['pages'][0]['slug'] = $slug;
            reject_restore($root, $snapshot, 'safe website path');
        });
    };
}
foreach (['service-1', 'service-1/public', 'service-1/public/about'] as $relative) {
    $tests['Restore rejects a file replacing destination directory ' . $relative] = static function () use ($relative): void {
        restore_fixture(static function ($root, $snapshot) use ($relative): void {
            if ($relative === 'service-1') { rmdir($root . '/service-1/public'); rmdir($root . '/service-1'); }
            elseif ($relative === 'service-1/public') { rmdir($root . '/service-1/public'); }
            file_put_contents($root . '/' . $relative, 'keep');
            reject_restore($root, $snapshot, 'real directories');
            test_assert_same('keep', file_get_contents($root . '/' . $relative));
        });
    };
}
// Linux appliance/CI tests; Windows requires a symlink privilege not requested here.
if (PHP_OS_FAMILY !== 'Windows') {
    foreach (['service-1', 'service-1/public', 'service-1/public/about', 'service-1/public/index.html', 'service-1/public/about/team/index.html'] as $relative) {
        $tests['Restore rejects linked destination ' . $relative] = static function () use ($relative): void {
            restore_fixture(static function ($root, $snapshot) use ($relative): void {
                mkdir($root . '/service-2/public', 0700, true);
                file_put_contents($root . '/service-2/public/index.html', 'Other tenant');
                if ($relative === 'service-1') { rmdir($root . '/service-1/public'); rmdir($root . '/service-1'); }
                elseif ($relative === 'service-1/public') { rmdir($root . '/service-1/public'); }
                if (!is_dir(dirname($root . '/' . $relative))) { mkdir(dirname($root . '/' . $relative), 0700, true); }
                symlink($root . '/service-2/public', $root . '/' . $relative);
                reject_restore($root, $snapshot, str_ends_with($relative, 'index.html') ? 'regular file' : 'real directories');
                test_assert_same('Other tenant', file_get_contents($root . '/service-2/public/index.html'));
            });
        };
    }
}
return $tests;
