(() => {
    'use strict';
    const input = document.querySelector('#namesilo-markup');
    const panel = document.querySelector('[data-markup-preview]');
    if (!input || !panel) return;
    const note = panel.querySelector('[data-markup-draft-note]');
    const rows = [...panel.querySelectorAll('[data-markup-rate]')];
    // Same decimal bounds and integer half-up cent rounding as NameSiloPricingCache.
    // This is a local draft example only; saving and authoritative pricing remain server-side.
    const basisPoints = value => {
        const parts = /^(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,2}))?$/.exec(value.trim());
        if (!parts) return null;
        const points = Number(parts[1]) * 100 + Number((parts[2] ?? '').padEnd(2, '0'));
        return points <= 10000 ? points : null;
    };
    const costCents = value => {
        const parts = /^(0|[1-9][0-9]{0,5})\.([0-9]{2})$/.exec(value);
        if (!parts) return null;
        const cents = Number(parts[1]) * 100 + Number(parts[2]);
        return cents >= 1 && cents <= 99999999 ? cents : null;
    };
    const asDecimal = cents => Math.floor(cents / 100) + '.' + String(cents % 100).padStart(2, '0');
    const saved = basisPoints(panel.dataset.savedMarkup);
    const update = () => {
        const proposed = basisPoints(input.value);
        const changed = proposed === null || proposed !== saved;
        note.hidden = !changed;
        note.textContent = proposed === null
            ? 'No draft estimate. Enter a markup from 0 to 100 with at most two decimal places.'
            : 'Unsaved preview at ' + asDecimal(proposed) + '% markup. These figures do not save or refresh any prices.';
        for (const row of rows) {
            const output = row.querySelector('[data-markup-draft-estimate]');
            const wrapper = row.querySelector('[data-markup-draft-row]');
            wrapper.hidden = proposed === null || !changed;
            if (wrapper.hidden) {
                output.textContent = '';
                continue;
            }
            const cost = costCents(row.dataset.cost);
            if (cost === null) {
                output.textContent = 'Unavailable';
                continue;
            }
            const cents = cost + Math.floor(cost / 10000) * proposed + Math.floor(((cost % 10000) * proposed + 5000) / 10000);
            output.textContent = cents <= 99999999 ? '$' + asDecimal(cents) : 'Unavailable at this markup';
        }
    };
    input.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
})();
