<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-access-editor' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $cancelPath, $copiedOffer, $createKey] = $scope('authUser', 'canEdit', 'cancelPath', 'copiedOffer', 'createKey');
    [$hasMissing, $label, $message, $notice, $offer] = $scope('hasMissing', 'label', 'message', 'notice', 'offer');
    [$offerPath, $offersPath, $pages, $recovery, $revision] = $scope('offerPath', 'offersPath', 'pages', 'recovery', 'revision');
    [$row, $selectedPages, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('row', 'selectedPages', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$setupOnly] = $scope('setupOnly');
    [$term, $values, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('term', 'values', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
use App\Services\PaidAccessOffers;

$offerPath = $offersPath . '/' . ($offer['id'] ?? 'new');
$selectedPages = array_map('strval', $values['pages']);
$copiedOffer ??= null;
$hasMissing = array_diff($offer['pages'] ?? $copiedOffer['pages'] ?? [], array_column($pages, 'id')) !== [];
$cancelPath = $copiedOffer !== null ? $offersPath . '/' . (int) $copiedOffer['id'] . '/review'
    : ($offer === null ? $offersPath : $offerPath . '/review');
?>
<div class="site-workspace" data-paid-offer-draft data-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-paused="<?= $recovery ? 'true' : 'false' ?>">
    <p class="text-muted mb-1"><?= e((string) $website['name']) ?></p>
    <h1><?= $copiedOffer !== null ? 'Copy offer draft' : ($offer === null ? 'New offer' : 'Edit offer draft') ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <?php if (!empty($setupOnly)): ?>
        <section class="card card-body p-3 p-md-4" aria-labelledby="paid-offer-setup-title">
            <h2 class="h5" id="paid-offer-setup-title">Add a page before creating an offer</h2>
            <p id="paid-offer-empty-pages">Add a page in Edit website, then return to Paid Access and choose New offer.</p>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a class="btn btn-primary d-inline-flex align-items-center" style="min-height:44px" id="paid-offer-pages" aria-describedby="paid-offer-empty-pages" href="<?= e('/services/' . $service['id'] . '/builder') ?>">Edit website</a>
                <a class="site-link" href="<?= e($offersPath) ?>">Back to offer drafts</a>
            </div>
        </section>
    <?php else: ?>
    <p>Choose the price, how often members would pay, and the pages the offer would cover. A draft stays private.</p>
    <?php if ($copiedOffer !== null): ?>
        <p>Started from <strong class="text-break"><?= e((string) $copiedOffer['name']) ?></strong>. Saving creates a separate private draft and leaves the original unchanged.</p>
    <?php endif; ?>
    <?php if ($notice !== ''): ?><p class="alert alert-warning" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($hasMissing): ?><p class="alert alert-warning">A page in the saved offer is unavailable. Review the page choices before saving.</p><?php endif; ?>
    <?php if ($pages === []): ?>
        <p id="paid-offer-pages" class="mb-0"><span id="paid-offer-empty-pages">Add a page to this website before saving an offer.</span></p>
        <a class="site-link" id="paid-offer-add-page" aria-describedby="paid-offer-empty-pages" href="<?= e('/services/' . $service['id'] . '/builder') ?>">Edit website</a>
    <?php endif; ?>
    <?php if ($recovery): ?>
        <a class="site-link mb-3" href="<?= e($offer === null ? $offersPath : $offerPath . '/review') ?>" target="_blank" rel="noopener">Check saved offers (new tab)</a>
        <div class="card card-body p-3 p-md-4">
    <?php else: ?>
        <form class="card card-body p-3 p-md-4" method="post" action="<?= e($offerPath) ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="revision" value="<?= e((string) $revision) ?>">
            <?php if ($offer === null): ?><input type="hidden" name="create_key" value="<?= e($createKey) ?>"><?php endif; ?>
    <?php endif; ?>
        <label for="paid-offer-name" class="form-label fw-semibold">Offer name</label>
        <input id="paid-offer-name" aria-describedby="paid-offer-save-status" name="name" class="form-control mb-3" style="min-height:48px" value="<?= e($values['name']) ?>" maxlength="150" required>
        <div class="row g-3 mb-4">
            <div class="col-sm-6">
                <label for="paid-offer-price" class="form-label fw-semibold">Price in USD</label>
                <input id="paid-offer-price" name="price" class="form-control" style="min-height:48px" inputmode="decimal" value="<?= e($values['price']) ?>" maxlength="9" aria-describedby="paid-offer-price-hint paid-offer-save-status" required>
                <div class="form-text" id="paid-offer-price-hint">For example, 19.99.</div>
            </div>
            <div class="col-sm-6">
                <label for="paid-offer-term" class="form-label fw-semibold">How often members pay</label>
                <select id="paid-offer-term" aria-describedby="paid-offer-save-status" name="term" class="form-select" style="min-height:48px" required>
                    <?php foreach (PaidAccessOffers::TERMS as $term => $label): ?>
                        <option value="<?= e($term) ?>" <?= $values['term'] === $term ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php if ($pages !== []): ?>
            <fieldset class="mb-4" id="paid-offer-pages" tabindex="-1" aria-describedby="paid-offer-pages-hint">
                <legend class="h5">Pages included</legend>
                <p id="paid-offer-pages-hint">Choose at least one page, up to <?= PaidAccessOffers::MAX_PAGES ?>. The saved path and page reference distinguish pages with the same name.</p>
                <?php foreach ($pages as $row): ?>
                    <label class="border rounded p-2 px-3 mb-2 d-flex gap-3 align-items-start" style="min-height:44px">
                        <input type="checkbox" name="pages[]" class="form-check-input flex-shrink-0" value="<?= e((string) $row['id']) ?>" <?= in_array((string) $row['id'], $selectedPages, true) ? 'checked' : '' ?>>
                        <span class="text-break">
                            <span class="d-block fw-semibold"><?= e((string) $row['title']) ?></span>
                            <span class="d-block small text-body-secondary"><?= !empty($row['slug']) ? e((string)$row['slug']) . ' · ' : '' ?>Page #<?= (int)$row['id'] ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
        <?php endif; ?>
        <?php if ($recovery): ?>
            <p class="mb-0">Your edits appear above. Keep this tab open while you check what was saved.</p>
        </div>
        <?php else: ?>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($pages !== []): ?><button type="submit" class="btn btn-primary" style="min-height:48px">Save and review draft</button><?php endif; ?>
                <?php if ($offer !== null): ?><a class="site-link" href="<?= e($offerPath . '/review') ?>" target="_blank" rel="noopener">Preview saved draft (new tab)</a><?php endif; ?>
                <a class="site-link" href="<?= e($cancelPath) ?>">Cancel</a>
            </div>
        </form>
        <?php endif; ?>
    <?php if ($recovery): ?><a class="site-link mt-3" href="<?= e($offersPath) ?>">Back to offer drafts</a><?php endif; ?>
    <p class="mt-3" id="paid-offer-save-status" role="status"><?= $notice !== '' ? 'Your offer edits are not confirmed saved. Keep this tab open while you review them.' : ($pages === [] ? 'Add a page to this website before saving an offer. Typed edits are not saved.' : 'Choose Save and review draft to keep changes. Nothing is published.') ?></p>
    <?php if ($offer !== null && !$recovery): ?><p>The saved preview excludes unsaved edits. Keep this tab open while you compare.</p><?php endif; ?>
    <script src="/assets/paid-offer-draft.js" defer></script>
    <?php endif; ?>
</div>
