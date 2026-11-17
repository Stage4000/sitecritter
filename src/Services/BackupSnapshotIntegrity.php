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

    public static function isVerifiable(mixed $metadata): bool
    {
        return is_array($metadata)
            && is_string($metadata['sha256'] ?? null)
            && preg_match('/^[a-f0-9]{64}$/D', $metadata['sha256']) === 1
            && is_int($metadata['size_bytes'] ?? null)
            && $metadata['size_bytes'] >= 0;
    }

    public static function read(string $path, mixed $metadata, ?int $maxBytes = null): string
    {
        if (!self::isVerifiable($metadata)) {
            throw new RuntimeException('Backup verification metadata is missing or invalid. Create a new backup before restoring.');
        }
        if ($maxBytes === null) {
            $payload = @file_get_contents($path);
        } else {
            if ($maxBytes < 1 || $maxBytes >= PHP_INT_MAX || $metadata['size_bytes'] > $maxBytes) {
                throw new RuntimeException('Backup snapshot exceeds the supported size.');
            }
            // Read one extra byte so a longer file cannot pass by matching only its prefix.
            $payload = @file_get_contents($path, false, null, 0, $maxBytes + 1);
        }
        if ($payload === false) {
            throw new RuntimeException('Failed to read backup snapshot.');
        }
        if (strlen($payload) !== $metadata['size_bytes'] || !hash_equals($metadata['sha256'], hash('sha256', $payload))) {
            throw new RuntimeException('Backup snapshot integrity check failed. Restore stopped.');
        }
        return $payload;
    }
}
