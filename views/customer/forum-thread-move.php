<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-thread-move' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $canMoveOnPage, $category, $destinations] = $scope('authUser', 'canEdit', 'canMoveOnPage', 'category', 'destinations');
    [$forumBackToWebsiteTools, $forumCategoriesUrl, $forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction] = $scope('forumBackToWebsiteTools', 'forumCategoriesUrl', 'forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction');
    [$forumWorkspaceBack, $forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection] = $scope('forumWorkspaceBack', 'forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection');
    [$forumWorkspaceSelected, $forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs] = $scope('forumWorkspaceSelected', 'forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs');
    [$forumWorkspaceTitle, $forumWorkspaceTool, $forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection] = $scope('forumWorkspaceTitle', 'forumWorkspaceTool', 'forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection');
    [$message, $moveFormPath, $movePath, $notice, $option, $reloadRequired] = $scope('message', 'moveFormPath', 'movePath', 'notice', 'option', 'reloadRequired');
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
$moveFilters = $destinations['categoryFilters'] ?? \App\Services\ForumCategoryFilters::fromInput();
$moveFormPath = $moveFormPath ?? $moveFilters->moveUrl((int)$service['id'], (int)$thread['id']);
?>
<div class="site-workspace forum-workspace forum-thread-move">
    <style>
    .forum-thread-move { container: thread-move / inline-size; }
    @container thread-move (max-width: 8rem) {
        .forum-thread-move > form[role=search], .forum-thread-move > ul > li.card { padding-inline: .25rem !important; }
        .forum-thread-move > ul .badge { max-inline-size: 100%; white-space: normal; }
    }
    </style>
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
            <?php if ($reloadRequired): ?><a class="site-link mt-2" href="<?= e($moveFilters->moveUrl((int)$service['id'], (int)$thread['id'], null, false)) ?>">Review current categories</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!$reloadRequired): ?>
        <form method="get" action="<?= e($movePath) ?>" class="card card-body mb-4" role="search" aria-label="Find move destinations">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-sm">
                    <label for="forum-move-search" class="form-label">Category name</label>
                    <input class="form-control" type="search" name="q" id="forum-move-search" maxlength="80" value="<?= e($moveFilters->searchValue) ?>" aria-describedby="forum-move-search-help<?= isset($moveFilters->errors['q'])?' forum-move-errors':'' ?>"<?= isset($moveFilters->errors['q'])?' aria-invalid="true"':'' ?>>
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Find categories</button></div>
                <?php if ($moveFilters->active() || $moveFilters->errors !== []): ?><div class="col-auto"><a class="site-link" href="<?= e($movePath) ?>">Clear search</a></div><?php endif; ?>
            </div>
            <p class="small mb-0 mt-2" id="forum-move-search-help">Search saved category names, including older pages. Only active destinations other than the current category can be selected.</p>
        </form>
        <?php if ($moveFilters->errors !== []): ?>
            <div class="alert alert-warning" role="alert" id="forum-move-errors">
                <p class="mb-1"><strong>Correct the search to see category choices.</strong> No destination was selected or moved.</p>
                <?php foreach ($moveFilters->errors as $filterError): ?><p class="mb-1"><?= e($filterError) ?></p><?php endforeach; ?>
            </div>
        <?php else: $canMoveOnPage = false; ?>
        <p class="small"><?= count($destinations['categories']) ?> <?= count($destinations['categories']) === 1?'category':'categories' ?> on this page</p>
        <ul class="list-unstyled d-grid gap-2">
            <?php foreach ($destinations['categories'] as $option): ?>
                <li class="card card-body d-flex flex-row flex-wrap justify-content-between align-items-center gap-2">
                    <div class="flex-grow-1 text-break" style="min-width:0">
                        <h2 class="h6 mb-1"><?= e($option['name']) ?></h2>
                        <?php if (($option['description'] ?? '') !== ''): ?><p class="mb-0" style="white-space:pre-wrap"><?= e($option['description']) ?></p><?php endif; ?>
                    </div>
                    <?php if ($option['id'] === $category['id']): ?>
                        <span class="badge text-bg-secondary">Current category</span>
                    <?php elseif ($option['archived']): ?>
                        <span class="badge text-bg-secondary">Archived</span>
                    <?php else: ?>
                        <?php $canMoveOnPage = true; ?>
                        <form method="post" action="<?= e($moveFormPath) ?>" class="m-0">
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
        <?php if (!$canMoveOnPage): ?><p>No active destinations on this page. <?= $moveFilters->active()?'Try another category name or clear the search.':'Browse other categories.' ?> You can also <a href="/services/<?= (int) $service['id'] ?>/forum">manage categories</a>.</p><?php endif; ?>
        <nav aria-label="Category choices" class="d-flex flex-wrap gap-3">
            <?php if ($destinations['before'] !== null): ?><a class="site-link" href="<?= e($moveFilters->moveUrl((int)$service['id'], (int)$thread['id'], null, false)) ?>">Newest categories</a><?php endif; ?>
            <?php if ($destinations['nextBefore'] !== null): ?><a class="site-link" href="<?= e($moveFilters->moveUrl((int)$service['id'], (int)$thread['id'], $destinations['nextBefore'])) ?>">Older categories</a><?php endif; ?>
        </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
