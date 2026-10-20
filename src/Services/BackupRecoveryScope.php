<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Actual format-v1 coverage. Do not infer full recovery from a valid checksum. */
final class BackupRecoveryScope
{
    public const BUILDER_METADATA = 'builder_metadata';
    public const DESCRIPTION = 'Builder content and settings only. Custom website files, application databases, uploaded assets and mail are not included.';

    public static function assertSupported(string $scope): void
    {
        if ($scope !== self::BUILDER_METADATA) {
            throw new RuntimeException('Full hosting recovery is not available. This backup covers builder content and settings only.');
        }
    }

    /** @return array<string, bool|string> */
    public static function coverage(bool $hasWebsite): array
    {
        return ['scope' => self::BUILDER_METADATA, 'builder_metadata' => $hasWebsite,
            'custom_files' => false, 'application_databases' => false, 'uploaded_assets' => false, 'mail' => false];
    }
}
