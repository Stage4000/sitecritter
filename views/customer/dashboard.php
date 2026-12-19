<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/dashboard' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$activeWebsiteCount, $amountsDue, $attentionWebsiteCount, $bucket, $builderAvailable] = $scope('activeWebsiteCount', 'amountsDue', 'attentionWebsiteCount', 'bucket', 'builderAvailable');
    [$canNavigate, $canOrder, $candidateService, $checkoutNeedsReview, $checkoutNotice] = $scope('canNavigate', 'canOrder', 'candidateService', 'checkoutNeedsReview', 'checkoutNotice');
    [$checkoutReturn, $checkoutReview, $clearAllInvoiceUrl, $clearInvoiceDatesUrl, $clearInvoiceServiceUrl] = $scope('checkoutReturn', 'checkoutReview', 'clearAllInvoiceUrl', 'clearInvoiceDatesUrl', 'clearInvoiceServiceUrl');
    [$clearServiceUrl, $cycle, $dashboard_onboarding, $date, $destination] = $scope('clearServiceUrl', 'cycle', 'dashboard_onboarding', 'date', 'destination');
    [$domain, $domainCount, $emailServices, $emptyCopy, $fallbackService] = $scope('domain', 'domainCount', 'emailServices', 'emptyCopy', 'fallbackService');
    [$fallbackStep, $fragment, $group, $groupInvoices, $hasAttachedDomain] = $scope('fallbackStep', 'fragment', 'group', 'groupInvoices', 'hasAttachedDomain');
    [$hasWebsite, $historyPage, $historyUrl, $inCustomerSupport, $interval] = $scope('hasWebsite', 'historyPage', 'historyUrl', 'inCustomerSupport', 'interval');
    [$intervalCount, $invoice, $invoiceDueActive, $invoiceDueFromInput, $invoiceDueThroughInput] = $scope('intervalCount', 'invoice', 'invoiceDueActive', 'invoiceDueFromInput', 'invoiceDueThroughInput');
    [$invoiceFilter, $invoiceFilterInput, $invoiceGroups, $invoiceHistoryPageInput, $invoiceParams] = $scope('invoiceFilter', 'invoiceFilterInput', 'invoiceGroups', 'invoiceHistoryPageInput', 'invoiceParams');
    [$invoiceSearchInput, $invoiceServiceInput, $invoiceWithoutDates, $invoiceWithoutService, $invoices] = $scope('invoiceSearchInput', 'invoiceServiceInput', 'invoiceWithoutDates', 'invoiceWithoutService', 'invoices');
    [$invoicesNeedingPayment, $isNewWorkspace, $keepSearch, $label, $mailbox_metrics] = $scope('invoicesNeedingPayment', 'isNewWorkspace', 'keepSearch', 'label', 'mailbox_metrics');
    [$matchedServiceCount, $matchesService, $name, $nextAction, $nextStep] = $scope('matchedServiceCount', 'matchesService', 'name', 'nextAction', 'nextStep');
    [$notification, $notifications, $otherServices, $page, $params] = $scope('notification', 'notifications', 'otherServices', 'page', 'params');
    [$path, $primaryLinks, $query, $returnState, $savedSetup] = $scope('path', 'primaryLinks', 'query', 'returnState', 'savedSetup');
    [$sectionId, $sectionServices, $sectionTitle, $service, $serviceBase] = $scope('sectionId', 'sectionServices', 'sectionTitle', 'service', 'serviceBase');
    [$serviceGroups, $serviceId, $serviceParams, $serviceSearch, $serviceSearchParams] = $scope('serviceGroups', 'serviceId', 'serviceParams', 'serviceSearch', 'serviceSearchParams');
    [$serviceStatusLabel, $services, $settingUpWebsiteCount, $state, $status] = $scope('serviceStatusLabel', 'services', 'settingUpWebsiteCount', 'state', 'status');
    [$stripe_checkout_enabled, $subscription, $subscriptionCanShowSchedule, $subscriptionEnd, $subscriptionInvoice] = $scope('stripe_checkout_enabled', 'subscription', 'subscriptionCanShowSchedule', 'subscriptionEnd', 'subscriptionInvoice');
    [$subscriptionName, $subscriptionNext, $subscriptionRate, $subscriptionService, $subscriptionUtc] = $scope('subscriptionName', 'subscriptionNext', 'subscriptionRate', 'subscriptionService', 'subscriptionUtc');
    [$subscriptions, $support_ordering_enabled, $type, $value, $visibleWebsites] = $scope('subscriptions', 'support_ordering_enabled', 'type', 'value', 'visibleWebsites');
    [$websiteCounts, $websiteFilterUrl, $websiteService, $websiteServices, $websiteStatus] = $scope('websiteCounts', 'websiteFilterUrl', 'websiteService', 'websiteServices', 'websiteStatus');
    [$websiteStatusParams, $withoutServiceSearch] = $scope('websiteStatusParams', 'withoutServiceSearch');
}
?><?php
use App\Services\DashboardServiceSearch;
use App\Services\DashboardWebsiteFilter;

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
$websiteStatus = $inCustomerSupport ? '' : DashboardWebsiteFilter::query($websiteStatus ?? null);
$serviceSearchParams = $serviceSearch === '' ? [] : ['service_search'=>$serviceSearch];
$websiteStatusParams = $websiteStatus === '' ? [] : ['website_status'=>$websiteStatus];
$serviceParams = $serviceSearchParams + $websiteStatusParams;
$invoiceFilter = \App\Services\DashboardInvoiceFilter::apply(
    $invoices,
    $invoiceFilterInput ?? null,
    $inCustomerSupport ? null : ($invoiceSearchInput ?? null),
    $inCustomerSupport ? null : ($invoiceDueFromInput ?? null),
    $inCustomerSupport ? null : ($invoiceDueThroughInput ?? null),
    $inCustomerSupport ? null : ($invoiceServiceInput ?? null)
);
$invoiceParams = array_filter(['invoice_status' => $invoiceFilter['type'], 'invoice_search' => $invoiceFilter['search'],
    'invoice_due_from' => $invoiceFilter['dueFrom'], 'invoice_due_through' => $invoiceFilter['dueThrough'],
    'invoice_service' => $invoiceFilter['service']],
    static fn (string $value): bool => $value !== '');
