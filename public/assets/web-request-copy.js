(() => {
    const field = document.getElementById('web-request-receipt');
    const button = document.getElementById('web-request-copy');
    const feedback = document.getElementById('web-request-feedback');
    if (!field || !button || !feedback) return;

    button.hidden = false;
    button.addEventListener('click', async () => {
        if (button.getAttribute('aria-disabled') === 'true') return;
        button.setAttribute('aria-disabled', 'true');
        feedback.textContent = 'Copying…';
        try {
            await navigator.clipboard.writeText(field.value);
            feedback.textContent = 'Web request code copied.';
        } catch {
            // A delayed permission prompt must not pull focus back to this panel.
            if (document.activeElement === button && document.hasFocus()) {
                field.focus();
                field.select();
                feedback.textContent = 'Code selected. Use your device’s Copy command.';
            } else {
                feedback.textContent = 'Select the web request code and copy it manually.';
            }
        } finally {
            button.removeAttribute('aria-disabled');
        }
    });
})();
