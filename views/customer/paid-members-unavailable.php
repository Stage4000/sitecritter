<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-members-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$notice] = $scope('notice');
}
?><link rel="stylesheet" href="/assets/paid-member-workspace.css?v=access-reflow-2">
<div class="site-workspace paid-member-workspace">
    <h1>Members unavailable</h1>
    <div class="alert alert-warning" role="alert"><?= e($notice) ?></div>
    <div class="pm-actions"><a class="btn btn-outline-secondary" href="/dashboard">Return to dashboard</a></div>
</div>
