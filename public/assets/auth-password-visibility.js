(() => {
    'use strict';

    const reset = [];
    for (const button of document.querySelectorAll('[data-auth-password-toggle]')) {
        const field = document.getElementById(button.getAttribute('aria-controls') || '');
        if (!(field instanceof HTMLInputElement) || field.type !== 'password' || !field.form
            || button.form !== field.form) {
            continue;
        }
        const hide = () => {
            field.type = 'password';
            button.textContent = 'Show password';
        };
        button.addEventListener('click', () => {
            if (field.type === 'password') {
                field.type = 'text';
                button.textContent = 'Hide password';
            } else {
                hide();
            }
        });
        field.form.addEventListener('submit', hide);
        reset.push(hide);
        button.hidden = false;
    }
    const hideAll = () => reset.forEach(hide => hide());
    window.addEventListener('pagehide', hideAll);
    window.addEventListener('pageshow', hideAll);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) hideAll();
    });
})();
