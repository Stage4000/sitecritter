(() => {
    'use strict';

    // All mail setup notes share one clipboard. Do not let a slower overview
    // copy race a newer mailbox-specific copy, or imply the old note is current.
    const panels = [...document.querySelectorAll('[data-mail-settings-copy]')];
    let pending = null;
    for (const panel of panels) {
        const text = panel.querySelector('textarea');
        const button = panel.querySelector('[data-mail-copy-button]');
        const status = panel.querySelector('[data-mail-copy-status]');
        if (!text || !button || !status) continue;

        button.hidden = false;
        button.addEventListener('click', async () => {
            if (pending !== null) {
                if (pending !== panel) {
                    status.textContent = 'Copy not started because another setup note was pending. Choose Copy settings again once it finishes.';
                }
                return;
            }
            pending = panel;
            for (const other of panels) {
                const previous = other.querySelector('[data-mail-copy-status]');
                if (other !== panel && previous) previous.textContent = '';
            }
            status.textContent = 'Copying mail app settings…';
            try {
                await navigator.clipboard.writeText(text.value);
                status.textContent = 'Mail app settings copied.';
            } catch {
                if (!panel.open || document.activeElement !== button) {
                    status.textContent = 'Could not copy automatically. Select the setup note and use your device’s Copy command.';
                    return;
                }
                text.focus();
                text.select();
                status.textContent = 'Settings selected. Use your device’s Copy command.';
            } finally {
                pending = null;
            }
        });
    }
})();
