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
    'Recovery CLI rejects malformed tree operation without exposing caller data' => static function (): void {
        [$code, $output] = file_tree_cli(['restore-tree', 'synthetic-private-path', 'bad-digest']);
        test_assert_same(1, $code);
        test_assert_same(false, str_contains($output, 'synthetic-private-path'));
        test_assert_same(false, str_contains($output, 'bad-digest'));
    },
];
