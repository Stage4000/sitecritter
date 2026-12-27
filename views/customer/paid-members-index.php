<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-members-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $hasMessage, $isolatedSiteNavigationSection, $message] = $scope('authUser', 'canEdit', 'hasMessage', 'isolatedSiteNavigationSection', 'message');
    [$notice, $pm, $pmBackToMember, $pmBase, $pmClearSearch] = $scope('notice', 'pm', 'pmBackToMember', 'pmBase', 'pmClearSearch');
    [$pmDescription, $pmFirstPage, $pmHasFilter, $pmLabel, $pmMember] = $scope('pmDescription', 'pmFirstPage', 'pmHasFilter', 'pmLabel', 'pmMember');
    [$pmOperation, $pmPath, $pmState, $pmTitle, $service] = $scope('pmOperation', 'pmPath', 'pmState', 'pmTitle', 'service');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $submitted, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('siteNavigationLinks', 'siteNavigationSection', 'submitted', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$pmTitle = 'Members';
$pmDescription = 'Choose who can read your published private pages and download private PDFs.';
$pmHasFilter = $pm['search'] !== '' || $pm['state'] !== 'active';
?>
<div class="site-workspace paid-member-workspace">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; ?>
<?php
$pmFirstPage = $pmBase . '/members?' . http_build_query(['q' => $pm['search'], 'state' => $pm['state']]);
$pmClearSearch = $pmBase . '/members?' . http_build_query(['state' => $pm['state']]);
?>
<?php if ($pm['members'] !== [] || $pmHasFilter || $pm['before'] !== null || !empty($pm['hasRemovedHistory'])): ?>
<details class="pm-panel"<?= $pmHasFilter ? ' open' : '' ?>><summary>Find members</summary>
<form method="get" action="<?= e($pmBase) ?>/members" class="pm-controls">
<div><label class="form-label" for="pm-search">Member name or number</label><input class="form-control" id="pm-search" type="search" name="q" maxlength="80" aria-describedby="pm-search-help" value="<?= e($pm['search']) ?>"><p id="pm-search-help" class="pm-caption mb-0">Enter a name or a reference such as #42 to find one exact member.</p></div>
<div><label class="form-label" for="pm-state">Members shown</label><select class="form-select" id="pm-state" name="state"><?php foreach (['active' => 'Active', 'no-access' => 'Active without access', 'removed' => 'Removed', 'all' => 'All members'] as $pmState => $pmLabel): ?><option value="<?= e($pmState) ?>"<?= $pm['state'] === $pmState ? ' selected' : '' ?>><?= e($pmLabel) ?></option><?php endforeach; ?></select></div>
<button class="btn btn-outline-primary">Find members</button></form></details>
<?php endif; ?>
<?php if ($pm['state'] === 'no-access'): ?>
<p class="pm-caption">Only active members with no current page or download grants are shown. Review each member before making a change.</p>
<?php endif; ?>
<?php if ($pm['members'] === []): ?>
<section class="pm-panel site-empty-state" aria-labelledby="pm-empty">
<?php if ($pm['before'] !== null): ?>
    <h2 id="pm-empty">No older matching members</h2>
    <a class="site-link" href="<?= e($pmFirstPage) ?>">First matching members page</a>
<?php elseif ($pmHasFilter): ?>
    <h2 id="pm-empty">No matching members</h2>
    <p>Check the spelling or member number. A member may be in another status.</p>
    <?php if ($pm['search'] !== ''): ?><a class="site-link" href="<?= e($pmClearSearch) ?>">Clear member search</a><?php endif; ?>
<?php elseif (!empty($pm['hasRemovedHistory'])): ?>
    <h2 id="pm-empty">No active members</h2>
    <p>Removed members remain in your history and cannot sign in or open protected content. You can review their saved records or add a new member.</p>
    <div class="pm-actions">
        <a class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center" href="<?= e($pmBase) ?>/members?state=removed">Review removed members</a>
    </div>
<?php else: ?>
    <h2 id="pm-empty">Add your first member</h2>
    <p>Add a name, choose access, then share a one-time sign-in code. You stay in control of each member’s access.</p>
<?php endif; ?>
</section>
<?php else: ?><ul class="pm-list" aria-label="Members"><?php foreach ($pm['members'] as $pmMember): ?><li class="pm-row"><div class="pm-heading"><div><h2><a class="site-link" href="<?= e($pmBase) ?>/members/<?= (int) $pmMember['id'] ?>"><?= e((string) $pmMember['name']) ?></a></h2><p class="pm-caption mb-0">Member #<?= (int) $pmMember['id'] ?> · <?= $pmMember['removedAt'] === null ? (int) $pmMember['currentAccessCount'] . ' current access items' : 'Removed' ?></p></div><a class="btn btn-outline-primary" href="<?= e($pmBase) ?>/members/<?= (int) $pmMember['id'] ?>">Manage access<span class="visually-hidden"> for <?= e((string) $pmMember['name']) ?> #<?= (int) $pmMember['id'] ?></span></a></div></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($pm['before'] !== null && $pm['members'] !== []): ?><a class="site-link mt-3" href="<?= e($pmFirstPage) ?>">First matching members page</a><?php endif; ?>
<?php if ($pm['nextBefore'] !== null): ?><a class="site-link mt-3" href="<?= e($pmBase . '/members?' . http_build_query(['q' => $pm['search'], 'state' => $pm['state'], 'before' => $pm['nextBefore']])) ?>">Older members</a><?php endif; ?>
<section class="pm-panel" aria-labelledby="pm-add"><h2 id="pm-add">Add a member</h2><p class="pm-caption">Use a name you recognize. This does not create an email account or send an invitation.</p>
<form method="post" action="<?= e($pmBase) ?>/members"><input type="hidden" name="action" value="create"><?= csrf_input() ?><input type="hidden" name="site_token" value="<?= e($submitted['site_token'] ?? $pm['siteToken']) ?>"><input type="hidden" name="operation" value="<?= e($submitted['operation'] ?? $pmOperation) ?>">
<label class="form-label" for="pm-name">Member name</label><input class="form-control" id="pm-name" name="name" maxlength="120" required value="<?= e($submitted['name'] ?? '') ?>"><div class="pm-actions"><button class="btn btn-primary">Add member</button></div></form></section>
</div>
