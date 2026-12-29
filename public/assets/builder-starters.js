(() => {
    const gallery = document.querySelector('[data-starter-gallery]');
    if (!gallery) return;

    const input = gallery.querySelector('#starter-search');
    const clear = gallery.querySelector('[data-clear-starters]');
    const showList = gallery.querySelector('[data-show-shortlist]');
    const status = gallery.querySelector('[data-starter-status]');
    const normalize = value => value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase();
    const cards = Array.from(gallery.querySelectorAll('.starter-design'), element => {
        const pages = Array.from(element.querySelectorAll('[data-starter-page]'), row => ({
            row,
            text: normalize(row.querySelector('[data-starter-key]').textContent + ' ' + row.dataset.starterPage),
        }));
        const intro = element.querySelector('.starter-intro');
        const description = Array.from(intro.querySelectorAll('[data-starter-key]'), key => key.textContent).join(' ');
        return {
            element, pages,
            text: normalize(description) + ' ' + pages.map(page => page.text).join(' '),
            bookmark: element.querySelector('[data-shortlist-design]'),
            compare: element.querySelector('.starter-compare'),
            replacement: element.querySelector('.starter-replace'),
        };
    });

    // Keep the selection in this document only. No saved state crosses a site or account boundary.
    const shortlist = new Set();
    let comparing = false;
    function resetReplacement(details) {
        if (!details) return;
        details.open = false;
        details.querySelector('[name="confirm_replace"]').checked = false;
    }

    function filter() {
        const terms = comparing ? [] : normalize(input.value).trim().split(/\s+/).filter(Boolean);
        let count = 0;
        for (const card of cards) {
            card.element.hidden = comparing ? !shortlist.has(card) : !terms.every(term => card.text.includes(term));
            if (card.element.hidden) {
                resetReplacement(card.replacement);
                continue;
            }
            count++;
            if (card.compare) card.compare.hidden = comparing || !shortlist.has(card);
            for (const {row, text} of card.pages) {
                row.toggleAttribute('data-starter-match', terms.some(term => text.includes(term)));
            }
        }
        input.closest('.starter-field').hidden = comparing;
        clear.hidden = comparing || !input.value;
        showList.hidden = !shortlist.size;
        showList.textContent = comparing ? 'Back to results' : 'View shortlist (' + shortlist.size + ')';
        if (comparing) {
            status.textContent = count + (count === 1 ? ' design' : ' designs') + ' shortlisted on this page. Select a bookmark again to remove it.';
        } else {
            status.textContent = count === 0
                ? 'No matching designs. Try another word or clear the search.'
                : 'Showing ' + count + ' of ' + cards.length + (cards.length === 1 ? ' design' : ' designs');
        }
    }

    function changeView() {
        comparing = !comparing;
        cards.forEach(card => resetReplacement(card.replacement));
        filter();
        (comparing ? showList : input).focus({preventScroll: true});
        gallery.querySelector('.starter-inputs').scrollIntoView({block: 'start'});
    }

    for (const link of document.querySelectorAll('[data-open-starters]')) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
            gallery.open = true;
        });
    }
    for (const card of cards) {
        const {bookmark, replacement} = card;
        replacement?.addEventListener('toggle', () => {
            if (!replacement.open) resetReplacement(replacement);
        });
        if (!bookmark) continue;
        card.compare.addEventListener('click', changeView);
        bookmark.hidden = false;
        bookmark.addEventListener('click', () => {
            if (shortlist.has(card)) shortlist.delete(card);
            else shortlist.add(card);
            bookmark.setAttribute('aria-pressed', String(shortlist.has(card)));
            bookmark.title = shortlist.has(card) ? 'Remove from shortlist' : 'Shortlist this design while you browse';
            if (comparing && !shortlist.size) {
                changeView();
                return;
            }
            filter();
            // Removing a card from the comparison hides the focused control.
            if (comparing) {
                const next = cards.slice(cards.indexOf(card) + 1).find(candidate => shortlist.has(candidate));
                (next?.bookmark || showList).focus();
            }
        });
    }
    gallery.addEventListener('toggle', () => {
        if (!gallery.open) cards.forEach(card => resetReplacement(card.replacement));
    });
    // A user can open and confirm a design before the last image loads.
    // Reset on history visits and reloads, including a restored live document.
    let firstShow = true;
    window.addEventListener('pageshow', event => {
        const arrival = performance.getEntriesByType?.('navigation')[0]?.type;
        if (!firstShow || event.persisted || arrival !== 'navigate') {
            cards.forEach(card => resetReplacement(card.replacement));
        }
        firstShow = false;
        filter();
    });
    input.addEventListener('input', filter);
    clear.addEventListener('click', () => {
        input.value = '';
        filter();
        input.focus();
    });
    showList.addEventListener('click', changeView);
    if (location.hash === '#builder-starters') gallery.open = true;
    filter();
    gallery.querySelector('.starter-search').hidden = false;
})();
