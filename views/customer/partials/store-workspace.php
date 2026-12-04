<?php
$storeWorkspaceBase = '/services/' . (int) $service['id'] . '/store';
$storeWorkspaceRoles = (array) ($authUser['roles'] ?? []);
$storeWorkspaceOwner = in_array('customer', $storeWorkspaceRoles, true) && !in_array('admin', $storeWorkspaceRoles, true);
$storeWorkspaceTabs = [
    'products' => ['Products', $storeNavProductsUrl ?? $productsPath ?? $storeWorkspaceBase . '/products'],
    'estimates' => ['Estimates', $storeNavEstimatesUrl ?? $estimatesPath ?? $storeWorkspaceBase . '/estimates'],
    'quotes' => ['Quotes', $storeNavQuotesUrl ?? $quotesPath ?? $storeWorkspaceBase . '/quotes'],
    'settings' => ['Settings', $storeSettingsPath ?? $settingsPath ?? $storeWorkspaceBase . '/settings'],
];
?>
<header class="site-module-header">
    <div>
        <p class="site-module-context site-module-eyebrow text-muted mb-1">Store <span aria-hidden="true">·</span> <?= e($website['name']) ?></p>
        <?php if ($storeWorkspaceOwner && !empty($storeBackToWebsiteTools)): ?>
            <a class="site-workspace-home" href="/services/<?= (int) $service['id'] ?>#site-content-hub-heading">Back to website tools</a>
        <?php endif; ?>
        <h1<?= !empty($storePageHeadingId) ? ' id="' . e($storePageHeadingId) . '"' : '' ?>><?= e($storePageTitle) ?></h1>
        <?php if (($storePageDescription ?? '') !== ''): ?><p class="site-module-description text-muted mb-0"><?= e($storePageDescription) ?></p><?php endif; ?>
    </div>
    <?php if ($storeWorkspaceOwner && !empty($storePageAction)): ?>
        <a class="btn btn-primary" href="<?= e($storePageAction['href']) ?>"><?= e($storePageAction['label']) ?></a>
    <?php endif; ?>
</header>
<?php
(static function (array $storeNavigationContext): void {
    extract($storeNavigationContext, EXTR_SKIP);
    require __DIR__ . '/site-navigation.php';
})(get_defined_vars());
?>
<nav class="site-module-tabs<?= !empty($storeHideTabsForPrint) ? ' store-quote-preview__screen-only' : '' ?>" aria-label="Store navigation">
    <?php foreach ($storeWorkspaceTabs as $storeTabSection => [$storeTabLabel, $storeTabUrl]): ?>
        <?php if ($storeTabSection !== 'products' && !$storeWorkspaceOwner) { continue; } ?>
        <a href="<?= e($storeTabUrl) ?>"<?= ($storeNavigationSection ?? 'products') === $storeTabSection ? ' aria-current="page"' : '' ?>><?= e($storeTabLabel) ?></a>
    <?php endforeach; ?>
</nav>
