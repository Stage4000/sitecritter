<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/media-descriptions-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$notice] = $scope('notice');
}
?><link rel="stylesheet" href="/assets/media-descriptions.css?v=filter-defaults-1"><section class="site-workspace media-descriptions"><h1>Image descriptions unavailable</h1><p><?= e($notice) ?></p><p>Keep any original editor open. Do not retry automatically or assume an interrupted response means nothing was saved.</p><a class="description-link" href="/dashboard">Back to my websites</a></section>
