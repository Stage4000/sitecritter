<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/invoice-details' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$back, $currency, $dueAt, $hasServiceContext, $hostingCoverage] = $scope('back', 'currency', 'dueAt', 'hasServiceContext', 'hostingCoverage');
    [$initialService, $invoiceNumber, $invoiceStatus, $invoiceTotal, $line] = $scope('initialService', 'invoiceNumber', 'invoiceStatus', 'invoiceTotal', 'line');
    [$lines, $linesLimited, $openRenewalService, $paidAt, $quotedHostingCoverage] = $scope('lines', 'linesLimited', 'openRenewalService', 'paidAt', 'quotedHostingCoverage');
    [$recordedDifference, $renewalMessage, $renewalService, $statusLabel] = $scope('recordedDifference', 'renewalMessage', 'renewalService', 'statusLabel');
}
?><?php
$back = '/dashboard?invoice_search=%23' . (int) $invoiceNumber . '#invoice-' . (int) $invoiceNumber;
$statusLabel = match ($invoiceStatus) {
    'paid'=>'Paid', 'unpaid'=>'Unpaid', 'overdue'=>'Overdue',
    'waived'=>'Payment waived', 'void'=>'Void', 'cancelled'=>'Cancelled',
    default=>'Other saved status',
};
$hasServiceContext = isset($quotedHostingCoverage) || isset($hostingCoverage) || isset($initialService)
    || isset($openRenewalService) || isset($renewalService);
?>
<div class="site-workspace site-invoice">
    <link rel="stylesheet" href="/assets/invoice-details.css">
    <header class="site-invoice-hero">
        <a class="site-workspace-home" href="<?= e($back) ?>">Back to this invoice on the dashboard</a>
        <div class="site-invoice-hero-body">
            <div>
                <p class="site-invoice-eyebrow">Saved billing record</p>
                <h1>Invoice #<?= (int) $invoiceNumber ?></h1>
                <p>Review the recorded amounts and dates. Viewing this page does not take a payment.</p>
            </div>
            <div class="site-invoice-total" aria-label="Invoice summary">
                <span class="site-invoice-status" data-status="<?= e($invoiceStatus) ?>"><?= e($statusLabel) ?></span>
                <span>Saved invoice total</span>
                <strong><?= e($invoiceTotal . ' ' . $currency) ?></strong>
            </div>
        </div>
    </header>
    <section class="card card-body site-invoice-record" aria-labelledby="invoice-record-heading">
        <h2 class="h5" id="invoice-record-heading">Saved invoice</h2>
        <dl>
            <dt>Status</dt><dd><?= e($statusLabel) ?></dd>
            <dt>Invoice total</dt><dd><?= e($invoiceTotal . ' ' . $currency) ?></dd>
            <dt>Due date</dt><dd><?= e($dueAt) ?></dd>
            <?php if ($invoiceStatus === 'paid' && $paidAt !== ''): ?><dt>Paid</dt><dd><?= e($paidAt) ?></dd><?php endif; ?>
        </dl>
        <?php if ($invoiceStatus === 'waived'): ?><p class="mb-0">No payment was collected for this invoice.</p><?php endif; ?>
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
    </section>
    <?php endif; ?>
    <?php if (isset($initialService)): ?>
    <section class="card card-body site-invoice-context-card" aria-labelledby="invoice-initial-service">
        <h2 class="h5" id="invoice-initial-service">Service after first payment</h2>
        <p><?= e(match ($initialService['status']) {
            'queued', 'provisioning' => 'Payment is recorded. Setup is queued or in progress; access is not confirmed yet.',
            'runtime_ready' => 'Payment is recorded. Setup is prepared, but public availability is not confirmed.',
            'active' => 'Payment is recorded, and the service is marked active. This is not a live availability check.',
            'suspended', 'suspending', 'on_hold', 'terminated' => 'Payment is recorded, but service access may be unavailable. Open the service to review its status.',
            default => 'Payment is recorded. Open the service to see its latest saved setup status.',
        }) ?></p>
        <a class="btn btn-outline-primary site-invoice-service-link" href="/services/<?= (int) $initialService['id'] ?>">Open service #<?= (int) $initialService['id'] ?></a>
    </section>
    <?php endif; ?>
    <?php if (isset($openRenewalService)): ?>
    <section class="card card-body site-invoice-context-card" aria-labelledby="invoice-open-renewal-heading">
        <h2 class="h5" id="invoice-open-renewal-heading">Service on this invoice</h2>
        <p>This renewal invoice is linked to the service below. Payment has not been recorded.</p>
        <?php if ($openRenewalService['status'] === 'on_hold'): ?>
            <p>A service hold is recorded. Review the service’s current status before paying.</p>
        <?php elseif (in_array($openRenewalService['status'], ['suspended','suspending','terminated'], true)): ?>
            <p>Service access is recorded as suspended or closed. Review the service’s current status before paying.</p>
        <?php endif; ?>
        <a class="btn btn-outline-primary site-invoice-service-link" href="/services/<?= (int) $openRenewalService['id'] ?>">Open service #<?= (int) $openRenewalService['id'] ?></a>
    </section>
    <?php endif; ?>
    <?php if (isset($renewalService)): ?>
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
    <section class="card card-body site-invoice-context-card" aria-labelledby="invoice-renewal-heading">
        <h2 class="h5" id="invoice-renewal-heading">Service after renewal</h2>
        <p><?= e($renewalMessage) ?></p>
        <a class="btn btn-outline-primary site-invoice-service-link" href="/services/<?= (int) $renewalService['id'] ?>">Open service #<?= (int) $renewalService['id'] ?></a>
    </section>
    <?php endif; ?>
    </div><?php endif; ?>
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
                <p class="small mt-3 mb-0"><strong>Saved charges add up to <?= e($recordedDifference['sum'] . ' ' . $currency) ?>.</strong>
                    That is <?= e($recordedDifference['difference'] . ' ' . $currency) ?> <?= e($recordedDifference['direction']) ?> than the saved invoice total.
                    The saved invoice total above has not changed. Contact support with invoice #<?= (int) $invoiceNumber ?> if you need a breakdown.</p>
            <?php elseif (($recordedDifference['state'] ?? null) === 'unavailable'): ?>
                <p class="small mt-3 mb-0">Some saved amounts could not be compared. The saved invoice total above has not changed.</p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <details class="site-invoice-guide">
        <summary><img src="/assets/sitecritter-guide-mascot.webp" width="48" height="48" alt="" loading="lazy" decoding="async"><span>What does this invoice tell me?</span><span aria-hidden="true">⌄</span></summary>
        <p>This page shows a saved billing record and cannot take a payment. If a service is linked above, open it to check the latest saved setup and access status.</p>
    </details>
</div>
