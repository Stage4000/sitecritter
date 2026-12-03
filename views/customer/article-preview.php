<?php
$content = (array) ($article['content'] ?? []);
$photo = $selectedAsset ?? null;
$photoPath = is_array($photo) ? (string) ($photo['public_path'] ?? '') : '';
if (!preg_match('~^/[A-Za-z0-9/_.,-]+$~D', $photoPath) || str_starts_with($photoPath, '//') || str_contains($photoPath, '..')) {
    $photoPath = '';
}
$featurePhoto = ($blogLayout['layout'] ?? 'reading') === 'feature' && $photoPath !== '';
$showDetails = $blogLayout['showDetails'] ?? true;
$servicePath = '/services/' . (int) $service['id'];
?>
<div class="site-workspace article-preview-workspace">
    <p><?= e((string) $website['name']) ?></p>
    <h1>Preview saved draft</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
    <p class="article-notice"><strong>Private preview.</strong> This shows your saved draft and Blog layout. Save your changes before refreshing the preview.</p>
    <div class="article-actions">
        <a class="site-link" href="<?= e($servicePath . '/articles/planner') ?>">Open editorial planner</a>
        <a class="site-link" href="<?= e($articleListReturnPath ?? $servicePath . '/articles') ?>">Back to saved drafts</a>
        <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $article['id']) ?>">Back to draft</a>
        <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $article['id'] . '/download') ?>">Download latest saved text</a>
        <a class="site-link" href="<?= e($servicePath . '/articles/new?from_article=' . (int)$article['id'] . '&from_version=' . (int)$article['revision']) ?>" target="_blank" rel="noopener">Start another article from this saved draft (new tab)</a>
        <a class="site-link" href="<?= e($servicePath . '/articles/time-preview?article=' . (int) $article['id']) ?>">Plan a publication time</a>
        <?php if ($releaseReviewAvailable ?? false): ?>
            <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $article['id'] . '/release') ?>">Review Blog release</a>
        <?php endif; ?>
        <a class="site-link" href="<?= e($servicePath . '/builder/blog-layout/preview') ?>">Preview article list</a>
        <a class="site-link" href="<?= e($servicePath . '/builder/blog-layout') ?>">Change Blog layout</a>
    </div>

    <?php if (isset($releaseCheck)): ?>
        <?php
        $pagePaths = $releaseCheck['pagePaths'];
        $collision = $pagePaths['collision'] ?? null;
        $uncheckablePageId = $pagePaths['uncheckablePageId'] ?? null;
        $needsAttention = $releaseCheck['missingBody'] || $releaseCheck['reservedSlug']
            || $pagePaths === null || $collision !== null || $uncheckablePageId !== null;
        $draftPath = $servicePath . '/articles/' . (int) $article['id'];
        $builderPath = $servicePath . '/builder';
        ?>
        <details class="mb-4"<?= $needsAttention ? ' open' : '' ?>>
            <summary>Checks for this saved draft</summary>
            <p class="mt-2">Saved revision <?= e((string) $article['revision']) ?>. Checks cover article text, reserved web addresses, and existing Builder page addresses under <code>/blog</code>. Hosting files and live publication need a separate check.</p>
            <?php if ($needsAttention): ?>
                <ul class="d-grid gap-2">
                    <?php if ($releaseCheck['missingBody']): ?>
                        <li>Add article text. <a href="<?= e($draftPath . '#article-body') ?>">Edit the article body</a></li>
                    <?php endif; ?>
                    <?php if ($releaseCheck['reservedSlug']): ?>
                        <li>The web address <code><?= e((string) $content['slug']) ?></code> is reserved. <a href="<?= e($draftPath . '#article-web-address') ?>">Choose another article web address</a></li>
                    <?php endif; ?>
                    <?php if ($collision !== null): ?>
                        <li>A website page already uses <code class="text-break"><?= e($collision['path']) ?></code>. <a href="<?= e($builderPath . '/pages/' . $collision['id']) ?>">Review the conflicting page</a></li>
                    <?php endif; ?>
                    <?php if ($uncheckablePageId !== null): ?>
                        <li>A stored page address could not be checked. <a href="<?= e($builderPath . '/pages/' . $uncheckablePageId) ?>">Review that page address</a></li>
                    <?php endif; ?>
                    <?php if ($pagePaths === null): ?>
                        <li>Builder page addresses could not be checked. <a href="<?= e($builderPath) ?>">Review pages in Edit website</a></li>
                    <?php endif; ?>
                </ul>
            <?php else: ?>
                <p>No issues found in these checks.</p>
            <?php endif; ?>
        </details>
    <?php endif; ?>

    <article class="article-draft-preview" style="border-top:4px solid <?= e($blogAccent ?? '#124a83') ?>">
        <div class="article-preview-intro<?= $featurePhoto ? ' article-preview-intro-feature' : '' ?>">
            <div>
                <h2><?= e((string) ($content['title'] ?? '')) ?></h2>
                <?php if ($showDetails && ($content['author_name'] ?? '') !== ''): ?>
                    <p>By <?= e((string) $content['author_name']) ?></p>
                <?php endif; ?>
                <?php if ($showDetails && ($content['category'] ?? '') !== ''): ?>
                    <p>Topic: <a class="blog-topic-link" href="<?= e($servicePath . '/builder/blog-layout/preview?topic=' . rawurlencode($content['category'])) ?>"><?= e($content['category']) ?></a></p>
                <?php endif; ?>
            </div>
            <?php if ($photoPath !== ''): ?>
                <img class="article-photo" src="<?= e($photoPath) ?>" alt="<?= e((string) ($content['alt_text'] ?? $photo['alt_text'] ?? '')) ?>">
            <?php endif; ?>
        </div>
        <?php if (($content['summary'] ?? '') !== ''): ?><p><?= e((string) $content['summary']) ?></p><?php endif; ?>
        <div class="article-preview-body"><?= e((string) ($content['body'] ?? '')) ?></div>
    </article>
    <details class="mt-4">
        <summary>Search appearance preview</summary>
        <p>Search engines may display these details differently.</p>
        <strong><?= e((string) (($content['seo_title'] ?? '') ?: ($content['title'] ?? ''))) ?></strong>
        <p><?= e((string) (($content['seo_description'] ?? '') ?: ($content['summary'] ?? ''))) ?></p>
    </details>
</div>
