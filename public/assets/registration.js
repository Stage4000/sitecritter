(() => {
    'use strict';

    // Account entry shares the same server-rendered forms with and without JavaScript.
    const card = document.querySelector('.site-auth-entry .site-auth-card');
    if (!card) return;

    // Keep the original escaped notice and its live-region role. Only move flash
    // messages into the card. A scheduled maintenance alert stays in the layout.
    const notices = card.querySelector('[data-entry-notices]');
    const main = card.closest('#sitecritter-app-main');
    if (notices && main) {
        notices.prepend(...main.querySelectorAll(':scope > .container > .site-notice'));
        const error = notices.querySelector('[role="alert"]');
        const alternate = card.querySelector('.site-auth-register .site-auth-alternate');
        if (error && alternate) notices.append(alternate);
        const first = error || notices.querySelector('[role="status"]');
        if (first && document.activeElement === document.body && !location.hash) {
            first.tabIndex = -1;
            first.focus({preventScroll: true});
            first.scrollIntoView({block: 'nearest'});
        }
    }

    const form = card.querySelector('.site-auth-form');
    if (!form) return;

    const prompts = {
        'register-company-name': 'Enter your business name.',
        'register-full-name': 'Enter your full name.',
        'register-email': 'Enter a complete email address like name@example.com.',
        'register-password': 'Enter a password.',
        'login-email': 'Enter the email you use to sign in.',
        'login-password': 'Enter your password.',
        'recovery-email': 'Enter your account email address.',
        'reset-new-password': 'Enter a new password.',
        'reset-confirm-password': 'Enter your new password again.',
    };
    const fields = Array.from(form.querySelectorAll('.entry-field input[required]'))
        .filter(field => Object.hasOwn(prompts, field.id));

    const summary = document.createElement('div');
    summary.className = 'entry-summary';
    summary.setAttribute('role', 'group');
    summary.tabIndex = -1;
    summary.hidden = true;
    form.prepend(summary);

    // Native validation still blocks submission. Collect its invalid events
    // before moving focus once, even if several fields need attention.
    let pending;
    let attempted = false;
    function summarize(focus) {
        const invalid = fields.filter(field => field.hasAttribute('data-entry-invalid'));
        if (invalid.length < 2) {
            summary.hidden = true;
            summary.replaceChildren();
            if (focus) invalid[0]?.focus();
            return;
        }
        const title = document.createElement('strong');
        title.textContent = 'Check these ' + invalid.length + ' fields';
        summary.setAttribute('aria-label', title.textContent);
        summary.replaceChildren(title);
        for (const field of invalid) {
            const link = document.createElement('button');
            link.type = 'button';
            link.textContent = field.labels[0].textContent;
            link.addEventListener('click', () => field.focus());
            summary.append(link);
        }
        summary.hidden = false;
        if (focus) summary.focus();
    }

    const updates = [];
    for (const field of fields) {
        const container = field.closest('.entry-field');
        // A rejected name already has a described hint in the native form.
        // Reuse it until this field is edited, even if HTML validity passes.
        const response = container.querySelector('[data-entry-response]');
        const original = response ? null : field.getAttribute('aria-describedby');
        const hint = response || document.createElement('div');
        hint.id = field.id + (original ? '-error' : '-hint');
        hint.className = 'form-text';
        hint.dataset.error = '';
        hint.setAttribute('role', 'status');
        if (!response) container.append(hint);
        let retained = Boolean(response);

        function update() {
            if (retained) return;
            const validity = field.validity;
            if (validity.valid) {
                if (!field.hasAttribute('data-entry-invalid')) return;
                field.removeAttribute('data-entry-invalid');
                // A corrected native rule must not clear a separate password
                // confirmation mismatch owned by the recovery form.
                if (!field.hasAttribute('data-auth-password-mismatch')) field.removeAttribute('aria-invalid');
                if (original) field.setAttribute('aria-describedby', original);
                else field.removeAttribute('aria-describedby');
                hint.textContent = '';
                return;
            }
            let message = prompts[field.id];
            if (field.type === 'email' && (validity.typeMismatch || validity.patternMismatch)) {
                message = 'Enter a complete email address like name@example.com.';
            }
            if (validity.tooShort) message = 'Use at least ' + field.minLength + ' characters.';
            if (validity.tooLong) message = 'Use up to ' + field.maxLength + ' characters.';
            field.setAttribute('data-entry-invalid', '');
            field.setAttribute('aria-invalid', 'true');
            // The visible new-password length hint already describes this case.
            if (validity.tooShort && (field.id === 'register-password' || field.id === 'reset-new-password')) {
                hint.textContent = '';
                field.setAttribute('aria-describedby', original);
                return;
            }
            field.setAttribute('aria-describedby', [hint.id, original].filter(Boolean).join(' '));
            if (hint.textContent !== message) hint.textContent = message;
        }

        updates.push(() => { if (field.hasAttribute('data-entry-invalid')) update(); });
        field.addEventListener('invalid', event => {
            attempted = true;
            update();
            event.preventDefault();
            clearTimeout(pending);
            pending = setTimeout(() => {
                updates.forEach(refresh => refresh());
                summarize(true);
            }, 0);
        });
        field.addEventListener('blur', event => {
            if (event.relatedTarget?.type !== 'submit' && !field.validity.valueMissing) update();
        });
        field.addEventListener('input', () => {
            retained = false;
            const wasInvalid = field.hasAttribute('data-entry-invalid');
            if (!attempted && !wasInvalid) return;
            update();
            // After a validation attempt, a corrected field may become
            // invalid again. Keep the existing summary truthful without
            // moving focus or recreating its shortcuts on every keystroke.
            if ((attempted || !summary.hidden) && wasInvalid !== field.hasAttribute('data-entry-invalid')) summarize(false);
        });
        // Only check retained nonempty details after a server-side error.
        if (notices?.querySelector('[role="alert"]') && !field.validity.valueMissing) update();
    }

    const password = form.querySelector('#register-password');
    const hint = form.querySelector('#register-password-hint');
    if (!password || !hint) return;
    const requirement = hint.textContent;
    // Announce only a threshold change. Never copy the password or its length into the DOM.
    const report = () => {
        const met = password.value.length >= password.minLength;
        if (hint.hasAttribute('data-met') === met) return;
        hint.toggleAttribute('data-met', met);
        hint.textContent = met ? 'Minimum length met.' : requirement;
    };
    password.addEventListener('input', report);
    window.addEventListener('pageshow', report);
})();
