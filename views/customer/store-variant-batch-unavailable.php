<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-variant-batch-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$backUrl, $notice] = $scope('backUrl', 'notice');
}
?><div class="site-workspace store-variant-batch"><link rel="stylesheet" href="/assets/store-variant-batch.css"><h1>Variant batch unavailable</h1><p role="alert"><?= e($notice) ?></p><p>Keep any original form open. This page does not confirm that a previous request failed.</p><div class="d-flex flex-wrap gap-2"><a class="site-link" href="<?= e($backUrl) ?>">Open the batch workspace</a><a class="site-link" href="/dashboard">Back to dashboard</a></div></div>
