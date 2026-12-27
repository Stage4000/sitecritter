<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-variant-batch' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $basePath, $before, $canEdit, $canRetry] = $scope('authUser', 'basePath', 'before', 'canEdit', 'canRetry');
    [$confirmed, $errors, $estimatesPath, $fingerprint, $hasMessage] = $scope('confirmed', 'errors', 'estimatesPath', 'fingerprint', 'hasMessage');
    [$incomplete, $index, $isolatedSiteNavigationSection, $message, $nextBefore] = $scope('incomplete', 'index', 'isolatedSiteNavigationSection', 'message', 'nextBefore');
    [$notice, $operationKey, $paused, $product, $productPath] = $scope('notice', 'operationKey', 'paused', 'product', 'productPath');
    [$productsPath, $quotesPath, $recentReceipts, $record, $row] = $scope('productsPath', 'quotesPath', 'recentReceipts', 'record', 'row');
    [$rows, $service, $settingsPath, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('rows', 'service', 'settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$sourceRevision, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl] = $scope('sourceRevision', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl');
    [$storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription, $storePageHeadingId] = $scope('storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription', 'storePageHeadingId');
    [$storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection, $storeTabUrl] = $scope('storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection', 'storeTabUrl');
    [$storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs, $variantsPath] = $scope('storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs', 'variantsPath');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><div class="site-workspace store-variant-batch" data-store-draft data-unsaved="<?= $notice!==''?'true':'false' ?>">
    <?php $storePageTitle='Add several variants';$storePageDescription='Name new options for '.$product['name'].'. Review every row before adding them.';$storePageAction=null;require __DIR__.'/partials/store-workspace.php'; ?>
    <link rel="stylesheet" href="/assets/store-variant-batch.css">
    <p>New variants inherit this product’s price. They start <strong>unavailable with zero stock</strong>. Existing options and stock stay as they are.</p>
    <p><a class="site-link" href="<?= e($variantsPath) ?>">Back to variants and stock</a> <a class="site-link" href="<?= e($productPath) ?>" target="_blank" rel="noopener">Compare saved product (new tab)</a></p>
    <?php if($notice!==''): ?><div class="alert alert-warning" role="alert" tabindex="-1" autofocus><p><?= e($notice) ?></p><?php if($incomplete): ?><p>Some rejected values exceeded safe display limits and were not copied here. This retained portion cannot be submitted as a partial batch. Keep your original source.</p><?php endif; ?></div><?php endif; ?>
    <form method="post" action="<?= e($basePath.'/new') ?>" class="card card-body gap-3" data-store-variant-batch-form>
        <?= csrf_input() ?><input type="hidden" name="product_revision" value="<?= e($sourceRevision) ?>"><input type="hidden" name="operation_key" value="<?= e($operationKey) ?>"><input type="hidden" name="fingerprint" value="<?= e($fingerprint) ?>"><input type="hidden" name="confirm" value="<?= $confirmed?'1':'' ?>">
        <?php if(!$paused): ?><p>Use one row per option, such as Blue / Medium. Blank rows are ignored; a filled row needs both a name and an unused SKU. Up to 50 variants can be added together.</p><?php endif; ?>
        <div class="variant-batch-rows">
        <?php foreach($rows as $index=>$row): ?><fieldset class="variant-batch-row"><legend class="h6">Variant <?= $index+1 ?></legend>
            <div><label class="form-label" for="batch-name-<?= $index ?>">Variant name</label><input class="form-control" id="batch-name-<?= $index ?>" name="rows[<?= $index ?>][name]" value="<?= e($row['name']) ?>" maxlength="150"<?= $paused?' readonly':'' ?><?= isset($errors['rows.'.$index.'.name'])?' aria-invalid="true" aria-describedby="batch-name-error-'.$index.'"':'' ?>>
                <?php if(isset($errors['rows.'.$index.'.name'])): ?><p class="text-danger" id="batch-name-error-<?= $index ?>"><?= e($errors['rows.'.$index.'.name']) ?></p><?php endif; ?></div>
            <div><label class="form-label" for="batch-sku-<?= $index ?>">SKU</label><input class="form-control" id="batch-sku-<?= $index ?>" name="rows[<?= $index ?>][sku]" value="<?= e($row['sku']) ?>" maxlength="64"<?= $paused?' readonly':'' ?><?= isset($errors['rows.'.$index.'.sku'])?' aria-invalid="true" aria-describedby="batch-sku-error-'.$index.'"':'' ?>>
                <?php if(isset($errors['rows.'.$index.'.sku'])): ?><p class="text-danger" id="batch-sku-error-<?= $index ?>"><?= e($errors['rows.'.$index.'.sku']) ?></p><?php endif; ?></div>
        </fieldset><?php endforeach; ?>
        </div>
        <?php if(!$incomplete): ?><div class="d-flex flex-wrap gap-2">
            <?php if(!$paused): ?><button class="btn btn-primary" name="action" value="review">Review variants</button><?php if(count($rows)<50): ?><button class="btn btn-outline-secondary" name="action" value="more" formnovalidate>Add 5 more rows</button><?php endif; ?>
            <?php else: ?><button class="btn btn-outline-secondary" name="action" value="lookup" formnovalidate>Check original batch receipt</button><button class="btn btn-outline-secondary" name="action" value="edit" formnovalidate>Edit original rows</button><?php if($canRetry): ?><button class="btn btn-primary" name="action" value="create" formnovalidate>Retry this exact confirmed request</button><?php endif; ?><?php endif; ?>
        </div><?php endif; ?>
    </form>
    <?php if($paused): ?><p class="mt-3">These are your original rows and product version. No newer baseline was substituted. Compare the saved product and receipt before choosing what to do next. A fresh form starts a separate request.</p><a class="site-link" href="<?= e($basePath.'/new') ?>" target="_blank" rel="noopener">Open fresh form (new tab)</a><?php endif; ?>
    <?php if(!empty($recentReceipts)): ?><section class="mt-4" aria-labelledby="batch-receipts"><h2 class="h4" id="batch-receipts">Recent batch receipts</h2><ul><?php foreach($recentReceipts as $record): ?><li><a class="site-link" href="<?= e($basePath.'/receipts/'.$record['id']) ?>"><?= (int)$record['count'] ?> variants · <?= e($record['createdAt']) ?> UTC · Receipt #<?= (int)$record['id'] ?></a></li><?php endforeach; ?></ul></section><?php endif; ?>
    <?php if(!empty($before)||!empty($nextBefore)): ?><nav aria-label="Batch receipt pages"><?php if(!empty($before)): ?><a class="site-link" href="<?= e($basePath.'/new') ?>">Newest receipts</a><?php endif; ?><?php if(!empty($nextBefore)): ?><a class="site-link" href="<?= e($basePath.'/new?before='.$nextBefore) ?>">Older receipts</a><?php endif; ?></nav><?php endif; ?>
    <?php require __DIR__.'/partials/store-draft-guard.php'; ?>
</div>
