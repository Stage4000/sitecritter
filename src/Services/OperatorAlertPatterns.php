<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Read-only grouping of visible alert records by a fixed job type label and severity.
 *
 * @psalm-api Called when the protected operator alert queue is displayed.
 * @psalm-type AlertGroup = array{label:string,source:string,severity:string,count:int,first:?string,last:?string,highestAlertId:int}
 * @phpstan-type AlertGroup array{label:string,source:string,severity:string,count:int,first:?string,last:?string,highestAlertId:int}
 */
final class OperatorAlertPatterns
{
    private const SOURCE_PREFIX = 'job:';
    private const LABELS = [
        'service.provision' => 'Service setup',
        'service.suspend' => 'Service suspension',
        'service.reactivate' => 'Service reactivation',
        'backup.create' => 'Backup creation',
        'backup.restore' => 'Backup restoration',
        'backup.offsite_replicate' => 'Offsite backup copy',
        'domain.verify_delegation' => 'DNS delegation verification',
        'email.mailbox_provision' => 'Mailbox setup',
        'ssl.request' => 'HTTPS certificate issuance',
        'ssl.renew_certificate' => 'HTTPS certificate renewal',
    ];

    /** A source narrows the job queue to one recognized type, never an arbitrary database value. */
    public static function jobType(string $source): ?string
    {
        if (!str_starts_with($source, self::SOURCE_PREFIX)) {
            return null;
        }
        $type = substr($source, strlen(self::SOURCE_PREFIX));
        return isset(self::LABELS[$type]) ? $type : null;
    }

    /** Only fixed labels can appear in a source filter, row or detail. */
    public static function label(string $type): ?string
    {
        return self::LABELS[$type] ?? null;
    }

    /**
     * @param list<array<mixed>> $alerts projected, caller-authorized current page only
     * @param array<int,string> $jobTypes exact recorded type for related jobs
     * @return list<AlertGroup>
     */
    public static function group(array $alerts, array $jobTypes): array
    {
        /** @var array<string,AlertGroup> $groups */
        $groups = [];
        foreach ($alerts as $alert) {
            if (($alert['source'] ?? null) !== 'job_queue' || ($alert['jobAvailable'] ?? null) !== true
                || !is_int($alert['jobId'] ?? null) || !is_string($alert['severity'] ?? null) || !is_int($alert['id'] ?? null)) {
                continue;
            }
            $type = $jobTypes[$alert['jobId']] ?? '';
            $label = self::label($type);
            if ($label === null) {
                continue;
            }
            $severity = $alert['severity'];
            $id = $alert['id'];
            $key = $type . ':' . $severity;
            $time = is_string($alert['createdAt'] ?? null) ? $alert['createdAt'] : null;
            $group = $groups[$key] ?? ['label'=>$label, 'source'=>self::SOURCE_PREFIX.$type, 'severity'=>$severity, 'count'=>0,
                'first'=>null, 'last'=>null, 'highestAlertId'=>$id];
            ++$group['count'];
            if ($time !== null) {
                $group['first'] = $group['first'] === null ? $time : min($group['first'], $time);
                $group['last'] = $group['last'] === null ? $time : max($group['last'], $time);
            }
            $group['highestAlertId'] = max($group['highestAlertId'], $id);
            $groups[$key] = $group;
        }
        $repeated = array_values(array_filter($groups, static fn (array $group): bool => $group['count'] > 1));
        usort($repeated, static fn (array $a, array $b): int =>
            ($b['count'] <=> $a['count']) ?: ($b['highestAlertId'] <=> $a['highestAlertId']));
        return $repeated;
    }
}
