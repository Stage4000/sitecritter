<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'auth/forgot-password' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$recovery_available, $publicSupportContact] = $scope('recovery_available', 'publicSupportContact');
}
require __DIR__ . '/partials/entry-style.php';
?>
<div class="site-auth site-auth-entry">
    <section class="site-auth-card" aria-labelledby="recovery-heading">
        <h1 id="recovery-heading">Reset your password</h1>
        <div class="entry-notices" data-entry-notices></div>
        <?php if ($recovery_available): ?>
            <p class="site-auth-intro" id="recovery-help">Use the email address on your account. The reset link works once and expires in 30 minutes.</p>
            <form class="site-auth-form" method="post" action="/forgot-password">
                <?= csrf_input() ?>
                <div class="entry-field">
                    <label class="form-label" for="recovery-email">Email address</label>
                    <input class="form-control" type="email" id="recovery-email" name="email" autocomplete="email" autocapitalize="none" spellcheck="false"
                           maxlength="255" pattern=".+@.+\..+" title="Use a complete email address like name@example.com" aria-describedby="recovery-help" required>
                </div>
                <button class="btn site-auth-submit w-100" type="submit">Send reset link</button>
            </form>
            <p class="entry-delivery"><strong>Waiting for a link?</strong> Check your spam folder and the spelling of your email address.</p>
        <?php else: ?>
            <p class="site-auth-intro">Email recovery is unavailable right now. <?= isset($publicSupportContact) ? 'You can contact SiteCritter for help signing in.' : 'No public support email is listed here. You can return to sign in if you know your password.' ?></p>
        <?php endif; ?>
        <?php if (isset($publicSupportContact)): ?>
            <p class="entry-delivery text-break"><strong>Get help:</strong> <a href="<?= e($publicSupportContact['href']) ?>"><?= e($publicSupportContact['address']) ?></a>. Don’t share your password or reset link.</p>
        <?php endif; ?>
        <p class="site-auth-alternate"><a href="/login">Back to sign in</a></p>
    </section>
    <?php require __DIR__ . '/partials/welcome-scene.php'; ?>
</div>
<script src="/assets/registration.js?v=entry-review-20261225" defer></script>
