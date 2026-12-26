<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-member-review' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $hasMessage, $isolatedSiteNavigationSection] = $scope('authUser', 'before', 'canEdit', 'hasMessage', 'isolatedSiteNavigationSection');
    [$message, $notice, $pm, $pmBackToMember, $pmBase] = $scope('message', 'notice', 'pm', 'pmBackToMember', 'pmBase');
    [$pmChange, $pmChangeField, $pmChangeIndex, $pmChanges, $pmDescription] = $scope('pmChange', 'pmChangeField', 'pmChangeIndex', 'pmChanges', 'pmDescription');
    [$pmOperation, $pmPath, $pmResource, $pmTitle, $search] = $scope('pmOperation', 'pmPath', 'pmResource', 'pmTitle', 'search');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $pmTitle = 'Review access changes'; $pmDescription = 'For ' . (string) $pm['member']['name'] . ' · Member #' . (int) $pm['member']['id']; $pmChanges = $pm['changes']; ?>
<div class="site-workspace paid-member-workspace paid-member-confirmation">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; require __DIR__ . '/partials/paid-member-confirmation-style.php'; ?>
<section class="pm-panel"><h2><?= count($pm['rows']) ?> changes to review</h2><p>These changes save together. Existing active access is not extended. Timed access starts when you confirm.</p>
<ul class="pm-list"><?php foreach ($pm['rows'] as $pmResource): ?><li class="pm-row"><p class="pm-state"><?= e(match ($pmResource['action']) { 'restore' => 'Restore access', 'revoke' => 'Remove access', default => 'Add access' }) ?></p><?php require __DIR__ . '/partials/paid-member-resource.php'; ?><?php if ($pmResource['action'] !== 'revoke'): ?><p><?= (int) $pmResource['days'] === 0 ? 'Until removed' : (int) $pmResource['days'] . ' days from confirmation' ?></p><?php endif; ?></li><?php endforeach; ?></ul></section>
<form method="post" action="<?= e($pmPath) ?>/access"><?= csrf_input() ?><?php require __DIR__ . '/partials/paid-member-change-inputs.php'; ?><input type="hidden" name="action" value="confirm"><input type="hidden" name="q" value="<?= e($search ?? '') ?>"><input type="hidden" name="before" value="<?= e((string) ($before ?? '')) ?>"><input type="hidden" name="fingerprint" value="<?= e($pm['fingerprint']) ?>"><input type="hidden" name="operation" value="<?= e($pmOperation) ?>">
<label class="pm-check"><input type="checkbox" name="confirmed" value="1" required><span>I confirm these access changes for <?= e((string) $pm['member']['name']) ?>.</span></label><div class="pm-actions"><button class="btn btn-primary">Confirm access changes</button></div></form>
<form method="post" action="<?= e($pmPath) ?>/access" class="mt-3"><?= csrf_input() ?><?php require __DIR__ . '/partials/paid-member-change-inputs.php'; ?><input type="hidden" name="q" value="<?= e($search ?? '') ?>"><input type="hidden" name="before" value="<?= e((string) ($before ?? '')) ?>"><button class="btn btn-outline-secondary" name="action" value="browse">Back to choices</button></form>
</div>
