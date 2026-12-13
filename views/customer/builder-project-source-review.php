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
        <p>A download needs an eligible homepage, readable drafts, and no more than 32 eligible pages.</p>
    <?php endif; ?>
</div>
