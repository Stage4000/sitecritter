<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-stock-count' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $capturedRowsUnavailable, $countBase, $countMode] = $scope('authUser', 'canEdit', 'capturedRowsUnavailable', 'countBase', 'countMode');
    [$countRows, $countSearch, $countStock, $entry, $estimatesPath] = $scope('countRows', 'countSearch', 'countStock', 'entry', 'estimatesPath');
    [$field, $fingerprint, $hasMessage, $hiddenIntent, $id] = $scope('field', 'fingerprint', 'hasMessage', 'hiddenIntent', 'id');
    [$intent, $isolatedSiteNavigationSection, $key, $label, $labels] = $scope('intent', 'isolatedSiteNavigationSection', 'key', 'label', 'labels');
    [$message, $note, $notice, $options, $product] = $scope('message', 'note', 'notice', 'options', 'product');
    [$productsPath, $quotesPath, $r, $receipt, $receiptId] = $scope('productsPath', 'quotesPath', 'r', 'receipt', 'receiptId');
    [$renderRetained, $rowId, $savedCount, $savedCounts, $savedCountsBefore] = $scope('renderRetained', 'rowId', 'savedCount', 'savedCounts', 'savedCountsBefore');
    [$savedCountsNextBefore, $service, $settingsPath, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('savedCountsNextBefore', 'service', 'settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl] = $scope('storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl');
    [$storeNavigationSection, $storePageAction, $storePageDescription, $storePageHeadingId, $storePageTitle] = $scope('storeNavigationSection', 'storePageAction', 'storePageDescription', 'storePageHeadingId', 'storePageTitle');
    [$storeSettingsPath, $storeTabLabel, $storeTabSection, $storeTabUrl, $storeWorkspaceBase] = $scope('storeSettingsPath', 'storeTabLabel', 'storeTabSection', 'storeTabUrl', 'storeWorkspaceBase');
    [$storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs, $typed, $v] = $scope('storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs', 'typed', 'v');
    [$value, $variants, $variantsPath, $website, $workspaceArticleIndex] = $scope('value', 'variants', 'variantsPath', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$entry=$entry??[];$variants=$variants??[];
$capturedRowsUnavailable=$capturedRowsUnavailable??false;
$storePageTitle=match($countMode){'review'=>'Review stock counts','receipt'=>'Recorded stock count','paused'=>'Check your stock count',default=>'Enter stock counts'};
$storePageDescription='Count saved options, review every difference, then explicitly apply the counts together. Prices and availability stay unchanged.';
$storeNavigationSection='products';$workspaceSection='products';
$receipt=$receipt??null;
$note=is_array($intent??null)?$intent['note']:($entry['note']??'');
$key=is_array($intent??null)?$intent['operation_key']:($entry['operation_key']??bin2hex(random_bytes(32)));
$renderRetained=static function(array $value,array $options):void {
    $labels=[];foreach($options as $v) { $labels[(string)$v['id']]=$v['name']; }
    ?><section aria-label="Retained count entries"><h2 class="h5">Your retained counts</h2><ul class="list-unstyled vstack gap-2"><?php
    foreach(($value['rows']??[]) as $id=>$r) {
        if(($r['count']??'')==='') { continue; }
        ?><li class="border rounded p-3"><h3 class="h6"><?= e((string)($labels[(string)$id]??('Option #'.$id))) ?></h3><p class="mb-0">Captured stock: <?= e((string)($r['recorded']??'Not verified')) ?> · Entered count: <strong><?= e((string)($r['count']??'Not retained')) ?></strong></p></li><?php
    }
    ?></ul><h3 class="h6">Private count note</h3><p class="text-break" style="white-space:pre-wrap"><?= e((string)($value['note']??'')) ?></p></section><?php
};
$renderCountOverview=static function(array $countRows,string $label):void {
    $totals=['Counted options'=>count($countRows),'Increases'=>0,'Decreases'=>0,'Unchanged'=>0];
    foreach($countRows as $r) {
        $category=$r['delta']==='0'?'Unchanged':(str_starts_with($r['delta'],'-')?'Decreases':'Increases');
        ++$totals[$category];
    }
    ?><section class="mb-4" aria-labelledby="stock-count-overview-heading">
        <h2 class="h5" id="stock-count-overview-heading"><?= e($label) ?></h2>
        <p>These totals describe option records, not total units.</p>
        <dl class="stock-count-overview mb-0">
            <?php foreach($totals as $category=>$total): ?><div class="card"><div class="card-body">
                <dt><?= e($category) ?></dt><dd class="fs-4 fw-semibold mb-0"><?= $total ?></dd>
            </div></div><?php endforeach; ?>
        </dl>
    </section><?php
};
$hiddenIntent=static function(array $value)use($countSearch,$countStock):void {
    foreach(['website_id','product_revision','operation_key','note'] as $field) { ?><input type="hidden" name="<?= e($field) ?>" value="<?= e((string)($value[$field]??'')) ?>"><?php }
    foreach(($value['rows']??[]) as $id=>$r) {
        $rowId=$r['id']??$id;
        foreach(['revision','recorded','count'] as $field) { ?><input type="hidden" name="rows[<?= e((string)$rowId) ?>][<?= e($field) ?>]" value="<?= e((string)($r[$field]??'')) ?>"><?php }
    }
    ?><input type="hidden" name="q" value="<?= e($countSearch) ?>"><input type="hidden" name="stock" value="<?= e($countStock) ?>"><?php
};
?>
<div class="site-workspace store-stock-count">
    <style>.store-stock-count .site-link{display:inline-flex;align-items:center;min-height:44px;max-width:100%;overflow-wrap:anywhere}.store-stock-count :is(input.form-control,.form-select){min-height:44px}.store-stock-count summary{min-height:44px;cursor:pointer;padding-block:.5rem}.store-stock-count .stock-count-overview{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,9rem),1fr));gap:.75rem}.store-stock-count .stock-count-overview dt{overflow-wrap:anywhere}
    /* Keep complete summary labels at enlarged text sizes without changing
       the overview columns, numeric typography or ordinary card gutters. */
    .store-stock-count .stock-count-overview { container: stock-overview / inline-size; }
    @container stock-overview (max-width: 8rem) {
        .site-product-panel .store-stock-count .stock-count-overview .card-body { padding-inline: 8px; }
    }
    </style>
    <?php require __DIR__.'/partials/store-workspace.php'; ?>
    <p><a class="site-link" href="<?= e($variantsPath) ?>">Back to variants and stock</a></p>
    <?php if($notice!==''): ?><section class="alert alert-warning" role="alert" tabindex="-1" autofocus><h2 class="h5">Keep these counts</h2><p><?= e($notice) ?></p><a class="site-link" href="<?= e($countBase) ?>" target="_blank" rel="noopener noreferrer">Compare fresh saved stock in another tab</a></section><?php endif; ?>
    <?php if($capturedRowsUnavailable): ?><section class="alert alert-warning" role="alert"><h2 class="h5">Keep the complete captured count</h2><p>One or more captured options could not be verified in this product. Review is blocked so an option cannot silently disappear. Keep the retained counts below and compare saved stock before starting a separate count.</p><a class="site-link" href="<?= e($countBase) ?>" target="_blank" rel="noopener noreferrer">Compare fresh saved stock in another tab</a></section><?php endif; ?>
    <?php if(!empty($entry['omitted'])): ?><p role="alert">Some submitted values were too large or malformed to retain safely. They were not shortened or applied. Keep your original copy before opening a new count.</p><?php endif; ?>
    <?php if($receipt!==null): ?>
        <?php if(isset($receiptId)): ?><p><strong>Stock count #<?= e($receiptId) ?></strong></p><?php endif; ?>
        <p role="status">This receipt records a completed count. Current stock may have changed since it was recorded.</p>
        <dl><dt>Product</dt><dd><?= e($receipt['productName']) ?></dd><dt>Recorded at UTC</dt><dd><?= e($receipt['recordedAt']) ?></dd><dt>Private count note</dt><dd class="text-break" style="white-space:pre-wrap"><?= e($receipt['note']) ?></dd></dl>
        <?php $renderCountOverview($receipt['rows'],'Recorded count overview'); ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach($receipt['rows'] as $r): ?><li class="card"><div class="card-body"><h2 class="h5"><?= e($r['name']) ?></h2><p>SKU <?= e($r['sku']) ?></p><p>Recorded before <?= e($r['before']) ?> → Counted <?= e($r['count']) ?> · Difference <?= e($r['delta']) ?></p><p>Saved revision <?= e($r['newRevision']) ?><?= $r['before']===$r['count']?' · Unchanged; no stock edit was needed.':'' ?></p><a class="site-link" href="<?= e($variantsPath.'/'.$r['id'].'/stock-history') ?>">View this option’s saved stock history</a></div></li><?php endforeach; ?>
        </ul><a class="btn btn-outline-primary" href="<?= e($countBase) ?>">Start a separate stock count</a>
    <?php elseif($countMode==='review'): ?>
        <p><strong>Nothing has been changed.</strong> Review these counts for <?= e($product['name']) ?>. Blank options remain untouched. The counts below will be applied together, or none will be applied if saved stock changes.</p>
        <dl><dt>Private count note</dt><dd class="text-break" style="white-space:pre-wrap"><?= e($note) ?></dd></dl>
        <?php $renderCountOverview($countRows,'Reviewed count overview'); ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach($countRows as $r): ?><li class="card"><div class="card-body"><h2 class="h5"><?= e($r['name']) ?></h2><p>SKU <?= e($r['sku']) ?></p><p>Saved <?= e($r['before']) ?> → Counted <?= e($r['count']) ?> · Difference <?= e($r['delta']) ?></p></div></li><?php endforeach; ?>
        </ul>
        <form method="post" action="<?= e($countBase.'/apply') ?>"><?= csrf_input() ?><?php $hiddenIntent($intent); ?><input type="hidden" name="fingerprint" value="<?= e($fingerprint) ?>">
            <label class="d-block mb-3" style="min-height:44px;padding-block:.5rem"><input type="checkbox" name="confirm" value="1" required> I approve applying these reviewed stock counts.</label>
            <button class="btn btn-primary" type="submit">Apply reviewed counts</button>
        </form>
        <form class="mt-3" method="post" action="<?= e($countBase) ?>"><?= csrf_input() ?><?php $hiddenIntent($intent); ?><button class="btn btn-outline-secondary" name="action" value="edit">Edit these counts</button></form>
    <?php elseif($countMode==='paused'): ?>
        <p>The submitted request is preserved below. Do not start a replacement request until you have checked whether this one completed.</p>
        <?php if(preg_match('/\A[a-f0-9]{64}\z/D',(string)$key)): ?><p><a class="btn btn-outline-primary" href="<?= e($countBase.'/receipts/'.$key) ?>" target="_blank" rel="noopener noreferrer">Check this request’s receipt</a></p><?php endif; ?>
        <?php $renderRetained($entry,$variants); ?>
        <?php if(empty($entry['omitted']) && !empty($entry['fingerprint'])): ?><form class="mt-3" method="post" action="<?= e($countBase.'/apply') ?>"><?= csrf_input() ?><?php $hiddenIntent($entry); ?><input type="hidden" name="fingerprint" value="<?= e($entry['fingerprint']) ?>"><label class="d-block mb-3" style="min-height:44px;padding-block:.5rem"><input type="checkbox" name="confirm" value="1" required> I have checked the receipt and want to retry this exact request.</label><button class="btn btn-outline-primary">Retry this exact reviewed request</button></form><?php endif; ?>
    <?php else: ?>
        <p>Enter counted units for up to 50 options. <strong>Zero is a real count; leave a field blank to keep that option unchanged.</strong> This does not reserve stock, change availability or publish your catalog.</p>
        <form method="get" action="<?= e($countBase) ?>" class="mb-4"><label for="count-search">Find options by name or SKU</label><input class="form-control mb-2" id="count-search" name="q" maxlength="80" value="<?= e($countSearch) ?>"><label for="count-stock">Stock status</label><select class="form-select mb-2" id="count-stock" name="stock"><?php foreach([''=>'All options','low'=>'Low stock','out'=>'Out of stock','unavailable'=>'Unavailable'] as $v=>$label): ?><option value="<?= e($v) ?>"<?= $countStock===$v?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><button class="btn btn-outline-primary">Find options</button></form>
        <details id="saved-stock-counts" class="border rounded p-3 mb-4"<?= ($savedCountsBefore??null)!==null?' open':'' ?>>
            <summary>Saved stock count receipts</summary>
            <p>Completed counts and their private notes for this product. Each receipt keeps what was recorded, even if stock changes later.</p>
            <?php if(($savedCounts??[])===[]): ?><p>No saved stock counts on this page.</p><?php else: ?><ul class="list-unstyled vstack gap-3">
                <?php foreach($savedCounts as $savedCount): ?>
                    <li class="card"><div class="card-body"><h2 class="h5">Stock count #<?= (int)$savedCount['id'] ?></h2>
                    <?php if (($savedCount['unverified'] ?? false) === true): ?>
                        <p class="mb-0">This receipt could not be verified. Compare the saved stock before repeating this count, or give this reference to support.</p>
                    <?php else: ?>
                        <p><?= e($savedCount['recordedAt']) ?> UTC · <?= (int)$savedCount['options'] ?> counted options · <?= (int)$savedCount['changes'] ?> changed</p>
                        <p class="text-break" style="white-space:pre-wrap"><?= e($savedCount['note']) ?></p>
                        <a class="site-link" href="<?= e($countBase.'?receipt='.$savedCount['id']) ?>">Open saved stock count #<?= (int)$savedCount['id'] ?></a>
                    <?php endif; ?>
                    </div></li>
                <?php endforeach; ?>
            </ul><?php endif; ?>
            <?php if(($savedCountsBefore??null)!==null): ?><a class="site-link me-3" href="<?= e($countBase.'#saved-stock-counts') ?>">Newest stock counts</a><?php endif; ?>
            <?php if(($savedCountsNextBefore??null)!==null): ?><a class="site-link" href="<?= e($countBase.'?receipt_before='.$savedCountsNextBefore.'#saved-stock-counts') ?>">Older stock counts</a><?php endif; ?>
        </details>
        <?php if($variants!==[]): ?>
        <?php if(!empty($entry['rows'])): ?><p>These retained entries keep their original captured stock and revisions. A newer saved change must be compared in a fresh view; it is never merged into this request.</p><?php endif; ?>
        <form method="post" action="<?= e($countBase) ?>" data-stock-count-entry>
            <?= csrf_input() ?><input type="hidden" name="operation_key" value="<?= e($key) ?>"><input type="hidden" name="website_id" value="<?= e((string)($entry['website_id']??$website['id'])) ?>"><input type="hidden" name="product_revision" value="<?= e((string)($entry['product_revision']??$product['revision'])) ?>"><input type="hidden" name="q" value="<?= e($countSearch) ?>"><input type="hidden" name="stock" value="<?= e($countStock) ?>">
            <div class="vstack gap-3 mb-3"><?php foreach($variants as $v): $typed=$entry['rows'][$v['id']]??[]; ?><section class="card"><div class="card-body"><h2 class="h5"><?= e($v['name']) ?></h2><p class="text-break">SKU <?= e($v['sku']) ?> · Captured stock <?= e((string)($typed['recorded']??$v['stock_quantity'])) ?><?php if(isset($typed['recorded']) && (string)$typed['recorded']!==(string)$v['stock_quantity']): ?> · Currently saved <?= e((string)$v['stock_quantity']) ?><?php endif; ?><?= (int)$v['available']===0?' · Unavailable (counting does not enable it)':'' ?></p><input type="hidden" name="rows[<?= (int)$v['id'] ?>][revision]" value="<?= e((string)($typed['revision']??$v['revision'])) ?>"><input type="hidden" name="rows[<?= (int)$v['id'] ?>][recorded]" value="<?= e((string)($typed['recorded']??$v['stock_quantity'])) ?>"><label for="count-option-<?= (int)$v['id'] ?>">Counted units for <?= e($v['name']) ?></label><input class="form-control" id="count-option-<?= (int)$v['id'] ?>" name="rows[<?= (int)$v['id'] ?>][count]" type="text" inputmode="numeric" pattern="(?:0|[1-9][0-9]*)" maxlength="10" value="<?= e((string)($typed['count']??'')) ?>" aria-describedby="count-units-help"></div></section><?php endforeach; ?></div>
            <p id="count-units-help">Whole units from 0 to 2,147,483,647. Blank options are not changed.</p>
            <label for="count-note">Private count note (optional, up to 500 characters)</label><textarea class="form-control mb-3" id="count-note" name="note" rows="3"><?= e($note) ?></textarea><button class="btn btn-primary" type="submit"<?= !empty($entry['omitted']) || $capturedRowsUnavailable?' disabled':'' ?>>Review counts</button>
        </form>
        <?php elseif ($notice === '' && !$capturedRowsUnavailable && $entry === []): ?>
            <?php if (trim($countSearch) !== '' || $countStock !== ''): ?>
                <p>No saved options match these filters.</p>
                <a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="<?= e($countBase) ?>">Clear stock count filters</a>
            <?php else: ?>
                <p>This product has no saved options to count. Add an option in Variants and stock, then return here to enter a count.</p>
            <?php endif; ?>
        <?php elseif($notice==='' && !$capturedRowsUnavailable): ?><p>No options match. Change the filters or add options from Variants and stock.</p><?php endif; ?>
        <?php if(($notice!=='' || $capturedRowsUnavailable) && !empty($entry)): ?><?php $renderRetained($entry,$variants); ?><?php endif; ?>
    <?php endif; ?>
</div>
<script>
(()=>{const f=document.querySelector('[data-stock-count-entry]');if(!f)return;let dirty=false,leaving=false;f.addEventListener('input',()=>{dirty=true});f.addEventListener('submit',e=>{queueMicrotask(()=>{if(!e.defaultPrevented)leaving=true})});addEventListener('pageshow',()=>{leaving=false});addEventListener('beforeunload',e=>{if(dirty&&!leaving){e.preventDefault();e.returnValue=''}})})();
</script>
