(() => {
    const root = document.querySelector('[data-builder-font-catalog]');
    if (!root) return;
    const controls = root.querySelector('[data-font-controls]');
    const query = root.querySelector('#builder-font-query');
    const category = root.querySelector('#builder-font-category');
    const status = root.querySelector('[data-font-status]');
    const results = root.querySelector('[data-font-results]');
    const previous = root.querySelector('[data-font-previous]');
    const next = root.querySelector('[data-font-next]');
    const size = 20;
    let families = null;
    let loading = false;
    let offset = 0;

    function refresh() {
        if (!families) return;
        const needle = query.value.trim().toLowerCase();
        const matches = families.filter(([label, style]) =>
            (!category.value || style === category.value) && label.toLowerCase().includes(needle));
        const shown = matches.slice(offset, offset + size);
        results.replaceChildren(...shown.map(([label]) => {
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.textContent = label;
            link.href = 'https://fonts.google.com/specimen/' + encodeURIComponent(label).replaceAll('%20', '+');
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.setAttribute('aria-label', label + ' specimen on Google Fonts (opens in a new tab)');
            item.append(link);
            return item;
        }));
        status.textContent = matches.length
            ? (offset + 1) + '–' + (offset + shown.length) + ' of ' + matches.length.toLocaleString() + ' font families'
            : 'No fonts match. Try another spelling or choose All styles.';
        previous.disabled = offset === 0;
        next.disabled = offset + size >= matches.length;
    }
    function changed() {
        offset = 0;
        refresh();
    }

    query.addEventListener('input', changed);
    category.addEventListener('change', changed);
    previous.addEventListener('click', () => {
        offset = Math.max(0, offset - size);
        refresh();
        if (previous.disabled) query.focus();
    });
    next.addEventListener('click', () => {
        offset += size;
        refresh();
        if (next.disabled) previous.focus();
    });
    async function openCatalog() {
        if (!root.open || families || loading) return;
        controls.hidden = false;
        query.disabled = category.disabled = previous.disabled = next.disabled = true;
        status.textContent = 'Loading font catalog…';
        loading = true;
        try {
            const response = await fetch('/assets/builder-google-fonts.json', { credentials: 'same-origin', cache: 'no-cache' });
            if (!response.ok) throw new Error('Font catalog unavailable');
            const payload = await response.json();
            const entries = Object.values(payload.families);
            if (!entries.length || !entries.every(entry => Array.isArray(entry) && entry.length === 2
                && /^[A-Za-z0-9]+(?: [A-Za-z0-9]+)*$/.test(entry[0]) && typeof entry[1] === 'string')) {
                throw new Error('Invalid font catalog');
            }
            families = entries;
            query.disabled = category.disabled = false;
            refresh();
        } catch {
            status.textContent = 'The catalog couldn’t load. Close and reopen to retry, or browse on Google Fonts.';
        } finally {
            loading = false;
        }
    }
    root.addEventListener('toggle', openCatalog);
    openCatalog();
})();
