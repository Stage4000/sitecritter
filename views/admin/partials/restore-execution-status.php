<?php if (($restore['status'] ?? null) === 'running'): ?>
    <p class="alert alert-warning mt-2 mb-0 restore-execution-warning" role="status">
        This restore is running or its outcome is unconfirmed. Automatic takeover is disabled.
        Verify the previous worker has stopped and review the website before arranging recovery.
    </p>
<?php endif; ?>
<?php if (($duration = \App\Services\BackupRecoveryScope::savedExecutionTime($restore)) !== null): ?>
    <p class="small text-muted mt-2 mb-0">Recorded execution time: <?= e($duration) ?>. This does not measure website downtime.</p>
<?php endif; ?>
