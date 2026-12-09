<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class BackupSnapshotIntegrity
{
    /** @return array{sha256: string, size_bytes: int} */
    public static function write(string $path, string $payload): array
    {
        $directory = dirname($path);
        $temporary = is_dir($directory) ? @tempnam($directory, '.backup-') : false;
        if ($temporary === false || realpath(dirname($temporary)) !== realpath($directory)) {
            if (is_string($temporary)) { unlink($temporary); }
            throw new RuntimeException('Failed to stage backup snapshot.');
        }
        $metadata = ['sha256' => hash('sha256', $payload), 'size_bytes' => strlen($payload)];
        try {
            $bytes = @file_put_contents($temporary, $payload);
            if ($bytes !== strlen($payload)) {
                throw new RuntimeException('Failed to write complete backup snapshot.');
            }
            // Verify staged bytes before publishing, not just the source string.
            self::read($temporary, $metadata);
            if (!@rename($temporary, $path)) {
                throw new RuntimeException('Failed to publish backup snapshot.');
            }
            return $metadata;
        } finally {
            if (is_file($temporary)) { unlink($temporary); }
        }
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
}
