<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'auth/register' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$signup_plan, $signup_plan_id] = $scope('signup_plan', 'signup_plan_id');
}
?><div class="site-auth">
    <section class="site-auth-card" aria-labelledby="register-heading">
        <p class="site-auth-eyebrow">SiteCritter account</p>
        <h1 id="register-heading">Create your customer account</h1>
        <p class="site-auth-intro">Start with your account. You’ll review your plan before placing an order.</p>
        <ol class="site-auth-steps" aria-label="Account setup steps">
            <li aria-current="step"><strong>Create account</strong><span>Current step</span></li>
            <li><strong>Review plans</strong><span>Next, no order yet</span></li>
        </ol>
        <?php require __DIR__ . '/partials/plan-choice.php'; ?>
        <form class="site-auth-form" method="post" action="/register">
            <?= csrf_input() ?>
            <?php if (isset($signup_plan_id)): ?><input type="hidden" name="plan" value="<?= e($signup_plan_id) ?>"><?php endif; ?>
            <fieldset class="site-auth-fields">
                <legend>About you</legend>
                <div class="mb-3">
                    <label class="form-label" for="register-company-name">Business name</label>
                    <input class="form-control" type="text" id="register-company-name" name="company_name" autocomplete="organization" value="<?= e(old('company_name')) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="register-full-name">Full name</label>
                    <input class="form-control" type="text" id="register-full-name" name="full_name" autocomplete="name" value="<?= e(old('full_name')) ?>" required>
                </div>
            </fieldset>
            <fieldset class="site-auth-fields">
                <legend>Sign-in details</legend>
                <div class="mb-3">
                    <label class="form-label" for="register-email">Email</label>
                    <input class="form-control" type="email" id="register-email" name="email" autocomplete="email" value="<?= e(old('email')) ?>" required>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="register-password">Password</label>
                    <div class="site-auth-password-field">
                        <input class="form-control" type="password" id="register-password" name="password" autocomplete="new-password" minlength="10" aria-describedby="register-password-hint" required>
                        <button class="btn btn-outline-secondary site-auth-password-toggle" type="button" data-auth-password-toggle
                                aria-controls="register-password" hidden>Show password</button>
                    </div>
                    <div class="form-text" id="register-password-hint">Use at least 10 characters.</div>
                </div>
            </fieldset>
            <p class="site-auth-reassurance">Creating an account does not place an order or charge you.</p>
            <button class="btn site-auth-submit w-100" type="submit">Create account</button>
        </form>
        <p class="site-auth-alternate">Already have an account? <a href="/login<?= isset($signup_plan_id) ? '?plan=' . e($signup_plan_id) : '' ?>">Sign in</a></p>
    </section>
    <?php require __DIR__ . '/partials/welcome-scene.php'; ?>
</div>
<script src="/assets/auth-password-visibility.js" defer></script>
