<div class="container py-4">
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="card metric-card h-100">
                <div class="card-body">
                    <p class="text-muted small mb-1">Website status</p>
                    <h2 class="h5 mb-2">Track launch progress</h2>
                    <p class="mb-0 text-muted">Provisioning, billing, and service state stay linked in one dashboard.</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card metric-card h-100">
                <div class="card-body">
                    <p class="text-muted small mb-1">Business email</p>
                    <h2 class="h5 mb-2"><?= e((string) ($mailbox_metrics['active_mailboxes'] ?? 0)) ?> active mailboxes</h2>
                    <p class="mb-0 text-muted"><?= e((string) ($mailbox_metrics['total_mailboxes'] ?? 0)) ?> mailbox records are tied directly to your live services.</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card metric-card h-100">
                <div class="card-body">
                    <p class="text-muted small mb-1">Next action</p>
                    <?php if (!empty($subscriptions)): ?>
                        <?php $nextSubscription = $subscriptions[0]; ?>
                        <h2 class="h5 mb-2"><?= e((string) ucfirst(str_replace('_', ' ', $nextSubscription['status']))) ?></h2>
                        <p class="mb-0 text-muted">Next renewal <?= e((string) ($nextSubscription['next_invoice_at'] ?: 'not scheduled yet')) ?></p>
                    <?php else: ?>
                        <h2 class="h5 mb-2">Choose or pay for a plan</h2>
                        <a class="btn btn-primary btn-sm" href="/catalog">Browse plans</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card table-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">Services</h2>
                        <a class="btn btn-sm btn-primary" href="/catalog">Add service</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Service</th>
                                    <th>Status</th>
                                    <th>Billing</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$services): ?>
                                    <tr><td colspan="3" class="text-muted">No services yet.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($services as $service): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($service['product_name']) ?></div>
                                            <div class="small text-muted"><?= e($service['plan_name']) ?></div>
                                            <div class="small"><a href="/services/<?= e((string) $service['id']) ?>">View details</a></div>
                                            <?php if ($service['status'] === 'active'): ?>
                                                <div class="small"><a href="/services/<?= e((string) $service['id']) ?>/builder">Open builder</a></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="<?= e(status_class($service['status'])) ?>"><?= e($service['status']) ?></span></td>
                                        <td><span class="<?= e(status_class($service['billing_status'])) ?>"><?= e($service['billing_status']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Subscriptions</h2>
                    <div class="vstack gap-3 mb-4">
                        <?php if (empty($subscriptions)): ?>
                            <p class="text-muted mb-0">No subscriptions yet.</p>
                        <?php endif; ?>
                        <?php foreach (($subscriptions ?? []) as $subscription): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($subscription['product_name']) ?></div>
                                        <div class="small text-muted"><?= e($subscription['plan_name']) ?> / Service status <?= e($subscription['service_status']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($subscription['status'])) ?>"><?= e($subscription['status']) ?></span>
                                </div>
                                <div class="small text-muted">Current period ends <?= e((string) ($subscription['current_period_ends_at'] ?: 'not active yet')) ?></div>
                                <div class="small text-muted">Next renewal <?= e((string) ($subscription['next_invoice_at'] ?: 'not scheduled yet')) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <h2 class="h5 mb-3">Invoices</h2>
                    <div class="vstack gap-3">
                        <?php if (!$invoices): ?>
                            <p class="text-muted mb-0">No invoices yet.</p>
                        <?php endif; ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold">Invoice #<?= e((string) $invoice['id']) ?></div>
                                        <div class="small text-muted"><?= e((string) ucfirst($invoice['order_type'])) ?> charge</div>
                                        <div class="small text-muted">Due <?= e((string) $invoice['due_at']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($invoice['status'])) ?>"><?= e($invoice['status']) ?></span>
                                </div>
                                <div class="fw-bold mb-3"><?= format_money($invoice['total_amount']) ?></div>
                                <?php if ($invoice['status'] !== 'paid'): ?>
                                    <form method="post" action="/billing/pay" class="m-0">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="invoice_id" value="<?= e((string) $invoice['id']) ?>">
                                        <button class="btn btn-primary btn-sm w-100" type="submit">Simulate payment</button>
                                    </form>
                                <?php else: ?>
                                    <div class="small text-muted">Paid <?= e((string) $invoice['paid_at']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">Recent updates</h2>
                    <div class="vstack gap-3">
                        <?php if (!$notifications): ?>
                            <p class="text-muted mb-0">No recent notifications.</p>
                        <?php endif; ?>
                        <?php foreach ($notifications as $notification): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div class="fw-semibold"><?= e($notification['subject']) ?></div>
                                    <div class="small text-muted"><?= e((string) $notification['created_at']) ?></div>
                                </div>
                                <div class="small text-muted"><?= e($notification['message']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
