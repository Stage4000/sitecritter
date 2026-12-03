<?php
$inCustomerSupport = !empty($inCustomerSupport);
$canOrder = !$inCustomerSupport || !empty($support_ordering_enabled);
$websiteServices = array_filter($services, static fn (array $service): bool => ($service['service_type'] ?? '') === 'website_hosting');
$canNavigate = !$inCustomerSupport || $canOrder;
$emailServices = array_filter($services, static fn (array $service): bool => ($service['service_type'] ?? '') === 'email_service');
$otherServices = array_diff_key($services, $websiteServices, $emailServices);
$serviceGroups = $canNavigate ? [
    ['websites', 'Your websites', $websiteServices, 'No website hosting yet. Choose a hosting plan to get started.'],
    ['email', 'Your email services', $emailServices, 'No email services yet. Add business email from Plans after your website hosting is active.'],
    ['other-services', 'Other services', $otherServices, ''],
] : [['service-overviews', 'Service overviews', $services, 'No services yet.']];
$serviceSearch = $inCustomerSupport ? '' : ($serviceSearch ?? '');
$invoiceFilter = \App\Services\DashboardInvoiceFilter::apply(
    $invoices,
    $invoiceFilterInput ?? null,
    $inCustomerSupport ? null : ($invoiceSearchInput ?? null)
);
$invoiceParams = array_filter(['invoice_status' => $invoiceFilter['type'], 'invoice_search' => $invoiceFilter['search']],
    static fn (string $value): bool => $value !== '');
