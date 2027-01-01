<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/messages-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$alertAttention, $alertAttentionCounts, $archiveView, $attention, $attentionCount] = $scope('alertAttention', 'alertAttentionCounts', 'archiveView', 'attention', 'attentionCount');
    [$authUser, $batchInbox, $before, $canBatch, $canChangeInbox] = $scope('authUser', 'batchInbox', 'before', 'canBatch', 'canChangeInbox');
    [$canEdit, $canExportMessages, $clearDates, $clearPage, $clearSearch] = $scope('canEdit', 'canExportMessages', 'clearDates', 'clearPage', 'clearSearch');
    [$canBrowseForms, $formPageStart, $formSources, $sourceForm] = $scope('canBrowseForms', 'formPageStart', 'formSources', 'sourceForm');
    [$canPreviewRetention, $directMessageOwner, $inboxAlertState] = $scope('canPreviewRetention', 'directMessageOwner', 'inboxAlertState');
    [$cursor, $filterDatesActive, $folder, $folderCounts, $inboxFilterCount] = $scope('cursor', 'filterDatesActive', 'folder', 'folderCounts', 'inboxFilterCount');
    [$item, $message, $messageArchiveView, $messageAttention, $messageDates] = $scope('item', 'message', 'messageArchiveView', 'messageAttention', 'messageDates');
    [$messageFolder, $messageFolderStart, $messageListQuery, $messageListUrl, $messageNotice] = $scope('messageFolder', 'messageFolderStart', 'messageListQuery', 'messageListUrl', 'messageNotice');
    [$messageOrganize, $messageResetUrl, $messageReview, $messageSearch, $messageSourcePage] = $scope('messageOrganize', 'messageResetUrl', 'messageReview', 'messageSearch', 'messageSourcePage');
    [$messageWorkspacePath, $messages, $nextBefore, $options, $organize] = $scope('messageWorkspacePath', 'messages', 'nextBefore', 'options', 'organize');
    [$query, $review, $reviewCount, $reviewCounts, $reviewLabel] = $scope('query', 'review', 'reviewCount', 'reviewCounts', 'reviewLabel');
    [$reviewValue, $selectableMessages, $service, $siteNavCurrentAttribute] = $scope('reviewValue', 'selectableMessages', 'service', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $url, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('siteNavigationSection', 'url', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$messageWorkspacePath = '/services/' . (string)$service['id'] . '/forms';
$messageArchiveView = !empty($archiveView);
$messageAttention = !empty($alertAttention);
$attentionCount = (int)($alertAttentionCounts[$messageArchiveView ? 'archive' : 'inbox'] ?? 0);
$messageSearch = $messageSearch ?? '';
$messageSourcePage = $messageSourcePage ?? null;
$messageDates = $messageDates ?? null;
$messageReview = $messageReview ?? '';
$filterDatesActive = $messageDates?->active() ?? false;
$messageFolder = $messageArchiveView ? 'archived' : null;
$messageOrganize = !empty($canChangeInbox) && !empty($batchInbox);
$messageQuery = static function (?string $folder, bool $attention, ?int $cursor = null, bool $clearSearch = false,
    bool $clearPage = false, bool $clearDates = false, ?bool $organize = null, ?string $review = null,
    ?int $source = null, ?int $formPages = null
) use ($messageOrganize, $messageSearch, $messageSourcePage, $messageDates, $messageReview): string {
    return http_build_query([
        'view'=>$folder, 'before'=>$cursor, 'alerts'=>$attention ? 'attention' : null,
        'q'=>$clearSearch || $messageSearch === '' ? null : $messageSearch,
        'source_page'=>$clearPage ? null : ($source ?? $messageSourcePage), 'form_pages'=>$formPages,
        'received_from'=>$clearDates ? null : $messageDates?->from,
        'received_through'=>$clearDates ? null : $messageDates?->through,
        'review'=>($review ?? $messageReview) ?: null, 'organize'=>($organize ?? $messageOrganize) ? '1' : null,
    ]);
};
$messageListUrl = static function (...$options) use ($messageQuery, $messageWorkspacePath): string {
    $query = $messageQuery(...$options);
    return $messageWorkspacePath . ($query !== '' ? '?' . $query : '');
};
$messageFolderStart = $messageListUrl($messageFolder, $messageAttention);
$inboxFilterCount = (int) $messageAttention + (int) ($messageReview !== '') + (int) ($messageSearch !== '')
    + (int) ($messageSourcePage !== null) + (int) $filterDatesActive;
$messageResetUrl = $messageListUrl($messageFolder, false, clearSearch: true, clearPage: true, clearDates: true, review: '');
$messageListQuery = $messageQuery($messageFolder, $messageAttention, $before);
$browseForms = !empty($canBrowseForms) && !empty($directMessageOwner) && !empty($canEdit);
$formPageUrl = static fn (int $first = 1): string => $messageListUrl($messageFolder, $messageAttention, $before, formPages: $first) . '#form-pages';
$inboxReader = !empty($directMessageOwner) && empty($messageNotice) && $messages !== [];
$startReview = null;
$folderReviewed = $messageReview === 'needs' && $before === null && $inboxFilterCount === 1
    && empty($messageNotice) && ($reviewCounts['needs'] ?? null) === 0 && ($reviewCounts['reviewed'] ?? 0) > 0;
$emptyInbox = $messages === [] && !$messageArchiveView && $before === null && $inboxFilterCount === 0
    && empty($messageNotice) && ($folderCounts['inbox'] ?? null) === 0;
$newInbox = $emptyInbox && ($folderCounts['archive'] ?? null) === 0;
if (!empty($directMessageOwner) && !$messageOrganize && empty($messageNotice) && $messageReview !== 'reviewed') {
    foreach ($messages as $candidate) {
        if (empty($candidate['inbox_reviewed_at']) && isset($candidate['inbox_revision'])) {
            $startReview = $messageWorkspacePath . '/' . (int)$candidate['id'] . '?'
                . $messageQuery($messageFolder, $messageAttention, $before, review: 'needs') . '#website-message-heading';
            break;
        }
    }
}
$retentionCutoff = $inboxFilterCount === 1 && empty($messageNotice)
    ? \App\Services\FormsRetentionPreview::cutoffForHistory($messageDates, new DateTimeImmutable('now')) : null;
?>
<div class="site-workspace site-messages site-inbox">
    <style>
        .site-messages .inbox-alert-link {
            display: inline-flex;
            align-items: center;
            gap: .6rem;
            max-inline-size: 100%;
            min-block-size: 44px;
            padding-block: .5rem;
            color: var(--dash-action);
            font-size: .9rem;
            font-weight: 650;
            text-underline-offset: .2em;
            overflow-wrap: anywhere;
        }
        .site-messages .inbox-alert-link svg { flex: none; }
        .site-messages .inbox-alert-link:focus-visible { outline: 3px solid currentColor; outline-offset: 2px; }
        .site-messages .site-message-tools-dialog {
            inline-size: min(32rem, calc(100vw - 2rem));
            max-block-size: min(85vh, 48rem);
            overflow: auto;
            margin: auto;
            padding: 1.25rem;
            border: 1px solid var(--dash-edge);
            border-radius: 1rem;
            background: var(--dash-surface);
            color: var(--dash-ink);
            box-shadow: 0 1.5rem 4rem rgb(15 35 45 / .25);
        }
        .site-messages .site-message-tools-dialog::backdrop { background: rgb(15 23 42 / .6); }
        .site-messages .site-message-tools-dialog-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .75rem; margin-block-end: 1rem; }
        .site-messages .site-message-tools-dialog-header h2 { margin: 0; font-size: 1.25rem; }
        .site-messages .site-message-tools-dialog-content { display: grid; gap: .75rem; }
        .site-messages .site-message-tools-dialog-content > a { display: flex; align-items: center; min-block-size: 44px; }
        .site-messages .site-message-tools-dialog-content form { margin: 0 !important; }
        .site-messages [data-message-page-selection] { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem 1rem; }
        .site-messages [data-message-page-selection][hidden] { display: none; }
        .site-messages #message-batch-actions { scroll-margin-block-start: 1rem; }
        .site-messages #message-batch-actions:target { outline: 3px solid var(--dash-action); outline-offset: 3px; }
        .site-messages .site-inbox-links { display: flex; align-items: center; flex-wrap: wrap; gap: 0 1rem; }
        .site-messages .site-inbox-links a { display: inline-flex; align-items: center; min-block-size: 44px; font-size: .875rem; text-underline-offset: .2em; }
        .site-messages .site-module-tabs .site-inbox-jump, .site-messages .site-inbox-links .site-inbox-jump { margin-inline-start: auto; gap: .35rem; }
        .site-messages .site-module-tabs a.site-inbox-jump:not(.btn) { text-decoration: underline; text-underline-offset: .2em; }
        .site-messages :is(#message-folders, #messages-list-heading, #messages-empty-heading) { scroll-margin-block-start: 6rem; }
        .site-messages :is(#message-folders, #messages-list-heading, #messages-empty-heading):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 3px; }
        .site-messages .site-inbox-date-filter > summary { min-block-size: 44px; padding-block: .65rem; font-size: .875rem; }
        .site-messages .site-inbox-list .message-card { scroll-margin-block-start: min(10rem, 25vh); }
        .site-messages .site-inbox-list .message-card:target {
            background: var(--dash-next);
            box-shadow: inset 4px 0 var(--dash-action);
        }
        .site-messages .site-inbox-list .message-card:focus-visible { outline-offset: -4px; }
        .site-messages .site-inbox-list .site-inbox-needs-review { font-weight: 700; color: var(--dash-ink); }
        .site-messages .site-inbox-list-heading small { color: var(--dash-muted); font-size: .825rem; }
    </style>
    <header class="site-module-header">
        <div>
            <div class="site-inbox-context">
                <a class="site-inbox-home" href="/services/<?= (int) $service['id'] ?>#site-content-hub-heading" aria-label="Back to website tools"><span aria-hidden="true">←</span> Website tools</a>
                <span class="site-module-eyebrow"><?= e($website['name']) ?></span>
            </div>
            <h1>Website messages</h1>
            <p class="site-module-description">Form submissions are saved here even when email alerts are off.</p>
            <?php if (!empty($directMessageOwner) && !empty($inboxAlertState)): ?>
                <a class="inbox-alert-link" href="<?= e($messageWorkspacePath . '/email-settings') ?>">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="m3 7 9 6 9-6"/></svg>
                    <span><?= e(match ($inboxAlertState) {
                        'off' => 'Email alerts off',
                        'paused' => 'Email alerts paused',
                        'address' => 'Check your email alert address',
                        'requested' => 'Email alerts requested',
                        default => 'Email alerts',
                    }) ?><span class="visually-hidden"> · Review settings</span></span>
                </a>
            <?php endif; ?>
        </div>
        <?php if (!empty($canChangeInbox) || !empty($canEdit)): ?>
        <details class="site-module-tools">
            <summary class="btn btn-outline-secondary" aria-label="Message tools">Tools <span aria-hidden="true">⌄</span></summary>
            <div>
                <?php if (!empty($canChangeInbox)): ?>
                    <a class="site-link" href="<?= e($messageWorkspacePath . '/email-settings') ?>">Email alert settings</a>
                <?php endif; ?>
                <?php if (!empty($canPreviewRetention)): ?>
                    <a class="site-link" href="<?= e($messageWorkspacePath . '/retention-preview' . ($retentionCutoff === null ? '' : '?before=' . rawurlencode($retentionCutoff))) ?>">Preview older messages</a>
                <?php endif; ?>
                <?php if (!empty($canExportMessages) && empty($messageNotice) && $messages !== []): ?>
                <form method="post" action="<?= e($messageWorkspacePath . '/export') ?>" class="mb-2">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <?php if ($before !== null): ?>
                        <input type="hidden" name="return_before" value="<?= e((string)$before) ?>">
                    <?php endif; ?>
                    <input type="hidden" name="view" value="<?= e($messageFolder ?? '') ?>">
                    <input type="hidden" name="alerts" value="<?= $messageAttention ? 'attention' : '' ?>">
                    <input type="hidden" name="q" value="<?= e($messageSearch) ?>">
                    <input type="hidden" name="source_page" value="<?= e((string) $messageSourcePage) ?>">
                    <input type="hidden" name="received_from" value="<?= e($messageDates?->from ?? '') ?>">
                    <input type="hidden" name="received_through" value="<?= e($messageDates?->through ?? '') ?>">
                    <input type="hidden" name="review" value="<?= e($messageReview) ?>">
                    <button class="btn btn-outline-secondary" type="submit" aria-describedby="forms-export-help">Download matching messages (CSV)</button>
                    <p class="small mb-0" id="forms-export-help">Up to 100 messages across pages in this folder and filter. The file includes private contact details and messages.</p>
                </form>
                <?php endif; ?>
                <?php if (!empty($canEdit)): ?><a class="site-link" href="<?= e('/services/' . (string)$service['id'] . '/builder') ?>">Edit website forms in Builder</a><?php endif; ?>
            </div>
        </details>
        <?php endif; ?>
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <?php require __DIR__ . '/partials/message-inbox-style.php'; ?>
    <?php if ($browseForms && isset($formPageStart, $formSources)): ?>
        <?php require __DIR__ . '/partials/message-form-pages.php'; ?>
    <?php else: ?>
    <?php if ($browseForms && isset($formPageStart)): ?>
        <p role="status">Form pages are unavailable. You can still read your messages.</p>
    <?php endif; ?>
    <div class="site-inbox-toolbar">
    <nav class="site-module-tabs" aria-label="Message folders" id="message-folders" tabindex="-1">
        <a class="site-link" href="<?= e($messageListUrl(null, $messageAttention)) ?>" <?= !$messageArchiveView ? 'aria-current="page"' : '' ?>>Inbox (<?= (int)($folderCounts['inbox'] ?? 0) ?>)</a>
        <a class="site-link" href="<?= e($messageListUrl('archived', $messageAttention)) ?>" <?= $messageArchiveView ? 'aria-current="page"' : '' ?>>Archive (<?= (int)($folderCounts['archive'] ?? 0) ?>)</a>
        <a class="site-inbox-jump" aria-label="Jump to results" href="<?= $messages === [] ? '#messages-empty-heading' : '#messages-list-heading' ?>">Results <span aria-hidden="true">↓</span></a>
    </nav>
    <?php if ($newInbox): ?>
    <details class="site-inbox-filter-options">
        <summary>Search and filters</summary>
    <?php endif; ?>
    <div class="site-inbox-filters">
    <nav class="site-inbox-alert-filter" aria-label="Email alert filter">
        <a class="site-link" href="<?= e($messageListUrl($messageFolder, false)) ?>"<?= !$messageAttention ? ' aria-current="true"' : '' ?>>All messages</a>
        <a class="site-link" href="<?= e($messageListUrl($messageFolder, true)) ?>"<?= $messageAttention ? ' aria-current="true"' : '' ?> aria-describedby="message-alert-attention-total">Failed or unconfirmed alerts <span aria-hidden="true">(<?= $attentionCount ?>)</span></a>
        <span id="message-alert-attention-total" hidden><?= $attentionCount ?> <?= $attentionCount === 1 ? 'message' : 'messages' ?> in this entire folder.</span>
    </nav>
    <nav class="site-inbox-alert-filter" aria-label="Review status filter"<?= isset($reviewCounts) ? ' aria-describedby="message-review-scope"' : '' ?>>
        <?php foreach ([''=>'Any status', 'needs'=>'Needs review', 'reviewed'=>'Reviewed'] as $reviewValue=>$reviewLabel): ?>
            <?php $reviewCount = $reviewCounts[$reviewValue] ?? null; ?>
            <a class="site-link" href="<?= e($messageListUrl($messageFolder, $messageAttention, review:$reviewValue)) ?>"
               <?= $reviewValue === '' ? 'aria-label="Any review status"' : '' ?><?= $messageReview === $reviewValue ? ' aria-current="true"' : '' ?><?= $reviewCount !== null ? ' aria-describedby="message-review-' . e($reviewValue) . '-total"' : '' ?>><?= e($reviewLabel) ?><?php if ($reviewCount !== null): ?> <span aria-hidden="true">(<?= (int) $reviewCount ?>)</span><?php endif; ?></a>
            <?php if ($reviewCount !== null): ?><span id="message-review-<?= e($reviewValue) ?>-total" hidden><?= (int) $reviewCount ?> <?= $reviewCount === 1 ? 'message' : 'messages' ?> with this status before search, page, or date filters.</span><?php endif; ?>
        <?php endforeach; ?>
    </nav>
    </div>
    <?php if (isset($reviewCounts)): ?><p class="visually-hidden" id="message-review-scope">Review totals cover <?= $messageAttention ? 'failed or unconfirmed alerts in this folder' : 'this entire folder' ?>, before search, source page or date filters.</p><?php endif; ?>
    <?php if ($messageAttention): ?><p class="small text-muted">Saved messages with failed or unconfirmed email alerts. Viewing this list does not resend.</p><?php endif; ?>
    <?php if (!empty($messageNotice)): ?><p class="alert alert-warning" role="alert"><?= e($messageNotice) ?></p><?php endif; ?>
    <?php if ($messageSourcePage !== null): ?>
        <div class="site-inbox-page-filter">
            <?php $pageName = $sourceForm['title'] ?? $messages[0]['page_title'] ?? null; ?>
            <div>
                <?php if ($pageName): ?>
                    <span>Page</span> <strong><bdi><?= e($pageName) ?></bdi></strong>
                <?php endif; ?>
                <span<?= $pageName ? ' class="visually-hidden"' : '' ?>>Only messages recorded from the selected website page are shown.</span>
            </div>
            <a class="site-link" href="<?= e($messageListUrl($messageFolder, $messageAttention, null, false, true)) ?>">Show messages from all pages</a>
        </div>
    <?php endif; ?>
    <form method="get" action="<?= e($messageWorkspacePath) ?>" class="site-filter-toolbar site-inbox-search" aria-label="Search website messages">
        <?php if ($messageReview !== ''): ?><input type="hidden" name="review" value="<?= e($messageReview) ?>"><?php endif; ?>
        <?php if ($messageArchiveView): ?><input type="hidden" name="view" value="archived"><?php endif; ?>
        <?php if ($messageAttention): ?><input type="hidden" name="alerts" value="attention"><?php endif; ?>
        <?php if ($messageSourcePage !== null): ?><input type="hidden" name="source_page" value="<?= (int) $messageSourcePage ?>"><?php endif; ?>
        <?php if ($messageOrganize): ?><input type="hidden" name="organize" value="1"><?php endif; ?>
        <label for="message-search" class="visually-hidden">Search sender or message</label>
        <div class="site-inbox-search-row">
            <input class="form-control" id="message-search" type="search" name="q" maxlength="120" placeholder="Name, email, phone, or message" value="<?= e($messageSearch) ?>" aria-describedby="message-search-help">
            <button class="btn btn-outline-secondary" type="submit" aria-label="Search messages">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                <span>Search</span>
            </button>
        </div>
        <span class="visually-hidden" id="message-search-help">Search names, email addresses, complete phone numbers, selected answers or message text.</span>
        <?php if ($messageSearch !== '' || ($inboxFilterCount > 1 && $messages !== [])): ?>
            <div class="site-inbox-links">
                <?php if ($messageSearch !== ''): ?><a href="<?= e($messageListUrl($messageFolder, $messageAttention, null, true)) ?>">Clear search</a><?php endif; ?>
                <?php if ($inboxFilterCount > 1 && $messages !== []): ?><a href="<?= e($messageResetUrl) ?>">Clear all filters</a><?php endif; ?>
            </div>
        <?php endif; ?>
        <details class="site-inbox-date-filter"<?= $filterDatesActive ? ' open' : '' ?>>
            <summary>Filter by received date</summary>
            <p class="small mb-1" id="message-date-help">Dates match the saved message times shown here. Leave either date blank for an open-ended range.</p>
            <div class="row g-2 align-items-end">
                <div class="col-12 col-sm-5">
                    <label for="message-date-from" class="form-label">Received from</label>
                    <input class="form-control" type="date" id="message-date-from" name="received_from" min="1000-01-01" max="9998-12-31" value="<?= e($messageDates?->from ?? '') ?>" aria-describedby="message-date-help">
                </div>
                <div class="col-12 col-sm-5">
                    <label for="message-date-through" class="form-label">Received through</label>
                    <input class="form-control" type="date" id="message-date-through" name="received_through" min="1000-01-01" max="9998-12-31" value="<?= e($messageDates?->through ?? '') ?>" aria-describedby="message-date-help">
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Apply date filter</button></div>
            </div>
            <?php if ($filterDatesActive): ?><a class="site-link" href="<?= e($messageListUrl($messageFolder, $messageAttention, null, false, false, true)) ?>">Clear date filter</a><?php endif; ?>
        </details>
        <?php if ($browseForms): ?>
            <a class="site-form-pages-link" href="<?= e($formPageUrl()) ?>">
                <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <rect x="2.5" y="2" width="15" height="16" rx="2"/><path d="M6 6h8M6 10h8M6 14h4"/>
                </svg>
                Form pages
            </a>
        <?php endif; ?>
    </form>
    <?php if ($newInbox): ?></details><?php endif; ?>
    </div>
    <?php if ($messages === []): ?>
        <?php if ($messageOrganize): ?><p><a class="btn btn-outline-secondary" href="<?= e($messageListUrl($messageFolder, $messageAttention, $before, organize: false)) ?>">Done organizing</a></p><?php endif; ?>
        <section class="site-empty-state<?= $newInbox ? ' site-inbox-welcome' : '' ?>" aria-labelledby="messages-empty-heading">
            <?php if ($newInbox): ?>
                <img src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" width="512" height="341" alt="" decoding="async">
            <?php endif; ?>
            <div>
            <?php if ($folderReviewed): ?>
                <svg class="site-inbox-complete" aria-hidden="true" viewBox="0 0 40 40" width="48" height="48" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2">
                    <path d="M5 17 20 6l15 11v15a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2Z" />
                    <path d="m5 17 7 4m23-4-7 4M5 33l9-7m21 7-9-7m-11-6 4 4 7-8"/>
                </svg>
            <?php endif; ?>
            <h2 id="messages-empty-heading" tabindex="-1"><?= match (true) {
                $folderReviewed => 'All messages reviewed',
                $emptyInbox && !$newInbox => 'Your inbox is clear',
                $before !== null => $inboxFilterCount > 0 ? 'No older matching messages' : 'No older messages',
                $inboxFilterCount > (int)$messageAttention => 'No matching messages',
                $messageAttention => 'No failed or unconfirmed alerts in this folder',
                $messageArchiveView => 'No archived messages',
                default => 'No messages yet',
            } ?></h2>
            <?php if ($newInbox): ?>
                <?php require __DIR__ . '/partials/message-welcome.php'; ?>
            <?php elseif ($emptyInbox): ?>
                <p>Archived messages are still available, and you can move them back here at any time.</p>
                <a class="btn btn-outline-primary" href="<?= e($messageListUrl('archived', false)) ?>">View archived messages</a>
            <?php elseif ($folderReviewed): ?>
                <p>Everything in this <?= $messageArchiveView ? 'archive' : 'inbox' ?> has been reviewed. Clear the filter to read these messages again.</p>
                <a class="btn btn-outline-primary" href="<?= e($messageResetUrl) ?>">Clear review filter</a>
            <?php elseif ($before !== null && $inboxFilterCount > 0): ?>
                <p>Check the newest messages in this folder with the same filters.</p>
                <a class="btn btn-outline-primary" href="<?= e($messageFolderStart) ?>">Newest matching messages</a>
            <?php elseif ($messageReview !== ''): ?>
                <p>No saved messages match this review status and the other active filters.</p>
                <a class="btn btn-outline-primary" href="<?= e($messageListUrl($messageFolder, $messageAttention, review:'')) ?>">Clear review filter</a>
            <?php elseif ($filterDatesActive): ?>
                <p>No saved messages in this view match the selected dates and other filters. Clear the date filter to try a broader range.</p>
                <a class="btn btn-outline-primary" href="<?= e($messageListUrl($messageFolder, $messageAttention, null, false, false, true)) ?>">Show messages from any date</a>
            <?php elseif ($messageSearch !== '' || $messageSourcePage !== null): ?>
                <p>No saved messages in this view match the current search or page filter. Clear those filters to start again in this folder.</p>
                <a class="btn btn-outline-primary" href="<?= e($messageListUrl($messageFolder, $messageAttention, null, true, true)) ?>"><?= $messageSearch !== '' && $messageSourcePage !== null ? 'Clear search and page filter' : ($messageSearch !== '' ? 'Clear message search' : 'Clear page filter') ?></a>
            <?php elseif ($before !== null): ?>
                <p>You’ve reached the end of this folder. Go back to see its newest messages.</p>
                <a class="site-link" href="<?= e($messageFolderStart) ?>">Newest messages</a>
            <?php elseif ($messageAttention): ?>
                <p>Show all messages to leave this filter and check what is saved in this folder.</p>
                <a class="site-link" href="<?= e($messageListUrl($messageFolder, false)) ?>">Show all messages in this folder</a>
            <?php elseif ($messageArchiveView): ?>
                <p>Messages moved out of the inbox will appear here. Archiving does not delete them.</p>
                <a class="site-link" href="<?= e($messageWorkspacePath) ?>">Return to inbox</a>
            <?php else: ?>
                <p>When someone submits a form on this website, you’ll see their message here.</p>
                <a class="site-link" href="/services/<?= e((string)$service['id']) ?>">Website overview</a>
            <?php endif; ?>
            <?php if ($inboxFilterCount > 1): ?>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <?php if ($messageAttention && $before === null): ?>
                        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($messageListUrl($messageFolder, false)) ?>">Include any email alert status</a>
                    <?php endif; ?>
                    <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($messageResetUrl) ?>">Clear all filters</a>
                </div>
            <?php endif; ?>
            </div>
        </section>
    <?php else: ?>
        <div class="site-inbox-list-heading">
            <div>
                <h2 id="messages-list-heading" tabindex="-1"><?= $before !== null ? 'Older messages' : ($messageArchiveView ? 'Archived messages' : 'Newest messages') ?></h2>
                <small><?= count($messages) ?> on this page</small>
            </div>
            <?php if (!empty($canChangeInbox)): ?>
            <div class="site-inbox-list-actions">
                <?php if ($messageOrganize): ?>
                    <a class="btn btn-outline-secondary" href="<?= e($messageListUrl($messageFolder, $messageAttention, $before, organize: false)) ?>">Done organizing</a>
                <?php else: ?>
                    <a class="btn btn-outline-secondary" aria-label="Organize messages" href="<?= e($messageListUrl($messageFolder, $messageAttention, $before, organize: true)) ?>">Organize</a>
                    <?php if ($startReview !== null): ?>
                        <a class="btn btn-primary" href="<?= e($startReview) ?>" aria-describedby="start-review-help">Start review <span aria-hidden="true">→</span></a>
                        <span id="start-review-help" hidden>Open the first message on this page that needs review. Nothing changes until you mark a message as reviewed.</span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($before !== null || $nextBefore !== null): ?>
            <nav aria-label="Message page shortcuts" class="site-inbox-links">
                <?php if ($before !== null): ?><a href="<?= e($messageFolderStart) ?>">Back to newest messages</a><?php endif; ?>
                <?php if ($nextBefore !== null): ?><a href="<?= e($messageListUrl($messageFolder, $messageAttention, $nextBefore)) ?>">Browse older messages</a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php $canBatch = $messageOrganize; ?>
        <?php $selectableMessages = $canBatch ? count(array_filter($messages, static fn (array $item): bool => isset($item['inbox_revision']))) : 0; ?>
        <?php if ($canBatch): ?>
        <form method="post" action="<?= e($messageWorkspacePath . '/inbox-status?' . $messageListQuery) ?>"
            aria-label="Organize selected messages" aria-describedby="message-batch-help" data-message-batch>
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <p id="message-batch-help" class="small mb-2">
                Select messages on this page to update their review status or <?= $messageArchiveView ? 'restore them to the inbox' : 'move them to the archive' ?>.
                Review status does not move messages. None of these actions deletes messages or resends email alerts.
            </p>
            <?php if ($selectableMessages > 0): ?>
                <div class="mb-2" data-message-page-selection hidden>
                    <label class="d-inline-flex align-items-center gap-2 py-2" style="min-height:44px">
                        <input class="form-check-input m-0" type="checkbox" data-select-page>
                        <span>Select all <?= $selectableMessages ?> on this page</span>
                    </label>
                    <span id="message-selection-count" role="status" aria-live="polite" data-message-selection-count>0 selected on this page.</span>
                    <a class="site-link" href="#message-batch-actions">Go to actions</a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        <ul class="list-unstyled site-inbox-list" role="list" aria-labelledby="messages-list-heading">
        <?php foreach ($messages as $item): ?>
            <li>
            <?php if ($canBatch && isset($item['inbox_revision'])): ?>
                <label class="d-flex align-items-center gap-2 px-2 py-3">
                    <input class="form-check-input m-0" type="checkbox" name="selection[]" value="<?= (int) $item['id'] ?>:<?= (int) $item['inbox_revision'] ?>">
                    <span class="small">Select<span class="visually-hidden"> message <?= (int) $item['id'] ?> from <?= e($item['submitted_name']) ?></span></span>
                </label>
            <?php endif; ?>
            <a class="message-card" id="website-message-<?= e((string)$item['id']) ?>" href="<?= e($messageWorkspacePath . '/' . $item['id'] . ($messageListQuery !== '' ? '?' . $messageListQuery : '')) ?>">
                <svg class="site-inbox-envelope" aria-hidden="true" viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.7">
                    <?php if (empty($item['inbox_reviewed_at'])): ?>
                        <rect x="2" y="5" width="20" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>
                    <?php else: ?>
                        <path d="M3 9v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9l-9-6-9 6Zm0 0 9 6 9-6"/>
                    <?php endif; ?>
                </svg>
                <span class="site-inbox-row-head"><strong><?= e($item['submitted_name']) ?></strong><span class="site-inbox-recorded-time"><?= e($item['created_at']) ?></span></span>
                <span class="site-inbox-source"><?= e($item['page_title']) ?></span>
                <?php if (!empty($item['message_preview'])): ?>
                    <span class="text-break site-inbox-preview"><?= e($item['message_preview']) ?></span>
                <?php endif; ?>
                <span class="site-inbox-row-foot">
                <span class="site-inbox-review<?= empty($item['inbox_reviewed_at']) ? ' site-inbox-needs-review' : '' ?>"><?= empty($item['inbox_reviewed_at']) ? 'Needs review' : 'Reviewed' ?></span>
                <span class="site-inbox-delivery">Email alert: <?= e(\App\Services\FormsDeliveryService::statusLabel((string)($item['email_state'] ?? 'not_recorded'))) ?></span>
                <span class="site-inbox-open">Read message <span aria-hidden="true">→</span></span></span>
            </a>
            <?php if ($inboxReader && isset($item['inbox_revision'])): ?>
            <button type="button" class="inbox-quick-read" hidden aria-haspopup="dialog"
                data-read-message="<?= (int)$item['id'] ?>:<?= (int)$item['inbox_revision'] ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <rect x="2" y="4" width="20" height="16" rx="3"/><path d="M10 4v16M5 9h2m-2 4h2m6-4h6m-6 4h4"/>
                </svg>
                Quick read<span class="visually-hidden"> message <?= (int)$item['id'] ?> from <?= e($item['submitted_name']) ?></span>
            </button>
            <?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php if ($canBatch): ?>
            <div class="d-flex flex-wrap gap-2" id="message-batch-actions" tabindex="-1">
                <button class="btn btn-outline-primary" type="submit" name="action" value="review" data-message-batch-action>Mark selected as reviewed</button>
                <button class="btn btn-outline-secondary" type="submit" name="action" value="reopen" data-message-batch-action>Mark selected as needing review</button>
                <button class="btn btn-outline-secondary" type="submit" name="action" value="<?= $messageArchiveView ? 'restore' : 'archive' ?>" data-message-batch-action>
                    <?= $messageArchiveView ? 'Restore selected to inbox' : 'Archive selected messages' ?>
                </button>
            </div>
        </form>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($messages !== []): ?>
        <nav aria-label="Message pages" class="site-inbox-links">
            <?php if ($before !== null): ?><a href="<?= e($messageFolderStart) ?>">Newest messages</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a href="<?= e($messageListUrl($messageFolder, $messageAttention, $nextBefore)) ?>">Older messages</a><?php endif; ?>
            <a class="site-inbox-jump" href="#message-folders">Back to filters <span aria-hidden="true">↑</span></a>
        </nav>
    <?php endif; ?>
    <details class="site-module-help">
        <summary>About this inbox</summary>
        <p>Contact form messages are saved here even if an email alert is delayed, turned off, or not sent.</p>
        <p>Keep messages that need attention in the inbox. You can restore archived messages at any time.</p>
        <p>Folder and email alert totals include the entire folder for this website, not just the current search or filter.</p>
        <p>The attention filter includes alerts that started at least 15 minutes ago and still have no recorded result.</p>
        <p>Times are shown as recorded. This screen does not show a timezone.</p>
        <p>Review totals use this folder and email alert filter, before search, source page and date filters.</p>
    </details>
    <?php if ($inboxReader) { require __DIR__ . '/partials/message-reader.php'; } ?>
    <?php endif; ?>
</div>
<script src="/assets/forms-inbox-tools.js?v=3" defer></script>
