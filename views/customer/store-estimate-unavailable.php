<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$estimatesPath, $productsPath, $status] = $scope('estimatesPath', 'productsPath', 'status');
}
?><link rel="stylesheet" href="/assets/store-estimates.css?v=1">
<div class="site-workspace store-estimates">
    <h1>Estimate unavailable</h1>
    <p><?= $status === 503 ? 'We could not load the saved estimate workspace. Return to the list or try again later. No new action has been submitted.' : 'This estimate or item is not available in your current website. Return to the saved estimate list to choose a current record.' ?></p>
    <div class="d-flex flex-wrap gap-2"><a class="site-link" href="<?= e($estimatesPath) ?>">Multi-item estimates</a><a class="site-link" href="<?= e($productsPath) ?>">Products</a><a class="site-link" href="/dashboard">Dashboard</a></div>
</div>
