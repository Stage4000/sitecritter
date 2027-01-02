<?php
$subscriptionRate = \App\View\SubscriptionRateSummary::rate($subscription);
?>
<?php if ($subscriptionRate !== null): ?>
    <p class="small mb-1">
        Saved billing rate: <strong><?= format_money($subscriptionRate['total']) ?></strong> <?= e($subscriptionRate['cycle']) ?>
        <?php if (($subscription['billing_model'] ?? null) === \App\Services\RecurringPrice::EMAIL): ?>
            <span class="text-muted">(<?= (int) $subscriptionRate['quantity'] ?> <?= $subscriptionRate['quantity'] === 1 ? 'inbox' : 'inboxes' ?> at <?= format_money($subscriptionRate['unit']) ?> each)</span>
        <?php endif; ?>
    </p>
<?php elseif (($subscription['status'] ?? null) === 'active'): ?>
    <p class="mb-1"><strong>Check this rate.</strong> The saved terms are incomplete or inconsistent. Review the original invoice or ask support to confirm the rate.</p>
<?php endif; ?>
