<?php
$inCustomerSupport = !empty($inCustomerSupport);
$canOrder = !$inCustomerSupport || !empty($support_ordering_enabled);
$websiteServices = array_filter($services, static fn (array $service): bool => ($service['service_type'] ?? '') === 'website_hosting');
$activeWebsiteCount = count(array_filter($websiteServices, static fn (array $service): bool => ($service['status'] ?? '') === 'active'));
$attentionWebsiteCount = count(array_filter($websiteServices, static fn (array $service): bool => in_array($service['status'] ?? '', ['failed', 'suspended'], true)));
$settingUpWebsiteCount = count(array_filter($websiteServices, static fn (array $service): bool => in_array($service['status'] ?? '', ['pending', 'awaiting_payment', 'queued', 'provisioning', 'runtime_ready'], true)));
?>
<div class="container site-dashboard py-3">
    <header class="site-dashboard-intro">
        <p class="site-dashboard-kicker">Your SiteCritter workspace</p>
        <h1>Dashboard</h1>
        <?php if ($inCustomerSupport): ?>
            <p>You’re acting in this customer’s workspace. Your actions are recorded under your admin account.</p>
            <?php if ($canOrder): ?>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <a class="btn btn-primary d-inline-flex align-items-center" style="min-height:44px" href="/catalog">Add a service</a>
                    <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#invoices">View invoices</a>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <p>Manage your websites, domains, email and billing from one place.</p>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <a class="btn btn-primary d-inline-flex align-items-center" style="min-height:44px" href="/catalog">Add a service</a>
                <span class="small text-muted">Choose a plan, then pay its invoice to start setup.</span>
            </div>
            <nav class="site-dashboard-links" aria-label="Dashboard shortcuts">
                <a href="#services">Services</a>
                <a href="#subscriptions">Subscriptions</a>
                <a href="#invoices">Invoices</a>
                <a href="#updates">Recent updates</a>
                <a href="/account">Account settings</a>
            </nav>
        <?php endif; ?>
    </header>
    <?php if (!$inCustomerSupport): ?>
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

    <?php endif; ?>

    <div class="row g-4">
        <div class="<?= $canOrder ? 'col-lg-7' : 'col-12' ?>">
            <div class="card table-card">
                <div class="card-body">
                    <div class="site-dashboard-service-head mb-3">
                        <h2 class="h5 mb-0" id="services" tabindex="-1">Your services</h2>
                        <?php if (!$inCustomerSupport): ?>
                            <a class="btn btn-sm btn-primary" href="/catalog"><?= $services ? 'Add service' : 'Choose a plan' ?></a>
                        <?php endif; ?>
                    </div>
                    <?php if (!$services): ?>
                        <p class="text-muted mb-0">No services yet.<?= $inCustomerSupport ? '' : ' Choose a plan to get started.' ?></p>
                    <?php endif; ?>
                    <div class="site-dashboard-service-list">
                        <?php foreach ($services as $service): ?>
                            <?php
                                $serviceId = (int) $service['id'];
                                $serviceBase = ($inCustomerSupport ? '/support/services/' : '/services/') . $serviceId;
                                $type = (string) ($service['service_type'] ?? '');
                                $status = (string) ($service['status'] ?? '');
                                $hasWebsite = $type === 'website_hosting' && is_array($service['website'] ?? null);
                                $builderAvailable = $status === 'active' && \App\Services\BuilderEnrollmentPolicy::allows($service);
                                $primaryLinks = $type === 'website_hosting'
                                    ? ['#site-health' => 'Launch checklist', '#website' => 'Website setup', '#primary-domain' => 'Manage domains']
                                    : ($type === 'email_service' ? ['' => 'Manage mailboxes', '#forwarders' => 'Email forwarders'] : []);
                                if ($hasWebsite && $status === 'active') {
                                    $primaryLinks += ['/forms' => 'Messages', '/statistics' => 'Statistics'];
                                }
                            ?>
                            <article class="site-dashboard-service" aria-labelledby="dashboard-service-<?= $serviceId ?>">
                                <div class="site-dashboard-service-head">
                                    <div>
                                        <p class="text-muted small mb-1"><?= e($service['product_name']) ?> · <?= e($service['plan_name']) ?></p>
                                        <h3 class="h6 mb-1" id="dashboard-service-<?= $serviceId ?>"><?= e((string) ($service['name'] ?? $service['product_name'])) ?></h3>
                                    </div>
                                    <span class="<?= e(status_class($status)) ?>"><?= e($status) ?></span>
                                </div>
                                <?php if ($inCustomerSupport): ?>
                                    <div class="site-dashboard-links">
                                        <?php if ($canOrder): ?>
                                            <a href="/services/<?= $serviceId ?>">Open service workspace</a>
                                            <?php if ($type === 'website_hosting'): ?>
                                                <a href="/services/<?= $serviceId ?>#site-health">Launch checklist</a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <a href="<?= e($serviceBase) ?>">View service overview</a>
                                    </div>
                                <?php else: ?>
                                    <div class="small text-muted">Billing: <?= e((string) $service['billing_status']) ?></div>
                                    <div class="site-dashboard-links" role="group" aria-label="Service tools">
                                        <?php if ($type !== 'email_service'): ?>
                                            <a href="<?= e($serviceBase) ?>">View details</a>
                                        <?php endif; ?>
                                        <?php foreach ($primaryLinks as $fragment => $label): ?>
                                            <a href="<?= e($serviceBase . $fragment) ?>"><?= e($label) ?></a>
                                        <?php endforeach; ?>
                                        <?php if ($builderAvailable): ?>
                                            <a href="<?= e($serviceBase . '/builder') ?>">Open builder</a>
                                            <?php if ($hasWebsite && !isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])): ?>
                                                <a href="<?= e($serviceBase . '/media') ?>">Media library</a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($builderAvailable): ?>
                                        <details class="site-dashboard-more">
                                            <summary>More website tools</summary>
                                            <div class="site-dashboard-links">
                                                <?php foreach (['/articles' => 'Articles', '/forum' => 'Forum', '/store/products' => 'Products', '/paid-access' => 'Paid access', '/builder/releases' => 'Redirects and releases', '#backups' => 'Backups'] as $path => $label): ?>
                                                    <a href="<?= e($serviceBase . $path) ?>"><?= e($label) ?></a>
                                                <?php endforeach; ?>
                                            </div>
                                        </details>
                                    <?php endif; ?>
                                    <div class="site-dashboard-service-next small">
                                        <?php if (!empty($service['onboarding']['next_step'])): ?>
                                            <?php $nextStep = $service['onboarding']['next_step']; ?>
                                            <div class="fw-semibold"><?= e((string) $nextStep['title']) ?></div>
                                            <div class="text-muted mb-1"><?= e((string) $nextStep['description']) ?></div>
                                            <?php if (!empty($nextStep['action_url']) && !empty($nextStep['action_label'])): ?>
                                                <a href="<?= e((string) $nextStep['action_url']) ?>"><?= e((string) $nextStep['action_label']) ?></a>
                                            <?php endif; ?>
                                        <?php elseif (!empty($service['onboarding']['total']) && ($service['onboarding']['completed'] ?? 0) === $service['onboarding']['total']): ?>
                                            <span class="text-muted">Saved setup steps complete.</span>
                                        <?php else: ?>
                                            <a href="<?= e($serviceBase) ?>">Review setup details</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php if ($canOrder): ?>
        <div class="col-lg-5">
            <div class="card table-card">
                <div class="card-body">
                    <?php if (!$inCustomerSupport): ?>
                    <h2 class="h5 mb-3" id="subscriptions" tabindex="-1">Subscriptions</h2>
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

                    <?php endif; ?>
                    <h2 class="h5 mb-3" id="invoices" tabindex="-1">Invoices</h2>
                    <div class="vstack gap-3">
                        <?php if (!$invoices): ?>
                            <p class="text-muted mb-0">No invoices yet.</p>
                        <?php endif; ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <div class="border rounded p-3 site-dashboard-record" id="invoice-<?= (int) $invoice['id'] ?>" tabindex="-1" style="scroll-margin-top:5rem">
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

            <?php if (!$inCustomerSupport): ?>
            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="updates" tabindex="-1">Recent updates</h2>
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
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
