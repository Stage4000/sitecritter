const note = document.querySelector('#release-address-note');
const copy = document.querySelector('[data-copy-address-note]');
const status = copy?.parentElement.querySelector('[role=status]');

if (note && copy && status) {
    copy.hidden = false;
    copy.addEventListener('click', async () => {
        if (copy.getAttribute('aria-disabled') === 'true') return;
        copy.setAttribute('aria-disabled', 'true');
        status.textContent = '';
        try {
            await navigator.clipboard.writeText(note.value);
            status.textContent = 'Support note copied.';
        } catch {
            if (document.activeElement === copy) {
                note.focus();
                note.select();
            }
            status.textContent = 'Copy the message above using your device’s copy command.';
        } finally {
            copy.removeAttribute('aria-disabled');
        }
    });
}
