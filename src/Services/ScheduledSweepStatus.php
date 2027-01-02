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
    /** @return list<array{label:string,status:string,review:bool,id:int|null,updated:string|null,note:string|null}> */
    public function recent(PDO $database, ?DateTimeImmutable $now = null): array
    {
        $utc = new DateTimeZone('UTC');
        $now ??= new DateTimeImmutable('now', $utc);
        $review = $now->modify('-15 minutes');
        $source = "JSON_EXTRACT(CASE WHEN JSON_VALID(payload_json) THEN payload_json ELSE '{}' END, '$.trigger')";
        if ($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $source = 'BINARY JSON_UNQUOTE(' . $source . ')';
        }
        // Cap each type before inspecting its trigger. Never load raw payloads into the PHP view.
        $statement = $database->prepare("SELECT id,status,attempts,max_attempts,updated_at,available_at,reserved_at FROM (
            SELECT id,status,attempts,max_attempts,updated_at,available_at,reserved_at,payload_json FROM jobs
            WHERE type=:type ORDER BY id DESC LIMIT 50
        ) AS recent_jobs
        WHERE $source = 'system-scheduler'
        ORDER BY id DESC LIMIT 1");
        $blocked = [];
        $attention = [];
        $recent = [];
        $missing = [];
        foreach ((new AutomationSchedulePolicy())->jobTypes() as $type) {
            $statement->execute(['type' => $type]);
            $job = $statement->fetch(PDO::FETCH_ASSOC);
            $statement->closeCursor();
            $state = match ($job['status'] ?? null) {
                'queued' => 'Queued',
                'running' => 'Running',
                'completed' => 'Completed',
                'failed' => 'Failed',
                default => $job === false ? 'Not recorded' : 'Unknown',
            };
            $updated = SavedTimestamp::parse($job['updated_at'] ?? null);
            $available = SavedTimestamp::parse($job['available_at'] ?? null);
            $reserved = SavedTimestamp::parse($job['reserved_at'] ?? null);
            $atLimit = is_array($job) && JobPresentation::atAttemptLimit(
                (string) $job['status'], (int) $job['attempts'], (int) $job['max_attempts']
            );
            $note = match (true) {
                $atLimit => 'Attempt limit reached. The worker cannot claim this job. While it stays queued, the scheduler skips this task. Review its attempts before taking action.',
                $state === 'Unknown' => 'Check this job before acting. Its saved status is unfamiliar.',
                $state === 'Failed' => 'Check the last attempt and any recorded effects before retrying.',
                $state === 'Queued' && $available !== null && $available <= $review => 'Eligible for at least 15 minutes. Check the worker queue.',
                $state === 'Running' && $reserved !== null && $reserved <= $review => 'Running for at least 15 minutes. Review the job before retrying.',
                $state === 'Not recorded' => 'No scheduled job found in the latest 50 records of this type.',
                $state === 'Completed' && $updated !== null && $updated <= $review => 'Last completion recorded at least 15 minutes ago. Check the scheduler and worker for newer activity.',
                $updated === null || $updated > $now,
                $state === 'Queued' && $available === null,
                $state === 'Running' && ($reserved === null || $reserved > $now) => 'Timing could not be confirmed. Check the saved job and server clock.',
                default => null,
            };
            $row = [
                'label' => JobPresentation::label($type) ?? 'Scheduled maintenance',
                'status' => $state,
                'review' => $state !== 'Not recorded' && $note !== null,
                'id' => CustomerSupportGrants::id($job['id'] ?? null),
                'updated' => $updated !== null && $updated <= $now ? $updated->setTimezone($utc)->format('Y-m-d H:i:s') . ' UTC' : null,
                'note' => $note,
            ];
            if ($atLimit) {
                $blocked[] = $row;
            } elseif ($row['review']) {
                $attention[] = $row;
            } elseif ($state === 'Not recorded') {
                $missing[] = $row;
            } else {
                $recent[] = $row;
            }
        }

        return array_merge($blocked, $attention, $recent, $missing);
    }
}
