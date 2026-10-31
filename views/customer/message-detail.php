<div class="site-workspace">
    <p><?= e($website['name']) ?></p>
    <h1>Message from <?= e($message['submitted_name']) ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forms<?= $before !== null ? '?before=' . e((string)$before) : '' ?>">Back to messages</a>
    <p>Saved in your inbox. Email notifications are not available yet.</p>
    <p>Times are shown as recorded by this website.</p>
    <dl>
        <dt>Received (website time)</dt><dd><?= e($message['created_at']) ?></dd>
        <dt>From website page</dt><dd><?= e($message['page_title']) ?></dd>
        <dt>Email address</dt><dd><?= e($message['submitted_email']) ?></dd>
        <dt>Phone number</dt><dd><?= e((string)($message['submitted_phone'] ?: 'Not provided')) ?></dd>
    </dl>
    <h2>Message</h2>
    <div class="message-body"><?= e($message['submitted_message']) ?></div>
    <p>To reply, copy the email address into your usual email app. Nothing is sent from this page.</p>
</div>
