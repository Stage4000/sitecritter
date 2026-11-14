<?php
$servicePath = '/services/' . (int) $service['id'];
$layoutPath = $servicePath . '/builder/blog-layout';
$indexPath = $layoutPath . '/preview';
$featureLayout = $blogLayout['layout'] === 'feature';
?>
<section class="site-workspace">
    <p class="text-secondary mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Article list preview</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
    <p class="article-notice"><strong>Private preview.</strong> This list uses the saved drafts and layout for this website.</p>
    <a class="site-link" href="<?= e($layoutPath) ?>">Back to Blog layout</a>

    <?php if ($articles === []): ?>
        <?php if ($before === null): ?>
            <p class="mt-4">Save an article draft to see it here.</p>
            <a class="site-link" href="<?= e($servicePath . '/articles/new') ?>">Write an article</a>
        <?php else: ?>
            <p class="mt-4">No older drafts.</p>
        <?php endif; ?>
    <?php else: ?>
        <div class="blog-index-drafts<?= $featureLayout ? ' blog-index-drafts-feature' : '' ?>">
            <?php foreach ($articles as $item): ?>
                <article class="border rounded p-3">
                    <h2 class="h4"><a href="<?= e($servicePath . '/articles/' . (int) $item['id'] . '/preview') ?>"><?= e((string) $item['title']) ?></a></h2>
                    <?php if ($blogLayout['showDetails'] && $item['author_name'] !== ''): ?>
                        <p class="mb-1">By <?= e((string) $item['author_name']) ?></p>
                    <?php endif; ?>
                    <?php if ($blogLayout['showDetails'] && $item['category'] !== ''): ?>
                        <p class="mb-1">Topic: <?= e((string) $item['category']) ?></p>
                    <?php endif; ?>
                    <?php if ($item['summary'] !== ''): ?>
                        <p class="mb-0"><?= e((string) $item['summary']) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav aria-label="Preview pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($indexPath) ?>">Newest drafts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($indexPath . '?before=' . (int) $nextBefore) ?>">Older drafts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
