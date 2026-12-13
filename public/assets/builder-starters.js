(() => {
    const gallery = document.querySelector('[data-starter-gallery]');
    if (!gallery) return;

    const input = gallery.querySelector('#starter-search');
    const status = gallery.querySelector('[data-starter-status]');
    const cards = Array.from(gallery.querySelectorAll('.starter-design'), element => ({
        element,
        terms: Array.from(element.querySelectorAll('[data-starter-key]'), key => key.textContent.toLowerCase()).join(' '),
        replacement: element.querySelector('.starter-replace'),
    }));

    function resetReplacement(details) {
        if (!details) return;
        details.open = false;
        details.querySelector('[name="confirm_replace"]').checked = false;
    }

    function filter() {
        const terms = input.value.trim().toLowerCase().split(/\s+/);
        let count = 0;
        for (const card of cards) {
            card.element.hidden = !terms.every(term => card.terms.includes(term));
            if (card.element.hidden) resetReplacement(card.replacement);
            else count++;
        }
        status.textContent = count === 0
            ? 'No matching designs. Try another word or clear the search.'
            : `Showing ${count} of ${cards.length} ${cards.length === 1 ? 'design' : 'designs'}`;
    }

    for (const link of document.querySelectorAll('[data-open-starters]')) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
            gallery.open = true;
        });
    }
    for (const {replacement} of cards) {
        replacement?.addEventListener('toggle', () => {
            if (!replacement.open) resetReplacement(replacement);
        });
    }
    gallery.addEventListener('toggle', () => {
        if (!gallery.open) cards.forEach(card => resetReplacement(card.replacement));
    });
    window.addEventListener('pageshow', () => {
        cards.forEach(card => resetReplacement(card.replacement));
        filter();
    });
    input.addEventListener('input', filter);
    gallery.querySelector('[data-clear-starters]').addEventListener('click', () => {
        input.value = '';
        filter();
        input.focus();
    });
    if (location.hash === '#builder-starters') gallery.open = true;
    filter();
    gallery.querySelector('.starter-search').hidden = false;
})();
