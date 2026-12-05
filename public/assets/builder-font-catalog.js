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
    const target = root.querySelector('[data-font-target]');
    const cancel = root.querySelector('[data-font-cancel]');
    const available = new Set(JSON.parse(root.dataset.fontAvailable || '[]'));
    let trigger = null;
    let select = null;
    const size = 20;
    let families = null;
    let loading = false;
    let offset = 0;

    function refresh() {
        if (!families) return;
        const needle = query.value.trim().toLowerCase();
        const matches = families.filter(([, [label, style]]) =>
            (!category.value || style === category.value) && label.toLowerCase().includes(needle));
        const shown = matches.slice(offset, offset + size);
        results.replaceChildren(...shown.map(([id, [label]]) => {
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.textContent = label;
            link.href = 'https://fonts.google.com/specimen/' + encodeURIComponent(label).replaceAll('%20', '+');
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.setAttribute('aria-label', label + ' specimen on Google Fonts (opens in a new tab)');
            item.append(link);
            if (select) {
                if (available.has(id)) {
                    const use = document.createElement('button');
                    use.type = 'button';
                    use.className = 'btn btn-sm btn-outline-primary d-block mt-1';
                    use.style.minHeight = '44px';
                    use.textContent = 'Use ' + label;
                    use.addEventListener('click', () => assignFamily(id, label));
                    item.append(use);
                } else {
                    const unavailable = document.createElement('small');
                    unavailable.className = 'd-block text-muted';
                    unavailable.textContent = 'Not installed for use on this site';
                    item.append(unavailable);
                }
            }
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

    function returnToStyle() {
        const previousTrigger = trigger;
        trigger = select = null;
        target.hidden = cancel.hidden = true;
        root.open = false;
        if (previousTrigger) previousTrigger.focus();
    }

    function assignFamily(id, label) {
        if (!select || !available.has(id)) return;
        select.querySelectorAll('[data-picker-choice]').forEach(option => option.remove());
        const value = 'google-' + id;
        if (!Array.from(select.options).some(option => option.value === value)) {
            const option = new Option(label + ' (Google Fonts)', value);
            option.dataset.pickerChoice = 'true';
            select.add(option);
        }
        select.value = value;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
        const note = document.querySelector('[data-font-choice-note="' + select.id + '"]');
        if (note) note.textContent = label + ' selected. Save settings to apply.';
        returnToStyle();
    }

    for (const button of document.querySelectorAll('[data-font-choose]')) {
        const field = document.getElementById(button.dataset.fontChoose);
        if (!available.size || !(field instanceof HTMLSelectElement)) continue;
        button.hidden = false;
        button.addEventListener('click', () => {
            trigger = button;
            select = field;
            target.textContent = 'Choose a Google font for ' + button.dataset.fontRole;
            target.hidden = cancel.hidden = false;
            query.value = category.value = '';
            root.open = true;
            changed();
            openCatalog();
            query.focus();
        });
    }
    cancel.addEventListener('click', returnToStyle);
    root.addEventListener('keydown', event => {
        if (event.key === 'Escape' && trigger) {
            event.preventDefault();
            returnToStyle();
        }
    });
    query.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) event.preventDefault();
    });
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
        // Let keyboard users focus and type on the first frame, even on a slow
        // connection; refresh applies their input once the catalog arrives.
        category.disabled = previous.disabled = next.disabled = true;
        status.textContent = 'Loading font catalog…';
        loading = true;
        try {
            const response = await fetch('/assets/builder-google-fonts.json', { credentials: 'same-origin', cache: 'no-cache' });
            if (!response.ok) throw new Error('Font catalog unavailable');
            const payload = await response.json();
            const entries = Object.entries(payload.families);
            if (!entries.length || !entries.every(([id, entry]) => /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(id) && Array.isArray(entry) && entry.length === 2
                && /^[A-Za-z0-9]+(?: [A-Za-z0-9]+)*$/.test(entry[0]) && typeof entry[1] === 'string')) {
                throw new Error('Invalid font catalog');
            }
            families = entries;
            category.disabled = false;
            refresh();
        } catch {
            status.textContent = 'The catalog couldn’t load. Close and reopen to retry, or browse on Google Fonts.';
        } finally {
            loading = false;
        }
    }
    root.addEventListener('toggle', () => {
        if (!root.open && trigger) returnToStyle();
        else if (root.open) { refresh(); openCatalog(); }
    });
    openCatalog();
})();
