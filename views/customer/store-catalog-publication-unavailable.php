<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-catalog-publication-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$catalogStatus] = $scope('catalogStatus');
}
?><section class="site-workspace py-4">
    <div class="card card-body p-4">
        <h1 class="h3">Public catalog unavailable</h1>
        <p><?= match($catalogStatus){403=>'This session does not have current permission to manage this catalog.',404=>'This website, catalog or reviewed selection is not available.',409=>'The reviewed catalog changed. Keep your selection in its original tab and open a fresh review before continuing.',422=>'Check the selected products and name filter, then open a fresh selection from your website workspace.',default=>'The saved catalog could not be loaded. Keep your selection in its original tab and compare a fresh copy before another publication action.'} ?></p>
        <p>Private Store edits remain separate from the public copy. An interrupted action is not confirmation that it was published or withdrawn.</p>
        <div><a class="btn btn-outline-primary" href="/dashboard">Back to my websites</a></div>
    </div>
</section>
