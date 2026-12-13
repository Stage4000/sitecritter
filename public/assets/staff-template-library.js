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
    const normalize = text => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
    const templates = [...results.querySelectorAll('.staff-template')].map(card => ({
        card,
        text: normalize(card.querySelector('.staff-template-copy').textContent),
    }));

    function showMatches() {
        const terms = normalize(query.value).trim().split(/\s+/).filter(Boolean);
        const show = filter.value;
        let visible = 0;
        for (const {card, text} of templates) {
            const inScope = show === 'empty' ? card.dataset.pages === '0' : !show || show === card.dataset.availability;
            card.hidden = !inScope || !terms.every(term => text.includes(term));
            if (!card.hidden) visible++;
        }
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
    tools.hidden = false;
})();
