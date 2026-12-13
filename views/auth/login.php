<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'auth/login' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$signup_plan, $signup_plan_id, $support_return] = $scope('signup_plan', 'signup_plan_id', 'support_return');
}
?><div class="site-auth">
    <section class="site-auth-card" aria-labelledby="login-heading">
        <p class="site-auth-eyebrow">SiteCritter account</p>
        <h1 id="login-heading">Sign in</h1>
        <p class="site-auth-intro"><?= isset($signup_plan_id) ? 'Sign in to review your plan. Nothing is ordered when you sign in.' : (isset($support_return) ? 'Sign in again to return to your Support inbox.' : 'Open your SiteCritter control panel.') ?></p>
        <?php require __DIR__ . '/partials/plan-choice.php'; ?>
        <form class="site-auth-form" method="post" action="/login">
            <?= csrf_input() ?>
            <?php if (isset($signup_plan_id)): ?><input type="hidden" name="plan" value="<?= e($signup_plan_id) ?>"><?php endif; ?>
            <?php if (isset($support_return)): ?><input type="hidden" name="support_return" value="<?= e($support_return) ?>"><?php endif; ?>
            <div class="mb-3">
                <label class="form-label" for="login-email">Email</label>
                <input class="form-control" type="email" id="login-email" name="email" autocomplete="username" value="<?= e(old('email')) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="login-password">Password</label>
                <div class="site-auth-password-field">
                    <input class="form-control" type="password" id="login-password" name="password" autocomplete="current-password" required>
                    <button class="btn btn-outline-secondary site-auth-password-toggle" type="button" data-auth-password-toggle
                            aria-controls="login-password" hidden>Show password</button>
                </div>
            </div>
            <button class="btn site-auth-submit w-100" type="submit">Sign in</button>
        </form>
        <div class="site-auth-alternate site-auth-links">
            <a href="/forgot-password">Forgot your password?</a>
            <a href="/register<?= isset($signup_plan_id) ? '?plan=' . e($signup_plan_id) : '' ?>">Create an account</a>
        </div>
    </section>
    <?php require __DIR__ . '/partials/welcome-scene.php'; ?>
</div>
<script src="/assets/auth-password-visibility.js?v=account-recovery-20261213" defer></script>
