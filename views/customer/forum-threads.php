<?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$threadSearch ??= '';
$threadSearchInvalid ??= false;
$threadUrl = static function (?int $categoryId, string $search, ?int $cursor = null) use ($forumPath): string {
    $query = array_filter(['category' => $categoryId, 'q' => $search, 'before' => $cursor],
        static fn (mixed $value): bool => $value !== null && $value !== '');
    return $forumPath . '/threads' . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
};
$activeCategoryId = $category === null ? null : (int) $category['id'];
?>
<div class="site-workspace forum-workspace"<?= isset($forumAccent) ? ' style="--accent:' . e($forumAccent) . '"' : '' ?>>
    <p class="text-body-secondary mb-1"><?= e($website['name']) ?></p>
    <h1><?= $category === null ? 'All threads' : e($category['name']) ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <p class="mb-0"><?php if ($category !== null && $category['archived']): ?>This category is archived. Existing threads can still be read.<?php else: ?>Threads in this workspace are private.<?php endif; ?></p>
        <div class="d-flex flex-wrap gap-2">
            <a class="site-link" href="<?= e($forumPath) ?>">Categories</a>
            <?php if ($category !== null): ?>
                <a class="site-link" href="<?= e($threadUrl(null, $threadSearch)) ?>">All threads</a>
                <?php if (!$category['archived']): ?><a class="site-link" href="<?= e($forumPath) ?>/categories/<?= (int) $category['id'] ?>/threads/new">Start a thread</a><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="<?= e($forumPath) ?>/threads" class="card card-body bg-body-tertiary mb-4" role="search" aria-label="Forum threads">
        <?php if ($activeCategoryId !== null): ?>
            <input type="hidden" name="category" value="<?= $activeCategoryId ?>">
        <?php endif; ?>
        <label class="form-label fw-semibold" for="forum-thread-search">Search thread titles</label>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input class="form-control w-auto mw-100" type="search" id="forum-thread-search" name="q"
                   value="<?= e($threadSearch) ?>" maxlength="120" style="min-height:44px"<?= $threadSearchInvalid ? ' aria-invalid="true" aria-describedby="forum-search-error"' : '' ?>>
            <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Search</button>
            <?php if ($threadSearch !== '' || $threadSearchInvalid): ?>
                <a class="site-link" href="<?= e($threadUrl($activeCategoryId, '')) ?>">Clear search</a>
            <?php endif; ?>
        </div>
        <?php if ($threadSearchInvalid): ?>
            <p class="mb-0 mt-2" id="forum-search-error" role="alert">That search could not be run. Enter up to 120 characters or clear the search to see all threads in this view.</p>
        <?php endif; ?>
    </form>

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

    <?php if (!$threadSearchInvalid && $threads === []): ?>
        <section class="card card-body bg-body-tertiary" aria-labelledby="forum-thread-empty">
            <h2 class="h5" id="forum-thread-empty"><?= $threadSearch !== '' ? ($before === null ? 'No matching threads' : 'No older matches') : ($before === null ? 'No threads yet' : 'No older threads') ?></h2>
            <?php if ($threadSearch !== ''): ?>
                <p class="mb-0">Try a different part of the thread title or clear the search.</p>
            <?php elseif ($before === null && $category === null && !$threadSearchInvalid): ?>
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
    <?php elseif (!$threadSearchInvalid): ?>
        <ul class="forum-threads">
            <?php $threadRenderer = new \App\Services\ForumThreadRenderer(); ?>
            <?php foreach ($threads as $entry): ?>
                <?= $threadRenderer->render((int) $service['id'], $entry, titleSearch: $threadSearch, cursor: $before, fromAllThreads: $activeCategoryId === null) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if (!$threadSearchInvalid && ($before !== null || $nextBefore !== null)): ?>
        <nav aria-label="Thread pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($threadUrl($activeCategoryId, $threadSearch)) ?>">Newest threads</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($threadUrl($activeCategoryId, $threadSearch, (int) $nextBefore)) ?>">Older threads</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
