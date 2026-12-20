<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-recovery' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$entry, $estimatePath, $estimatesPath, $lineId, $notice] = $scope('entry', 'estimatePath', 'estimatesPath', 'lineId', 'notice');
    [$quantity, $status] = $scope('quantity', 'status');
}
?><link rel="stylesheet" href="/assets/store-estimates.css?v=1">
<div class="site-workspace store-estimates" data-workspace-unsaved="true">
    <h1><?= $status === 503 ? 'Check the saved estimate before retrying' : 'Review the saved estimate before editing again' ?></h1>
    <p class="alert alert-warning" role="alert"><?= e($notice) ?></p>
    <?php if ($estimatePath === $estimatesPath): ?>
        <p>Your entered details are below. Open the estimates list in a new tab and look for the name you entered before trying again. This page does not confirm whether an estimate was saved.</p>
    <?php else: ?>
        <p>This action is paused. Your entered text and quantities are below. Open a fresh saved estimate to review the result before trying again; do not automatically resubmit an uncertain action.</p>
    <?php endif; ?>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($estimatePath !== $estimatesPath): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e($estimatePath) ?>">Open current saved estimate (new tab)</a><?php endif; ?>
        <a class="site-link" target="_blank" rel="noopener" href="<?= e($estimatesPath) ?>">Check all saved estimates (new tab)</a>
        <a class="site-link" href="/dashboard">Dashboard</a>
    </div>
    <?php if (isset($entry['title'])): ?><h2 class="h4 mt-3">Entered name</h2><p><?= e($entry['title']) ?></p><?php endif; ?>
    <?php if (isset($entry['notes'])): ?><h2 class="h4">Entered private notes</h2><p class="estimate-notes"><?= e($entry['notes']) ?></p><?php endif; ?>
    <?php if (isset($entry['quantity'])): ?><p>Entered quantity <?= e($entry['quantity']) ?></p><?php endif; ?>
    <?php if (!empty($entry['quantities'])): ?><h2 class="h4">Entered item quantities</h2><ul><?php foreach ($entry['quantities'] as $lineId => $quantity): ?><li>Item line <?= e((string) $lineId) ?>: <?= e($quantity) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <p>These entries have not been automatically applied again. Payment, stock reservation and public checkout remain disabled.</p>
</div>
