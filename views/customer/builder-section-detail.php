<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-section-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $basePath, $canEdit, $deleteOperationKey, $errors] = $scope('authUser', 'basePath', 'canEdit', 'deleteOperationKey', 'errors');
    [$hasMessage, $isolatedSiteNavigationSection, $message, $mode, $notice] = $scope('hasMessage', 'isolatedSiteNavigationSection', 'message', 'mode', 'notice');
    [$operationKey, $retained, $section, $sectionBack, $sectionBase] = $scope('operationKey', 'retained', 'section', 'sectionBack', 'sectionBase');
    [$sectionCurrent, $sectionDescription, $sectionError, $sectionField, $sectionOperationAction] = $scope('sectionCurrent', 'sectionDescription', 'sectionError', 'sectionField', 'sectionOperationAction');
    [$sectionOperationKey, $sectionPrimary, $sectionTitle, $service, $siteNavCurrentAttribute] = $scope('sectionOperationKey', 'sectionPrimary', 'sectionTitle', 'service', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('siteNavigationSection', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
$sectionTitle = $section['name'];
$sectionDescription = '';
$retained = $retained ?? [];
?>
<section class="site-workspace section-library">
<?php require __DIR__.'/partials/builder-sections-header.php'; ?>
<?php if (($mode??'')==='paused'): ?>
<section class="section-card"><h2>Keep your original library request</h2><p>The original request is retained. No new rename or delete request has been started.</p><?php if(($retained['action']??'')==='rename'): ?><h3 class="h6">Your retained section name</h3><p><?= e((string)($retained['name']??'')) ?></p><?php endif; ?><p>Currently observed library name: <strong><?= e($section['name']) ?></strong>. This current view does not replace the revision captured by your request.</p></section>
<div class="section-actions"><?php if(preg_match('/^[a-f0-9]{64}$/D',(string)($retained['operation_key']??''))): ?><a class="section-link" target="_blank" rel="noopener noreferrer" href="<?= e($basePath.'/receipts/'.$retained['operation_key']) ?>">Check this request’s receipt</a><?php endif; ?><a class="section-link" target="_blank" rel="noopener noreferrer" href="<?= e($basePath.'/'.(int)$section['id']) ?>">Compare the fresh library entry</a></div>
<form method="post" action="<?= e($basePath.'/'.(int)$section['id']) ?>" class="section-form"><?= csrf_input() ?><?php foreach(['action','revision','operation_key'] as $sectionField): ?><input type="hidden" name="<?= e($sectionField) ?>" value="<?= e((string)($retained[$sectionField]??'')) ?>"><?php endforeach; ?><?php if(($retained['action']??'')==='rename'): ?><input type="hidden" name="name" value="<?= e((string)($retained['name']??'')) ?>"><?php endif; ?><label class="section-confirm"><input type="checkbox" name="confirm" value="1" required> I checked the receipt and want to retry this original library request.</label><button class="btn btn-outline-primary">Retry original library request</button></form>
<?php elseif (isset($section['destinations'])): ?>
    <?php require __DIR__ . '/partials/builder-section-destinations.php'; ?>
<?php else: ?>
<p class="section-muted">
    From <strong><?= e($section['sourceTitle']) ?></strong> · Section <?= (int) $section['sourcePosition'] + 1 ?> · Saved revision <?= (int) $section['sourceRevisionNumber'] ?>
</p>
<?php if (($section['available'] ?? true) !== false):
    $cue = $section['cue'];
    $previewPath = $basePath . '/' . (int) $section['id'] . '/preview?' . http_build_query(['revision' => $section['revision']]);
?>
    <div class="section-review">
        <?php require __DIR__ . '/partials/builder-section-preview.php'; ?>
        <section class="section-card section-reuse">
            <h2>Use this section in a page</h2>
            <p>Choose a page to see how this section fits. Adjust its position before you add it.</p>
            <div class="section-actions">
                <a class="btn btn-primary" href="<?= e($basePath . '/' . (int) $section['id'] . '?place=' . $section['revision'] . '#choose-page') ?>">
                    Choose a page
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10h14m-6-6 6 6-6 6"/></svg>
                </a>
                <a class="section-link" href="<?= e($sectionBack . '/pages/create#design-use-' . (int) $section['id'] . '-' . $section['revision'] . '-0') ?>">Start a new page</a>
            </div>
            <p class="section-muted">Each copy is independent. You decide when to save and publish.</p>
            <noscript><p>Reviewing a copy in the visual editor requires JavaScript. You can still browse pages and manage the library.</p></noscript>
            <?php if (!empty($section['recentPages'])): ?>
                <nav class="section-recent" aria-label="Open a recent page in Builder">
                    <strong>Open a recent page without adding a copy</strong>
                    <?php foreach ($section['recentPages'] as $destination): ?>
                        <a class="section-link" href="<?= e($sectionBack . '/pages/' . (int) $destination['id']) ?>">
                            Open <?= e($destination['title']) ?> <span aria-hidden="true">→</span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <details class="section-manual">
                <summary>Already editing a page?</summary>
                <p>Keep your draft open. Choose <strong>Add block → My sections</strong> in that tab, find
                    <strong><?= e($section['name']) ?></strong> and select <strong>Insert section into draft</strong>.</p>
            </details>
        </section>
    </div>
<?php else: ?>
    <section class="section-card" role="alert">
        <h2>Preview and insertion are unavailable</h2>
        <p><?= e((string) ($section['availabilityNotice'] ?? 'This section’s images or saved content could not be verified.')) ?></p>
        <p>You can still rename or remove this library entry. Existing copies in pages stay unchanged.</p>
    </section>
<?php endif; ?>
<details class="section-panel"<?= ($retained['action']??'')==='rename'?' open':'' ?>><summary>Rename this library entry</summary><form method="post" action="<?= e($basePath.'/'.(int)$section['id']) ?>" class="section-form"><?= csrf_input() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="revision" value="<?= e((string)($retained['revision']??$section['revision'])) ?>"><input type="hidden" name="operation_key" value="<?= e((string)(($retained['action']??'')==='rename'?($retained['operation_key']??$operationKey):$operationKey)) ?>"><label for="section-name">Section name</label><input class="form-control" id="section-name" name="name" required aria-describedby="section-name-help"<?= ($mode??'')==='validation'?' aria-invalid="true"':'' ?> value="<?= e((string)($retained['name']??$section['name'])) ?>"><p class="section-muted" id="section-name-help">Use 1 to 100 characters. Editing this name keeps the originally reviewed revision and request.</p><button class="btn btn-primary">Save section name</button></form><?php $sectionOperationKey=(string)(($retained['action']??'')==='rename'?($retained['operation_key']??$operationKey):$operationKey);$sectionOperationAction='rename';require __DIR__.'/partials/builder-section-operation-help.php'; ?></details>
<details class="section-panel section-delete"<?= ($retained['action']??'')==='delete'?' open':'' ?>><summary>Delete this library entry</summary><p>Remove <strong><?= e($section['name']) ?></strong> from My sections. Existing copies in pages and saved page revisions are not deleted.</p><form method="post" action="<?= e($basePath.'/'.(int)$section['id']) ?>" class="section-form"><?= csrf_input() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="revision" value="<?= e((string)($retained['revision']??$section['revision'])) ?>"><input type="hidden" name="operation_key" value="<?= e((string)(($retained['action']??'')==='delete'?($retained['operation_key']??$operationKey):($deleteOperationKey??$operationKey))) ?>"><label class="section-confirm"><input type="checkbox" name="confirm" value="1" required> I want to delete this library entry. Page copies stay unchanged.</label><button class="btn btn-outline-danger">Delete library entry</button></form><?php $sectionOperationKey=(string)(($retained['action']??'')==='delete'?($retained['operation_key']??$operationKey):($deleteOperationKey??$operationKey));$sectionOperationAction='delete';require __DIR__.'/partials/builder-section-operation-help.php'; ?></details>
<?php endif; ?>
</section>
