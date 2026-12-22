<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $copies, $copy, $copyBefore] = $scope('authUser', 'canEdit', 'copies', 'copy', 'copyBefore');
    [$currentCopyId, $entry, $estimate, $estimateCopyView, $estimateHeading] = $scope('currentCopyId', 'entry', 'estimate', 'estimateCopyView', 'estimateHeading');
    [$estimatePath, $estimatesPath, $formKey, $hasMessage, $isolatedSiteNavigationSection] = $scope('estimatePath', 'estimatesPath', 'formKey', 'hasMessage', 'isolatedSiteNavigationSection');
    [$line, $lines, $listSuffix, $message, $nextCopyBefore] = $scope('line', 'lines', 'listSuffix', 'message', 'nextCopyBefore');
    [$fixedCopyReviewLines, $lineKey] = $scope('fixedCopyReviewLines', 'lineKey');
    [$notice, $paused, $productsPath, $quotesPath, $service] = $scope('notice', 'paused', 'productsPath', 'quotesPath', 'service');
    [$settingsPath, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $storeBackToWebsiteTools, $storeHideTabsForPrint] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'storeBackToWebsiteTools', 'storeHideTabsForPrint');
    [$storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction] = $scope('storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction');
    [$storePageDescription, $storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel] = $scope('storePageDescription', 'storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel');
    [$storeTabSection, $storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles] = $scope('storeTabSection', 'storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles');
    [$storeWorkspaceTabs, $totalMinor, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('storeWorkspaceTabs', 'totalMinor', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$estimateHeading = 'Working estimate ' . $estimate['id'];
$fixedCopyReviewLines = array_filter($lines, static fn (array $line): bool => in_array($line['source_status'], ['changed', 'unavailable'], true));
require __DIR__ . '/partials/store-estimate-start.php';
?>
    <nav aria-label="Estimate actions">
        <a class="site-link" href="<?= e($estimatesPath . ($listSuffix ?? '')) ?>"><?= ($listSuffix ?? '') !== '' ? 'Back to estimate results' : 'All multi-item estimates' ?></a>
        <a class="site-link" href="<?= e($estimatePath) ?>/items/new">Add an item</a>
    </nav>
    <p><strong>Saved working version <?= e((string) $estimate['revision']) ?>.</strong> Edits below need a Save action.</p>
    <?php if ($currentCopyId !== null): ?><p>A fixed copy matches this saved version. <a href="<?= e($estimatePath . '/copies/' . (int) $currentCopyId . ($listSuffix ?? '')) ?>">View that fixed copy</a>.</p><?php else: ?><p>This working version has not been saved as a fixed copy.</p><?php endif; ?>
    <form method="post" action="<?= e($estimatePath) ?>" class="estimate-editor" data-estimate-preview
          data-maximum-quantity="<?= \App\Services\StoreProducts::MAX_STOCK_QUANTITY ?>" data-maximum-total="<?= PHP_INT_MAX ?>"<?= $notice !== '' ? ' aria-describedby="estimate-notice"' : '' ?>>
        <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
        <section class="card card-body mb-3" aria-labelledby="estimate-details-heading">
            <h2 class="h4" id="estimate-details-heading">Estimate details</h2>
            <label class="form-label fw-semibold" for="estimate-title">Estimate name</label>
            <input class="form-control estimate-input mb-3" id="estimate-title" name="title" maxlength="150" required value="<?= e($entry['title'] ?? $estimate['title']) ?>">
            <label class="form-label fw-semibold" for="estimate-notes">Private notes (optional)</label>
            <textarea class="form-control" id="estimate-notes" name="notes" maxlength="2000" rows="3"><?= e($entry['notes'] ?? $estimate['notes']) ?></textarea>
        </section>
        <h2 class="h4">Estimate items</h2>
        <p id="estimate-quantity-help">Enter whole units. Save working estimate updates all entered quantities together. Save fixed copy includes those entries in the copy.</p>
        <?php if ($lines === []): ?><div class="card card-body mb-3"><p class="mb-0">No items yet. Save any name or notes edits, then choose Add an item.</p></div><?php endif; ?>
        <ol class="list-unstyled estimate-list">
            <?php foreach ($lines as $lineKey => $line): ?><li class="card card-body estimate-line" data-estimate-line="<?= e((string) $line['id']) ?>">
                <h3 class="h5"<?= isset($fixedCopyReviewLines[$lineKey]) ? ' id="estimate-item-' . (int) $line['id'] . '" tabindex="-1"' : '' ?>><?= e($line['product_name']) ?><?php if ($line['variant_name'] !== null): ?> · <?= e($line['variant_name']) ?><?php endif; ?></h3>
                <p>Recorded SKU: <?= e($line['sku'] !== '' ? $line['sku'] : 'Not recorded') ?> · Saved unit price <?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['unit_price_minor'])) ?> USD</p>
                <?php if ($line['source_status'] === 'changed'): ?><p class="estimate-warning"><strong>Catalog terms changed.</strong> Review the current terms before changing this quantity or saving a fixed copy.</p>
                <?php elseif ($line['source_status'] === 'unavailable'): ?><p class="estimate-warning"><strong>The current item needs attention.</strong> Review it, or remove this line if it is no longer available.</p>
                <?php else: ?><p class="small">The current draft matches these recorded item terms. Stock is not reserved.</p><?php endif; ?>
                <div class="estimate-quantity-row">
                    <div><label class="form-label fw-semibold" for="estimate-quantity-<?= e((string) $line['id']) ?>">Quantity for <?= e($line['product_name']) ?><?= $line['variant_name'] === null ? '' : ' · ' . e($line['variant_name']) ?></label>
                        <input class="form-control estimate-input estimate-quantity" id="estimate-quantity-<?= e((string) $line['id']) ?>" name="quantities[<?= e((string) $line['id']) ?>]" inputmode="numeric" maxlength="10" required aria-describedby="estimate-quantity-help"
                            data-estimate-unit-minor="<?= e((string) $line['unit_price_minor']) ?>"
                            data-saved-quantity="<?= e((string) $line['quantity']) ?>"
                            data-estimate-source="<?= e($line['source_status']) ?>"
                            value="<?= e($entry['quantities'][(int) $line['id']] ?? (string) $line['quantity']) ?>"></div>
                    <p class="mb-0">Saved line subtotal <strong><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['subtotal_minor'])) ?> USD</strong></p>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a class="site-link" target="_blank" rel="noopener" href="<?= e($estimatePath . '/items/' . (int) $line['id'] . '/review') ?>">Review current terms (new tab)<span class="visually-hidden"> for <?= e($line['product_name']) ?></span></a>
                    <a class="site-link" href="<?= e($estimatePath . '/items/' . (int) $line['id'] . '/remove') ?>">Remove item<span class="visually-hidden">: <?= e($line['product_name']) ?></span></a>
                </div>
            </li><?php endforeach; ?>
        </ol>
        <section class="estimate-total" aria-labelledby="estimate-total-heading">
            <h2 class="h4" id="estimate-total-heading">Saved working item total</h2>
            <p class="h3"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($totalMinor)) ?> USD</p>
            <p>Totals above show saved working values. A Save action checks and includes the entries in this form.</p>
            <div role="status" aria-atomic="true"><p class="mt-2" id="estimate-quantity-preview" hidden></p></div>
            <?php if ($fixedCopyReviewLines !== []): ?>
                <section class="estimate-warning mb-3" aria-labelledby="estimate-copy-readiness">
                    <h3 class="h5" id="estimate-copy-readiness">Review items before creating a new fixed copy</h3>
                    <p>This is based on the catalog when this page opened. Existing fixed copies stay unchanged. You can still save working details without changing these item quantities.</p>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($fixedCopyReviewLines as $line): ?>
                            <li><a class="site-link estimate-action" href="#estimate-item-<?= (int) $line['id'] ?>">
                                <?= $line['source_status'] === 'changed' ? 'Changed terms:' : 'Needs attention:' ?> <?= e($line['product_name']) ?><?php if ($line['variant_name'] !== null): ?> · <?= e($line['variant_name']) ?><?php endif; ?>
                            </a></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-3">
                <button class="btn btn-outline-primary estimate-action" name="intent" value="draft" type="submit">Save working estimate</button>
                <?php if ($lines !== []): ?><button class="btn btn-primary estimate-action" name="intent" value="copy" type="submit">Save fixed copy</button><?php endif; ?>
            </div>
            <p class="small mt-3 mb-0">A fixed copy keeps its saved details when this working estimate or the catalog changes later. It does not create an order or change stock.</p>
        </section>
    </form>
    <script src="/assets/store-estimate-preview.js?v=1" defer></script>
    <section class="mt-4" aria-labelledby="estimate-copies-heading">
        <h2 class="h4" id="estimate-copies-heading">Fixed copy history</h2>
        <?php if ($copies === []): ?><p><?= $copyBefore === null ? 'No fixed copies yet. Add items, review their terms and choose Save fixed copy.' : 'No older fixed copies on this page.' ?></p><?php else: ?>
            <ul class="list-unstyled estimate-list"><?php foreach ($copies as $copy): ?><li class="card card-body">
                <a class="estimate-title" href="<?= e($estimatePath . '/copies/' . (int) $copy['id'] . ($listSuffix ?? '')) ?>">Fixed copy <?= e((string) $copy['id']) ?> · <?= e($copy['title']) ?></a>
                <p class="mb-0"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($copy['total_minor'])) ?> USD · Working version <?= e((string) $copy['draft_revision']) ?></p>
                <p class="small mb-0">Saved <?= e($copy['created_at']) ?> (recorded time)</p>
            </li><?php endforeach; ?></ul>
        <?php endif; ?>
        <?php if ($copyBefore !== null || $nextCopyBefore !== null): ?><nav aria-label="Fixed copy pages">
            <?php if ($copyBefore !== null): ?><a class="site-link" href="<?= e($estimatePath) ?>#estimate-copies-heading">Newest fixed copies</a><?php endif; ?>
            <?php if ($nextCopyBefore !== null): ?><a class="site-link" href="<?= e($estimatePath . '?copy_before=' . (int) $nextCopyBefore) ?>#estimate-copies-heading">Older fixed copies</a><?php endif; ?>
        </nav><?php endif; ?>
    </section>
</div>
