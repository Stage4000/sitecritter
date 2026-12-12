<?php

declare(strict_types=1);

namespace App\Services {
    /** @param resource $handle */
    function fflush($handle): bool
    {
        $ok = \fflush($handle);
        if ($ok && ($GLOBALS['journalRotateAfterFlush'] ?? false)) {
            $GLOBALS['journalRotateAfterFlush'] = false;
            \rotatePlatformJournalFixture();
        }
        return $ok;
    }

    /** @param resource $handle */
    function stream_get_contents($handle, int $max): string|false
    {
        $bytes = \stream_get_contents($handle, $max);
        if (is_string($bytes) && ($GLOBALS['journalRotateAfterRead'] ?? false)) {
            $GLOBALS['journalRotateAfterRead'] = false;
            \rotatePlatformJournalFixture();
        }
        return $bytes;
    }
}

namespace {
    use App\Services\PlatformFailureJournal;

    require dirname(__DIR__) . '/bootstrap.php';

    function rotatePlatformJournalFixture(): void
    {
        $active = $GLOBALS['journalRotationFixtureFile'];
        rename($active, $active . '.saved');
        touch($active);
        chmod($active, 0600);
    }

    $root = sys_get_temp_dir() . '/sc-journal-rotate-' . bin2hex(random_bytes(8));
    mkdir($root . '/public', 0700, true);
    mkdir($root . '/storage/platform-diagnostics', 0700, true);
    $file = $root . '/storage/platform-diagnostics/requests.jsonl';
    $GLOBALS['journalRotationFixtureFile'] = $file;
    touch($file);
    chmod($file, 0600);

    try {
        $journal = new PlatformFailureJournal($root);
        $scenario = $argv[1] ?? '';
        if ($scenario === 'write') {
            $GLOBALS['journalRotateAfterFlush'] = true;
            test_assert_same(null, $journal->record(new RuntimeException('Synthetic test failure')),
                'Do not return an active reference for a record saved only to the retired journal.');
            test_assert_same('', file_get_contents($file));
            test_assert_true(str_ends_with((string) file_get_contents($file . '.saved'), "\n"));
            $current = $journal->record(new TypeError('Synthetic current failure'));
            test_assert_true(is_string($current));
            test_assert_same('found', $journal->lookup($current)['status']);
        } elseif ($scenario === 'read') {
            $old = $journal->record(new RuntimeException('Synthetic saved failure'));
            test_assert_true(is_string($old));
            $GLOBALS['journalRotateAfterRead'] = true;
            test_assert_same(['status'=>'unavailable','record'=>null], $journal->lookup($old));
            test_assert_same(['status'=>'missing','record'=>null], $journal->lookup($old));
        } else {
            throw new LogicException('Unknown fixture scenario.');
        }
    } finally {
        foreach ([$file . '.saved', $file] as $path) {
            if (is_file($path)) { unlink($path); }
        }
        foreach (['/storage/platform-diagnostics','/storage','/public',''] as $path) {
            rmdir($root . $path);
        }
    }
}
