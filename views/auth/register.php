<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'auth/register' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$signup_plan, $signup_plan_id, $signup_guide] = $scope('signup_plan', 'signup_plan_id', 'signup_guide');
}
require __DIR__ . '/partials/entry-style.php';
?>
<div class="site-auth site-auth-entry site-auth-register">
    <section class="site-auth-card" aria-labelledby="register-heading">
        <h1 id="register-heading">Create your account</h1>
        <div class="entry-notices" data-entry-notices></div>
        <ol class="site-auth-steps" aria-label="Account setup steps">
            <li aria-current="step"><strong>Create account</strong><span class="visually-hidden">Current step</span></li>
            <li><strong><?= !empty($signup_plan['selected']) ? 'Review plans' : 'Check availability' ?></strong><span class="visually-hidden">Next, no order yet</span></li>
        </ol>
        <?php if (isset($signup_plan_id)): ?>
            <?php require __DIR__ . '/partials/plan-choice.php'; ?>
        <?php else: ?>
            <?php require __DIR__ . '/partials/register-plans.php'; ?>
        <?php endif; ?>
        <form class="site-auth-form" method="post" action="/register">
            <?= csrf_input() ?>
            <?php if (isset($signup_plan_id)) require __DIR__ . '/partials/register-plan-hint.php'; ?>
            <fieldset class="site-auth-fields site-auth-owner">
                <legend class="visually-hidden">About you</legend>
                <?php foreach ([
                    'company_name' => ['Business name', 'organization', 'register-company-name'],
                    'full_name' => ['Full name', 'name', 'register-full-name'],
                ] as $field => [$label, $autocomplete, $id]):
                    $retained = old($field);
                    $error = \App\Services\SignupName::issue($retained);
                ?>
                    <div class="entry-field">
                        <label class="form-label" for="<?= e($id) ?>"><?= e($label) ?></label>
                        <input class="form-control" type="text" id="<?= e($id) ?>" name="<?= e($field) ?>" autocomplete="<?= e($autocomplete) ?>"
                               value="<?= e($retained) ?>" maxlength="255" pattern=".*\S.*" required
                               <?php if ($error !== null): ?>aria-invalid="true" data-entry-invalid aria-describedby="<?= e($id) ?>-hint"<?php endif; ?>>
                        <?php if ($error !== null): ?>
                            <div class="form-text" id="<?= e($id) ?>-hint" data-entry-response data-error><?= e($error) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="site-auth-fields">
                <legend class="visually-hidden">Sign-in details</legend>
                <div class="entry-field">
                    <label class="form-label" for="register-email">Email</label>
                    <input class="form-control" type="email" id="register-email" name="email" autocomplete="email" autocapitalize="none" spellcheck="false"
                           value="<?= e(old('email')) ?>" maxlength="254" pattern=".+@.+\..+" title="Use a complete email address like name@example.com" required>
                </div>
                <div class="entry-field">
                    <label class="form-label" for="register-password">Password</label>
                    <div class="site-auth-password-field">
                        <input class="form-control" type="password" id="register-password" name="password" autocomplete="new-password" minlength="10" aria-describedby="register-password-hint" required>
                        <button class="btn btn-outline-secondary site-auth-password-toggle" type="button" data-auth-password-toggle
                                aria-controls="register-password" hidden>Show password</button>
                    </div>
                    <div class="form-text" role="status" id="register-password-hint">Use at least 10 characters.</div>
                </div>
            </fieldset>
            <p class="site-auth-reassurance" id="register-order-note">No order or charge when you sign up.</p>
            <button class="btn site-auth-submit w-100" type="submit" aria-describedby="register-order-note">Create account</button>
        </form>
        <p class="site-auth-alternate">Already have an account? <a href="/login<?= isset($signup_plan_id) ? '?plan=' . e($signup_plan_id) : '' ?>">Sign in</a></p>
    </section>
    <?php require __DIR__ . '/partials/welcome-scene.php'; ?>
</div>
<script src="/assets/auth-password-visibility.js?v=entry-20261214" defer></script>
<script src="/assets/registration.js?v=entry-names-1" defer></script>
