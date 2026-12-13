<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-member-choices' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $hasMessage, $isolatedSiteNavigationSection, $message] = $scope('authUser', 'canEdit', 'hasMessage', 'isolatedSiteNavigationSection', 'message');
    [$notice, $pm, $pmAction, $pmBackToMember, $pmBase] = $scope('notice', 'pm', 'pmAction', 'pmBackToMember', 'pmBase');
    [$pmChange, $pmChangeField, $pmChangeIndex, $pmChanges, $pmDays] = $scope('pmChange', 'pmChangeField', 'pmChangeIndex', 'pmChanges', 'pmDays');
    [$pmDescription, $pmDuration, $pmField, $pmPath, $pmPicked] = $scope('pmDescription', 'pmDuration', 'pmField', 'pmPath', 'pmPicked');
    [$pmResource, $pmRowKey, $pmSelected, $pmSelectedRow, $pmTitle] = $scope('pmResource', 'pmRowKey', 'pmSelected', 'pmSelectedRow', 'pmTitle');
    [$pmVisibleKeys, $service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('pmVisibleKeys', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $workspaceArticleIndex] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$pmTitle = 'Choose access'; $pmDescription = 'For ' . (string) $pm['member']['name'] . ' · Member #' . (int) $pm['member']['id'];
$pmSelected = [];
foreach ($pm['selection'] as $pmSelectedRow) { $pmSelected[$pmSelectedRow['key']] = $pmSelectedRow; }
$pmVisibleKeys = array_column($pm['candidates'], 'key');
$pmChanges = $pm['changes'];
?>
<div class="site-workspace paid-member-workspace">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; ?>
<p class="pm-caption">Choose up to 50 changes, then review before saving.</p>
<form method="post" action="<?= e($pmPath) ?>/access">
<?= csrf_input() ?><?php require __DIR__ . '/partials/paid-member-change-inputs.php'; ?>
<details class="pm-panel"<?= $pm['search'] !== '' ? ' open' : '' ?>><summary>Find pages and PDFs</summary><div class="pm-controls"><div><label class="form-label" for="pm-content-search">Published title or PDF name</label><input class="form-control" id="pm-content-search" name="q" maxlength="80" value="<?= e($pm['search']) ?>"></div><button class="btn btn-outline-primary" name="action" value="browse">Find content</button></div></details>
<div class="pm-actions pm-selection-toolbar" role="group" aria-label="Access review actions"><button class="btn btn-primary" name="action" value="review">Review changes</button><a class="site-link" href="<?= e($pmPath) ?>">Cancel</a></div>
<section class="pm-panel" aria-labelledby="pm-content-heading"><div class="pm-heading"><h2 id="pm-content-heading">Published pages and private PDFs</h2><span class="pm-caption"><?= count($pm['selection']) ?> selected changes</span></div>
<?php if ($pm['candidates'] === []): ?><p>No matching content is available. Publish a private page or add a private PDF, then return to choose access.</p><div class="pm-actions"><a class="site-link" href="<?= e($pmBase) ?>/private-pages">Manage private pages</a><a class="site-link" href="<?= e($pmBase) ?>/member-downloads">Manage private PDFs</a></div><?php endif; ?>
<ul class="pm-list"><?php foreach ($pm['candidates'] as $pmResource): $pmRowKey = $pmResource['key']; $pmPicked = $pmSelected[$pmRowKey] ?? null; $pmAction = $pmPicked['action'] ?? $pmResource['suggestedAction'] ?? 'revoke'; ?>
<li class="pm-row"><?php require __DIR__ . '/partials/paid-member-resource.php'; ?>
<?php if ($pmResource['allowedActions'] !== []): ?>
<label class="pm-check" for="pm-pick-<?= e($pmRowKey) ?>"><input id="pm-pick-<?= e($pmRowKey) ?>" type="checkbox" name="picked[]" value="<?= e($pmRowKey) ?>"<?= $pmPicked !== null ? ' checked' : '' ?>><span><?= $pmAction === 'revoke' ? 'Select removal of this access' : ($pmAction === 'restore' ? 'Select restoring this access' : 'Select this content') ?><span class="visually-hidden">: <?= e((string) $pmResource['title']) ?> (<?= $pmResource['kind'] === 'page' ? 'page' : 'PDF' ?>)</span></span></label>
<?php foreach (['kind', 'id', 'generation'] as $pmField): ?><input type="hidden" name="rows[<?= e($pmRowKey) ?>][<?= e($pmField) ?>]" value="<?= e((string) $pmResource[$pmField]) ?>"><?php endforeach; ?>
<input type="hidden" name="rows[<?= e($pmRowKey) ?>][action]" value="<?= e($pmAction) ?>"><input type="hidden" name="rows[<?= e($pmRowKey) ?>][revision]" value="<?= e((string) ($pmResource['grant']['revision'] ?? '')) ?>">
<?php if ($pmAction === 'revoke'): ?><input type="hidden" name="rows[<?= e($pmRowKey) ?>][days]" value="0"><p class="pm-caption">Removes this access after you review and confirm.</p><?php else: ?><label class="form-label" for="pm-days-<?= e($pmRowKey) ?>">Access duration<span class="visually-hidden"> for <?= e((string) $pmResource['title']) ?> (<?= $pmResource['kind'] === 'page' ? 'page' : 'PDF' ?>)</span></label><select class="form-select" id="pm-days-<?= e($pmRowKey) ?>" name="rows[<?= e($pmRowKey) ?>][days]"><?php foreach ([0 => 'Until removed', 7 => '7 days', 30 => '30 days'] as $pmDays => $pmDuration): ?><option value="<?= $pmDays ?>"<?= (int) ($pmPicked['days'] ?? 0) === $pmDays ? ' selected' : '' ?>><?= e($pmDuration) ?></option><?php endforeach; ?></select><?php endif; ?>
<?php else: ?><p class="pm-caption">This item cannot be changed in the current publication.</p><?php endif; ?></li>
<?php endforeach; ?></ul>
</section>
<?php if ($pm['selection'] !== []): ?><details class="pm-panel"><summary>Selected changes on all pages (<?= count($pm['selection']) ?>)</summary><ul class="pm-list"><?php foreach ($pm['selection'] as $pmResource): ?><li class="pm-row"><?php if ($pmResource['issue'] !== null): ?><p class="text-warning-emphasis">This saved choice changed. Clear it and choose current content before reviewing.</p><?php endif; ?><p><?= e((string) $pmResource['title']) ?> · <?= e(match ($pmResource['action']) { 'restore' => 'Restore access', 'revoke' => 'Remove access', default => 'Add access' }) ?></p><button class="btn btn-outline-secondary" name="drop" value="<?= e($pmResource['key']) ?>" type="submit">Clear selection<span class="visually-hidden"> for <?= e((string) $pmResource['title']) ?> (<?= $pmResource['kind'] === 'page' ? 'page' : 'PDF' ?>)</span></button></li><?php endforeach; ?></ul></details><?php endif; ?>

<?php if ($pm['nextBefore'] !== null): ?><div class="pm-actions"><button class="btn btn-outline-primary" name="before" value="<?= e((string) $pm['nextBefore']) ?>">More content — keep choices</button></div><?php endif; ?>
<input type="hidden" name="browse_fallback" value="1">
</form>
</div>
