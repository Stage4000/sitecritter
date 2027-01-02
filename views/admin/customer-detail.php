<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/customer-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$billedServiceId, $billedServiceName, $checkoutReview, $customer, $domain] = $scope('billedServiceId', 'billedServiceName', 'checkoutReview', 'customer', 'domain');
    [$freePlan, $freePlans, $invoice, $invoiceServiceRecord, $rawHostingAccess] = $scope('freePlan', 'freePlans', 'invoice', 'invoiceServiceRecord', 'rawHostingAccess');
    [$rawHostingApprovalReceipt, $rawHostingOfferState, $service, $subscription, $supportEnabled] = $scope('rawHostingApprovalReceipt', 'rawHostingOfferState', 'service', 'subscription', 'supportEnabled');
}
$rawAccessVisible = isset($rawHostingAccess, $rawHostingApprovalReceipt)
    && ($rawHostingAccess || ($customer['status'] ?? null) === 'active');
$accountId = (int) $customer['id'];
$filteredInvoices = !empty($invoiceServiceRecord);
$sections = [
    'services' => 'Services',
    'invoices' => $filteredInvoices ? 'Filtered invoices' : 'Invoices',
    'subscriptions' => 'Subscriptions',
    'domains' => 'Domains',
];
$reviewIds = [];
// Preserve the order and scope of the visible invoices. A review flag grants no additional access.
foreach ($customer['invoices'] as $invoice) {
    if (!empty($checkoutReview[(int) $invoice['id']])) {
        $reviewIds[] = (int) $invoice['id'];
    }
}
?>
<div class="container py-4 site-admin account-record" data-account-id="<?= $accountId ?>">
    <?php require __DIR__ . '/partials/customer-record-style.php'; ?>
    <script src="/assets/account-review.js" defer></script>
    <header class="record-header" id="customer-account" tabindex="-1">
        <div class="record-identity">
            <svg width="52" height="52" viewBox="0 0 52 52" fill="none" aria-hidden="true" focusable="false">
                <rect width="52" height="52" rx="15" fill="var(--dash-next)"/>
                <path d="M10 16h29v22H10z" fill="var(--dash-surface)" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <circle cx="20" cy="24" r="3" fill="currentColor"/>
                <path d="M15 32c1-5 9-5 10 0m4-8h5m-5 5h3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <path d="M39 6l2.7 6.3L48 15l-6.3 2.7L39 24l-2.7-6.3L30 15l6.3-2.7z" fill="currentColor"/>
            </svg>
            <div>
                <div class="record-label">
                    Customer #<?= $accountId ?>
                    <?php if (!empty($customer['status'])): ?>
                        <span class="<?= e(status_class($customer['status'])) ?>"><?= e($customer['status']) ?></span>
                    <?php endif; ?>
                </div>
                <h1 class="h3 mb-1"><bdi><?= e($customer['name']) ?></bdi></h1>
                <p class="text-muted mb-0"><bdi><?= e($customer['billing_email']) ?></bdi></p>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (!empty($supportEnabled)): ?>
                <form method="post" action="/admin/customers/<?= e((string) $customer['id']) ?>/switch">
                    <?= csrf_input() ?>
                    <input type="hidden" name="customer_workspace" value="1">
                    <button type="submit" class="btn btn-primary">Sign in as customer</button>
                </form>
            <?php elseif (($customer['status'] ?? null) === 'active'): ?>
                <form method="post" action="/admin/customers/<?= e((string) $customer['id']) ?>/preview">
                    <?= csrf_input() ?>
                    <button type="submit" class="btn btn-outline-primary">Preview dashboard (read-only)</button>
                </form>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" data-directory-back href="/admin/customers">Back to customers</a>
        </div>
        <?php if (!empty($supportEnabled)): ?>
            <p class="text-muted small mb-0">Signing in opens this workspace for up to 10 minutes. You can edit supported drafts, order services and view invoices without a customer login.</p>
        <?php endif; ?>
    </header>
    <nav class="record-jumps" aria-label="Customer account sections">
        <?php foreach ($sections as $key => $section): ?>
            <a href="#customer-<?= e($key) ?>"><?= e($section) ?> <span><?= count($customer[$key] ?? []) ?></span></a>
        <?php endforeach; ?>
        <?php if (!empty($freePlans) || $rawAccessVisible): ?>
            <a href="#customer-approvals">Hosting approvals</a>
        <?php endif; ?>
    </nav>
    <?php if ($reviewIds): ?>
        <aside class="record-reviews" id="checkout-reviews" tabindex="-1" aria-label="Checkouts needing review">
            <strong><?= count($reviewIds) ?> <?= count($reviewIds) === 1 ? 'checkout needs' : 'checkouts need' ?> review</strong>
            <a href="#invoice-<?= $reviewIds[0] ?>">Review invoice #<?= $reviewIds[0] ?></a>
        </aside>
    <?php endif; ?>

    <?php if ($customer['services'] || $customer['invoices']): ?>
        <div class="record-finder" role="search" aria-label="Find a service or invoice" hidden>
            <label for="account-lookup">Find a service or invoice</label>
            <div class="record-finder-controls">
                <input class="form-control" id="account-lookup" type="search" maxlength="120" autocomplete="off"
                       spellcheck="false" aria-describedby="account-lookup-help" aria-controls="account-matches">
                <button type="button" class="btn btn-outline-primary" data-find>Find</button>
            </div>
            <p id="account-lookup-help">Use a service name or an exact number such as #123.<?= $filteredInvoices ? ' Only invoices for the selected service are included.' : '' ?></p>
            <p role="status" aria-atomic="true"></p>
            <ul class="list-unstyled mb-0" id="account-matches" aria-label="Matching records"></ul>
        </div>
    <?php endif; ?>

    <section id="customer-services" tabindex="-1" aria-labelledby="customer-services-heading" class="record-panel">
        <h2 id="customer-services-heading">Services</h2>
        <?php if (!$customer['services']): ?>
            <p class="text-muted mb-0">No services are attached to this customer.</p>
        <?php else: ?>
            <ul class="record-services list-unstyled mb-0" role="list">
                <?php foreach ($customer['services'] as $service): ?>
                    <?php
                    $serviceId = (int) $service['id'];
                    $serviceName = trim((string) ($service['name'] ?? ''));
                    $isSelected = $filteredInvoices && $serviceId === (int) $invoiceServiceRecord['id'];
                    ?>
                    <li id="account-service-<?= $serviceId ?>" tabindex="-1">
                        <div>
                            <span class="record-label">Service #<?= $serviceId ?></span>
                            <h3 class="h6 fw-bold mb-1"><bdi><?= e($serviceName !== '' ? $serviceName : $service['product_name']) ?></bdi></h3>
                            <div class="small text-muted">
                                <?php if ($serviceName !== ''): ?><bdi><?= e($service['product_name']) ?></bdi> · <?php endif; ?>
                                <bdi><?= e($service['plan_name']) ?></bdi>
                            </div>
                        </div>
                        <dl class="record-status">
                            <div>
                                <dt>Status</dt>
                                <dd><span class="<?= e(status_class($service['status'])) ?>"><?= e(str_replace('_', ' ', $service['status'])) ?></span></dd>
                            </div>
                            <div>
                                <dt>Billing</dt>
                                <dd><span class="<?= e(status_class($service['billing_status'])) ?>"><?= e(str_replace('_', ' ', $service['billing_status'])) ?></span></dd>
                            </div>
                        </dl>
                        <div class="record-actions">
                            <a class="btn btn-outline-primary" href="/admin/services/<?= $serviceId ?>">Open service<span class="visually-hidden"> #<?= $serviceId ?></span></a>
                            <a data-account-scope href="<?= $isSelected ? '' : '/admin/customers/' . $accountId . '?invoice_service=' . $serviceId ?>#customer-invoices"<?= $isSelected ? ' aria-current="true"' : '' ?>>
                                View invoices<span class="visually-hidden"> for service #<?= $serviceId ?></span>
                            </a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section id="customer-invoices" tabindex="-1" aria-labelledby="customer-invoices-heading" class="record-panel">
        <div class="record-invoice-heading">
            <h2 id="customer-invoices-heading">Invoices</h2>
            <a href="#customer-account">Customer #<?= $accountId ?> · <bdi><?= e($customer['name']) ?></bdi></a>
            <button class="btn btn-outline-secondary" type="button" data-invoice-back hidden>Back to results</button>
            <a href="/admin/customers" data-invoice-directory>Customer directory</a>
        </div>
        <?php if ($filteredInvoices): ?>
            <div class="record-filter">
                <div>
                    <strong>Showing invoices for <?= e($invoiceServiceRecord['name']) ?> (service #<?= (int) $invoiceServiceRecord['id'] ?>)</strong>
                    <p class="small text-muted mb-0">Only invoices linked to this service alone are shown.</p>
                </div>
                <a href="#account-service-<?= (int) $invoiceServiceRecord['id'] ?>">Find service #<?= (int) $invoiceServiceRecord['id'] ?></a>
                <a data-account-scope href="/admin/customers/<?= $accountId ?>#customer-invoices">Show all customer invoices</a>
            </div>
        <?php endif; ?>
        <?php if (!$customer['invoices']): ?>
            <p class="text-muted mb-0"><?= $filteredInvoices ? 'No invoices identify this one saved service.' : 'No invoice records for this customer.' ?></p>
        <?php else: ?>
            <p class="small text-muted">
                Open the billed service to investigate a charge. This view does not take payments.
                <?php if ($reviewIds): ?>
                    For flagged invoices, check the earlier provider attempt before offering another payment link.
                    <a href="#checkout-reviews">Review flagged checkouts</a>
                <?php endif; ?>
            </p>
            <table class="record-invoices" aria-labelledby="customer-invoices-heading" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Invoice</th>
                        <th scope="col" role="columnheader">Type</th>
                        <th scope="col" role="columnheader">Billed service</th>
                        <th scope="col" role="columnheader">Status</th>
                        <th scope="col" role="columnheader">Total</th>
                        <th scope="col" role="columnheader">Due</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php $reviewIndex = 0; ?>
                    <?php foreach ($customer['invoices'] as $invoice): ?>
                        <?php
                        $billedServiceId = \App\Services\CustomerSupportGrants::id($invoice['billed_service_id'] ?? null);
                        $billedServiceName = $invoice['billed_service_name'] ?? '';
                        $invoiceId = (int) $invoice['id'];
                        ?>
                        <tr role="row" id="invoice-<?= $invoiceId ?>" tabindex="-1">
                            <td>#<?= $invoiceId ?></td>
                            <td><?= e(str_replace('_', ' ', $invoice['order_type'])) ?></td>
                            <td>
                                <?php if ($billedServiceId !== null && is_string($billedServiceName) && trim($billedServiceName) !== ''): ?>
                                    <a href="/admin/services/<?= $billedServiceId ?>"><?= e($billedServiceName) ?></a>
                                    <div class="small text-muted">Service #<?= $billedServiceId ?></div>
                                <?php else: ?>
                                    <span class="text-muted">No single service on record</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="<?= e(status_class($invoice['status'])) ?>"><?= e(str_replace('_', ' ', $invoice['status'])) ?></span>
                                <?php if (!empty($checkoutReview[$invoiceId])): ?>
                                    <p class="record-review-note"><strong>Checkout needs review.</strong></p>
                                    <?php $reviewIndex++; ?>
                                    <?php if (isset($reviewIds[$reviewIndex])): ?>
                                        <a href="#invoice-<?= $reviewIds[$reviewIndex] ?>">Next review #<?= $reviewIds[$reviewIndex] ?></a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><?= e(\App\Services\DashboardInvoiceFilter::invoiceAmount($invoice['total_amount'] ?? null, $invoice['currency'] ?? null) ?? 'Saved amount unavailable') ?></td>
                            <td><?= e((string) ($invoice['due_at'] ?? 'No due date')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <div class="record-related">
        <section id="customer-subscriptions" tabindex="-1" aria-labelledby="customer-subscriptions-heading" class="record-panel">
            <h2 id="customer-subscriptions-heading">Subscriptions</h2>
            <?php if (empty($customer['subscriptions'])): ?>
                <p class="text-muted mb-0">No subscriptions recorded.</p>
            <?php endif; ?>
            <?php foreach (($customer['subscriptions'] ?? []) as $subscription): ?>
                <?php
                $billedServiceId = \App\Services\CustomerSupportGrants::id($subscription['bound_service_id'] ?? null);
                if ($billedServiceId === null || !isset($subscription['plan_name'], $subscription['product_name'])): ?>
                    <div class="record-item">
                        <strong>Service match unavailable</strong>
                        <p class="mb-0">Check this subscription against the original order before quoting a rate.</p>
                    </div>
                    <?php continue; ?>
                <?php endif; ?>
                <?php
                $rate = \App\View\AdminSubscriptionReview::rate($subscription);
                $scheduled = $subscription['status'] === 'active' && $subscription['service_status'] !== 'terminated';
                $end = $subscription['current_period_ends_at'] ?? null;
                $next = $subscription['next_invoice_at'] ?? null;
                $sameDate = $scheduled && $end === $next && \App\Support\SavedTimestamp::parse($end) !== null;
                $currentScope = $filteredInvoices && (int) $invoiceServiceRecord['id'] === $billedServiceId;
                ?>
                <article class="record-item record-contract" aria-labelledby="contract-service-<?= $billedServiceId ?>">
                    <div class="record-label">
                        <span>Service #<?= $billedServiceId ?></span>
                        <span class="<?= e(status_class($subscription['status'])) ?>"><?= e(str_replace('_', ' ', $subscription['status'])) ?></span>
                    </div>
                    <h3 id="contract-service-<?= $billedServiceId ?>" class="h6 fw-bold mb-1"><bdi><?= e($subscription['service_name']) ?></bdi></h3>
                    <p class="small text-muted mb-0"><?= e($subscription['product_name']) ?> · <?= e($subscription['plan_name']) ?></p>
                    <?php if ($rate !== null): ?>
                        <div class="contract-rate">
                            <span>Saved rate</span>
                            <div><strong><?= e($rate['amount']) ?> USD</strong> <?= e($rate['period']) ?></div>
                            <?php if ($rate['inboxes'] !== null): ?>
                                <small><?= $rate['inboxes'] ?> <?= $rate['inboxes'] === 1 ? 'inbox' : 'inboxes' ?> at <?= e($rate['unit']) ?> USD each</small>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($scheduled): ?>
                        <p class="contract-rate contract-warning"><span>Rate needs review</span>Check the order and purchased allowance.</p>
                    <?php endif; ?>
                    <div class="contract-footer">
                        <dl class="record-status">
                            <div>
                                <dt><?= $sameDate ? 'Period end and next invoice on record' : 'Saved period end' ?></dt>
                                <dd><?= e(\App\View\AdminSubscriptionReview::date($end)) ?></dd>
                            </div>
                            <?php if ($scheduled && !$sameDate): ?>
                                <div>
                                    <dt>Next invoice on record</dt>
                                    <dd><?= e(\App\View\AdminSubscriptionReview::date($next)) ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                        <div class="record-actions">
                            <a data-account-scope href="<?= $currentScope ? '' : '/admin/customers/' . $accountId . '?invoice_service=' . $billedServiceId ?>#customer-invoices">
                                Invoice history<span class="visually-hidden"> for service #<?= $billedServiceId ?></span>
                            </a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
        <section id="customer-domains" tabindex="-1" aria-labelledby="customer-domains-heading" class="record-panel">
            <h2 id="customer-domains-heading">Domains</h2>
            <?php if (!$customer['domains']): ?>
                <p class="text-muted mb-0">No domains attached.</p>
            <?php endif; ?>
            <?php foreach ($customer['domains'] as $domain): ?>
                <div class="record-item">
                    <div class="record-label">
                        Service #<?= (int) $domain['service_id'] ?>
                        <span class="<?= e(status_class($domain['status'])) ?>"><?= e(str_replace('_', ' ', $domain['status'])) ?></span>
                    </div>
                    <strong><bdi><?= e($domain['domain_name']) ?></bdi></strong>
                    <?php if (!empty($domain['registrar_provider'])): ?>
                        <div class="small text-muted">Registrar <?= e((string) $domain['registrar_provider']) ?> · <?= e((string) ($domain['registrar_status'] ?? 'pending')) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($domain['expires_at'])): ?>
                        <div class="small text-muted">Expires <?= e((string) $domain['expires_at']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
    </div>

    <?php if (!empty($freePlans) || $rawAccessVisible): ?>
        <h2 id="customer-approvals" tabindex="-1" class="h5 fw-bold mt-4">Hosting approvals</h2>
    <?php endif; ?>
    <?php if (!empty($freePlans)): ?>
        <details class="mb-4">
            <summary>Approve one free website for this customer</summary>
            <form method="post" action="/admin/customers/<?= (int) $customer['id'] ?>/free-website-enrollment" class="mt-2">
                <?= csrf_input() ?>
                <label class="form-label" for="free-enrollment-plan">Free hosting plan</label>
                <select id="free-enrollment-plan" name="plan_id" class="form-select mb-2" required>
                    <?php foreach ($freePlans as $freePlan): ?>
                        <option value="<?= (int) $freePlan['id'] ?>"><?= e($freePlan['product_name'] . ' / ' . $freePlan['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p>The customer can start one site on this plan from the catalog. This approval does not start provisioning.</p>
                <button class="btn btn-outline-primary" type="submit">Approve free website</button>
            </form>
        </details>
    <?php endif; ?>
    <?php if ($rawAccessVisible): ?>
        <section class="card table-card mb-4" aria-labelledby="raw-hosting-access-heading">
            <div class="card-body">
                <h2 class="h5" id="raw-hosting-access-heading">Raw hosting eligibility</h2>
                <p>Customer approval: <strong><?= $rawHostingAccess ? 'Approved' : 'Not approved' ?></strong></p>
                <p class="text-muted"><?= e(match ($rawHostingOfferState ?? 'unknown') {
                    'paused' => 'Pilot sales are paused. Recording approval will not show a plan in the customer catalog.',
                    'plan_unavailable' => 'No pilot plan is selected. Approval alone will not show a plan.',
                    'settlement_unavailable' => 'Checkout or payment confirmation is not configured. The offer remains hidden.',
                    'plan_inactive_or_missing' => 'The selected plan or its product is missing or inactive. Review the pilot plan before offering it.',
                    'plan_not_eligible' => 'The selected plan is not a paid custom hosting pilot plan without Builder. Review the plan type and eligibility.',
                    'unsupported_price' => 'The plan price or billing terms cannot be used for paid pilot checkout. Review them before offering it.',
                    'runtime_recovery_unavailable' => 'File or database recovery is not available for this hosting runtime. Keep the offer hidden.',
                    'runtime_operations_unavailable' => 'The hosting runtime cannot yet provision, suspend and reactivate sites. Keep the offer hidden.',
                    'configured' => 'The pilot offer is configured. Only active, approved customers can see it. This does not verify that hosting is ready.',
                    default => 'Offer availability could not be verified. Do not promise a plan is available.',
                }) ?></p>
                <?php if ($rawHostingAccess && ($customer['status'] ?? null) !== 'active'): ?>
                    <p class="text-muted">This account is not active and cannot place new orders even while approved.</p>
                <?php endif; ?>
                <p>Only approve a custom site after the platform owner agrees to manage it. This exception does not give the customer direct file or database access. Approval applies to new orders. Removing it does not cancel existing orders or invoices, and does not change existing sites.</p>
                <form method="post" action="/admin/customers/<?= (int) $customer['id'] ?>/raw-hosting-access">
                    <?= csrf_input() ?>
                    <input type="hidden" name="approval_receipt" value="<?= e($rawHostingApprovalReceipt) ?>">
                    <button class="btn btn-outline-primary" type="submit" name="access" value="<?= $rawHostingAccess ? 'revoke' : 'grant' ?>"><?= $rawHostingAccess ? 'Block new raw hosting orders' : 'Record raw hosting approval' ?></button>
                </form>
            </div>
        </section>
    <?php endif; ?>
</div>
