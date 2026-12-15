<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'support/unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$canEnd] = $scope('canEnd');
}
?><section class="container py-4">
    <h1 class="h3">Unavailable during customer support</h1>
    <p>No action was taken. Return to the customer dashboard to see the tools available in this session.</p>
    <div class="d-flex flex-wrap align-items-start gap-2">
        <a class="btn btn-outline-primary" href="/dashboard">Back to customer dashboard</a>
        <?php if ($canEnd): ?>
            <form method="post" action="/admin/customer-support/end">
                <?= csrf_input() ?>
                <button class="btn btn-outline-secondary" type="submit">End support session</button>
            </form>
        <?php endif; ?>
    </div>
</section>
