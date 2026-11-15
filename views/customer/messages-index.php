<div class="site-workspace">
    <p><?= e($website['name']) ?></p>
    <h1>Website messages</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Messages sent through your website’s contact form are saved here.</p>
    <p>Check this inbox for every message. Email alert status is shown separately; a saved message does not depend on email delivery.</p>
    <p>Times are shown as recorded by this website.</p>
    <?php if ($messages === []): ?>
        <h2><?= $before === null ? 'No messages yet' : 'No older messages' ?></h2>
        <p><?= $before === null ? 'When someone sends your website’s contact form, their message will appear here. You can return to your website overview below.' : 'You have reached the end of the saved messages. Return to the newest messages below.' ?></p>
        <a class="site-link" href="/services/<?= e((string)$service['id']) ?>">Website overview</a>
    <?php else: ?>
        <h2><?= $before === null ? 'Newest messages' : 'Older messages' ?></h2>
        <?php foreach ($messages as $item): ?>
            <a class="message-card" href="/services/<?= e((string)$service['id']) ?>/forms/<?= e((string)$item['id']) ?><?= $before !== null ? '?before=' . e((string)$before) : '' ?>">
                <strong><?= e($item['submitted_name']) ?></strong>
                <span><?= e($item['created_at']) ?> · <?= e($item['page_title']) ?></span>
                <span><?= e(\App\Services\FormsDeliveryService::statusLabel((string)($item['email_state'] ?? 'not_recorded'))) ?></span>
                <span>Read message</span>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>
    <nav aria-label="Message pages">
        <?php if ($before !== null): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forms">Newest messages</a><?php endif; ?>
        <?php if ($nextBefore !== null): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forms?before=<?= e((string)$nextBefore) ?>">Older messages</a><?php endif; ?>
    </nav>
</div>
