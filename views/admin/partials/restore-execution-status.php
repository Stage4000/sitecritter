<?php if (($restore['status'] ?? null) === 'running'): ?>
    <p class="alert alert-warning mt-2 mb-0" role="status">
        This restore is running or its outcome is unconfirmed. Automatic takeover is disabled.
        Verify the previous worker has stopped and review the website before arranging recovery.
    </p>
<?php endif; ?>
