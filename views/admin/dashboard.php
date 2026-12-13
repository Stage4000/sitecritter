<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/dashboard' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$action, $alert, $alerts, $amount, $destination] = $scope('action', 'alert', 'alerts', 'amount', 'destination');
    [$group, $groupMetrics, $job, $jobs, $key] = $scope('group', 'groupMetrics', 'job', 'jobs', 'key');
    [$label, $largestMonth, $metrics, $month, $paymentHistory] = $scope('label', 'largestMonth', 'metrics', 'month', 'paymentHistory');
    [$primaryMetrics, $secondaryMetrics, $websiteLaunchCounts] = $scope('primaryMetrics', 'secondaryMetrics', 'websiteLaunchCounts');
}
?><?php
$primaryMetrics = [
    ['customers', 'Customers', '/admin/customers', 'View customers'],
    ['services', 'Services', '/admin/services', 'Manage services'],
    ['queued_jobs', 'Active jobs', '/admin/jobs', 'Review jobs'],
    ['open_operator_alerts', 'Open operator alerts', '/admin/alerts?state=open', 'Review open alerts'],
];
$secondaryMetrics = [
    'Billing' => [
        'subscriptions' => 'Active subscriptions',
        'unpaid_invoices' => 'Unpaid invoices',
        'overdue_invoices' => 'Overdue invoices',
    ],
    'Domains and HTTPS' => [
        'pending_domains' => 'Pending domains',
        'expiring_registered_domains' => 'Domain expiry records to review',
        'expiring_certificates' => 'Expiring certificates (30d)',
        'incomplete_certificate_dates' => 'Certificate dates to verify',
    ],
    'Email and delivery' => [
        'mailboxes' => 'Mailboxes',
        'failed_mailboxes' => 'Failed mailboxes',
        'queued_notifications' => 'Queued notifications',
        'failed_notifications' => 'Failed notifications',
        'unconfirmed_notifications' => 'Unconfirmed notifications',
    ],
];
?>
<link rel="stylesheet" href="/assets/admin-overview.css">
<div class="container py-4 site-admin site-admin-overview">
    <header class="site-module-header site-admin-overview-header">
        <div>
            <p class="site-module-eyebrow">Administration</p>
            <h1>Admin dashboard</h1>
            <nav class="admin-overview-jumps" aria-label="Jump to dashboard section">
                <a href="#admin-operator-alerts">Alerts</a>
                <a href="#admin-recent-jobs">Jobs</a>
                <a href="#admin-platform-details">Platform details</a>
                <?php if (($paymentHistory ?? null) !== null): ?>
                    <a href="#admin-payment-history">Payments</a>
                <?php endif; ?>
            </nav>
        </div>
        <nav class="site-module-actions" aria-label="Admin quick actions">
            <a class="btn btn-outline-primary" href="/admin/support">Support inbox</a>
            <a class="btn btn-outline-secondary" href="/admin/staff">Admin staff</a>
        </nav>
    </header>

    <?php
    $launchCounts = $websiteLaunchCounts ?? null;
    $launchRows = [
        'failed' => 'Setup needs attention',
        'verification' => 'Awaiting verification',
        'preparing' => 'Preparing hosting',
        'payment' => 'Awaiting payment',
    ];
    $launchMessage = match (true) {
        $launchCounts === null => 'Launch counts are unavailable. Open a queue to review its records.',
        $launchCounts['failed'] > 0 => 'Start with setup failures. Open a website to inspect its last recorded step.',
        $launchCounts['verification'] > 0 => 'Hosting is prepared for sites awaiting verification. Check public access before sharing an address.',
        $launchCounts['preparing'] > 0 => 'Hosting work is in progress. Follow the setup steps on each website.',
        $launchCounts['payment'] > 0 => 'Check the invoice on each website waiting for payment.',
        default => 'No websites are waiting in these launch queues.',
    };
    ?>
    <section class="admin-launch" aria-labelledby="admin-launch-title">
        <div class="admin-launch-intro">
            <div>
                <h2 id="admin-launch-title">Website launches</h2>
                <p><?= e($launchMessage) ?></p>
            </div>
            <img src="/assets/scenes/sitecritter-statistics-guide-v1-512.webp" alt="" width="144" height="96">
        </div>
        <ul class="admin-launch-queues" role="list">
            <?php foreach ($launchRows as $stage => $stageLabel): ?>
                <li>
                    <a href="/admin/services?launch_stage=<?= e($stage) ?>"<?= $stage === 'failed' && !empty($launchCounts[$stage]) ? ' class="admin-launch-failed"' : '' ?>>
                        <span><?= e($stageLabel) ?></span>
                        <?php if ($launchCounts !== null): ?>
                            <strong><?= e((string) $launchCounts[$stage]) ?></strong>
                        <?php endif; ?>
                        <span aria-hidden="true">→</span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="admin-launch-note">Counts use saved service records. They don’t check whether a website is live.</p>
    </section>

    <section class="site-admin-metrics mb-4" aria-label="Platform summary">
        <?php foreach ($primaryMetrics as [$key, $label, $destination, $action]): ?>
            <a class="card metric-card" href="<?= e($destination) ?>">
                <div class="card-body">
                    <span class="site-admin-metric-label d-block small mb-2"><?= e($label) ?></span>
                    <strong class="d-block display-6 fw-bold mb-2"><?= e((string) $metrics[$key]) ?></strong>
                    <span class="site-admin-metric-action small fw-semibold"><?= e($action) ?> <span aria-hidden="true">→</span></span>
                </div>
            </a>
        <?php endforeach; ?>
    </section>

    <div class="site-admin-attention mb-4">
        <section class="card table-card" id="admin-operator-alerts" aria-labelledby="admin-alerts-title" tabindex="-1">
            <div class="card-body">
                <h2 class="h5 mb-2" id="admin-alerts-title">Recent operator alerts</h2>
                <p class="small text-muted mb-3">Review recorded incidents, open the related job, and acknowledge an alert after checking it.</p>
                <a class="btn btn-outline-secondary mb-3" href="/admin/alerts">Open the alert queue</a>
                <div class="vstack gap-3">
                    <?php if (empty($alerts)): ?>
                        <div class="border rounded p-3">
                            <h3 class="h6 mb-1">No operator alerts are currently recorded.</h3>
                            <p class="small text-muted mb-0">New operational alerts appear here for review.</p>
                        </div>
                    <?php endif; ?>
                    <?php foreach (($alerts ?? []) as $alert): ?>
                        <article class="border rounded p-3 bg-white">
                            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                                <div>
                                    <h3 class="h6 mb-1"><?= e((string) $alert['title']) ?></h3>
                                    <p class="small text-muted mb-0">Source <?= e((string) $alert['source']) ?> / severity <?= e((string) $alert['severity']) ?></p>
                                </div>
                                <span class="<?= e(status_class((string) $alert['status'])) ?>"><?= e((string) $alert['status']) ?></span>
                            </div>
                            <p class="small mb-2"><?= e((string) $alert['message']) ?></p>
                            <p class="small text-muted mb-2">
                                Created <?= e((string) $alert['created_at']) ?>
                                <?php if (!empty($alert['job_id'])): ?>
                                    / <a href="/admin/jobs/<?= e((string) $alert['job_id']) ?>">Job #<?= e((string) $alert['job_id']) ?></a>
                                <?php endif; ?>
                            </p>
                            <?php if ((string) $alert['status'] === 'open'): ?>
                                <a class="btn btn-outline-secondary btn-sm" href="/admin/alerts/<?= e((string) $alert['id']) ?>">Review alert #<?= e((string) $alert['id']) ?></a>
                            <?php else: ?>
                                <p class="small text-muted mb-0">Acknowledged <?= e((string) ($alert['acknowledged_at'] ?? '')) ?> by <?= e((string) ($alert['acknowledged_by_name'] ?? 'unknown')) ?></p>
                                <a class="btn btn-outline-secondary btn-sm mt-2" href="/admin/alerts/<?= e((string) $alert['id']) ?>">View current triage</a>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="card table-card" id="admin-recent-jobs" aria-labelledby="admin-jobs-title" tabindex="-1">
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
                    <h2 class="h5 mb-0" id="admin-jobs-title">Recent jobs</h2>
                    <a href="/admin/jobs">View all jobs</a>
                </div>
                <?php if (empty($jobs)): ?>
                    <div class="border rounded p-3">
                        <h3 class="h6 mb-1">No recent jobs to show</h3>
                        <p class="small text-muted mb-0">Queued setup and maintenance work will appear here. Open Jobs to review the full record.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Recent jobs table">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">Job</th><th scope="col">Task</th><th scope="col">Status</th><th scope="col">Attempts</th><th scope="col">Updated</th></tr></thead>
                            <tbody>
                                <?php foreach ($jobs as $job): ?>
                                    <tr>
                                        <th scope="row"><a href="/admin/jobs/<?= e((string) $job['id']) ?>">Job #<?= e((string) $job['id']) ?></a></th>
                                        <td><?= e(ucfirst(str_replace(['.', '_'], ' ', (string) $job['type']))) ?></td>
                                        <td><span class="<?= e(status_class($job['status'])) ?>"><?= e($job['status']) ?></span></td>
                                        <td><?= e((string) $job['attempts']) ?></td>
                                        <td><?= e((string) $job['updated_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <section class="site-admin-secondary-metrics mb-4" id="admin-platform-details" aria-labelledby="admin-platform-details-title" tabindex="-1">
        <h2 class="h5 mb-3" id="admin-platform-details-title">Platform details</h2>
        <div class="row g-3">
            <?php foreach ($secondaryMetrics as $group => $groupMetrics): ?>
                <div class="col-lg-4">
                    <div class="card h-100"><div class="card-body">
                        <h3 class="h6 mb-3"><?= e($group) ?></h3>
                        <?php if ($group === 'Email and delivery'): ?>
                            <a class="d-inline-flex align-items-center small mb-3" style="min-height:44px" href="/admin/mail/failed-mailboxes">Review failed mailboxes</a>
                        <?php endif; ?>
                        <dl class="mb-0">
                            <?php foreach ($groupMetrics as $key => $label): ?>
                                <div class="d-flex justify-content-between align-items-baseline gap-3 mb-2">
                                    <dt class="small fw-normal text-muted">
                                        <?php if ($key === 'expiring_registered_domains'): ?>
                                            <a href="/admin/domains/expiring"><?= e($label) ?></a>
                                        <?php elseif ($key === 'expiring_certificates'): ?>
                                            <a href="/admin/certificates/expiring"><?= e($label) ?></a>
                                        <?php elseif ($key === 'incomplete_certificate_dates'): ?>
                                            <a href="/admin/certificates/expiring?view=incomplete-dates"><?= e($label) ?></a>
                                        <?php else: ?>
                                            <?= e($label) ?>
                                        <?php endif; ?>
                                    </dt>
                                    <dd class="fw-semibold mb-0"><?= e((string) $metrics[$key]) ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    </div></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if (($paymentHistory ?? null) !== null): ?>
        <section class="card table-card mb-4" id="admin-payment-history" aria-labelledby="admin-payment-history-title" tabindex="-1">
            <div class="card-body">
                <h2 id="admin-payment-history-title" class="h5 mb-2">Recorded Stripe payments (USD)</h2>
                <p class="text-muted small">Gross USD invoice payments recorded by SiteCritter in the last six billing-calendar months. The current month is partial. Excludes test, unclassified, and inconsistent payment records; does not account for refunds, disputes, fees, or payouts.</p>
                <?php if (!$paymentHistory['available']): ?>
                    <p class="mb-0">Payment history is temporarily unavailable.</p>
                <?php elseif (max(array_column($paymentHistory['rows'], 'payment_count')) === 0): ?>
                    <p class="mb-0">No eligible payments were recorded for this period.</p>
                <?php else: ?>
                    <?php $largestMonth = max(array_column($paymentHistory['rows'], 'amount_cents')); ?>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Recorded Stripe payments table">
                        <table class="table table-sm align-middle mb-0">
                            <caption class="visually-hidden">Monthly recorded Stripe payments in USD</caption>
                            <thead><tr><th scope="col">Recorded month</th><th scope="col">Payments</th><th scope="col">Gross amount</th></tr></thead>
                            <tbody>
                            <?php foreach ($paymentHistory['rows'] as $month): ?>
                                <?php $amount = $month['amount_cents']; ?>
                                <tr>
                                    <th scope="row"><time datetime="<?= e($month['month']) ?>"><?= e($month['label']) ?></time></th>
                                    <td><?= e((string) $month['payment_count']) ?></td>
                                    <td>
                                        <span class="d-inline-block text-nowrap me-2"><?= e((string) intdiv($amount, 100) . '.' . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT)) ?></span>
                                        <meter class="align-middle" min="0" max="<?= e((string) $largestMonth) ?>" value="<?= e((string) $amount) ?>" aria-hidden="true"></meter>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <details class="site-admin-automation card">
        <summary class="p-4">
            <span class="d-block fw-semibold">Advanced operations</span>
            <span class="d-block small text-muted mt-1">Run automation or reconciliation manually</span>
        </summary>
        <div class="card-body pt-0">
            <p class="text-muted">These controls queue billing, domain, certificate, or mailbox maintenance. Review the task before starting it, then check <a href="/admin/jobs">Jobs</a> for its result.</p>
    <div class="card table-card mb-4">
        <div class="card-body">
            <h3 class="h5 mb-3">Billing automation</h3>
            <div class="row g-3">
                <div class="col-md-6">
                    <form method="post" action="/admin/billing/renewals/run">
                        <?= csrf_input() ?>
                        <div class="border rounded p-3 bg-white h-100">
                            <div class="fw-semibold mb-2">Run renewal sweep</div>
                            <div class="small text-muted mb-3">Generate renewal invoices for subscriptions whose next billing date has arrived.</div>
                            <button class="btn btn-outline-primary w-100" type="submit">Queue renewal sweep</button>
                        </div>
                    </form>
                </div>
                <div class="col-md-6">
                    <form method="post" action="/admin/billing/collections/run">
                        <?= csrf_input() ?>
                        <div class="border rounded p-3 bg-white h-100">
                            <div class="fw-semibold mb-2">Run collections sweep</div>
                            <div class="small text-muted mb-3">Mark unpaid invoices overdue and queue billing suspensions after the configured grace period.</div>
                            <button class="btn btn-outline-danger w-100" type="submit">Queue collections sweep</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card table-card mb-4">
        <div class="card-body">
            <h3 class="h5 mb-3">Domain automation</h3>
            <div class="row g-3">
                <div class="col-md-6">
                    <form method="post" action="/admin/domains/delegation/run">
                        <?= csrf_input() ?>
                        <div class="border rounded p-3 bg-white h-100">
                            <div class="fw-semibold mb-2">Run delegation sweep</div>
                            <div class="small text-muted mb-3">Check pending domains until platform nameserver delegation is detected and activation can continue.</div>
                            <button class="btn btn-outline-primary w-100" type="submit">Queue delegation sweep</button>
                        </div>
                    </form>
                </div>
                <div class="col-md-6">
                    <form method="post" action="/admin/domains/registrar-sync/run">
                        <?= csrf_input() ?>
                        <div class="border rounded p-3 bg-white h-100">
                            <div class="fw-semibold mb-2">Run registrar sync sweep</div>
                            <div class="small text-muted mb-3">Sync registrar-managed domain expiry and status state into the platform domain records.</div>
                            <button class="btn btn-outline-secondary w-100" type="submit">Queue registrar sync sweep</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card table-card mb-4">
        <div class="card-body">
            <h3 class="h5 mb-3">SSL automation</h3>
            <form method="post" action="/admin/ssl/renewals/run">
                <?= csrf_input() ?>
                <div class="border rounded p-3 bg-white">
                    <div class="fw-semibold mb-2">Run certificate renewal sweep</div>
                    <div class="small text-muted mb-3">Queue renewals for active certificates that are inside the configured renewal window.</div>
                    <button class="btn btn-outline-primary" type="submit">Queue SSL renewal sweep</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card table-card mb-4">
        <div class="card-body">
            <h3 class="h5 mb-3">Platform reconciliation</h3>
            <div class="row g-3">
                <div class="col-md-6">
                    <form method="post" action="/admin/dns/reconcile/run">
                        <?= csrf_input() ?>
                        <div class="border rounded p-3 bg-white h-100">
                            <div class="fw-semibold mb-2">Run DNS reconciliation</div>
                            <div class="small text-muted mb-3">Restore missing managed records for platform-owned zones and attached domains.</div>
                            <button class="btn btn-outline-primary w-100" type="submit">Queue DNS reconciliation</button>
                        </div>
                    </form>
                </div>
                <div class="col-md-6">
                    <form method="post" action="/admin/mail/reconcile/run">
                        <?= csrf_input() ?>
                        <div class="border rounded p-3 bg-white h-100">
                            <div class="fw-semibold mb-2">Run mailbox reconciliation</div>
                            <div class="small text-muted mb-3">Verify mailbox storage still exists on disk and rewrite platform metadata where needed.</div>
                            <button class="btn btn-outline-secondary w-100" type="submit">Queue mailbox reconciliation</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

        </div>
    </details>
</div>
