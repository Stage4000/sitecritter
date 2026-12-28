<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/message-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$sourceForm] = $scope('sourceForm');
    [$canFindByAddress, $historyRequested, $historyBefore, $addressHistory] = $scope('canFindByAddress', 'historyRequested', 'historyBefore', 'addressHistory');
    [$alertAttention, $archiveView, $authUser, $before, $canChangeInbox] = $scope('alertAttention', 'archiveView', 'authUser', 'before', 'canChangeInbox');
    [$canEdit, $canExportMessages, $delivery_settings, $emailAlertFailedBeforeSending, $message] = $scope('canEdit', 'canExportMessages', 'delivery_settings', 'emailAlertFailedBeforeSending', 'message');
    [$messageArchiveView, $messageCanCall, $messageCanReplyByEmail, $messageDates, $messageDialNumber] = $scope('messageArchiveView', 'messageCanCall', 'messageCanReplyByEmail', 'messageDates', 'messageDialNumber');
    [$messageEmailState, $messageIsArchived, $messageIsReviewed, $messageListQuery, $messageListSuffix] = $scope('messageEmailState', 'messageIsArchived', 'messageIsReviewed', 'messageListQuery', 'messageListSuffix');
    [$messageMatchesList, $messageNotice, $messagePhone, $messageReplyAddress] = $scope('messageMatchesList', 'messageNotice', 'messagePhone', 'messageReplyAddress');
    [$batchInbox, $messagePagePosition, $messageReturnBefore, $directMessageOwner] = $scope('batchInbox', 'messagePagePosition', 'messageReturnBefore', 'directMessageOwner');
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
$inReviewQueue = !empty($directMessageOwner) && !empty($messageMatchesList) && $messageReview === 'needs' && !$messageIsReviewed;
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
$messageListParameters = [
    'view'=>$messageArchiveView ? 'archived' : null, 'before'=>$before,
    'alerts'=>!empty($alertAttention) ? 'attention' : null, 'q'=>$messageSearch === '' ? null : $messageSearch,
    'source_page'=>$messageSourcePage, 'received_from'=>$messageDates?->from, 'received_through'=>$messageDates?->through,
    'review'=>$messageReview ?: null, 'organize'=>!empty($batchInbox) ? '1' : null,
];
$messageListQuery = http_build_query($messageListParameters);
$messageListSuffix = $messageListQuery !== '' ? '?' . $messageListQuery : '';
$messageDetailPath = $messageWorkspacePath . '/' . (int)$message['id'];
$historyUrl = static fn (?int $cursor = null): string => $messageDetailPath . '?'
    . http_build_query($messageListParameters + ['same_email'=>$cursor ?? 'recent']) . '#address-history';
$messageReturnQuery = http_build_query(array_replace($messageListParameters, ['before'=>$messageReturnBefore ?? $before]));
$messageReturnUrl = $messageWorkspacePath . ($messageReturnQuery !== '' ? '?' . $messageReturnQuery : '')
    . (!empty($messageMatchesList) ? '#website-message-' . (int)$message['id'] : '');
