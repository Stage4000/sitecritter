<?php
$articlesPath = '/services/' . (int) $service['id'] . '/articles';
$topic = $topic ?? null;
$previewQuery = '?' . http_build_query(array_filter([
    'from_drafts' => '1', 'topic' => $topic, 'before' => $before,
], static fn ($value): bool => $value !== null), '', '&', PHP_QUERY_RFC3986);
$filteredPath = $topic === null ? $articlesPath : $articlesPath . '?topic=' . rawurlencode($topic);
?>
<div class="site-workspace">
    <p><?= e($website['name']) ?></p>
    <h1>Articles</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Write and save articles here without changing your website’s design.</p>
    <p>Articles in this workspace are private drafts. Publishing is not available in this version.</p>
    <a class="site-link" href="<?= e($articlesPath . '/new') ?>">Write an article</a>

    <?php if ($articles !== [] || $topic !== null || $before !== null): ?>
        <form class="my-4" method="get" action="<?= e($articlesPath) ?>" role="search" aria-label="Filter article drafts">
            <label class="form-label fw-semibold" for="article-topic-filter">Topic</label>
            <div class="d-flex flex-wrap gap-2">
                <input class="form-control" style="max-width:22rem; min-height:44px" type="text" id="article-topic-filter"
                    name="topic" maxlength="80" value="<?= e($topic ?? '') ?>" aria-describedby="article-topic-filter-help">
                <button class="btn btn-outline-primary" type="submit" style="min-height:44px">Filter drafts</button>
                <?php if ($topic !== null): ?><a class="site-link" href="<?= e($articlesPath) ?>">Clear topic</a><?php endif; ?>
            </div>
            <p class="form-text mb-0" id="article-topic-filter-help">Use the exact saved topic, including capitalization.</p>
        </form>
    <?php endif; ?>

    <?php if (!empty($savedTopics)): ?>
        <form class="my-4" method="get" action="<?= e($articlesPath) ?>" aria-label="Choose a saved article topic">
            <?php if(isset($titleSearch) && is_string($titleSearch) && $titleSearch !== ''): ?><input type="hidden" name="q" value="<?= e($titleSearch) ?>"><?php endif; ?>
            <label class="form-label fw-semibold" for="article-saved-topic">Saved topic</label>
            <div class="d-flex flex-wrap gap-2">
                <select class="form-select" style="max-width:22rem; min-height:44px" id="article-saved-topic" name="topic" aria-describedby="article-saved-topic-help">
                    <option value="">All topics</option>
                    <?php foreach ($savedTopics as $savedTopic): ?><option value="<?= e($savedTopic) ?>"<?= $topic === $savedTopic ? ' selected' : '' ?>><?= e($savedTopic) ?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-outline-primary" type="submit" style="min-height:44px">Show saved topic</button>
            </div>
            <p class="form-text mb-0" id="article-saved-topic-help"><?= !empty($savedTopicsLimited) ? 'Showing the first 50 saved topics. Enter another exact topic above if it is not listed.' : 'Choose a topic already used by this website’s saved drafts, including drafts on older pages.' ?> Choosing a topic does not save or publish anything.</p>
        </form>
    <?php endif; ?>

    <?php if ($articles === []): ?>
        <?php if ($before !== null): ?>
            <h2>No older articles</h2>
        <?php elseif ($topic !== null): ?>
            <h2 class="text-break">No saved drafts use <?= e($topic) ?></h2>
        <?php else: ?>
            <h2>Your first article starts here</h2>
            <p>Choose Write an article, add a title and your story, then save your draft. You can preview it before anything goes live.</p>
        <?php endif; ?>
    <?php else: ?>
        <h2 class="text-break"><?= $topic === null ? 'Saved drafts' : 'Saved drafts for ' . e($topic) ?></h2>
        <?php foreach ($articles as $item): ?>
            <?php
                $savedTopic = $item['category'] ?? '';
                $draftPath = $articlesPath . '/' . (int) $item['id'];
                $draftTitle = (string) $item['title'];
            ?>
            <article class="message-card">
                <h3 class="h5 text-break" id="article-draft-<?= (int) $item['id'] ?>" tabindex="-1" style="scroll-margin-top:5rem"><?= e($draftTitle) ?></h3>
                <span>Draft · Not published</span>
                <span>Saved <?= e((string) $item['updated_at']) ?> (server time)</span>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a class="site-link" href="<?= e($draftPath) ?>"
                        aria-label="Edit draft: <?= e($draftTitle) ?>">Edit draft</a>
                    <a class="site-link" href="<?= e($draftPath . '/preview' . $previewQuery) ?>"
                        aria-label="Preview saved draft: <?= e($draftTitle) ?>">Preview saved draft</a>
                </div>
                <?php if ($topic === null && $savedTopic !== ''): ?>
                    <a class="site-link mt-2 text-break" href="<?= e($articlesPath . '?topic=' . rawurlencode($savedTopic)) ?>"
                        aria-label="Filter by topic <?= e($savedTopic) ?>"><?= e($savedTopic) ?></a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav class="d-flex flex-wrap gap-2" aria-label="Article pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($filteredPath) ?>">Newest articles</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($filteredPath . ($topic === null ? '?' : '&') . 'before=' . (int) $nextBefore) ?>">Older articles</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
