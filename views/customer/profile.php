<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/profile' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$autocomplete, $discardSafe, $errors, $field, $form_version] = $scope('autocomplete', 'discardSafe', 'errors', 'field', 'form_version');
    [$label, $message, $profile, $profileFormError, $profileHasNotice] = $scope('label', 'message', 'profile', 'profileFormError', 'profileHasNotice');
    [$profileMessage, $unsaved, $values] = $scope('profileMessage', 'unsaved', 'values');
}
?><?php
$profileMessage = is_string($message ?? null) ? $message : '';
$profileFormError = is_string($errors['form'] ?? null) ? $errors['form'] : '';
$profileHasNotice = $profileMessage !== '' || $profileFormError !== '';
?>
<div class="container site-workspace site-account py-3">
    <header class="site-module-header site-account-hero">
        <div>
            <p class="site-module-eyebrow">Account settings</p>
            <h1>Your account</h1>
            <p class="site-module-description">Manage the names people see across your SiteCritter account.</p>
        </div>
        <a class="btn btn-outline-secondary" href="/dashboard">Dashboard</a>
    </header>
    <div class="site-account-layout">
        <div class="site-account-primary">
            <div id="profile-feedback" class="alert alert-warning" role="alert"<?= $profileHasNotice ? '' : ' hidden' ?>><?= e($profileMessage !== '' ? $profileMessage : $profileFormError) ?></div>
            <p id="profile-comparison" class="site-account-comparison"<?= $profileHasNotice ? '' : ' hidden' ?>>Currently saved: <?= e($profile['full_name']) ?> · <?= e($profile['company_name']) ?>.</p>
            <form class="card site-account-form" id="account-profile" method="post" action="/account" aria-labelledby="profile-names-heading" data-unsaved="<?= $unsaved ? 'true' : 'false' ?>" data-discard-safe="<?= ($discardSafe ?? !$unsaved) ? 'true' : 'false' ?>" data-saved-profile-version="<?= e((string) ($profile['version'] ?? $form_version)) ?>" data-saved-full-name="<?= e($profile['full_name']) ?>" data-saved-company-name="<?= e($profile['company_name']) ?>">
                <div class="card-body">
                    <p class="site-account-section-label">Profile</p>
                    <h2 class="h5" id="profile-names-heading">Edit your names</h2>
                    <p class="site-account-intro">Your business name is shared across your customer account. You can review changes here before saving.</p>
                    <?= csrf_input() ?>
                    <input type="hidden" name="profile_identity" value="<?= e($profile['user_id'] . ':' . $profile['customer_id']) ?>">
                    <input type="hidden" name="profile_version" value="<?= e($form_version) ?>">
                    <?php foreach (['full_name' => ['Full name', 'name'], 'company_name' => ['Business name', 'organization']] as $field => [$label, $autocomplete]): ?>
                        <div class="site-account-field">
                            <label class="form-label" for="profile-<?= e($field) ?>"><?= e($label) ?></label>
                            <input class="form-control" id="profile-<?= e($field) ?>" name="<?= e($field) ?>" autocomplete="<?= e($autocomplete) ?>" value="<?= e($values[$field]) ?>" maxlength="255" required aria-describedby="error-<?= e($field) ?>"<?= isset($errors[$field]) ? ' aria-invalid="true"' : '' ?>>
                            <p class="text-danger" id="error-<?= e($field) ?>" role="alert"<?= isset($errors[$field]) ? '' : ' hidden' ?>><?= e($errors[$field] ?? '') ?></p>
                        </div>
                    <?php endforeach; ?>
                    <p id="profile-save-status" class="site-account-status" role="status"><?= $unsaved ? 'Unsaved account edits. Save before leaving this page.' : 'No unsaved account edits.' ?></p>
                    <?php require __DIR__ . '/partials/profile-reconnect.php'; ?>
                    <div class="site-account-actions" id="profile-actions">
                        <button type="submit" class="btn btn-primary" style="min-height:44px">Save names</button>
                        <button type="button" class="btn btn-outline-secondary" style="min-height:44px" data-profile-discard hidden>Discard unsaved edits</button>
                        <span class="small" id="profile-discard-help" hidden>A save is unconfirmed. Reload saved names before discarding edits.</span>
                        <a href="/account" class="btn btn-outline-secondary d-inline-flex align-items-center justify-content-center" style="min-height:44px">Reload saved names</a>
                    </div>
                </div>
            </form>
        </div>
        <aside class="site-account-aside" aria-label="Account reference">
            <section class="card site-account-email" aria-labelledby="profile-email-heading">
                <div class="card-body">
                    <p class="site-account-section-label">Account reference</p>
                    <h2 class="h5" id="profile-email-heading">Email addresses</h2>
                    <p class="site-account-intro">These addresses can’t be edited on this page.</p>
                    <dl>
                        <div><dt>Sign-in email</dt><dd><?= e($profile['email']) ?></dd></div>
                        <div><dt>Billing email</dt><dd><?= e($profile['billing_email']) ?></dd></div>
                    </dl>
                </div>
            </section>
            <section class="card" aria-labelledby="profile-security-heading">
                <div class="card-body">
                    <p class="site-account-section-label">Security</p>
                    <h2 class="h5" id="profile-security-heading">Password and sign-in</h2>
                    <p class="site-account-intro">Use your sign-in email above to request a one-time password reset link. It expires after 30 minutes.</p>
                    <a class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center" style="min-height:44px" href="/forgot-password">Request a password reset link</a>
                </div>
            </section>
            <section class="card" aria-labelledby="profile-review-heading">
                <div class="card-body">
                    <p class="site-account-section-label">Before making changes</p>
                    <h2 class="h5" id="profile-review-heading">Services and data</h2>
                    <p class="site-account-intro">See which inboxes depend on each site, check open invoices and find your backup records before changing a service or leaving.</p>
                    <a class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center" style="min-height:44px" href="/account/review">Review services and data</a>
                </div>
            </section>
            <details class="site-account-guide">
                <summary>
                    <img src="/assets/sitecritter-guide-mascot.webp" width="48" height="48" alt="" loading="lazy" decoding="async">
                    <span>What changes when I save?</span>
                    <span aria-hidden="true">⌄</span>
                </summary>
                <p>Saving updates your full name and business name across this customer account. Your sign-in and billing email stay as shown above.</p>
            </details>
        </aside>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('account-profile');
    if (!form) return;
    const fields = ['full_name', 'company_name'];
    const controls = Object.fromEntries(fields.map(field => [field, form.elements.namedItem(field)]));
    const status = document.getElementById('profile-save-status');
    const feedback = document.getElementById('profile-feedback');
    const comparison = document.getElementById('profile-comparison');
    const button = form.querySelector('button[type=submit]');
    const actions = document.getElementById('profile-actions');
    const resume = document.getElementById('profile-resume');
    const help = document.getElementById('profile-resume-help');
    const check = document.getElementById('profile-check');
    const discard = form.querySelector('[data-profile-discard]');
    const discardHelp = document.getElementById('profile-discard-help');
    const identity = form.elements.namedItem('profile_identity');
    const version = form.elements.namedItem('profile_version');
    let saved = { full_name: form.dataset.savedFullName, company_name: form.dataset.savedCompanyName };
    let uncertain = form.dataset.unsaved === 'true';
    let dirty = uncertain;
    let submitting = false;
    let pending = false;
    let generation = 0;
    let controller;
    let canDiscard = form.dataset.discardSafe === 'true';
    let confirmedVersion = form.dataset.savedProfileVersion;
    // Keep the submit control in the keyboard sequence while the request is
    // pending. The submit handler below prevents every additional submission,
    // including Enter from a field, until the current acknowledgement arrives.
    const setSavePending = busy => {
        button.classList.toggle('disabled', busy);
        if (busy) {
            button.setAttribute('aria-disabled', 'true');
            form.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-disabled');
            form.removeAttribute('aria-busy');
        }
    };
    const syncDiscard = () => {
        discard.hidden = !dirty;
        discard.disabled = pending || !canDiscard || !dirty;
        discardHelp.hidden = canDiscard;
    };
    const updateDirty = () => { dirty = uncertain || fields.some(field => controls[field].value !== saved[field]); syncDiscard(); };
    const markDirty = () => {
        updateDirty();
        status.textContent = !resume.hidden ? 'Your edits are unsaved.' : pending ? 'Saving names. Any newer edits will remain unsaved.' : dirty ? 'Unsaved account edits. Save before leaving this page.' : 'No unsaved account edits.';
    };
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    const showFeedback = message => { feedback.textContent = message; feedback.hidden = false; };
    const validSnapshot = (value, expectedIdentity) => value && value.identity === expectedIdentity && identity.value === expectedIdentity
        && typeof value.version === 'string' && /^[a-f0-9]{64}$/.test(value.version)
        && fields.every(field => typeof value[field] === 'string' && value[field].length > 0 && value[field].length <= 1020);
    const resumeHint = code => {
        if (code === 401) return 'Sign in to the same account in a new tab. Return here and choose Check account.';
        if (code === 403) return 'This tab needs the original account. In the new tab, switch back to that account, then check again here.';
        return 'Choose Check account to reconnect. If you need to sign in, use the new tab and return here.';
    };
    check.addEventListener('click', async () => {
        if (pending || resume.hidden) return;
        const requestGeneration = ++generation;
        const expectedIdentity = identity.value;
        const requestController = new AbortController();
        controller = requestController;
        const timer = setTimeout(() => requestController.abort(), 15000);
        pending = true;
        check.setAttribute('aria-disabled', 'true');
        help.textContent = 'Checking account…';
        try {
            // Send the form identity only, never the edited names or an old session token.
            const response = await fetch('/account', {
                mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: { Accept: 'application/json', 'X-SiteCritter-Profile': expectedIdentity },
                signal: requestController.signal,
            });
            if (response.headers.get('Content-Type')?.split(';')[0].trim() !== 'application/json') throw new Error();
            const result = await response.json();
            if (requestGeneration !== generation) return;
            if ([401, 403].includes(response.status) && result?.ok === false) {
                help.textContent = resumeHint(response.status);
                return;
            }
            if (response.status !== 200 || result?.ok !== true || result.identity !== expectedIdentity
                || identity.value !== expectedIdentity || typeof result.csrf !== 'string' || !/^[a-f0-9]{64}$/.test(result.csrf)) {
                throw new Error();
            }
            const moveFocus = resume.contains(document.activeElement);
            form.elements.namedItem('_csrf').value = result.csrf;
            // The header's sign-out form belongs to the same authenticated session.
            const signOut = document.querySelector('nav.site-header form[method="post"][action="/logout"] input[type="hidden"][name="_csrf"]');
            if (signOut) signOut.value = result.csrf;
            // Keep the original profile version so edits from another tab still require comparison.
            actions.hidden = false;
            resume.hidden = true;
            feedback.hidden = true;
            status.textContent = 'Account confirmed. Review your edits, then choose Save names.';
            if (moveFocus) controls.full_name.focus();
        } catch {
            if (requestGeneration === generation) help.textContent = 'Couldn’t check your account. Keep this tab open and try again.';
        } finally {
            clearTimeout(timer);
            if (requestGeneration === generation) {
                pending = false;
                check.removeAttribute('aria-disabled');
                updateDirty();
            }
        }
    });
    form.addEventListener('submit', async event => {
        if (!resume.hidden) { event.preventDefault(); return; }
        if (!window.fetch || !window.FormData || !window.AbortController) { submitting = true; return; }
        event.preventDefault();
        if (pending) return;
        const requestGeneration = ++generation;
        const sent = Object.fromEntries(fields.map(field => [field, controls[field].value]));
        const expectedIdentity = identity.value;
        const body = new FormData(form);
        const requestController = new AbortController();
        controller = requestController;
        const timer = setTimeout(() => requestController.abort(), 30000);
        pending = true;
        syncDiscard();
        setSavePending(true);
        feedback.hidden = true;
        comparison.hidden = true;
        for (const field of fields) {
            controls[field].removeAttribute('aria-invalid');
            document.getElementById('error-' + field).hidden = true;
        }
        status.textContent = 'Saving names…';
        try {
            const response = await fetch(form.action, { method: 'POST', body, credentials: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json' }, signal: requestController.signal });
            if (!(response.headers.get('Content-Type') || '').includes('application/json')) throw new Error('Unconfirmed response');
            const result = await response.json();
            if (requestGeneration !== generation) return;
            if (response.status === 200 && result.ok === true && validSnapshot(result.profile, expectedIdentity)) {
                const receipt = result.profile;
                for (const field of fields) {
                    if (controls[field].value === sent[field]) controls[field].value = receipt[field];
                }
                saved = { full_name: receipt.full_name, company_name: receipt.company_name };
                version.value = receipt.version;
                confirmedVersion = receipt.version;
                uncertain = false; canDiscard = true;
                for (const name of document.querySelectorAll('.site-account-name')) name.textContent = receipt.full_name;
                updateDirty();
                status.textContent = dirty ? 'Earlier names saved. Your newer edits are unsaved.' : 'Account names saved.';
            } else if (response.status === 409 && result.ok === false && validSnapshot(result.current, expectedIdentity)) {
                saved = { full_name: result.current.full_name, company_name: result.current.company_name };
                version.value = result.current.version;
                confirmedVersion = result.current.version;
                canDiscard = true;
                comparison.textContent = 'Currently saved: ' + saved.full_name + ' · ' + saved.company_name + '.';
                comparison.hidden = false;
                uncertain = true;
                showFeedback('Your account changed in another tab. Compare the saved names with your edits before saving again.');
                status.textContent = 'Your edits are unsaved. Review the saved names before retrying.';
            } else if (response.status === 422 && result.ok === false && result.errors && typeof result.errors === 'object') {
                for (const field of fields) {
                    if (typeof result.errors[field] !== 'string' || controls[field].value !== sent[field]) continue;
                    const error = document.getElementById('error-' + field);
                    error.textContent = result.errors[field]; error.hidden = false;
                    controls[field].setAttribute('aria-invalid', 'true');
                }
                uncertain = true;
                showFeedback(typeof result.errors.form === 'string' ? result.errors.form : 'The submitted names need correction. Review your edits and save again.');
                status.textContent = 'Your edits are unsaved.';
            } else if ([401, 403, 419].includes(response.status) && result.ok === false) {
                const moveFocus = document.activeElement === button || document.activeElement === document.body;
                uncertain = true; canDiscard = false;
                discardHelp.textContent = 'Reload saved names to discard these edits.';
                showFeedback('Check your account before saving these names.');
                status.textContent = 'Your edits are unsaved.';
                help.textContent = resumeHint(response.status);
                actions.hidden = true;
                resume.hidden = false;
                if (moveFocus) document.getElementById('profile-resume-title').focus();
            } else throw new Error('Unconfirmed response');
        } catch {
            if (requestGeneration !== generation) return;
            uncertain = true; canDiscard = false;
            showFeedback('Saving could not be confirmed. Your edits remain here. Review your account before retrying.');
            status.textContent = 'Save unconfirmed. Your edits remain on this page.';
        } finally {
            clearTimeout(timer);
            if (requestGeneration === generation) {
                pending = false;
                setSavePending(false);
                updateDirty();
            }
        }
    });
    discard.addEventListener('click', () => {
        if (pending || !canDiscard) return;
        for (const field of fields) {
            controls[field].value = saved[field];
            controls[field].removeAttribute('aria-invalid');
            const error = document.getElementById('error-' + field);
            error.textContent = ''; error.hidden = true;
        }
        uncertain = false;
        version.value = confirmedVersion;
        feedback.hidden = true; comparison.hidden = true;
        updateDirty();
        status.textContent = 'Saved names restored on this page. No changes were saved.';
        controls.full_name.focus();
    });
    syncDiscard();
    window.addEventListener('pageshow', event => {
        submitting = false;
        // A newly loaded history entry can restore names without input/change
        // events. Reconcile only the editable values with the rendered baseline;
        // keep server-reported uncertainty and pending BFCache recovery intact.
        if (!event.persisted) {
            if (!uncertain) markDirty();
            return;
        }
        if (!pending) return;
        ++generation;
        controller?.abort();
        if (!resume.hidden) {
            pending = false;
            check.removeAttribute('aria-disabled');
            help.textContent = 'The account check stopped. Choose Check account to try again.';
            return;
        }
        pending = false; uncertain = true; canDiscard = false;
        setSavePending(false);
        showFeedback('Saving could not be confirmed after returning to this page. Review your account before retrying.');
        markDirty();
    });
    window.addEventListener('beforeunload', event => {
        if ((dirty || pending) && !submitting) { event.preventDefault(); event.returnValue = ''; }
    });
})();
</script>
