<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/invoice-details' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$back, $currency, $dueAt, $hasServiceContext, $hostingCoverage] = $scope('back', 'currency', 'dueAt', 'hasServiceContext', 'hostingCoverage');
    [$initialService, $invoiceBrand, $invoiceNumber, $invoiceStatus, $invoiceTotal, $line] = $scope('initialService', 'invoiceBrand', 'invoiceNumber', 'invoiceStatus', 'invoiceTotal', 'line');
    [$lines, $linesLimited, $openRenewalService, $paidAt, $quotedHostingCoverage] = $scope('lines', 'linesLimited', 'openRenewalService', 'paidAt', 'quotedHostingCoverage');
    [$checkoutNeedsReview, $paymentNeedsReview, $renewalInvoice, $renewalWindow, $termsNeedReview] = $scope('checkoutNeedsReview', 'paymentNeedsReview', 'renewalInvoice', 'renewalWindow', 'termsNeedReview');
    [$recordedDifference, $renewalMessage, $renewalService, $statusLabel] = $scope('recordedDifference', 'renewalMessage', 'renewalService', 'statusLabel');
}
?><?php
$back = '/dashboard?invoice_search=%23' . (int) $invoiceNumber . '#invoice-' . (int) $invoiceNumber;
$statusLabel = match ($invoiceStatus) {
    'paid'=>'Paid', 'unpaid'=>'Unpaid', 'overdue'=>'Overdue',
    'waived'=>'Payment waived', 'void'=>'Void', 'cancelled'=>'Cancelled',
    default=>'Other saved status',
};
$linkedService = $initialService ?? $openRenewalService ?? $renewalService ?? null;
$hasServiceContext = isset($quotedHostingCoverage) || isset($hostingCoverage) || isset($linkedService);
$reviewService = in_array($linkedService['status'] ?? null, ['on_hold', 'suspended', 'suspending', 'terminated'], true);
$reviewCharges = $linesLimited || isset($recordedDifference);
// Keep the breakdown request first when the invoice itself does not balance.
$reviewTerms = !$reviewCharges && !empty($termsNeedReview);
$showSupport = !empty($paymentNeedsReview) || !empty($checkoutNeedsReview) || $reviewTerms || $reviewService || $reviewCharges;
// Keep the handoff to the invoice number and a fixed question. Do not include
// amounts, charge descriptions, account details or provider information.
$supportQuestion = match (true) {
    !empty($paymentNeedsReview) => 'Please check the payment status before I try again.',
    !empty($checkoutNeedsReview) => 'Please check the earlier checkout before I try again.',
    $reviewTerms && !empty($renewalInvoice) => 'Could you confirm the quantity and monthly rate for this renewal before I pay?',
    $reviewTerms => 'Could you confirm my monthly price and renewal terms before I pay?',
    $reviewService => 'Could you check access to the service on this invoice and let me know what to do next?',
    $reviewCharges, $lines === [] => 'Could you send a complete breakdown of the invoice total?',
    default => 'Could you help me understand the charges on this invoice?',
};
?>
<div class="site-workspace site-invoice">
    <link rel="stylesheet" href="/assets/invoice-details.css?v=renewal-access-1">
    <div class="site-invoice-actions">
        <a class="site-workspace-home" href="<?= e($back) ?>">Back to this invoice on the dashboard</a>
        <button class="btn btn-outline-secondary" id="print-invoice" type="button" hidden>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                <path d="M6 8V3h12v5M6 17H3V8h18v9h-3M6 13h12v8H6zM16 10.5h2"/>
            </svg>
            Print or save PDF
        </button>
        <noscript>Use your browser’s Print menu to keep a copy.</noscript>
    </div>
    <script src="/assets/invoice-print.js?v=invoice-print-review-20261225" defer></script>
    <div class="site-invoice-imprint"><?= e($invoiceBrand ?? 'SiteCritter') ?></div>
    <section class="site-invoice-hero" aria-labelledby="invoice-record-heading">
        <div class="site-invoice-hero-body">
            <div>
                <p class="site-invoice-eyebrow" id="invoice-record-heading">Saved invoice</p>
                <h1>Invoice #<?= (int) $invoiceNumber ?></h1>
                <?php if ($invoiceStatus === 'waived'): ?>
                    <p>No payment was collected for this invoice.</p>
                <?php elseif (!empty($paymentNeedsReview)): ?>
                    <p class="site-invoice-payment-review">This invoice still shows <?= e(strtolower($statusLabel)) ?>, but payment information is already recorded. Check with support before paying again.</p>
                <?php elseif (!empty($checkoutNeedsReview)): ?>
                    <p class="site-invoice-payment-review">We couldn’t confirm an earlier checkout. Keep any payment confirmation and contact support before trying again.</p>
                <?php elseif ($reviewTerms): ?>
                    <p class="site-invoice-payment-review">We couldn’t confirm your monthly price<?= !empty($renewalInvoice) ? ' and quantity' : '' ?>. Check the renewal terms with support before paying.</p>
                <?php elseif (in_array($invoiceStatus, ['unpaid', 'overdue'], true)): ?>
                    <?php if ($reviewService): ?>
                        <p class="site-invoice-payment-review">Service access may be restricted. Check the service below before paying.</p>
                    <?php elseif ($reviewCharges): ?>
                        <p class="site-invoice-payment-review">The charge breakdown needs review. Check with support before paying.</p>
                    <?php else: ?>
                        <p class="site-invoice-help">Check this invoice on the dashboard for available payment options. Viewing this page does not take a payment.</p>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($showSupport): ?>
                    <a class="site-invoice-help-link" href="#invoice-help-heading">
                        Go to invoice help
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 4v16m-7-7 7 7 7-7"/>
                        </svg>
                    </a>
                <?php endif; ?>
            </div>
            <dl class="site-invoice-total">
                <dt>Status</dt><dd><span class="site-invoice-status" data-status="<?= e($invoiceStatus) ?>"><?= e($statusLabel) ?></span></dd>
                <dt class="site-invoice-amount">Invoice total</dt><dd><?= e($invoiceTotal . ' ' . $currency) ?></dd>
                <dt>Due date</dt><dd><?= e($dueAt) ?></dd>
                <?php if ($invoiceStatus === 'paid' && $paidAt !== ''): ?><dt>Paid</dt><dd><?= e($paidAt) ?></dd><?php endif; ?>
            </dl>
        </div>
    </section>
    <?php if ($hasServiceContext): ?><div class="site-invoice-context">
    <?php if (isset($quotedHostingCoverage)): ?>
    <section class="card card-body site-invoice-context-card" aria-labelledby="invoice-quoted-hosting-period">
        <h2 class="h5" id="invoice-quoted-hosting-period">Proposed hosting period</h2>
        <p><?= e($quotedHostingCoverage['label']) ?></p>
        <dl class="mb-2">
            <dt>Period starts</dt><dd><?= e($quotedHostingCoverage['startsAt']) ?></dd>
            <dt>Period ends (exclusive)</dt><dd><?= e($quotedHostingCoverage['endsAt']) ?></dd>
        </dl>
        <p class="mb-0">This is the period on the unpaid invoice, not a record of payment or a promise that hosting is available.</p>
    </section>
    <?php endif; ?>
    <?php if (isset($hostingCoverage)): ?>
    <section class="card card-body site-invoice-context-card" aria-labelledby="invoice-hosting-period">
        <h2 class="h5" id="invoice-hosting-period">Paid hosting period</h2>
        <p><?= e($hostingCoverage['label']) ?></p>
        <dl class="mb-2">
            <dt>Coverage starts</dt><dd><?= e($hostingCoverage['startsAt']) ?></dd>
            <dt>Coverage ends (exclusive)</dt><dd><?= e($hostingCoverage['endsAt']) ?></dd>
        </dl>
        <p class="mb-0">These are the dates recorded for this payment. They don’t confirm that your website is online or predict your next charge.</p>
        <?php if (isset($hostingCoverage['waiver'])): ?>
            <?php $waiver = $hostingCoverage['waiver']; require __DIR__ . '/partials/hosting-bridge-waiver.php'; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if (isset($linkedService)): ?>
    <?php [$serviceHeadingId, $serviceHeading] = match (true) {
        isset($initialService) => ['invoice-initial-service', 'Service after first payment'],
        isset($openRenewalService) => ['invoice-open-renewal-heading', 'Service on this invoice'],
        default => ['invoice-renewal-heading', 'Service after renewal'],
    }; ?>
    <section class="card card-body site-invoice-context-card" aria-labelledby="<?= e($serviceHeadingId) ?>">
        <h2 class="h5" id="<?= e($serviceHeadingId) ?>"><?= e($serviceHeading) ?></h2>
        <?php if (isset($initialService)): ?>
            <p><?= e(match ($initialService['status']) {
                'queued', 'provisioning' => 'Payment is recorded. Setup is queued or in progress; access is not confirmed yet.',
                'runtime_ready' => 'Payment is recorded. Setup is prepared, but public availability is not confirmed.',
                'active' => 'Payment is recorded, and the service is marked active. This is not a live availability check.',
                'failed', 'provisioning_failed', 'activation_failed' => 'Payment is recorded. Setup needs attention. Contact support with this invoice number before placing another order.',
                'suspended', 'suspending', 'on_hold', 'terminated' => 'Payment is recorded, but service access may be unavailable. Open the service to review its status.',
                default => 'Payment is recorded. Open the service to see its latest saved setup status.',
            }) ?></p>
        <?php elseif (isset($openRenewalService)): ?>
            <p>Payment has not been recorded for this renewal.</p>
            <?php if (isset($renewalWindow)): ?>
                <section class="invoice-window" aria-labelledby="invoice-window-title">
                    <h3 id="invoice-window-title">When access could change</h3>
                    <dl>
                        <div>
                            <dt>Payment due</dt>
                            <dd><?= e($renewalWindow['due']) ?></dd>
                        </div>
                        <div>
                            <dt>Earliest suspension</dt>
                            <dd><time datetime="<?= e($renewalWindow['datetime']) ?>"><?= e($renewalWindow['from']) ?></time></dd>
                        </div>
                    </dl>
                    <p class="invoice-window-note">
                        <?php if ($renewalWindow['days'] === 0): ?>
                            No grace period applies.
                        <?php else: ?>
                            <?= (int) $renewalWindow['days'] ?>-day grace period after the due date.
                        <?php endif; ?>
                    </p>
                    <p>
                        <?php if ($openRenewalService['accessType'] === 'website_hosting'): ?>
                            Website access and any linked inboxes could pause if this invoice stays overdue.
                        <?php else: ?>
                            Email access could pause if this invoice stays overdue.
                        <?php endif; ?>
                    </p>
                </section>
            <?php endif; ?>
            <?php if ($openRenewalService['status'] === 'on_hold'): ?>
                <p>A service hold is recorded. Review the service’s current status before paying.</p>
            <?php elseif (in_array($openRenewalService['status'], ['suspended','suspending','terminated'], true)): ?>
                <p>Service access is recorded as suspended or closed. Review the service’s current status before paying.</p>
            <?php endif; ?>
        <?php elseif (isset($renewalService)): ?>
            <?php
            $renewalMessage = match ($renewalService['status']) {
                'on_hold' => 'The invoice is paid, but a service hold is still recorded. Open the service to review access before paying anything else.',
                'reactivating' => 'Restoration is in progress. Service access may still be unavailable.',
                'suspended', 'suspending' => 'The invoice is paid, but the service still has a suspension recorded. If you need access now, contact support with this invoice number.',
                'terminated' => 'The invoice is paid, but the service is recorded as closed. Contact support with this invoice number if that seems wrong.',
                'active' => in_array($renewalService['billing'], ['paid', 'current'], true)
                    ? 'This service is recorded as active and up to date. This is not a live availability check.'
                    : 'The invoice is paid, but the service still shows a billing issue. Review the service before paying anything else.',
                default => 'Payment is recorded. Open the service to see its latest saved status.',
            };
            ?>
            <p><?= e($renewalMessage) ?></p>
        <?php endif; ?>
        <div class="site-invoice-service-actions">
            <a class="btn btn-outline-primary site-invoice-service-link" href="/services/<?= (int) $linkedService['id'] ?>">Open service #<?= (int) $linkedService['id'] ?></a>
            <a class="site-invoice-history" href="/dashboard?invoice_service=<?= (int) $linkedService['id'] ?>#invoices">View invoices for this service</a>
        </div>
    </section>
    <?php endif; ?>
    </div><?php endif; ?>
    <div class="site-invoice-review">
        <section class="card card-body site-invoice-lines" aria-labelledby="invoice-lines-heading">
            <h2 class="h5" id="invoice-lines-heading">Saved charges</h2>
            <?php if ($linesLimited): ?>
                <p class="mb-0">This invoice has more saved charges than this page can safely show. Contact support with the invoice number for a complete breakdown.</p>
            <?php elseif ($lines === []): ?>
                <p class="mb-0">No item breakdown is recorded. The total above is the saved invoice total.</p>
            <?php else: ?>
                <ul class="site-invoice-line-list">
                    <?php foreach ($lines as $line): ?>
                        <li class="site-invoice-line">
                            <span class="text-break"><?= e($line['description']) ?></span>
                            <strong><?= e($line['amount'] . ' ' . $currency) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="site-invoice-lines-total"><span>Saved invoice total</span><strong><?= e($invoiceTotal . ' ' . $currency) ?></strong></p>
                <?php if (($recordedDifference['state'] ?? null) === 'different'): ?>
                    <p class="site-invoice-discrepancy"><strong>Saved charges add up to <?= e($recordedDifference['sum'] . ' ' . $currency) ?>.</strong>
                        That is <?= e($recordedDifference['difference'] . ' ' . $currency) ?> <?= e($recordedDifference['direction']) ?> than the saved invoice total.
                        The saved invoice total above has not changed. Contact support with invoice #<?= (int) $invoiceNumber ?> if you need a breakdown.</p>
                <?php elseif (($recordedDifference['state'] ?? null) === 'unavailable'): ?>
                    <p class="site-invoice-discrepancy">Some saved amounts could not be compared. The saved invoice total above has not changed.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <aside class="site-invoice-guide" aria-labelledby="invoice-help-heading">
            <h2 class="h5" id="invoice-help-heading" tabindex="-1"><img src="/assets/sitecritter-guide-mascot.webp" width="48" height="48" alt="" loading="lazy" decoding="async">Invoice help</h2>
            <details class="invoice-support"<?= $showSupport ? ' open' : '' ?>>
                <summary>Prepare a support message</summary>
                <p class="small" id="invoice-support-help">Copy this question into your support conversation. Nothing is sent here.</p>
                <textarea class="form-control" readonly rows="5" aria-label="Message for support" aria-describedby="invoice-support-help">Invoice #<?= (int) $invoiceNumber ?> — <?= e($supportQuestion) ?></textarea>
                <button hidden class="btn btn-outline-primary" type="button">Copy message</button>
                <p class="small" role="status" aria-live="polite"></p>
            </details>
            <details>
                <summary>What does this invoice tell me?</summary>
                <p class="small">This page shows a saved billing record and cannot take a payment. If a service is linked above, open it to check the latest saved setup and access status.</p>
            </details>
        </aside>
    </div>
    <script src="/assets/dashboard-order-progress.js?v=3" defer></script>
</div>
