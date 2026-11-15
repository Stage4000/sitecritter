<?php
$siteNavigationBase = '/services/' . (string) $service['id'];
$siteNavigationSection = $workspaceSection ?? 'messages';
$siteNavigationItems = [
    'overview' => ['', 'Overview', false, false],
    'builder' => ['/builder', 'Edit website', true, !empty($workspaceBuilderEditor)],
    'messages' => ['/forms', 'Messages', false, ($message ?? null) !== null],
    'email' => ['/forms/email-settings', 'Email alerts', false, false],
    'articles' => ['/articles', 'Articles', true, empty($workspaceArticleIndex)],
    'forum' => ['/forum', 'Forum', true, !empty($workspaceForumEditor)],
    'products' => ['/store/products', 'Products', true, empty($workspaceProductsIndex)],
    'paid-access' => ['/paid-access', 'Paid access', true, empty($workspaceOfferIndex)],
];
$siteNavigationLinks = '';
$siteNavigationCurrent = '';
foreach ($siteNavigationItems as $section => [$path, $label, $requiresBuilder, $descendant]) {
    if ($requiresBuilder && !$canEdit) {
        continue;
    }
    $current = '';
    if ($siteNavigationSection === $section) {
        $siteNavigationCurrent = $label;
        $current = $descendant ? ' aria-current="location"' : ' aria-current="page"';
    }
    $siteNavigationLinks .= '<a class="site-link" href="' . e($siteNavigationBase . $path) . '"' . $current . '>' . e($label) . '</a>' . PHP_EOL;
}
?>
<style>
.site-workspace { max-width: 960px; margin: 0 auto; padding: 24px 16px; color: #182230; font-size: 1.125rem; line-height: 1.6; overflow-wrap: anywhere; }
.site-workspace a { color: #124a83; text-decoration: underline; }
.site-workspace a:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
.site-navigation, .site-workspace nav { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0 24px; }
.site-navigation-links { display: flex; flex-wrap: wrap; gap: 8px; }
.site-navigation-compact { display: none; }
.site-navigation .site-link, .site-workspace .site-link { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border: 1px solid #63758a; border-radius: 6px; }
.site-navigation .site-link { color: #124a83; background: #fff; text-decoration: none; }
.site-navigation .site-link:hover { text-decoration: underline; }
.site-navigation .site-link:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
.site-navigation .site-link[aria-current] { background: #eaf3fc; border-color: #124a83; font-weight: 650; }
@media (max-width: 767.98px) {
    .site-navigation-wide { display: none; }
    .site-navigation-compact { display: block; width: 100%; min-width: 0; }
    .site-navigation-compact summary { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 12px; list-style: none; min-height: 44px; padding: 8px 14px; border: 1px solid #63758a; border-radius: 6px; background: #fff; color: #124a83; cursor: pointer; }
    .site-navigation-compact summary::-webkit-details-marker { display: none; }
    .site-navigation-compact summary:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
    .site-navigation-current { display: inline-flex; align-items: center; column-gap: 12px; }
    .site-navigation-current::after { content: ''; display: inline-block; width: 7px; height: 7px; border: solid currentColor; border-width: 0 2px 2px 0; transform: rotate(45deg); }
    .site-navigation-compact[open] .site-navigation-current::after { transform: rotate(225deg); }
    .site-navigation-compact .site-navigation-links { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); padding-top: 8px; }
    .site-navigation-compact .site-link { overflow-wrap: anywhere; }
}
.site-workspace .message-card { display: block; padding: 16px; margin: 12px 0; border: 1px solid #63758a; border-radius: 8px; overflow-wrap: anywhere; }
.site-workspace .message-card span { display: block; color: #344054; }
.site-workspace .message-body { white-space: pre-wrap; overflow-wrap: anywhere; padding: 16px; background: #f3f5f7; border-radius: 8px; }
.site-workspace .email-retry-button { font: inherit; min-height: 48px; padding: 10px 16px; background: #124a83; color: #fff; border: 2px solid #124a83; border-radius: 6px; cursor: pointer; }
.site-workspace .email-retry-button:focus-visible { outline: 3px solid #182230; outline-offset: 4px; }
.site-workspace dt { font-weight: 700; margin-top: 12px; }.site-workspace dd { margin-left: 0; overflow-wrap: anywhere; }
</style>
<nav class="site-navigation" aria-label="Website navigation">
    <div class="site-navigation-links site-navigation-wide"><?= $siteNavigationLinks ?></div>
    <details class="site-navigation-compact">
        <summary>
            <span>Website menu</span>
            <span class="site-navigation-current"><strong><?= e($siteNavigationCurrent) ?></strong></span>
        </summary>
        <div class="site-navigation-links"><?= $siteNavigationLinks ?></div>
    </details>
</nav>
