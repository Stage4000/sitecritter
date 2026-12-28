// The owner chooses when to copy. No message is sent by the dashboard.
for (const panel of document.querySelectorAll('.dashboard-order .order-support, .site-invoice .invoice-support')) {
    const button = panel.querySelector('button');
    const input = panel.querySelector('textarea');
    const notice = panel.querySelector('[role=status]');
    if (!button || !input || !notice) continue;
    let pending = false;
    button.hidden = false;
    button.addEventListener('click', async () => {
        // Keep native keyboard focus; disabling the active button drops focus.
        if (pending) return;
        pending = true;
        const pointerWithoutFocus = document.activeElement === document.body;
        let movedFocus = false;
        const rememberFocus = () => { movedFocus = true; };
        if (pointerWithoutFocus) document.addEventListener('focusin', rememberFocus);
        button.classList.add('disabled');
        button.setAttribute('aria-disabled', 'true');
        notice.textContent = 'Copying message…';
        try {
            await navigator.clipboard.writeText(input.value);
            notice.textContent = 'Copied. Paste this message when you contact support.';
        } catch {
            // Do not interrupt a payment-status check or move focus into a closed disclosure.
            const untouchedPointer = pointerWithoutFocus && !movedFocus && document.activeElement === document.body && document.hasFocus();
            if (!panel.open || (document.activeElement !== button && !untouchedPointer) || !input.getClientRects().length) {
                notice.textContent = 'Could not copy automatically. Select the message and use your device’s Copy command.';
                return;
            }
            input.focus();
            input.select();
            notice.textContent = 'Copy the selected text using your device’s Copy command.';
        } finally {
            if (pointerWithoutFocus) document.removeEventListener('focusin', rememberFocus);
            pending = false;
            button.removeAttribute('aria-disabled');
            button.classList.remove('disabled');
        }
    });
}
