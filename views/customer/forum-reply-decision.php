<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-reply-decision' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$action, $authUser, $available, $before, $canEdit] = $scope('action', 'authUser', 'available', 'before', 'canEdit');
    [$category] = $scope('category');
    [$decision, $decisionCursorSeparator, $decisions, $forumBackToWebsiteTools, $forumCategoriesUrl] = $scope('decision', 'decisionCursorSeparator', 'decisions', 'forumBackToWebsiteTools', 'forumCategoriesUrl');
    [$forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack, $forumWorkspaceBase] = $scope('forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack', 'forumWorkspaceBase');
    [$forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected, $forumWorkspaceTab] = $scope('forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected', 'forumWorkspaceTab');
    [$forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle, $forumWorkspaceTool] = $scope('forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle', 'forumWorkspaceTool');
    [$forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection, $message, $moderationPath] = $scope('forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection', 'message', 'moderationPath');
    [$nextBefore, $notice, $paused, $posted, $reason] = $scope('nextBefore', 'notice', 'paused', 'posted', 'reason');
    [$repliesPath, $reply, $replyListPath, $replyOutsideFilter, $returnVisibility] = $scope('repliesPath', 'reply', 'replyListPath', 'replyOutsideFilter', 'returnVisibility');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $thread, $values] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'thread', 'values');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$replyListPath ??= $repliesPath;
$decisionCursorSeparator = str_contains($moderationPath, '?') ? '&' : '?';
?>
<div class="site-workspace forum-workspace" data-forum-decision data-unsaved="<?= $posted?'true':'false' ?>" data-paused="<?= $paused?'true':'false' ?>">
    <?php
    $forumWorkspaceTitle = 'Review reply visibility';
    $forumWorkspaceDescription = 'Review the saved reply and explain any change to its visibility in the private discussion.';
    $forumWorkspaceSection = 'threads';
    $forumWorkspaceBack = ['href'=>$replyListPath, 'label'=>'Back to private replies'];
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <?php if(!$available): ?><a class="site-link" href="<?= e('/services/'.(int)$service['id'].'/forum/threads/'.(int)$thread['id']) ?>">Back to saved thread</a><?php endif; ?>
    <?php if($notice!==''): ?><div class="alert alert-warning my-4" role="alert">
        <p><?= e($notice) ?></p><a class="site-link" href="<?= e($moderationPath) ?>" target="_blank" rel="noopener">Open a fresh copy in a new tab</a>
    </div><?php endif; ?>
    <?php if($available): ?>
        <section class="card card-body my-4" aria-labelledby="moderation-saved-reply">
            <h2 class="h5" id="moderation-saved-reply">Saved reply for review</h2>
            <dl class="row mb-3">
                <dt class="col-sm-4">Thread</dt><dd class="col-sm-8 text-break"><?= e($thread['title']) ?> · Thread #<?= (int)$thread['id'] ?></dd>
                <dt class="col-sm-4">Category</dt><dd class="col-sm-8 text-break"><?= e($category['name']) ?> · Category #<?= (int)$category['id'] ?></dd>
                <dt class="col-sm-4">Reply reference</dt><dd class="col-sm-8">Reply #<?= (int)$reply['id'] ?></dd>
                <dt class="col-sm-4">Recorded time</dt><dd class="col-sm-8"><?= e((string)$reply['created_at']) ?></dd>
            </dl>
            <p>Status: <strong><?= $reply['is_hidden']?'Hidden':'Visible' ?></strong></p>
            <p class="forum-description mb-0"><?= e($reply['body_text']) ?></p>
        </section>
        <?php if (!empty($replyOutsideFilter)): ?>
            <p>This reply no longer appears in the <?= $returnVisibility === 'hidden' ? 'Hidden replies' : 'Visible replies' ?> list.
                <a class="site-link" href="<?= e($repliesPath) ?>">Open all replies</a> to find it again.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if($available||$posted): ?>
        <form method="post" action="<?= e($moderationPath) ?>" class="card card-body my-4 d-grid gap-3">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="<?= e($action) ?>">
            <input type="hidden" name="revision" value="<?= e($values['revision']) ?>">
            <input type="hidden" name="thread_revision" value="<?= e($values['threadRevision']) ?>">
            <input type="hidden" name="category_revision" value="<?= e($values['categoryRevision']) ?>">
            <h2 class="h5"><?= $action==='restore'?'Restore this reply':'Hide this reply' ?></h2>
            <p><?= $action==='restore'?'Restoring shows the saved text in the private reply list again.':'Hiding removes its text from the private reply list. The saved text and decision history remain available here for owner review.' ?></p>
            <label for="forum-decision-reason" class="form-label">Decision reason</label>
            <textarea id="forum-decision-reason" class="form-control" name="reason" rows="4" required maxlength="500" aria-describedby="forum-decision-status"><?= e($reason) ?></textarea>
            <?php if(!$paused): ?><button class="btn btn-primary" style="min-height:44px" type="submit"><?= $action==='restore'?'Restore reply':'Hide reply' ?></button><?php endif; ?>
            <a class="site-link" href="<?= e($replyListPath) ?>">Cancel and return to replies</a>
            <p id="forum-decision-status" role="status"><?= $posted?'Your decision is not confirmed saved. Keep this page open while you review it.':'Review the saved reply and explain your decision before confirming.' ?></p>
        </form>
    <?php endif; ?>
    <?php if($available): ?>
        <h2 class="h4">Decision history</h2>
        <p>Newest decisions first. Times are shown as recorded. Original messages are not deleted.</p>
        <?php if($decisions===[]): ?><p>No saved decisions yet.</p><?php endif; ?>
        <ol class="list-unstyled d-grid gap-3" aria-label="Decision history">
            <?php foreach($decisions as $decision): ?><li class="card card-body">
                <p class="fw-semibold mb-1"><?= $decision['is_hidden']?'Hidden':'Restored' ?> · Website owner · <?= e($decision['created_at']) ?></p>
                <p class="small text-body-secondary mb-2">Decision version <?= (int)$decision['revision'] ?></p>
                <p class="forum-description mb-0"><?= e($decision['reason']) ?></p>
            </li><?php endforeach; ?>
        </ol>
        <?php if($before!==null||$nextBefore!==null): ?><nav aria-label="Decision pages">
            <?php if($before!==null): ?><a class="site-link" href="<?= e($moderationPath) ?>">Newest decisions</a><?php endif; ?>
            <?php if($nextBefore!==null): ?><a class="site-link" href="<?= e($moderationPath.$decisionCursorSeparator.'before='.(int)$nextBefore) ?>">Older decisions</a><?php endif; ?>
        </nav><?php endif; ?>
    <?php endif; ?>
    <script src="/assets/forum-reply.js?v=draft-continuity-20261225" defer></script>
</div>
