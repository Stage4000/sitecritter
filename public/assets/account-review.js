// Account searches may include billing emails. Never copy them to account
// URLs, history state, web storage or a second request.
(() => {
    'use strict';

    const rowId = /^account-(?:open|invoices)-([1-9][0-9]{0,18})$/;
    const nav = window.navigation;
    function remember(state) {
        if (nav?.currentEntry) {
            nav.updateCurrentEntry({state: {...nav.currentEntry.getState(), ...state}});
        }
    }

    function sameTab(event) {
        return !event.defaultPrevented && event.button === 0 && !event.ctrlKey &&
            !event.metaKey && !event.shiftKey && !event.altKey;
    }

    const directory = document.querySelector('.site-customer-directory');
    if (directory) {
        const empty = directory.querySelector('#account-no-services');
        const missing = directory.querySelector('.account-no-longer-listed');
        directory.addEventListener('click', event => {
            if (!sameTab(event)) return;
            const link = event.target.closest('.account-review-actions a');
            if (!link || !rowId.test(link.id)) return;
            const marker = {accountList: {row: link.id, empty: !!empty?.checked}};
            // Older browsers can restore this entry on Back, but cannot verify
            // a destination from another page. Keep the search on this page.
            const state = nav?.currentEntry ? history.state : {...history.state, ...marker};
            history.replaceState(state, '', '#' + link.id);
            remember(marker);
        });

        function restore() {
            missing.hidden = true;
            const id = location.hash.slice(1);
            if (!rowId.test(id)) return;
            const saved = (nav?.currentEntry ? nav.currentEntry.getState() : history.state)?.accountList;
            // Browser-restored edits may differ from the submitted search.
            directory.querySelector('form[role="search"]').reset();
            if (empty && saved?.row === id) empty.checked = saved.empty === true;
            const link = document.getElementById(id);
            if (link && directory.contains(link) && link.getClientRects().length) {
                link.focus({preventScroll: true});
                link.scrollIntoView({block: 'center', behavior: 'instant'});
            } else if (!directory.querySelector('[role="alert"]')) {
                missing.hidden = false;
                missing.querySelector('a').focus();
            }
        }

        window.addEventListener('pageshow', restore);
        window.addEventListener('hashchange', restore);
        empty?.addEventListener('change', () => { missing.hidden = true; });
        return;
    }

    const account = document.querySelector('[data-account-id]');
    if (!account) return;

    // Only same-tab links from this customer's row can establish a return
    // destination. Carry its opaque history key through invoice scope changes.
    function connectDirectory() {
        if (!nav?.currentEntry) return;
        const earlier = nav.entries().slice(0, nav.currentEntry.index);
        const previous = earlier.reverse().find(entry => !entry.sameDocument);
        if (!previous) return;
        const fromScope = previous.getState()?.accountListKey;
        const source = fromScope ? earlier.find(entry => entry.key === fromScope) : previous;
        const id = source?.getState()?.accountList?.row;
        if (typeof id !== 'string' || id.match(rowId)?.[1] !== account.dataset.accountId) return;

        account.addEventListener('click', event => {
            if (sameTab(event) && event.target.closest('a[data-account-scope]')) {
                remember({accountListKey: source.key});
            }
        });
        const link = account.querySelector('[data-directory-back]');
        const back = account.querySelector('[data-invoice-back]');
        const top = back.cloneNode(true);
        top.removeAttribute('data-invoice-back');
        link.replaceWith(top);
        for (const button of [top, back]) {
            button.hidden = false;
            button.addEventListener('click', () => {
                nav.traverseTo(source.key).committed.catch(() => {
                    top.replaceWith(link);
                    back.hidden = true;
                    link.focus();
                });
            });
        }
    }
    connectDirectory();

    const finder = account.querySelector('.record-finder');
    if (!finder) return;
    const input = finder.querySelector('input');
    const status = finder.querySelector('[role="status"]');
    const matches = finder.querySelector('ul');
    // Index only the records already shown under the current invoice scope.
    // Never filter out a visible checkout warning or infer a service binding.
    const records = [...account.querySelectorAll('.record-services li[id], .record-invoices tbody tr[id]')].map(row => {
        const service = row.matches('li');
        const number = row.id.split('-').pop();
        const name = row.querySelector(service ? 'h3' : 'a[href^="/admin/services/"]')?.textContent.trim();
        const type = service ? 'Service' : 'Invoice';
        return {id: row.id, number, name: service ? name.toLocaleLowerCase() : '',
            label: type + ' #' + number + (name ? ' · ' + name : '')};
    });
    const returnLink = document.createElement('a');
    returnLink.className = 'record-match-return';
    returnLink.href = '#account-lookup';
    returnLink.textContent = 'Back to matches';
    matches.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link || !sameTab(event)) return;
        const row = document.getElementById(link.hash.slice(1));
        row.querySelector('td:first-child, div').append(returnLink);
    });
    window.addEventListener('hashchange', () => {
        if (returnLink.closest('[id]')?.id !== location.hash.slice(1)) returnLink.remove();
    });

    const limit = 6;
    function search() {
        returnLink.remove();
        matches.replaceChildren();
        status.textContent = '';
        const term = input.value.trim().toLocaleLowerCase();
        if (!term) return;
        const number = /^#?([0-9]+)$/.exec(term)?.[1].replace(/^0+/, '');
        let count = 0;
        for (const record of records) {
            if (number === undefined ? !record.name.includes(term) : record.number !== number) continue;
            if (++count > limit) continue;
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = '#' + record.id;
            link.textContent = record.label;
            item.append(link);
            matches.append(item);
        }
        if (!count) status.textContent = 'No match in the displayed records.';
        else if (count > limit) status.textContent = 'First ' + limit + ' of ' + count + ' matches. Refine the name to narrow the list.';
        else status.textContent = count === 1 ? '1 matching record' : count + ' matching records';
    }

    function choose() {
        search();
        const first = matches.querySelector('a');
        if (!first) input.focus();
        else if (matches.childElementCount === 1) first.click();
        else {
            first.focus({preventScroll: true});
            first.scrollIntoView({block: 'center', behavior: 'instant'});
        }
    }

    input.addEventListener('input', search);
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            choose();
        }
    });
    finder.querySelector('[data-find]').addEventListener('click', choose);
    finder.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !event.isComposing) {
            event.preventDefault();
            input.value = '';
            search();
            input.focus();
        }
    });
    finder.hidden = false;
})();
