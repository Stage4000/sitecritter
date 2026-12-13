<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/messages-export-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$back, $notice] = $scope('back', 'notice');
}
?><section class="site-empty-state" aria-labelledby="forms-export-error">
    <h1 id="forms-export-error">Messages not downloaded</h1>
    <p><?= e($notice) ?></p>
    <a class="btn btn-outline-primary" href="<?= e($back) ?>">Return to Website messages</a>
</section>
