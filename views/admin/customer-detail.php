<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/customer-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$billedServiceId, $billedServiceName, $checkoutReview, $customer, $domain] = $scope('billedServiceId', 'billedServiceName', 'checkoutReview', 'customer', 'domain');
    [$freePlan, $freePlans, $invoice, $invoiceServiceRecord, $rawHostingAccess] = $scope('freePlan', 'freePlans', 'invoice', 'invoiceServiceRecord', 'rawHostingAccess');
    [$rawHostingApprovalReceipt, $rawHostingOfferState, $service, $subscription, $supportEnabled] = $scope('rawHostingApprovalReceipt', 'rawHostingOfferState', 'service', 'subscription', 'supportEnabled');
}
?><div class="container py-4 site-admin">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1"><?= e($customer['name']) ?></h1>
            <p class="text-muted mb-0"><?= e($customer['billing_email']) ?></p>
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
            <a class="btn btn-outline-secondary" href="/admin/customers">Back to customers</a>
        </div>
    </div>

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

    <?php if (!empty($supportEnabled)): ?>
        <p class="text-muted mb-4">Open this customer's workspace for up to 10 minutes. No customer login is needed. Open sites, edit supported drafts, order services, and view invoices from the customer’s workspace.</p>
    <?php endif; ?>

    <?php if (isset($rawHostingAccess, $rawHostingApprovalReceipt) && ($rawHostingAccess || ($customer['status'] ?? null) === 'active')): ?>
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
                <p>Record approval for selected customers who manage their own website files without Builder. Approval applies to new orders. Removing it does not cancel existing orders or invoices, and does not change existing sites.</p>
                <form method="post" action="/admin/customers/<?= (int) $customer['id'] ?>/raw-hosting-access">
                    <?= csrf_input() ?>
                    <input type="hidden" name="approval_receipt" value="<?= e($rawHostingApprovalReceipt) ?>">
                    <button class="btn btn-outline-primary" type="submit" name="access" value="<?= $rawHostingAccess ? 'revoke' : 'grant' ?>"><?= $rawHostingAccess ? 'Block new raw hosting orders' : 'Record raw hosting approval' ?></button>
                </form>
            </div>
        </section>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Services</h2>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Customer services table">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Service</th><th>Status</th><th>Billing</th></tr></thead>
                            <tbody>
                                <?php if ($customer['services'] === []): ?><tr><td colspan="3" class="text-muted">No services are attached to this customer.</td></tr><?php endif; ?>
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
            <div class="card table-card mb-4" id="customer-invoices" tabindex="-1">
                <div class="card-body">
                    <h2 class="h5 mb-2">Invoices</h2>
                    <?php if (!empty($invoiceServiceRecord)): ?>
                        <p class="text-break"><strong>Filtered to:</strong> <?= e($invoiceServiceRecord['name']) ?> (service #<?= (int) $invoiceServiceRecord['id'] ?>).</p>
                        <p class="small text-muted">This view includes only invoices that identify this one saved service.</p>
                        <a class="site-link d-inline-flex align-items-center mb-2" style="min-height:44px" href="/admin/customers/<?= (int) $customer['id'] ?>#customer-invoices">Show all customer invoices</a>
                    <?php endif; ?>
                    <p class="small text-muted">Open the linked service to investigate an invoice. A link is shown only when the saved invoice identifies one service for this customer. No payment is taken from this view.</p>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Customer invoices table">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">ID</th><th scope="col">Type</th><th scope="col">Billed service</th><th scope="col">Status</th><th scope="col">Total</th><th scope="col">Due</th></tr></thead>
                            <tbody>
                                <?php if ($customer['invoices'] === []): ?><tr><td colspan="6" class="text-muted"><?= !empty($invoiceServiceRecord) ? 'No invoices identify this one saved service.' : 'No invoice records for this customer.' ?></td></tr><?php endif; ?>
                                <?php foreach ($customer['invoices'] as $invoice): ?>
                                    <tr>
                                        <td>#<?= e((string) $invoice['id']) ?></td>
                                        <td><?= e($invoice['order_type']) ?></td>
                                        <td>
                                            <?php
                                            $billedServiceId = \App\Services\CustomerSupportGrants::id($invoice['billed_service_id'] ?? null);
                                            $billedServiceName = $invoice['billed_service_name'] ?? '';
                                            ?>
                                            <?php if ($billedServiceId !== null && is_string($billedServiceName) && trim($billedServiceName) !== ''): ?>
                                                <a class="d-inline-flex align-items-center text-break" style="min-height:44px" href="/admin/services/<?= $billedServiceId ?>"><?= e($billedServiceName) ?></a>
                                            <?php else: ?>
                                                <span class="text-muted">No single service on record</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="<?= e(status_class($invoice['status'])) ?>"><?= e($invoice['status']) ?></span>
                                            <?php if (!empty($checkoutReview[(int)$invoice['id']])): ?>
                                                <p class="small mb-0"><strong>Checkout needs review.</strong> Check the earlier provider attempt before offering another payment link.</p>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e(\App\Services\DashboardInvoiceFilter::invoiceAmount($invoice['total_amount'] ?? null, $invoice['currency'] ?? null) ?? 'Saved amount unavailable') ?></td>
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
