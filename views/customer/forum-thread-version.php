<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-thread-version' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $category, $currentVersion, $forumBackToWebsiteTools] = $scope('authUser', 'canEdit', 'category', 'currentVersion', 'forumBackToWebsiteTools');
    [$forumCategoriesUrl, $forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack] = $scope('forumCategoriesUrl', 'forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack');
    [$forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected] = $scope('forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected');
    [$forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle] = $scope('forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle');
    [$forumWorkspaceTool, $forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection, $message] = $scope('forumWorkspaceTool', 'forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection', 'message');
    [$restoreFingerprint, $saved, $selectedVersion, $service, $siteNavCurrentAttribute] = $scope('restoreFingerprint', 'saved', 'selectedVersion', 'service', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $thread, $versionCanReview, $versionHistoryPath, $versionMode] = $scope('siteNavigationSection', 'thread', 'versionCanReview', 'versionHistoryPath', 'versionMode');
    [$versionNotice, $versionPaused, $versionReviewPath, $versionThreadPath, $website] = $scope('versionNotice', 'versionPaused', 'versionReviewPath', 'versionThreadPath', 'website');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php
$saved=$selectedVersion;
$versionReviewPath=$versionHistoryPath.'&version='.$saved['revision'];
$versionCanReview=$saved['revision']<$currentVersion['revision'] && !$category['archived'] && !$versionPaused;
?>
<div class="site-workspace forum-workspace" id="forum-thread-version">
    <?php
    $forumWorkspaceTitle=$versionMode==='review'?'Review restoring this opening':'Saved opening message · version '.$saved['revision'];
    $forumWorkspaceDescription='Read the saved title and message before choosing whether to restore them.';
    $forumWorkspaceSection='threads';$forumWorkspaceBack=['href'=>$versionHistoryPath,'label'=>'Back to saved versions'];
    require __DIR__.'/partials/forum-workspace.php';
    require __DIR__.'/partials/forum-opening-history-style.php';
    ?>
    <?php if($versionNotice!==''): ?><section class="alert alert-warning" role="alert"><p><?= e($versionNotice) ?></p>
        <a class="site-link" target="_blank" rel="noopener" href="<?= e($versionHistoryPath) ?>">Check latest saved versions (new tab)</a>
        <a class="site-link mt-2" href="<?= e($versionReviewPath) ?>">Open a fresh copy of this version</a>
    </section><?php endif; ?>
    <p>Version <?= (int)$saved['revision'] ?> · Recorded <?= e($saved['recorded_at']) ?> UTC<?= $saved['mutation']==='baseline'?' · First recorded current opening; its earlier edit history is unavailable.':'' ?></p>
    <?php if($saved['mutation']==='restored'): ?><p>This version copied its title and message from version <?= (int)$saved['source_revision'] ?>.</p><?php endif; ?>
    <section class="card card-body mb-4" aria-labelledby="saved-opening-heading">
        <h2 class="h5" id="saved-opening-heading">Saved title and message</h2>
        <h3 class="h5 text-break" data-saved-opening-title><?= e($saved['title']) ?></h3>
        <p class="forum-description mb-0" data-saved-opening-body><?= e($saved['body_text']) ?></p>
    </section>
    <details class="border rounded p-3 mb-4"<?= $versionMode==='review'?' open':'' ?>>
        <summary class="fw-semibold" style="min-height:44px;padding-block:.5rem">Compare with current opening · version <?= (int)$currentVersion['revision'] ?></summary>
        <section class="mt-3" aria-labelledby="current-opening-heading"><h2 class="h5" id="current-opening-heading">Current title and message</h2>
            <h3 class="h5 text-break" data-current-opening-title><?= e($currentVersion['title']) ?></h3>
            <p class="forum-description mb-0" data-current-opening-body><?= e($currentVersion['body_text']) ?></p>
        </section>
    </details>
    <section class="card card-body mb-4" aria-labelledby="opening-restore-effect">
        <h2 class="h5" id="opening-restore-effect">What restoring changes</h2>
        <p>The saved title and message above replace the current opening as a new version. Both earlier copies remain in history.</p>
        <p>The thread stays in <strong><?= e($category['name']) ?></strong> and stays <strong><?= $thread['locked']?'locked':'unlocked' ?></strong>. Replies, reply visibility decisions and reports are kept. An approved public copy is not republished or changed.</p>
        <?php if($saved['revision']===$currentVersion['revision']): ?><p class="mb-0" role="status">This is the current opening. Choose an earlier version to review a restore.</p>
        <?php elseif($category['archived']): ?><p class="mb-0" role="status">This category is archived. Move the thread to an active category before reviewing a restore.</p>
        <?php elseif($versionCanReview): ?>
            <form method="post" action="<?= e($versionThreadPath) ?>" class="d-grid gap-3">
                <?= csrf_input() ?>
                <input type="hidden" name="source_revision" value="<?= (int)$saved['revision'] ?>">
                <input type="hidden" name="thread_revision" value="<?= (int)$currentVersion['revision'] ?>">
                <input type="hidden" name="category_revision" value="<?= (int)$category['revision'] ?>">
                <?php if($versionMode==='review'): ?>
                    <input type="hidden" name="action" value="restore-version"><input type="hidden" name="fingerprint" value="<?= e($restoreFingerprint) ?>">
                    <label class="d-flex align-items-center gap-2" style="min-height:44px;padding-block:.5rem"><input type="checkbox" name="confirm_restore" value="1" required> I have reviewed both openings and want to restore only this title and message.</label>
                    <button class="btn btn-primary" style="min-height:44px" type="submit">Restore title and message</button>
                <?php else: ?><input type="hidden" name="action" value="review-version">
                    <button class="btn btn-primary" style="min-height:44px" type="submit">Review restoring this opening</button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </section>
    <a class="site-link" href="<?= e($versionThreadPath) ?>">Back to saved thread</a>
</div>
