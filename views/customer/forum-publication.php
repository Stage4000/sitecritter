<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-publication' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $canPrepare, $canPublish] = $scope('authUser', 'before', 'canEdit', 'canPrepare', 'canPublish');
    [$candidate, $candidates, $entry, $expectedRevision, $forumBackToWebsiteTools] = $scope('candidate', 'candidates', 'entry', 'expectedRevision', 'forumBackToWebsiteTools');
    [$forumCategoriesUrl, $forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack] = $scope('forumCategoriesUrl', 'forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack');
    [$forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected] = $scope('forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected');
    [$forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle] = $scope('forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle');
    [$forumWorkspaceTool, $forumWorkspaceTools, $freshSelectionUrl, $hasMessage, $isolatedSiteNavigationSection] = $scope('forumWorkspaceTool', 'forumWorkspaceTools', 'freshSelectionUrl', 'hasMessage', 'isolatedSiteNavigationSection');
    [$message, $nextBefore, $notice, $publicUrl, $publication] = $scope('message', 'nextBefore', 'notice', 'publicUrl', 'publication');
    [$publicationPath, $publicationPaused, $publicationPausedReason, $search, $selectedId] = $scope('publicationPath', 'publicationPaused', 'publicationPausedReason', 'search', 'selectedId');
    [$selectedIds, $selection, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('selectedIds', 'selection', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$canPrepare = $canPrepare ?? false;
$selectedIds ??= [];
$publication ??= null;
$selection ??= [];
$candidates ??= [];
$nextBefore ??= null;
$canPublish ??= false;
$publicationPausedReason ??= null;
?>
<div class="site-workspace forum-workspace forum-publication">
    <link rel="stylesheet" href="/assets/forum-publication.css?v=review-layout-20261225">
    <?php if ($canPrepare): ?>
        <?php
        $forumWorkspaceTitle = 'Public discussions';
        $forumWorkspaceDescription = 'Choose which saved opening messages visitors can read, then review a separate public copy.';
        $forumWorkspaceSection = 'publication';
        $forumWorkspaceBack = ['href'=>'/services/' . (int) $service['id'] . '/forum', 'label'=>'Back to Forum'];
        require __DIR__ . '/partials/forum-workspace.php';
        ?>
    <?php else: ?>
        <header class="site-module-header"><div><p class="site-module-eyebrow">Forum · <?= e($website['name']) ?></p><h1>Public discussions</h1><p class="site-module-description">Manage the saved public copy for this website.</p></div></header>
        <p><a class="site-link" href="/services/<?= (int) $service['id'] ?>">Back to website overview</a></p>
    <?php endif; ?>

    <?php if ($notice !== ''): ?><section class="alert alert-warning" role="alert"><p><?= e($notice) ?></p><?php if ($publicationPaused): ?><a class="site-link" href="<?= e($freshSelectionUrl) ?>" target="_blank" rel="noopener noreferrer">Open a fresh selection copy (new tab)</a><?php endif; ?></section><?php endif; ?>
    <?php if ($publicationPausedReason !== null): ?><p class="alert alert-warning" role="status"><?= e($publicationPausedReason) ?></p><?php endif; ?>

    <section class="card card-body mb-4" aria-labelledby="publication-saved-heading">
        <h2 class="h5" id="publication-saved-heading">Current public copy</h2>
        <?php if ($publication !== null && $publication['state'] === 'published'): ?>
            <p><strong><?= $canPublish ? 'Published' : 'Published copy saved; public reading is currently unavailable' ?></strong></p>
            <p class="forum-publication-url"><a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($publicUrl) ?></a></p>
            <p class="text-muted">A reviewed replacement updates this copy. Withdrawing removes visitor access. Private edits stay private until you publish again.</p>
            <details class="forum-opening-message">
                <summary>Withdraw public discussions</summary>
                <form method="post" action="<?= e($publicationPath) ?>" class="d-grid gap-3">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="withdraw">
                    <input type="hidden" name="expected_revision" value="<?= (int) $publication['revision'] ?>">
                    <label class="forum-publication-choice"><input type="checkbox" name="confirm_withdraw" value="1" required><span>Remove this public copy from visitor access. Keep all private Forum records.</span></label>
                    <div><button class="btn btn-outline-danger" type="submit">Withdraw public discussions</button></div>
                </form>
            </details>
        <?php elseif ($publication !== null && $publication['state'] === 'withdrawn'): ?>
            <p class="mb-0">Withdrawn. The public address no longer shows these discussions. Private Forum records remain available.</p>
        <?php else: ?>
            <p class="mb-0">No public copy has been published. Choosing threads and opening a private preview do not make them public.</p>
        <?php endif; ?>
    </section>

    <?php if ($canPrepare): ?>
    <section aria-labelledby="publication-selection-heading">
        <h2 class="h4" id="publication-selection-heading">Choose opening messages</h2>
        <p>Share up to 50 saved threads, including their category name and description, title and opening message. Replies, reports and author information stay private.</p>
        <form method="post" action="<?= e($publicationPath) ?>" class="forum-publication-selection">
            <?= csrf_input() ?>
            <input type="hidden" name="expected_revision" value="<?= (int) $expectedRevision ?>">
            <?php if ($before !== null): ?><input type="hidden" name="before" value="<?= (int) $before ?>"><?php endif; ?>
            <?php if ($nextBefore !== null): ?><input type="hidden" name="next_before" value="<?= (int) $nextBefore ?>"><?php endif; ?>
            <?php foreach ($selectedIds as $selectedId): ?><input type="hidden" name="selected[]" value="<?= (int) $selectedId ?>"><?php endforeach; ?>
            <div class="site-filter-toolbar">
                <div class="site-filter-field"><label for="publication-search">Find thread titles</label><input class="form-control" type="search" id="publication-search" name="q" maxlength="120" value="<?= e($search) ?>"></div>
                <button class="btn btn-outline-primary" name="action" value="browse" type="submit">Search threads</button>
            </div>
            <p class="forum-publication-selected-count"><strong><?= count($selectedIds) ?> of 50 selected</strong> · Choices stay selected when you search or browse older threads.</p>
            <?php if ($candidates === []): ?>
                <div class="site-empty-state">
                    <?php if ($search === '' && $before === null): ?>
                        <h3 class="h5">No threads in active categories</h3>
                        <p>Open the private Forum to start a thread in an active category or restore an archived category. Nothing is shared unless you publish a copy here.</p>
                        <a class="site-link" href="/services/<?= (int) $service['id'] ?>/forum">Open private Forum</a>
                    <?php else: ?>
                        <h3 class="h5">No threads in this view</h3>
                        <p class="mb-0">Try another title or clear the search and choose Search threads to return to the newest threads.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <ul class="list-unstyled d-grid gap-3">
                <?php foreach ($candidates as $candidate): ?>
                    <li class="card card-body">
                        <input type="hidden" name="visible[]" value="<?= (int) $candidate['id'] ?>">
                        <label class="forum-publication-choice"><input type="checkbox" name="checked[]" value="<?= (int) $candidate['id'] ?>"<?= in_array((int) $candidate['id'], $selectedIds, true) ? ' checked' : '' ?>><span><strong><?= e($candidate['title']) ?></strong><span class="d-block text-muted small"><?= e($candidate['categoryName']) ?><?= !empty($candidate['locked']) ? ' · Locked thread' : '' ?></span></span></label>
                    </li>
                <?php endforeach; ?>
            </ul>
            <nav class="forum-publication-pages" aria-label="Publication thread choices">
                <?php if ($before !== null): ?><button type="submit" class="btn btn-outline-secondary" name="action" value="newest">Newest threads</button><?php endif; ?>
                <?php if ($nextBefore !== null): ?><button type="submit" class="btn btn-outline-secondary" name="action" value="older">Older threads</button><?php endif; ?>
            </nav>
            <?php if ($selection !== []): ?>
                <details class="forum-opening-message"><summary>Review or remove selected titles (<?= count($selectedIds) ?>)</summary><p>Mark titles to remove, then search, browse or review to apply the changes. The current public copy stays unchanged.</p><ul class="list-unstyled">
                    <?php foreach ($selection as $entry): ?><li class="mb-3"><label class="forum-publication-choice"><input type="checkbox" name="remove[]" value="<?= (int) $entry['id'] ?>"><span>Remove <?= e($entry['title']) ?><?php if (empty($entry['eligible'])): ?> <strong class="d-block"><?= e($entry['issue'] ?? 'Not eligible for publication') ?></strong><?php endif; ?></span></label></li><?php endforeach; ?>
                </ul><button class="btn btn-outline-secondary" type="submit" name="action" value="clear">Clear selection</button></details>
            <?php endif; ?>
            <div class="forum-publication-next"><button class="btn btn-primary" type="submit" name="action" value="review"<?= $publicationPaused || ($candidates === [] && $selectedIds === []) ? ' disabled' : '' ?>>Review public copy</button><p class="text-muted small mb-0">Nothing is published until you review the exact content and confirm publishing.</p></div>
        </form>
    </section>
    <?php endif; ?>
</div>
