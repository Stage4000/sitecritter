<?php

declare(strict_types=1);

use App\Services\PlatformFailureJournal;

/** @return array{string,string,PlatformFailureJournal} */
function platform_journal_fixture(): array
{
    $root = sys_get_temp_dir() . '/sc-journal-fixture-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    mkdir($root . '/public', 0700);
    mkdir($root . '/storage');
    mkdir($root . '/storage/platform-diagnostics', 0700);
    $file = $root . '/storage/platform-diagnostics/requests.jsonl';
    touch($file);
    chmod($file, 0600);
    return [$root, $file, new PlatformFailureJournal($root)];
}

function platform_journal_cleanup(string $root, string $file): void
{
    if (is_file($file) || is_link($file)) {
        unlink($file);
    }
    foreach (['/storage/link-target', '/public/link-target'] as $relative) {
        if (is_file($root . $relative)) {
            unlink($root . $relative);
        }
    }
    foreach (['/storage/platform-diagnostics', '/public/platform-diagnostics', '/storage', '/public'] as $relative) {
        $path = $root . $relative;
        if (is_link($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            rmdir($path);
        }
    }
    rmdir($root);
}

return [
    'Platform failures store only fixed safe fields and an opaque reference' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        try {
            $one = $journal->record(new PDOException('fixture password=secret token=x raw URL and query'));
            $two = $journal->record(new TypeError('second fixture secret'));
            test_assert_true(is_string($one) && preg_match('/\A[a-f0-9]{24}\z/D', $one) === 1);
            test_assert_true(is_string($two) && $one !== $two);
            $lines = file($file, FILE_IGNORE_NEW_LINES);
            test_assert_count(2, $lines);
            $first = json_decode($lines[0], true, 8, JSON_THROW_ON_ERROR);
            test_assert_same(['version','reference','time','source','category'], array_keys($first));
            test_assert_same($one, $first['reference']);
            test_assert_same('database', $first['category']);
            test_assert_same('platform_request', $first['source']);
            test_assert_true(preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/D', $first['time']) === 1);
            test_assert_same('type', json_decode($lines[1], true, 8, JSON_THROW_ON_ERROR)['category']);
            test_assert_true(!str_contains(implode('', $lines), 'secret'));
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
    'Platform journal refuses broad permissions, hardlinks and symlink destinations' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        $failure = new RuntimeException('not stored');
        try {
            chmod($file, 0644);
            test_assert_same(null, $journal->record($failure));
            chmod($file, 0600);
            chmod(dirname($file), 0755);
            clearstatcache();
            test_assert_same(null, $journal->record($failure));
            chmod(dirname($file), 0700);
            clearstatcache();
            $target = $root . '/storage/link-target';
            test_assert_true(link($file, $target));
            test_assert_same(null, $journal->record($failure));
            unlink($file);
            test_assert_true(symlink($target, $file));
            test_assert_same(null, $journal->record($failure));
            test_assert_same('', file_get_contents($target));
            unlink($file);
            test_assert_same(null, $journal->record($failure));
            test_assert_true(!file_exists($file));
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
    'Platform journal does not write into a public document root' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        try {
            unlink($file);
            rmdir(dirname($file));
            rmdir($root . '/storage');
            symlink($root . '/public', $root . '/storage');
            mkdir($root . '/public/platform-diagnostics', 0700);
            touch($file);
            chmod($file, 0600);
            test_assert_same(null, $journal->record(new RuntimeException('not stored')));
            test_assert_same('', file_get_contents($file));
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
    'A contended or full platform journal does not block, rotate or disturb the existing file' => static function (): void {
        [$root, $file, $journal] = platform_journal_fixture();
        try {
            $lock = fopen($file, 'r+b');
            test_assert_true(is_resource($lock) && flock($lock, LOCK_EX));
            try {
                test_assert_same(null, $journal->record(new RuntimeException('not stored')));
            } finally {
                fclose($lock);
            }
            foreach ([str_repeat('a', 65534) . "\n", 'interrupted line'] as $prior) {
                file_put_contents($file, $prior);
                test_assert_same(null, $journal->record(new RuntimeException('not stored')));
                test_assert_same($prior, file_get_contents($file));
            }
        } finally {
            platform_journal_cleanup($root, $file);
        }
    },
];
