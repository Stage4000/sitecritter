<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/media-description-receipt' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $basePath, $canEdit, $comparison, $descriptionRow] = $scope('authUser', 'basePath', 'canEdit', 'comparison', 'descriptionRow');
    [$descriptionTitle, $hasMessage, $i, $isolatedSiteNavigationSection, $message] = $scope('descriptionTitle', 'hasMessage', 'i', 'isolatedSiteNavigationSection', 'message');
    [$notice, $receipt, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('notice', 'receipt', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $descriptionTitle='Image description request recorded'; ?>
<section class="site-workspace media-descriptions">
<?php require __DIR__.'/partials/media-descriptions-header.php'; ?>
<p role="status">This historical receipt records the original result. Current defaults may have changed since then; comparison below is separate from that saved result.</p><p>Recorded <?= e($receipt['recordedAt']) ?> UTC.</p>
<ul class="description-grid"><?php foreach($receipt['rows'] as $i=>$descriptionRow): ?><li class="description-card"><h2><?= e($descriptionRow['name']) ?></h2><p>Before: <?= e((string)($descriptionRow['before']??'')) ?><?= ($descriptionRow['before']??'')===''?'Blank (decorative default)':'' ?></p><p>Recorded after: <?= e((string)($descriptionRow['after']??'')) ?><?= ($descriptionRow['after']??'')===''?'Blank (decorative default)':'' ?></p><p><?= $descriptionRow['changed']?'Default description updated.':'Unchanged; no metadata update was needed.' ?></p><p>Current comparison: <?= $comparison[$i]['matches']?'still matches this receipt.':($comparison[$i]['available']?'different from this receipt.':'image record unavailable.') ?></p><?php if($comparison[$i]['available']&&!$comparison[$i]['matches']): ?><p>Currently saved default: <?= e((string)($comparison[$i]['current']??'')) ?></p><?php endif; ?></li><?php endforeach; ?></ul>
<p>Files, addresses, pages, revisions and public selections were not changed by this operation.</p><a class="description-link" href="<?= e($basePath) ?>">Choose images for another review</a>
</section>
