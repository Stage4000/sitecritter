<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'auth/reset-password' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$reset_error, $reset_token, $reset_unavailable, $reset_valid, $publicSupportContact] = $scope('reset_error', 'reset_token', 'reset_unavailable', 'reset_valid', 'publicSupportContact');
}
require __DIR__ . '/partials/entry-style.php';
?>
<div class="site-auth site-auth-entry">
    <section class="site-auth-card" aria-labelledby="reset-heading">
        <h1 id="reset-heading"><?= !empty($reset_unavailable) ? 'Password reset unavailable' : ($reset_valid ? 'Choose a new password' : 'Try a new reset link') ?></h1>
        <div class="entry-notices" data-entry-notices><?php if (!empty($reset_error)): ?>
            <p class="alert site-notice site-notice--danger" role="alert"><?= e($reset_error) ?></p>
        <?php endif; ?></div>
        <?php if (!empty($reset_unavailable)): ?>
            <?php if (isset($publicSupportContact)): ?>
                <p class="entry-delivery text-break"><strong>Get help:</strong> <a href="<?= e($publicSupportContact['href']) ?>"><?= e($publicSupportContact['address']) ?></a>. Don’t share your password or reset link.</p>
            <?php else: ?>
                <p class="entry-delivery">No public support email is listed here.</p>
            <?php endif; ?>
            <a class="btn site-auth-submit w-100" href="/login">Back to sign in</a>
        <?php elseif ($reset_valid): ?>
            <p class="site-auth-intro">After saving, sign in again on each device.</p>
            <form class="site-auth-form" method="post" action="/reset-password">
                <?= csrf_input() ?>
                <input type="hidden" name="token" value="<?= e($reset_token) ?>">
                <div class="entry-field">
                    <label class="form-label" id="reset-new-label" for="reset-new-password">New password</label>
                    <div class="site-auth-password-field">
                        <input class="form-control" type="password" id="reset-new-password" name="password" autocomplete="new-password" minlength="12" maxlength="1024" aria-describedby="reset-length" required>
                        <button class="btn btn-outline-secondary site-auth-password-toggle" type="button" data-auth-password-toggle
                                aria-controls="reset-new-password" aria-describedby="reset-new-label" hidden>Show password</button>
                    </div>
                    <div id="reset-length" class="form-text">Use at least 12 characters.</div>
                </div>
                <div class="entry-field">
                    <label class="form-label" id="reset-confirm-label" for="reset-confirm-password">Confirm new password</label>
                    <div class="site-auth-password-field">
                        <input class="form-control" type="password" id="reset-confirm-password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="1024" aria-describedby="reset-match" required>
                        <button class="btn btn-outline-secondary site-auth-password-toggle" type="button" data-auth-password-toggle
                                aria-controls="reset-confirm-password" aria-describedby="reset-confirm-label" hidden>Show password</button>
                    </div>
                    <div id="reset-match" class="form-text" role="status"></div>
                </div>
                <button class="btn site-auth-submit w-100" type="submit">Save new password</button>
            </form>
            <script src="/assets/auth-password-visibility.js?v=recovery-feedback-20261225" defer></script>
        <?php else: ?>
            <?php if (empty($reset_error)): ?>
                <p class="site-auth-intro">This link has expired or was already used. Request a new reset link to continue.</p>
            <?php endif; ?>
            <a class="btn site-auth-submit w-100" href="/forgot-password">Request another link</a>
        <?php endif; ?>
        <?php if (empty($reset_unavailable)): ?>
            <p class="site-auth-alternate"><a href="/login">Back to sign in</a></p>
        <?php endif; ?>
    </section>
    <?php require __DIR__ . '/partials/welcome-scene.php'; ?>
</div>
<script src="/assets/registration.js?v=entry-review-20261225" defer></script>
