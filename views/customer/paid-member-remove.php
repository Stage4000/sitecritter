<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-member-remove' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $hasMessage, $isolatedSiteNavigationSection, $message] = $scope('authUser', 'canEdit', 'hasMessage', 'isolatedSiteNavigationSection', 'message');
    [$notice, $pm, $pmBackToMember, $pmBase, $pmDescription] = $scope('notice', 'pm', 'pmBackToMember', 'pmBase', 'pmDescription');
    [$pmOperation, $pmPath, $pmTitle, $service, $siteNavCurrentAttribute] = $scope('pmOperation', 'pmPath', 'pmTitle', 'service', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('siteNavigationSection', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $pmTitle = 'Review member removal'; $pmDescription = (string) $pm['member']['name'] . ' · Member #' . (int) $pm['member']['id']; ?>
<div class="site-workspace paid-member-workspace paid-member-confirmation">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; require __DIR__ . '/partials/paid-member-confirmation-style.php'; ?>
<section class="pm-panel"><h2>Stop this member’s access</h2><p>Removing <?= e((string) $pm['member']['name']) ?> stops their sign-in code and denies protected pages and PDFs, including in an existing member session.</p><p>There is no restore-member action. To invite someone again, add a new member and review their access.</p>
<form method="post" action="<?= e($pmPath) ?>/remove"><?= csrf_input() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="fingerprint" value="<?= e($pm['fingerprint']) ?>"><input type="hidden" name="operation" value="<?= e($pmOperation) ?>"><label class="pm-check"><input type="checkbox" name="confirmed" value="1" required><span>I confirm removing this member’s access.</span></label><div class="pm-actions"><button class="btn btn-danger">Remove member</button><a class="site-link" href="<?= e($pmPath) ?>">Cancel</a></div></form></section>
</div>
