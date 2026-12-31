(() => {
    'use strict';
    const root = document.querySelector('.store-destinations');
    if (!root) return;

    const filter = root.querySelector('[data-product-filter]');
    const rows = [...root.querySelectorAll('#store-products li')];
    if (filter && rows.length > 1) {
        const search = filter.querySelector('input');
        const status = filter.querySelector('[role="status"]');
        const entries = rows.map(row => ({
            row,
            title: row.querySelector('summary').textContent.toLowerCase()
        }));
        function update() {
            const words = search.value.toLowerCase().trim().split(/\s+/);
            let matches = 0;
            for (const {row, title} of entries) {
                row.hidden = !words.every(word => title.includes(word));
                if (!row.hidden) matches++;
            }
            status.textContent = matches
                ? matches + ' of ' + rows.length + ' products shown.'
                : 'No published products match. Clear search to see all products.';
        }
        search.addEventListener('input', update);
        filter.querySelector('button').addEventListener('click', () => {
            search.value = '';
            update();
            search.focus();
        });
        update();
        filter.hidden = false;
    }

    // Leave the read-only addresses and visitor links usable without clipboard access.
    if (typeof navigator.clipboard?.writeText !== 'function') return;
    for (const destination of root.querySelectorAll('[data-destination]')) {
        const copy = destination.querySelector('button');
        const address = destination.querySelector('input[readonly]');
        const status = destination.querySelector('[role="status"]');
        copy.hidden = false;
        copy.addEventListener('click', async () => {
            if (copy.getAttribute('aria-disabled') === 'true') return;
            copy.setAttribute('aria-disabled', 'true');
            status.textContent = 'Copying address…';
            try {
                await navigator.clipboard.writeText(address.value);
                status.textContent = 'Address copied. Paste it in your Builder tab.';
            } catch {
                if (document.hasFocus() && document.activeElement === copy) {
                    address.focus();
                    address.select();
                    status.textContent = 'Address selected. Use your browser’s Copy command.';
                } else {
                    status.textContent = 'Select the address above and use your browser’s Copy command.';
                }
            } finally {
                copy.removeAttribute('aria-disabled');
            }
        });
    }
})();
