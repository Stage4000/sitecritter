<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-report' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $backQuery, $before, $canEdit, $currentStatus] = $scope('authUser', 'backQuery', 'before', 'canEdit', 'currentStatus');
    [$decision, $decisions, $direction, $forumBackToWebsiteTools, $forumCategoriesUrl] = $scope('decision', 'decisions', 'direction', 'forumBackToWebsiteTools', 'forumCategoriesUrl');
    [$forumPath, $forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack] = $scope('forumPath', 'forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack');
    [$forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected] = $scope('forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected');
    [$forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle] = $scope('forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle');
    [$forumWorkspaceTool, $forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection, $label] = $scope('forumWorkspaceTool', 'forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection', 'label');
    [$message, $newReport, $nextBefore, $notice, $oldestFirst] = $scope('message', 'newReport', 'nextBefore', 'notice', 'oldestFirst');
    [$originState, $queueNeighbors, $queuePath, $queueQuery, $queueQueryString] = $scope('originState', 'queueNeighbors', 'queuePath', 'queueQuery', 'queueQueryString');
    [$queueReturnPath, $reloadRequired, $report, $reportPagePath, $reportPath] = $scope('queueReturnPath', 'reloadRequired', 'report', 'reportPagePath', 'reportPath');
    [$resolved, $service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('resolved', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $submittedAction] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'submittedAction');
    [$reportedOpeningVersion] = $scope('reportedOpeningVersion');
    [$submittedDecision, $thread, $threadPath, $values, $website] = $scope('submittedDecision', 'thread', 'threadPath', 'values', 'website');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$threadPath = $forumPath . '/threads/' . (int) ($newReport ? $thread['id'] : $report['thread_id']);
$queuePath = $forumPath . '/reports';
$reportPath = $newReport ? $threadPath . '/report' : $queuePath . '/' . (int) $report['id'];
$resolved = !$newReport && (bool) $report['is_resolved'];
$queueQuery = $queueQuery ?? [];
$originState = $queueQuery['queue_state'] ?? ($resolved ? 'resolved' : 'open');
$queueQueryString = $queueQuery === [] ? '' : '?' . http_build_query($queueQuery);
$reportPagePath = $reportPath . $queueQueryString;
$oldestFirst = ($queueQuery['queue_sort'] ?? '') === 'oldest';
$backQuery = $originState === 'resolved' || isset($queueQuery['queue_before']) || isset($queueQuery['queue_after'])
    ? ['state' => $originState] : [];
