(() => {
    'use strict';
    const button = document.querySelector('[data-member-code-toggle]');
    if (!(button instanceof HTMLButtonElement)) return;
    const code = document.getElementById(button.getAttribute('aria-controls') || '');
    if (!(code instanceof HTMLInputElement) || code.type !== 'password' || !code.form || button.form !== code.form) return;
    const hide = () => {
        code.type = 'password';
        button.textContent = 'Show code';
        button.setAttribute('aria-pressed', 'false');
    };
    button.addEventListener('click', () => {
        if (code.type === 'password') {
            code.type = 'text';
            button.textContent = 'Hide code';
            button.setAttribute('aria-pressed', 'true');
        } else hide();
    });
    code.form.addEventListener('submit', hide);
    window.addEventListener('pagehide', hide);
    window.addEventListener('pageshow', hide);
    document.addEventListener('visibilitychange', () => { if (document.hidden) hide(); });
    button.hidden = false;
})();
