<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/** Read saved queue evidence without inferring a heartbeat or a successful provider operation. */
final class ScheduledSweepStatus
{
    /** @return list<array{label:string,status:string,id:int|null,updated:string|null,note:string|null}> */
    public function recent(PDO $database, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now',new DateTimeZone('UTC'));
        $source = "JSON_EXTRACT(CASE WHEN JSON_VALID(payload_json) THEN payload_json ELSE '{}' END, '$.trigger')";
        if ($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $source = 'BINARY JSON_UNQUOTE(' . $source . ')';
        }
        // Cap each type before inspecting its trigger. Never load raw payloads into the PHP view.
        $statement = $database->prepare("SELECT id,status,updated_at,available_at,reserved_at FROM (
            SELECT id,status,updated_at,available_at,reserved_at,payload_json FROM jobs
            WHERE type=:type ORDER BY id DESC LIMIT 50
        ) AS recent_jobs
        WHERE $source = 'system-scheduler'
        ORDER BY id DESC LIMIT 1");
        $rows = [];
        $types = array_filter((new AutomationSchedulePolicy())->jobTypes(), 'is_string');
        foreach ($types as $type) {
            $statement->execute(['type'=>$type]);
            $job = $statement->fetch(PDO::FETCH_ASSOC);
            $statement->closeCursor();
            $state = match ($job['status'] ?? null) {
                'queued' => 'Queued',
                'running' => 'Running',
                'completed' => 'Completed',
                'failed' => 'Failed',
                default => 'Not recorded',
            };
            $updated = SavedTimestamp::parse($job['updated_at'] ?? null);
            $available = SavedTimestamp::parse($job['available_at'] ?? null);
            $reserved = SavedTimestamp::parse($job['reserved_at'] ?? null);
            $review = $now->modify('-15 minutes');
            $note = match (true) {
                $state === 'Queued' && $available !== null && $available <= $review => 'Eligible for at least 15 minutes. Check the worker queue.',
                $state === 'Running' && $reserved !== null && $reserved <= $review => 'Running for at least 15 minutes. Review the job before retrying.',
                $state === 'Not recorded' => 'No scheduled job found in the latest 50 records of this type.',
                default => null,
            };
            $rows[] = ['label'=>self::label($type), 'status'=>$state, 'id'=>CustomerSupportGrants::id($job['id'] ?? null),
                'updated'=>$updated !== null && $updated <= $now ? $updated->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . ' UTC' : null,
                'note'=>$note];
        }

        return $rows;
    }

    private static function label(string $type): string
    {
        return match ($type) {
            'billing.renewal_sweep' => 'Billing renewals',
            'billing.collections_sweep' => 'Billing collections',
            'domain.delegation_sweep' => 'Domain delegation',
            'domain.registrar_sync_sweep' => 'Registrar status',
            'dns.reconcile_sweep' => 'DNS reconciliation',
            'ssl.renewal_sweep' => 'Certificate renewal',
            'email.mailbox_reconcile_sweep' => 'Mailbox reconciliation',
            'backup.daily_sweep' => 'Daily backups',
            default => 'Scheduled maintenance',
        };
    }
}
