<?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$listPath = $forumPath . '/threads' . ($category === null ? '' : '?category=' . (int) $category['id']);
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
                <a class="site-link" href="<?= e($forumPath) ?>/threads">All threads</a>
                <?php if (!$category['archived']): ?><a class="site-link" href="<?= e($forumPath) ?>/categories/<?= (int) $category['id'] ?>/threads/new">Start a thread</a><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($threadCategoryLinks)): ?>
        <details class="border rounded p-3 mb-4">
            <summary class="site-link">Browse threads by category</summary>
            <ul class="list-unstyled d-flex flex-wrap gap-2 mb-0 mt-2">
                <?php foreach ($threadCategoryLinks as $entry): ?>
                    <li><a class="site-link" href="<?= e($forumPath) ?>/threads?category=<?= (int) $entry['id'] ?>"<?= $category !== null && $entry['id'] === $category['id'] ? ' aria-current="page"' : '' ?>><?= e($entry['name']) ?><?= $entry['archived'] ? ' (archived)' : '' ?></a></li>
                <?php endforeach; ?>
                <?php if (!empty($threadCategoryLinksMore)): ?>
                    <li><a class="site-link" href="<?= e($forumPath) ?>">See all categories</a></li>
                <?php endif; ?>
            </ul>
        </details>
    <?php endif; ?>

    <?php if ($threads === []): ?>
        <section class="card card-body bg-body-tertiary" aria-labelledby="forum-thread-empty">
            <h2 class="h5" id="forum-thread-empty"><?= $before === null ? 'No threads yet' : 'No older threads' ?></h2>
            <?php if ($before === null && $category === null): ?>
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
            <?php elseif ($before === null && !$category['archived']): ?>
                <p class="mb-0">Start a thread to add the first private discussion to this category.</p>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <ul class="forum-threads">
            <?php $threadRenderer = new \App\Services\ForumThreadRenderer(); ?>
            <?php foreach ($threads as $entry): ?>
                <?= $threadRenderer->render((int) $service['id'], $entry) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav aria-label="Thread pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($listPath) ?>">Newest threads</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($listPath . ($category === null ? '?' : '&') . 'before=' . (int) $nextBefore) ?>">Older threads</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
