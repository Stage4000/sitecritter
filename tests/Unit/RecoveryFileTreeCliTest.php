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
    'Recovery CLI rejects malformed tree operation without exposing caller data' => static function (): void {
        [$code, $output] = file_tree_cli(['restore-tree', 'synthetic-private-path', 'bad-digest']);
        test_assert_same(1, $code);
        test_assert_same(false, str_contains($output, 'synthetic-private-path'));
        test_assert_same(false, str_contains($output, 'bad-digest'));
    },
];
