<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Backup coverage is explicit for each supported snapshot format. */
final class BackupRecoveryScope
{
    public const BUILDER_METADATA = 'builder_metadata';
    public const DESCRIPTION = 'Builder content and settings only. Custom website files, application databases, uploaded assets and mail are not included.';
    public const SERVICE_ONLY_DESCRIPTION = 'Service information only. Builder content and settings, custom website files, application databases, uploaded assets and mail are not included.';
    public const CHECKED_DESCRIPTION = 'Selected Builder release, redirect rules, and its public page revisions. Other drafts, form messages, application databases, custom files and mail are outside this backup.';

    public static function assertSupported(string $scope): void
    {
        if (!in_array($scope, [self::BUILDER_METADATA, CheckedBuilderReleaseBackup::SCOPE], true)) {
            throw new RuntimeException('Full hosting recovery is not available. Choose a recovery option supported by the backup.');
        }
    }

    public static function checkedReleaseId(mixed $summary): ?string
    {
        if (!is_array($summary) || ($summary['version'] ?? null) !== 2 || ($summary['has_website'] ?? false) !== true
            || ($summary['coverage']['scope'] ?? null) !== CheckedBuilderReleaseBackup::SCOPE
            || ($summary['coverage']['checked_release'] ?? false) !== true
            || !BackupSnapshotIntegrity::isVerifiable($summary['integrity'] ?? null)) {
            return null;
        }
        $id = $summary['release_id'] ?? null;
        return is_string($id) && preg_match('/\A[a-f0-9]{64}\z/', $id) === 1 ? $id : null;
    }

    /** @return array<string, bool|string> */
    public static function coverage(bool $hasWebsite): array
    {
        return ['scope' => self::BUILDER_METADATA, 'builder_metadata' => $hasWebsite,
            'custom_files' => false, 'application_databases' => false, 'uploaded_assets' => false, 'mail' => false];
    }
}
