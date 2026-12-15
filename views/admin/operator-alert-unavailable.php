<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/operator-alert-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$alertStatus] = $scope('alertStatus');
}
?><section class="container py-4 site-admin operator-alerts">
    <div class="card card-body p-4">
        <h1 class="h3"><?= match($alertStatus){403=>'Alert workspace unavailable',404=>'Alert record unavailable',422=>'Check the alert filters or decision',default=>'Alert records temporarily unavailable'} ?></h1>
        <p><?= match($alertStatus){403=>'This session does not have current permission to review operator alerts.',404=>'This recorded alert is not available.',422=>'Use a valid review state, severity, source and positive alert or job number. Open a current alert before recording a decision.',default=>'The saved alert records could not be loaded. Keep any decision open in its original tab and check a fresh copy before trying again.'} ?></p>
        <div><a class="btn btn-outline-primary" href="/admin/alerts"><?= $alertStatus===422?'Clear filters and open the queue':'Open alert queue' ?></a> <a class="btn btn-outline-secondary" href="/admin">Back to overview</a></div>
    </div>
</section>
