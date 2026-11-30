<div class="container">
    <h1><?= $temporary ? 'The forum could not load' : 'Forum unavailable' ?></h1>
    <?php if (!empty($permissionChanged)): ?>
        <p>Your website permissions changed. Return to the dashboard and reopen this website.</p>
    <?php else: ?>
        <p><?= $temporary ? 'Try again from your website overview in a moment.' : 'Open a website you manage to find its forum.' ?></p>
    <?php endif; ?>
    <a class="btn btn-primary" href="/dashboard">Back to dashboard</a>
</div>
