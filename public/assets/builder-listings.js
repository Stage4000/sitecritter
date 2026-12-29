(() => {
    const section = document.getElementById('builder-search-listings');
    if (!section) return;
    const drawer = section.closest('details');
    const tools = section.querySelector('.listing-tools');
    const input = tools.querySelector('[data-listing-search]');
    const status = section.querySelector('[data-listing-status]');
    const empty = section.querySelector('.listing-empty');
    const buttons = [...tools.querySelectorAll('[data-listing-filter]')];
    const rows = [...section.querySelectorAll('[data-listing-row]')].map(element => ({
        element,
        name: element.querySelector('[data-listing-name]').textContent.trim(),
        path: element.querySelector('[data-listing-path]').textContent,
        title: element.querySelector('[data-listing-title]'),
        description: element.querySelector('[data-listing-description]'),
        skip: element.hasAttribute('data-skip'),
    }));
    let scope = 'all';

    function filter() {
        const term = input.value.trim().toLowerCase();
        const counts = {all: 0, review: 0, excluded: 0};
        let shown = 0;
        for (const row of rows) {
            const matches = [row.name, row.path, row.title.textContent, row.description?.textContent || '']
                .some(text => text.toLowerCase().includes(term));
            const review = !row.skip && row.element.querySelector('[data-listing-duplicate]:not([hidden]), [data-listing-missing]:not([hidden])');
            if (matches) {
                counts.all++;
                if (row.skip) counts.excluded++;
                if (review) counts.review++;
            }
            row.element.hidden = !(matches && (scope === 'all' || (scope === 'review' ? review : row.skip)));
            if (!row.element.hidden) shown++;
        }
        for (const button of buttons) {
            const key = button.dataset.listingFilter;
            button.querySelector('span').textContent = counts[key];
            button.setAttribute('aria-pressed', String(scope === key));
        }
        empty.hidden = shown > 0;
        status.textContent = shown ? shown + ' of ' + rows.length + ' listings shown' : 'No matching listings';
    }

    // Use only the confirmed snapshot. Typing into the settings form,
    // rejected saves and later edits do not change the saved examples.
    document.getElementById('builder-site-settings')?.addEventListener('builder:listing-defaults', event => {
        const {suffix, description} = event.detail;
        const titles = new Map();
        for (const row of rows) {
            if (row.title.hasAttribute('data-use-default')) {
                row.title.textContent = [row.name, suffix].filter(Boolean).join(' | ');
            }
            if (row.skip) continue;
            if (row.description.hasAttribute('data-use-default')) {
                row.description.textContent = description;
                row.element.querySelector('[data-listing-inherited]').hidden = !description;
                row.element.querySelector('[data-listing-missing]').hidden = !!description;
            }
            const title = row.title.textContent;
            titles.set(title, (titles.get(title) || 0) + 1);
        }
        for (const row of rows) {
            if (!row.skip) row.element.querySelector('[data-listing-duplicate]').hidden = titles.get(row.title.textContent) < 2;
        }
        filter();
    });
    function reveal() {
        if (location.hash === '#' + section.id) {
            drawer.open = true;
            // The browser can focus the fragment before hashchange arrives.
            // Keep a later keyboard choice inside the open listings.
            if (!section.contains(document.activeElement)) section.focus();
        }
    }
    window.addEventListener('hashchange', reveal);
    document.querySelector('[data-open-listings]')?.addEventListener('click', () => { drawer.open = true; });
    section.querySelector('[data-listing-defaults]').addEventListener('click', () => {
        const settings = document.querySelector('.builder-tools-panel');
        if (settings) settings.open = true;
    });
    for (const button of buttons) {
        button.addEventListener('click', () => {
            scope = button.dataset.listingFilter;
            filter();
        });
    }
    input.addEventListener('input', filter);
    section.querySelector('[data-listing-clear]').addEventListener('click', () => {
        input.value = '';
        scope = 'all';
        filter();
        input.focus();
    });
    filter();
    tools.hidden = false;
    reveal();
})();
