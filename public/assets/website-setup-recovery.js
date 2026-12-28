(() => {
    const note = document.getElementById('website-setup-note');
    if (!note || !navigator.clipboard?.writeText) return;

    const button = note.querySelector('button');
    const message = note.querySelector('textarea');
    const status = note.querySelector('[role="status"]');
    button.hidden = false;
    button.addEventListener('click', async () => {
        if (button.hasAttribute('aria-disabled')) return;
        button.setAttribute('aria-disabled', 'true');
        status.textContent = 'Copying…';
        try {
            await navigator.clipboard.writeText(message.value);
            status.textContent = 'Message copied. Nothing has been sent.';
        } catch {
            status.textContent = 'Copy unavailable. Select the message and copy it manually.';
            if (note.open && document.activeElement === button) {
                message.focus();
                message.select();
            }
        } finally {
            button.removeAttribute('aria-disabled');
        }
    });
})();
