// The owner chooses when to copy. No message is sent by the dashboard.
for (const panel of document.querySelectorAll('.dashboard-order .order-support')) {
    const button = panel.querySelector('button');
    const input = panel.querySelector('textarea');
    const notice = panel.querySelector('[role=status]');
    button.hidden = false;
    button.addEventListener('click', async () => {
        button.disabled = true;
        try {
            await navigator.clipboard.writeText(input.value);
            notice.textContent = 'Copied. Paste this message when you contact support.';
        } catch {
            input.focus();
            input.select();
            notice.textContent = 'Copy the selected text using your device’s Copy command.';
        } finally {
            button.disabled = false;
        }
    });
}
