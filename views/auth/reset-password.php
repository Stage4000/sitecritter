<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'auth/reset-password' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$reset_error, $reset_token, $reset_valid] = $scope('reset_error', 'reset_token', 'reset_valid');
}
?><div class="site-auth">
    <section class="site-auth-card" aria-labelledby="reset-heading">
        <p class="site-auth-eyebrow">SiteCritter account</p>
        <h1 id="reset-heading">Choose a new password</h1>
        <?php if (!empty($reset_error)): ?><p class="alert alert-danger" role="alert"><?= e($reset_error) ?></p><?php endif; ?>
        <?php if ($reset_valid): ?>
            <p class="site-auth-intro">Use at least 12 characters. After saving, sign in again on each device.</p>
            <form class="site-auth-form" method="post" action="/reset-password">
                <?= csrf_input() ?>
                <input type="hidden" name="token" value="<?= e($reset_token) ?>">
                <div class="mb-3">
                    <label class="form-label" for="reset-new-password">New password</label>
                    <input class="form-control" type="password" id="reset-new-password" name="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="reset-confirm-password">Confirm new password</label>
                    <input class="form-control" type="password" id="reset-confirm-password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="1024" required>
                </div>
                <button class="btn site-auth-submit w-100" type="submit">Save new password</button>
            </form>
        <?php else: ?>
            <p class="site-auth-intro">This link has expired or was already used. Request a new reset link to continue.</p>
            <p><a class="btn site-auth-submit" href="/forgot-password">Request another link</a></p>
        <?php endif; ?>
        <p class="site-auth-alternate"><a href="/login">Back to sign in</a></p>
    </section>
    <?php require __DIR__ . '/partials/welcome-scene.php'; ?>
</div>
