<?php
// Display the recorded subscription snapshot, never the current catalog price.
$subscriptionRate = null;
$cycle = '';
try {
    $interval = match ($subscription['billing_interval'] ?? null) {
        'month' => 'month',
        'year' => 'year',
        default => null,
    };
    $intervalCount = $subscription['interval_count'] ?? null;
    if ($interval !== null
        && (is_int($intervalCount) || is_string($intervalCount))
        && preg_match('/\A[1-9][0-9]{0,2}\z/D', (string) $intervalCount) === 1
        && isset($subscription['current_amount'], $subscription['currency'])) {
        if (\App\Services\BuilderWorkspaceOrder::isContract($subscription)) {
            // Show the saved monthly price, not a prediction of the first partial invoice.
            \App\Services\BuilderWorkspaceOrder::assertPrice($subscription);
            $subscriptionRate = \App\Services\RecurringPrice::line($subscription['current_amount'], $subscription['currency'], 1);
        } else {
            $subscriptionRate = \App\Services\RecurringPrice::forRenewal($subscription);
        }
        $cycle = (int) $intervalCount === 1 ? 'each ' . $interval : 'every ' . $intervalCount . ' ' . $interval . 's';
    }
} catch (RuntimeException) {
    // Historical or inconsistent records still render; do not guess an amount.
}
?>
<?php if ($subscriptionRate !== null): ?>
    <p class="small mb-1">
        Saved billing rate: <strong><?= format_money($subscriptionRate['total']) ?></strong> <?= e($cycle) ?>
        <?php if (($subscription['billing_model'] ?? null) === \App\Services\RecurringPrice::EMAIL): ?>
            <span class="text-muted">(<?= (int) $subscriptionRate['quantity'] ?> <?= $subscriptionRate['quantity'] === 1 ? 'inbox' : 'inboxes' ?> at <?= format_money($subscriptionRate['unit']) ?> each)</span>
        <?php endif; ?>
    </p>
<?php endif; ?>
