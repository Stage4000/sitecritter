<?php if (!empty($notice)): ?><p class="article-notice" role="alert"><?= e($notice) ?></p><?php endif; ?>
<div class="article-library-tools">
    <details class="site-module-help site-filter-disclosure"<?= ($titleSearch !== '' || $topic !== null || !empty($notice)) ? ' open' : '' ?>>
        <summary>
            <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M3 7h5m6 0h7M3 17h10m6 0h2"/><circle cx="11" cy="7" r="3"/><circle cx="16" cy="17" r="3"/>
            </svg>
            Filter articles
        </summary>
        <form class="site-filter-toolbar" method="get" action="<?= e($articlesPath) ?>" role="search" aria-label="Filter article drafts">
            <?php foreach ($releaseQuery as $name => $value): ?>
                <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
            <?php endforeach; ?>
            <div class="site-filter-field">
                <label for="article-title-search">Search saved titles or summaries</label>
                <input class="form-control" id="article-title-search" type="search" name="q" maxlength="80" value="<?= e($titleSearch) ?>" aria-describedby="article-reference-help">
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
                <button class="btn btn-outline-primary" type="submit" formaction="<?= e($articlesPath) ?>#draft-results">Filter drafts</button>
                <?php if ($titleSearch !== '' || $topic !== null): ?><a class="site-link" href="<?= e($libraryPath($releaseQuery)) ?>">Clear filters</a><?php endif; ?>
            </div>
            <div class="article-filter-extras">
                <details>
                    <summary>Search tips</summary>
                    <p id="article-reference-help">For an exact article number, enter # followed by its number, for example #123.</p>
                    <p id="article-topic-filter-help"><?= !empty($savedTopics) ? 'Choose a suggestion or enter an exact saved topic, including capitalization.' : 'Enter an exact saved topic, including capitalization.' ?><?= !empty($savedTopicsLimited) ? ' Suggestions show the first 50 saved topics. You can enter another topic.' : '' ?> Leave Topic blank for all topics.</p>
                </details>
                <?php if ($titleSearch !== '' || $topic !== null): ?>
                    <div class="site-module-actions" role="group" aria-label="Applied article filters">
                        <?php if ($titleSearch !== ''): ?><a class="site-link" href="<?= e($libraryPath(['topic' => $topic] + $releaseQuery)) ?>">Clear search</a><?php endif; ?>
                        <?php if ($topic !== null): ?><a class="site-link" href="<?= e($libraryPath(['q' => $titleSearch] + $releaseQuery)) ?>">Clear topic</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </form>
    </details>
    <?php if (!isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])): ?>
        <details class="site-module-help site-filter-disclosure">
            <summary>
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 15V3m-5 5 5-5 5 5M4 14v5c0 1 1 2 2 2h12c1 0 2-1 2-2v-5"/>
                </svg>
                Import draft
            </summary>
            <p>Open a saved article source as a new draft.</p>
            <?php $serviceId = (int) $service['id']; require __DIR__ . '/article-source-import-form.php'; ?>
        </details>
    <?php endif; ?>
    <?php if ($selectedBlogState === ''): ?>
        <a class="site-link check-article-release" href="<?= e($releaseTogglePath) ?>#article-selected-release">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="m3 7 9-4 9 4-9 4zM3 12l9 4 9-4M3 17l9 4 9-4"/>
            </svg>
            Check selected release
        </a>
    <?php endif; ?>
</div>
<?php if ($selectedBlogState !== ''): ?>
    <section class="article-comparison" aria-labelledby="article-selected-release">
        <header>
            <h2 id="article-selected-release" tabindex="-1">Selected Blog release</h2>
            <a class="site-link" href="<?= e($releaseTogglePath) ?>">Hide release details</a>
        </header>
        <?php if ($selectedBlogState === 'verified'): ?>
            <nav aria-label="Filter by release version">
                <?php foreach (\App\Services\BlogDraftFilter::cases() as $group): ?>
                    <a href="<?= e($group === $activeRelease ? $currentListPath : $libraryPath($criteria + $group->query())) ?>#article-selected-release"
                       data-group="<?= e($group->value) ?>"<?= $group === $activeRelease ? ' aria-current="page"' : '' ?>>
                        <span><?= e($releaseLabel($group)) ?></span>
                        <strong><?= (int)$releaseCounts[$group->value] ?></strong>
                    </a>
                <?php endforeach; ?>
            </nav>
            <p>Counts cover <?= $titleSearch !== '' || $topic !== null ? 'matching drafts on all pages' : 'all pages' ?>. Live availability isn’t checked.</p>
        <?php else: ?>
            <?php if ($selectedBlogState === 'none'): ?>
                <p>No checked Blog release is selected. Your saved drafts are still available below.</p>
            <?php elseif ($selectedBlogState === 'builder-changed'): ?>
                <p><strong>Blog delivery is paused.</strong> The website release has changed since this Blog was selected.</p>
                <?php if ($canReviewAfterChange ?? false): ?>
                    <p>Keep the articles and photos you already approved, or choose a draft below to review newer edits.</p>
                <?php else: ?>
                    <p>The website owner can review the Blog from their own account. Saved drafts are still available.</p>
                <?php endif; ?>
            <?php else: ?>
                <p>The selected release couldn’t be verified. Its article versions are unknown. Your saved drafts are still available below.</p>
            <?php endif; ?>
            <?php if (isset($requestedReleaseFilter) && $requestedReleaseFilter !== \App\Services\BlogDraftFilter::All): ?>
                <p role="status">Showing drafts without a release filter.</p>
            <?php endif; ?>
            <?php if ($selectedBlogState !== 'none' && isset($requestedReleaseFilter)): ?>
                <div class="article-comparison-actions">
                    <?php if ($canReviewAfterChange ?? false): ?>
                        <a class="btn btn-primary" href="<?= e($articlesPath . '/website-change') ?>">Review with approved articles</a>
                    <?php endif; ?>
                    <a class="site-link" href="<?= e($libraryPath($criteria + $requestedReleaseFilter->query() + ['before' => $before])) ?>#article-selected-release">Check again</a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
