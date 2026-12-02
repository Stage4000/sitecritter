<?php
$messageWorkspacePath = '/services/' . (string)$service['id'] . '/forms';
$messageArchiveView = !empty($archiveView);
$messageAttention = !empty($alertAttention);
$messageSearch = $messageSearch ?? '';
$messageSourcePage = $messageSourcePage ?? null;
$messageFolder = $messageArchiveView ? 'archived' : null;
$messageListUrl = static function (?string $folder, bool $attention, ?int $cursor = null, bool $clearSearch = false, bool $clearPage = false) use ($messageWorkspacePath, $messageSearch, $messageSourcePage): string {
    $query = http_build_query(['view'=>$folder, 'before'=>$cursor, 'alerts'=>$attention ? 'attention' : null, 'q'=>$clearSearch || $messageSearch === '' ? null : $messageSearch, 'source_page'=>$clearPage ? null : $messageSourcePage]);
    return $messageWorkspacePath . ($query !== '' ? '?' . $query : '');
};
$messageFolderStart = $messageListUrl($messageFolder, $messageAttention);
$messageListQuery = http_build_query(['view'=>$messageFolder, 'before'=>$before, 'alerts'=>$messageAttention ? 'attention' : null, 'q'=>$messageSearch === '' ? null : $messageSearch, 'source_page'=>$messageSourcePage]);
?>
<div class="site-workspace site-messages">
    <p><?= e($website['name']) ?></p>
    <h1>Website messages</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Contact form messages are saved here even if an email alert is delayed, turned off, or not sent.</p>
    <p>Keep messages that need attention in the inbox. You can restore archived messages at any time.</p>
    <?php if (!empty($canEdit)): ?>
        <a class="site-link" href="<?= e('/services/' . (string)$service['id'] . '/builder') ?>">Edit website forms in Builder</a>
    <?php endif; ?>
    <nav aria-label="Message folders">
        <a class="site-link<?= !$messageArchiveView ? ' fw-semibold' : '' ?>" href="<?= e($messageListUrl(null, $messageAttention)) ?>" <?= !$messageArchiveView ? 'aria-current="page"' : '' ?>>Inbox (<?= (int)($folderCounts['inbox'] ?? 0) ?>)</a>
        <a class="site-link<?= $messageArchiveView ? ' fw-semibold' : '' ?>" href="<?= e($messageListUrl('archived', $messageAttention)) ?>" <?= $messageArchiveView ? 'aria-current="page"' : '' ?>>Archive (<?= (int)($folderCounts['archive'] ?? 0) ?>)</a>
    </nav>
    <p class="small">Folder totals include all saved messages for this website, not just the current search or filter.</p>
    <nav aria-label="Email alert filter">
        <a class="site-link" href="<?= e($messageListUrl($messageFolder, false)) ?>"<?= !$messageAttention ? ' aria-current="true"' : '' ?>>All messages</a>
        <a class="site-link" href="<?= e($messageListUrl($messageFolder, true)) ?>"<?= $messageAttention ? ' aria-current="true"' : '' ?>>Failed or unconfirmed alerts</a>
    </nav>
    <?php if ($messageAttention): ?><p>Shows saved messages whose alert failed before sending or whose sending outcome is unknown. This filter does not send or retry anything.</p><?php endif; ?>
    <?php if (!empty($messageNotice)): ?><p class="alert alert-warning" role="alert"><?= e($messageNotice) ?></p><?php endif; ?>
    <?php if ($messageSourcePage !== null): ?>
        <p>Only messages recorded from the selected website page are shown.</p>
        <a class="site-link" href="<?= e($messageListUrl($messageFolder, $messageAttention, null, false, true)) ?>">Show messages from all pages</a>
    <?php endif; ?>
    <form method="get" action="<?= e($messageWorkspacePath) ?>" class="mb-3" aria-label="Search website messages">
        <?php if ($messageArchiveView): ?><input type="hidden" name="view" value="archived"><?php endif; ?>
        <?php if ($messageAttention): ?><input type="hidden" name="alerts" value="attention"><?php endif; ?>
        <?php if ($messageSourcePage !== null): ?><input type="hidden" name="source_page" value="<?= (int) $messageSourcePage ?>"><?php endif; ?>
        <label for="message-search">Search sender or message</label>
        <p class="small mb-1" id="message-search-help">Search names, email addresses and message text in this folder.</p>
        <input class="form-control mb-2" id="message-search" type="search" name="q" maxlength="120" value="<?= e($messageSearch) ?>" aria-describedby="message-search-help">
        <button class="btn btn-outline-primary" type="submit">Search messages</button>
        <?php if ($messageSearch !== ''): ?><a class="site-link" href="<?= e($messageListUrl($messageFolder, $messageAttention, null, true)) ?>">Clear search</a><?php endif; ?>
    </form>
    <p>Times are shown as recorded. This screen does not show a timezone.</p>
    <?php if ($messages === []): ?>
        <section class="border rounded p-3 mb-3" aria-labelledby="messages-empty-heading">
            <h2 id="messages-empty-heading"><?= ($messageSearch !== '' || $messageSourcePage !== null) ? 'No matching messages' : ($messageAttention ? ($before !== null ? 'No older matching messages' : 'No failed or unconfirmed alerts in this folder') : ($before !== null ? 'No older messages' : ($messageArchiveView ? 'No archived messages' : 'No messages yet'))) ?></h2>
            <?php if ($messageSearch !== '' || $messageSourcePage !== null): ?>
                <p>Try a shorter search or clear a filter to see messages in this folder.</p>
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
        </section>
    <?php else: ?>
        <h2 id="messages-list-heading"><?= $before !== null ? 'Older messages' : ($messageArchiveView ? 'Archived messages' : 'Newest messages') ?></h2>
        <?php if ($before !== null || $nextBefore !== null): ?>
            <nav aria-label="Message page shortcuts">
                <?php if ($before !== null): ?><a class="site-link" href="<?= e($messageFolderStart) ?>">Back to newest messages</a><?php endif; ?>
                <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($messageListUrl($messageFolder, $messageAttention, $nextBefore)) ?>">Browse older messages</a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <ul class="list-unstyled" role="list" aria-labelledby="messages-list-heading">
        <?php foreach ($messages as $item): ?>
            <li><a class="message-card" id="website-message-<?= e((string)$item['id']) ?>" href="<?= e($messageWorkspacePath . '/' . $item['id'] . ($messageListQuery !== '' ? '?' . $messageListQuery : '')) ?>">
                <strong><?= e($item['submitted_name']) ?></strong>
                <span><?= e($item['created_at']) ?> · <?= e($item['page_title']) ?></span>
                <?php if (!empty($item['message_preview'])): ?>
                    <span class="text-break"><?= e($item['message_preview']) ?></span>
                <?php endif; ?>
                <span>Email alert: <?= e(\App\Services\FormsDeliveryService::statusLabel((string)($item['email_state'] ?? 'not_recorded'))) ?></span>
                <span>Read message</span>
            </a></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($messages !== [] && ($before !== null || $nextBefore !== null)): ?>
        <nav aria-label="Message pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($messageFolderStart) ?>">Newest messages</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($messageListUrl($messageFolder, $messageAttention, $nextBefore)) ?>">Older messages</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
