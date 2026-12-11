<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class BackupSnapshotIntegrity
{
    /**
     * @psalm-api Called from the queued backup capture worker.
     * @return array{sha256: string, size_bytes: int}
     */
    public static function write(string $path, string $payload): array
    {
        $path = self::localWritePath($path);
        $directory = dirname($path);
        $directoryHandle = @fopen($directory, 'rb');
        if (!is_resource($directoryHandle)) {
            throw new RuntimeException('Failed to open backup snapshot directory.');
        }

        $temporary = $directory . '/.backup-' . bin2hex(random_bytes(16));
        $created = false;
        try {
            $metadata = ['sha256' => hash('sha256', $payload), 'size_bytes' => strlen($payload)];
            $fileHandle = @fopen($temporary, 'x+b');
            if (!is_resource($fileHandle)) {
                throw new RuntimeException('Failed to open staged backup snapshot.');
            }
            $created = true;
            try {
                if (!@chmod($temporary, 0600) || @fwrite($fileHandle, $payload) !== $metadata['size_bytes'] || !@fflush($fileHandle) || !@fsync($fileHandle)) {
                    throw new RuntimeException('Failed to synchronize complete backup snapshot.');
                }
            } finally {
                fclose($fileHandle);
            }

            // Verify synchronized bytes, not just the source string.
            self::read($temporary, $metadata);
            if (realpath(dirname($path)) !== $directory || !@rename($temporary, $path)) {
                throw new RuntimeException('Failed to publish backup snapshot.');
            }
            if (!@fsync($directoryHandle)) {
                // The name may be visible, but callers must not mark the backup complete.
                throw new RuntimeException('Backup snapshot publication could not be synchronized.');
            }

            return $metadata;
        } finally {
            fclose($directoryHandle);
            if ($created && is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Allow a fixed-form JSON leaf in a real local directory, not a stream path or relative traversal.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function localWritePath(string $path): string
    {
        if (!str_starts_with($path, '/') || preg_match('/[\x00-\x1F\x7F]/', $path) !== 0
            || preg_match('~(?:^|/)\.\.?(?:/|$)~D', $path) !== 0
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\.json\z/D', basename($path)) !== 1) {
            throw new RuntimeException('Failed to resolve a local backup snapshot path.');
        }
        $directory = realpath(dirname($path));
        if ($directory === false || $directory === '/' || !is_dir($directory)) {
            throw new RuntimeException('Failed to open backup snapshot directory.');
        }

        return $directory . '/' . basename($path);
    }

    /**
     * @phpstan-assert-if-true array{sha256: string, size_bytes: int<0, max>} $metadata
     * @psalm-assert-if-true array{sha256: string, size_bytes: int<0, max>} $metadata
     */
    public static function isVerifiable(mixed $metadata): bool
    {
        return is_array($metadata)
            && is_string($metadata['sha256'] ?? null)
            && preg_match('/^[a-f0-9]{64}$/D', $metadata['sha256']) === 1
            && is_int($metadata['size_bytes'] ?? null)
            && $metadata['size_bytes'] >= 0;
    }

    /**
     * Resolve the generated service-owned filename, not a destination supplied by a saved record.
     * An explicitly configured backup-root alias is allowed, but child symlinks are not.
     */
    public static function resolveSavedPath(string $root, int $serviceId, int $backupId, mixed $savedPath): ?string
    {
        if ($root === '' || $serviceId < 1 || $backupId < 1 || !is_string($savedPath)) {
            return null;
        }
        clearstatcache(true);
        $base = realpath($root);
        if ($base === false || !is_dir($base)) {
            return null;
        }
        $suffix = '/service-' . $serviceId . '/backup-' . $backupId . '.json';
        $path = rtrim($base, DIRECTORY_SEPARATOR) . $suffix;
        if ($savedPath !== $path && $savedPath !== $root . $suffix
            && $savedPath !== rtrim($root, DIRECTORY_SEPARATOR) . $suffix) {
            return null;
        }
        if (is_link(dirname($path)) || is_link($path) || !is_file($path) || realpath($path) !== $path) {
            return null;
        }

        return $path;
    }

    public static function read(string $path, mixed $metadata, ?int $maxBytes = null): string
    {
        if (!self::isVerifiable($metadata)) {
            throw new RuntimeException('Backup verification metadata is missing or invalid. Create a new backup before restoring.');
        }
        $expectedBytes = $metadata['size_bytes'];
        if ($expectedBytes >= PHP_INT_MAX
            || ($maxBytes !== null && ($maxBytes < 1 || $maxBytes >= PHP_INT_MAX || $expectedBytes > $maxBytes))) {
            throw new RuntimeException('Backup snapshot exceeds the supported size.');
        }
        // Bound the actual read by the saved receipt, even for historical snapshots
        // without a format-wide cap. The extra byte detects oversized replacements.
        $maxBytes = $expectedBytes;
        $payload = @file_get_contents($path, false, null, 0, $maxBytes + 1);
        if ($payload === false) {
            throw new RuntimeException('Failed to read backup snapshot.');
        }
        if (strlen($payload) !== $expectedBytes || !hash_equals($metadata['sha256'], hash('sha256', $payload))) {
            throw new RuntimeException('Backup snapshot integrity check failed. Restore stopped.');
        }
        return $payload;
    }

    /**
     * Check a resolved local snapshot without retaining its contents.
     * The caller still owns the receipt, path and authority checks.
     */
    public static function verify(string $path, mixed $metadata, int $maxBytes): void
    {
        if (!self::isVerifiable($metadata)) {
            throw new RuntimeException('Backup verification metadata is missing or invalid. Create a new backup before restoring.');
        }
        $expected = $metadata['size_bytes'];
        if ($maxBytes < 1 || $maxBytes >= PHP_INT_MAX || $expected > $maxBytes) {
            throw new RuntimeException('Backup snapshot exceeds the supported size.');
        }

        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Failed to read backup snapshot.');
        }

        try {
            $stat = fstat($stream);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] !== $expected) {
                throw new RuntimeException('Backup snapshot integrity check failed. Restore stopped.');
            }
            $digest = hash_init('sha256');
            $remaining = $expected;
            while ($remaining > 0) {
                $chunk = @fread($stream, min(65536, $remaining));
                if ($chunk === false || $chunk === '') {
                    throw new RuntimeException('Backup snapshot integrity check failed. Restore stopped.');
                }
                hash_update($digest, $chunk);
                $remaining -= strlen($chunk);
            }
            if (@fread($stream, 1) !== '' || !feof($stream) || !hash_equals($metadata['sha256'], hash_final($digest))) {
                throw new RuntimeException('Backup snapshot integrity check failed. Restore stopped.');
            }
        } finally {
            fclose($stream);
        }
    }
}
