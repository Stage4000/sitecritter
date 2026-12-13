<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/articles-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$articlePlans, $articles, $articlesPath, $authUser, $before] = $scope('articlePlans', 'articles', 'articlesPath', 'authUser', 'before');
    [$canEdit, $currentListPath, $destination, $draftPath, $draftTitle] = $scope('canEdit', 'currentListPath', 'destination', 'draftPath', 'draftTitle');
    [$editQuery, $filterQuery, $filteredPath, $item, $message] = $scope('editQuery', 'filterQuery', 'filteredPath', 'item', 'message');
    [$newestForTopic, $nextBefore, $notice, $olderArticlesPath, $previewQuery] = $scope('newestForTopic', 'nextBefore', 'notice', 'olderArticlesPath', 'previewQuery');
    [$releaseQuery, $releaseTogglePath, $releaseToggleQuery, $savedPlan, $savedSummary] = $scope('releaseQuery', 'releaseTogglePath', 'releaseToggleQuery', 'savedPlan', 'savedSummary');
    [$savedTopic, $savedTopics, $savedTopicsLimited, $selectedBlogState, $selectedBlogVersions] = $scope('savedTopic', 'savedTopics', 'savedTopicsLimited', 'selectedBlogState', 'selectedBlogVersions');
    [$selectedVersion, $service, $serviceId, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('selectedVersion', 'service', 'serviceId', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$titleSearch, $topic, $value, $website, $workspaceArticleIndex] = $scope('titleSearch', 'topic', 'value', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$articlesPath = '/services/' . (int) $service['id'] . '/articles';
$topic = $topic ?? null;
$titleSearch = $titleSearch ?? '';
$selectedBlogState = $selectedBlogState ?? '';
$selectedBlogVersions = $selectedBlogVersions ?? [];
$releaseQuery = $selectedBlogState === '' ? [] : ['check_release'=>'1'];
$previewQuery = '?' . http_build_query(array_filter([
    'from_drafts' => '1', 'topic' => $topic, 'q' => $titleSearch === '' ? null : $titleSearch,
    'check_release' => $releaseQuery['check_release'] ?? null, 'before' => $before,
], static fn ($value): bool => $value !== null), '', '&', PHP_QUERY_RFC3986);
$filterQuery = http_build_query(['topic'=>$topic, 'q'=>$titleSearch === '' ? null : $titleSearch] + $releaseQuery, '', '&', PHP_QUERY_RFC3986);
$editQuery = ($filterQuery !== '' || $before !== null) ? $previewQuery : '';
$filteredPath = $articlesPath . ($filterQuery !== '' ? '?' . $filterQuery : '');
$newestForTopic = $articlesPath . ($topic === null ? '' : '?topic=' . rawurlencode($topic));
$olderArticlesPath = $nextBefore === null ? null : $filteredPath . ($filterQuery === '' ? '?' : '&') . 'before=' . (int)$nextBefore;
$currentListPath = $filteredPath . ($before === null ? '' : ($filterQuery === '' ? '?' : '&') . 'before=' . (int)$before);
$releaseToggleQuery = http_build_query(array_filter([
    'topic'=>$topic, 'q'=>$titleSearch === '' ? null : $titleSearch, 'before'=>$before,
    'check_release'=>$selectedBlogState === '' ? '1' : null,
], static fn ($value): bool => $value !== null), '', '&', PHP_QUERY_RFC3986);
$releaseTogglePath = $articlesPath . ($releaseToggleQuery === '' ? '' : '?' . $releaseToggleQuery);
?>
<div class="site-workspace">
    <header class="site-module-header">
        <div>
            <p class="site-module-eyebrow"><?= e($website['name']) ?></p>
            <a class="site-workspace-home" href="/services/<?= (int) $service['id'] ?>#site-content-hub-heading">Back to website tools</a>
            <h1>Articles</h1>
            <p class="site-module-description">Write, organize and preview private drafts. Saving a draft does not publish it.</p>
        </div>
        <div class="site-module-actions">
            <a class="btn btn-primary" href="<?= e($articlesPath . '/new') ?>">Write an article</a>
        </div>
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <nav class="site-module-tabs" aria-label="Article workspace">
        <a class="site-link" href="<?= e($currentListPath) ?>" aria-current="page">Saved drafts</a>
        <a class="site-link" href="<?= e($articlesPath . '/planner') ?>" aria-label="Open editorial planner">Planner</a>
        <a class="site-link" href="<?= e($articlesPath . '?view=approvals') ?>" aria-label="Recorded release approvals">Release approvals</a>
        <a class="site-link" href="<?= e($articlesPath . '/topics') ?>" aria-label="Organize article topics">Topics</a>
        <a class="site-link" href="<?= e('/services/' . (int)$service['id'] . '/builder/blog-layout') ?>" aria-label="Change Blog layout">Blog layout</a>
    </nav>

    <section class="card card-body mt-3 mb-3" aria-labelledby="article-selected-release">
        <h2 id="article-selected-release" class="h5">Selected Blog release</h2>
        <?php if ($selectedBlogState === 'verified'): ?>
            <p>These labels compare each saved draft with the verified selected release. They don’t check what a visitor can reach right now.</p>
        <?php elseif ($selectedBlogState === 'none'): ?>
            <p>No checked Blog release is selected. Your saved drafts are still available below.</p>
        <?php elseif ($selectedBlogState === 'unavailable'): ?>
            <p>The selected release couldn’t be verified. Its article versions are unknown. Your saved drafts are still available below.</p>
        <?php else: ?>
            <p>Check which saved versions are in the currently selected release. Nothing is published or changed.</p>
        <?php endif; ?>
        <div><a class="site-link" href="<?= e($releaseTogglePath) ?>"><?= $selectedBlogState === '' ? 'Check selected release' : 'Hide release details' ?></a></div>
    </section>
    <?php if (!isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])): ?>
    <details class="site-module-help site-filter-disclosure">
        <summary>Open a saved article source as a new draft</summary>
        <?php $serviceId = (int) $service['id']; require __DIR__ . '/partials/article-source-import-form.php'; ?>
    </details>
    <?php endif; ?>
    <?php if (!empty($notice)): ?><p class="article-notice" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <details class="site-module-help site-filter-disclosure"<?= ($titleSearch !== '' || $topic !== null || !empty($notice)) ? ' open' : '' ?>>
        <summary>Filter articles</summary>
        <form class="site-filter-toolbar" method="get" action="<?= e($articlesPath) ?>" role="search" aria-label="Filter article drafts">
            <?php if ($selectedBlogState !== ''): ?><input type="hidden" name="check_release" value="1"><?php endif; ?>
            <div class="site-filter-field">
                <label for="article-title-search">Search saved titles or summaries</label>
                <input class="form-control" id="article-title-search" type="search" name="q" maxlength="80" value="<?= e($titleSearch) ?>" aria-describedby="article-reference-help">
                <p class="small mb-0" id="article-reference-help">For an exact article number, enter # followed by its number, for example #123.</p>
            </div>
            <div class="site-filter-field">
                <label for="article-topic-filter">Topic</label>
                <input class="form-control" type="text" id="article-topic-filter" name="topic" maxlength="80"
                       value="<?= e($topic ?? '') ?>" aria-describedby="article-topic-filter-help"<?= !empty($savedTopics) ? ' list="article-filter-topics"' : '' ?>>
                <?php if (!empty($savedTopics)): ?>
                    <datalist id="article-filter-topics">
                        <?php foreach ($savedTopics as $savedTopic): ?><option value="<?= e($savedTopic) ?>"></option><?php endforeach; ?>
                    </datalist>
                <?php endif; ?>
            </div>
            <div class="site-module-actions">
                <button class="btn btn-outline-primary" type="submit">Filter drafts</button>
                <?php if ($titleSearch !== '' || $topic !== null): ?><a class="site-link" href="<?= e($articlesPath) ?>">Clear filters</a><?php endif; ?>
            </div>
        </form>
        <p class="site-module-help" id="article-topic-filter-help"><?= !empty($savedTopics) ? 'Choose a suggestion or enter an exact saved topic, including capitalization.' : 'Enter an exact saved topic, including capitalization.' ?><?= !empty($savedTopicsLimited) ? ' Suggestions show the first 50 saved topics; you can enter another topic.' : '' ?> Leave Topic blank for all topics.</p>
        <?php if ($titleSearch !== '' || $topic !== null): ?>
            <div class="site-module-actions mb-3" role="group" aria-label="Applied article filters">
                <?php if ($titleSearch !== ''): ?><a class="site-link" href="<?= e($topic === null ? $articlesPath : $articlesPath . '?topic=' . rawurlencode($topic)) ?>">Clear search</a><?php endif; ?>
                <?php if ($topic !== null): ?><a class="site-link" href="<?= e($titleSearch === '' ? $articlesPath : $articlesPath . '?q=' . rawurlencode($titleSearch)) ?>">Clear topic</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </details>

    <?php if ($articles === []): ?>
        <section class="site-empty-state" aria-label="Article results">
        <?php if ($titleSearch !== '' && $topic !== null): ?>
            <h2><?= $before !== null ? 'No older matching drafts' : 'No drafts match your filters' ?></h2>
            <p>Try another title or summary, or clear the search to see drafts for this topic.</p>
            <a class="btn btn-outline-primary" href="<?= e($newestForTopic) ?>">Browse this topic without the search</a>
        <?php elseif ($titleSearch !== ''): ?>
            <h2>No matching draft titles or summaries</h2>
            <p>Try a shorter title or summary search or return to your newest saved drafts.</p>
            <a class="btn btn-outline-primary" href="<?= e($articlesPath) ?>">Return to all saved drafts</a>
        <?php elseif ($before !== null): ?>
            <h2>No older articles</h2>
        <?php elseif ($topic !== null): ?>
            <h2 class="text-break">No saved drafts use <?= e($topic) ?></h2>
        <?php else: ?>
            <h2>Your first article starts here</h2>
            <p>Choose Write an article, add a title and your story, then save your draft. You can preview it before anything goes live.</p>
        <?php endif; ?>
        </section>
    <?php else: ?>
        <h2 class="text-break"><?= $topic === null ? 'Saved drafts' : 'Saved drafts for ' . e($topic) ?></h2>
        <?php if ($before !== null || $olderArticlesPath !== null): ?>
            <nav class="site-article-list-shortcuts d-flex flex-wrap gap-2 mb-2" aria-label="Draft list shortcuts">
                <?php if ($before !== null): ?><a class="site-link" href="<?= e($filteredPath) ?>">Back to newest drafts</a><?php endif; ?>
                <?php if ($olderArticlesPath !== null): ?><a class="site-link" href="<?= e($olderArticlesPath) ?>">Browse older drafts</a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php foreach ($articles as $item): ?>
            <?php
                $savedTopic = $item['category'] ?? '';
                $draftPath = $articlesPath . '/' . (int) $item['id'];
                $draftTitle = (string) $item['title'];
                $savedSummary = trim((string) ($item['summary'] ?? ''));
            ?>
            <article class="message-card">
                <h3 class="h5 text-break" id="article-draft-<?= (int) $item['id'] ?>" tabindex="-1" style="scroll-margin-top:5rem"><?= e($draftTitle) ?></h3>
                <span>Saved draft</span>
                <?php if ($selectedBlogState === 'verified'): ?>
                    <?php $selectedVersion = $selectedBlogVersions[(int)$item['id']] ?? null; ?>
                    <p class="small mb-1"><?php if ($selectedVersion === null): ?>Not in the selected release.
                    <?php elseif ($selectedVersion === (int)$item['revision']): ?>This saved version (<?= $selectedVersion ?>) is in the selected release.
                    <?php else: ?>Version <?= $selectedVersion ?> is in the selected release. The saved draft is version <?= (int)$item['revision'] ?>.
                    <?php endif; ?></p>
                <?php endif; ?>
                <span>Saved <?= e((string) $item['updated_at']) ?> (server time)</span>
                <?php if (isset($articlePlans[(int)$item['id']])): ?>
                    <?php $savedPlan = $articlePlans[(int)$item['id']]; ?>
                    <section class="border rounded p-3 my-2" aria-label="Time plan for <?= e($draftTitle) ?>">
                        <h4 class="h6"><?= $savedPlan['cancelled'] ? 'Cancelled time plan' : 'Saved time plan' ?></h4>
                        <p class="small text-break mb-1"><?= e(str_replace('T', ' ', $savedPlan['localTime'])) ?> in <?= e($savedPlan['timezone']) ?> (<?= e($savedPlan['utc']) ?>) for saved version <?= (int)$savedPlan['articleRevision'] ?>.</p>
                        <?php if ($savedPlan['cancelled']): ?><p class="small mb-1">This plan was cancelled. Review it before making another plan.</p>
                        <?php elseif ($savedPlan['articleRevision'] !== $savedPlan['currentRevision']): ?><p class="small mb-1">A newer draft version is saved. Review the article and time plan together.</p><?php endif; ?>
                        <p class="small mb-1">A saved time plan alone does not confirm scheduling or publication.</p>
                        <a class="site-link" href="<?= e($articlesPath . '/time-preview?article=' . (int)$item['id']) ?>" aria-label="Review saved time plan: <?= e($draftTitle) ?>">Review saved time plan</a>
                    </section>
                <?php endif; ?>
                <p class="small text-muted mb-0 mt-2">Article #<?= (int) $item['id'] ?></p>
                <?php if ($savedSummary !== ''): ?>
                    <p class="mt-2 mb-1 text-break"><?= e($savedSummary) ?></p>
                <?php endif; ?>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a class="site-link" href="<?= e($draftPath . $editQuery) ?>"
                        aria-label="Edit draft: <?= e($draftTitle) ?>">Edit draft</a>
                    <a class="site-link" href="<?= e($draftPath . '/preview' . $previewQuery) ?>"
                        aria-label="Preview saved draft: <?= e($draftTitle) ?>">Preview saved draft</a>
                </div>
                <?php if ($topic === null && $savedTopic !== ''): ?>
                    <a class="site-link mt-2 text-break" href="<?= e($articlesPath . '?topic=' . rawurlencode($savedTopic) . ($titleSearch === '' ? '' : '&q=' . rawurlencode($titleSearch))) ?>"
                        aria-label="Filter by topic <?= e($savedTopic) ?>"><?= e($savedTopic) ?></a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav class="d-flex flex-wrap gap-2" aria-label="Article pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($filteredPath) ?>">Newest articles</a><?php endif; ?>
            <?php if ($olderArticlesPath !== null): ?><a class="site-link" href="<?= e($olderArticlesPath) ?>">Older articles</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <details class="site-module-help">
        <summary>About drafts and publication</summary>
        <p>Saving here keeps a private draft. Publishing and automatic scheduling require a separate checked release review.</p>
        <p>Applying filters starts with the newest matching drafts.</p>
    </details>
</div>
