<?php

declare(strict_types=1);

function admin_dashboard_polish_render(array $records = []): string
{
    $keys = ['customers', 'services', 'unpaid_invoices', 'overdue_invoices', 'queued_jobs', 'mailboxes',
        'subscriptions', 'pending_domains', 'expiring_registered_domains', 'failed_mailboxes', 'queued_notifications',
        'failed_notifications', 'unconfirmed_notifications', 'expiring_certificates', 'incomplete_certificate_dates', 'open_operator_alerts'];
    $metrics = array_combine($keys, range(1, count($keys)));
    $jobs = $records['jobs'] ?? [];
    $alerts = $records['alerts'] ?? [];
    $paymentHistory = $records['paymentHistory'] ?? null;
    $websiteLaunchCounts = $records['websiteLaunchCounts'] ?? null;
    $priorSession = $_SESSION ?? null;
    $_SESSION ??= [];
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/admin/dashboard.php';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
        if ($priorSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $priorSession;
        }
    }
}

return [
    'website launch queues distinguish unreadable, idle and actionable states in priority order' => static function (): void {
        $html = admin_dashboard_polish_render();
        test_assert_true(str_contains($html, 'Launch counts are unavailable'));
        test_assert_true(!str_contains($html, 'href="#admin-payment-history"'));
        test_assert_same(4, substr_count($html, 'href="/admin/services?launch_stage='));
        $counts = ['payment' => 0, 'preparing' => 0, 'verification' => 0, 'failed' => 0];
        $html = admin_dashboard_polish_render(['websiteLaunchCounts' => $counts]);
        test_assert_true(str_contains($html, 'No websites are waiting'));
        test_assert_true(!str_contains($html, 'class="admin-launch-failed"'));
        foreach (['payment' => 'Check the invoice', 'preparing' => 'Hosting work is in progress',
            'verification' => 'Check public access', 'failed' => 'Start with setup failures'] as $stage => $message) {
            $counts[$stage] = 1;
            $html = admin_dashboard_polish_render(['websiteLaunchCounts' => $counts]);
            test_assert_true(str_contains($html, $message));
        }
        test_assert_true(str_contains($html, 'class="admin-launch-failed"'));
    },
    'admin overview has four actionable summaries while preserving every recorded metric' => static function (): void {
        $html = admin_dashboard_polish_render();
        test_assert_same(1, preg_match('/<section class="site-admin-metrics[^>]*>(.*?)<\/section>/s', $html, $summary));
        test_assert_same(4, substr_count($summary[1], 'class="card metric-card"'));
        foreach (['/admin/customers', '/admin/services', '/admin/jobs', '/admin/alerts?state=open'] as $destination) {
            test_assert_true(str_contains($summary[1], 'href="' . $destination . '"'));
        }
        test_assert_true(str_contains($summary[1], 'Active jobs'));
        test_assert_true(str_contains($html, 'href="/admin/mail/failed-mailboxes"'));
        test_assert_true(str_contains($html, 'href="/admin/domains/expiring"'));
        foreach (['Billing', 'Domains and HTTPS', 'Email and delivery', 'Unpaid invoices', 'Overdue invoices',
            'Active subscriptions', 'Pending domains', 'Domain expiry records to review', 'Expiring certificates', 'Certificate dates to verify',
            'Mailboxes', 'Failed mailboxes', 'Queued notifications', 'Failed notifications', 'Unconfirmed notifications'] as $label) {
            test_assert_true(str_contains($html, $label), $label);
        }
        test_assert_true(str_contains($html, 'href="/admin/certificates/expiring?view=incomplete-dates"'));
        test_assert_same(12, preg_match_all('/<dd class="fw-semibold mb-0">[0-9]+<\/dd>/', $html));
        test_assert_true(!str_contains($html, 'Phase 1'));
    },
    'recorded attention and jobs precede platform details and all manual automation is collapsed' => static function (): void {
        $html = admin_dashboard_polish_render();
        $attention = strpos($html, 'id="admin-alerts-title"');
        $jobs = strpos($html, 'id="admin-jobs-title"');
        $secondary = strpos($html, 'id="admin-platform-details-title"');
        $automation = strpos($html, '<details class="site-admin-automation card">');
        test_assert_true(is_int($attention) && is_int($jobs) && is_int($secondary) && is_int($automation));
        test_assert_true($attention < $secondary && $jobs < $secondary && $secondary < $automation);
        test_assert_same(1, preg_match('/<details class="site-admin-automation card">(.*?)<\/details>/s', $html, $advanced));
        $actions = ['/admin/billing/renewals/run', '/admin/billing/collections/run', '/admin/domains/delegation/run',
            '/admin/domains/registrar-sync/run', '/admin/ssl/renewals/run', '/admin/dns/reconcile/run', '/admin/mail/reconcile/run'];
        foreach ($actions as $action) {
            test_assert_true(str_contains($advanced[1], 'method="post" action="' . $action . '"'), $action);
            test_assert_true(!str_contains(substr($html, 0, $automation), 'action="' . $action . '"'));
        }
        test_assert_same(7, substr_count($advanced[1], 'name="_csrf"'));
    },
    'recorded alerts retain acknowledgement dates and job links while withholding raw diagnostics' => static function (): void {
        $base = ['sourceLabel' => 'Job processing', 'severity' => 'warning', 'message' => 'PRIVATE diagnostic',
            'createdAt' => '2026-12-03 09:00:00', 'jobId' => 71, 'jobAvailable' => true, 'jobLabel' => 'Service setup'];
        $html = admin_dashboard_polish_render(['alerts' => [
            $base + ['id' => 21, 'summary' => '<script>open</script>', 'title' => 'PRIVATE title', 'status' => 'open',
                'acknowledgedAt' => null],
            $base + ['id' => 22, 'summary' => 'Review recorded setup', 'status' => 'acknowledged',
                'acknowledgedAt' => '2026-12-03 09:10:00', 'acknowledged_by_name' => 'Recorded operator'],
        ]]);
        test_assert_true(str_contains($html, '&lt;script&gt;open&lt;/script&gt;'));
        test_assert_true(!str_contains($html, '<script>open</script>'));
        test_assert_true(str_contains($html, 'href="/admin/alerts"'));
        test_assert_true(str_contains($html, 'href="/admin/alerts/21"'));
        test_assert_true(str_contains($html, 'href="/admin/alerts/22"'));
        test_assert_true(!str_contains($html, 'action="/admin/alerts/21/acknowledge"'));
        test_assert_true(!str_contains($html, 'action="/admin/alerts/22/acknowledge"'));
        test_assert_true(str_contains($html, 'href="/admin/jobs/71"'));
        test_assert_true(str_contains($html, 'First acknowledged Dec 3, 2026 · 09:10:00 UTC'));
        test_assert_true(!str_contains($html, 'Recorded operator'));
        test_assert_true(!str_contains($html, 'PRIVATE'));
    },
    'recent failures link to the filtered job queue without implying a platform total' => static function (): void {
        $base = ['type' => 'apply.policy', 'attempts' => 1, 'updated_at' => '2026-12-03 09:00:00'];
        $rows = [$base + ['id' => 86, 'status' => 'running']];
        test_assert_true(!str_contains(admin_dashboard_polish_render(['jobs' => $rows]), '?job_status=failed'));
        $rows[] = $base + ['id' => 85, 'status' => 'failed'];
        $rows[] = $base + ['id' => 84, 'status' => 'failed'];
        $html = admin_dashboard_polish_render(['jobs' => $rows]);
        test_assert_true(str_contains($html, '2 failed jobs in this list'));
        test_assert_same(1, substr_count($html, 'href="/admin/jobs?job_status=failed"'));
        test_assert_same(3, substr_count($html, '1 attempt<'));
        test_assert_true(strpos($html, 'Job #86') < strpos($html, 'Job #85'));
    },
    'recent jobs expose an explicit record link and empty work has a useful state' => static function (): void {
        $empty = admin_dashboard_polish_render();
        test_assert_true(str_contains($empty, 'No recent jobs to show'));
        test_assert_true(str_contains($empty, 'No operator alerts are currently recorded.'));
        test_assert_true(str_contains($empty, 'href="/admin/jobs">View all jobs'));
        $html = admin_dashboard_polish_render(['jobs' => [[
            'id' => 71, 'type' => 'service.provision', 'status' => 'queued', 'attempts' => 0, 'updated_at' => '2026-12-03 09:00:00',
        ]]]);
        test_assert_true(str_contains($html, 'href="/admin/jobs/71">Job #71</a>'));
        test_assert_true(str_contains($html, 'Service setup'));
        test_assert_true(!str_contains($html, 'No recent jobs to show'));
    },
];
