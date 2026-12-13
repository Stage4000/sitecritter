<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-member-recovery' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $hasMessage, $isolatedSiteNavigationSection] = $scope('authUser', 'before', 'canEdit', 'hasMessage', 'isolatedSiteNavigationSection');
    [$message, $notice, $pm, $pmBackToMember, $pmBase] = $scope('message', 'notice', 'pm', 'pmBackToMember', 'pmBase');
    [$pmChange, $pmChangeField, $pmChangeIndex, $pmChanges, $pmDescription] = $scope('pmChange', 'pmChangeField', 'pmChangeIndex', 'pmChanges', 'pmDescription');
    [$pmPath, $pmRetryKey, $pmRetrySuffix, $pmRetryValue, $pmTitle] = $scope('pmPath', 'pmRetryKey', 'pmRetrySuffix', 'pmRetryValue', 'pmTitle');
    [$retainedChanges, $retryPath, $search, $service, $siteNavCurrentAttribute] = $scope('retainedChanges', 'retryPath', 'search', 'service', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $submitted, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('siteNavigationSection', 'submitted', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $pmTitle = 'Review the current state'; $pmDescription = isset($pm['member']) ? (string) $pm['member']['name'] . ' · Member #' . (int) $pm['member']['id'] : 'Member creation'; ?>
<div class="site-workspace paid-member-workspace">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; ?>
<section class="pm-panel"><h2>Continue carefully</h2><p>A failed response does not prove a change failed to save. Check the saved state before making another request.</p>
<a class="site-link" href="<?= e($pmPath) ?>" target="_blank" rel="noopener">Check current state in a new tab</a>
<?php if (!empty($submitted)): $pmRetrySuffix = match ($submitted['action']) { 'confirm' => '/access', 'issue_code' => '/code', 'remove' => '/remove', default => '' }; ?>
<form class="mt-3" method="post" action="<?= e($pmPath . $pmRetrySuffix) ?>"><?= csrf_input() ?>
<?php foreach ($submitted as $pmRetryKey => $pmRetryValue): ?><?php if ($pmRetryKey === 'changes'): $pmChanges = $pmRetryValue; require __DIR__ . '/partials/paid-member-change-inputs.php'; else: ?><input type="hidden" name="<?= e($pmRetryKey) ?>" value="<?= e((string) $pmRetryValue) ?>"><?php endif; ?><?php endforeach; ?>
<?php if ($submitted['action'] === 'create'): ?><p>Retained member name: <?= e($submitted['name']) ?></p><?php endif; ?>
<button class="btn btn-outline-primary">Retry the same request</button><p class="pm-caption mt-2">Keeps the same operation. A saved operation is not repeated. A saved sign-in code cannot be shown again.</p></form>
<?php elseif (isset($retainedChanges) && $retainedChanges !== [] && $pm['canChange']): $pmChanges = $retainedChanges; ?>
<form class="mt-3" method="post" action="<?= e($pmPath) ?>/access"><?= csrf_input() ?><?php require __DIR__ . '/partials/paid-member-change-inputs.php'; ?><input type="hidden" name="q" value="<?= e($search ?? '') ?>"><input type="hidden" name="before" value="<?= e((string) ($before ?? '')) ?>"><button class="btn btn-outline-primary" name="action" value="browse">Review retained choices</button></form>
<?php elseif (isset($retryPath) && $pm['canChange']): ?><a class="site-link" href="<?= e($pmPath . '/' . $retryPath) ?>">Open a fresh review</a><?php endif; ?>
</section></div>
