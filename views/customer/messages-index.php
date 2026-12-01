<?php
$messageWorkspacePath = '/services/' . (string)$service['id'] . '/forms';
$messageArchiveView = !empty($archiveView);
$messageFolderStart = $messageWorkspacePath . ($messageArchiveView ? '?view=archived' : '');
$messageListQuery = http_build_query(['view'=>$messageArchiveView ? 'archived' : null, 'before'=>$before]);
$messageNextQuery = http_build_query(['view'=>$messageArchiveView ? 'archived' : null, 'before'=>$nextBefore]);
?>
<div class="site-workspace site-messages">
    <p><?= e($website['name']) ?></p>
    <h1>Website messages</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Contact form messages are saved here even if an email alert is delayed, turned off, or not sent.</p>
    <p>Keep messages that need attention in the inbox. You can restore archived messages at any time.</p>
    <nav aria-label="Message folders">
        <a class="site-link<?= !$messageArchiveView ? ' fw-semibold bg-light' : '' ?>" href="<?= e($messageWorkspacePath) ?>" <?= !$messageArchiveView ? 'aria-current="page"' : '' ?>>Inbox</a>
        <a class="site-link<?= $messageArchiveView ? ' fw-semibold bg-light' : '' ?>" href="<?= e($messageWorkspacePath) ?>?view=archived" <?= $messageArchiveView ? 'aria-current="page"' : '' ?>>Archive</a>
    </nav>
    <p>Times are shown as recorded. This screen does not show a timezone.</p>
    <?php if ($messages === []): ?>
        <section class="border rounded p-3 mb-3" aria-labelledby="messages-empty-heading">
            <h2 id="messages-empty-heading"><?= $before !== null ? 'No older messages' : ($messageArchiveView ? 'No archived messages' : 'No messages yet') ?></h2>
            <?php if ($before !== null): ?>
                <p>You’ve reached the end of this folder. Go back to see its newest messages.</p>
                <a class="site-link" href="<?= e($messageFolderStart) ?>">Newest messages</a>
            <?php elseif ($messageArchiveView): ?>
                <p>Messages moved out of the inbox will appear here. Archiving does not delete them.</p>
                <a class="site-link" href="<?= e($messageWorkspacePath) ?>">Return to inbox</a>
            <?php else: ?>
                <p>When someone submits a form on this website, you’ll see their message here.</p>
                <?php if (!empty($canEdit)): ?>
                    <a class="site-link" href="/services/<?= e((string)$service['id']) ?>/builder">Edit website forms in Builder</a>
                <?php endif; ?>
                <a class="site-link" href="/services/<?= e((string)$service['id']) ?>">Website overview</a>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <h2 id="messages-list-heading"><?= $before !== null ? 'Older messages' : ($messageArchiveView ? 'Archived messages' : 'Newest messages') ?></h2>
        <ul class="list-unstyled" role="list" aria-labelledby="messages-list-heading">
        <?php foreach ($messages as $item): ?>
            <li><a class="message-card" href="<?= e($messageWorkspacePath . '/' . $item['id'] . ($messageListQuery !== '' ? '?' . $messageListQuery : '')) ?>">
                <strong><?= e($item['submitted_name']) ?></strong>
                <span><?= e($item['created_at']) ?> · <?= e($item['page_title']) ?></span>
                <span>Email alert: <?= e(\App\Services\FormsDeliveryService::statusLabel((string)($item['email_state'] ?? 'not_recorded'))) ?></span>
                <span>Read message</span>
            </a></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($messages !== [] && ($before !== null || $nextBefore !== null)): ?>
        <nav aria-label="Message pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($messageFolderStart) ?>">Newest messages</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($messageWorkspacePath . '?' . $messageNextQuery) ?>">Older messages</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
