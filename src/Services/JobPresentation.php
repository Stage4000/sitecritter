<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;

/** Display values for already authorized queue records and maintenance sweeps. */
final class JobPresentation
{
    /** A running job on its final attempt can still finish. A queued one cannot be claimed. */
    public static function atAttemptLimit(string $status, int $attempts, int $limit): bool
    {
        return $status === 'queued' && $attempts >= $limit;
    }

    public static function label(string $type): ?string
    {
        return match ($type) {
            'service.provision' => 'Service setup',
            'service.suspend' => 'Service suspension',
            'service.reactivate' => 'Service reactivation',
            'site_import.process' => 'Website import',
            'backup.create' => 'Backup creation',
            'backup.restore' => 'Backup restoration',
            'backup.offsite_replicate' => 'Offsite backup copy',
            'backup.daily_sweep' => 'Daily backups',
            'billing.renewal_sweep' => 'Billing renewals',
            'billing.collections_sweep' => 'Billing collections',
            'domain.register' => 'Domain registration',
            'domain.renew' => 'Domain renewal',
            'domain.sync' => 'Domain sync',
            'domain.verify_delegation' => 'DNS delegation verification',
            'domain.delegation_sweep' => 'Domain delegation',
            'domain.registrar_sync_sweep' => 'Registrar status',
            'dns.reconcile_sweep' => 'DNS reconciliation',
            'dns.sync_zone' => 'DNS zone sync',
            'ssl.request' => 'HTTPS certificate issuance',
            'ssl.renew_certificate' => 'HTTPS certificate renewal',
            'ssl.renewal_sweep' => 'Certificate renewal',
            'email.mailbox_provision' => 'Mailbox setup',
            'email.mailbox_reconcile_sweep' => 'Mailbox reconciliation',
            'forms.deliver' => 'Form notification',
            'notification.deliver' => 'Notification delivery',
            'account.recovery.deliver' => 'Account recovery email',
            default => null,
        };
    }

    /**
     * Both logs are newest first. A step is linked to the job and service, not to a
     * specific attempt. Only feature it if it falls inside the failed attempt.
     *
     * @param array<string, mixed>|null $attempt
     * @param array<string, mixed>|null $step
     * @return 'step'|'attempt'|null
     * @psalm-api Read-only summary on the staff job record.
     */
    public static function failureTarget(int $attempts, ?array $attempt, ?array $step): ?string
    {
        if ($attempts < 1 || ($attempt['status'] ?? null) !== 'failed'
            || !in_array($attempt['attempt_number'] ?? null, [$attempts, (string) $attempts], true)) {
            return null;
        }
        if (($step['status'] ?? null) !== 'Failed') {
            return 'attempt';
        }

        $start = SavedTimestamp::parse($attempt['started_at'] ?? null);
        $finish = SavedTimestamp::parse($attempt['finished_at'] ?? null);
        $stepStart = SavedTimestamp::parse($step['started_at'] ?? null);
        if ($start === null || $finish === null || $stepStart === null || $stepStart < $start || $stepStart > $finish) {
            return 'attempt';
        }
        if (isset($step['completed_at'])) {
            $stepEnd = SavedTimestamp::parse($step['completed_at']);
            if ($stepEnd === null || $stepEnd < $stepStart || $stepEnd > $finish) {
                return 'attempt';
            }
        }

        return 'step';
    }

    /**
     * Missing or inconsistent evidence cannot establish a duration.
     *
     * @psalm-api Used by the administrator's saved job timelines.
     */
    public static function elapsed(mixed $start, mixed $finish): ?string
    {
        $from = SavedTimestamp::parse($start);
        $to = SavedTimestamp::parse($finish);
        if ($from === null || $to === null || $from > $to) {
            return null;
        }

        $seconds = $to->getTimestamp() - $from->getTimestamp();
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return ($hours > 0 ? $hours . 'h ' : '')
            . ($hours > 0 || $minutes > 0 ? $minutes . 'm ' : '')
            . ($seconds % 60) . 's';
    }
}