$invoiceDueActive = $invoiceFilter['dueFrom'] !== '' || $invoiceFilter['dueThrough'] !== '';
$invoiceWithoutDates = $serviceParams + array_filter(['invoice_status'=>$invoiceFilter['type'], 'invoice_search'=>$invoiceFilter['search'],
    'invoice_service'=>$invoiceFilter['service']],
    static fn (string $value): bool => $value !== '');
$clearInvoiceDatesUrl = '/dashboard' . ($invoiceWithoutDates === [] ? '' : '?' . http_build_query($invoiceWithoutDates, '', '&', PHP_QUERY_RFC3986)) . '#invoices';
$invoiceWithoutService = array_diff_key($invoiceParams, ['invoice_service' => true]) + $serviceParams;
$clearInvoiceServiceUrl = '/dashboard' . ($invoiceWithoutService === [] ? '' : '?' . http_build_query($invoiceWithoutService, '', '&', PHP_QUERY_RFC3986)) . '#invoices';
$clearAllInvoiceUrl = '/dashboard' . ($serviceParams === [] ? '' : '?' . http_build_query($serviceParams, '', '&', PHP_QUERY_RFC3986)) . '#invoices';
$withoutServiceSearch = $invoiceParams + $websiteStatusParams;
$clearServiceUrl = '/dashboard' . ($withoutServiceSearch === [] ? '' : '?' . http_build_query($withoutServiceSearch, '', '&', PHP_QUERY_RFC3986)) . '#services';
$websiteFilterUrl = static function (string $value, bool $keepSearch = true) use ($invoiceParams, $serviceSearchParams): string {
    $query = $invoiceParams + ($keepSearch ? $serviceSearchParams : []) + ($value === '' ? [] : ['website_status'=>$value]);
    return '/dashboard' . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986)) . '#websites';
};
$matchesService = static fn (array $service): bool => DashboardServiceSearch::matches($service, $serviceSearch)
    && ($websiteStatus === '' || ($service['service_type'] ?? '') !== 'website_hosting'
        || DashboardWebsiteFilter::bucket($service['status'] ?? null) === $websiteStatus);
$visibleWebsites = array_filter($websiteServices, $matchesService);
$directOwner = !$inCustomerSupport && \App\Services\PlatformSuperAdmin::isDirectSession();
$recentPages = $directOwner ? \App\Services\DashboardRecentPages::forWebsites($visibleWebsites) : [];
$matchedServiceCount = count(array_filter($services, $matchesService));
$domainCount = array_sum(array_map(static fn (array $service): int => count($service['dashboard_domains'] ?? []), $websiteServices));
$websiteCounts = ['active'=>0, 'setup'=>0, 'attention'=>0];
foreach ($websiteServices as $websiteService) {
    $bucket = DashboardWebsiteFilter::bucket($websiteService['status'] ?? null);
    if ($bucket !== '') { $websiteCounts[$bucket]++; }
}
$activeWebsiteCount = $websiteCounts['active'];
$attentionWebsiteCount = $websiteCounts['attention'];
$settingUpWebsiteCount = $websiteCounts['setup'];
$invoicesNeedingPayment = count(array_filter($invoices, static fn (mixed $invoice): bool => is_array($invoice)
    && in_array($invoice['status'] ?? null, ['unpaid', 'overdue'], true)));
// Keep filtered views and recovery messages on the ordinary dashboard, even on an empty account.
$isNewWorkspace = !$inCustomerSupport && $services === [] && $invoices === [] && empty($subscriptions)
    && empty($notifications) && $invoiceParams === [] && $invoiceFilter['notice'] === '' && $serviceParams === []
    && empty($checkoutReturn['payment']);
?>
<link rel="stylesheet" href="/assets/dashboard-billing.css">
<?php
if (!$inCustomerSupport) {
    require __DIR__ . '/partials/dashboard-home-style.php';
}
if ($isNewWorkspace) {
    require __DIR__ . '/partials/dashboard-first-visit.php';
    return;
}

