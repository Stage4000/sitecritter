<?php
$messageWorkspacePath = '/services/' . (string)$service['id'] . '/forms';
$messageArchiveView = !empty($archiveView);
$messageListQuery = http_build_query(['view'=>$messageArchiveView ? 'archived' : null, 'before'=>$before]);
$messageNextQuery = http_build_query(['view'=>$messageArchiveView ? 'archived' : null, 'before'=>$nextBefore]);
?>
<div class="site-workspace">
    <p><?= e($website['name']) ?></p>
    <h1>Website messages</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Messages sent through your website’s contact form are saved here.</p>
    <p>Keep messages that need attention in the inbox. You can restore archived messages at any time.</p>
    <nav aria-label="Message folders">
        <a class="site-link<?= !$messageArchiveView ? ' fw-semibold bg-light' : '' ?>" href="<?= e($messageWorkspacePath) ?>" <?= !$messageArchiveView ? 'aria-current="page"' : '' ?>>Inbox</a>
        <a class="site-link<?= $messageArchiveView ? ' fw-semibold bg-light' : '' ?>" href="<?= e($messageWorkspacePath) ?>?view=archived" <?= $messageArchiveView ? 'aria-current="page"' : '' ?>>Archive</a>
    </nav>
    <p>Times are shown as recorded. This screen does not show a timezone.</p>
    <?php if ($messages === []): ?>
        <h2><?= $before !== null ? 'No older messages' : ($messageArchiveView ? 'No archived messages' : 'No messages yet') ?></h2>
        <p><?= $before !== null ? 'You have reached the end of this folder.' : ($messageArchiveView ? 'Messages you archive will appear here.' : 'New contact form messages appear here. You can find earlier messages in the archive.') ?></p>
        <a class="site-link" href="/services/<?= e((string)$service['id']) ?>">Website overview</a>
    <?php else: ?>
        <h2><?= $before !== null ? 'Older messages' : ($messageArchiveView ? 'Archived messages' : 'Newest messages') ?></h2>
        <?php foreach ($messages as $item): ?>
            <a class="message-card" href="<?= e($messageWorkspacePath . '/' . $item['id'] . ($messageListQuery !== '' ? '?' . $messageListQuery : '')) ?>">
                <strong><?= e($item['submitted_name']) ?></strong>
                <span><?= e($item['created_at']) ?> · <?= e($item['page_title']) ?></span>
                <span><?= e(\App\Services\FormsDeliveryService::statusLabel((string)($item['email_state'] ?? 'not_recorded'))) ?></span>
                <span>Read message</span>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>
    <nav aria-label="Message pages">
        <?php if ($before !== null): ?><a class="site-link" href="<?= e($messageWorkspacePath . ($messageArchiveView ? '?view=archived' : '')) ?>">Newest messages</a><?php endif; ?>
        <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($messageWorkspacePath . '?' . $messageNextQuery) ?>">Older messages</a><?php endif; ?>
    </nav>
</div>
