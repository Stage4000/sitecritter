<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-thread' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $category, $categoryPath, $followupActionPath] = $scope('authUser', 'canEdit', 'category', 'categoryPath', 'followupActionPath');
    [$followupReturnQuery, $forumBackToWebsiteTools, $forumCategoriesUrl, $forumPath, $forumReportsUrl] = $scope('followupReturnQuery', 'forumBackToWebsiteTools', 'forumCategoriesUrl', 'forumPath', 'forumReportsUrl');
    [$forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack, $forumWorkspaceBase, $forumWorkspaceDescription] = $scope('forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack', 'forumWorkspaceBase', 'forumWorkspaceDescription');
    [$forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected, $forumWorkspaceTab, $forumWorkspaceTabLabel] = $scope('forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected', 'forumWorkspaceTab', 'forumWorkspaceTabLabel');
    [$forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle, $forumWorkspaceTool, $forumWorkspaceTools] = $scope('forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle', 'forumWorkspaceTool', 'forumWorkspaceTools');
    [$hasMessage, $isolatedSiteNavigationSection, $message, $notice, $reloadRequired] = $scope('hasMessage', 'isolatedSiteNavigationSection', 'message', 'notice', 'reloadRequired');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $thread, $threadPath] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'thread', 'threadPath');
    [$threadResultsPath, $unsaved, $values, $website, $workspaceArticleIndex] = $scope('threadResultsPath', 'unsaved', 'values', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$categoryPath = $forumPath . '/threads?category=' . (int) $category['id'];
$threadPath = $thread === null
    ? $forumPath . '/categories/' . (int) $category['id'] . '/threads/new'
    : $forumPath . '/threads/' . (int) $thread['id'];
?>
<?php $unsaved = $values['title'] !== ($thread['title'] ?? '') || $values['body'] !== ($thread['body'] ?? ''); ?>
<div class="site-workspace forum-workspace" data-forum-thread data-unsaved="<?= $unsaved ? 'true' : 'false' ?>" data-paused="<?= $reloadRequired || $category['archived'] ? 'true' : 'false' ?>">
    <?php
    $forumWorkspaceTitle = $thread === null ? 'Start a thread' : $thread['title'];
    $forumWorkspaceDescription = $thread === null ? 'Start a private discussion in ' . $category['name'] . '.' : 'Read the saved discussion, reply, or manage this thread.';
    $forumWorkspaceSection = 'threads';
    $forumWorkspaceBack = ['href'=>$threadResultsPath ?? $categoryPath, 'label'=>isset($threadResultsPath) ? 'Back to thread results' : 'Back to category threads'];
    $forumWorkspaceAction = $thread !== null && $notice === '' ? ['href'=>$threadPath . '/replies', 'label'=>'Private replies'] : null;
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <p>Category <a href="<?= e($categoryPath) ?>"><?= e($category['name']) ?></a><?php if ($thread !== null && $thread['locked']): ?> <span class="badge text-bg-secondary">Locked</span><?php endif; ?></p>
    <?php if ($notice !== ''): ?>
        <div class="alert alert-warning" role="alert">
            <p class="mb-0"><?= e($notice) ?></p>
            <?php if ($reloadRequired): ?><a class="site-link mt-2" href="<?= e($threadPath) ?>" target="_blank" rel="noopener">Open a fresh copy in a new tab</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($thread !== null): ?>
        <section class="card card-body mb-4" aria-labelledby="forum-saved-thread">
            <h2 class="h5" id="forum-saved-thread">Saved message</h2>
            <p class="forum-description mb-0"><?= e($thread['body']) ?></p>
        </section>
    <?php endif; ?>

    <?php if ($category['archived']): ?>
        <p>This category is archived.<?php if ($thread !== null): ?> Move the thread to an active category to edit it.<?php endif; ?></p>
    <?php endif; ?>
    <?php if (!$category['archived'] || $values['title'] !== ($thread['title'] ?? '') || $values['body'] !== ($thread['body'] ?? '')): ?>
        <?php if ($thread !== null): ?><details class="forum-edit-panel"<?= $unsaved || $reloadRequired ? ' open' : '' ?>>
            <summary>Edit thread</summary><?php endif; ?>
        <form method="post" action="<?= e($threadPath) ?>" data-thread-editor class="card card-body d-grid gap-3 mb-4">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="category_revision" value="<?= e($values['categoryRevision']) ?>">
            <?php if ($thread === null): ?>
                <input type="hidden" name="create_key" value="<?= e($values['createKey']) ?>">
            <?php else: ?>
                <input type="hidden" name="thread_revision" value="<?= e($values['threadRevision']) ?>">
                <h2 class="h5 mb-0">Edit thread</h2>
            <?php endif; ?>
            <div>
                <label class="form-label fw-semibold" for="forum-thread-title">Title</label>
                <input class="form-control" id="forum-thread-title" aria-describedby="forum-thread-save-status" name="title" maxlength="120" required value="<?= e($values['title']) ?>">
            </div>
            <div>
                <label class="form-label fw-semibold" for="forum-thread-body">Message</label>
                <textarea class="form-control" id="forum-thread-body" name="body" rows="8" maxlength="6000" required aria-describedby="forum-thread-body-help forum-thread-save-status"><?= e($values['body']) ?></textarea>
                <div class="form-text" id="forum-thread-body-help">Use up to 6,000 characters. Text stays private in this workspace.</div>
            </div>
            <div>
                <button class="btn btn-primary" type="submit"<?= $reloadRequired || $category['archived'] ? ' disabled' : '' ?>>Save thread</button>
            </div>
            <p class="mb-0" id="forum-thread-save-status" role="status"><?= $unsaved ? 'Your thread changes are not confirmed saved. Keep this page open while you review them.' : 'Choose Save thread to keep edits. Nothing is published.' ?></p>
        </form>
        <?php if ($thread !== null): ?></details><?php endif; ?>
    <?php endif; ?>

    <?php if ($thread !== null && array_key_exists('followupComplete',$thread)): ?>
        <section class="card card-body mb-4" aria-labelledby="forum-followup-heading">
            <h2 class="h5" id="forum-followup-heading">Thread follow-up</h2>
            <p><strong><?= $thread['followupComplete'] ? 'Follow-up done' : 'Needs follow-up' ?></strong></p>
            <p class="small">Only your team sees this status. It does not lock the thread, change replies, save unsaved edits, or publish content.</p>
            <?php if (!$category['archived'] && !$reloadRequired && $notice === ''): ?>
                <?php $followupActionPath=$threadPath . (!empty($followupReturnQuery) ? '?' . $followupReturnQuery : ''); ?>
                <form method="post" action="<?= e($followupActionPath) ?>">
                    <?= csrf_input() ?>
                    <input type="hidden" name="thread_revision" value="<?= (int) $thread['revision'] ?>">
                    <input type="hidden" name="category_revision" value="<?= (int) $category['revision'] ?>">
                    <input type="hidden" name="followup_revision" value="<?= (int) $thread['followupRevision'] ?>">
                    <button class="btn btn-outline-primary" style="min-height:44px" type="submit" name="action"
                            value="<?= $thread['followupComplete'] ? 'reopen-followup' : 'finish-followup' ?>">
                        <?= $thread['followupComplete'] ? 'Mark as needing follow-up' : 'Mark follow-up done' ?>
                    </button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($thread !== null && $notice === ''): ?>
        <section class="card card-body mb-4" aria-labelledby="forum-thread-settings">
            <h2 class="h5" id="forum-thread-settings">Thread actions</h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a class="site-link" href="<?= e($threadPath) ?>?view=versions" target="_blank" rel="noopener">Saved opening-message versions (new tab)</a>
                <a class="site-link" href="<?= e($threadPath) ?>/move">Move to another category</a>
                <a class="site-link" href="<?= e($threadPath) ?>/report">Report thread</a>
                <?php if (!$category['archived']): ?>
                    <form method="post" action="<?= e($threadPath) ?>" class="m-0">
                        <?= csrf_input() ?>
                        <input type="hidden" name="thread_revision" value="<?= (int) $thread['revision'] ?>">
                        <input type="hidden" name="category_revision" value="<?= (int) $category['revision'] ?>">
                        <input type="hidden" name="action" value="<?= $thread['locked'] ? 'unlock' : 'lock' ?>">
                        <button class="btn btn-outline-secondary" type="submit"><?= $thread['locked'] ? 'Unlock thread' : 'Lock thread' ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
    <script src="/assets/forum-thread.js" defer></script>
</div>