$fallbackService = null;
foreach ($services as $candidateService) {
    if ($fallbackService === null || !empty($candidateService['onboarding']['next_step'])) $fallbackService = $candidateService;
    if (!empty($candidateService['onboarding']['next_step'])) break;
}
$fallbackStep = $fallbackService['onboarding']['next_step'] ?? [];
$nextAction = $dashboard_onboarding ?? [];
$nextAction += [
    'title' => $fallbackStep['title'] ?? ($services ? 'Manage your services' : 'A home for your next website'),
    'description' => $fallbackStep['description'] ?? ($services ? 'Open a service to manage its website, domains and settings.' : 'Choose your hosting plan, then follow a few clear steps to connect your website.'),
    'action_url' => $fallbackStep['action_url'] ?? ($fallbackService !== null ? '/services/' . (int) $fallbackService['id'] : '/catalog'),
    'action_label' => $fallbackStep['action_label'] ?? ($services ? 'Open service' : 'Add a service'),
    'optional' => !empty($fallbackStep['optional']),
];
$homepageStep = $directOwner && is_array($nextAction['homepages'] ?? null) ? $nextAction : null;
$designTarget = null;
if ($directOwner && !isset($nextAction['homepage_service_id']) && empty($checkoutReturn['payment'])
    && $invoiceParams === [] && $invoiceFilter['notice'] === '' && $invoicesNeedingPayment === 0) {
    $designTarget = \App\Services\DashboardDesignTarget::connected($visibleWebsites, (string) $nextAction['action_url']);
}
?>
<div class="container site-dashboard py-3<?= $inCustomerSupport ? '' : ' dashboard-home' ?>">
    <header class="site-dashboard-intro site-page-header">
        <div>
            <h1>Dashboard</h1>
            <?php if ($inCustomerSupport): ?>
                <p>You’re acting in this customer’s workspace. Actions are recorded under your admin account.</p>
            <?php endif; ?>
        </div>
        <?php if ($canOrder && ($services || $inCustomerSupport)): ?>
            <a class="btn btn-outline-secondary" href="/catalog">Add a service</a>
        <?php endif; ?>
    </header>
    <?php if (!$inCustomerSupport): ?>
        <nav class="site-dashboard-tabs" aria-label="Dashboard shortcuts">
            <a href="#services">Services</a>
            <a href="#subscriptions">Subscriptions</a>
            <a href="#invoices">Invoices</a>
            <a href="#updates">Updates</a>
        </nav>
        <div class="dashboard-priorities">
            <?php
            if ($homepageStep !== null) {
                require __DIR__ . '/partials/first-homepage.php';
            }
            if ($homepageStep !== null || $designTarget !== null) {
                require __DIR__ . '/partials/dashboard-design-link.php';
            }
            ?>
            <?php if ($homepageStep === null): ?>
                <section class="site-dashboard-focus" aria-labelledby="dashboard-next-heading">
                    <span class="site-dashboard-focus-mark" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                            <circle cx="12" cy="12" r="8.5"/><path d="m15.6 8.4-2 5.2-5.2 2 2-5.2z"/>
                        </svg>
                    </span>
                    <div>
                        <p class="site-dashboard-kicker"><?= !$services ? 'Let’s get you started' : (!empty($nextAction['optional']) ? 'Optional setup' : 'Your next step') ?></p>
                        <h2 id="dashboard-next-heading"><?= e((string) ($nextAction['title'])) ?></h2>
                        <?php if (!empty($dashboard_onboarding['service_name'])): ?><p class="fw-semibold mb-1"><?= e((string) $dashboard_onboarding['service_name']) ?></p><?php endif; ?>
                        <p><?= e((string) ($nextAction['description'])) ?></p>
                    </div>
                    <a class="btn btn-primary" href="<?= e((string) ($nextAction['action_url'])) ?>"><?= e((string) ($nextAction['action_label'])) ?></a>
                </section>
            <?php endif; ?>
            <?php if ($invoicesNeedingPayment > 0): ?>
                <section class="site-dashboard-payment-reminder" aria-label="Payment reminder">
                    <p><strong><?= $invoicesNeedingPayment ?> <?= $invoicesNeedingPayment === 1 ? 'invoice needs' : 'invoices need' ?> payment.</strong> Review the saved charges and due dates.</p>
                    <a class="site-link" href="/dashboard#invoices-payment-heading">Review invoices</a>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($recentPages !== []): ?>
        <?php require __DIR__ . '/partials/dashboard-recent-pages.php'; ?>
    <?php endif; ?>
    <div class="row g-4">
        <div class="col-12">
            <div class="card table-card site-dashboard-services-card">
                <div class="card-body">
                    <div class="dashboard-service-controls<?= $inCustomerSupport ? ' mb-3' : '' ?>">
                        <div class="site-dashboard-service-head">
                            <h2 class="h5 mb-0" id="services" tabindex="-1">Your services</h2>
                            <span class="site-section-count"><?= count($services) ?> <?= count($services) === 1 ? 'service' : 'services' ?></span>
                        </div>
                        <?php if (!$inCustomerSupport && $services): ?>
                            <form method="get" action="/dashboard#services" role="search" aria-label="Find a service" class="dashboard-find-service">
                                <?php foreach ($invoiceParams + $websiteStatusParams as $name => $value): ?>
                                    <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
                                <?php endforeach; ?>
                                <label class="form-label" for="dashboard-service-search">Find by service name or connected domain</label>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <input type="search" id="dashboard-service-search" name="service_search" class="form-control w-auto mw-100" maxlength="120" value="<?= e($serviceSearch) ?>">
                                    <button class="btn btn-outline-primary" type="submit">Search</button>
                                    <?php if ($serviceSearch !== ''): ?><a href="<?= e($clearServiceUrl) ?>">Clear search</a><?php endif; ?>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($canNavigate): ?>
                        <dl class="site-dashboard-snapshot" aria-label="Workspace summary">
                            <div><dt><a href="#websites"><svg class="site-dashboard-metric-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4.5" width="18" height="15" rx="2"/><path d="M3 9h18m-14 4h4m-4 3h8"/></svg><span>Websites</span></a></dt><dd><?= count($websiteServices) ?><span><?= $activeWebsiteCount ?> active · <?= $settingUpWebsiteCount ?> in setup · <?php if (!$inCustomerSupport && $attentionWebsiteCount > 0): ?><a class="site-link" href="<?= e($websiteFilterUrl('attention', false)) ?>" aria-label="<?= $attentionWebsiteCount === 1 ? 'Show the website that needs attention' : 'Show ' . $attentionWebsiteCount . ' websites that need attention' ?>"><?= $attentionWebsiteCount ?> <?= $attentionWebsiteCount === 1 ? 'needs' : 'need' ?> attention</a><?php else: ?><?= $attentionWebsiteCount ?> need attention<?php endif; ?></span></dd></div>
                            <div><dt><a href="#domains"><svg class="site-dashboard-metric-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8.5"/><ellipse cx="12" cy="12" rx="3.8" ry="8.5"/><path d="M4 12h16"/></svg><span>Connected domains</span></a></dt><dd><?= $domainCount ?><span>Across your websites</span></dd></div>
                            <div><dt><a href="#email"><svg class="site-dashboard-metric-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="m4.5 7 7.5 6 7.5-6"/></svg><span>Email services</span></a></dt><dd><?= count($emailServices) ?><span><?= e((string) ($mailbox_metrics['active_mailboxes'] ?? 0)) ?> active mailboxes</span></dd></div>
                        </dl>
                    <?php endif; ?>
                    <?php if ($services && $serviceSearch !== ''): ?>
                        <p class="small text-muted mb-2"><?= $matchedServiceCount ?> matching <?= $matchedServiceCount === 1 ? 'service' : 'services' ?></p>
                        <?php if ($websiteStatus !== '' && !$visibleWebsites && $websiteServices): ?>
                            <p class="mb-3">
                                <a class="site-link" href="<?= e($websiteFilterUrl('', false)) ?>">Clear search and show all websites</a>
                            </p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php foreach ($serviceGroups as [$sectionId, $sectionTitle, $sectionServices, $emptyCopy]): ?>
                    <?php if ($sectionId === 'other-services' && !$sectionServices) { continue; } ?>
                    <?php if (($serviceSearch !== '' || ($sectionId === 'websites' && $websiteStatus !== '')) && $sectionServices): ?>
                        <?php $sectionServices = array_filter($sectionServices, $matchesService); ?>
                        <?php $emptyCopy = $sectionId === 'websites' && $websiteStatus !== ''
                            ? ($serviceSearch === '' ? 'No websites have this status.' : 'No websites match this status and search.')
                            : 'No matching services in this section.'; ?>
                    <?php endif; ?>
                    <section class="site-dashboard-group" aria-labelledby="<?= e($sectionId) ?>">
                    <h3 class="h6 mb-2" id="<?= e($sectionId) ?>" tabindex="-1"><?= e($sectionTitle) ?></h3>
                    <?php if ($sectionId === 'websites' && !$inCustomerSupport && $websiteServices): ?>
                        <?php if (count($websiteServices) > 1): ?>
                            <a href="/websites" class="btn btn-outline-secondary mb-2">Switch website</a>
                        <?php endif; ?>
                        <nav class="site-dashboard-tabs site-dashboard-website-filter mb-2" aria-label="Website status">
                            <?php foreach (DashboardWebsiteFilter::OPTIONS as $state => $label): ?>
                                <a class="site-link" href="<?= e($websiteFilterUrl($state)) ?>"<?= $websiteStatus === $state ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
                            <?php endforeach; ?>
                        </nav>
                        <?php if ($websiteStatus !== ''): ?>
                            <p class="small text-muted mb-2"><?= count($visibleWebsites) ?> matching <?= count($visibleWebsites) === 1 ? 'website' : 'websites' ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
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
                                $serviceStatusLabel = match ($status) {
                                    'pending' => 'Order pending',
                                    'awaiting_payment' => 'Payment needed',
                                    'queued' => 'Setup queued',
                                    'provisioning' => 'Being set up',
                                    'runtime_ready' => 'Not public yet',
                                    'suspending' => 'Pausing access',
                                    'suspended' => 'Access paused',
                                    'reactivating' => 'Restoring access',
                                    'failed' => 'Needs attention',
                                    default => ucfirst(str_replace('_', ' ', $status)),
                                };
                                $hasWebsite = $type === 'website_hosting' && is_array($service['website'] ?? null);
                                $builderAvailable = $status === 'active' && \App\Services\BuilderEnrollmentPolicy::allows($service);
                                $primaryLinks = $type === 'website_hosting'
                                    ? ['#site-health' => 'Launch checklist', '#website' => 'Website setup', '#primary-domain' => 'Manage domains', '#backups' => 'Backups']
                                    : ($type === 'email_service' ? ['#business-email' => 'Manage mailboxes', '#forwarders' => 'Email forwarders'] : []);
                                if ($hasWebsite && $status === 'active') {
                                    $primaryLinks += ['/forms' => 'Messages', '/statistics' => 'Statistics'];
                                } elseif (!$inCustomerSupport && $type === 'website_hosting' && $status === 'active') {
                                    $primaryLinks += ['/statistics' => 'Statistics'];
                                }
                            ?>
                            <article class="site-dashboard-service" aria-labelledby="dashboard-service-<?= $serviceId ?>">
                                <div class="site-dashboard-service-head">
                                    <div>
                                        <p class="text-muted small mb-1"><?= e($service['product_name']) ?> · <?= e($service['plan_name']) ?></p>
                                        <h4 class="h6 mb-1" id="dashboard-service-<?= $serviceId ?>" tabindex="-1"><?= e((string) ($service['name'] ?? $service['product_name'])) ?></h4>
                                    </div>
                                    <span class="<?= e(status_class($status)) ?>"><?= e($serviceStatusLabel) ?></span>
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
                                    <?php if ($type === 'website_hosting'): ?>
                                        <?php $address = DashboardServiceSearch::matchingDomain($service, $serviceSearch); ?>
                                        <?php if ($address !== null): ?>
                                            <a class="dashboard-address" href="#service-domains-<?= $serviceId ?>">
                                                <bdi><?= e($address) ?></bdi>
                                                <span class="visually-hidden"> — Go to domain tools</span>
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <div class="small text-muted">Billing: <?= e(ucfirst(str_replace('_', ' ', (string) $service['billing_status']))) ?></div>
                                    <div class="site-dashboard-service-actions">
                                        <?php if ($builderAvailable && $hasWebsite): ?>
                                            <a class="btn btn-primary" href="<?= e($serviceBase . '#site-content-hub-heading') ?>">Manage content</a>
                                            <a class="btn btn-outline-secondary" href="<?= e($serviceBase . '/builder') ?>">Edit design</a>
                                        <?php elseif ($type === 'email_service' && $status === 'active'): ?>
                                            <a class="btn btn-primary" href="<?= e($serviceBase . '#business-email') ?>">Manage email</a>
                                        <?php endif; ?>
                                        <a class="btn btn-outline-secondary" href="<?= e($serviceBase) ?>"><?= $type === 'email_service' ? 'Connection and service details' : 'View details' ?></a>
                                    </div>
                                    <?php if ($type === 'website_hosting' && $status === 'active' && $hasWebsite): ?>
                                        <nav class="site-dashboard-content-shortcuts" aria-label="Content shortcuts for <?= e((string) ($service['name'] ?? $service['product_name'])) ?>">
                                            <span>Everyday work</span>
                                            <a href="<?= e($serviceBase . '/forms') ?>">Form inbox</a>
                                            <?php if ($builderAvailable): ?>
                                                <a href="<?= e($serviceBase . '/articles') ?>">Blog</a>
                                                <a href="<?= e($serviceBase . '/store/products') ?>">Store</a>
                                            <?php endif; ?>
                                        </nav>
                                    <?php endif; ?>
                                    <?php if ($primaryLinks): ?>
                                        <details class="site-dashboard-more">
                                            <summary><?= $type === 'email_service' ? 'Email tools' : 'Website tools' ?></summary>
                                            <div class="site-dashboard-links" role="group" aria-label="Service tools">
                                                <?php foreach ($primaryLinks as $fragment => $label): ?><a href="<?= e($serviceBase . $fragment) ?>"><?= e($label) ?></a><?php endforeach; ?>
                                                <?php if ($builderAvailable): ?>
                                                    <?php if ($hasWebsite && !isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])): ?><a href="<?= e($serviceBase . '/media') ?>">Media library</a><?php endif; ?>
                                                    <?php foreach (['/articles'=>'Articles','/forum'=>'Forum','/store/products'=>'Products','/paid-access'=>'Paid access','/builder/releases'=>'Redirects and releases'] as $path=>$label): ?><a href="<?= e($serviceBase . $path) ?>"><?= e($label) ?></a><?php endforeach; ?>
                                                <?php endif; ?>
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
                                    <h4 class="h6" tabindex="-1" id="service-domains-<?= (int) $websiteService['id'] ?>"><?= e((string) ($websiteService['name'] ?? $websiteService['product_name'])) ?></h4>
                                    <?php $hasAttachedDomain = !empty($websiteService['dashboard_domains']); ?>
                                    <?php if ($hasAttachedDomain): ?>
                                        <ul class="mb-2 ps-4"><?php foreach ($websiteService['dashboard_domains'] as $domain): ?><li><?= e((string) $domain) ?></li><?php endforeach; ?></ul>
                                    <?php else: ?>
                                        <p class="small text-muted mb-2"><?= $inCustomerSupport ? 'Open the service to review its domains.' : 'No domains connected.' ?></p>
                                    <?php endif; ?>
                                    <div class="site-dashboard-links">
                                        <a href="<?= e($destination) ?>#primary-domain"><?= $hasAttachedDomain ? 'Review primary domain' : 'Connect or register a domain' ?></a>
                                        <a href="<?= e($destination) ?>#domains"><?= $hasAttachedDomain ? 'Manage connected domains' : 'See domain options' ?></a>
                                        <a href="<?= e($destination) ?>#dns-records">View DNS records</a>
                                        <a href="<?= e($destination) ?>#ssl">Manage SSL</a>
                                    </div>
                                    <?php if (!$inCustomerSupport && $hasAttachedDomain): ?>
                                        <a class="dashboard-back" href="#dashboard-service-<?= (int) $websiteService['id'] ?>">
                                            Back to website<span class="visually-hidden"> <?= e((string) ($websiteService['name'] ?? $websiteService['product_name'])) ?></span>
                                        </a>
                                    <?php endif; ?>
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
        <div class="col-12 site-dashboard-billing<?= $inCustomerSupport ? '' : ' site-dashboard-billing-owner' ?>">
            <div class="card table-card">
                <div class="card-body">
                    <?php if (!$inCustomerSupport): ?>
                    <section class="site-billing-subscriptions" aria-labelledby="subscriptions">
                    <div class="site-billing-section-heading">
                        <p class="site-billing-eyebrow">Your plans</p>
                        <h2 class="h5 mb-0" id="subscriptions" tabindex="-1">Subscriptions</h2>
                    </div>
                    <div class="vstack gap-3">
                        <?php if (empty($subscriptions)): ?>
                            <p class="text-muted mb-0">No subscriptions yet.</p>
                        <?php endif; ?>
                        <?php foreach (($subscriptions ?? []) as $subscription): ?>
                            <div class="border rounded p-3 site-dashboard-record site-billing-subscription">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($subscription['product_name']) ?></div>
                                        <div class="small text-muted"><?= e($subscription['plan_name']) ?> / Service status <?= e($subscription['service_status']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($subscription['status'])) ?>"><?= e($subscription['status']) ?></span>
                                </div>
                                <?php require __DIR__ . '/partials/subscription-billing-rate.php'; ?>
                                <?php require __DIR__ . '/partials/subscription-record-links.php'; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    </section>

                    <?php endif; ?>
                    <section class="site-billing-invoices" aria-labelledby="invoices">
                    <div class="site-invoice-intro">
                        <p class="site-billing-eyebrow">Payment records</p>
                        <h2 class="h5 mb-1" id="invoices" tabindex="-1">Invoices</h2>
                        <?php if (!$inCustomerSupport): ?>
                            <p class="small text-muted mb-0">See what needs payment and download summaries of paid or waived invoices.</p>
                            <?php if ($invoiceFilter['rows'] !== [] && $invoiceFilter['notice'] === '' && count($invoiceFilter['rows']) <= 5000): ?>
                                <a class="btn btn-outline-secondary mt-2" download href="<?= e('/dashboard?' . http_build_query(
                                    ['download_invoices'=>'1'] + $invoiceParams, '', '&', PHP_QUERY_RFC3986)) ?>">Download matching invoices (CSV)</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php
                    $invoiceGroups = ['payment' => [], 'history' => []];
                    $includesPaymentReview = false;
                    foreach ($invoiceFilter['rows'] as $invoice) {
                        $group = in_array($invoice['status'], ['unpaid', 'overdue'], true) ? 'payment' : 'history';
                        $invoiceGroups[$group][] = $invoice;
                        if ($group === 'payment' && (!empty($checkoutReview[(int)$invoice['id']])
                            || \App\Services\InvoicePaymentEvidence::needsReview(
                                $invoice['status'] ?? null, $invoice['paid_at'] ?? null, $invoice['saved_payment'] ?? null
                            ))) {
                            $includesPaymentReview = true;
                        }
                    }
                    $historyPage = $inCustomerSupport ? null : \App\Services\DashboardInvoiceFilter::historyPage(
                        $invoiceGroups['history'],
                        $invoiceHistoryPageInput ?? null,
                        in_array($checkoutReturn['payment'] ?? null, ['success', 'cancelled', 'pending'], true)
                            ? ($checkoutReturn['checkout_invoice'] ?? null) : null
                    );
                    $historyUrl = static function (int $page) use ($invoiceParams, $serviceParams): string {
                        $params = $invoiceParams + $serviceParams + ($page > 1 ? ['invoice_history_page'=>$page] : []);
                        return '/dashboard' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986))
                            . '#invoices-history-heading';
                    };
                    ?>
                    <?php if ($invoices !== [] || $invoiceParams !== [] || $invoiceFilter['notice'] !== ''): ?>
                        <form method="get" action="/dashboard#invoices" class="site-billing-filters mb-3" aria-label="Filter invoices">
                            <?php foreach ($serviceParams as $name => $value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
                            <?php if (!$inCustomerSupport): ?>
                                <?php if ($invoiceFilter['service'] !== ''): ?>
                                    <input type="hidden" name="invoice_service" value="<?= e($invoiceFilter['service']) ?>">
                                    <p class="small mb-2">Showing invoices billed only to this service. Invoices covering multiple services appear in the full list.
                                        <a class="site-link" href="<?= e($clearInvoiceServiceUrl) ?>">Clear service filter</a>
                                    </p>
                                <?php endif; ?>
                                <label class="form-label" for="invoice-search">Find by invoice number or billed service</label>
                                <input type="search" class="form-control mb-2" id="invoice-search" name="invoice_search" maxlength="120"
                                       value="<?= e($invoiceFilter['search']) ?>" placeholder="For example, #123 or Website hosting">
                                <details class="mb-2"<?= $invoiceDueActive ? ' open' : '' ?>>
                                    <summary class="fw-semibold py-2" style="min-height:44px">Filter by due date</summary>
                                    <p class="small text-muted" id="invoice-due-help">Use the due dates shown on your invoices. Leave either date blank to keep that side of the range open.</p>
                                    <div class="row g-2">
                                        <div class="col-12 col-sm-6 col-xl-12">
                                            <label class="form-label" for="invoice-due-from">Due from</label>
                                            <input type="date" class="form-control" id="invoice-due-from" name="invoice_due_from"
                                                   min="1000-01-01" max="9999-12-31" aria-describedby="invoice-due-help" value="<?= e($invoiceFilter['dueFrom']) ?>">
                                        </div>
                                        <div class="col-12 col-sm-6 col-xl-12">
                                            <label class="form-label" for="invoice-due-through">Due through</label>
                                            <input type="date" class="form-control" id="invoice-due-through" name="invoice_due_through"
                                                   min="1000-01-01" max="9999-12-31" aria-describedby="invoice-due-help" value="<?= e($invoiceFilter['dueThrough']) ?>">
                                        </div>
                                    </div>
                                    <?php if ($invoiceDueActive): ?><a class="site-link d-inline-block py-2" href="<?= e($clearInvoiceDatesUrl) ?>">Clear due dates</a><?php endif; ?>
                                </details>
                            <?php endif; ?>
                            <label class="form-label" for="invoice-status">Invoice status</label>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <select class="form-select w-auto" id="invoice-status" name="invoice_status">
                                    <?php foreach (\App\Services\DashboardInvoiceFilter::OPTIONS as $value=>$label): ?><option value="<?= e($value) ?>"<?= $invoiceFilter['type'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                </select>
                                <button class="btn btn-outline-secondary" type="submit">Filter invoices</button>
                                <?php if ($invoiceParams !== []): ?><a href="<?= e($clearAllInvoiceUrl) ?>">Show all invoices</a><?php endif; ?>
                            </div>
                        </form>
                    <?php endif; ?>
                    <?php if ($invoiceFilter['notice'] !== ''): ?><p class="alert alert-warning" role="alert"><?= e($invoiceFilter['notice']) ?></p><?php endif; ?>
                    <?php if ($invoiceParams !== [] && $invoices !== []): ?>
                        <p class="small text-muted" role="status"><?php if ($historyPage !== null && $historyPage['pages'] > 1): ?>
                            <?= count($invoiceFilter['rows']) ?> of <?= count($invoices) ?> saved invoices match your filters.
                        <?php else: ?>
                            Showing <?= count($invoiceFilter['rows']) ?> of <?= count($invoices) ?> saved invoices.
                        <?php endif; ?></p>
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
                                <?php if ($group === 'history' && $historyPage !== null && $historyPage['pages'] > 1): ?>
                                    <p class="small text-muted" role="status">Past invoices <?= $historyPage['first'] ?> to <?= $historyPage['last'] ?> of <?= $historyPage['total'] ?> matching records.</p>
                                <?php endif; ?>
                                <?php if ($group === 'payment' && !$inCustomerSupport && $invoiceFilter['notice'] === ''): ?>
                                    <?php $amountsDue = \App\Services\DashboardInvoiceFilter::amountsDue($groupInvoices); ?>
                                    <?php if ($amountsDue === null): ?>
                                        <p class="small text-muted">A total is unavailable because a matching invoice is missing a usable saved amount or currency.</p>
                                    <?php elseif ($amountsDue !== []): ?>
                                        <p class="small">Total on matching unpaid and overdue invoices: <strong><?= e(implode(' · ', $amountsDue)) ?></strong></p>
                                        <?php if ($includesPaymentReview): ?>
                                            <p class="small text-muted">This saved total includes invoices that need payment review. Check the notices below before trying to pay again.</p>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <div class="vstack gap-3">
                                    <?php foreach ($group === 'history' && $historyPage !== null ? $historyPage['rows'] : $groupInvoices as $invoice): ?>
                                        <?php
                                        $checkoutNeedsReview = $group === 'payment' && !empty($checkoutReview[(int)$invoice['id']]);
                                        $savedPaymentNeedsReview = $group === 'payment' && \App\Services\InvoicePaymentEvidence::needsReview(
                                            $invoice['status'] ?? null, $invoice['paid_at'] ?? null, $invoice['saved_payment'] ?? null
                                        );
                                        ?>
                                        <div class="border rounded p-3 site-dashboard-record site-billing-invoice" id="invoice-<?= (int) $invoice['id'] ?>" tabindex="-1" style="scroll-margin-top:5rem">
                                            <div class="site-invoice-heading">
                                                <div>
                                                    <div class="fw-semibold">Invoice #<?= e((string) $invoice['id']) ?></div>
                                                    <div class="small text-muted"><?= e((string) ucfirst($invoice['order_type'])) ?> charge</div>
                                                    <div class="small text-muted">Due <?= e((string) $invoice['due_at']) ?></div>
                                                    <?php if (!$inCustomerSupport && (int) ($invoice['billed_service_id'] ?? 0) > 0 && !empty($invoice['billed_service_name'])): ?>
                                                        <div class="small text-break">Service: <a href="/services/<?= (int) $invoice['billed_service_id'] ?>"><?= e((string) $invoice['billed_service_name']) ?></a></div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="site-invoice-amount">
                                                    <span class="<?= e(status_class($invoice['status'])) ?>"><?= e($invoice['status'] === 'waived' ? 'Payment waived' : $invoice['status']) ?></span>
                                                    <div class="fw-bold"><?= e(\App\Services\DashboardInvoiceFilter::invoiceAmount($invoice['total_amount'] ?? null, $invoice['currency'] ?? null) ?? 'Saved amount unavailable') ?></div>
                                                </div>
                                            </div>
                                            <?php
                                            // A return URL is navigation, never proof of payment.
                                            $returnState = $checkoutReturn['payment'] ?? null;
                                            $checkoutNotice = null;
                                            if (($checkoutReturn['checkout_invoice'] ?? null) === (string) $invoice['id']
                                                && in_array($returnState, ['success', 'cancelled', 'pending'], true)) {
                                                $checkoutNotice = match ($invoice['status']) {
                                                    'paid' => 'Payment confirmed. This invoice is paid.',
                                                    'unpaid', 'overdue' => match ($returnState) {
                                                        'success' => 'Payment has not been confirmed yet. If you submitted a payment, refresh this page before trying again.',
                                                        'pending' => 'This invoice is still awaiting payment confirmation. Check its status or contact support before starting another checkout.',
                                                        default => 'You left Stripe checkout. This invoice is still awaiting payment.',
                                                    },
                                                    default => null,
                                                };
                                            }
                                            ?>
                                            <?php if ($checkoutNotice !== null && !$checkoutNeedsReview && !$savedPaymentNeedsReview): ?>
                                                <?php
                                                $savedSetup = null;
                                                if (!$inCustomerSupport && $invoice['status'] === 'paid' && $invoice['order_type'] === 'initial'
                                                    && (int) ($invoice['billed_service_id'] ?? 0) > 0) {
                                                    $savedSetup = match ($invoice['billed_service_status'] ?? null) {
                                                        'queued' => 'Service setup is queued. There is no need to pay this invoice again.',
                                                        'provisioning' => 'Service setup is in progress.',
                                                        'runtime_ready' => 'Setup is prepared, but public access is still on hold.',
                                                        'active' => 'The service is marked active. Open the service to see its current access details.',
                                                        'suspending', 'suspended', 'reactivating' => 'Service access is on hold. Open the service to review its status.',
                                                        'failed' => 'Setup needs attention. Contact support with this invoice number before placing another order.',
                                                        default => 'The saved service status does not confirm that setup has started yet.',
                                                    };
                                                }
                                                ?>
                                                <p class="small bg-body-tertiary border rounded p-2 mb-0" role="status"><?= e($checkoutNotice) ?></p>
                                                <?php if ($savedSetup !== null): ?><p class="small mb-0"><?= e($savedSetup) ?></p><?php endif; ?>
                                            <?php endif; ?>
                                            <?php if ($invoice['status'] === 'waived'): ?>
                                                <p class="small mb-0">No payment was collected for this invoice. Future invoices follow your normal plan terms.</p>
                                            <?php elseif ($group === 'payment'): ?>
                                                <?php if ($savedPaymentNeedsReview): ?>
                                                    <div class="small text-warning-emphasis bg-warning-subtle border border-warning-subtle rounded p-2" role="status">
                                                        <strong>Payment information is already recorded.</strong>
                                                        Before trying again, contact SiteCritter support and include invoice #<?= (int)$invoice['id'] ?>.
                                                    </div>
                                                <?php elseif ($checkoutNeedsReview): ?>
                                                    <div class="small text-warning-emphasis bg-warning-subtle border border-warning-subtle rounded p-2" role="status">
                                                        <strong>Checkout needs review.</strong>
                                                        <?php if (($checkoutReturn['checkout_invoice'] ?? null) === (string)$invoice['id'] && $returnState === 'success'): ?>
                                                            Payment has not been confirmed yet. Keep any payment confirmation for support.
                                                        <?php else: ?>
                                                            An earlier payment link hasn’t been confirmed.
                                                        <?php endif; ?>
                                                        Before trying again, contact SiteCritter support and include invoice #<?= (int)$invoice['id'] ?>.
                                                    </div>
                                                <?php elseif (!empty($stripe_checkout_enabled)): ?>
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
                                            <?php if (!$inCustomerSupport && \App\Services\PlatformSuperAdmin::isDirectSession()): ?>
                                                <a class="btn btn-outline-secondary btn-sm mt-1 align-self-start" style="min-height:44px"
                                                   href="/billing/invoices/<?= (int) $invoice['id'] ?>"
                                                   aria-label="Review charges for invoice #<?= (int) $invoice['id'] ?>">Review charges</a>
                                            <?php endif; ?>
                                            <?php if (!$inCustomerSupport && in_array($invoice['status'], ['paid', 'waived'], true)): ?>
                                                <a class="btn btn-outline-secondary btn-sm mt-1 align-self-start"
                                                   href="/billing/invoices/<?= (int) $invoice['id'] ?>/summary"
                                                   aria-label="Download summary for invoice #<?= (int) $invoice['id'] ?>">Download invoice summary</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($group === 'history' && $historyPage !== null && $historyPage['pages'] > 1): ?>
                                    <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Invoice history pages">
                                        <?php if ($historyPage['page'] > 1): ?>
                                            <a class="btn btn-outline-secondary" style="min-height:44px" href="<?= e($historyUrl($historyPage['page'] - 1)) ?>">Newer past invoices</a>
                                        <?php endif; ?>
                                        <?php if ($historyPage['page'] < $historyPage['pages']): ?>
                                            <a class="btn btn-outline-secondary" style="min-height:44px" href="<?= e($historyUrl($historyPage['page'] + 1)) ?>">Older past invoices</a>
                                        <?php endif; ?>
                                    </nav>
                                <?php endif; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    </section>
                </div>
            </div>

            <?php if (!$inCustomerSupport): ?>
            <div class="card table-card mt-4">
                <div class="card-body">
                    <div class="site-dashboard-service-head mb-3">
                        <h2 class="h5 mb-0" id="updates" tabindex="-1">Recent updates</h2>
                        <a class="site-link" href="/account">Account settings</a>
                    </div>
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
