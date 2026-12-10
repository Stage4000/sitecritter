<?php

declare(strict_types=1);

namespace App\Services;

/** A backup receipt identifies the backup, never the underlying server file. */
final class BackupActivityCopy
{
    public const FAILED = 'SiteCritter could not complete this backup. Review the backup record or contact support with its reference.';

    /** @psalm-api Called by the queued backup capture worker. */
    public static function completed(int $backupId): string
    {
        return 'Backup #' . $backupId . ' completed.';
    }

    /** @psalm-api Also used by the customer and staff activity templates. */
    public static function display(string $type, string $message): string
    {
        if ($type === 'backup_completed'
            && preg_match('/\ABackup #[1-9][0-9]{0,18} completed\.\z/D', $message) !== 1) {
            return 'A service backup completed. Review the saved backup records.';
        }

        return $message;
    }
}
