<?php
$content = (array) ($article['content'] ?? []);
$theme = (new \App\Services\BuilderSiteSettings())->hydrate($website['theme_json'] ?? null);
$accent = (string) ($theme['accent'] ?? '#124a83');
if (!preg_match('/^#[0-9a-fA-F]{6}$/D', $accent)) {
    $accent = '#124a83';
}
$photo = $selectedAsset ?? null;
$photoPath = is_array($photo) ? (string) ($photo['public_path'] ?? '') : '';
if (!preg_match('~^/[A-Za-z0-9/_.,-]+$~D', $photoPath) || str_starts_with($photoPath, '//') || str_contains($photoPath, '..')) {
    $photoPath = '';
}
$featurePhoto = ($blogLayout['layout'] ?? 'reading') === 'feature' && $photoPath !== '';
$showDetails = $blogLayout['showDetails'] ?? true;
$servicePath = '/services/' . (int) $service['id'];
?>
<div class="site-workspace">
    <p><?= e((string) $website['name']) ?></p>
    <h1>Preview saved draft</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
    <p class="article-notice"><strong>Private preview.</strong> This shows your saved draft and Blog layout. Save your changes before refreshing the preview.</p>
    <div class="article-actions">
        <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $article['id']) ?>">Back to draft</a>
        <a class="site-link" href="<?= e($servicePath . '/builder/blog-layout') ?>">Change Blog layout</a>
    </div>

    <article class="article-draft-preview" style="border-top:4px solid <?= e($accent) ?>">
        <div class="article-preview-intro<?= $featurePhoto ? ' article-preview-intro-feature' : '' ?>">
            <div>
                <h2><?= e((string) ($content['title'] ?? '')) ?></h2>
                <?php if ($showDetails && ($content['author_name'] ?? '') !== ''): ?>
                    <p>By <?= e((string) $content['author_name']) ?></p>
                <?php endif; ?>
                <?php if ($showDetails && ($content['category'] ?? '') !== ''): ?>
                    <p>Topic: <?= e((string) $content['category']) ?></p>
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
