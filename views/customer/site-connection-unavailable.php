<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/site-connection-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$connectionMessage] = $scope('connectionMessage');
}
?><div class="container py-4" style="max-width:48rem">
    <h1>Website connection unavailable</h1>
    <p role="alert"><?= e($connectionMessage) ?></p>
    <p><a class="btn btn-outline-primary" href="/dashboard">Back to my workspace</a></p>
</div>
