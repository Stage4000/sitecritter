<div class="site-auth">
    <section class="site-auth-card" aria-labelledby="register-heading">
        <p class="site-auth-eyebrow">SiteCritter account</p>
        <h1 id="register-heading">Create your customer account</h1>
        <p class="site-auth-intro">Set up your SiteCritter customer account.</p>
        <form class="site-auth-form" method="post" action="/register">
            <?= csrf_input() ?>
            <div class="mb-3">
                <label class="form-label" for="register-company-name">Business name</label>
                <input class="form-control" type="text" id="register-company-name" name="company_name" autocomplete="organization" value="<?= e(old('company_name')) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="register-full-name">Full name</label>
                <input class="form-control" type="text" id="register-full-name" name="full_name" autocomplete="name" value="<?= e(old('full_name')) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="register-email">Email</label>
                <input class="form-control" type="email" id="register-email" name="email" autocomplete="email" value="<?= e(old('email')) ?>" required>
            </div>
            <div class="mb-4">
                <label class="form-label" for="register-password">Password</label>
                <input class="form-control" type="password" id="register-password" name="password" autocomplete="new-password" aria-describedby="register-password-hint" required>
                <div class="form-text" id="register-password-hint">Use at least 10 characters.</div>
            </div>
            <button class="btn site-auth-submit w-100" type="submit">Create account</button>
        </form>
        <p class="site-auth-alternate">Already have an account? <a href="/login">Sign in</a></p>
    </section>
</div>
