<?php
$checkoutNeedsReview = $group === 'payment' && !empty($checkoutReview[(int)$invoice['id']]);
$savedPaymentNeedsReview = $group === 'payment' && \App\Services\InvoicePaymentEvidence::needsReview(
    $invoice['status'] ?? null, $invoice['paid_at'] ?? null, $invoice['saved_payment'] ?? null
);
// A return URL is navigation, never proof of payment.
$focusedOrder = $orderProgress !== null && $orderProgress->number === (int) $invoice['id'];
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
    if (!$focusedOrder && !$inCustomerSupport && $invoice['status'] === 'paid' && $invoice['order_type'] === 'initial'
        && (int) ($invoice['billed_service_id'] ?? 0) > 0) {
        $billed = $orderServices[(int) $invoice['billed_service_id']] ?? null;
        $held = is_array($billed) && \App\View\DashboardOrderProgress::held($billed);
        $savedSetup = match ($held ? 'on_hold' : ($invoice['billed_service_status'] ?? null)) {
            'queued' => 'Service setup is queued. There is no need to pay this invoice again.',
            'provisioning' => 'Service setup is in progress.',
            'runtime_ready' => 'Setup is prepared, but public access is still on hold.',
            'active' => 'The service is marked active. Open the service to see its current access details.',
            'suspending', 'suspended', 'reactivating', 'on_hold' => 'Service access is on hold. Open the service to review its status.',
            'failed', 'activation_failed', 'provisioning_failed' => 'Setup needs attention. Contact support with this invoice number before placing another order.',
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
        <?php if ($focusedOrder && $orderProgress->stage === 'pending'): ?>
            <details class="order-retry"><summary>I still need to pay</summary>
                <p>Only start checkout if you did not submit a payment.</p>
        <?php endif; ?>
        <form method="post" action="/billing/checkout" class="m-0">
            <?= csrf_input() ?>
            <input type="hidden" name="invoice_id" value="<?= e((string) $invoice['id']) ?>">
            <button class="btn btn-primary btn-sm w-100" type="submit">Pay with Stripe</button>
        </form>
        <?php if ($focusedOrder && $orderProgress->stage === 'pending'): ?></details><?php endif; ?>
    <?php else: ?>
        <div class="small text-warning-emphasis bg-warning-subtle border border-warning-subtle rounded p-2">
            Stripe checkout is temporarily unavailable. Contact support to complete payment setup.
        </div>
    <?php endif; ?>
<?php elseif (!$focusedOrder && $invoice['status'] === 'paid'): ?>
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
