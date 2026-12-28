<style>
    .site-auth-register .register-plan-hint {
        display: flex; gap: .625rem; align-items: center; min-height: 44px; margin: -.5rem 0 .5rem;
        color: var(--auth-ink); font-size: .9rem; font-weight: 600; cursor: pointer;
    }
    .register-plan-hint input {
        flex: none; width: 24px; height: 44px; margin: 0; accent-color: var(--auth-accent);
    }
    .register-plan-hint input:focus-visible { outline: 3px solid var(--auth-accent); outline-offset: 0; border-radius: .25rem; }
    @container entry (18rem < width < 20rem) {
        .site-auth-register h1 { font-size: 1.48rem; }
        .site-auth-register .site-auth-steps li { padding-block-end: .25rem; }
    }
    @container entry (max-width: 24rem) {
        .site-auth-register .site-auth-steps { margin-block: .5rem; }
        .site-auth-register .register-plan-hint { margin-block-end: .125rem; }
        .site-auth-register .entry-field .form-label { margin-block-end: .25rem; }
        .site-auth-register .entry-field, .site-auth-register #register-order-note { margin-block-end: .5rem; }
    }
</style>
<label class="register-plan-hint">
    <input type="checkbox" name="plan" value="<?= e($signup_plan_id) ?>" checked>
    Keep this plan for review
</label>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const hint = document.querySelector('.register-plan-hint input');
    const current = document.querySelector('.site-auth-register [data-current-plan]');
    if (!hint || !current) return;
    const entries = document.querySelectorAll(
        ':is(.site-header-actions, .site-auth-alternate) :is(a[href^="/login?plan="], a[href^="/register?plan="])'
    );
    // The checkbox determines the native POST. Mirror that choice in the links
    // without navigating away from corrections or copying any account fields.
    hint.addEventListener('change', () => {
        const query = hint.checked ? '?plan=' + hint.value : '';
        history.replaceState(history.state, '', '/register' + query);
        for (const entry of entries) entry.setAttribute('href', entry.pathname + query);
    });
    current.addEventListener('change', () => { hint.checked = true; });
});
</script>
