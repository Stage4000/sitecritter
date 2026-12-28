<?php
use App\Services\BlogDraftFilter;

// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/articles-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$service, $website, $authUser, $canEdit, $destination, $message] = $scope('service', 'website', 'authUser', 'canEdit', 'destination', 'message');
    [$workspaceSection, $workspaceArticleIndex, $workspaceHasSiteRecord] = $scope('workspaceSection', 'workspaceArticleIndex', 'workspaceHasSiteRecord');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$articles, $articlePlans, $before, $nextBefore, $notice] = $scope('articles', 'articlePlans', 'before', 'nextBefore', 'notice');
    [$titleSearch, $topic, $savedTopics, $savedTopicsLimited] = $scope('titleSearch', 'topic', 'savedTopics', 'savedTopicsLimited');
    [$canReviewAfterChange] = $scope('canReviewAfterChange');
    [$selectedBlogState, $selectedBlogVersions, $releaseCounts, $releaseFilter, $requestedReleaseFilter] = $scope('selectedBlogState', 'selectedBlogVersions', 'releaseCounts', 'releaseFilter', 'requestedReleaseFilter');
}
$articlesPath = '/services/' . (int) $service['id'] . '/articles';
$topic = $topic ?? null;
$titleSearch = $titleSearch ?? '';
$selectedBlogState = $selectedBlogState ?? '';
$selectedBlogVersions = $selectedBlogVersions ?? [];
$activeRelease = $selectedBlogState === '' ? null : ($releaseFilter ?? BlogDraftFilter::All);
$releaseLabel = static fn (BlogDraftFilter $group): string => match ($group) {
    BlogDraftFilter::All => 'All drafts',
    BlogDraftFilter::Changed => 'Changed',
    BlogDraftFilter::Missing => 'Not included',
    BlogDraftFilter::Matching => 'Same version',
};
$releaseQuery = $activeRelease?->query() ?? [];
$criteria = ['topic' => $topic, 'q' => $titleSearch];
$encode = static fn (array $query): string => http_build_query(
    array_filter($query, static fn (mixed $value): bool => $value !== null && $value !== ''), '', '&', PHP_QUERY_RFC3986
);
$libraryPath = static function (array $query) use ($articlesPath, $encode): string {
    $suffix = $encode($query);
    return $articlesPath . ($suffix === '' ? '' : '?' . $suffix);
};
$filters = $criteria + $releaseQuery;
$currentListPath = $libraryPath($filters + ['before' => $before]);
$filteredPath = $libraryPath($filters);
$olderArticlesPath = $nextBefore === null ? null : $libraryPath($filters + ['before' => (int)$nextBefore]);
$previewQuery = '?' . $encode(['from_drafts' => '1'] + $filters + ['before' => $before]);
$editQuery = $currentListPath !== $articlesPath ? $previewQuery : '';
$releaseTogglePath = $libraryPath($criteria + ['before' => $before, 'check_release' => $activeRelease === null ? '1' : null]);
?>
<div class="site-workspace article-library">
    <?php require __DIR__ . '/partials/article-library-style.php'; ?>
    <header class="article-library-header">
        <div class="article-website">
            <a class="site-workspace-home" href="/services/<?= (int)$service['id'] ?>#site-content-hub-heading">Back to website tools</a>
            <span><?= e($website['name']) ?></span>
        </div>
        <div class="article-library-title">
            <h1>Articles</h1>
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

    <?php require __DIR__ . '/partials/article-library-tools.php'; ?>

    <?php if ($articles === []): ?>
        <section class="site-empty-state" id="draft-results" tabindex="-1" aria-label="Article results">
        <?php if ($before !== null): ?>
            <?php $hasReleaseGroup = $activeRelease !== null && $activeRelease !== BlogDraftFilter::All; ?>
            <h2><?= $hasReleaseGroup ? 'No older drafts in this group' : (($titleSearch !== '' || $topic !== null) ? 'No older matching drafts' : 'No older articles') ?></h2>
            <p>Return to the newest drafts with the same filters.</p>
            <a class="btn btn-outline-primary" href="<?= e($filteredPath) ?>#draft-results">Back to newest drafts</a>
        <?php elseif ($activeRelease !== null && $activeRelease !== BlogDraftFilter::All): ?>
            <?php if ($releaseCounts['all'] === 0 && ($titleSearch !== '' || $topic !== null)): ?>
                <h2>No drafts match your filters</h2>
                <p>Clear your search and topic to see every draft in the <?= e($releaseLabel($activeRelease)) ?> group.</p>
                <a class="btn btn-outline-primary" href="<?= e($libraryPath($releaseQuery)) ?>#article-selected-release">Clear search and topic</a>
            <?php else: ?>
                <h2>No drafts in this group</h2>
                <p>Choose another group to see how your saved drafts compare with the selected release.</p>
                <a class="btn btn-outline-primary" href="<?= e($libraryPath($criteria + ['check_release' => '1'])) ?>#article-selected-release">See all matching drafts</a>
            <?php endif; ?>
        <?php elseif ($titleSearch !== '' && $topic !== null): ?>
            <h2>No drafts match your filters</h2>
            <p>Try another title or summary, or clear the search to see drafts for this topic.</p>
            <a class="btn btn-outline-primary" href="<?= e($libraryPath(['topic' => $topic] + $releaseQuery)) ?>">Browse this topic without the search</a>
        <?php elseif ($titleSearch !== ''): ?>
            <h2>No matching draft titles or summaries</h2>
            <p>Try a shorter title or summary search or return to your newest saved drafts.</p>
            <a class="btn btn-outline-primary" href="<?= e($libraryPath($releaseQuery)) ?>">Return to all saved drafts</a>
        <?php elseif ($topic !== null): ?>
            <h2 class="text-break">No saved drafts use <?= e($topic) ?></h2>
        <?php else: ?>
            <h2>Your first article starts here</h2>
            <p>Choose Write an article, add a title and your story, then save your draft. You can preview it before anything goes live.</p>
        <?php endif; ?>
        </section>
    <?php else: ?>
        <div class="article-library-row">
            <h2 class="text-break" id="draft-results" tabindex="-1"><?= $topic === null ? 'Saved drafts' : 'Saved drafts for ' . e($topic) ?></h2>
            <?php if ($before !== null || $olderArticlesPath !== null): ?>
                <nav class="site-article-list-shortcuts d-flex flex-wrap gap-2" aria-label="Draft list shortcuts">
                    <?php if ($before !== null): ?><a class="site-link" href="<?= e($filteredPath) ?>">Back to newest drafts</a><?php endif; ?>
                    <?php if ($olderArticlesPath !== null): ?><a class="site-link" href="<?= e($olderArticlesPath) ?>">Browse older drafts</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
        <div class="article-library-list">
        <?php foreach ($articles as $item): ?>
            <?php
                $savedTopic = $item['category'] ?? '';
                $draftPath = $articlesPath . '/' . (int) $item['id'];
                $draftTitle = (string) $item['title'];
                $savedSummary = trim((string) ($item['summary'] ?? ''));
                $cover = $item['photo']['path'] ?? '';
                $hasCover = is_string($cover) && preg_match('~\A/uploads/service-' . (int)$service['id'] . '/[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)\z~i', $cover);
                $coverAction = $hasCover ? 'Change photo' : 'Add photo';
                $savedAt = (string)$item['updated_at'];
                $stamp = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $savedAt);
            ?>
            <article class="message-card">
                <div class="article-summary">
                    <a class="article-cover" href="<?= e($draftPath . $editQuery . '#article-photo') ?>"
                       aria-label="<?= e($coverAction . ' for ' . $draftTitle) ?>">
                        <?php if ($hasCover): ?>
                            <img alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" width="128" height="92" src="<?= e($cover) ?>">
                        <?php else: ?>
                            <svg aria-hidden="true" viewBox="0 0 28 28" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M16 5H6a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3h16a3 3 0 0 0 3-3v-8M4 20l6-6 5 5 3-3 6 6M22 2v7M18.5 5.5h7"/>
                                <circle cx="14.5" cy="10.5" r="1.5"/>
                            </svg>
                        <?php endif; ?>
                        <?= e($coverAction) ?>
                    </a>
                    <div class="article-kicker">
                        <span>Article #<?= (int)$item['id'] ?></span>
                        <?php if ($topic === null && $savedTopic !== ''): ?>
                            <a class="article-topic" href="<?= e($libraryPath(['topic' => $savedTopic, 'q' => $titleSearch] + $releaseQuery)) ?>"
                               aria-label="Filter by topic <?= e($savedTopic) ?>"><?= e($savedTopic) ?></a>
                        <?php endif; ?>
                    </div>
                    <h3 id="article-draft-<?= (int)$item['id'] ?>" tabindex="-1"><?= e($draftTitle) ?></h3>
                    <?php if ($savedSummary !== ''): ?><p><?= e($savedSummary) ?></p><?php endif; ?>
                    <p class="article-stamp">Saved <?= e($stamp && $stamp->format('Y-m-d H:i:s') === $savedAt ? $stamp->format('j M Y, H:i') : $savedAt) ?> (server time)</p>
                </div>
                <?php if ($selectedBlogState === 'verified'): ?>
                    <?php $selectedVersion = $selectedBlogVersions[(int)$item['id']] ?? null; ?>
                    <div class="article-release-note">
                        <?php if ($selectedVersion === null): ?>
                            <span data-group="missing">Not included</span>
                            <p>Not in the selected release.</p>
                        <?php elseif ($selectedVersion === (int)$item['revision']): ?>
                            <span data-group="matching">Same version</span>
                            <p>This saved version (<?= $selectedVersion ?>) is in the selected release.</p>
                        <?php else: ?>
                            <span data-group="changed">Changed</span>
                            <p>Version <?= $selectedVersion ?> is in the selected release. The saved draft is version <?= (int)$item['revision'] ?>.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="article-open">
                    <a class="site-link" href="<?= e($draftPath . $editQuery) ?>"
                        aria-label="Edit draft: <?= e($draftTitle) ?>">Edit draft</a>
                    <a class="site-link" href="<?= e($draftPath . '/preview' . $previewQuery) ?>"
                        aria-label="Preview saved draft: <?= e($draftTitle) ?>">Preview saved draft</a>
                    <?php if ($canReviewAfterChange ?? false): ?>
                        <a class="site-link" href="<?= e($draftPath . '/release') ?>"
                            aria-label="Review Blog release: <?= e($draftTitle) ?>">Review Blog release</a>
                    <?php endif; ?>
                </div>
                <?php if (isset($articlePlans[(int)$item['id']])): ?>
                    <?php $savedPlan = $articlePlans[(int)$item['id']]; ?>
                    <section class="article-time-plan" aria-label="Time plan for <?= e($draftTitle) ?>">
                        <h4 class="h6"><?= $savedPlan['cancelled'] ? 'Cancelled time plan' : 'Saved time plan' ?></h4>
                        <p class="small text-break mb-1"><?= e(str_replace('T', ' ', $savedPlan['localTime'])) ?> in <?= e($savedPlan['timezone']) ?> (<?= e($savedPlan['utc']) ?>) for saved version <?= (int)$savedPlan['articleRevision'] ?>.</p>
                        <?php if ($savedPlan['cancelled']): ?><p class="small mb-1">This plan was cancelled. Review it before making another plan.</p>
                        <?php elseif ($savedPlan['articleRevision'] !== $savedPlan['currentRevision']): ?><p class="small mb-1">A newer draft version is saved. Review the article and time plan together.</p><?php endif; ?>
                        <p class="small mb-1">A saved time plan alone does not confirm scheduling or publication.</p>
                        <a class="site-link" href="<?= e($articlesPath . '/time-preview?article=' . (int)$item['id']) ?>" aria-label="Review saved time plan: <?= e($draftTitle) ?>">Review saved time plan</a>
                    </section>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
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
        <p>Check selected release compares your saved drafts with the versions in that release. It does not change your website.</p>
        <p>Applying filters starts with the newest matching drafts.</p>
    </details>
</div>