$clearServiceUrl = '/dashboard' . ($invoiceParams === [] ? '' : '?' . http_build_query($invoiceParams, '', '&', PHP_QUERY_RFC3986)) . '#services';
$searchMatches = static fn (array $service): bool => \App\Services\DashboardServiceSearch::matches($service, $serviceSearch);
$visibleWebsites = $serviceSearch === '' ? $websiteServices : array_filter($websiteServices, $searchMatches);
$matchedServiceCount = $serviceSearch === '' ? count($services) : count(array_filter($services, $searchMatches));
$domainCount = array_sum(array_map(static fn (array $service): int => count($service['dashboard_domains'] ?? []), $websiteServices));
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
    <?php if ($canNavigate): ?>
        <nav class="site-dashboard-management" aria-label="Manage your services">
            <a href="#websites"><strong>Websites</strong><span><?= count($websiteServices) ?> hosting <?= count($websiteServices) === 1 ? 'service' : 'services' ?> · Setup, content and backups</span></a>
            <a href="#domains"><strong>Domains</strong><span><?= $inCustomerSupport ? 'By website' : $domainCount . ' connected ' . ($domainCount === 1 ? 'domain' : 'domains') ?> · DNS and certificates</span></a>
            <a href="#email"><strong>Email</strong><span><?= count($emailServices) ?> email <?= count($emailServices) === 1 ? 'service' : 'services' ?> · Mailboxes and forwarders</span></a>
        </nav>
    <?php endif; ?>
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
                        <a class="btn btn-outline-primary btn-sm" href="#websites">Manage websites</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card metric-card h-100">
                <div class="card-body">
                    <p class="text-muted small mb-1">Business email</p>
                    <h2 class="h5 mb-2"><?= e((string) ($mailbox_metrics['active_mailboxes'] ?? 0)) ?> active mailboxes</h2>
                    <p class="mb-0 text-muted"><?= e((string) ($mailbox_metrics['total_mailboxes'] ?? 0)) ?> mailboxes across your email services.</p>
                    <a class="btn btn-outline-primary btn-sm mt-2" href="#email">Manage email services</a>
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
                    <?php if (!$inCustomerSupport && $services): ?>
                        <form method="get" action="/dashboard#services" role="search" aria-label="Find a service" class="mb-3">
                            <?php foreach ($invoiceParams as $name => $value): ?>
                                <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
                            <?php endforeach; ?>
                            <label class="form-label" for="dashboard-service-search">Find by service name or connected domain</label>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <input type="search" id="dashboard-service-search" name="service_search" class="form-control w-auto mw-100" maxlength="120" value="<?= e($serviceSearch) ?>">
                                <button class="btn btn-outline-primary" type="submit">Search</button>
                                <?php if ($serviceSearch !== ''): ?><a href="<?= e($clearServiceUrl) ?>">Clear search</a><?php endif; ?>
                            </div>
                        </form>
                        <?php if ($serviceSearch !== ''): ?>
                            <p class="small text-muted mb-3"><?= $matchedServiceCount ?> matching <?= $matchedServiceCount === 1 ? 'service' : 'services' ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php foreach ($serviceGroups as [$sectionId, $sectionTitle, $sectionServices, $emptyCopy]): ?>
                    <?php if ($sectionId === 'other-services' && !$sectionServices) { continue; } ?>
                    <?php if ($serviceSearch !== '' && $sectionServices): ?>
                        <?php $sectionServices = array_filter($sectionServices, $searchMatches); ?>
                        <?php $emptyCopy = 'No matching services in this section.'; ?>
                    <?php endif; ?>
                    <section class="site-dashboard-group" aria-labelledby="<?= e($sectionId) ?>">
                    <h3 class="h6 mb-2" id="<?= e($sectionId) ?>" tabindex="-1"><?= e($sectionTitle) ?></h3>
                    <?php if (!$sectionServices): ?>
                        <p class="text-muted mb-2"><?= e($emptyCopy) ?></p>
                    <?php endif; ?>
                    <div class="site-dashboard-service-list">
                        <?php foreach ($sectionServices as $service): ?>
                            <?php
                                $serviceId = (int) $service['id'];
                                $serviceBase = ($inCustomerSupport ? '/support/services/' : '/services/') . $serviceId;
                                $type = (string) ($service['service_type'] ?? '');
                                $status = (string) ($service['status'] ?? '');
                                $hasWebsite = $type === 'website_hosting' && is_array($service['website'] ?? null);
                                $builderAvailable = $status === 'active' && \App\Services\BuilderEnrollmentPolicy::allows($service);
                                $primaryLinks = $type === 'website_hosting'
                                    ? ['#site-health' => 'Launch checklist', '#website' => 'Website setup', '#primary-domain' => 'Manage domains', '#backups' => 'Backups']
                                    : ($type === 'email_service' ? ['#business-email' => 'Manage mailboxes', '#forwarders' => 'Email forwarders'] : []);
                                if ($hasWebsite && $status === 'active') {
                                    $primaryLinks += ['/forms' => 'Messages', '/statistics' => 'Statistics'];
                                }
                            ?>
                            <article class="site-dashboard-service" aria-labelledby="dashboard-service-<?= $serviceId ?>">
                                <div class="site-dashboard-service-head">
                                    <div>
                                        <p class="text-muted small mb-1"><?= e($service['product_name']) ?> · <?= e($service['plan_name']) ?></p>
                                        <h4 class="h6 mb-1" id="dashboard-service-<?= $serviceId ?>"><?= e((string) ($service['name'] ?? $service['product_name'])) ?></h4>
                                    </div>
                                    <span class="<?= e(status_class($status)) ?>"><?= e($status) ?></span>
                                </div>
                                <?php if ($inCustomerSupport): ?>
                                    <div class="site-dashboard-links">
                                        <?php if ($canOrder): ?>
                                            <a href="/services/<?= $serviceId ?>">Open service workspace</a>
                                            <?php foreach ($primaryLinks as $fragment => $label): ?>
                                                <?php if ($fragment === '/forms') { continue; } ?>
                                                <a href="/services/<?= $serviceId . e($fragment) ?>"><?= e($label) ?></a>
                                            <?php endforeach; ?>
                                            <?php if ($builderAvailable): ?><a href="/services/<?= $serviceId ?>/builder">Open builder</a><?php endif; ?>
                                        <?php endif; ?>
                                        <a href="<?= e($serviceBase) ?>">View service overview</a>
                                    </div>
                                <?php else: ?>
                                    <div class="small text-muted">Billing: <?= e((string) $service['billing_status']) ?></div>
                                    <div class="site-dashboard-links" role="group" aria-label="Service tools">
                                        <a href="<?= e($serviceBase) ?>"><?= $type === 'email_service' ? 'Connection and service details' : 'View details' ?></a>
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
                                                <?php foreach (['/articles' => 'Articles', '/forum' => 'Forum', '/store/products' => 'Products', '/paid-access' => 'Paid access', '/builder/releases' => 'Redirects and releases'] as $path => $label): ?>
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
                    </section>
                    <?php if ($sectionId === 'websites'): ?>
                        <section class="site-dashboard-group" aria-labelledby="domains">
                            <h3 class="h6 mb-2" id="domains" tabindex="-1">Your domains</h3>
                            <?php if (!$websiteServices): ?><p class="text-muted mb-2">Connect a domain from a website hosting service.</p><?php endif; ?>
                            <div class="site-dashboard-service-list">
                            <?php if ($websiteServices && !$visibleWebsites): ?><p class="text-muted mb-2">No matching websites to show connected domains for.</p><?php endif; ?>
                            <?php foreach ($visibleWebsites as $websiteService): ?>
                                <?php $destination = '/services/' . (int) $websiteService['id']; ?>
                                <article class="site-dashboard-service">
                                    <h4 class="h6"><?= e((string) ($websiteService['name'] ?? $websiteService['product_name'])) ?></h4>
                                    <?php if (!empty($websiteService['dashboard_domains'])): ?>
                                        <ul class="mb-2 ps-4"><?php foreach ($websiteService['dashboard_domains'] as $domain): ?><li><?= e((string) $domain) ?></li><?php endforeach; ?></ul>
                                    <?php else: ?>
                                        <p class="small text-muted mb-2"><?= $inCustomerSupport ? 'Open the service to review its domains.' : 'No domains connected.' ?></p>
                                    <?php endif; ?>
                                    <div class="site-dashboard-links">
                                        <a href="<?= e($destination) ?>#primary-domain">Connect or register a domain</a>
                                        <a href="<?= e($destination) ?>#domains">Manage connected domains</a>
                                        <a href="<?= e($destination) ?>#dns-records">View DNS records</a>
                                        <a href="<?= e($destination) ?>#ssl">Manage SSL</a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                    <?php endforeach; ?>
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
                                <?php require __DIR__ . '/partials/subscription-billing-rate.php'; ?>
                                <div class="small text-muted">Current period ends <?= e((string) ($subscription['current_period_ends_at'] ?: 'not active yet')) ?></div>
                                <div class="small text-muted">Next renewal <?= e((string) ($subscription['next_invoice_at'] ?: 'not scheduled yet')) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php endif; ?>
                    <h2 class="h5 mb-3" id="invoices" tabindex="-1">Invoices</h2>
                    <?php
                    $invoiceGroups = ['payment' => [], 'history' => []];
                    foreach ($invoiceFilter['rows'] as $invoice) {
                        $group = in_array($invoice['status'], ['unpaid', 'overdue'], true) ? 'payment' : 'history';
                        $invoiceGroups[$group][] = $invoice;
                    }
                    ?>
                    <?php if ($invoices !== [] || $invoiceParams !== [] || $invoiceFilter['notice'] !== ''): ?>
                        <form method="get" action="/dashboard#invoices" class="mb-3" aria-label="Filter invoices">
                            <?php if (($serviceSearch ?? '') !== ''): ?><input type="hidden" name="service_search" value="<?= e($serviceSearch) ?>"><?php endif; ?>
                            <?php if (!$inCustomerSupport): ?>
                                <label class="form-label" for="invoice-search">Find by invoice number or billed service</label>
                                <input type="search" class="form-control mb-2" id="invoice-search" name="invoice_search" maxlength="120"
                                       value="<?= e($invoiceFilter['search']) ?>" placeholder="For example, #123 or Website hosting">
                            <?php endif; ?>
                            <label class="form-label" for="invoice-status">Invoice status</label>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <select class="form-select w-auto" id="invoice-status" name="invoice_status">
                                    <?php foreach (\App\Services\DashboardInvoiceFilter::OPTIONS as $value=>$label): ?><option value="<?= e($value) ?>"<?= $invoiceFilter['type'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                </select>
                                <button class="btn btn-outline-secondary" type="submit">Filter invoices</button>
                                <?php if ($invoiceParams !== []): ?><a href="<?= e('/dashboard' . (($serviceSearch ?? '') !== '' ? '?service_search=' . rawurlencode($serviceSearch) : '') . '#invoices') ?>">Show all invoices</a><?php endif; ?>
                            </div>
                        </form>
                    <?php endif; ?>
                    <?php if ($invoiceFilter['notice'] !== ''): ?><p class="alert alert-warning" role="alert"><?= e($invoiceFilter['notice']) ?></p><?php endif; ?>
                    <?php if ($invoiceParams !== [] && $invoices !== []): ?>
                        <p class="small text-muted" role="status">Showing <?= count($invoiceFilter['rows']) ?> of <?= count($invoices) ?> saved invoices.</p>
                    <?php endif; ?>
                    <?php if (!$invoiceFilter['rows']): ?>
                        <p class="text-muted mb-0"><?= $invoices === [] ? 'No invoices yet.' : 'No invoices match this filter.' ?></p>
                    <?php else: ?>
                    <?php if (!$inCustomerSupport): ?>
                        <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Invoice sections">
                            <?php foreach ($invoiceGroups as $group => $groupInvoices): ?>
                                <?php if (!$groupInvoices) continue; ?>
                                <a class="btn btn-outline-secondary d-inline-block mw-100 text-break" style="min-height:44px"
                                   href="#invoices-<?= e($group) ?>-heading"><?= $group === 'payment' ? 'Needs payment' : 'Invoice history' ?> (<?= count($groupInvoices) ?>)</a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>
                    <div class="vstack gap-3">
                        <?php foreach ($invoiceGroups as $group => $groupInvoices): ?>
                            <?php if (!$groupInvoices) continue; ?>
                            <section aria-labelledby="invoices-<?= e($group) ?>-heading">
                                <h3 class="h6 mb-2" id="invoices-<?= e($group) ?>-heading" tabindex="-1" style="scroll-margin-top:5rem"><?= $group === 'payment' ? 'Needs payment' : 'Invoice history' ?></h3>
                                <div class="vstack gap-3">
                                    <?php foreach ($groupInvoices as $invoice): ?>
                                        <div class="border rounded p-3 site-dashboard-record" id="invoice-<?= (int) $invoice['id'] ?>" tabindex="-1" style="scroll-margin-top:5rem">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <div>
                                                    <div class="fw-semibold">Invoice #<?= e((string) $invoice['id']) ?></div>
                                                    <div class="small text-muted"><?= e((string) ucfirst($invoice['order_type'])) ?> charge</div>
                                                    <div class="small text-muted">Due <?= e((string) $invoice['due_at']) ?></div>
                                                    <?php if (!$inCustomerSupport && (int) ($invoice['billed_service_id'] ?? 0) > 0 && !empty($invoice['billed_service_name'])): ?>
                                                        <div class="small text-break">Service: <a href="/services/<?= (int) $invoice['billed_service_id'] ?>"><?= e((string) $invoice['billed_service_name']) ?></a></div>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="<?= e(status_class($invoice['status'])) ?>"><?= e($invoice['status'] === 'waived' ? 'Payment waived' : $invoice['status']) ?></span>
                                            </div>
                                            <div class="fw-bold mb-3"><?= format_money($invoice['total_amount']) ?></div>
                                            <?php if ($invoice['status'] === 'waived'): ?>
                                                <p class="small mb-0">No payment was collected for this invoice. Future invoices follow your normal plan terms.</p>
                                            <?php elseif ($group === 'payment'): ?>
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
                                            <?php elseif ($invoice['status'] === 'paid'): ?>
                                                <div class="small text-muted">Paid <?= e((string) $invoice['paid_at']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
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
