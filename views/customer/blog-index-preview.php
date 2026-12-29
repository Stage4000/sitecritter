<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/blog-index-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$archivePath, $articles, $authUser, $before, $blogAccent] = $scope('archivePath', 'articles', 'authUser', 'before', 'blogAccent');
    [$blogLayout, $canEdit, $chronicleLayout, $featureLayout, $indexPath] = $scope('blogLayout', 'canEdit', 'chronicleLayout', 'featureLayout', 'indexPath');
    [$item, $layoutPath, $magazineLayout, $message, $nextBefore] = $scope('item', 'layoutPath', 'magazineLayout', 'message', 'nextBefore');
    [$service, $servicePath, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('service', 'servicePath', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $topic] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'topic');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$servicePath = '/services/' . (int) $service['id'];
$layoutPath = $servicePath . '/builder/blog-layout';
$indexPath = $layoutPath . '/preview';
$archivePath = $topic === null ? $indexPath : $indexPath . '?topic=' . rawurlencode($topic);
$featureLayout = $blogLayout['layout'] === 'feature';
$magazineLayout = $blogLayout['layout'] === 'magazine';
$chronicleLayout = $blogLayout['layout'] === 'chronicle';
$lookbookLayout = $blogLayout['layout'] === 'lookbook';
?>
<section class="site-workspace">
    <p class="text-secondary mb-1"><?= e((string) $website['name']) ?></p>
    <h1><?= $topic === null ? 'Article list preview' : e($topic) . ' archive preview' ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
    <?php if ($magazineLayout): ?><style><?= \App\Services\BlogMagazineLayout::styles() ?></style><?php endif; ?>
    <?php if ($lookbookLayout): ?><style><?= \App\Services\BlogLookbookLayout::styles() ?></style><?php endif; ?>
    <?php if ($chronicleLayout): ?><style><?php readfile(dirname(__DIR__, 2) . '/public/assets/blog-chronicle.css'); ?></style><?php endif; ?>
    <p class="article-notice"><strong>Private preview.</strong> <?= $topic === null
        ? 'This list uses the saved drafts and layout for this website.'
        : 'This archive uses saved drafts with this topic and the saved layout for this website.' ?></p>
    <div class="article-actions">
        <a class="site-link" href="<?= e($layoutPath) ?>">Back to Blog layout</a>
        <?php if ($topic !== null): ?><a class="site-link" href="<?= e($indexPath) ?>">All drafts</a><?php endif; ?>
    </div>

    <?php if ($articles === []): ?>
        <?php if ($before !== null): ?>
            <p class="mt-4">No older drafts.</p>
        <?php elseif ($topic === null): ?>
            <p class="mt-4">Save an article draft to see it here.</p>
            <a class="site-link" href="<?= e($servicePath . '/articles/new') ?>">Write an article</a>
        <?php else: ?>
            <p class="mt-4">No saved drafts use this topic. To add one, set its topic in the article editor and save the draft. This does not publish the article.</p>
            <a class="site-link" href="<?= e($servicePath . '/articles') ?>">Manage articles</a>
        <?php endif; ?>
    <?php else: ?>
        <div class="blog-index-drafts<?= $featureLayout ? ' blog-index-drafts-feature' : '' ?><?= $magazineLayout ? ' blog-index-magazine' : '' ?><?= $chronicleLayout ? ' blog-index-chronicle' : '' ?><?= $lookbookLayout ? ' blog-index-lookbook' : '' ?>" style="--blog-accent:<?= e($blogAccent) ?>">
            <?php foreach ($articles as $item): ?>
                <?php $cardClass = match (true) {
                    $chronicleLayout => 'blog-chronicle-card',
                    $lookbookLayout => 'blog-lookbook-card',
                    $magazineLayout => 'rounded',
                    default => 'rounded p-3',
                }; ?>
                <article class="<?= $cardClass ?><?= ($chronicleLayout || $lookbookLayout) && isset($item['photo']) ? ' has-photo' : '' ?>">
                    <?php if ($magazineLayout || $lookbookLayout): ?>
                        <?php if (($item['photo'] ?? null) !== null): ?><img class="blog-card-photo" src="<?= e($item['photo']['path']) ?>" alt="<?= e($item['photo']['alt']) ?>" width="640" height="480" loading="lazy" decoding="async"><?php endif; ?>
                        <div class="blog-card-copy">
                    <?php endif; ?>
                    <?php if ($chronicleLayout): ?><div class="blog-card-copy"><?php endif; ?>
                    <h2 class="h4"><a href="<?= e($servicePath . '/articles/' . (int) $item['id'] . '/preview') ?>"><?= e((string) $item['title']) ?></a></h2>
                    <?php if ($blogLayout['showDetails'] && $item['author_name'] !== ''): ?>
                        <p class="mb-1">By <?= e((string) $item['author_name']) ?></p>
                    <?php endif; ?>
                    <?php if ($topic === null && $blogLayout['showDetails'] && $item['category'] !== ''): ?>
                        <p class="mb-1">Topic: <a class="blog-topic-link" href="<?= e($indexPath . '?topic=' . rawurlencode($item['category'])) ?>"><?= e($item['category']) ?></a></p>
                    <?php endif; ?>
                    <?php if ($item['summary'] !== ''): ?>
                        <p class="mb-0"><?= e((string) $item['summary']) ?></p>
                    <?php endif; ?>
                    <?php if ($magazineLayout || $chronicleLayout || $lookbookLayout): ?></div><?php endif; ?>
                    <?php if ($chronicleLayout && ($item['photo'] ?? null) !== null): ?><img class="blog-card-photo" src="<?= e($item['photo']['path']) ?>" alt="<?= e($item['photo']['alt']) ?>" width="640" height="480" loading="lazy" decoding="async"><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav aria-label="Preview pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($archivePath) ?>">Newest drafts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($archivePath . ($topic === null ? '?' : '&') . 'before=' . (int) $nextBefore) ?>">Older drafts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
