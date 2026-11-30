<?php
$websiteServices = array_filter($services, static fn (array $service): bool => ($service['service_type'] ?? '') === 'website_hosting');
$activeWebsiteCount = count(array_filter($websiteServices, static fn (array $service): bool => ($service['status'] ?? '') === 'active'));
$attentionWebsiteCount = count(array_filter($websiteServices, static fn (array $service): bool => in_array($service['status'] ?? '', ['failed', 'suspended'], true)));
$settingUpWebsiteCount = count(array_filter($websiteServices, static fn (array $service): bool => in_array($service['status'] ?? '', ['pending', 'awaiting_payment', 'queued', 'provisioning', 'runtime_ready'], true)));
?>
<div class="container site-dashboard py-3">
    <header class="site-dashboard-intro">
        <p class="site-dashboard-kicker">Your SiteCritter workspace</p>
        <h1>Dashboard</h1>
        <p>See what needs your attention and manage your services in one place.</p>
    </header>
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="card metric-card site-dashboard-next h-100">
                <div class="card-body">
                    <p class="text-muted small mb-1">Next action</p>
                    <h2 class="h5 mb-2"><?= e((string) ($dashboard_onboarding['title'] ?? 'Choose or pay for a plan')) ?></h2>
                    <?php if (!empty($dashboard_onboarding['service_name'])): ?>
                        <p class="small text-muted mb-2"><?= e((string) $dashboard_onboarding['service_name']) ?></p>
                    <?php endif; ?>
                    <p class="mb-3 text-muted"><?= e((string) ($dashboard_onboarding['description'] ?? 'Start with a plan, then follow the guided launch steps.')) ?></p>
                    <a class="btn btn-primary btn-sm" href="<?= e((string) ($dashboard_onboarding['action_url'] ?? '/catalog')) ?>"><?= e((string) ($dashboard_onboarding['action_label'] ?? 'Browse plans')) ?></a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card metric-card h-100">
                <div class="card-body">
                    <p class="text-muted small mb-1">Website hosting</p>
                    <h2 class="h5 mb-2"><?= count($websiteServices) ?> hosting <?= count($websiteServices) === 1 ? 'service' : 'services' ?></h2>
                    <?php if (!$websiteServices): ?>
                        <p class="mb-3 text-muted">Choose a plan to start your first website.</p>
                        <a class="btn btn-outline-primary btn-sm" href="/catalog">Explore website plans</a>
                    <?php else: ?>
                        <p class="mb-3 text-muted"><?= $activeWebsiteCount ?> active &middot; <?= $settingUpWebsiteCount ?> in setup &middot; <?= $attentionWebsiteCount ?> need attention</p>
                        <a class="btn btn-outline-primary btn-sm" href="#services">Review your services</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card metric-card h-100">
                <div class="card-body">
                    <p class="text-muted small mb-1">Business email</p>
                    <h2 class="h5 mb-2"><?= e((string) ($mailbox_metrics['active_mailboxes'] ?? 0)) ?> active mailboxes</h2>
                    <p class="mb-0 text-muted"><?= e((string) ($mailbox_metrics['total_mailboxes'] ?? 0)) ?> mailboxes across your email services. Open an email service below for setup and connection details.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card table-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0" id="services" tabindex="-1">Services</h2>
                        <a class="btn btn-sm btn-primary" href="/catalog">Add service</a>
                    </div>
                    <div class="table-responsive site-dashboard-services" tabindex="0" role="region" aria-labelledby="services">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">Service</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Billing</th>
                                    <th scope="col">Next step</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$services): ?>
                                    <tr><td colspan="4" class="text-muted">No services yet.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($services as $service): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($service['product_name']) ?></div>
                                            <div class="small text-muted"><?= e($service['plan_name']) ?></div>
                                            <div class="small"><a href="/services/<?= e((string) $service['id']) ?>">View details</a></div>
                                            <?php if ($service['status'] === 'active' && \App\Services\BuilderEnrollmentPolicy::allows($service)): ?>
                                                <div class="small"><a href="/services/<?= e((string) $service['id']) ?>/builder">Open builder</a></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="<?= e(status_class($service['status'])) ?>"><?= e($service['status']) ?></span></td>
                                        <td><span class="<?= e(status_class($service['billing_status'])) ?>"><?= e($service['billing_status']) ?></span></td>
                                        <td>
                                            <?php if (!empty($service['onboarding']['next_step'])): ?>
                                                <?php $nextStep = $service['onboarding']['next_step']; ?>
                                                <div class="fw-semibold small"><?= e((string) $nextStep['title']) ?></div>
                                                <div class="small text-muted mb-1"><?= e((string) $nextStep['description']) ?></div>
                                                <?php if (!empty($nextStep['action_url']) && !empty($nextStep['action_label'])): ?>
                                                    <a class="small" href="<?= e((string) $nextStep['action_url']) ?>"><?= e((string) $nextStep['action_label']) ?></a>
                                                <?php endif; ?>
                                            <?php elseif (!empty($service['onboarding']['total']) && ($service['onboarding']['completed'] ?? 0) === $service['onboarding']['total']): ?>
                                                <span class="small text-muted">Launch checklist complete.</span>
                                            <?php else: ?>
                                                <a class="small" href="/services/<?= e((string) $service['id']) ?>">Review setup details</a>
                                            <?php endif; ?>
                                        </td>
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
                            <div class="border rounded p-3 site-dashboard-record">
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
                            <div class="border rounded p-3 site-dashboard-record">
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
                                    <?php if (!empty($stripe_checkout_enabled)): ?>
                                        <form method="post" action="/billing/checkout" class="m-0">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="invoice_id" value="<?= e((string) $invoice['id']) ?>">
                                            <button class="btn btn-primary btn-sm w-100" type="submit">Pay with Stripe</button>
                                        </form>
                                    <?php else: ?>
                                        <div class="small text-warning-emphasis bg-warning-subtle border border-warning-subtle rounded p-2">
                                            Stripe checkout is temporarily unavailable. Contact support to complete payment setup.
                                        </div>
                                    <?php endif; ?>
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
                            <div class="border rounded p-3 site-dashboard-record">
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