$messageScope = [$messageArchiveView ? 'Archive' : 'Inbox'];
if ($messageReview !== '') { $messageScope[] = $messageReview === 'reviewed' ? 'Reviewed' : 'Needs review'; }
if (!empty($alertAttention)) { $messageScope[] = 'Failed or unconfirmed alerts'; }
if ($messageSearch !== '') { $messageScope[] = 'Search results'; }
if ($messageSourcePage !== null) { $messageScope[] = 'One website page'; }
if ($messageDates?->from !== null) { $messageScope[] = 'From ' . $messageDates->from; }
if ($messageDates?->through !== null) { $messageScope[] = 'Through ' . $messageDates->through; }
?>
<div class="site-workspace site-messages site-message-detail">
    <style>
        .site-message-detail { container: message-detail / inline-size; }
        .site-message-detail .site-module-header > div:first-child { flex-basis: 21rem; }
        .site-message-detail .site-module-header { gap: .4rem 1rem; }
        .site-message-detail .site-module-header h1 { text-wrap: balance; }
        .site-message-detail #website-message-heading { inline-size: fit-content; scroll-margin-block-start: 10rem; }
        .site-message-detail #website-message-heading:focus-visible { outline: 2px solid var(--dash-action); outline-offset: 4px; border-radius: .25rem; }
        .site-message-detail .site-message-skip:focus { display: inline-flex; align-items: center; min-height: 44px; }
        .site-message-detail .site-message-queue,
        .site-message-detail .site-message-status,
        .site-message-detail .site-message-actions,
        .site-message-detail .site-message-links {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .5rem 1rem;
        }
        .site-message-detail .site-message-queue {
            justify-content: space-between;
            padding-block-end: 1rem;
            border-bottom: 1px solid var(--dash-edge);
            margin-bottom: 1rem;
        }
        .site-message-detail .site-message-queue p { margin: 0; font-size: .875rem; color: var(--dash-muted); }
        .site-message-detail .site-message-queue strong { display: block; font-size: 1rem; color: var(--dash-ink); }
        .site-message-detail .site-message-status { justify-content: space-between; gap: .4rem; margin-bottom: 1rem; }
        .site-message-detail .site-message-status p { margin: 0; }
        .site-message-detail .site-message-status strong { color: var(--dash-ink); }
        .site-message-detail .site-message-links { gap: .25rem 1.4rem; }
        .site-message-detail .site-message-links a {
            display: inline-flex;
            align-items: center;
            min-block-size: 44px;
            font-size: .875rem;
            text-underline-offset: .2em;
        }
        .site-message-detail .site-message-actions {
            border-top: 1px solid var(--dash-edge);
            margin-top: .75rem;
            padding-top: 1rem;
            gap: .75rem;
        }
        .site-message-detail .site-message-actions form { display: flex; flex-wrap: wrap; gap: .6rem; margin: 0; }
        .site-message-detail .site-message-actions > a { margin-inline-start: auto; }
        .site-message-detail .site-message-status strong {
            display: inline-block;
            padding: .15rem .55rem;
            background: var(--dash-subtle);
            border-radius: .4rem;
        }
        .site-message-detail .site-message-status .site-message-pending { color: var(--dash-action); background: var(--dash-next); }
        .site-message-detail .site-message-queue strong { font-weight: 650; }
        .site-message-detail .site-message-actions .site-message-review-options { flex: 1 1 100%; }
        .site-message-detail .site-message-actions .site-message-review-options button { flex: 0 1 auto; }
        .site-message-detail .site-message-queue-help { margin: 0; width: 100%; font-size: .875rem; color: var(--dash-muted); }
        @container message-detail (max-width: 15rem) {
            .site-message-detail .site-message-meta { grid-template-columns: minmax(0, 1fr); gap: .2rem; }
            .site-message-detail .site-message-meta dd { margin-bottom: .65rem !important; }
        }
        @container message-detail (max-width: 9rem) {
            .site-message-detail .site-message-reader,
            .site-message-detail .site-message-delivery { margin-inline: -.25rem; padding-inline: .25rem; }
            .site-product-panel .site-message-detail .site-message-reader .btn { padding-inline: .5rem; }
        }
        @media (max-width: 35.99rem) {
            .site-message-detail .site-message-queue > nav,
            .site-message-detail .site-message-actions > *,
            .site-message-detail .site-message-actions button { inline-size: 100%; }
            .site-message-detail .site-message-queue .btn { flex: 1 1 6rem; }
        }
    </style>
    <header class="site-module-header">
        <div>
            <p class="site-module-eyebrow"><?= e($website['name']) ?></p>
            <h1 id="website-message-heading" tabindex="-1">Message from <?= e($message['submitted_name']) ?></h1>
            <?php if ($inReviewQueue): ?>
                <a class="visually-hidden-focusable site-message-skip" href="#message-review-action">Skip to review actions</a>
            <?php endif; ?>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e($messageReturnUrl) ?>"><?= $messageArchiveView ? 'Back to archive' : 'Back to messages' ?></a>
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <article class="site-message-reader">
    <?php if (isset($messageMatchesList)): ?>
        <div class="site-message-queue">
            <p id="message-results-context">
                <strong><?= match (true) {
                    !$messageMatchesList => 'This message is outside these results',
                    !isset($newerMessageId) && !isset($olderMessageId) => 'Only message on this page',
                    !isset($olderMessageId) => 'Last message in these results',
                    isset($messagePagePosition) => 'Message ' . (int)$messagePagePosition . ' on this page',
                    default => 'Older messages',
                } ?></strong>
                <?= e(implode(' · ', $messageScope)) ?>
            </p>
            <?php if (isset($newerMessageId) || isset($olderMessageId)): ?>
                <nav aria-label="Read another website message" class="d-flex flex-wrap gap-2">
                    <?php if (isset($newerMessageId)): ?>
                        <a class="btn btn-outline-secondary" aria-label="Previous newer matching message" aria-describedby="message-results-context"
                           href="<?= e($messageWorkspacePath . '/' . $newerMessageId . $messageListSuffix) ?>"><span aria-hidden="true">←</span> Newer</a>
                    <?php endif; ?>
                    <?php if (isset($olderMessageId)): ?>
                        <a class="btn btn-outline-secondary" aria-label="Next older matching message" aria-describedby="message-results-context"
                           href="<?= e($messageWorkspacePath . '/' . $olderMessageId . $messageListSuffix) ?>">Older <span aria-hidden="true">→</span></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="site-message-status">
        <p class="site-message-folder"><?= $messageIsArchived ? 'This message is saved in your archive.' : 'This message is saved in your inbox.' ?></p>
        <p class="site-message-folder">Review status: <strong<?= $messageIsReviewed ? '' : ' class="site-message-pending"' ?>><?= $messageIsReviewed ? 'Reviewed' : 'Needs review' ?></strong></p>
    </div>
    <section class="mb-3" aria-labelledby="submitted-website-message">
        <h2 id="submitted-website-message">Message</h2>
        <?php if (isset($message['choice_question'], $message['choice_answer'])): ?>
            <dl class="message-choice">
                <dt dir="auto"><?= e($message['choice_question']) ?></dt>
                <dd dir="auto"><?= e($message['choice_answer']) ?></dd>
            </dl>
        <?php endif; ?>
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
    <?php if ($messageCanReplyByEmail): ?>
        <p class="site-message-reply">
            <a class="btn <?= $inReviewQueue ? 'btn-outline-primary' : 'btn-primary' ?>" href="<?= e('mailto:' . rawurlencode($messageReplyAddress)) ?>">Reply by email</a>
            <span>Opens your email app. This does not send an email automatically or change form alerts.</span>
            <?php if (!empty($canFindByAddress)): ?>
                <a class="btn btn-outline-secondary" id="message-history-link"
                   href="<?= !empty($historyRequested) ? '#address-history' : e($historyUrl()) ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 5v5h5m-5 0a9 9 0 1 1 2 8M12 7v5l3 2"/>
                    </svg>
                    Messages with this email
                </a>
            <?php endif; ?>
        </p>
    <?php else: ?>
        <p>To reply, copy a valid email address into your usual email app. Replying to the visitor is separate from a form alert.</p>
    <?php endif; ?>
    <div class="site-message-links">
        <?php if (isset($sourceForm['position']) && empty($message['page_removed']) && $sourceForm['id'] === (int) ($message['recorded_page_id'] ?? 0)): ?>
            <a href="<?= e($sourceForm['edit']) ?>">Edit current form in Builder</a>
        <?php endif; ?>
        <?php if ((int)($message['recorded_page_id'] ?? 0) > 0): ?>
            <?php $samePageQuery = http_build_query(array_replace($messageListParameters, [
                'before'=>null, 'source_page'=>(int)$message['recorded_page_id'],
            ])); ?>
            <a href="<?= e($messageWorkspacePath . '?' . $samePageQuery) ?>">Messages from this page in this folder</a>
        <?php endif; ?>
        <?php if ($canChangeInbox ?? false): ?>
            <a href="<?= e($messageWorkspacePath . '/' . (int)$message['id'] . '/download') ?>">Download message text (.txt)</a>
        <?php endif; ?>
    </div>
    <div class="site-message-actions">
        <?php if ($canChangeInbox ?? false): ?>
            <form method="post" action="<?= e($messageWorkspacePath . '/' . $message['id'] . '/review-status' . $messageListSuffix) ?>"<?= $inReviewQueue ? ' class="site-message-review-options"' : '' ?>>
                <?= csrf_input() ?>
                <input type="hidden" name="revision" value="<?= e((string)($message['inbox_revision'] ?? 0)) ?>">
                <button id="message-review-action" class="btn btn-outline-primary" type="submit" name="action" value="<?= $messageIsReviewed ? 'needs' : 'reviewed' ?>">
                    <?= $messageIsReviewed ? 'Mark as needing review' : 'Mark as reviewed' ?>
                </button>
                <?php if ($inReviewQueue): ?>
                    <button class="btn btn-primary" type="submit" name="action" value="<?= isset($olderMessageId) ? 'review_next' : 'review_return' ?>" aria-describedby="review-queue-help">
                        <?= isset($olderMessageId) ? 'Mark reviewed &amp; open next' : 'Mark reviewed &amp; return to results' ?>
                    </button>
                    <p class="site-message-queue-help" id="review-queue-help">
                        <?= isset($olderMessageId) ? 'Open the next older match with these filters.' : 'No older messages match these filters.' ?>
                        Reviewing does not send a reply or move the message.
                    </p>
                <?php endif; ?>
            </form>
            <form method="post" action="<?= e($messageWorkspacePath . '/' . $message['id'] . '/inbox-status' . $messageListSuffix) ?>">
                <?= csrf_input() ?>
                <input type="hidden" name="revision" value="<?= e((string)($message['inbox_revision'] ?? 0)) ?>">
                <button class="btn btn-outline-secondary" type="submit" name="action" value="<?= $messageIsArchived ? 'restore' : 'archive' ?>">
                    <?= $messageIsArchived ? 'Restore to inbox' : 'Archive message' ?>
                </button>
            </form>
        <?php endif; ?>
        <?php if (isset($olderMessageId)): ?>
            <a class="btn btn-outline-secondary" href="<?= e($messageWorkspacePath . '/' . $olderMessageId . $messageListSuffix) ?>">Read next message <span aria-hidden="true">→</span></a>
        <?php else: ?>
            <a class="btn btn-outline-secondary" href="<?= e($messageReturnUrl) ?>">Return to results</a>
        <?php endif; ?>
    </div>
    </article>
    <?php if (!empty($canFindByAddress) && !empty($historyRequested)): ?>
        <?php require __DIR__ . '/partials/message-address-history.php'; ?>
    <?php endif; ?>
    <details class="site-message-delivery"<?= in_array($messageEmailState, ['failed_preflight','unknown','sending','held','queue_stopped','queue_delayed','queue_waiting'], true) || !empty($message['email_can_retry']) ? ' open' : '' ?>>
        <summary>Email alert details <span class="site-message-alert-label"><?= in_array($messageEmailState, ['failed_preflight','unknown','sending','held','queue_stopped','queue_delayed','queue_waiting'], true) || !empty($message['email_can_retry']) ? 'Review needed' : 'View status' ?></span></summary>
        <div>
    <h2>Email alert status</h2>
    <?php if (!empty($canExportMessages) && !empty($message['email_saved_recipient'])): ?>
        <p class="text-break">Address recorded for this alert: <strong><?= e($message['email_saved_recipient']) ?></strong></p>
        <p>This is the address saved for this alert. It doesn’t confirm the alert was sent or delivered.</p>
    <?php endif; ?>
    <p><strong><?= $emailAlertFailedBeforeSending ? 'Email alert wasn’t sent' : e(\App\Services\FormsDeliveryService::statusLabel($messageEmailState)) ?></strong></p>
    <?php if ($emailAlertFailedBeforeSending): ?>
        <p>The visitor’s message is still saved here. The alert stopped before it was handed to the mail system.</p>
        <?php if (empty($message['email_can_retry'])): ?>
            <p><?= e(match ($message['email_retry_block'] ?? null) {
                'attempt_limit' => 'This alert has reached its retry limit. You can still read the saved message and reply to the visitor.',
                'sending_paused' => 'Email alerts are paused right now. You can still read the saved message and reply to the visitor.',
                'settings_changed' => 'This alert no longer matches the current email settings. Review the settings for future messages.',
                default => 'This alert can’t be retried from this message.',
            }) ?></p>
        <?php endif; ?>
        <?php if ($canChangeInbox ?? false): ?>
            <a class="site-link" href="<?= e($messageWorkspacePath . '/email-settings?from_message=' . (int)$message['id']) ?>">Review email alert settings</a>
            <p>If the settings look right, contact SiteCritter support.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($messageEmailState === 'not_recorded'): ?>
        <p>The visitor’s message is saved here. There’s no saved record that tells us whether an email alert was sent.</p>
        <p>If you expected an alert, check the receiving inbox.<?php if ($messageCanReplyByEmail): ?> You can still reply to the visitor directly.<?php endif; ?></p>
    <?php elseif ($messageEmailState === 'disabled'): ?>
        <p>No alert was sent for this message because email alerts were off when it arrived. This message is still saved here.</p>
        <?php if ($canChangeInbox ?? false): ?>
            <a class="site-link" href="<?= e($messageWorkspacePath . '/email-settings?from_message=' . (int)$message['id']) ?>">Set up email alerts for future messages</a>
        <?php endif; ?>
    <?php elseif ($messageEmailState === 'held'): ?>
        <p>This alert was held while sending was paused. You can read the saved message and reply directly if the visitor needs an answer now.</p>
    <?php elseif ($messageEmailState === 'queue_stopped'): ?>
        <p>The task for this alert stopped while the alert was still marked as queued. The visitor’s message is saved here. Review the message or ask support about the alert; automatic resend is not available.</p>
    <?php elseif ($messageEmailState === 'queue_waiting'): ?>
        <p>This alert has been ready to send for at least 15 minutes and is still waiting in the saved queue. The visitor’s message is saved here. You can read it and reply directly if needed.</p>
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
