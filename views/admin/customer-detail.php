<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1"><?= e($customer['name']) ?></h1>
            <p class="text-muted mb-0"><?= e($customer['billing_email']) ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (($customer['status'] ?? null) === 'active'): ?>
                <form method="post" action="/admin/customers/<?= e((string) $customer['id']) ?>/preview">
                    <?= csrf_input() ?>
                    <button type="submit" class="btn btn-outline-primary">Preview dashboard (read-only)</button>
                </form>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="/admin/customers">Back to customers</a>
        </div>
    </div>

    <?php if (!empty($supportEnabled)): ?>
        <section class="card card-body mb-4" aria-labelledby="customer-support-heading">
            <h2 id="customer-support-heading" class="h5">Switch to customer account</h2>
            <?php if (!empty($supportUnavailable)): ?>
                <p class="mb-0">Support access is unavailable right now.</p>
            <?php else: ?>
                <p>Open this customer’s dashboard for up to 10 minutes. You can inspect their sites and edit supported Builder draft text. Billing, publishing, and account settings stay locked.</p>
                <?php if (empty($supportTargets)): ?>
                    <p class="text-muted mb-0">This customer does not have an active customer login.</p>
                <?php endif; ?>
                <?php foreach (($supportTargets ?? []) as $target): ?>
                    <form class="mt-2" method="post" action="/admin/customers/<?= e((string) $customer['id']) ?>/switch">
                        <?= csrf_input() ?>
                        <input type="hidden" name="target_user_id" value="<?= e((string) $target['id']) ?>">
                        <button type="submit" class="btn btn-outline-primary">
                            Switch to <?= e((string) $target['name']) ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Services</h2>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Service</th><th>Status</th><th>Billing</th></tr></thead>
                            <tbody>
                                <?php foreach ($customer['services'] as $service): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($service['product_name']) ?></div>
                                            <div class="small text-muted"><?= e($service['plan_name']) ?></div>
                                            <div class="small"><a href="/admin/services/<?= e((string) $service['id']) ?>">Open</a></div>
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

        <div class="col-lg-6">
            <div class="card table-card mb-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">Invoices</h2>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>ID</th><th>Type</th><th>Status</th><th>Total</th><th>Due</th></tr></thead>
                            <tbody>
                                <?php foreach ($customer['invoices'] as $invoice): ?>
                                    <tr>
                                        <td>#<?= e((string) $invoice['id']) ?></td>
                                        <td><?= e($invoice['order_type']) ?></td>
                                        <td><span class="<?= e(status_class($invoice['status'])) ?>"><?= e($invoice['status']) ?></span></td>
                                        <td><?= format_money($invoice['total_amount']) ?></td>
                                        <td><?= e((string) $invoice['due_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card table-card mb-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">Subscriptions</h2>
                    <div class="vstack gap-3">
                        <?php if (empty($customer['subscriptions'])): ?>
                            <p class="text-muted mb-0">No subscriptions recorded.</p>
                        <?php endif; ?>
                        <?php foreach (($customer['subscriptions'] ?? []) as $subscription): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($subscription['product_name']) ?></div>
                                        <div class="small text-muted"><?= e($subscription['plan_name']) ?> / <?= e($subscription['service_name']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($subscription['status'])) ?>"><?= e($subscription['status']) ?></span>
                                </div>
                                <div class="small text-muted">Current period ends <?= e((string) ($subscription['current_period_ends_at'] ?: 'not active yet')) ?></div>
                                <div class="small text-muted">Next renewal <?= e((string) ($subscription['next_invoice_at'] ?: 'not scheduled yet')) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Domains</h2>
                    <div class="vstack gap-3">
                        <?php if (!$customer['domains']): ?>
                            <p class="text-muted mb-0">No domains attached.</p>
                        <?php endif; ?>
                        <?php foreach ($customer['domains'] as $domain): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="fw-semibold"><?= e($domain['domain_name']) ?></div>
                                <div class="small text-muted">Service #<?= e((string) $domain['service_id']) ?></div>
                                <?php if (!empty($domain['registrar_provider'])): ?>
                                    <div class="small text-muted">Registrar: <?= e((string) $domain['registrar_provider']) ?> / <?= e((string) ($domain['registrar_status'] ?? 'pending')) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($domain['expires_at'])): ?>
                                    <div class="small text-muted">Expires: <?= e((string) $domain['expires_at']) ?></div>
                                <?php endif; ?>
                                <div class="mt-2"><span class="<?= e(status_class($domain['status'])) ?>"><?= e($domain['status']) ?></span></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
