(() => {
    'use strict';

    const root = document.querySelector('[data-work-queues]');
    if (!root) return;
    const tools = root.querySelector('[data-work-tools]');
    const filters = [...root.querySelectorAll('[data-work-kind]')];
    const search = root.querySelector('[data-work-search]');
    const summary = root.querySelector('[data-work-count]');
    const more = root.querySelector('[data-work-more]');
    const reset = root.querySelector('[data-work-reset]');
    const limit = 4;
    const normal = value => value.trim().toLowerCase().normalize('NFC');
    const sites = [...root.querySelectorAll('[data-work-site]')].map(row => ({
        row,
        label: normal([...row.querySelectorAll('.work-queues-site bdi')].map(el => el.textContent).join(' ')),
        links: [...row.querySelectorAll('[data-work-link]')],
    }));
    let kind = '';
    let expanded = false;

    function show() {
        const query = normal(search?.value ?? '');
        let websites = 0;
        let items = 0;
        let firstExtra;
        for (const button of filters) {
            button.setAttribute('aria-pressed', String(button.dataset.workKind === kind));
        }
        for (const site of sites) {
            let count = 0;
            for (const link of site.links) {
                link.hidden = kind !== '' && link.dataset.workLink !== kind;
                if (!link.hidden) count += Number(link.dataset.amount);
            }
            const matches = count > 0 && site.label.includes(query);
            site.row.hidden = !matches || (!expanded && websites >= limit);
            if (!matches) continue;
            if (websites === limit) firstExtra = site.links.find(link => !link.hidden);
            websites++;
            items += count;
        }
        summary.textContent = websites === 0 ? 'No websites match these filters.'
            : items + (items === 1 ? ' item on ' : ' items on ') + websites + (websites === 1 ? ' website' : ' websites');
        reset.hidden = websites !== 0;
        more.hidden = websites <= limit;
        more.setAttribute('aria-expanded', String(expanded));
        more.textContent = expanded ? 'Show fewer websites'
            : 'Show ' + (websites - limit) + (websites === limit + 1 ? ' more website' : ' more websites');
        return firstExtra;
    }
    function filter(next) {
        kind = next;
        expanded = false;
        show();
    }
    for (const button of filters) {
        button.addEventListener('click', () => filter(button.dataset.workKind));
    }
    search?.addEventListener('input', () => filter(kind));
    reset.addEventListener('click', () => {
        if (search) search.value = '';
        filter('');
        (search ?? filters[0]).focus();
    });
    more.addEventListener('click', () => {
        expanded = !expanded;
        const firstExtra = show();
        if (expanded) firstExtra?.focus();
        else more.scrollIntoView({ block: 'nearest' });
    });

    show();
    tools.hidden = false;
})();
