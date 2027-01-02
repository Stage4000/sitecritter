<?php
$invoice = $orderProgress->invoice;
$group = in_array($invoice['status'], ['unpaid', 'overdue'], true) ? 'payment' : 'history';
$paid = $invoice['status'] === 'paid';
$number = $orderProgress->number;
$stage = $orderProgress->stage;
$builder = $stage === 'builder';
$scene = $builder ? 'builder-red-v2' : 'workshop-red-v2';
$steps = [
    ['Order', 'Saved', true],
    ['Payment', match (true) {
        $paid => 'Paid',
        $invoice['status'] === 'waived' => 'Waived',
        $stage === 'terms' => 'Paused',
        $stage === 'review' => 'In review',
        $stage === 'pending' => 'Unconfirmed',
        $invoice['status'] === 'overdue' => 'Overdue',
        default => 'Due',
    }, $group === 'history'],
    ['Setup', $orderProgress->setupLabel, in_array($stage, ['builder', 'active'], true)],
];
$supportQuestion = match ($stage) {
    'terms' => 'Please confirm my monthly price and what it includes before I pay.',
    'review', 'pending' => 'Please check the payment status before I try again.',
    'unavailable' => 'Online payment is unavailable. How can I complete payment?',
    'failed', 'unknown', 'hold' => 'Please check the service status and let me know what I need to do next.',
    default => null,
};
?>
<link rel="stylesheet" href="/assets/dashboard-order-progress.css?v=3">
<div class="dashboard-order site-dashboard-record" id="invoice-<?= $number ?>" tabindex="-1" autofocus
     role="region" aria-labelledby="order-heading" data-order-stage="<?= e($stage) ?>">
    <div class="order-intro">
        <div class="order-caption">
            <p class="order-label">Order progress</p>
            <h2 id="order-heading"><?= e($orderProgress->title) ?></h2>
            <p><?= e($orderProgress->description) ?></p>
        </div>
        <img src="/assets/scenes/sitecritter-<?= e($scene) ?>-512.webp" width="512" height="341" alt="">
    </div>
    <ol class="order-steps" aria-label="Order status">
        <?php foreach ($steps as $step => [$label, $value, $done]): ?>
            <li<?= $done ? ' data-complete' : ($step === ($group === 'payment' ? 1 : 2) ? ' aria-current="step"' : '') ?>>
                <span aria-hidden="true">
                    <?php if ($done): ?>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>
                    <?php else: ?><?= $step + 1 ?><?php endif; ?>
                </span>
                <strong><?= e($label) ?></strong>
                <small><?= e($value) ?></small>
            </li>
        <?php endforeach; ?>
    </ol>
    <div class="order-summary">
        <div class="order-invoice">
            <strong>Invoice #<?= $number ?></strong>
            <span class="<?= e(status_class($invoice['status'])) ?>"><?= e($invoice['status'] === 'waived' ? 'Payment waived' : $invoice['status']) ?></span>
        </div>
        <a class="order-service" href="/services/<?= (int) $invoice['billed_service_id'] ?>"><bdi><?= e($invoice['billed_service_name']) ?></bdi></a>
        <div class="order-total">
            <span><?= $group === 'payment' ? 'Amount due' : 'Invoice total' ?></span>
            <strong><?= e($orderProgress->amount) ?></strong>
        </div>
        <?php if ($paid && !empty($invoice['paid_at'])): ?>
            <p>Paid <?= e(\App\View\DashboardOrderProgress::dateLabel((string) $invoice['paid_at'])) ?></p>
        <?php elseif ($group === 'payment'): ?>
            <p>Due <?= e(\App\View\DashboardOrderProgress::dateLabel((string) $invoice['due_at'])) ?></p>
        <?php endif; ?>

        <?php if ($orderProgress->destination !== null): ?>
            <a class="btn btn-primary order-primary" href="<?= e($orderProgress->destination) ?>"><?= e($orderProgress->action) ?><span aria-hidden="true">→</span></a>
        <?php endif; ?>
        <?php if (!in_array($stage, ['builder', 'active', 'payment'], true)): ?>
            <!-- A fragment on this GET could simply scroll the old page on repeated checks. -->
            <form method="get" action="/dashboard" class="order-check">
                <?php if ($stage === 'pending'): ?>
                    <input type="hidden" name="checkout_invoice" value="<?= $number ?>">
                    <input type="hidden" name="payment" value="pending">
                <?php else: ?>
                    <input type="hidden" name="invoice_search" value="#<?= $number ?>">
                <?php endif; ?>
                <button class="btn <?= $orderProgress->destination === null ? 'btn-primary' : 'btn-outline-secondary' ?>" type="submit">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 4v6h-6M4 20v-6h6M20 10a8 8 0 0 0-14-3M4 14a8 8 0 0 0 14 3"/></svg>
                    Check for updates
                </button>
            </form>
        <?php endif; ?>
        <?php require __DIR__ . '/dashboard-invoice-actions.php'; ?>
        <?php if ($supportQuestion !== null): ?>
            <details class="order-support">
                <summary>Get a message for support</summary>
                <textarea readonly rows="3" aria-label="Message for SiteCritter support">Invoice #<?= $number ?> — <?= e($supportQuestion) ?></textarea>
                <button hidden class="btn btn-outline-secondary" type="button">Copy message</button>
                <p class="small" role="status" aria-live="polite"></p>
            </details>
            <script src="/assets/dashboard-order-progress.js?v=2" defer></script>
        <?php endif; ?>
    </div>
    <?php if (\App\Services\DashboardDesignTarget::canReviewOrderSample($orderServices[(int) $invoice['billed_service_id']] ?? null, $stage)): ?>
        <?php if ($stage === 'preparing'): ?>
            <?php $starters = \App\Services\BuilderPageDesigns::directory(); ?>
            <button type="button" class="order-design-start" data-mix-design="pick" aria-haspopup="dialog" hidden>
                <span class="order-design-art" aria-hidden="true">
                    <?php foreach (array_slice(array_keys($starters), 0, 3) as $cover): ?>
                        <img loading="lazy" src="/assets/builder-demos/start-<?= e($cover) ?>.webp" alt="" width="800" height="500">
                    <?php endforeach; ?>
                </span>
                <span class="order-design-label">
                    <strong>Plan your homepage</strong>
                    <span>Browse <?= count($starters) ?> designs <span aria-hidden="true">→</span></span>
                </span>
            </button>
        <?php endif; ?>
        <?php require dirname(__DIR__, 2) . '/public/partials/kept-design.php'; ?>
    <?php endif; ?>
</div>
