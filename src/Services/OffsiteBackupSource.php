<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Reads only checksum-bound snapshots from the expected local service directory.
 *
 * @psalm-api Used by the platform offsite replication worker.
 */
final class OffsiteBackupSource
{
    private const MAX_BYTES = 40 * 1024 * 1024;

    public static function read(string $root, int $serviceId, int $backupId, mixed $path, mixed $summaryJson): string
    {
        if ($root === '' || !is_string($path) || $path === '') {
            throw new RuntimeException('The backup file is missing from its expected service directory.');
        }
        $rootPath = realpath($root);
        $stored = realpath($path);
        if ($rootPath === false || $stored === false
            || $stored !== rtrim($rootPath, DIRECTORY_SEPARATOR) . '/service-' . $serviceId . '/backup-' . $backupId . '.json'
            || is_link($path) || !is_file($stored)) {
            throw new RuntimeException('The backup file is missing from its expected service directory.');
        }
        /** @var mixed $summary */
        $summary = is_string($summaryJson) ? json_decode($summaryJson, true, 64) : null;
        /** @var mixed $integrity */
        $integrity = is_array($summary) ? ($summary['integrity'] ?? null) : null;
        if (!BackupSnapshotIntegrity::isVerifiable($integrity)) {
            throw new RuntimeException('The saved backup has no usable checksum. Create a new backup before copying it offsite.');
        }
        return BackupSnapshotIntegrity::read($stored, $integrity, self::MAX_BYTES);
    }
}
