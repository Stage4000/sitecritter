<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-thread-move' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $canMoveOnPage, $category, $destinations] = $scope('authUser', 'canEdit', 'canMoveOnPage', 'category', 'destinations');
    [$forumBackToWebsiteTools, $forumCategoriesUrl, $forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction] = $scope('forumBackToWebsiteTools', 'forumCategoriesUrl', 'forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction');
    [$forumWorkspaceBack, $forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection] = $scope('forumWorkspaceBack', 'forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection');
    [$forumWorkspaceSelected, $forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs] = $scope('forumWorkspaceSelected', 'forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs');
    [$forumWorkspaceTitle, $forumWorkspaceTool, $forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection] = $scope('forumWorkspaceTitle', 'forumWorkspaceTool', 'forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection');
    [$message, $movePath, $notice, $option, $reloadRequired] = $scope('message', 'movePath', 'notice', 'option', 'reloadRequired');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $thread, $threadPath] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'thread', 'threadPath');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$threadPath = '/services/' . (int) $service['id'] . '/forum/threads/' . (int) $thread['id'];
$movePath = $threadPath . '/move';
?>
<div class="site-workspace forum-workspace">
    <?php
    $forumWorkspaceTitle = 'Move thread';
    $forumWorkspaceDescription = 'Choose an active destination for this saved discussion.';
    $forumWorkspaceSection = 'threads';
    $forumWorkspaceBack = ['href'=>$threadPath, 'label'=>'Back to thread'];
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <p>Move <strong><?= e($thread['title']) ?></strong> from <strong><?= e($category['name']) ?></strong> to another active category. The message and lock status stay the same.</p>
    <?php if ($notice !== ''): ?>
        <div class="alert alert-warning" role="alert">
            <p class="mb-0"><?= e($notice) ?></p>
            <?php if ($reloadRequired): ?><a class="site-link mt-2" href="<?= e($movePath) ?>">Review current categories</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!$reloadRequired): $canMoveOnPage = false; ?>
        <ul class="list-unstyled d-grid gap-2">
            <?php foreach ($destinations['categories'] as $option): ?>
                <li class="card card-body d-flex flex-row flex-wrap justify-content-between align-items-center gap-2">
                    <span><?= e($option['name']) ?></span>
                    <?php if ($option['id'] === $category['id']): ?>
                        <span class="badge text-bg-secondary">Current category</span>
                    <?php elseif ($option['archived']): ?>
                        <span class="badge text-bg-secondary">Archived</span>
                    <?php else: ?>
                        <?php $canMoveOnPage = true; ?>
                        <form method="post" action="<?= e($movePath) ?>" class="m-0">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="move">
                            <input type="hidden" name="thread_revision" value="<?= (int) $thread['revision'] ?>">
                            <input type="hidden" name="category_revision" value="<?= (int) $category['revision'] ?>">
                            <input type="hidden" name="target_category" value="<?= (int) $option['id'] ?>">
                            <input type="hidden" name="target_revision" value="<?= (int) $option['revision'] ?>">
                            <button class="btn btn-outline-primary" type="submit" aria-label="Move here: <?= e($option['name']) ?>">Move here</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$canMoveOnPage): ?><p>No active destinations on this page. Browse other categories or <a href="/services/<?= (int) $service['id'] ?>/forum">manage categories</a>.</p><?php endif; ?>
    <?php endif; ?>
    <nav aria-label="Category choices">
        <?php if (!$reloadRequired && $destinations['before'] !== null): ?><a class="site-link" href="<?= e($movePath) ?>">Newest categories</a><?php endif; ?>
        <?php if (!$reloadRequired && $destinations['nextBefore'] !== null): ?><a class="site-link" href="<?= e($movePath) ?>?before=<?= (int) $destinations['nextBefore'] ?>">Older categories</a><?php endif; ?>
    </nav>
</div>
