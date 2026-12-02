<?php
// Only fixed, source-owned labels belong in $moduleRecovery. Never render an
// exception, request path, unverified website identity or a retry form here.
$recoveryStatus = $responseStatus ?? $status ?? ((!empty($temporary) || !empty($temporarilyUnavailable)) ? 503 : (!empty($permissionChanged) ? 403 : 404));
$recoveryTemporary = $recoveryStatus >= 500;
$recoveryRestricted = $recoveryStatus === 403;
?>
<section class="site-workspace py-4" id="<?= e($moduleRecovery['id']) ?>" aria-labelledby="<?= e($moduleRecovery['id']) ?>-heading">
    <div class="card p-4 p-md-5">
        <p class="text-muted small fw-semibold mb-2"><?= $recoveryTemporary ? 'Temporarily unavailable' : 'Access unavailable' ?></p>
        <h1 class="h2 mb-3" id="<?= e($moduleRecovery['id']) ?>-heading"><?= e($moduleRecovery['title']) ?></h1>
        <?php if ($recoveryTemporary): ?>
            <p>We could not load <?= e($moduleRecovery['area']) ?> right now. Try opening it again from your dashboard in a moment.</p>
        <?php elseif ($recoveryRestricted): ?>
            <p>Your website permissions may have changed. Return to your dashboard and reopen this website to check the actions available to you.</p>
        <?php else: ?>
            <p>This website or item is not available to your account. Return to your dashboard and open a website you manage.</p>
        <?php endif; ?>
        <?php if ($moduleRecovery['work'] !== ''): ?>
            <p>Keep any draft edits open in their original tab. If <?= e($moduleRecovery['work']) ?> was interrupted, check the latest saved version before trying it again.</p>
        <?php endif; ?>
        <div class="mt-2"><a class="btn btn-primary" href="/dashboard">Back to my websites</a></div>
    </div>
</section>
