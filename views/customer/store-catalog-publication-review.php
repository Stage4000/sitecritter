<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-catalog-publication-review' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $canPublish, $change] = $scope('authUser', 'before', 'canEdit', 'canPublish', 'change');
    [$entry, $estimatesPath, $expectedRevision, $fingerprint, $firstWithoutPhoto] = $scope('entry', 'estimatesPath', 'expectedRevision', 'fingerprint', 'firstWithoutPhoto');
    [$hasMessage, $ids, $isolatedSiteNavigationSection, $message, $option] = $scope('hasMessage', 'ids', 'isolatedSiteNavigationSection', 'message', 'option');
    [$previewUrl, $productsPath, $publicUrl, $publication, $publicationPath] = $scope('previewUrl', 'productsPath', 'publicUrl', 'publication', 'publicationPath');
    [$publicationPausedReason, $publishedPriceChanges, $quotesPath, $reviewPhotoUrl, $search] = $scope('publicationPausedReason', 'publishedPriceChanges', 'quotesPath', 'reviewPhotoUrl', 'search');
    [$publishedMembershipChanges, $publishedNameChanges, $publishedOptionChanges] = $scope('publishedMembershipChanges', 'publishedNameChanges', 'publishedOptionChanges');
    [$selectedId, $selectionUrl, $service, $settingsPath, $siteNavCurrentAttribute] = $scope('selectedId', 'selectionUrl', 'service', 'settingsPath', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $snapshot, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl] = $scope('siteNavigationSection', 'snapshot', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl');
    [$storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription] = $scope('storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription');
    [$storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection] = $scope('storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection');
    [$storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs] = $scope('storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs');
    [$website, $withoutPhoto, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('website', 'withoutPhoto', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><div class="site-workspace store-catalog-workspace store-catalog-publication">
    <link rel="stylesheet" href="/assets/store-catalog-publication.css">
    <?php
    $storePageTitle='Review public catalog';
    $storePageDescription='Check the exact products, prices, option names and photos before publishing.';
    $storeNavigationSection='publication';
    require __DIR__.'/partials/store-workspace.php';
    ?>
    <p><a class="site-link" href="<?= e($selectionUrl) ?>">Back to selection</a></p>
    <?php if(($publicationPausedReason??null)!==null): ?><p class="alert alert-warning" role="status"><?= e($publicationPausedReason) ?></p><?php endif; ?>
    <section class="card card-body mb-4" aria-labelledby="catalog-address-heading">
        <h2 class="h5" id="catalog-address-heading">Visitor address</h2>
        <?php if (!empty($publication['canVisit'])): ?>
            <p class="store-catalog-publication-url"><a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($publicUrl) ?></a></p>
            <p>The current public copy stays unchanged while you review this replacement.</p>
        <?php else: ?>
            <p class="store-catalog-publication-url"><?= e($publicUrl) ?></p>
            <?php if (empty($canPublish)): ?>
                <p>Visitor access is paused. Use the private preview below to check your selection.</p>
            <?php elseif ($publication['state'] === 'published'): ?>
                <p>We couldn’t verify the current copy. Check the private preview and publish a replacement before sharing this address.</p>
            <?php else: ?>
                <p>This address does not show this private review until you publish it. Use the private preview below to check your selection.</p>
            <?php endif; ?>
        <?php endif; ?>
        <p class="mb-0">This catalog uses the platform address shown here. Online ordering, payments and a custom-domain storefront are not included.</p>
    </section>
    <div class="store-catalog-publication-next mb-4"><a class="btn btn-outline-primary" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener noreferrer">Open private catalog preview (new tab)</a><p class="text-muted small mb-0">Preview the same approved details and photos while keeping this review open.</p></div>
    <?php
    $withoutPhoto = 0;
    $firstWithoutPhoto = null;
    foreach ($snapshot['products'] as $entry) {
        if ($entry['photo'] === null) {
            $withoutPhoto++;
            $firstWithoutPhoto ??= (int) $entry['id'];
        }
    }
    ?>
    <?php if ($firstWithoutPhoto !== null): ?>
        <section class="card card-body mb-4" aria-labelledby="catalog-review-photo-heading">
            <h2 class="h5" id="catalog-review-photo-heading">Products without photos</h2>
            <p class="mb-2">Photos are optional. Missing photos: <?= $withoutPhoto ?> of <?= count($ids) ?> selected.</p>
            <div><a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#catalog-review-product-<?= $firstWithoutPhoto ?>">Review the first product without a photo</a></div>
        </section>
    <?php endif; ?>
    <?php if ($publication['state'] === 'published'): ?>
        <section class="card card-body mb-4" aria-labelledby="catalog-membership-changes-heading">
            <h2 class="h5" id="catalog-membership-changes-heading">Products added or removed</h2>
            <?php if (!isset($publishedMembershipChanges)): ?>
                <p class="mb-0">The prior published copy could not be verified. Check the products in this review before publishing.</p>
            <?php elseif ($publishedMembershipChanges['added'] === [] && $publishedMembershipChanges['removed'] === []): ?>
                <p class="mb-0">No products are being added or removed.</p>
            <?php else: ?>
                <p>Nothing changes for visitors until you publish. Removing a product from this catalog keeps its private Store record.</p>
                <?php if ($publishedMembershipChanges['added'] !== []): ?>
                    <h3 class="h6">Products to add</h3>
                    <ul class="text-break" aria-label="Products to add">
                        <?php foreach ($publishedMembershipChanges['added'] as $membershipProduct): ?>
                            <li><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="#catalog-review-product-<?= (int) $membershipProduct['id'] ?>"><?= e($membershipProduct['name']) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($publishedMembershipChanges['removed'] !== []): ?>
                    <h3 class="h6">Products to remove</h3>
                    <ul class="mb-0 text-break" aria-label="Products to remove">
                        <?php foreach ($publishedMembershipChanges['removed'] as $removedName): ?>
                            <li><?= e($removedName) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <section class="card card-body mb-4" aria-labelledby="catalog-price-changes-heading">
            <h2 class="h5" id="catalog-price-changes-heading">Price changes</h2>
            <?php if (!isset($publishedPriceChanges)): ?>
                <p class="mb-0">The prior published copy could not be verified for price comparison. Check the prices in this review before publishing.</p>
            <?php elseif ($publishedPriceChanges === []): ?>
                <p class="mb-0">No prices changed for products kept in both copies.</p>
            <?php else: ?>
                <p>These prices change for products kept in both copies. Nothing changes for visitors until you publish.</p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($publishedPriceChanges as $change): ?>
                        <li class="border-top py-2">
                            <a class="site-link d-inline-flex align-items-center text-break" style="min-height:44px" href="#catalog-review-product-<?= (int) $change['id'] ?>"><?= e($change['name']) ?></a>
                            <p class="mb-0">Published price: <strong><?= e($change['published']) ?> USD</strong>. Reviewed price: <strong><?= e($change['proposed']) ?> USD</strong>.</p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="card card-body mb-4" aria-labelledby="catalog-product-name-changes-heading">
            <h2 class="h5" id="catalog-product-name-changes-heading">Product name changes</h2>
            <?php if (!isset($publishedNameChanges)): ?>
                <p class="mb-0">The prior published copy could not be verified for product name comparison. Review the proposed names before publishing.</p>
            <?php elseif ($publishedNameChanges === []): ?>
                <p class="mb-0">No product names changed for products kept in both copies.</p>
            <?php else: ?>
                <p>Old names may stop matching searches after you publish. The current public copy is unchanged during review.</p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($publishedNameChanges as $nameChange): ?>
                        <li class="border-top py-2 text-break">
                            <p class="mb-0">Published name: <strong><?= e($nameChange['previous']) ?></strong></p>
                            <span>Reviewed name: </span><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="#catalog-review-product-<?= (int) $nameChange['id'] ?>"><?= e($nameChange['current']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="card card-body mb-4" aria-labelledby="catalog-option-changes-heading">
            <h2 class="h5" id="catalog-option-changes-heading">Changes to product options</h2>
            <?php if (!isset($publishedOptionChanges)): ?>
                <p class="mb-0">The prior published copy could not be verified for option comparison. Check the options in this review before publishing.</p>
            <?php elseif ($publishedOptionChanges === []): ?>
                <p class="mb-0">No option names changed for products kept in both copies.</p>
            <?php else: ?>
                <p>Shoppers can search by option name. These changes only affect visitors after you publish.</p>
                <?php foreach ($publishedOptionChanges as $optionChange): ?>
                    <div class="border-top py-2 text-break">
                        <h3 class="h6 mb-1"><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="#catalog-review-product-<?= (int) $optionChange['id'] ?>"><?= e($optionChange['name']) ?></a></h3>
                        <ul class="mb-0">
                            <?php foreach ($optionChange['renamed'] as $rename): ?>
                                <li>Renamed: <?= e($rename['previous']) ?> to <?= e($rename['current']) ?></li>
                            <?php endforeach; ?>
                            <?php foreach ($optionChange['removed'] as $removedOption): ?>
                                <li>Removed: <?= e($removedOption) ?></li>
                            <?php endforeach; ?>
                            <?php foreach ($optionChange['added'] as $addedOption): ?>
                                <li>Added: <?= e($addedOption) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <section aria-labelledby="catalog-review-content">
        <h2 class="h4" id="catalog-review-content">Content to publish (<?= count($ids) ?> <?= count($ids)===1?'product':'products' ?>)</h2>
        <p>Internal SKUs, stock counts, private quotes and media-library details are excluded. All option names and photos below are included.</p>
        <?php if (!empty($canPublish)): ?><p class="small text-muted">You can open a saved product draft in a new tab. Saving a draft does not change the public catalog. If you make changes, go back to selection and start a fresh review before publishing.</p><?php endif; ?>
        <?php foreach($snapshot['products'] as $entry): ?>
            <article class="card card-body mb-3" aria-labelledby="catalog-review-product-<?= (int)$entry['id'] ?>">
                <h3 class="h5" id="catalog-review-product-<?= (int)$entry['id'] ?>" tabindex="-1"><?= e($entry['name']) ?></h3>
                <p class="fw-bold"><?= e($entry['price']) ?> USD</p>
                <?php if($entry['photo']!==null): ?>
                    <img class="catalog-review-photo" src="<?= e($reviewPhotoUrl($entry['photo'])) ?>" alt="<?= e($entry['photo']['alt']) ?>" width="640" height="480" loading="lazy">
                    <p class="small"><strong>Image description:</strong> <?= $entry['photo']['alt']===''?'Decorative image (empty description)':e($entry['photo']['alt']) ?></p>
                <?php else: ?><p class="small text-muted">No product photo</p><?php endif; ?>
                <?php if($entry['description']!==''): ?><p class="store-catalog-publication-description"><?= e($entry['description']) ?></p><?php endif; ?>
                <?php if($entry['options']!==[]): ?><h4 class="h6">Available option names included (<?= count($entry['options']) ?>)</h4><ul class="catalog-review-options"><?php foreach($entry['options'] as $option): ?><li><?= e($option['name']) ?></li><?php endforeach; ?></ul><?php else: ?><p class="small text-muted mb-0">No available options included</p><?php endif; ?>
                <?php if (!empty($canPublish)): ?>
                    <div class="mt-2"><a class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center" style="min-height:44px"
                        href="/services/<?= (int)$service['id'] ?>/store/products/<?= (int)$entry['id'] ?>"
                        target="_blank" rel="noopener noreferrer"
                        aria-label="<?= e('Edit draft: ' . $entry['name'] . ' (new tab)') ?>">Edit draft (new tab)</a></div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
    <section class="card card-body mt-4" aria-labelledby="catalog-confirmation-heading">
        <h2 class="h5" id="catalog-confirmation-heading"><?= $publication['state']==='published'?'Publish this replacement':'Publish this catalog' ?></h2>
        <form method="post" action="<?= e($publicationPath) ?>" class="d-grid gap-3">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="publish">
            <input type="hidden" name="expected_revision" value="<?= (int)$expectedRevision ?>">
            <input type="hidden" name="fingerprint" value="<?= e($fingerprint) ?>">
            <input type="hidden" name="q" value="<?= e($search) ?>">
            <?php if($before!==null): ?><input type="hidden" name="before" value="<?= (int)$before ?>"><?php endif; ?>
            <?php foreach($ids as $selectedId): ?><input type="hidden" name="selected[]" value="<?= (int)$selectedId ?>"><?php endforeach; ?>
            <label class="store-catalog-publication-choice"><input type="checkbox" name="confirm_publish" value="1" required<?= empty($canPublish)?' disabled':'' ?>><span>I have reviewed these details, photos, image descriptions and visitor address. Make this catalog available to anyone with the link.</span></label>
            <div><button class="btn btn-primary" type="submit"<?= empty($canPublish)?' disabled':'' ?>>Publish public catalog</button></div>
            <p class="text-muted small mb-0">Later private product, option and photo changes stay private until you explicitly review and publish another copy.</p>
        </form>
    </section>
</div>
