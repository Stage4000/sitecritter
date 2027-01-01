<?php

declare(strict_types=1);

namespace App\Services;

/** Raw diagnostic texts are never selected; digests bind receipt freshness without exposing them. */
final class OperatorAlertProjection
{
    public const JOB_SUMMARY = 'A background job recorded a failure. Review its saved state before taking action.';
    public const OTHER_SUMMARY = 'An operational alert was recorded. Its original diagnostic content is withheld.';

    public static function utc(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value) !== 1) { return null; }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d H:i:s') === $value ? $value : null;
    }

    public static function positive(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1) { return null; }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    /** @param array<mixed> $row */
    public static function sourceFingerprint(array $row): string
    {
        $values = ['id' => self::positive($row['id']), 'jobAvailable' => (bool) $row['job_available']];
        foreach (['legacy_status', 'source', 'severity', 'job_id', 'created_at', 'acknowledged_at', 'acknowledged_by_user_id'] as $field) {
            $values[$field] = $row[$field] === null ? null : hash('sha256', (string) $row[$field]);
        }
        foreach (['title_digest', 'message_digest', 'context_digest'] as $field) {
            if (!is_string($row[$field]) || preg_match('/^[a-f0-9]{64}$/D', $row[$field]) !== 1) {
                throw new OperatorAlertConflict('The recorded alert could not be verified. Open a fresh detail page.');
            }
            $values[$field] = $row[$field];
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    /** @param array<mixed> $row
     * @return array<mixed>
     */
    public static function alert(array $row): array
    {
        $id = self::positive($row['id']);
        $hasHead = $row['head_revision'] !== null;
        $revision = $hasHead ? self::positive($row['head_revision']) : 0;
        $state = $hasHead ? $row['head_state'] : $row['legacy_status'];
        if ($id === null || $revision === null || $revision > 4294967295 || !in_array($state, ['open', 'acknowledged', 'resolved'], true)
            || !in_array($row['legacy_status'], ['open', 'acknowledged'], true)) {
            throw new OperatorAlertConflict('The recorded alert state could not be verified.');
        }
        $resolution = $hasHead ? $row['resolution_code'] : null;
        if (($state === 'resolved' && !in_array($resolution, ['fixed', 'no_action', 'superseded'], true))
            || ($state !== 'resolved' && $resolution !== null)) { throw new OperatorAlertConflict('The recorded alert decision could not be verified.'); }
        $ack = self::utc($hasHead ? $row['first_acknowledged_at'] : null) ?? self::utc($row['acknowledged_at']);
        $ackActor = $hasHead && self::utc($row['first_acknowledged_at']) !== null
            ? self::positive($row['first_acknowledged_by_user_id']) : self::positive($row['acknowledged_by_user_id']);
        $binding = ['id' => $id, 'source' => self::sourceFingerprint($row), 'state' => $state, 'revision' => $revision,
            'acknowledgedAt' => $ack, 'acknowledgedBy' => $ackActor, 'resolution' => $resolution];
        foreach (['last_action', 'last_reason', 'last_actor_user_id', 'last_expected_revision', 'last_request_fingerprint', 'last_source_fingerprint'] as $field) {
            $binding[$field] = $hasHead ? $row[$field] : null;
        }
        $source = $row['source'] === 'job_queue' ? 'job_queue' : 'other';
        $collection = $row['source'] === 'billing_collection_review';
        return ['id' => $id, 'status' => $state, 'revision' => $revision,
            'fingerprint' => hash('sha256', json_encode($binding, JSON_THROW_ON_ERROR)),
            'source' => $source, 'sourceLabel' => $collection ? 'Payment review' : ($source === 'job_queue' ? 'Job processing' : 'Other recorded source'),
            'isCollectionReview' => $collection,
            'isStripeReconciliation' => $row['source'] === 'billing_stripe_reconciliation',
            'severity' => in_array($row['severity'], ['info', 'warning', 'error', 'critical'], true) ? $row['severity'] : 'unknown',
            'summary' => match ($row['source']) {
                'job_queue' => self::JOB_SUMMARY,
                'billing_collection_review' => 'Collection stopped for an open invoice with a payment record. Check the amount and payment status before taking action.',
                'billing_stripe_reconciliation' => 'An additional Stripe payment needs reconciliation. A super admin can match this alert ID in the audit log.',
                default => self::OTHER_SUMMARY,
            },
            'createdAt' => self::utc($row['created_at']), 'acknowledgedAt' => $ack,
            'jobId' => self::positive($row['job_id']), 'jobAvailable' => self::positive($row['job_id']) !== null && (bool) $row['job_available'],
            'resolutionCode' => $resolution];
    }

    /** @param array<mixed> $row
     * @return array<mixed>
     */
    public static function history(array $row): array
    {
        $id = self::positive($row['id']);
        $at = self::utc($row['created_at']);
        if ($id === null || $at === null || !in_array($row['action'], ['acknowledge', 'resolve', 'reopen'], true)
            || !in_array($row['from_state'], ['open', 'acknowledged', 'resolved'], true)
            || !in_array($row['to_state'], ['open', 'acknowledged', 'resolved'], true)
            || !in_array($row['reason'], [null, 'fixed', 'no_action', 'superseded', 'needs_review'], true)) {
            throw new OperatorAlertConflict('The recorded alert history could not be verified.');
        }
        return ['id' => $id, 'action' => $row['action'], 'fromState' => $row['from_state'], 'toState' => $row['to_state'],
            'reason' => $row['reason'], 'at' => $at, 'actorId' => self::positive($row['actor_user_id'])];
    }
}
