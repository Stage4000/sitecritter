<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-access-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canAcceptPayments, $canEdit, $description] = $scope('authUser', 'before', 'canAcceptPayments', 'canEdit', 'description');
    [$message, $nextBefore, $number, $offers, $offersPath] = $scope('message', 'nextBefore', 'number', 'offers', 'offersPath');
    [$path, $row, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('path', 'row', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$title, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('title', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php use App\Services\PaidAccessOffers; ?>
<link rel="stylesheet" href="/assets/paid-access-workspace.css">
<div class="site-workspace paid-access-home">
    <header class="paid-access-heading">
        <div>
            <p class="paid-access-eyebrow"><?= e((string) $website['name']) ?> · Website content</p>
            <a class="site-workspace-home" href="/services/<?= (int) $service['id'] ?>#site-content-hub-heading">Back to website tools</a>
            <h1>Paid access</h1>
            <p>Set up private pages, choose who can read them, and prepare offer drafts for this website.</p>
        </div>
        <a class="btn btn-primary" href="<?= e($offersPath) ?>/new">Create offer draft</a>
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <div class="paid-access-state" role="status">
        <span class="paid-access-state-mark" aria-hidden="true"></span>
        <p><strong>Offer drafts stay private.</strong>
            <?= $canAcceptPayments ? 'Review each offer and its checkout state before sharing it.' : 'Checkout is unavailable. Creating a draft does not collect a payment.' ?></p>
    </div>
    <section aria-labelledby="paid-access-tasks-heading">
        <div class="paid-access-section-heading">
            <p class="paid-access-eyebrow">Your workspace</p>
            <h2 id="paid-access-tasks-heading">What would you like to manage?</h2>
        </div>
        <div class="paid-access-task-grid">
            <?php foreach ([
                ['01', 'Offer drafts', 'Review a saved price and the pages it includes.', $offersPath . '#paid-access-offers'],
                ['02', 'Members and access', 'Add members and manage their current access.', $offersPath . '/members'],
                ['03', 'Private pages', 'Prepare the content members can read.', $offersPath . '/private-pages'],
                ['04', 'Member downloads', 'Manage files available through member access.', $offersPath . '/member-downloads'],
            ] as [$number, $title, $description, $path]): ?>
                <a class="paid-access-task" href="<?= e($path) ?>">
                    <span class="paid-access-task-number" aria-hidden="true"><?= e($number) ?></span>
                    <span><strong><?= e($title) ?></strong><small><?= e($description) ?></small></span>
                    <span class="paid-access-task-arrow" aria-hidden="true">↗</span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="paid-access-offers" id="paid-access-offers" aria-labelledby="paid-access-offers-heading">
        <div class="paid-access-offers-heading">
            <div><p class="paid-access-eyebrow">Saved work</p><h2 id="paid-access-offers-heading">Offer drafts</h2></div>
            <?php if ($offers !== [] || $before !== null): ?><a class="btn btn-outline-primary" href="<?= e($offersPath) ?>/new">New draft</a><?php endif; ?>
        </div>
        <?php if ($offers === []): ?>
            <section class="paid-access-empty" aria-labelledby="paid-access-empty-heading">
                <?php if ($before === null): ?>
                    <h3 id="paid-access-empty-heading">Create your first offer draft</h3>
                    <p>Choose pages, a price and a payment term. You can review the saved draft before sharing anything.</p>
                    <a class="btn btn-primary" href="<?= e($offersPath) ?>/new">Create offer draft</a>
                <?php else: ?>
                    <h3 id="paid-access-empty-heading">No older offer drafts</h3>
                    <p>You have reached the end of the saved draft list.</p>
                    <a class="btn btn-outline-primary" href="<?= e($offersPath) ?>">Newest offers</a>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <ul class="paid-access-offer-list">
                <?php foreach ($offers as $row): ?>
                    <li class="paid-access-offer">
                        <div><p class="paid-access-offer-label">Private draft · Version <?= (int) $row['revision'] ?></p>
                            <h3><a href="<?= e($offersPath . '/' . $row['id']) ?>/review"><?= e((string) $row['name']) ?></a></h3>
                            <p><?= e(PaidAccessOffers::formatPrice((int) $row['amount_minor']) . ' ' . $row['currency']) ?> · <?= e(PaidAccessOffers::TERMS[$row['term']]) ?></p>
                        </div>
                        <a class="btn btn-outline-primary" href="<?= e($offersPath . '/' . $row['id']) ?>/review">Review draft<span class="visually-hidden">: <?= e((string) $row['name']) ?></span></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($before !== null || $nextBefore !== null): ?>
            <nav class="paid-access-pages" aria-label="Offer drafts pages">
                <?php if ($before !== null): ?><a class="site-link" href="<?= e($offersPath) ?>">Newest offers</a><?php endif; ?>
                <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($offersPath . '?before=' . $nextBefore) ?>">Older offers</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
<style>
/* The task text needs the actual workspace width, not just the viewport. */
.paid-access-home { container: paid-access-tasks / inline-size; }
@container paid-access-tasks (max-width: 22rem) {
    .paid-access-home .paid-access-task-grid { grid-template-columns: minmax(0, 1fr); }
}
@container paid-access-tasks (max-width: 15rem) {
    .paid-access-home .paid-access-task { grid-template-columns: minmax(0, 1fr) auto; gap: .5rem; padding: 16px; }
    .paid-access-home .paid-access-task-number { grid-column: 1 / -1; }
}
</style>
