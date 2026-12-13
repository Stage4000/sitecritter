<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'auth/forgot-password' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$recovery_available] = $scope('recovery_available');
}
?><div class="site-auth">
    <section class="site-auth-card" aria-labelledby="recovery-heading">
        <p class="site-auth-eyebrow">Account recovery</p>
        <h1 id="recovery-heading">Reset your password</h1>
        <?php if ($recovery_available): ?>
            <p class="site-auth-intro" id="recovery-help">Enter the email you use to sign in. The reset link works once and expires in 30 minutes.</p>
            <form class="site-auth-form" method="post" action="/forgot-password">
                <?= csrf_input() ?>
                <div class="mb-3">
                    <label class="form-label" for="recovery-email">Email address</label>
                    <input class="form-control" type="email" id="recovery-email" name="email" autocomplete="email" maxlength="255" aria-describedby="recovery-help" required>
                </div>
                <button class="btn site-auth-submit w-100" type="submit">Send reset link</button>
            </form>
            <p class="site-auth-alternate">If the email does not arrive, check your spam folder or ask support for help.</p>
        <?php else: ?>
            <p class="site-auth-intro">Email recovery is unavailable right now. Please contact SiteCritter support for help signing in.</p>
        <?php endif; ?>
        <p class="site-auth-alternate"><a href="/login">Back to sign in</a></p>
    </section>
    <?php require __DIR__ . '/partials/welcome-scene.php'; ?>
</div>
