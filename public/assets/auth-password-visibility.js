(() => {
    'use strict';

    const reset = [];
    for (const button of document.querySelectorAll('[data-auth-password-toggle]')) {
        const field = document.getElementById(button.getAttribute('aria-controls') || '');
        if (!(field instanceof HTMLInputElement) || field.type !== 'password' || !field.form
            || button.form !== field.form) {
            continue;
        }
        const reveal = visible => {
            field.type = visible ? 'text' : 'password';
            button.textContent = visible ? 'Hide' : 'Show';
            button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        };
        const hide = () => reveal(false);
        hide();
        button.addEventListener('click', () => reveal(field.type === 'password'));
        field.form.addEventListener('submit', hide);
        // Invalid native fields stop the submit event from firing.
        field.form.addEventListener('invalid', hide, true);
        field.form.addEventListener('reset', hide);
        reset.push(hide);
        button.hidden = false;
    }
    const hideAll = () => reset.forEach(hide => hide());
    window.addEventListener('pagehide', hideAll);
    window.addEventListener('pageshow', hideAll);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) hideAll();
    });

    const password = document.getElementById('reset-new-password');
    const confirmation = document.getElementById('reset-confirm-password');
    const status = document.getElementById('reset-match');
    if (!password?.form || password.form !== confirmation?.form || !status) return;

    // Compare only the current inputs. Server validation remains authoritative,
    // including when a password manager fills either field without an input event.
    function checkMatch(reportMismatch) {
        const equal = password.value === confirmation.value;
        const filled = password.value !== '' && confirmation.value !== '';
        const mismatch = filled && !equal && reportMismatch;
        const message = mismatch ? 'Passwords don’t match. Enter the same password in both fields.'
            : filled && equal && password.validity.valid ? 'Passwords match.' : '';
        if (status.textContent !== message) status.textContent = message;
        if (mismatch) confirmation.setAttribute('aria-invalid', 'true');
        else if (!confirmation.hasAttribute('data-entry-invalid')) confirmation.removeAttribute('aria-invalid');
        return !mismatch;
    }

    for (const field of [password, confirmation]) {
        field.addEventListener('input', () => checkMatch(false));
        field.addEventListener('blur', () => checkMatch(true));
    }
    password.form.addEventListener('submit', event => {
        if (!checkMatch(true)) {
            event.preventDefault();
            confirmation.focus();
        }
    });
})();
