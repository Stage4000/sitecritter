<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $categories, $categoryFilters] = $scope('authUser', 'before', 'canEdit', 'categories', 'categoryFilters');
    [$clearSearch, $clearStatus, $entry, $filterError, $filterLabel] = $scope('clearSearch', 'clearStatus', 'entry', 'filterError', 'filterLabel');
    [$filterValue, $forumAccent, $forumBackToWebsiteTools, $forumCategoriesUrl, $forumPath] = $scope('filterValue', 'forumAccent', 'forumBackToWebsiteTools', 'forumCategoriesUrl', 'forumPath');
    [$forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack, $forumWorkspaceBase] = $scope('forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack', 'forumWorkspaceBase');
    [$forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected, $forumWorkspaceTab] = $scope('forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected', 'forumWorkspaceTab');
    [$forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle, $forumWorkspaceTool] = $scope('forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle', 'forumWorkspaceTool');
    [$forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection, $message, $nextBefore] = $scope('forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection', 'message', 'nextBefore');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $website, $workspaceArticleIndex] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$categoryFilters ??= \App\Services\ForumCategoryFilters::fromInput(null, null, $before ?? null);
$forumCategoriesUrl = $categoryFilters->listUrl((int) $service['id']);
$forumWorkspaceTitle = 'Forum';
$forumBackToWebsiteTools = true;
$forumWorkspaceDescription = 'Organize private discussion categories, read threads and review owner reports.';
$forumWorkspaceSection = 'categories';
$forumWorkspaceAction = ['href' => $categoryFilters->categoryUrl((int) $service['id'], null), 'label' => 'Add category'];
$forumWorkspaceTools = [
    ['href' => $forumPath . '/publication', 'label' => 'Public reading area'],
    ['href' => $forumPath . '/appearance-preview', 'label' => 'Preview appearance'],
];
$clearSearch = \App\Services\ForumCategoryFilters::fromInput(null, $categoryFilters->status);
$clearStatus = \App\Services\ForumCategoryFilters::fromInput($categoryFilters->search);
?>
<div class="site-workspace forum-workspace forum-home"<?= isset($forumAccent) ? ' style="--accent:' . e($forumAccent) . '"' : '' ?>>
    <link rel="stylesheet" href="/assets/forum-home.css">
    <?php require __DIR__ . '/partials/forum-workspace.php'; ?>

    <div class="forum-home-section-heading">
        <div>
            <p class="site-module-eyebrow">Organize discussions</p>
            <h2 class="h4">Categories</h2>
            <p>Find a saved category by name or status. These records are private; no community content is published here.</p>
        </div>
        <?php if ($categoryFilters->errors === [] && $categories !== []): ?>
            <p class="forum-home-page-count"><?= count($categories) ?> <?= count($categories) === 1 ? 'category' : 'categories' ?> on this page</p>
        <?php endif; ?>
    </div>
    <details class="site-module-help forum-filter-panel forum-category-filters"<?= $categoryFilters->active() || $before !== null || $categoryFilters->errors !== [] ? ' open' : '' ?>>
        <summary>Filter categories</summary>
        <?php if ($categoryFilters->errors !== []): ?>
            <div class="alert alert-warning" role="alert" id="category-filter-errors">
                <p class="mb-1"><strong>Correct the filters to see categories.</strong> No category results are shown.</p>
                <?php foreach ($categoryFilters->errors as $filterError): ?><p class="mb-1"><?= e($filterError) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="get" action="<?= e($forumPath) ?>" class="site-filter-toolbar" role="search" aria-label="Filter Forum categories">
            <div class="site-filter-field">
                <label class="form-label" for="forum-category-search">Category name</label>
                <input class="form-control" type="search" id="forum-category-search" name="q" value="<?= e($categoryFilters->searchValue) ?>" maxlength="80" aria-describedby="category-search-help<?= isset($categoryFilters->errors['q']) ? ' category-filter-errors' : '' ?>"<?= isset($categoryFilters->errors['q']) ? ' aria-invalid="true"' : '' ?>>
            </div>
            <div class="site-filter-field">
                <label class="form-label" for="forum-category-filter-status">Category status</label>
                <select class="form-select" id="forum-category-filter-status" name="status"<?= isset($categoryFilters->errors['status']) ? ' aria-invalid="true" aria-describedby="category-filter-errors"' : '' ?>>
                    <?php if (isset($categoryFilters->errors['status'])): ?><option value="<?= e($categoryFilters->statusValue) ?>" selected>Choose a valid category status</option><?php endif; ?>
                    <?php foreach (['all' => 'All categories', 'active' => 'Active', 'archived' => 'Archived'] as $filterValue => $filterLabel): ?>
                        <option value="<?= e($filterValue) ?>"<?= !isset($categoryFilters->errors['status']) && $categoryFilters->status === $filterValue ? ' selected' : '' ?>><?= e($filterLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-outline-primary" type="submit">Filter categories</button>
            <?php if ($categoryFilters->active() || $before !== null || $categoryFilters->errors !== []): ?><a class="site-link" href="<?= e($forumPath) ?>">Clear filters</a><?php endif; ?>
        </form>
        <p id="category-search-help" class="form-text">Search up to 80 characters of a category name. Symbols such as % and _ match literally. Applying filters starts with the newest matches.</p>
        <?php if ($categoryFilters->search !== '' || $categoryFilters->status !== 'all'): ?>
            <div class="d-flex flex-wrap gap-3" role="group" aria-label="Applied category filters">
                <?php if ($categoryFilters->search !== ''): ?><a class="site-link" href="<?= e($clearSearch->listUrl((int) $service['id'])) ?>">Clear name search</a><?php endif; ?>
                <?php if ($categoryFilters->status !== 'all'): ?><a class="site-link" href="<?= e($clearStatus->listUrl((int) $service['id'])) ?>">Clear status filter</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </details>

    <?php if ($categoryFilters->errors !== []): ?>
        <div class="site-empty-state"><h3 class="h5">Category results are hidden</h3><p class="mb-0">Correct the filters above, or clear them to return to all categories.</p></div>
    <?php elseif ($categories === []): ?>
        <div class="site-empty-state">
            <?php if ($categoryFilters->active()): ?>
                <h3 class="h5"><?= $before === null ? 'No categories match your filters' : 'No older matching categories' ?></h3>
                <p>Try a different name or status, or clear one filter to widen the results.</p>
                <a class="site-link" href="<?= e($forumPath) ?>">Show all categories</a>
            <?php elseif ($before === null): ?>
                <h3 class="h5">No categories yet</h3>
                <p>Start with a topic people may want to discuss, such as Introductions or General questions.</p>
                <a class="site-link" href="<?= e($categoryFilters->categoryUrl((int) $service['id'], null)) ?>">Create first category</a>
            <?php else: ?>
                <h3 class="h5 mb-0">No older categories</h3>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <ul class="forum-categories">
            <?php foreach ($categories as $entry): ?>
                <?= (new \App\Services\ForumCategoryRenderer())->render((int) $service['id'], $entry, false, $categoryFilters) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($categoryFilters->errors === [] && ($before !== null || $nextBefore !== null)): ?>
        <nav aria-label="Category pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($categoryFilters->listUrl((int) $service['id'], null, false)) ?>">Newest categories</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($categoryFilters->listUrl((int) $service['id'], $nextBefore)) ?>">Older categories</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
