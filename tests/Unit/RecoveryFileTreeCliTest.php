<?php
declare(strict_types=1);

/** @param list<string> $arguments @return array{int,string} */
function file_tree_cli(array $arguments): array
{
    $process = proc_open(array_merge([PHP_BINARY, dirname(__DIR__, 2) . '/bin/install-recovery.php'], $arguments),
        [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    test_assert_true(is_resource($process)); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process), $output . $error];
}

return [
    'Recovery CLI captures and restores private file bytes without printing source data' => static function (): void {
        $root = str_replace('\\', '/', sys_get_temp_dir()) . '/sitecritter tree cli ' . bin2hex(random_bytes(6));
        mkdir($root . '/source/nested', 0700, true);
        file_put_contents($root . '/source/nested/index.php', 'synthetic-private-file-bytes');
        try {
            [$code, $output] = file_tree_cli(['capture-tree', $root . '/source', $root . '/archive']);
            test_assert_same(0, $code, $output);
            $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            test_assert_true(is_string($report['manifest_sha256'] ?? null));
            test_assert_same(false, str_contains($output, 'synthetic-private-file-bytes'));
            test_assert_same(false, str_contains($output, $root));
            [$code, $output] = file_tree_cli(['restore-tree', $root . '/archive', $report['manifest_sha256'], $root . '/restored']);
            test_assert_same(0, $code, $output);
            $restored = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            test_assert_same('restored_private_tree', $restored['status']);
            test_assert_same(false, $restored['updates_enabled']);
            test_assert_same('synthetic-private-file-bytes', file_get_contents($root . '/restored/nested/index.php'));
            [$code, $output] = file_tree_cli(['restore-tree', $root . '/archive', $report['manifest_sha256'], $root . '/restored']);
            test_assert_same(1, $code);
            test_assert_same(false, str_contains($output, $root));
            test_assert_same('synthetic-private-file-bytes', file_get_contents($root . '/restored/nested/index.php'));
        } finally {
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($entries as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
            rmdir($root);
        }
    },
    'Recovery CLI verifies a relocated archive in place without claiming or writing a restore' => static function (): void {
        $root = str_replace('\\', '/', sys_get_temp_dir()) . '/sitecritter receipt ' . bin2hex(random_bytes(6));
        mkdir($root . '/source/nested', 0700, true);
        file_put_contents($root . '/source/nested/private-name.txt', 'original-private-fixture');
        try {
            [$code, $output] = file_tree_cli(['capture-tree', $root . '/source', $root . '/first-copy']);
            test_assert_same(0, $code, $output);
            $capture = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            rename($root . '/first-copy', $root . '/offline-copy');
            $archive = $root . '/offline-copy';
            $digest = $capture['manifest_sha256'];
            $before = scandir($root);
            [$code, $output] = file_tree_cli(['verify-tree', $archive, $digest]);
            test_assert_same(0, $code, $output);
            test_assert_same([
                'status' => 'archive_integrity_verified',
                'manifest_sha256' => $digest,
                'entry_count' => 2,
                'restoration' => 'not_performed',
                'updates_enabled' => false,
            ], json_decode($output, true, 512, JSON_THROW_ON_ERROR));
            test_assert_same($before, scandir($root));
            test_assert_same($digest, hash_file('sha256', $archive . '/manifest.json'));
            $blob = $archive . '/blobs/00000000.bin';
            test_assert_same('original-private-fixture', file_get_contents($blob));

            foreach (['not-a-receipt', str_repeat($digest[0] === '0' ? '1' : '0', 64)] as $badDigest) {
                [$code, $output] = file_tree_cli(['verify-tree', $archive, $badDigest]);
                test_assert_same(1, $code);
                test_assert_same(false, str_contains($output, $badDigest));
            }
            touch($archive . '/blobs/extra-private-file');
            [$code, $output] = file_tree_cli(['verify-tree', $archive, $digest]);
            test_assert_same(1, $code);
            test_assert_same(false, str_contains($output, 'extra-private-file'));
            unlink($archive . '/blobs/extra-private-file');

            file_put_contents($blob, 'changed!-private-fixture');
            [$code, $output] = file_tree_cli(['verify-tree', $archive, $digest]);
            test_assert_same(1, $code);
            foreach ([$root, $digest, 'private-name.txt', 'changed!-private-fixture'] as $secret) {
                test_assert_same(false, str_contains($output, $secret));
            }
            test_assert_same($before, scandir($root));
        } finally {
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($entries as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
            rmdir($root);
        }
    },
    'Tree planning and insufficient space never expose names, issue receipts or create a destination' => static function (): void {
        $root = str_replace('\\', '/', sys_get_temp_dir()) . '/sitecritter tree budget ' . bin2hex(random_bytes(6));
        mkdir($root . '/source', 0700, true);
        $source = $root . '/source';
        $archive = $root . '/archive';
        $restored = $root . '/restored';
        file_put_contents($source . '/private-name.txt', 'private contents');
        try {
            [$code, $output] = file_tree_cli(['plan-capture-tree', $source, $archive, '--keep-free-bytes=1024']);
            test_assert_same(0, $code, $output);
            $plan = json_decode($output, true, 16, JSON_THROW_ON_ERROR);
            test_assert_same('capture-tree', $plan['operation']);
            test_assert_same('byte_budget_met', $plan['status']);
            test_assert_same(1024, $plan['keep_free_bytes']);
            test_assert_same(16, $plan['file_bytes']);
            test_assert_same(0, $plan['shortfall_bytes']);
            test_assert_true(!file_exists($archive) && !isset($plan['manifest_sha256']));
            foreach ([$root, 'private-name.txt', 'private contents'] as $secret) {
                test_assert_true(!str_contains($output, $secret));
            }
            foreach (['-1', '+3', '', '2.5', '01', '1e9', ' 1', (string) PHP_INT_MAX, str_repeat('9', 40)] as $invalid) {
                [$code, $output] = file_tree_cli(['capture-tree', $source, $archive, '--keep-free-bytes=' . $invalid]);
                test_assert_same(1, $code);
                test_assert_true(!file_exists($archive) && !str_contains($output, $root));
            }
            [$code, $output] = file_tree_cli(['capture-tree', $source, $archive, '--keep-free-bytes=1024']);
            test_assert_same(0, $code, $output);
            $digest = json_decode($output, true, 16, JSON_THROW_ON_ERROR)['manifest_sha256'];
            $before = scandir($root);
            $args = [$archive, $digest, $restored, '--keep-free-bytes=' . (PHP_INT_MAX - 1073741824)];
            [$code, $output] = file_tree_cli(['plan-restore-tree', ...$args]);
            test_assert_same(2, $code, $output);
            $plan = json_decode($output, true, 16, JSON_THROW_ON_ERROR);
            test_assert_same('insufficient_space', $plan['status']);
            test_assert_same('restore-tree', $plan['operation']);
            test_assert_same($plan['required_free_bytes'] - $plan['available_bytes'], $plan['shortfall_bytes']);
            test_assert_true($plan['shortfall_bytes'] > 0 && !str_contains($output, $digest));
            [$code, $output] = file_tree_cli(['restore-tree', ...$args]);
            test_assert_same(1, $code);
            test_assert_true(str_contains($output, 'plan-restore-tree') && !str_contains($output, $root));
            test_assert_same($before, scandir($root));
            file_put_contents($archive . '/blobs/00000000.bin', 'damaged contents');
            [$code, $output] = file_tree_cli(['plan-restore-tree', $archive, $digest, $restored]);
            test_assert_same(1, $code);
            test_assert_true(!str_contains($output, $digest) && !str_contains($output, 'damaged contents'));
            test_assert_true(!file_exists($restored));
        } finally {
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($entries as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
            rmdir($root);
        }
    },
    'Recovery CLI rejects malformed tree operation without exposing caller data' => static function (): void {
        [$code, $output] = file_tree_cli(['restore-tree', 'synthetic-private-path', 'bad-digest']);
        test_assert_same(1, $code);
        test_assert_same(false, str_contains($output, 'synthetic-private-path'));
        test_assert_same(false, str_contains($output, 'bad-digest'));
    },
];
