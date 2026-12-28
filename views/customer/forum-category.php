<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-category' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $category, $categoryFilters, $categoryPath] = $scope('authUser', 'canEdit', 'category', 'categoryFilters', 'categoryPath');
    [$categorySnapshot, $forumBackToWebsiteTools, $forumCategoriesUrl, $forumPath, $forumReportsUrl] = $scope('categorySnapshot', 'forumBackToWebsiteTools', 'forumCategoriesUrl', 'forumPath', 'forumReportsUrl');
    [$forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack, $forumWorkspaceBase, $forumWorkspaceDescription] = $scope('forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack', 'forumWorkspaceBase', 'forumWorkspaceDescription');
    [$forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected, $forumWorkspaceTab, $forumWorkspaceTabLabel] = $scope('forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected', 'forumWorkspaceTab', 'forumWorkspaceTabLabel');
    [$forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle, $forumWorkspaceTool, $forumWorkspaceTools] = $scope('forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle', 'forumWorkspaceTool', 'forumWorkspaceTools');
    [$hasMessage, $isolatedSiteNavigationSection, $message, $notice, $reloadRequired] = $scope('hasMessage', 'isolatedSiteNavigationSection', 'message', 'notice', 'reloadRequired');
    [$revision, $service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('revision', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $unsaved] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'unsaved');
    [$values, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('values', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$categoryFilters ??= \App\Services\ForumCategoryFilters::fromInput();
$categoryPath = $categoryFilters->categoryUrl((int) $service['id'], $category === null ? null : (int) $category['id']);
$forumCategoriesUrl = $categoryFilters->listUrl((int) $service['id']);
$forumWorkspaceTitle = $category === null ? 'Add category' : 'Edit category';
$forumWorkspaceDescription = 'Save private category details. Archiving and restoring are separate actions.';
$forumWorkspaceSection = 'categories';
$forumWorkspaceBack = ['href' => $forumCategoriesUrl, 'label' => 'Back to categories'];
?>
<?php $unsaved = $values['name'] !== ($category['name'] ?? '') || $values['description'] !== ($category['description'] ?? ''); ?>
<div class="site-workspace forum-workspace" data-forum-editor data-unsaved="<?= $unsaved ? 'true' : 'false' ?>" data-paused="<?= $reloadRequired ? 'true' : 'false' ?>" data-save-action="Save category">
    <?php require __DIR__ . '/partials/forum-workspace.php'; ?>

    <div class="alert alert-warning" role="alert" data-category-feedback<?= $notice === '' ? ' hidden' : '' ?>>
        <p class="mb-0" data-category-error><?= e($notice) ?></p>
        <a class="site-link mt-2" data-category-recovery href="<?= e($categoryPath) ?>" target="_blank" rel="noopener"<?= !$reloadRequired ? ' hidden' : '' ?>>Open a fresh copy in a new tab</a>
    </div>

    <?php if ($category !== null && $category['archived']): ?>
        <p><strong>Archived.</strong> You can still edit or restore this category.</p>
    <?php endif; ?>

    <form method="post" action="<?= e($categoryPath) ?>" class="card card-body d-grid gap-3 mb-4" data-forum-editor-fields>
        <?= csrf_input() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($category !== null): ?><input type="hidden" name="revision" value="<?= e($revision) ?>"><?php endif; ?>
        <?php if (isset($categorySnapshot)): ?><input type="hidden" name="category_identity" value="<?= e($categorySnapshot['identity']) ?>"><?php endif; ?>
        <div>
            <label class="form-label fw-semibold" for="forum-category-name">Category name</label>
            <input class="form-control" type="text" data-draft-field aria-describedby="forum-editor-status" id="forum-category-name" name="name" required maxlength="80" value="<?= e($values['name']) ?>">
        </div>
        <div>
            <label class="form-label fw-semibold" for="forum-category-description">Description (optional)</label>
            <textarea class="form-control" data-draft-field id="forum-category-description" name="description" rows="4" maxlength="400" aria-describedby="forum-category-description-help forum-editor-status"><?= e($values['description']) ?></textarea>
            <div class="form-text" id="forum-category-description-help">Explain what belongs in this category. Use up to 400 characters.</div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button class="btn btn-primary" type="submit"<?= $reloadRequired ? ' disabled' : '' ?>>Save category</button>
        </div>
        <p class="mb-0" id="forum-editor-status" role="status"><?= $unsaved ? 'Your category changes are not confirmed saved. Keep this page open while you review them.' : 'Choose Save category to keep edits. Nothing is published.' ?></p>
    </form>

    <?php if ($category !== null && $notice === ''): ?>
        <section class="card card-body" aria-labelledby="forum-category-status">
            <h2 class="h5" id="forum-category-status">Category status</h2>
            <?php if ($category['archived']): ?>
                <p>Restore this category to include it in your active topics.</p>
            <?php else: ?>
                <p>Archive this category when it is no longer needed. Its name and description stay saved.</p>
            <?php endif; ?>
            <form method="post" action="<?= e($categoryPath) ?>" data-category-state>
                <?= csrf_input() ?>
                <input type="hidden" name="revision" value="<?= (int) $category['revision'] ?>">
                <input type="hidden" name="action" value="<?= $category['archived'] ? 'restore' : 'archive' ?>">
                <button class="btn btn-outline-secondary" type="submit"><?= $category['archived'] ? 'Restore category' : 'Archive category' ?></button>
            </form>
        </section>
    <?php endif; ?>
    <?php if (isset($categorySnapshot)): ?>
        <script type="application/json" data-category-snapshot><?= json_encode($categorySnapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
        <script src="/assets/forum-category-save.js?v=category-inline-2" defer></script>
    <?php endif; ?>
    <script src="/assets/forum-editor.js?v=category-inline-1" defer></script>
</div>
