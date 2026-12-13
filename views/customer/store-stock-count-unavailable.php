<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-stock-count-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$backUrl, $status] = $scope('backUrl', 'status');
}
?><div class="site-workspace">
    <h1>Stock count unavailable</h1>
    <p role="alert"><?= $status===403?'Your current account cannot use this stock count. Sign in to the correct customer account.':($status===404?'This stock count or website is unavailable.':'Count storage could not be verified. Keep any open count form and check saved stock before trying again.') ?></p>
    <a class="btn btn-outline-primary" href="<?= e($backUrl) ?>">Back to saved stock</a>
</div>
