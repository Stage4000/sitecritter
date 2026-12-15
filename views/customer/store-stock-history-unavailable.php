<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-stock-history-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$stockHistoryRefresh, $variantPath] = $scope('stockHistoryRefresh', 'variantPath');
}
?><div class="site-workspace" style="max-width:68rem;margin:0 auto;padding:1rem">
    <h1>Stock history unavailable</h1>
    <?php if (isset($stockHistoryRefresh)): ?>
        <p role="alert">The saved records no longer match the page you opened. No file was downloaded.</p>
        <p>Open stock history again for an up-to-date download. Your stock was not changed.</p>
        <a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($stockHistoryRefresh) ?>">Open stock history again</a>
    <?php else: ?>
    <p role="alert">We could not open the saved stock records. Viewing history does not change your stock.</p>
    <p>Return to the saved variant to review the current count, or try opening its history again later.</p>
    <?php if ($variantPath !== null): ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($variantPath) ?>">Back to saved variant</a><?php else: ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/dashboard">Back to dashboard</a><?php endif; ?>
    <?php endif; ?>
</div>
