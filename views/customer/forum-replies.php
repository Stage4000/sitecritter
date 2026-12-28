<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-replies' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $available, $before, $body, $canEdit] = $scope('authUser', 'available', 'before', 'body', 'canEdit');
    [$category, $createKey, $filter, $forumBackToWebsiteTools, $forumCategoriesUrl] = $scope('category', 'createKey', 'filter', 'forumBackToWebsiteTools', 'forumCategoriesUrl');
    [$forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction, $forumWorkspaceBack, $forumWorkspaceBase] = $scope('forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction', 'forumWorkspaceBack', 'forumWorkspaceBase');
    [$forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection, $forumWorkspaceSelected, $forumWorkspaceTab] = $scope('forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection', 'forumWorkspaceSelected', 'forumWorkspaceTab');
    [$forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs, $forumWorkspaceTitle, $forumWorkspaceTool] = $scope('forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs', 'forumWorkspaceTitle', 'forumWorkspaceTool');
    [$forumWorkspaceTools, $hasMessage, $isolatedSiteNavigationSection, $label, $message] = $scope('forumWorkspaceTools', 'hasMessage', 'isolatedSiteNavigationSection', 'label', 'message');
    [$nextBefore, $notice, $paused, $posted, $replies] = $scope('nextBefore', 'notice', 'paused', 'posted', 'replies');
    [$repliesPath, $reply, $replyReviewContext, $service, $siteNavCurrentAttribute] = $scope('repliesPath', 'reply', 'replyReviewContext', 'service', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $thread, $visibility, $website, $workspaceArticleIndex] = $scope('siteNavigationSection', 'thread', 'visibility', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php $visibility ??= 'all'; ?>
<div class="site-workspace forum-workspace" data-forum-reply data-unsaved="<?= $posted ? 'true' : 'false' ?>" data-paused="<?= $paused ? 'true' : 'false' ?>">
    <?php
    $forumWorkspaceTitle = 'Private replies';
    $forumWorkspaceDescription = 'Owner discussion for ' . $thread['title'] . '. Replies stay private to this website workspace.';
    $forumWorkspaceSection = 'threads';
    $forumWorkspaceBack = ['href'=>substr($repliesPath, 0, -8), 'label'=>'Back to thread'];
    $forumWorkspaceAction = $available && !$thread['locked'] && !$category['archived']
        ? ['href'=>'#add-private-reply', 'label'=>'Add reply'] : null;
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <details class="forum-opening-message">
        <summary>Opening message</summary>
    <section class="card card-body my-4" aria-labelledby="reply-opening">
        <h2 class="h5" id="reply-opening">Opening message</h2>
        <p class="forum-description mb-0"><?= e($thread['body']) ?></p>
    </section>
    </details>
    <?php if ($notice !== ''): ?>
        <div class="alert alert-warning" role="alert">
            <p><?= e($notice) ?></p>
            <a class="site-link" href="<?= e($repliesPath) ?>" target="_blank" rel="noopener">Open a fresh copy in a new tab</a>
        </div>
    <?php endif; ?>
    <?php if ($available): ?>
        <nav class="site-module-tabs forum-reply-filters" aria-label="Reply visibility">
            <?php foreach (['all' => 'All replies', 'visible' => 'Visible replies', 'hidden' => 'Hidden replies'] as $filter => $label): ?>
                <a class="site-link" href="<?= e($repliesPath . ($filter === 'all' ? '' : '?visibility=' . $filter)) ?>"<?= $visibility === $filter ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
        <h2 class="h4">Saved replies</h2>
        <p>Newest replies first. Times are shown as recorded.</p>
        <?php if ($replies === []): ?><p><?= $before !== null ? 'No older replies in this view.' : ($visibility === 'hidden' ? 'No hidden replies.' : ($visibility === 'visible' ? 'No visible replies.' : 'No replies yet.')) ?></p><?php endif; ?>
        <ol class="list-unstyled d-grid gap-3" aria-label="Saved replies">
            <?php foreach ($replies as $reply): ?>
                <li class="card card-body">
                    <p class="fw-semibold">Website owner · <?= e($reply['created_at']) ?></p>
                    <?php if (!empty($reply['is_hidden'])): ?><p>Hidden reply. The saved text is retained for owner review.</p>
                    <?php else: ?><p class="forum-description mb-0"><?= e($reply['body_text']) ?></p><?php endif; ?>
                    <?php $replyReviewContext = http_build_query(['reply_before'=>$before,
                        'visibility'=>$visibility === 'all' ? null : $visibility]); ?>
                    <a class="site-link mt-3" href="<?= e($repliesPath . '/' . (int)$reply['id'] . '/moderation'
                        . ($replyReviewContext === '' ? '' : '?' . $replyReviewContext)) ?>">Review reply visibility</a>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($before !== null || $nextBefore !== null): ?>
            <nav aria-label="Reply pages">
                <?php if ($before !== null): ?><a class="site-link" href="<?= e($repliesPath . ($visibility === 'all' ? '' : '?visibility=' . $visibility)) ?>">Newest replies</a><?php endif; ?>
                <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($repliesPath . '?before=' . (int) $nextBefore . ($visibility === 'all' ? '' : '&visibility=' . $visibility)) ?>">Older replies</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($thread['locked'] || $category['archived']): ?>
        <div class="mb-3" data-reply-pause-guidance>
            <?php if ($thread['locked'] && $category['archived']): ?>
                <p class="mb-1">New replies are paused because this thread is locked and its category is archived.</p>
                <p class="mb-0">Move the thread to an active category or restore its category first. Then unlock the thread.</p>
            <?php elseif ($thread['locked']): ?>
                <p class="mb-1">New replies are paused because this thread is locked.</p>
                <p class="mb-0">Go back to the thread to unlock it before adding a reply.</p>
            <?php else: ?>
                <p class="mb-1">New replies are paused because this category is archived.</p>
                <p class="mb-0">Move the thread to an active category or restore its category before adding a reply.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if (($available && !$thread['locked'] && !$category['archived']) || $posted): ?>
        <form method="post" action="<?= e($repliesPath) ?>" class="card card-body my-4 d-grid gap-3">
            <?= csrf_input() ?>
            <input type="hidden" name="create_key" value="<?= e($createKey) ?>">
            <input type="hidden" name="thread_revision" value="<?= (int) $thread['revision'] ?>">
            <input type="hidden" name="category_revision" value="<?= (int) $category['revision'] ?>">
            <h2 class="h5" id="add-private-reply" tabindex="-1">Add a private reply</h2>
            <label class="form-label" for="forum-reply-body">Reply</label>
            <textarea class="form-control" id="forum-reply-body" name="body" rows="6" required maxlength="6000" aria-describedby="forum-reply-status"><?= e($body) ?></textarea>
            <button class="btn btn-outline-primary" style="min-height:44px" type="button" data-reply-preview aria-controls="forum-reply-preview" aria-expanded="false" hidden>Preview reply</button>
            <section id="forum-reply-preview" class="border rounded p-3" aria-labelledby="forum-reply-preview-heading" hidden>
                <h3 class="h5" id="forum-reply-preview-heading" tabindex="-1">Reply preview</h3>
                <p>This is a private preview of your text. It has not been saved or published.</p>
                <p class="forum-description" data-reply-preview-text></p>
                <button class="btn btn-outline-primary" style="min-height:44px" type="button" data-reply-edit>Return to reply</button>
            </section>
            <?php if (!$paused && !$thread['locked'] && !$category['archived']): ?>
                <button class="btn btn-primary" style="min-height:44px" type="submit">Save reply</button>
            <?php endif; ?>
            <p id="forum-reply-status" role="status"><?= $posted ? 'Your reply is not confirmed saved. Keep this page open while you review it.' : 'Save to keep this reply. Nothing is published.' ?></p>
        </form>
    <?php endif; ?>
    <script src="/assets/forum-reply.js?v=draft-continuity-20261225" defer></script>
</div>
