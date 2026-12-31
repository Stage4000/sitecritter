<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-catalog-publication' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $canPrepare, $canPublish] = $scope('authUser', 'before', 'canEdit', 'canPrepare', 'canPublish');
    [$candidate, $candidates, $emptyDraftState, $entry, $estimatesPath, $expectedRevision] = $scope('candidate', 'candidates', 'emptyDraftState', 'entry', 'estimatesPath', 'expectedRevision');
    [$freshSelectionUrl, $hasMessage, $isolatedSiteNavigationSection, $message, $nextBefore] = $scope('freshSelectionUrl', 'hasMessage', 'isolatedSiteNavigationSection', 'message', 'nextBefore');
    [$notice, $productsPath, $publicUrl, $publication, $publicationPath] = $scope('notice', 'productsPath', 'publicUrl', 'publication', 'publicationPath');
    [$publicationPaused, $publicationPausedReason, $quotesPath, $savedMembership, $search] = $scope('publicationPaused', 'publicationPausedReason', 'quotesPath', 'savedMembership', 'search');
    [$selectedAdditions, $selectedId, $selectedIds, $selectedRemovals, $selection] = $scope('selectedAdditions', 'selectedId', 'selectedIds', 'selectedRemovals', 'selection');
    [$service, $settingsPath, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('service', 'settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $storeBackToWebsiteTools] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'storeBackToWebsiteTools');
    [$storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection] = $scope('storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection');
    [$storePageAction, $storePageDescription, $storePageHeadingId, $storePageTitle, $storeSettingsPath] = $scope('storePageAction', 'storePageDescription', 'storePageHeadingId', 'storePageTitle', 'storeSettingsPath');
    [$storeTabLabel, $storeTabSection, $storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner] = $scope('storeTabLabel', 'storeTabSection', 'storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner');
    [$storeWorkspaceRoles, $storeWorkspaceTabs, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('storeWorkspaceRoles', 'storeWorkspaceTabs', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$canPrepare = $canPrepare ?? false;
$selectedIds ??= [];
$publication ??= null;
// The metadata contains only IDs decoded from the approved snapshot, not mutable drafts.
$savedMembership = ($publication['state'] ?? null) === 'published' && !empty($publication['productIds'])
    ? $publication['productIds'] : null;
$selection ??= [];
$candidates ??= [];
$nextBefore ??= null;
$canPublish ??= false;
$publicationPausedReason ??= null;
?>
<div class="site-workspace store-catalog-workspace store-catalog-publication">
    <link rel="stylesheet" href="/assets/store-catalog-publication.css">
    <?php if ($canPrepare): ?>
        <?php
        $storePageTitle = 'Public catalog';
        $storePageDescription = 'Choose saved products, review their public details and photos, then publish a separate visitor catalog.';
        $storeNavigationSection = 'publication';
        require __DIR__ . '/partials/store-workspace.php';
        ?>
    <?php else: ?>
        <header class="site-module-header"><div><p class="site-module-eyebrow">Store · <?= e($website['name']) ?></p><h1>Public catalog</h1><p class="site-module-description">Manage the saved public copy for this website.</p></div></header>
        <p><a class="site-link" href="/services/<?= (int) $service['id'] ?>">Back to website overview</a></p>
    <?php endif; ?>

    <?php if ($notice !== ''): ?><section class="alert alert-warning" role="alert"><p><?= e($notice) ?></p><?php if ($publicationPaused): ?><a class="site-link" href="<?= e($freshSelectionUrl) ?>" target="_blank" rel="noopener noreferrer">Open a fresh selection copy (new tab)</a><?php endif; ?></section><?php endif; ?>
    <?php if ($publicationPausedReason !== null): ?><p class="alert alert-warning" role="status"><?= e($publicationPausedReason) ?></p><?php endif; ?>

    <section class="card card-body mb-4" aria-labelledby="publication-saved-heading">
        <h2 class="h5" id="publication-saved-heading">Current public copy</h2>
        <?php if ($publication !== null && $publication['state'] === 'published'): ?>
            <?php if (!empty($publication['canVisit'])): ?>
                <p><strong>Published</strong></p>
                <p class="store-catalog-publication-url"><a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($publicUrl) ?></a></p>
                <p><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($publicationPath) ?>?for=builder-link" target="_blank" rel="noopener noreferrer">Get catalog and product links (new tab)</a></p>
            <?php else: ?>
                <p><strong>Published copy saved; public reading is currently unavailable</strong></p>
                <?php if ($canPublish): ?>
                    <p>We couldn’t verify this copy. Review the selected products and publish a replacement before sharing the catalog.</p>
                <?php endif; ?>
            <?php endif; ?>
            <p class="text-muted">A reviewed replacement updates this copy. Withdrawing removes visitor access. Private edits stay private until you publish again.</p>
            <details class="store-catalog-help">
                <summary>Withdraw public catalog</summary>
                <form method="post" action="<?= e($publicationPath) ?>" class="d-grid gap-3">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="withdraw">
                    <input type="hidden" name="expected_revision" value="<?= (int) $publication['revision'] ?>">
                    <label class="store-catalog-publication-choice"><input type="checkbox" name="confirm_withdraw" value="1" required><span>Remove this public copy from visitor access. Keep all private Store records.</span></label>
                    <div><button class="btn btn-outline-danger" type="submit">Withdraw public catalog</button></div>
                </form>
            </details>
        <?php elseif ($publication !== null && $publication['state'] === 'withdrawn'): ?>
            <p class="mb-0">Withdrawn. The public address no longer shows this catalog or its approved photos. Private Store records remain available.</p>
        <?php else: ?>
            <p class="mb-0">No public copy has been published. Choosing products and opening a private preview do not make them public.</p>
        <?php endif; ?>
    </section>

    <?php if ($canPrepare): ?>
    <section aria-labelledby="publication-selection-heading">
        <h2 class="h4" id="publication-selection-heading">Choose products</h2>
        <p>Choose up to 50 available products. Review their names, descriptions, exact USD prices, available option names, and saved photos with authored descriptions. Internal SKUs, stock counts and private quotes stay private.</p>
        <details class="store-catalog-help"><summary>Catalog limits and public visibility</summary><p>The saved Available setting makes a product eligible for selection; it does not publish or withdraw a public copy. Use this publication workflow to change what visitors see.</p><p>All available option names are included, with at most 100 per product and 500 in the complete catalog. Photos must be supported images of at most 2 MiB each and 16 MiB of distinct photos in total. Adjust the saved product or photo if a review exceeds these limits.</p></details>
        <form method="post" action="<?= e($publicationPath) ?>" class="store-catalog-publication-selection">
            <?= csrf_input() ?>
            <input type="hidden" name="expected_revision" value="<?= (int) $expectedRevision ?>">
            <?php if ($before !== null): ?><input type="hidden" name="before" value="<?= (int) $before ?>"><?php endif; ?>
            <?php if ($nextBefore !== null): ?><input type="hidden" name="next_before" value="<?= (int) $nextBefore ?>"><?php endif; ?>
            <?php foreach ($selectedIds as $selectedId): ?><input type="hidden" name="selected[]" value="<?= (int) $selectedId ?>"><?php endforeach; ?>
            <div class="site-filter-toolbar">
                <div class="site-filter-field"><label for="publication-search">Find product names</label><input class="form-control" type="search" id="publication-search" name="q" maxlength="120" value="<?= e($search) ?>"></div>
                <button class="btn btn-outline-primary" name="action" value="browse" type="submit">Search products</button>
            </div>
            <p class="store-catalog-publication-selected-count"><strong><?= count($selectedIds) ?> of 50 selected</strong> · Choices stay selected when you search or browse older products.</p>
            <?php if ($savedMembership !== null): ?>
                <?php
                $selectedAdditions = count(array_diff($selectedIds, $savedMembership));
                $selectedRemovals = count(array_diff($savedMembership, $selectedIds));
                ?>
                <section class="border rounded p-3 mb-3" aria-labelledby="publication-selection-changes">
                    <h3 class="h6" id="publication-selection-changes">Products changing in this selection</h3>
                    <?php if ($selectedAdditions === 0 && $selectedRemovals === 0): ?>
                        <p class="mb-1">The same products are selected as in the saved public copy.</p>
                    <?php else: ?>
                        <p class="mb-1"><?= $selectedAdditions ?> to add · <?= $selectedRemovals ?> to remove.</p>
                    <?php endif; ?>
                    <p class="small text-muted mb-0">This compares which products are included, not edits to prices, names, photos, or options. Review the public copy before publishing.</p>
                </section>
            <?php elseif (($publication['state'] ?? null) === 'published'): ?>
                <p class="small text-muted">The saved product selection could not be compared. Review the saved catalog before publishing a change.</p>
            <?php endif; ?>
            <?php if ($candidates === []): ?>
                <div class="site-empty-state">
                    <?php if (($emptyDraftState ?? null) === 'no_drafts'): ?>
                        <h3 class="h5">No product drafts yet</h3>
                        <p>Create a private product draft before choosing products for the public catalog. Creating the draft does not publish it.</p>
                        <a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="<?= e($storeWorkspaceBase . '/products/new') ?>">Add a product draft</a>
                    <?php elseif (($emptyDraftState ?? null) === 'none_available'): ?>
                        <h3 class="h5">No saved products are available to select</h3>
                        <p>Products marked unavailable can’t be selected for a new public copy. Changing a draft does not change the current public catalog.</p>
                        <a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="<?= e($storeWorkspaceBase . '/products?availability=unavailable') ?>">Review unavailable product drafts</a>
                    <?php else: ?>
                        <h3 class="h5">No products in this view</h3>
                        <?php if ($search !== ''): ?>
                            <p class="mb-0"><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="#publication-search">Change or clear the product name</a>, then search again. Your selection stays in place.</p>
                        <?php elseif ($before !== null): ?>
                            <p class="mb-0">Go back to Newest products to see more choices. Your selection stays in place.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <ul class="list-unstyled d-grid gap-3">
                <?php foreach ($candidates as $candidate): ?>
                    <li class="card card-body">
                        <input type="hidden" name="visible[]" value="<?= (int) $candidate['id'] ?>">
                        <label class="store-catalog-publication-choice"><input type="checkbox" name="checked[]" value="<?= (int) $candidate['id'] ?>"<?= in_array((int) $candidate['id'], $selectedIds, true) ? ' checked' : '' ?>><span><strong><?= e($candidate['name']) ?></strong><span class="d-block text-muted small"><?= (int)$candidate['optionCount'] ?> available options · <?= !empty($candidate['photo'])?'Saved photo':'No photo' ?></span><?php if ($savedMembership !== null && in_array((int)$candidate['id'], $savedMembership, true)): ?><span class="d-block small">In the saved public copy</span><?php endif; ?></span></label>
                    </li>
                <?php endforeach; ?>
            </ul>
            <nav class="store-catalog-publication-pages" aria-label="Publication product choices">
                <?php if ($before !== null): ?><button type="submit" class="btn btn-outline-secondary" name="action" value="newest">Newest products</button><?php endif; ?>
                <?php if ($nextBefore !== null): ?><button type="submit" class="btn btn-outline-secondary" name="action" value="older">Older products</button><?php endif; ?>
            </nav>
            <?php if ($selection !== []): ?>
                <details class="store-catalog-help"><summary>Review or remove selected products (<?= count($selectedIds) ?>)</summary><p>Mark products to remove, then search, browse or review to apply the changes. The current public copy stays unchanged.</p><ul class="list-unstyled">
                    <?php foreach ($selection as $entry): ?><li class="mb-3"><label class="store-catalog-publication-choice"><input type="checkbox" name="remove[]" value="<?= (int) $entry['id'] ?>"><span>Remove <?= e($entry['name']) ?><?php if (empty($entry['eligible'])): ?> <strong class="d-block"><?= e($entry['issue'] ?? 'Not eligible for publication') ?></strong><?php endif; ?></span></label></li><?php endforeach; ?>
                </ul><button class="btn btn-outline-secondary" type="submit" name="action" value="clear">Clear selection</button></details>
            <?php endif; ?>
            <div class="store-catalog-publication-next"><button class="btn btn-primary" type="submit" name="action" value="review"<?= $publicationPaused ? ' disabled' : '' ?>>Review public copy</button><p class="text-muted small mb-0">Nothing is published until you review the exact content and confirm publishing.</p></div>
        </form>
    </section>
    <?php endif; ?>
</div>
