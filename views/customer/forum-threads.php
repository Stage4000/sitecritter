<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-threads' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$activeCategoryId, $activeChoices, $authUser, $before, $canEdit] = $scope('activeCategoryId', 'activeChoices', 'authUser', 'before', 'canEdit');
    [$category, $categoryId, $clearThreadFiltersUrl, $cursor, $entry] = $scope('category', 'categoryId', 'clearThreadFiltersUrl', 'cursor', 'entry');
    [$followup, $forumAccent, $forumBackToWebsiteTools, $forumCategoriesUrl, $forumPath] = $scope('followup', 'forumAccent', 'forumBackToWebsiteTools', 'forumCategoriesUrl', 'forumPath');
    [$forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack, $forumWorkspaceBase] = $scope('forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack', 'forumWorkspaceBase');
    [$forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected, $forumWorkspaceTab] = $scope('forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected', 'forumWorkspaceTab');
    [$forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle, $forumWorkspaceTool] = $scope('forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle', 'forumWorkspaceTool');
    [$forumWorkspaceTools, $hasMessage, $hasThreadFilters, $isolatedSiteNavigationSection, $label] = $scope('forumWorkspaceTools', 'hasMessage', 'hasThreadFilters', 'isolatedSiteNavigationSection', 'label');
    [$lock, $message, $nextBefore, $query, $search] = $scope('lock', 'message', 'nextBefore', 'query', 'search');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $state, $threadCategoryLinks] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'state', 'threadCategoryLinks');
    [$threadCategoryLinksMore, $threadFilterInvalid, $threadFollowupFilter, $threadFollowupInvalid, $threadLockFilter] = $scope('threadCategoryLinksMore', 'threadFilterInvalid', 'threadFollowupFilter', 'threadFollowupInvalid', 'threadLockFilter');
    [$threadLockFilterInvalid, $threadRenderer, $threadSearch, $threadSearchInvalid, $threadUrl] = $scope('threadLockFilterInvalid', 'threadRenderer', 'threadSearch', 'threadSearchInvalid', 'threadUrl');
    [$threads, $value, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('threads', 'value', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$threadSearch ??= '';
$threadSearchInvalid ??= false;
$threadLockFilter ??= '';
$threadLockFilterInvalid ??= false;
$threadFollowupFilter ??= '';
$threadFollowupInvalid ??= false;
$threadFilterInvalid = $threadSearchInvalid || $threadLockFilterInvalid || $threadFollowupInvalid;
$hasThreadFilters = $threadSearch !== '' || $threadLockFilter !== '' || $threadFollowupFilter !== '';
$threadUrl = static function (?int $categoryId, string $search, ?int $cursor = null, ?string $lock = null, ?string $followup = null) use ($forumPath, $threadLockFilter, $threadFollowupFilter): string {
    $query = array_filter(['category' => $categoryId, 'q' => $search, 'before' => $cursor, 'lock'=>$lock ?? $threadLockFilter, 'follow_up'=>$followup ?? $threadFollowupFilter],
        static fn (mixed $value): bool => $value !== null && $value !== '');
    return $forumPath . '/threads' . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
};
$activeCategoryId = $category === null ? null : (int) $category['id'];
$clearThreadFiltersUrl = $threadUrl($activeCategoryId, '', null, '', '');
?>
<div class="site-workspace forum-workspace"<?= isset($forumAccent) ? ' style="--accent:' . e($forumAccent) . '"' : '' ?>>
    <?php
    $forumWorkspaceTitle = $category === null ? 'All threads' : $category['name'];
    $forumWorkspaceDescription = $category !== null && $category['archived']
        ? 'This category is archived. Existing threads can still be read.' : 'Read and organize private discussions for this website.';
    $forumWorkspaceSection = 'threads';
    $forumThreadsUrl = $threadUrl(null, $threadSearch);
    $forumWorkspaceAction = $category !== null && !$category['archived']
        ? ['href'=>$forumPath . '/categories/' . (int) $category['id'] . '/threads/new', 'label'=>'Start a thread'] : null;
    require __DIR__ . '/partials/forum-workspace.php';
    ?>

    <?php if ($hasThreadFilters || $threadFilterInvalid): ?>
        <div class="forum-applied-filters" role="group" aria-label="Applied thread filters">
            <strong>Current view</strong>
            <?php if ($threadSearch !== '' && !$threadSearchInvalid): ?><span>Title contains “<?= e($threadSearch) ?>”</span><?php endif; ?>
            <?php if ($threadLockFilter !== '' && !$threadLockFilterInvalid): ?><span><?= $threadLockFilter === 'locked' ? 'Locked' : 'Unlocked' ?> threads</span><?php endif; ?>
            <?php if ($threadFollowupFilter !== '' && !$threadFollowupInvalid): ?><span><?= $threadFollowupFilter === 'needs' ? 'Needs follow-up' : 'Follow-up done' ?></span><?php endif; ?>
            <?php if ($threadFilterInvalid): ?><span>Correct a filter to see results</span><?php endif; ?>
            <?php if (!$threadFilterInvalid && $threads !== []): ?><span class="forum-filter-count"><?= count($threads) ?> <?= count($threads) === 1 ? 'thread' : 'threads' ?> on this page</span><?php endif; ?>
            <a class="site-link" href="<?= e($clearThreadFiltersUrl) ?>">Clear thread filters</a>
        </div>
    <?php endif; ?>

    <details class="forum-filter-panel"<?= $threadFilterInvalid ? ' open' : '' ?>>
        <summary>Filter threads</summary>
    <form method="get" action="<?= e($forumPath) ?>/threads" class="site-filter-toolbar" role="search" aria-label="Forum threads">
        <?php if ($activeCategoryId !== null): ?>
            <input type="hidden" name="category" value="<?= $activeCategoryId ?>">
        <?php endif; ?>
        <div class="site-filter-field">
        <label class="form-label fw-semibold" for="forum-thread-lock">Thread lock status</label>
        <select class="form-select" id="forum-thread-lock" name="lock" style="min-height:44px"<?= $threadLockFilterInvalid ? ' aria-invalid="true" aria-describedby="forum-lock-error"' : '' ?>>
            <option value="">All lock states</option>
            <option value="unlocked"<?= $threadLockFilter === 'unlocked' ? ' selected' : '' ?>>Unlocked threads</option>
            <option value="locked"<?= $threadLockFilter === 'locked' ? ' selected' : '' ?>>Locked threads</option>
        </select>
        </div>
        <div class="site-filter-field">
        <label class="form-label fw-semibold" for="forum-thread-search">Search thread titles</label>
            <input class="form-control" type="search" id="forum-thread-search" name="q"
                   value="<?= e($threadSearch) ?>" maxlength="120" style="min-height:44px"<?= $threadSearchInvalid ? ' aria-invalid="true" aria-describedby="forum-search-error"' : '' ?>>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Search</button>
            <?php if ($threadSearch !== '' || $threadSearchInvalid): ?>
                <a class="site-link" href="<?= e($threadUrl($activeCategoryId, '')) ?>">Clear search</a>
            <?php endif; ?>
        </div>
        <?php if ($threadLockFilter !== '' || $threadLockFilterInvalid): ?>
            <p class="mt-3 mb-0"><a class="site-link" href="<?= e($threadUrl($activeCategoryId, $threadSearch, null, '')) ?>">Clear lock filter</a></p>
        <?php endif; ?>
        <?php if ($threadLockFilterInvalid): ?><p class="mb-0 mt-2" id="forum-lock-error" role="alert">Choose All lock states, Unlocked threads or Locked threads, then search again. No thread results are shown until the filter is corrected.</p><?php endif; ?>
        <?php if ($threadSearchInvalid): ?>
            <p class="mb-0 mt-2" id="forum-search-error" role="alert">That search could not be run. Enter up to 120 characters or clear the search to see all threads in this view.</p>
        <?php endif; ?>
        <?php if ($threadFollowupFilter !== ''): ?><input type="hidden" name="follow_up" value="<?= e($threadFollowupFilter) ?>"><?php endif; ?>
        <?php if ($threadFollowupInvalid): ?><p id="forum-followup-filter-error" role="alert">Choose a follow-up filter below. No thread results are shown until the filter is corrected.</p><?php endif; ?>
    </form>
    </details>
    <nav class="d-flex flex-wrap align-items-center gap-3 mb-3" aria-label="Thread follow-up">
        <?php foreach ([''=>'Any follow-up state','needs'=>'Needs follow-up','done'=>'Follow-up done'] as $state=>$label): ?>
            <a class="site-link d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e($threadUrl($activeCategoryId,$threadSearch,followup:$state)) ?>"<?= !$threadFollowupInvalid && $threadFollowupFilter === $state ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!empty($threadCategoryLinks)): ?>
        <details class="border rounded p-3 mb-4">
            <summary class="site-link">Browse threads by category</summary>
            <ul class="list-unstyled d-flex flex-wrap gap-2 mb-0 mt-2">
                <?php foreach ($threadCategoryLinks as $entry): ?>
                    <li><a class="site-link" href="<?= e($threadUrl((int) $entry['id'], $threadSearch)) ?>"<?= $category !== null && $entry['id'] === $category['id'] ? ' aria-current="page"' : '' ?>><?= e($entry['name']) ?><?= $entry['archived'] ? ' (archived)' : '' ?></a></li>
                <?php endforeach; ?>
                <?php if (!empty($threadCategoryLinksMore)): ?>
                    <li><a class="site-link" href="<?= e($forumPath) ?>">See all categories</a></li>
                <?php endif; ?>
            </ul>
        </details>
    <?php endif; ?>

    <?php if (!$threadFilterInvalid && $threads === []): ?>
        <section class="site-empty-state" aria-labelledby="forum-thread-empty">
            <h2 class="h5" id="forum-thread-empty"><?= $hasThreadFilters ? ($before === null ? 'No matching threads' : 'No older matches') : ($before === null ? 'No threads yet' : 'No older threads') ?></h2>
            <?php if ($hasThreadFilters): ?>
                <p class="mb-0">Try another title, lock or follow-up status, or use Clear thread filters above to see every thread in this category.</p>
            <?php elseif ($before === null && $category === null && !$threadFilterInvalid): ?>
                <?php $activeChoices = array_filter($threadCategoryLinks ?? [], static fn (array $entry): bool => !$entry['archived']); ?>
                <?php if ($activeChoices !== []): ?>
                    <p>Choose a category for your first private discussion.</p>
                    <ul class="list-unstyled d-flex flex-wrap gap-2 mb-3">
                        <?php foreach ($activeChoices as $entry): ?>
                            <li><a class="site-link" href="<?= e($forumPath) ?>/categories/<?= (int) $entry['id'] ?>/threads/new">Start in <?= e($entry['name']) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p>Open Categories to find an active category or add one before starting a discussion.</p>
                <?php endif; ?>
                <a class="site-link align-self-start" href="<?= e($forumPath) ?>">Manage categories</a>
            <?php elseif ($before === null && $category !== null && !$category['archived']): ?>
                <p class="mb-0">Start a thread to add the first private discussion to this category.</p>
            <?php endif; ?>
        </section>
    <?php elseif (!$threadFilterInvalid): ?>
        <ul class="forum-threads">
            <?php $threadRenderer = new \App\Services\ForumThreadRenderer(); ?>
            <?php foreach ($threads as $entry): ?>
                <?= $threadRenderer->render((int) $service['id'], $entry, titleSearch: $threadSearch, cursor: $before, fromAllThreads: $activeCategoryId === null, lockFilter: $threadLockFilter, followupFilter: $threadFollowupFilter) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if (!$threadFilterInvalid && ($before !== null || $nextBefore !== null)): ?>
        <nav aria-label="Thread pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($threadUrl($activeCategoryId, $threadSearch)) ?>">Newest threads</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($threadUrl($activeCategoryId, $threadSearch, (int) $nextBefore)) ?>">Older threads</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
<style>
.forum-workspace .forum-applied-filters{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem .75rem;margin-bottom:1.25rem;padding:.75rem 1rem;border:1px solid var(--dash-edge,#dce3e9);border-inline-start:4px solid var(--dash-action,#b42332);border-radius:.75rem;background:var(--dash-subtle,#f5f6f8);overflow-wrap:anywhere}
.forum-workspace .forum-applied-filters strong{font-size:.85rem}
.forum-workspace .forum-applied-filters span{padding:.3rem .6rem;border:1px solid var(--dash-edge,#dce3e9);border-radius:999px;background:var(--dash-surface,#fff);font-size:.85rem}
.forum-workspace .forum-applied-filters .site-link{margin-inline-start:auto;min-height:44px}
.forum-workspace .forum-applied-filters .forum-filter-count{border:0;background:transparent;color:var(--dash-muted,#52606d);font-weight:650}
</style>
