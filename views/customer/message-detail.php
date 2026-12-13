<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/message-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$alertAttention, $archiveView, $authUser, $before, $canChangeInbox] = $scope('alertAttention', 'archiveView', 'authUser', 'before', 'canChangeInbox');
    [$canEdit, $canExportMessages, $delivery_settings, $emailAlertFailedBeforeSending, $message] = $scope('canEdit', 'canExportMessages', 'delivery_settings', 'emailAlertFailedBeforeSending', 'message');
    [$messageArchiveView, $messageCanCall, $messageCanReplyByEmail, $messageDates, $messageDialNumber] = $scope('messageArchiveView', 'messageCanCall', 'messageCanReplyByEmail', 'messageDates', 'messageDialNumber');
    [$messageEmailState, $messageIsArchived, $messageIsReviewed, $messageListQuery, $messageListSuffix] = $scope('messageEmailState', 'messageIsArchived', 'messageIsReviewed', 'messageListQuery', 'messageListSuffix');
    [$messageMatchesList, $messageNotice, $messagePhone, $messageReplyAddress, $messageReturnAnchor] = $scope('messageMatchesList', 'messageNotice', 'messagePhone', 'messageReplyAddress', 'messageReturnAnchor');
    [$messageReview, $messageSearch, $messageSourcePage, $messageWorkspacePath, $newerMessageId] = $scope('messageReview', 'messageSearch', 'messageSourcePage', 'messageWorkspacePath', 'newerMessageId');
    [$olderMessageId, $samePageQuery, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('olderMessageId', 'samePageQuery', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$messageWorkspacePath = '/services/' . (string)$service['id'] . '/forms';
$messageSearch = $messageSearch ?? '';
$messageSourcePage = $messageSourcePage ?? null;
$messageDates = $messageDates ?? null;
$messageIsArchived = !empty($message['inbox_archived_at']);
$messageIsReviewed = !empty($message['inbox_reviewed_at']);
$messageReview = $messageReview ?? '';
$messageReplyAddress = (string)($message['submitted_email'] ?? '');
$messageCanReplyByEmail = filter_var($messageReplyAddress, FILTER_VALIDATE_EMAIL) !== false;
$messagePhone = trim((string)($message['submitted_phone'] ?? ''));
$messageDialNumber = preg_match('/^\+?[0-9() .-]{1,40}$/D', $messagePhone) === 1
    ? str_replace(['(', ')', ' ', '.', '-'], '', $messagePhone) : '';
$messageCanCall = ($canChangeInbox ?? false)
    && preg_match('/^(?:\+[1-9][0-9]{7,14}|[0-9]{10,15})$/D', $messageDialNumber) === 1;
$messageArchiveView = !empty($archiveView);
$messageEmailState = (string)($message['email_state'] ?? 'not_recorded');
$emailAlertFailedBeforeSending = $messageEmailState === 'failed_preflight';
$messageListQuery = http_build_query(['view'=>$messageArchiveView ? 'archived' : null, 'before'=>$before,
    'alerts'=>!empty($alertAttention) ? 'attention' : null, 'q'=>$messageSearch === '' ? null : $messageSearch, 'source_page'=>$messageSourcePage, 'received_from'=>$messageDates?->from, 'received_through'=>$messageDates?->through, 'review'=>$messageReview ?: null]);
$messageListSuffix = $messageListQuery !== '' ? '?' . $messageListQuery : '';
// Do not target the row when a move or alert-state change excluded it from these results.
$messageMatchesList = $messageSearch === '' && $messageIsArchived === $messageArchiveView
    && ($messageReview === '' || ($messageReview === 'reviewed') === $messageIsReviewed)
    && (empty($alertAttention) || (bool) ($message['email_needs_attention'] ?? in_array($messageEmailState, ['failed_preflight', 'unknown', 'queue_stopped', 'queue_delayed'], true)))
    && ($before === null || (int)$message['id'] < $before)
    && ($messageSourcePage === null || (int)($message['recorded_page_id'] ?? 0) === $messageSourcePage)
    && ($messageDates?->includes((string)$message['created_at']) ?? true);
$messageReturnAnchor = $messageMatchesList ? '#website-message-' . (int)$message['id'] : '';
?>
<div class="site-workspace site-messages">
    <header class="site-module-header">
        <div><p class="site-module-eyebrow"><?= e($website['name']) ?></p><h1>Message from <?= e($message['submitted_name']) ?></h1></div>
        <a class="btn btn-outline-secondary" href="<?= e($messageWorkspacePath . $messageListSuffix . $messageReturnAnchor) ?>"><?= $messageArchiveView ? 'Back to archive' : 'Back to messages' ?></a>
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <article class="site-message-reader">
        <p class="site-message-folder"><?= $messageIsArchived ? 'This message is saved in your archive.' : 'This message is saved in your inbox.' ?></p>
        <p class="site-message-folder">Review status: <strong><?= $messageIsReviewed ? 'Reviewed' : 'Needs review' ?></strong></p>
    <section class="mb-3" aria-labelledby="submitted-website-message">
        <h2 id="submitted-website-message">Message</h2>
        <div class="message-body"><?= e($message['submitted_message']) ?></div>
    </section>
    <?php if (!empty($messageNotice)): ?><p class="alert alert-warning" role="alert"><?= e($messageNotice) ?></p><?php endif; ?>
    <?php if (!empty($message['page_removed'])): ?><p>The original page has been removed or replaced. This message is still available.</p><?php endif; ?>
    <dl class="site-message-meta">
        <dt>Received</dt><dd><?= e($message['created_at']) ?></dd>
        <dt>From website page</dt><dd><?= e($message['page_title']) ?></dd>
        <dt>Email address</dt><dd><?= e($message['submitted_email']) ?></dd>
        <dt>Phone number</dt><dd>
            <?php if ($messageCanCall): ?>
                <a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="<?= e('tel:' . $messageDialNumber) ?>">Call <?= e($messagePhone) ?></a>
            <?php else: ?>
                <?= e($messagePhone !== '' ? $messagePhone : 'Not provided') ?>
            <?php endif; ?>
        </dd>
    </dl>
    <?php if ((int)($message['recorded_page_id'] ?? 0) > 0): ?>
        <?php $samePageQuery = http_build_query(['view'=>$messageArchiveView ? 'archived' : null,
            'alerts'=>!empty($alertAttention) ? 'attention' : null, 'q'=>$messageSearch === '' ? null : $messageSearch,
            'source_page'=>(int)$message['recorded_page_id'], 'received_from'=>$messageDates?->from, 'received_through'=>$messageDates?->through, 'review'=>$messageReview ?: null]); ?>
        <a class="site-link" href="<?= e($messageWorkspacePath . '?' . $samePageQuery) ?>">Messages from this page in this folder</a>
    <?php endif; ?>
    <?php if ($messageCanReplyByEmail): ?>
        <p class="site-message-reply"><a class="btn btn-primary" href="<?= e('mailto:' . rawurlencode($messageReplyAddress)) ?>">Reply by email</a><span> in your usual email app. This does not send an email automatically and is separate from a form alert.</span></p>
    <?php else: ?>
        <p>To reply, copy a valid email address into your usual email app. Replying to the visitor is separate from a form alert.</p>
    <?php endif; ?>
    <?php if ($canChangeInbox ?? false): ?>
    <p class="mb-3"><a class="site-link" href="<?= e($messageWorkspacePath . '/' . (int)$message['id'] . '/download') ?>">Download message text (.txt)</a></p>
    <form method="post" action="<?= e($messageWorkspacePath . '/' . $message['id'] . '/review-status' . $messageListSuffix) ?>">
        <?= csrf_input() ?>
        <input type="hidden" name="revision" value="<?= e((string)($message['inbox_revision'] ?? 0)) ?>">
        <button class="btn btn-outline-primary mb-3" type="submit" name="action" value="<?= $messageIsReviewed ? 'needs' : 'reviewed' ?>" style="min-height:44px">
            <?= $messageIsReviewed ? 'Mark as needing review' : 'Mark as reviewed' ?>
        </button>
    </form>
    <form method="post" action="<?= e($messageWorkspacePath . '/' . $message['id'] . '/inbox-status' . $messageListSuffix) ?>">
        <?= csrf_input() ?>
        <input type="hidden" name="revision" value="<?= e((string)($message['inbox_revision'] ?? 0)) ?>">
        <button class="btn btn-outline-primary mb-3" type="submit" name="action" value="<?= $messageIsArchived ? 'restore' : 'archive' ?>" style="min-height:44px">
            <?= $messageIsArchived ? 'Restore to inbox' : 'Archive message' ?>
        </button>
    </form>
    <?php endif; ?>
    </article>
    <?php if (isset($newerMessageId) || isset($olderMessageId)): ?>
        <nav aria-label="Read another website message" class="mb-3 d-flex flex-wrap gap-2">
            <?php if (isset($newerMessageId)): ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center text-start" style="min-height:44px"
                    href="<?= e($messageWorkspacePath . '/' . $newerMessageId . $messageListSuffix) ?>">Previous newer matching message</a>
            <?php endif; ?>
            <?php if (isset($olderMessageId)): ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center text-start" style="min-height:44px"
                    href="<?= e($messageWorkspacePath . '/' . $olderMessageId . $messageListSuffix) ?>">Next older matching message</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
    <details class="site-message-delivery"<?= in_array($messageEmailState, ['failed_preflight','unknown','sending','held','queue_stopped','queue_delayed'], true) || !empty($message['email_can_retry']) ? ' open' : '' ?>>
        <summary>Email alert details <span class="site-message-alert-label"><?= in_array($messageEmailState, ['failed_preflight','unknown','sending','held','queue_stopped','queue_delayed'], true) || !empty($message['email_can_retry']) ? 'Review needed' : 'View status' ?></span></summary>
        <div>
    <h2>Email alert status</h2>
    <?php if (!empty($canExportMessages) && !empty($message['email_saved_recipient'])): ?>
        <p class="text-break">Address recorded for this alert: <strong><?= e($message['email_saved_recipient']) ?></strong></p>
        <p>This is the address saved for this alert. It doesn’t confirm the alert was sent or delivered.</p>
    <?php endif; ?>
    <p><strong><?= $emailAlertFailedBeforeSending ? 'Email alert wasn’t sent' : e(\App\Services\FormsDeliveryService::statusLabel($messageEmailState)) ?></strong></p>
    <?php if ($emailAlertFailedBeforeSending): ?>
        <p>The visitor’s message is still saved here. The alert stopped before it was handed to the mail system.</p>
        <?php if (empty($message['email_can_retry'])): ?><p>This alert can’t be retried from this message.</p><?php endif; ?>
        <?php if ($canChangeInbox ?? false): ?>
            <a class="site-link" href="<?= e($messageWorkspacePath . '/email-settings') ?>">Review email alert settings</a>
            <p>If the settings look right, contact SiteCritter support.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($messageEmailState === 'disabled'): ?>
        <p>No alert was sent for this message because email alerts were off when it arrived. This message is still saved here.</p>
        <?php if ($canChangeInbox ?? false): ?>
            <a class="site-link" href="<?= e($messageWorkspacePath . '/email-settings') ?>">Set up email alerts for future messages</a>
        <?php endif; ?>
    <?php elseif ($messageEmailState === 'held'): ?>
        <p>This alert was held while sending was paused. You can read the saved message and reply directly if the visitor needs an answer now.</p>
    <?php elseif ($messageEmailState === 'queue_stopped'): ?>
        <p>The task for this alert stopped while the alert was still marked as queued. The visitor’s message is saved here. Review the message or ask support about the alert; automatic resend is not available.</p>
    <?php elseif ($messageEmailState === 'queue_delayed'): ?>
        <p>This alert has been waiting for at least 15 minutes after a worker picked it up. Sending has not started in the saved record. The visitor’s message is saved here. You can read it and reply directly if needed.</p>
    <?php endif; ?>
    <?php if ($messageEmailState === 'sending' && !empty($message['email_needs_attention'])): ?>
        <p>This email alert started at least 15 minutes ago and still has no recorded outcome. This does not mean the visitor’s message failed.</p>
    <?php endif; ?>
    <?php if (!empty($message['email_updated_at'])): ?><p>Last updated: <?= e($message['email_updated_at']) ?></p><?php endif; ?>
    <?php if (in_array($message['email_state'] ?? '', ['unknown', 'sending'], true)): ?><p>We cannot confirm what happened to this email. Check the receiving inbox before sending another message. Automatic retry is off to avoid duplicates.</p><?php endif; ?>
    <?php if (!empty($message['email_can_retry'])): ?>
        <form method="post" action="<?= e($messageWorkspacePath . '/' . $message['id'] . '/retry-email' . $messageListSuffix) ?>">
            <?= csrf_input() ?><input type="hidden" name="revision" value="<?= e((string)$delivery_settings['revision']) ?>">
            <p>This alert has not been handed to the mail system. You can ask the system to try it now.</p>
            <button class="email-retry-button" type="submit">Try this email alert</button>
        </form>
    <?php endif; ?>
        <p class="small text-muted">Times are shown as recorded. This screen does not show a timezone.</p>
        </div>
    </details>
</div>
