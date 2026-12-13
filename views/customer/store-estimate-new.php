<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-new' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $entry, $estimate, $estimateCopyView] = $scope('authUser', 'canEdit', 'entry', 'estimate', 'estimateCopyView');
    [$estimateHeading, $estimatesPath, $formKey, $hasMessage, $isolatedSiteNavigationSection] = $scope('estimateHeading', 'estimatesPath', 'formKey', 'hasMessage', 'isolatedSiteNavigationSection');
    [$message, $notice, $paused, $productsPath, $quotesPath] = $scope('message', 'notice', 'paused', 'productsPath', 'quotesPath');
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
?><?php $estimateHeading = 'Start a private estimate'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <a class="site-link mb-3" href="<?= e($estimatesPath) ?>">Back to multi-item estimates</a>
    <form class="card card-body" method="post" action="<?= e($estimatesPath) ?>/new"<?= $notice !== '' ? ' aria-describedby="estimate-notice"' : '' ?>>
        <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
        <label class="form-label fw-semibold" for="estimate-title">Estimate name</label>
        <input class="form-control estimate-input" id="estimate-title" name="title" maxlength="150" required value="<?= e($entry['title'] ?? 'Untitled estimate') ?>">
        <p class="form-text">Choose a name that helps you find this estimate later, such as Office supplies.</p>
        <label class="form-label fw-semibold" for="estimate-notes">Private notes (optional)</label>
        <textarea class="form-control mb-3" id="estimate-notes" name="notes" maxlength="2000" rows="4"><?= e($entry['notes'] ?? '') ?></textarea>
        <div><button class="btn btn-primary estimate-action" type="submit">Create working estimate</button></div>
    </form>
</div>
