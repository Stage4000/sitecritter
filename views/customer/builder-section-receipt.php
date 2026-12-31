<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-section-receipt' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $basePath, $canEdit, $errors, $hasMessage] = $scope('authUser', 'basePath', 'canEdit', 'errors', 'hasMessage');
    [$isolatedSiteNavigationSection, $message, $notice, $receipt, $sectionBack] = $scope('isolatedSiteNavigationSection', 'message', 'notice', 'receipt', 'sectionBack');
    [$sectionBase, $sectionCurrent, $sectionDescription, $sectionError, $sectionPrimary] = $scope('sectionBase', 'sectionCurrent', 'sectionDescription', 'sectionError', 'sectionPrimary');
    [$sectionTitle, $service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('sectionTitle', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $website] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'website');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php $sectionTitle='Section request recorded';$sectionDescription='This is the saved result of your original request. It does not change a page or publish anything.'; ?>
<section class="site-workspace section-library">
<?php require __DIR__.'/partials/builder-sections-header.php'; ?>
<section class="section-card"><h2><?= e(match($receipt['action']){'capture'=>'Section saved to My sections','rename'=>'Section name saved','delete'=>'Library entry deleted',default=>'Request recorded'}) ?></h2><p><strong><?= e($receipt['name']) ?></strong></p><p>Recorded <?= e($receipt['recordedAt']) ?> UTC</p><?php if(!empty($receipt['unchanged'])): ?><p>The requested name was already saved. No section change was needed.</p><?php endif; ?><p>This receipt keeps the original result. The library may have changed since it was recorded. Page copies remain independent.</p></section>
<div class="section-actions">
    <?php if ($receipt['action'] === 'capture'): ?>
        <a class="btn btn-primary" href="<?= e($basePath . '/' . (int) $receipt['sectionId'] . '?place=' . $receipt['revision'] . '#choose-page') ?>">Choose a page</a>
    <?php endif; ?>
    <?php if ($receipt['action'] !== 'delete'): ?>
        <a class="section-link" href="<?= e($basePath . '/' . (int) $receipt['sectionId']) ?>">Open saved section</a>
    <?php endif; ?>
    <a class="section-link" href="<?= e($basePath) ?>">Return to My sections</a>
</div>
</section>
