<?php
declare(strict_types=1);

use App\Services\TrialProgress;

$terms = ['trial_starts_at' => '2026-12-01 12:00:00', 'trial_ends_at' => '2026-12-15 12:00:00',
    'terms_sha256' => str_repeat('a', 64)];
$pending = static fn(): array => [
    'status' => 'pending', 'customer_id' => 2, 'owned_service_id' => 7,
    'service_status' => 'trial_pending', 'billing_status' => 'trialing',
    'subscription_status' => 'trialing', 'parent_hold_service_id' => null,
    'suspension_reason' => null, 'database_now' => '2026-12-02 12:00:00',
    'provisioning_queued_at' => null, 'provisioning_job_id' => null,
];
$queued = static fn(string $status): array => array_replace($pending(), [
    'status' => 'active', 'service_status' => 'queued',
    'provisioning_queued_at' => '2026-12-02 11:00:00', 'provisioning_job_id' => 9,
    'recorded_job_id' => 9, 'recorded_job_type' => 'service.provision', 'recorded_job_status' => $status,
    'recorded_job_payload' => json_encode(['service_id' => 7, 'expected_customer_id' => 2,
        'trial_terms_sha256' => $terms['terms_sha256']], JSON_THROW_ON_ERROR),
]);

return [
    'Trial setup observations require readiness separately and never claim runtime authority' => static function() use ($pending, $terms): void {
        $row = $pending();
        $result = TrialProgress::summarize($row, $terms);
        test_assert_same('not_started', $result['state']);
        test_assert_same(false, $result['can_request_setup']);
        test_assert_same(null, $result['queued_at']);
        test_assert_same($pending(), $row);
        test_assert_true(str_contains($result['detail'], 'accepted'));
        test_assert_true(!str_contains($result['detail'], 'live'));
    },
    'Trial setup summaries distinguish request running completion and failed states without leaking worker errors' => static function() use ($queued, $terms): void {
        foreach (['queued' => 'queued', 'running' => 'running', 'completed' => 'prepared', 'failed' => 'failed'] as $jobStatus => $state) {
            $row = $queued($jobStatus);
            $row['last_error'] = '/root/secret.env database password sensitive';
            $result = TrialProgress::summarize($row, $terms);
            test_assert_same($state, $result['state']);
            test_assert_same(false, $result['can_request_setup']);
            test_assert_same('2026-12-02 11:00:00', $result['queued_at']);
            test_assert_same(['state', 'label', 'detail', 'can_request_setup', 'queued_at'], array_keys($result));
            test_assert_true(!str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'secret'));
        }
        $done = TrialProgress::summarize($queued('completed'), $terms);
        test_assert_true(str_contains($done['detail'], 'separate domain and activation'));
        test_assert_same('review_required', TrialProgress::summarize($queued('cancelled_by_unknown_worker'), $terms)['state']);
    },
    'Trial status observes UTC expiry exactly and never restarts the clock after setup' => static function() use ($pending, $queued, $terms): void {
        foreach ([$pending(), $queued('queued'), $queued('completed')] as $row) {
            $early = array_replace($row, ['database_now' => '2026-12-01 11:59:59']);
            test_assert_same('review_required', TrialProgress::summarize($early, $terms)['state']);
            $lastSecond = array_replace($row, ['database_now' => '2026-12-15 11:59:59']);
            test_assert_true(TrialProgress::summarize($lastSecond, $terms)['state'] !== 'ended');
            $ended = array_replace($row, ['database_now' => '2026-12-15 12:00:00']);
            $result = TrialProgress::summarize($ended, $terms);
            test_assert_same('ended', $result['state']);
            test_assert_same(false, $result['can_request_setup']);
        }
    },
    'Trial display gives cancellation and paid conversion priority over historic setup jobs' => static function() use ($queued, $terms): void {
        $canceled = TrialProgress::summarize(array_replace($queued('running'), ['status' => 'canceled']), $terms);
        test_assert_same('canceled', $canceled['state']);
        test_assert_true(str_contains($canceled['detail'], 'cleanup'));
        test_assert_same(null, $canceled['queued_at']);
        $paid = TrialProgress::summarize(array_replace($queued('completed'), ['status' => 'converted']), $terms);
        test_assert_same('converted', $paid['state']);
        test_assert_true(str_contains($paid['detail'], 'does not confirm payment'));
        test_assert_same(false, $paid['can_request_setup']);
    },
    'Trial setup refuses invented bindings missing jobs changed contracts and partial queue provenance' => static function() use ($queued, $terms): void {
        $row = $queued('queued');
        $changes = ['owned_service_id' => null, 'billing_status' => 'paid', 'subscription_status' => 'active',
            'parent_hold_service_id' => 4, 'suspension_reason' => 'manual hold', 'provisioning_queued_at' => null,
            'provisioning_job_id' => null, 'recorded_job_id' => 10, 'recorded_job_type' => 'service.reactivate',
            'recorded_job_payload' => '{"service_id":7,"expected_customer_id":999}', 'status' => 'pending'];
        foreach ($changes as $key => $value) {
            $result = TrialProgress::summarize(array_replace($row, [$key => $value]), $terms);
            test_assert_same('review_required', $result['state'], 'Accepted changed '.$key);
            test_assert_same(false, $result['can_request_setup']);
        }
        foreach (['2026-12-01 11:59:59', '2026-12-03 12:00:00'] as $badQueueTime) {
            test_assert_same('review_required', TrialProgress::summarize(array_replace($row,
                ['provisioning_queued_at' => $badQueueTime]), $terms)['state']);
        }
        foreach (['trial_terms_sha256', 'expected_customer_id', 'service_id'] as $key) {
            $payload = json_decode($row['recorded_job_payload'], true, 16, JSON_THROW_ON_ERROR);
            $payload[$key] = $key === 'trial_terms_sha256' ? str_repeat('b', 64) : 999;
            $bad = array_replace($row, ['recorded_job_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
            test_assert_same('review_required', TrialProgress::summarize($bad, $terms)['state']);
        }
    },
    'Missing trial history fields and partial setup markers cannot become an actionable status' => static function() use ($pending, $terms): void {
        foreach (['database_now', 'owned_service_id', 'billing_status', 'subscription_status', 'parent_hold_service_id', 'suspension_reason'] as $missing) {
            $row = $pending(); unset($row[$missing]);
            test_assert_same('review_required', TrialProgress::summarize($row, $terms)['state']);
        }
        foreach ([['provisioning_job_id' => 9], ['provisioning_queued_at' => '2026-12-02 11:00:00'],
            ['service_status' => 'active'], ['status' => 'active']] as $partial) {
            test_assert_same('review_required', TrialProgress::summarize(array_replace($pending(), $partial), $terms)['state']);
        }
    },
];
