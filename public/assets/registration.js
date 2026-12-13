(() => {
    'use strict';

    const form = document.querySelector('.site-auth-register form');
    if (!form) return;

    const prompts = {
        'register-company-name': 'Enter your business name.',
        'register-full-name': 'Enter your full name.',
        'register-email': 'Enter a complete email address like name@example.com.',
    };
    for (const [id, message] of Object.entries(prompts)) {
        const field = document.getElementById(id);
        const hint = document.createElement('div');
        hint.id = id + '-hint';
        hint.className = 'form-text';
        hint.dataset.error = '';
        hint.setAttribute('role', 'status');
        field.after(hint);
        const validate = () => {
            if (field.validity.valid) {
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
                hint.textContent = '';
            } else {
                field.setAttribute('aria-invalid', 'true');
                field.setAttribute('aria-describedby', hint.id);
                hint.textContent = message;
            }
        };
        field.addEventListener('invalid', validate);
        field.addEventListener('blur', () => { if (field.value) validate(); });
        field.addEventListener('input', () => { if (hint.textContent && field.validity.valid) validate(); });
    }

    const password = document.getElementById('register-password');
    const hint = document.getElementById('register-password-hint');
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
