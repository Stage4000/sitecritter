<?php

declare(strict_types=1);

namespace App\Services;

use PDOException;
use Throwable;

/**
 * Best-effort capture of uncaught platform requests, never raw exception logging.
 * The operator must pre-create a local private directory and file.
 */
final class PlatformFailureJournal
{
    private const JOURNAL_BYTES = 65536;
    private const REGULAR_FILE = 0100000;

    private readonly string $root;

    public function __construct(mixed $root)
    {
        $this->root = is_string($root) ? $root : '';
    }

    public function record(Throwable $failure): ?string
    {
        $handle = null;
        try {
            $directory = $this->privateDirectory();
            if ($directory === null) {
                return null;
            }
            $file = $directory . '/requests.jsonl';
            clearstatcache(true, $file);
            $before = @lstat($file);
            if ($before === false || ($before['mode'] & 0170000) !== self::REGULAR_FILE
                || ($before['mode'] & 0077) !== 0 || $before['nlink'] !== 1) {
                return null;
            }
            // r+b cannot create a file, and the handle is verified before use.
            $handle = @fopen($file, 'r+b');
            if ($handle === false || !@flock($handle, LOCK_EX | LOCK_NB)) {
                return null;
            }
            $open = @fstat($handle);
            if ($open === false || ($open['mode'] & 0170000) !== self::REGULAR_FILE
                || ($open['mode'] & 0077) !== 0 || $open['nlink'] !== 1
                || $open['dev'] !== $before['dev'] || $open['ino'] !== $before['ino']) {
                return null;
            }
            $ref = bin2hex(random_bytes(12));
            $category = match (true) {
                $failure instanceof PDOException => 'database',
                $failure instanceof \TypeError => 'type',
                default => 'application',
            };
            $line = json_encode([
                'version' => 1,
                'reference' => $ref,
                'time' => gmdate('Y-m-d\TH:i:s\Z'),
                'source' => 'platform_request',
                'category' => $category,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
            $size = $open['size'];
            if ($size < 0 || $size > self::JOURNAL_BYTES - strlen($line)) {
                return null;
            }
            // Do not append to a record interrupted before its line terminator.
            if ($size > 0 && (@fseek($handle, $size - 1) !== 0 || @fread($handle, 1) !== "\n")) {
                return null;
            }
            if (@fseek($handle, $size) !== 0) {
                return null;
            }
            if (@fwrite($handle, $line) !== strlen($line) || !@fflush($handle)) {
                @ftruncate($handle, $size);
                return null;
            }
            return $ref;
        } catch (Throwable) {
            return null;
        } finally {
            if (is_resource($handle)) {
                @fclose($handle);
            }
        }
    }

    private function privateDirectory(): ?string
    {
        if ($this->root === '') {
            return null;
        }
        $storage = $this->root . '/storage';
        $public = realpath($this->root . '/public');
        $candidate = $storage . '/platform-diagnostics';
        $directory = realpath($candidate);
        $parent = realpath($storage);
        if ($public === false || $directory === false || $parent === false
            || $directory !== $parent . '/platform-diagnostics'
            || $directory === $public || str_starts_with($directory, $public . DIRECTORY_SEPARATOR)
            || $public === $parent || str_starts_with($public, $directory . DIRECTORY_SEPARATOR)
            || is_link($candidate) || !is_dir($directory)) {
            return null;
        }
        $permissions = @fileperms($directory);
        return $permissions !== false && ($permissions & 0077) === 0 ? $directory : null;
    }
}
