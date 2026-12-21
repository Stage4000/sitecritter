document.querySelectorAll('[data-mail-settings-copy]').forEach((panel) => {
    const text = panel.querySelector('textarea');
    const button = panel.querySelector('[data-mail-copy-button]');
    const status = panel.querySelector('[data-mail-copy-status]');
    if (!text || !button || !status) return;

    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(text.value);
            status.textContent = 'Mail app settings copied.';
        } catch {
            if (!panel.open) return;
            if (document.activeElement !== button) {
                status.textContent = 'Could not copy automatically. Select the setup note and use your device’s Copy command.';
                return;
            }
            text.focus();
            text.select();
            status.textContent = 'Settings selected. Use your device’s Copy command.';
        }
    });
});
