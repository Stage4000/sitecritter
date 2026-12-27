const dnsCopyList = document.querySelector('[data-dns-copy-list]');
const dnsCopyStatus = document.querySelector('[data-dns-copy-status]');
if (dnsCopyList && dnsCopyStatus) {
    let copyPending = false;
    dnsCopyList.querySelectorAll('[data-dns-copy]').forEach((button) => {
        const code = button.closest('[data-dns-copy-field]')?.querySelector('code');
        const record = button.closest('[data-dns-record-context]')?.dataset.dnsRecordContext;
        if (!code || !record) return;
        button.hidden = false;
        button.addEventListener('click', async () => {
            if (copyPending) return;
            const label = button.dataset.dnsCopy === 'host' ? 'Host' : 'Value';
            const value = JSON.parse(button.dataset.dnsValue);
            copyPending = true;
            dnsCopyStatus.hidden = false;
            dnsCopyStatus.textContent = 'Copy in progress: ' + label + ' for ' + record + '.';
            try {
                await navigator.clipboard.writeText(value);
                dnsCopyStatus.textContent = label + ' copied. ' + record + '. No DNS record was changed.';
            } catch {
                // A delayed denial must not move focus away from another record or erase a user's selection.
                if (document.activeElement !== button) {
                    dnsCopyStatus.textContent = label + ' not copied. ' + record + '. Select and copy it manually.';
                    return;
                }
                code.focus();
                const selection = window.getSelection();
                if (selection) {
                    const range = document.createRange();
                    range.selectNodeContents(code);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                dnsCopyStatus.textContent = label + (selection ? ' selected. ' : ' not copied. ') + record
                    + (selection ? '. Use your device’s Copy command.' : '. Select and copy it manually.');
            } finally {
                copyPending = false;
            }
        });
    });
}
