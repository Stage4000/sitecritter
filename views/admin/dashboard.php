<div class="container py-4 site-admin">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Admin dashboard</h1>
            <p class="text-muted mb-0">Operational overview for the Phase 1 foundation.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-primary" href="/admin/support">Support inbox</a>
            <a class="btn btn-outline-secondary" href="/admin/staff">Admin staff</a>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Customers</div><div class="display-6 fw-bold"><?= e((string) $metrics['customers']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Services</div><div class="display-6 fw-bold"><?= e((string) $metrics['services']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Unpaid invoices</div><div class="display-6 fw-bold"><?= e((string) $metrics['unpaid_invoices']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Overdue invoices</div><div class="display-6 fw-bold"><?= e((string) $metrics['overdue_invoices']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Queued jobs</div><div class="display-6 fw-bold"><?= e((string) $metrics['queued_jobs']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Mailboxes</div><div class="display-6 fw-bold"><?= e((string) $metrics['mailboxes']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Active subscriptions</div><div class="display-6 fw-bold"><?= e((string) $metrics['subscriptions']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Pending domains</div><div class="display-6 fw-bold"><?= e((string) $metrics['pending_domains']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Expiring domains (30d)</div><div class="display-6 fw-bold"><?= e((string) $metrics['expiring_registered_domains']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Failed mailboxes</div><div class="display-6 fw-bold"><?= e((string) $metrics['failed_mailboxes']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Queued notifications</div><div class="display-6 fw-bold"><?= e((string) $metrics['queued_notifications']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Failed notifications</div><div class="display-6 fw-bold"><?= e((string) $metrics['failed_notifications']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Unconfirmed notifications</div><div class="display-6 fw-bold"><?= e((string) $metrics['unconfirmed_notifications']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Expiring certificates</div><div class="display-6 fw-bold"><?= e((string) $metrics['expiring_certificates']) ?></div></div></div>
        </div>
        <div class="col-md-6 col-xl">
            <div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Open operator alerts</div><div class="display-6 fw-bold"><?= e((string) $metrics['open_operator_alerts']) ?></div></div></div>
        </div>
    </div>

    <?php if (($paymentHistory ?? null) !== null): ?>
        <section class="card table-card mb-4" aria-labelledby="admin-payment-history-title">
            <div class="card-body">
                <h2 id="admin-payment-history-title" class="h5 mb-2">Recorded Stripe payments (USD)</h2>
                <p class="text-muted small">Gross USD invoice payments recorded by SiteCritter in the last six billing-calendar months. The current month is partial. Excludes test and unclassified sessions; does not account for refunds, disputes, fees, or payouts.</p>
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

    <div class="card table-card mb-4">
        <div class="card-body">
            <h2 class="h5 mb-3">Billing automation</h2>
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
            <h2 class="h5 mb-3">Domain automation</h2>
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
            <h2 class="h5 mb-3">SSL automation</h2>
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
            <h2 class="h5 mb-3">Platform reconciliation</h2>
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

    <div class="card table-card">
        <div class="card-body">
            <h2 class="h5 mb-3">Recent jobs</h2>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Recent jobs table">
                <table class="table align-middle mb-0">
                    <thead><tr><th>ID</th><th>Type</th><th>Status</th><th>Attempts</th><th>Updated</th></tr></thead>
                    <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td><?= e((string) $job['id']) ?></td>
                                <td><?= e($job['type']) ?></td>
                                <td><span class="<?= e(status_class($job['status'])) ?>"><?= e($job['status']) ?></span></td>
                                <td><?= e((string) $job['attempts']) ?></td>
                                <td><?= e((string) $job['updated_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card table-card mt-4">
        <div class="card-body">
            <h2 class="h5 mb-3">Recent operator alerts</h2>
            <div class="vstack gap-3">
                <?php if (empty($alerts)): ?>
                    <p class="text-muted mb-0">No operator alerts are currently recorded.</p>
                <?php endif; ?>
                <?php foreach (($alerts ?? []) as $alert): ?>
                    <div class="border rounded p-3 bg-white">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <div class="fw-semibold"><?= e((string) $alert['title']) ?></div>
                                <div class="small text-muted">Source <?= e((string) $alert['source']) ?> / severity <?= e((string) $alert['severity']) ?></div>
                            </div>
                            <span class="<?= e(status_class((string) $alert['status'])) ?>"><?= e((string) $alert['status']) ?></span>
                        </div>
                        <div class="small mb-2"><?= e((string) $alert['message']) ?></div>
                        <div class="small text-muted mb-2">
                            Created <?= e((string) $alert['created_at']) ?>
                            <?php if (!empty($alert['job_id'])): ?>
                                / <a href="/admin/jobs/<?= e((string) $alert['job_id']) ?>">Job #<?= e((string) $alert['job_id']) ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ((string) $alert['status'] === 'open'): ?>
                            <form method="post" action="/admin/alerts/<?= e((string) $alert['id']) ?>/acknowledge" class="m-0">
                                <?= csrf_input() ?>
                                <button class="btn btn-outline-secondary btn-sm" type="submit">Acknowledge</button>
                            </form>
                        <?php else: ?>
                            <div class="small text-muted">Acknowledged <?= e((string) ($alert['acknowledged_at'] ?? '')) ?> by <?= e((string) ($alert['acknowledged_by_name'] ?? 'unknown')) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
