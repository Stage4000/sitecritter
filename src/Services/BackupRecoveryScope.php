<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;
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

    /**
     * Interpret the declared scope without borrowing evidence from another record.
     * Older v1 summaries can declare coverage without an explicit website flag;
     * a flag that is present must not contradict the declared coverage.
     *
     * @return 'checked'|'builder'|'service'|null
     */
    public static function recordedCoverage(mixed $summary): ?string
    {
        if (!is_array($summary) || !is_array($summary['coverage'] ?? null)) {
            return null;
        }
        $version = array_key_exists('version', $summary) ? $summary['version'] : 1;
        if ($version === 2) {
            return self::checkedReleaseId($summary) === null ? null : 'checked';
        }
        $coverage = $summary['coverage'];
        $builder = $coverage['builder_metadata'] ?? null;
        if ($version !== 1 || ($coverage['scope'] ?? null) !== self::BUILDER_METADATA
            || !is_bool($builder) || (array_key_exists('has_website', $summary) && $summary['has_website'] !== $builder)) {
            return null;
        }
        return $builder ? 'builder' : 'service';
    }

    public static function savedCoverageLabel(mixed $summary): string
    {
        return match (self::recordedCoverage($summary)) {
            'checked' => self::CHECKED_DESCRIPTION,
            'builder' => self::DESCRIPTION,
            'service' => self::SERVICE_ONLY_DESCRIPTION,
            default => 'Coverage for this backup is not recorded or cannot be confirmed. Ask support before relying on it for recovery.',
        };
    }

    /** @return array{kind:'builder'|'checked',count:int}|null */
    public static function savedBuilderPageCount(mixed $summary): ?array
    {
        if (!is_array($summary) || !is_array($summary['coverage'] ?? null)
            || ($summary['has_website'] ?? false) !== true
            || !BackupSnapshotIntegrity::isVerifiable($summary['integrity'] ?? null)) {
            return null;
        }
        $count = $summary['page_count'] ?? null;
        if (!is_int($count) || $count < 0) { return null; }
        $coverage = $summary['coverage'];
        if (($summary['version'] ?? null) === 1 && ($coverage['scope'] ?? null) === self::BUILDER_METADATA
            && ($coverage['builder_metadata'] ?? false) === true) {
            return ['kind'=>'builder','count'=>$count];
        }
        if (self::checkedReleaseId($summary) !== null) {
            return ['kind'=>'checked','count'=>$count];
        }
        return null;
    }

    /** Require the request and completion to describe a possible sequence on the same record. */
    public static function savedBackupCompletion(
        mixed $requestedAt,
        mixed $completedAt,
        DateTimeImmutable $now,
    ): ?DateTimeImmutable {
        if (!is_string($completedAt) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $completedAt)) {
            return null;
        }
        $requested = self::recordedInstant($requestedAt, $now);
        $completed = self::recordedInstant($completedAt, $now);
        return $requested !== null && $completed !== null && $completed >= $requested
            && $completed->format('Y') !== '0000' ? $completed : null;
    }

    /** @param array<mixed> $entry An already authorized saved backup record.
     * @return array{recorded:?string,completed:?string}
     */
    public static function savedBackupTimes(array $entry, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $recorded = self::recordedInstant($entry['created_at'] ?? null, $now);
        $completed = ($entry['status'] ?? null) === 'completed'
            ? self::savedBackupCompletion($entry['created_at'] ?? null, $entry['completed_at'] ?? null, $now)
            : null;

        return [
            'recorded' => $recorded === null ? null : self::utc($recorded),
            'completed' => $completed === null ? null : self::utc($completed),
        ];
    }

    /** @param array<mixed> $service The already authorized service record. */
    public static function savedRecordNote(array $service, int $reference, ?DateTimeImmutable $now = null): ?string
    {
        $entries = is_array($service['backups'] ?? null) ? $service['backups'] : [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || CustomerSupportGrants::id($entry['id'] ?? null) !== $reference) {
                continue;
            }
            $status = match ($entry['status'] ?? null) {
                'completed' => 'Completed on record',
                'failed' => 'Failed',
                'queued' => 'Queued',
                'running' => 'Running',
                default => 'Unavailable',
            };
            $lines = ['SiteCritter saved backup summary', 'Backup reference #' . $reference, 'Status: ' . $status];
            $times = self::savedBackupTimes($entry, $now);
            if ($times['recorded'] !== null) {
                $lines[] = 'Recorded: ' . $times['recorded'];
            } else {
                $lines[] = 'Record time unavailable.';
            }
            if ($status === 'Completed on record') {
                $lines[] = $times['completed'] === null
                    ? 'Completion time unavailable.' : 'Completed: ' . $times['completed'];
                $lines[] = 'Recorded coverage: ' . self::savedCoverageLabel($entry['content_summary'] ?? null);
                $pages = self::savedBuilderPageCount($entry['content_summary'] ?? null);
                if ($pages !== null) {
                    $lines[] = ($pages['kind'] === 'checked' ? 'Recorded published page revisions: ' : 'Recorded Builder pages: ') . $pages['count'];
                }
                $hasIntegrity = is_array($entry['content_summary'] ?? null)
                    && BackupSnapshotIntegrity::isVerifiable($entry['content_summary']['integrity'] ?? null);
                $lines[] = $hasIntegrity ? 'Integrity metadata: on record; not checked by this download.'
                    : 'Integrity metadata: no usable record.';
            } else {
                $lines[] = 'No completed backup is confirmed by this record.';
            }
            $lines[] = 'This summary does not check backup files, perform a restore, or verify live recovery.';
            return implode("\n", $lines) . "\n";
        }
        return null;
    }

    /** @param array<mixed> $entry An already authorized saved restore record. */
    public static function savedFailureExplanation(array $entry): ?string
    {
        if (($entry['status'] ?? null) !== 'failed') {
            return null;
        }
        $neverStarted = ($entry['last_error'] ?? null) === RestoreExecutionClaims::NOT_STARTED
            && array_key_exists('started_at', $entry) && $entry['started_at'] === null
            && array_key_exists('execution_claim', $entry) && $entry['execution_claim'] === null;
        return ($neverStarted ? 'This restore did not start. ' : 'This record does not confirm what changed on your website. ')
            . 'Contact support with this request reference before requesting another restore.';
    }

    /** @param array<mixed> $entry An already authorized saved restore record. */
    public static function savedWithdrawalExplanation(array $entry): ?string
    {
        if (($entry['status'] ?? null) !== 'cancelled') {
            return null;
        }
        return array_key_exists('started_at', $entry) && $entry['started_at'] === null
            ? 'This request was withdrawn before the restore started.'
            : 'This restore request was withdrawn.';
    }

    /** @param array<mixed> $entry An already authorized saved restore record. */
    public static function savedExecutionTime(array $entry, ?DateTimeImmutable $now = null): ?string
    {
        if (($entry['status'] ?? null) !== 'completed') {
            return null;
        }
        $now ??= new DateTimeImmutable('now');
        $requested = self::recordedInstant($entry['created_at'] ?? null, $now);
        $started = self::recordedInstant($entry['started_at'] ?? null, $now);
        $completed = self::recordedInstant($entry['completed_at'] ?? null, $now);
        if ($requested === null || $started === null || $completed === null || $started < $requested || $completed < $started) {
            return null;
        }

        $remaining = $completed->getTimestamp() - $started->getTimestamp();
        if ($remaining === 0) {
            return 'Less than 1 second';
        }

        $parts = [];
        foreach ([86400=>'day', 3600=>'hour', 60=>'minute', 1=>'second'] as $seconds => $unit) {
            $value = intdiv($remaining, $seconds);
            if ($value !== 0) {
                $parts[] = $value . ' ' . $unit . ($value === 1 ? '' : 's');
                $remaining %= $seconds;
            }
        }

        return implode(', ', $parts);
    }

    /**
     * @param array<mixed> $entry An already authorized saved restore record.
     * @return array{requested:?string,outcome:?string,terminal:bool}
     */
    public static function savedRestoreTimes(array $entry, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $requested = self::recordedInstant($entry['created_at'] ?? null, $now);
        $completed = self::recordedInstant($entry['completed_at'] ?? null, $now);
        $started = self::recordedInstant($entry['started_at'] ?? null, $now);
        $startRecorded = ($entry['started_at'] ?? null) !== null;
        $terminal = in_array($entry['status'] ?? null, ['completed', 'failed', 'cancelled'], true);
        $outcome = $terminal && $requested !== null && $completed !== null && $completed >= $requested
            && (!$startRecorded || ($started !== null && $started >= $requested && $completed >= $started))
            ? self::utc($completed) : null;

        return ['requested'=>$requested === null ? null : self::utc($requested),
            'outcome'=>$outcome, 'terminal'=>$terminal];
    }

    /** @param array<mixed> $service The already authorized service record. */
    public static function savedRestoreNote(array $service, int $reference, ?DateTimeImmutable $now = null): ?string
    {
        $restores = is_array($service['backup_restores'] ?? null) ? $service['backup_restores'] : [];
        foreach ($restores as $entry) {
            if (!is_array($entry) || CustomerSupportGrants::id($entry['id'] ?? null) !== $reference) {
                continue;
            }
            $backup = CustomerSupportGrants::id($entry['backup_id'] ?? null);
            if ($backup === null) {
                return null;
            }
            $ownedBackups = is_array($service['backups'] ?? null) ? $service['backups'] : [];
            $bound = false;
            /** @var mixed $ownedBackup */
            foreach ($ownedBackups as $ownedBackup) {
                if (is_array($ownedBackup) && CustomerSupportGrants::id($ownedBackup['id'] ?? null) === $backup) {
                    $bound = true;
                    break;
                }
            }
            if (!$bound) {
                return null;
            }
            $status = match ($entry['status'] ?? null) {
                'completed' => 'Completed on record',
                'failed' => 'Failed',
                'queued' => 'Queued',
                'running' => 'Running',
                'cancelled' => 'Withdrawn',
                default => 'Unavailable',
            };
            $lines = ['SiteCritter saved restore request summary', 'Restore request #' . $reference,
                'Backup reference #' . $backup, 'Status: ' . $status];
            $now ??= new DateTimeImmutable('now');
            $times = self::savedRestoreTimes($entry, $now);
            if ($times['requested'] !== null) {
                $lines[] = 'Requested: ' . $times['requested'];
            }
            if ($times['outcome'] !== null) {
                $lines[] = 'Outcome recorded: ' . $times['outcome'];
            }
            $elapsed = self::savedExecutionTime($entry, $now);
            if ($elapsed !== null) {
                $lines[] = 'Recorded execution time: ' . $elapsed . ' (not website downtime).';
            }
            $failure = self::savedFailureExplanation($entry);
            if ($failure !== null) {
                $lines[] = $failure;
            }
            $withdrawn = self::savedWithdrawalExplanation($entry);
            if ($withdrawn !== null) {
                $lines[] = $withdrawn;
                $lines[] = 'If you still need recovery, contact support with this request and backup reference.';
            }
            $lines[] = 'This summary does not perform a restore or verify live recovery.';
            return implode("\n", $lines) . "\n";
        }
        return null;
    }

    private static function recordedInstant(mixed $value, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $time = SavedTimestamp::parse($value);
        return $time !== null && $time <= $now ? $time : null;
    }

    private static function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . ' UTC';
    }

    /** @return array<string, bool|string> */
    public static function coverage(bool $hasWebsite): array
    {
        return ['scope' => self::BUILDER_METADATA, 'builder_metadata' => $hasWebsite,
            'custom_files' => false, 'application_databases' => false, 'uploaded_assets' => false, 'mail' => false];
    }
}
