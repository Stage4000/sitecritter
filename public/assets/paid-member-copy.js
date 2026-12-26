// Copy only the explicitly chosen field. Never send, cache, or expose its value in feedback.
(() => {
    'use strict';
    const messages = {
        code: {success: 'Sign-in code copied. Send it separately from the link.',
            selected: 'Code selected. Use your device’s Copy command.',
            manual: 'Could not copy automatically. Select the sign-in code and use your device’s Copy command.'},
        link: {success: 'Member link copied. Send the code separately.',
            selected: 'Link selected. Use your device’s Copy command.',
            manual: 'Could not copy automatically. Select the member link and use your device’s Copy command.'},
    };
    let copying = false;
    const feedback = [];
    for (const panel of document.querySelectorAll('[data-member-copy]')) {
        const message = messages[panel.dataset.memberCopy];
        const field = panel.querySelector('input[readonly], textarea[readonly]');
        const button = panel.querySelector('[data-member-copy-button]');
        const status = panel.querySelector('[data-member-copy-status]');
        if (!message || !field || !button || !status || typeof navigator.clipboard?.writeText !== 'function') continue;
        feedback.push(status);
        button.hidden = false;
        button.addEventListener('click', async () => {
            if (copying) {
                status.textContent = 'A copy is in progress. Try again in a moment.';
                return;
            }
            copying = true;
            const startedWithoutFocus = document.activeElement === document.body;
            let focusMoved = false;
            const noteFocus = () => { focusMoved = true; };
            document.addEventListener('focusin', noteFocus);
            window.addEventListener('blur', noteFocus);
            for (const item of feedback) item.textContent = '';
            status.textContent = 'Copying…';
            try {
                await navigator.clipboard.writeText(field.value);
                status.textContent = message.success;
            } catch {
                const untouchedPointer = startedWithoutFocus && !focusMoved && document.activeElement === document.body;
                if (document.hasFocus() && (document.activeElement === button || untouchedPointer)) {
                    field.focus();
                    field.select();
                    status.textContent = message.selected;
                } else {
                    status.textContent = message.manual;
                }
            } finally {
                document.removeEventListener('focusin', noteFocus);
                window.removeEventListener('blur', noteFocus);
                // A request settled; no sibling action is still waiting.
                for (const item of feedback) if (item !== status) item.textContent = '';
                copying = false;
            }
        });
    }
})();
