<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-thread-versions' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $category, $currentVersion, $forumBackToWebsiteTools] = $scope('authUser', 'canEdit', 'category', 'currentVersion', 'forumBackToWebsiteTools');
    [$forumCategoriesUrl, $forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack] = $scope('forumCategoriesUrl', 'forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack');
    [$forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected] = $scope('forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected');
    [$forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle] = $scope('forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle');
    [$forumWorkspaceTool, $forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection, $message] = $scope('forumWorkspaceTool', 'forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection', 'message');
    [$nextBefore, $saved, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('nextBefore', 'saved', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$thread, $versionHistoryPath, $versionKinds, $versionThreadPath, $versions] = $scope('thread', 'versionHistoryPath', 'versionKinds', 'versionThreadPath', 'versions');
    [$versionsBefore, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('versionsBefore', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$versionKinds=['created'=>'Thread started','edited'=>'Opening edited','locked'=>'Thread locked','unlocked'=>'Thread unlocked',
    'moved'=>'Thread moved','restored'=>'Earlier opening restored','baseline'=>'Current opening first recorded'];
?>
<div class="site-workspace forum-workspace" id="forum-thread-versions">
    <?php
    $forumWorkspaceTitle='Saved opening-message versions';
    $forumWorkspaceDescription='Review earlier saved titles and messages for '.$thread['title'].'.';
    $forumWorkspaceSection='threads';$forumWorkspaceBack=['href'=>$versionThreadPath,'label'=>'Back to saved thread'];
    require __DIR__.'/partials/forum-workspace.php';
    require __DIR__.'/partials/forum-opening-history-style.php';
    ?>
    <p>Only the opening title and message can be restored. The current category, lock, replies, reports and approved public copy stay as they are.</p>
    <p>Current version <?= (int)$currentVersion['revision'] ?> · <?= e($category['name']) ?> · <?= $thread['locked']?'Locked':'Unlocked' ?></p>
    <p>History starts when versions are recorded. Earlier overwritten messages cannot be recovered here. A “first recorded” entry captures the then-current message, not its original creation time. Times below are UTC.</p>
    <?php if($versions===[]): ?><section class="card card-body mb-4"><h2 class="h5">No recorded versions in this view</h2><p class="mb-0"><?= $versionsBefore===null?'This existing thread has no recorded opening-message history yet. Its next successful change will keep the current opening first.':'There are no older recorded versions on this page.' ?></p></section><?php endif; ?>
    <ol class="list-unstyled d-grid gap-3" aria-label="Saved opening-message versions">
        <?php foreach($versions as $saved): ?><li class="card card-body">
            <h2 class="h5 text-break"><?= e($saved['title']) ?></h2>
            <p>Version <?= (int)$saved['revision'] ?><?= $saved['revision']===$currentVersion['revision']?' · Current opening':'' ?> · <?= e($versionKinds[$saved['mutation']]) ?> · <?= e($saved['recorded_at']) ?> UTC</p>
            <a class="site-link align-self-start" href="<?= e($versionHistoryPath.'&version='.$saved['revision']) ?>">Review version <?= (int)$saved['revision'] ?></a>
        </li><?php endforeach; ?>
    </ol>
    <?php if($versionsBefore!==null || $nextBefore!==null): ?><nav aria-label="Opening-message version pages">
        <?php if($versionsBefore!==null): ?><a class="site-link me-2" href="<?= e($versionHistoryPath) ?>">Newest versions</a><?php endif; ?>
        <?php if($nextBefore!==null): ?><a class="site-link" href="<?= e($versionHistoryPath.'&before='.$nextBefore) ?>">Older versions</a><?php endif; ?>
    </nav><?php endif; ?>
</div>
