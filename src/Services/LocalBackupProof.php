<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;
use RuntimeException;

/**
 * Check saved local backup bytes without opening a restore or exposing the snapshot.
 *
 * @psalm-api Used by the operator-only verification command.
 */
final class LocalBackupProof
{
    private const MAX_BYTES = 32 * 1024 * 1024;

    /** @return 'verified'|'receipt_unavailable'|'invalid_receipt'|'file_unavailable'|'integrity_unconfirmed' */
    public static function inspect(PDO $pdo, int $service, int $backup, string $root): string
    {
        if ($service <= 0 || $backup <= 0 || !str_starts_with($root, '/') || str_contains($root, "\0")) {
            throw new DomainException('Supply exact positive identifiers and the absolute backup directory.');
        }
        $directory = realpath($root);
        if ($directory === false || $directory === '/' || !is_dir($directory)) {
            throw new DomainException('The configured backup directory is unavailable.');
        }

        $query = $pdo->prepare("SELECT storage_path, size_bytes,
                   CASE WHEN LENGTH(content_summary_json) <= 65536 THEN content_summary_json ELSE NULL END AS content_summary_json
            FROM backups WHERE service_id = :service AND id = :backup AND status = 'completed'");
        $query->bindValue('service', $service, PDO::PARAM_INT);
        $query->bindValue('backup', $backup, PDO::PARAM_INT);
        $query->execute();
        $record = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($record)) {
            return 'receipt_unavailable';
        }

        $size = filter_var($record['size_bytes'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => self::MAX_BYTES]]);
        $serialized = $record['content_summary_json'] ?? null;
        if ($size === false || !is_string($serialized) || strlen($serialized) > 65536) {
            return 'invalid_receipt';
        }
        /** @var mixed $summary */
        $summary = json_decode($serialized, true, 16);
        /** @var mixed $integrity */
        $integrity = is_array($summary) ? ($summary['integrity'] ?? null) : null;
        if (!BackupSnapshotIntegrity::isVerifiable($integrity) || $integrity['size_bytes'] !== $size) {
            return 'invalid_receipt';
        }

        $saved = $record['storage_path'] ?? null;
        $path = BackupSnapshotIntegrity::resolveSavedPath($root, $service, $backup, $saved);
        if ($path === null) {
            return 'file_unavailable';
        }
        $before = @lstat($path);
        if ($before === false || ($before['mode'] & 0170000) !== 0100000) {
            return 'file_unavailable';
        }
        try {
            BackupSnapshotIntegrity::verify($path, $integrity, self::MAX_BYTES);
        } catch (RuntimeException) {
            return 'integrity_unconfirmed';
        }
        // A database read can block. Check the receipt before the final file
        // identity check so a rotation during that read does not look verified.
        $query->execute();
        if ($query->fetch(PDO::FETCH_ASSOC) !== $record) {
            return 'integrity_unconfirmed';
        }
        if (BackupSnapshotIntegrity::resolveSavedPath($root, $service, $backup, $saved) !== $path) {
            return 'integrity_unconfirmed';
        }
        $after = @lstat($path);
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
            if ($after === false || $after[$field] !== $before[$field]) {
                return 'integrity_unconfirmed';
            }
        }
        return 'verified';
    }
}
