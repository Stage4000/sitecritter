(() => {
    'use strict';

    const library = document.querySelector('.staff-templates');
    const tools = library?.querySelector('.staff-template-tools');
    if (!tools) return;
    const query = tools.querySelector('#staff-template-query');
    const filter = tools.querySelector('#staff-template-status');
    const layouts = tools.querySelectorAll('[data-layout]');
    const clear = library.querySelector('[data-template-clear]');
    const results = library.querySelector('#staff-template-results');
    const status = library.querySelector('[role="status"]');
    const empty = library.querySelector('[data-template-no-results]');
    const emptyDetail = empty.querySelector('[data-template-empty-detail]');
    const defaultEmptyDetail = emptyDetail.textContent;
    const normalize = text => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
    const templates = [...results.querySelectorAll('.staff-template')].map(card => ({
        card,
        text: normalize(card.querySelector('.staff-template-copy').textContent),
    }));

    function showMatches() {
        const normalized = normalize(query.value).trim();
        const reference = normalized.match(/^(?:template\s+)?#([0-9]+)$/)?.[1].replace(/^0+(?=\d)/, '') ?? null;
        const terms = normalized.split(/\s+/).filter(Boolean);
        const show = filter.value;
        let visible = 0;
        let referenceExists = false;
        for (const {card, text} of templates) {
            const inScope = show === 'empty' ? card.dataset.pages === '0' : !show || show === card.dataset.availability;
            const matches = reference === null ? terms.every(term => text.includes(term))
                : card.dataset.templateReference === reference;
            if (reference !== null && matches) referenceExists = true;
            card.hidden = !inScope || !matches;
            if (!card.hidden) visible++;
        }
        emptyDetail.textContent = reference === null ? defaultEmptyDetail
            : referenceExists ? 'That saved template is outside the selected availability. Choose All to see it.'
                : 'No saved template with that reference was found in this library.';
        clear.hidden = !show && !query.value;
        empty.hidden = visible !== 0;
        const count = clear.hidden ? visible : visible + ' of ' + templates.length;
        status.textContent = count + (templates.length === 1 ? ' template' : ' templates');
    }

    for (const button of layouts) {
        button.addEventListener('click', () => {
            results.dataset.layout = button.dataset.layout;
            for (const option of layouts) option.setAttribute('aria-pressed', String(button === option));
        });
    }
    clear.addEventListener('click', () => {
        query.value = '';
        filter.value = '';
        showMatches();
        query.focus();
    });
    query.addEventListener('input', showMatches);
    filter.addEventListener('change', showMatches);
    window.addEventListener('pageshow', showMatches);
    showMatches();
    // Native autofocus can run before the deferred toolbar is revealed.
    // Preserve the visibility of that exact recovery message only if it was
    // in view before this layout change; never pull back a newer focus or scroll.
    const recovery = document.activeElement?.matches('[data-admin-catalog] [autofocus]') ? document.activeElement : null;
    const before = recovery?.getBoundingClientRect();
    tools.hidden = false;
    if (recovery && before.top >= 0 && before.top < innerHeight && document.activeElement === recovery) {
        const after = recovery.getBoundingClientRect();
        const displaced = after.top < 0 || after.top >= innerHeight
            || (before.bottom <= innerHeight && after.bottom > innerHeight);
        if (displaced) recovery.scrollIntoView({block: 'nearest', behavior: 'instant'});
    }
})();
