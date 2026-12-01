<div class="container py-4">
    <div class="card hero-card mb-4">
        <div class="card-body p-5">
            <div class="row align-items-center g-4">
                <div class="col-lg-7">
                    <p class="text-uppercase small fw-semibold mb-2">Unified platform foundation</p>
                    <h1 class="display-6 fw-bold mb-3">Billing, hosting, provisioning, and website launch in one system.</h1>
                    <p class="lead mb-4">This implementation delivers the core platform backbone: accounts, plans, billing, shared service records, audit logs, and queue-backed provisioning.</p>
                    <div class="d-flex gap-2">
                        <a class="btn btn-light" href="/register">Create customer account</a>
                        <a class="btn btn-outline-light" href="/login">Admin sign in</a>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card bg-white text-dark">
                        <div class="card-body">
                            <h2 class="h5">Included vertical slice</h2>
                            <ul class="mb-0">
                                <li>Customer signup</li>
                                <li>Plan purchase</li>
                                <li>Invoice payment</li>
                                <li>Provisioning job queue</li>
                                <li>Admin diagnostics</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <?php foreach ($plans as $plan): ?>
            <?php if (($plan['service_type'] ?? '') === 'domain_service') { continue; } ?>
            <div class="col-md-4">
                <div class="card metric-card h-100">
                    <div class="card-body">
                        <p class="text-muted small mb-1"><?= e($plan['product_name']) ?></p>
                        <h2 class="h4"><?= e($plan['name']) ?></h2>
                        <div class="display-6 fw-bold mb-2"><?= format_money($plan['billing_unit_amount'] ?? $plan['price_monthly']) ?><span class="fs-6 text-muted"><?= e(match ($plan['billing_model'] ?? null) { 'email_per_inbox_month' => ' / inbox / month', default => ' / month' }) ?></span></div>
                        <ul class="text-muted">
                            <li><?= e((string) $plan['storage_gb']) ?> GB storage</li>
                            <li><?= ($plan['billing_model'] ?? null) === 'email_per_inbox_month' ? 'Up to ' : '' ?><?= e((string) $plan['email_accounts']) ?> email accounts</li>
                            <li><?= $plan['builder_enabled'] ? 'Builder-enabled' : 'Hosting only' ?></li>
                        </ul>
                        <a class="btn btn-primary" href="/register">Start with this plan</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
