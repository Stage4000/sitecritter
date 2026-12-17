<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** Customer-facing observations. These summaries never grant runtime authority. */
final class TrialProgress
{
    private const EVENTS = [
        'signup_trial_accepted' => 'Trial terms accepted',
        'signup_trial_provisioning_queued' => 'Website setup requested',
        'signup_trial_canceled' => 'Trial and automatic paid conversion canceled',
        'signup_trial_converted' => 'Trial converted to paid billing',
        'runtime_ready' => 'Website runtime prepared',
        'active' => 'Website service marked active',
        'suspended' => 'Website suspended',
    ];

    public function __construct(private readonly Application $app) {}

    /**
     * Read the owned ledger with its current service, subscription and queue intent.
     * All joined rows must retain the accepted customer/service/plan binding.
     * @return array<mixed>|null
     */
    public function read(int $customerId, int $planId, int $actorId, mixed $beforeEvent = null): ?array
    {
        if ($this->app->config('billing.signup_trials_enabled', false) !== true || $planId < 1) {
            throw new RuntimeException('Trial status is unavailable.');
        }
        TrialCustomerActor::require($this->app, $customerId, $actorId, false);
        $cursor = $beforeEvent === null ? null : PlatformSuperAdmin::id($beforeEvent);
        if ($beforeEvent !== null && $cursor === null) {
            throw new RuntimeException('Open the current trial history before continuing.');
        }
        $query = $this->app->db()->pdo()->prepare('SELECT e.*,
            s.id AS owned_service_id, s.status AS service_status, s.billing_status,
            s.parent_hold_service_id, s.suspension_reason,
            sub.status AS subscription_status, j.id AS recorded_job_id,
            j.type AS recorded_job_type, j.status AS recorded_job_status,
            j.payload_json AS recorded_job_payload, i.id AS owned_conversion_invoice_id, UTC_TIMESTAMP() AS database_now
            FROM signup_trial_enrollments e
            LEFT JOIN services s ON s.id=e.service_id AND s.customer_id=e.customer_id
                AND s.plan_id=e.plan_id AND s.service_type=\'website_hosting\'
            LEFT JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=e.customer_id
            LEFT JOIN jobs j ON j.id=e.provisioning_job_id
            LEFT JOIN invoices i ON i.id=e.converted_invoice_id AND i.customer_id=e.customer_id
                AND e.status=\'converted\' AND EXISTS (
                    SELECT 1 FROM orders o JOIN order_items oi ON oi.order_id=o.id AND oi.service_id=s.id
                    WHERE o.id=i.order_id AND o.customer_id=e.customer_id AND o.order_type=\'renewal\'
                )
            WHERE e.customer_id=?');
        $query->execute([$customerId]);
        $record = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($record)) { return null; }
        if ((int)$record['plan_id'] !== $planId) {
            throw new RuntimeException('Open the original trial recorded for this account.');
        }
        $terms = SignupTrialConversionTerms::accepted($record);
        $progress = self::summarize($record, $terms);
        // Readiness is a read-only observation outside SQL locks. Queue rechecks
        // policy, direct authority and every mutable contract under its own locks.
        if ($progress['state'] === 'not_started') {
            try {
                $service = $this->app->services()->forAdmin((int)$record['owned_service_id']);
                if ($service === null || (int)$service['customer_id'] !== $customerId || (int)$service['plan_id'] !== $planId) {
                    throw new RuntimeException('Trial ownership changed.');
                }
                $this->app->hostingRuntime()->preflightTrial($service);
                $progress['can_request_setup'] = true;
            } catch (\Throwable) {
                $progress['detail'] = 'Website setup is awaiting environment readiness. Your recorded trial dates still apply. You can cancel automatic paid conversion below.';
            }
        }
        $history = $this->history($customerId, $planId, (int)($record['owned_service_id'] ?? 0), $cursor);
        // A trusted readiness verifier may have yielded. Revoke even a read view
        // when the actor/account changed during that observation.
        TrialCustomerActor::require($this->app, $customerId, $actorId, false);
        return ['record' => $record, 'accepted' => $terms, 'progress' => $progress, 'history' => $history,
            'trialInvoiceId' => PlatformSuperAdmin::id($record['owned_conversion_invoice_id'] ?? null)];
    }

    /**
     * No job payload, exception, host path or operator-only detail leaves this model.
     * A completed queue row alone never claims the website is live.
     * @param array<mixed> $record
     * @param array<mixed> $terms
     * @return array{state:string,label:string,detail:string,can_request_setup:bool,queued_at:?string}
     */
    public static function summarize(array $record, array $terms): array
    {
        $base = ['state' => 'review_required', 'label' => 'Setup needs review',
            'detail' => 'The recorded website setup needs operator review. Check this page before requesting any further change.',
            'can_request_setup' => false, 'queued_at' => null];
        if (($record['status'] ?? null) === 'canceled') {
            return array_replace($base, ['state' => 'canceled', 'label' => 'Trial canceled',
                'detail' => 'Automatic paid conversion is stopped. Website cleanup, if needed, is tracked separately.']);
        }
        if (($record['status'] ?? null) === 'converted') {
            return array_replace($base, ['state' => 'converted', 'label' => 'Trial conversion recorded',
                'detail' => 'Review the invoice separately. This conversion record does not confirm payment or website availability.']);
        }
        if (!in_array($record['status'] ?? null, ['pending', 'active'], true)
            || !is_string($record['database_now'] ?? null)
            || !is_string($terms['trial_starts_at'] ?? null) || !is_string($terms['trial_ends_at'] ?? null)) {
            return $base;
        }
        if ($record['database_now'] < $terms['trial_starts_at']) {
            return array_replace($base, ['label' => 'Trial dates need review']);
        }
        if ($record['database_now'] >= $terms['trial_ends_at']) {
            return array_replace($base, ['state' => 'ended', 'label' => 'Trial period ended',
                'detail' => 'Website setup cannot start after the recorded trial end. Check your dashboard for paid conversion and invoice status.']);
        }
        if (PlatformSuperAdmin::id($record['owned_service_id'] ?? null) === null
            || ($record['billing_status'] ?? null) !== 'trialing'
            || ($record['subscription_status'] ?? null) !== 'trialing'
            || !array_key_exists('parent_hold_service_id', $record) || $record['parent_hold_service_id'] !== null
            || !array_key_exists('suspension_reason', $record) || !in_array($record['suspension_reason'], [null, ''], true)) {
            return $base;
        }
        $queuedAt = $record['provisioning_queued_at'] ?? null;
        $jobId = PlatformSuperAdmin::id($record['provisioning_job_id'] ?? null);
        if ($queuedAt === null && $jobId === null && $record['status'] === 'pending'
            && ($record['service_status'] ?? null) === 'trial_pending') {
            return array_replace($base, ['state' => 'not_started', 'label' => 'Website setup has not started',
                'detail' => 'Request setup once when you are ready. Your trial started when you accepted its terms.']);
        }
        if (!is_string($queuedAt) || $queuedAt < $terms['trial_starts_at'] || $queuedAt > $record['database_now']
            || $jobId === null || PlatformSuperAdmin::id($record['recorded_job_id'] ?? null) !== $jobId
            || ($record['recorded_job_type'] ?? null) !== 'service.provision' || $record['status'] !== 'active') {
            return $base;
        }
        $payload = ['service_id' => (int)$record['owned_service_id'], 'expected_customer_id' => (int)$record['customer_id'],
            'trial_terms_sha256' => $terms['terms_sha256']];
        if (($record['recorded_job_payload'] ?? null) !== json_encode($payload, JSON_THROW_ON_ERROR)) { return $base; }
        $base['queued_at'] = $queuedAt;
        return match ($record['recorded_job_status'] ?? null) {
            'queued' => array_replace($base, ['state' => 'queued', 'label' => 'Website setup requested',
                'detail' => 'Your request is recorded. Refresh this page to check progress; no second setup request is needed.']),
            'running' => array_replace($base, ['state' => 'running', 'label' => 'Website setup in progress',
                'detail' => 'Setup is being checked. Keep the recorded request; do not submit a replacement.']),
            'completed' => array_replace($base, ['state' => 'prepared', 'label' => 'Setup request processed',
                'detail' => 'Setup processing is recorded. Website availability depends on separate domain and activation checks.']),
            'failed' => array_replace($base, ['state' => 'failed', 'label' => 'Website setup needs operator review',
                'detail' => 'The recorded setup did not finish. Contact support with your trial dates; do not create a second setup request.']),
            default => $base,
        };
    }

    /**
     * Only safe labels for known lifecycle events. Never render a worker error or
     * raw event message. The cursor is scoped to this owned service, not a global ID.
     * @return array{events:list<array{label:string,at:string}>,next:?int}
     */
    private function history(int $customerId, int $planId, int $serviceId, ?int $before): array
    {
        if ($serviceId < 1) { return ['events' => [], 'next' => null]; }
        $pdo = $this->app->db()->pdo();
        if ($before !== null) {
            $cursor = $pdo->prepare('SELECT ev.id FROM service_events ev
                JOIN services s ON s.id=ev.service_id AND s.customer_id=? AND s.plan_id=?
                WHERE ev.service_id=? AND ev.id=?');
            $cursor->execute([$customerId, $planId, $serviceId, $before]);
            if ($cursor->fetchColumn() === false) { throw new RuntimeException('Open the current trial history.'); }
        }
        $names = array_keys(self::EVENTS);
        $placeholders = implode(',', array_fill(0, count($names), '?'));
        $query = $pdo->prepare('SELECT ev.id,ev.event_type,ev.created_at FROM service_events ev
            JOIN services s ON s.id=ev.service_id AND s.customer_id=? AND s.plan_id=?
            WHERE ev.service_id=? AND ev.event_type IN ('.$placeholders.')'.($before === null ? '' : ' AND ev.id<?').'
            ORDER BY ev.id DESC LIMIT 26');
        $values = [$customerId, $planId, $serviceId, ...$names];
        if ($before !== null) { $values[] = $before; }
        $query->execute($values);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $more = count($rows) > 25;
        $rows = array_slice($rows, 0, 25);
        $events = [];
        foreach ($rows as $row) {
            $events[] = ['label' => self::EVENTS[$row['event_type']], 'at' => (string)$row['created_at']];
        }
        return ['events' => $events, 'next' => $more ? (int)$rows[count($rows)-1]['id'] : null];
    }
}