if (isset($queueQuery['queue_before'])) {
    $backQuery['before'] = $queueQuery['queue_before'];
}
if (isset($queueQuery['queue_q'])) {
    $backQuery['q'] = $queueQuery['queue_q'];
}
if (isset($queueQuery['queue_category'])) $backQuery['category'] = $queueQuery['queue_category'];
if ($oldestFirst) {
    $backQuery['sort'] = 'oldest';
    if (isset($queueQuery['queue_after'])) $backQuery['after'] = $queueQuery['queue_after'];
}
$queueReturnPath = $queuePath . ($backQuery === [] ? '' : '?' . http_build_query($backQuery));
$submittedDecision = match ($submittedAction) {
    'resolve' => 'Resolve report',
    'reopen' => 'Reopen report',
    default => null,
};
?>
<div class="site-workspace forum-workspace" data-forum-editor data-unsaved="<?= $values['reason'] !== '' ? 'true' : 'false' ?>" data-paused="<?= $reloadRequired ? 'true' : 'false' ?>" data-save-action="<?= $newReport ? 'Save report' : ($resolved ? 'Reopen report' : 'Resolve report') ?>">
    <?php
    $forumWorkspaceTitle = $newReport ? 'Report thread' : 'Review report';
    $forumWorkspaceDescription = $newReport ? 'Flag an issue for private owner review.' : 'Review the saved issue and record a decision.';
    $forumWorkspaceSection = 'reports';
    $forumReportsUrl = $queueReturnPath;
    if (!$newReport) {
        $forumWorkspaceBack = ['href' => $queueReturnPath, 'label' => 'Back to owner reports'];
    }
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <p>Thread <a href="<?= e($threadPath) ?>"><?= e($newReport ? $thread['title'] : $report['thread_title']) ?></a></p>
    <?php if ($notice !== ''): ?>
        <div class="alert alert-warning" role="alert">
            <p class="mb-0"><?= e($notice) ?></p>
            <?php if ($newReport && !$currentStatus): ?>
                <a class="site-link mt-2" href="<?= e($queueReturnPath) ?>" target="_blank" rel="noopener">Check owner reports in a new tab</a>
            <?php elseif ($reloadRequired): ?><a class="site-link mt-2" href="<?= e($reportPagePath) ?>" target="_blank" rel="noopener">Open a fresh copy in a new tab</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($newReport): ?>
        <p>Save an issue for website owners to review in the private report queue.</p>
    <?php else: ?>
        <section class="card card-body mb-4" aria-labelledby="forum-report-issue">
            <h2 class="h5" id="forum-report-issue">Reported issue</h2>
            <p><?= $currentStatus ? 'Current saved status' : 'Last known saved status' ?> <span class="badge <?= $resolved ? 'text-bg-secondary' : 'text-bg-primary' ?>"><?= $resolved ? 'Resolved' : 'Open' ?></span></p>
            <p class="text-body-secondary">Report #<?= (int) $report['id'] ?> · Reported <?= e($report['created_at']) ?></p>
            <p class="forum-description mb-0"><?= e($report['reason']) ?></p>
            <?php if ((int) $report['reported_revision'] !== (int) $report['thread_revision']): ?>
                <p class="mt-3 mb-1">The thread has changed since this report was saved.</p>
                <?php if (isset($reportedOpeningVersion)): ?>
                    <a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                       href="<?= e($threadPath . '?view=versions&version=' . $reportedOpeningVersion) ?>"
                       target="_blank" rel="noopener">Read saved opening from reported version<span class="visually-hidden"> (new tab)</span></a>
                    <p class="small text-body-secondary mb-0">This saved version includes the title and opening message, not replies.</p>
                <?php else: ?>
                    <p class="small text-body-secondary mb-0">No verified saved opening is available for the reported version.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!$newReport && $reloadRequired): ?>
        <section class="card card-body d-grid gap-3 mb-4" aria-labelledby="forum-submitted-decision" data-forum-editor-fields>
            <h2 class="h5 mb-0" id="forum-submitted-decision">Your submitted decision note</h2>
            <?php if ($submittedDecision !== null): ?><p class="mb-0">Attempted action <strong><?= e($submittedDecision) ?></strong></p><?php endif; ?>
            <div>
                <label class="form-label fw-semibold" for="forum-report-reason">Your note</label>
                <textarea class="form-control" id="forum-report-reason" data-draft-field aria-describedby="forum-editor-status" rows="4" readonly><?= e($values['reason']) ?></textarea>
            </div>
        </section>
    <?php else: ?>
        <form method="post" action="<?= e($reportPagePath) ?>" class="card card-body d-grid gap-3 mb-4" data-forum-editor-fields>
            <?= csrf_input() ?>
            <input type="hidden" name="thread_revision" value="<?= e($values['threadRevision']) ?>">
            <input type="hidden" name="category_revision" value="<?= e($values['categoryRevision']) ?>">
            <?php if ($newReport): ?>
                <input type="hidden" name="create_key" value="<?= e($values['key']) ?>">
            <?php else: ?>
                <input type="hidden" name="revision" value="<?= e($values['revision']) ?>">
                <input type="hidden" name="action" value="<?= $resolved ? 'reopen' : 'resolve' ?>">
                <h2 class="h5 mb-0"><?= $resolved ? 'Reopen this report' : 'Resolve this report' ?></h2>
                <p class="mb-0"><?= $resolved ? 'Reopening returns this report to the open queue.' : 'Resolving moves this report to the resolved queue.' ?> Open the thread to change its lock status.</p>
            <?php endif; ?>
            <div>
                <label class="form-label fw-semibold" for="forum-report-reason"><?= $newReport ? 'What should be reviewed?' : 'Reason for this decision' ?></label>
                <textarea class="form-control" name="reason" data-draft-field id="forum-report-reason" rows="4" required maxlength="500" aria-describedby="forum-report-help forum-editor-status"><?= e($values['reason']) ?></textarea>
                <div class="form-text" id="forum-report-help">Use up to 500 characters.</div>
            </div>
            <div><button type="submit" class="btn btn-primary"<?= $reloadRequired ? ' disabled' : '' ?>><?= $newReport ? 'Save report' : ($resolved ? 'Reopen report' : 'Resolve report') ?></button></div>
        </form>
    <?php endif; ?>

    <p id="forum-editor-status" role="status"><?= $values['reason'] !== '' ? 'Your note is not confirmed saved. Keep this page open while you review it.' : 'Your note is not saved until you confirm the action. Nothing is published.' ?></p>

    <?php if (!$newReport): ?>
        <section class="mb-4" aria-labelledby="forum-report-history">
            <h2 class="h5" id="forum-report-history">Decision history</h2>
            <?php if ($decisions === []): ?>
                <p><?= $before === null ? 'No decisions have been recorded.' : 'No older decisions.' ?></p>
            <?php else: ?>
                <ol class="list-unstyled d-grid gap-2">
                    <?php foreach ($decisions as $decision): ?>
                        <li class="card card-body">
                            <p class="mb-1"><strong><?= (bool) $decision['is_resolved'] ? 'Resolved' : 'Reopened' ?></strong> <span class="text-body-secondary"><?= e($decision['created_at']) ?></span></p>
                            <p class="forum-description mb-0"><?= e($decision['reason']) ?></p>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <?php if ($before !== null || $nextBefore !== null): ?>
                <nav aria-label="Decision pages">
                    <?php if ($before !== null): ?><a class="site-link" href="<?= e($reportPagePath) ?>">Newest decisions</a><?php endif; ?>
                    <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($reportPagePath . ($queueQueryString === '' ? '?' : '&') . 'before=' . (int) $nextBefore) ?>">Older decisions</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if (($queueNeighbors ?? []) !== []): ?>
        <nav class="d-flex flex-wrap gap-3 mb-3" aria-label="Reports on this queue page">
            <?php foreach (['previous' => 'Previous matching report', 'next' => 'Next matching report'] as $direction => $label): ?>
                <?php if (isset($queueNeighbors[$direction])): ?>
                    <a class="site-link" href="<?= e($queuePath . '/' . $queueNeighbors[$direction] . $queueQueryString) ?>"><?= e($label) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <nav aria-label="Report navigation">
        <a class="site-link" href="<?= e($threadPath) ?>">Back to thread</a>
        <?php if ($newReport): ?><a class="site-link" href="<?= e($queueReturnPath) ?>">Back to owner reports</a><?php endif; ?>
    </nav>
    <script src="/assets/forum-editor.js" defer></script>
</div>
