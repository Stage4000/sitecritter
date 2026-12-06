const dnsCopyList = document.querySelector('[data-dns-copy-list]');
const dnsCopyStatus = document.querySelector('[data-dns-copy-status]');
if (dnsCopyList && dnsCopyStatus) {
    dnsCopyList.querySelectorAll('[data-dns-copy]').forEach((button) => {
        const code = button.closest('[data-dns-copy-field]')?.querySelector('code');
        if (!code) return;
        button.hidden = false;
        button.addEventListener('click', async () => {
            const label = button.dataset.dnsCopy === 'host' ? 'Host' : 'Value';
            const value = JSON.parse(button.dataset.dnsValue);
            dnsCopyStatus.hidden = false;
            try {
                await navigator.clipboard.writeText(value);
                dnsCopyStatus.textContent = label + ' copied. No DNS record was changed.';
            } catch {
                code.focus();
                const selection = window.getSelection();
                if (selection) {
                    const range = document.createRange();
                    range.selectNodeContents(code);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                dnsCopyStatus.textContent = label + (selection ? ' selected. Use your device’s Copy command.' : ' not copied. Select and copy it manually.');
            }
        });
    });
}
