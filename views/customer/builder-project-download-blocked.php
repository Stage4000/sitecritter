<?php
if (($template ?? null) === 'customer/builder-project-download-blocked' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$serviceId, $title, $blockedRoute, $blockedPosition] = $scope('serviceId', 'title', 'blockedRoute', 'blockedPosition');
}
$title = 'SiteCritter project download blocked';
?>
<div class="container py-4 site-workspace text-break">
    <h1 class="h3">This project couldn’t be downloaded</h1>
    <p>A saved draft uses a block that can’t be copied into an editable project.</p>
    <p>Nothing was downloaded or published. Your saved drafts are unchanged.</p>
    <?php if (isset($blockedRoute, $blockedPosition)): ?>
        <section class="card card-body my-3" aria-labelledby="blocked-project-draft">
            <h2 class="h5" id="blocked-project-draft">First blocked saved draft</h2>
            <dl class="row mb-2">
                <dt class="col-sm-5">Saved page route</dt>
                <dd class="col-sm-7 font-monospace" style="overflow-wrap:anywhere" dir="ltr"><?= e($blockedRoute) ?></dd>
                <dt class="col-sm-5">Block number</dt>
                <dd class="col-sm-7"><?= (int) $blockedPosition ?></dd>
            </dl>
            <p class="text-muted mb-0">This is the block’s position in the saved draft at the time of the download check, not a permanent block ID. More blocks may need review.</p>
        </section>
        <p>Find this saved page in Builder and review that block. The download won’t silently leave it out. Keep your original draft if you need its content.</p>
    <?php endif; ?>
    <p>Return to the review to check which saved drafts were considered.</p>
    <a class="btn btn-primary" style="min-height:44px" href="/services/<?= (int) $serviceId ?>/builder/project-source-review">Return to project review</a>
</div>
