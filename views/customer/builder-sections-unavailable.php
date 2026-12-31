<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-sections-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$backUrl, $basePath, $notice, $recovery, $retained] = $scope('backUrl', 'basePath', 'notice', 'recovery', 'retained');
}
?><link rel="stylesheet" href="/assets/builder-sections.css?v=5">
<section class="site-workspace section-library">
<?php if (isset($recovery)): ?>
    <header class="site-module-header">
        <div>
            <p class="site-module-eyebrow">My sections</p>
            <h1>Review the latest changes</h1>
            <p><?= e($notice) ?></p>
        </div>
    </header>
    <div class="section-actions">
        <a class="btn btn-primary" href="<?= e($recovery['href']) ?>"><?= e($recovery['label']) ?></a>
        <a class="section-link" href="<?= e($basePath) ?>">Return to My sections</a>
    </div>
<?php else: ?>
<header class="site-module-header"><div><h1>My sections is unavailable</h1><p><?= e($notice??'We could not confirm this library view. Keep your work and return to Builder before trying another action.') ?></p></div></header>
<?php if(!empty($retained['name'])): ?><section class="section-card"><h2>Your retained section name</h2><p><?= e((string)$retained['name']) ?></p><p>No replacement request has been started.</p></section><?php endif; ?>
<?php if(isset($basePath,$retained['operation_key']) && preg_match('/^[a-f0-9]{64}$/D',(string)$retained['operation_key'])): ?><p>Check the original request before creating another one. A lost response does not mean it failed.</p><a class="section-link" href="<?= e($basePath.'/receipts/'.$retained['operation_key']) ?>">Check this request’s receipt</a><?php endif; ?>
<a class="section-link" href="<?= e($backUrl??($basePath??'/dashboard')) ?>">Return to Builder</a>
<?php endif; ?>
</section>
