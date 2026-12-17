<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-project-source-review' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$canAttemptDownload, $draft, $report, $serviceId, $title] = $scope('canAttemptDownload', 'draft', 'report', 'serviceId', 'title');
}
?><?php $title = 'Review SiteCritter project contents'; ?>
<div class="container py-4 site-workspace text-break">
    <p><a href="/services/<?= (int) $serviceId ?>/builder">Back to Builder</a></p>
    <h1 class="h3">Review project contents</h1>
    <p>This review checks saved drafts. Nothing was downloaded or published.</p>
    <dl>
        <dt>Drafts eligible for further checking</dt><dd><?= count($report['pages']) ?></dd>
        <dt>Protected drafts excluded</dt><dd><?= (int) $report['protected_pages'] ?></dd>
        <dt>Drafts that could not be checked</dt><dd><?= (int) $report['unavailable_pages'] ?></dd>
    </dl>
    <?php if ($report['pages'] !== []): ?>
        <h2 class="h5">Drafts found</h2>
        <ul>
            <?php foreach ($report['pages'] as $draft): ?>
                <li><?= e($draft['title']) ?> <span class="font-monospace"><?= e($draft['route']) ?></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <p>The download checks the current drafts, block types and images again. It creates an editable .sitecritter file, not published HTML or a full backup.</p>
    <?php if ($canAttemptDownload): ?>
        <form method="post" action="/services/<?= (int) $serviceId ?>/builder/project-download">
            <?= csrf_input() ?>
            <button type="submit" class="btn btn-primary" style="min-height:44px">Download SiteCritter project</button>
        </form>
    <?php else: ?>
        <?php $eligibleCount = count($report['pages']); $unavailableCount = (int) $report['unavailable_pages']; ?>
        <section class="alert alert-warning" aria-labelledby="project-download-blockers">
            <h2 class="h5" id="project-download-blockers">Why the project can’t be downloaded yet</h2>
            <ul class="mb-0">
                <?php if (empty($report['eligible_homepage'])): ?>
                    <li><strong>No eligible saved homepage was found.</strong> <span>A project needs a saved homepage it can include. Protected drafts stay excluded; keep their access settings as they are.</span></li>
                <?php endif; ?>
                <?php if ($unavailableCount > 0): ?>
                    <li><strong><?= $unavailableCount ?> saved <?= $unavailableCount === 1 ? 'draft' : 'drafts' ?> could not be checked.</strong> Reopen Builder and check that your latest drafts were saved. If this persists, contact support.</li>
                <?php endif; ?>
                <?php if ($eligibleCount > \App\Services\BuilderProjectManifest::MAX_PAGES): ?>
                    <li><strong><?= $eligibleCount ?> drafts are eligible, but one project can include at most <?= \App\Services\BuilderProjectManifest::MAX_PAGES ?>.</strong> The download won’t silently omit pages to fit.</li>
                <?php endif; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
