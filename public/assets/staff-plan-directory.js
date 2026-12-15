(() => {
    'use strict';

    const directory = document.querySelector('.staff-plans');
    const tools = directory?.querySelector('.staff-plan-tools');
    if (!tools) return;
    const query = tools.querySelector('#plan-query');
    const service = tools.querySelector('#plan-service');
    const billing = tools.querySelector('#plan-billing');
    const count = directory.querySelector('[data-plan-count]');
    const clear = directory.querySelector('[data-plan-clear]');
    const hiddenEditor = directory.querySelector('[data-plan-hidden]');
    const empty = directory.querySelector('[data-plan-empty]');
    const results = directory.querySelector('#staff-plan-results');
    const normalize = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
    // Only index the saved summary. Unsaved values and form controls stay in place.
    const plans = [...results.querySelectorAll('[data-plan]')].map(row => ({
        row, text: normalize(row.querySelector('.staff-plan-facts').textContent),
    }));

    for (const [select, key] of [[service, 'service'], [billing, 'billing']]) {
        const values = new Set(plans.map(({row}) => row.dataset[key]));
        for (const option of [...select.options]) {
            if (option.value && !values.has(option.value)) option.remove();
        }
        select.parentElement.hidden = values.size < 2;
    }

    function filter() {
        const words = normalize(query.value).trim().split(/\s+/).filter(Boolean);
        let visible = 0;
        for (const {row, text} of plans) {
            const matches = words.every(word => /^#\d+$/.test(word) ? word === '#' + row.dataset.plan : text.includes(word));
            row.hidden = !matches || (service.value !== '' && service.value !== row.dataset.service)
                || (billing.value !== '' && billing.value !== row.dataset.billing);
            if (!row.hidden) visible++;
        }
        results.hidden = visible === 0;
        empty.hidden = !results.hidden;
        clear.hidden = !query.value && !service.value && !billing.value;
        hiddenEditor.hidden = !results.querySelector('[data-plan][hidden] .staff-plan-editor[open]');
        count.textContent = clear.hidden ? visible : visible + ' of ' + plans.length;
    }

    function reset() {
        query.value = service.value = billing.value = '';
        filter();
    }

    // A product shared by multiple plans has one removal form. Bring it back
    // into the list before the catalog's native fragment handling opens it.
    function showTarget(hash) {
        if (!/^#(?:remove|edit)-product-\d+$/.test(hash)) return;
        if (document.getElementById(hash.slice(1))?.closest('[data-plan][hidden]')) reset();
    }

    directory.addEventListener('click', event => {
        const link = event.target.closest('a[href^="#"]');
        if (link) showTarget(link.hash);
    });
    window.addEventListener('hashchange', () => showTarget(location.hash));
    window.addEventListener('pageshow', () => {
        filter();
        showTarget(location.hash);
    });
    query.addEventListener('input', filter);
    service.addEventListener('change', filter);
    billing.addEventListener('change', filter);
    clear.addEventListener('click', () => {
        reset();
        query.focus();
    });
    filter();
    tools.hidden = false;
})();
