<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-access-review' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$addedPages, $authUser, $canAcceptPayments, $canEdit, $changes] = $scope('addedPages', 'authUser', 'canAcceptPayments', 'canEdit', 'changes');
    [$comparisonAllowed, $id, $ids, $label, $message] = $scope('comparisonAllowed', 'id', 'ids', 'label', 'message');
    [$new, $offer, $offersPath, $old, $pageId] = $scope('new', 'offer', 'offersPath', 'old', 'pageId');
    [$pageTitles, $pages, $previousOffer, $removedPages, $service] = $scope('pageTitles', 'pages', 'previousOffer', 'removedPages', 'service');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('siteNavigationLinks', 'siteNavigationSection', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
use App\Services\PaidAccessOffers;

$pageTitles = array_column($pages, 'title', 'id');
$pagePaths = array_column($pages, 'slug', 'id');
$renderPageReference = static function (int $pageId) use ($pageTitles, $pagePaths): void {
    $available = array_key_exists($pageId, $pageTitles);
    ?><span class="d-block text-break"><?= e((string) ($pageTitles[$pageId] ?? 'Unavailable page')) ?></span>
    <span class="d-block small text-body-secondary text-break"><?php if ($available && !empty($pagePaths[$pageId])): ?><?= e((string)$pagePaths[$pageId]) ?> · <?php endif; ?><?= $available ? 'Page' : 'Saved page' ?> #<?= $pageId ?></span><?php
};
$missingPageCount = count(array_diff($offer['pages'], array_keys($pageTitles)));
$previousOffer = $previousOffer ?? null;
$addedPages = $previousOffer === null ? [] : array_diff($offer['pages'], $previousOffer['pages']);
$removedPages = $previousOffer === null ? [] : array_diff($previousOffer['pages'], $offer['pages']);
$changes = [];
if ($previousOffer !== null) {
    if ($previousOffer['name'] !== $offer['name']) { $changes['Offer name'] = [$previousOffer['name'], (string)$offer['name']]; }
    if ($previousOffer['term'] !== $offer['term']) { $changes['Payment term'] = [PaidAccessOffers::TERMS[$previousOffer['term']], PaidAccessOffers::TERMS[$offer['term']]]; }
    if ($previousOffer['amount_minor'] !== (int)$offer['amount_minor']) {
        $changes['Price'] = [PaidAccessOffers::formatPrice($previousOffer['amount_minor']) . ' USD',
            PaidAccessOffers::formatPrice((int)$offer['amount_minor']) . ' USD'];
    }
}
?>
<div class="site-workspace">
    <p class="text-muted mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Review offer draft</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p class="mb-4">This offer is private.<?= $canAcceptPayments ? '' : ' Checkout is unavailable.' ?></p>
    <article class="card card-body p-3 p-md-4">
        <p class="text-muted small mb-1">Saved version <?= (int)$offer['revision'] ?></p>
        <h2 class="h3"><?= e((string) $offer['name']) ?></h2>
        <p class="h4"><?= e(PaidAccessOffers::formatPrice((int) $offer['amount_minor']) . ' ' . $offer['currency']) ?></p>
        <p><?= e(PaidAccessOffers::TERMS[$offer['term']]) ?></p>
        <h3 class="h5">Pages included</h3>
        <ul class="list-unstyled vstack gap-2 mb-0" aria-label="Included saved pages">
            <?php foreach ($offer['pages'] as $pageId): ?>
                <li class="border rounded px-3 py-2"><?php $renderPageReference((int)$pageId); ?></li>
            <?php endforeach; ?>
        </ul>
    </article>
    <?php if ($missingPageCount > 0): ?>
        <section class="alert alert-warning mt-3" aria-labelledby="paid-offer-missing-pages">
            <h2 class="h5" id="paid-offer-missing-pages"><?= $missingPageCount === 1 ? 'A saved page is unavailable' : 'Some saved pages are unavailable' ?></h2>
            <p>This draft still includes <?= $missingPageCount === 1 ? 'a page that is' : 'pages that are' ?> no longer available on this site. Check which pages the offer should include before saving it again.</p>
            <a class="btn btn-outline-primary" style="min-height:44px" href="<?= e($offersPath . '/' . (int)$offer['id'] . ($pages === [] ? '#paid-offer-add-page' : '#paid-offer-pages')) ?>">Review page choices</a>
        </section>
    <?php endif; ?>
    <?php if ($previousOffer !== null): ?>
        <details class="card card-body my-3 text-break">
            <summary class="fw-semibold py-2" style="min-height:44px">Compare with saved version <?= (int)$previousOffer['revision'] ?></summary>
            <?php if ($changes === [] && $addedPages === [] && $removedPages === []): ?>
                <p class="mt-3 mb-0">No offer details changed between these saved versions.</p>
            <?php else: ?>
                <?php if ($changes !== []): ?>
                    <dl class="mt-3 mb-0">
                        <?php foreach ($changes as $label => [$old, $new]): ?>
                            <dt><?= e($label) ?></dt><dd>Before: <?= e($old) ?><br>Now: <?= e($new) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
                <?php foreach (['Added pages'=>$addedPages,'Removed pages'=>$removedPages] as $label=>$ids): ?>
                    <?php if ($ids !== []): ?>
                        <h3 class="h6 mt-3"><?= e($label) ?></h3>
                        <ul class="list-unstyled vstack gap-2" aria-label="<?= e($label) ?>"><?php foreach ($ids as $id): ?><li class="border rounded px-3 py-2"><?php $renderPageReference((int)$id); ?></li><?php endforeach; ?></ul>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($addedPages !== [] || $removedPages !== []): ?><p class="text-muted small mb-0">Page names and paths reflect what is currently saved on this website. An unavailable page retains only its saved reference.</p><?php endif; ?>
            <?php endif; ?>
        </details>
    <?php elseif (($comparisonAllowed ?? false) && (int)$offer['revision'] > 1): ?>
        <p class="text-muted my-3">The previous saved version is unavailable for comparison.</p>
    <?php endif; ?>
    <div class="d-flex flex-wrap gap-2 my-3">
        <a class="site-link" href="<?= e($offersPath . '/' . $offer['id']) ?>">Edit draft</a>
        <a class="site-link" href="<?= e($offersPath . '/new?copy=' . (int) $offer['id']) ?>">Make a copy</a>
        <a class="site-link" href="<?= e($offersPath) ?>">All offer drafts</a>
    </div>
</div>
