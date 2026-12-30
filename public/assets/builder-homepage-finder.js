// Read the current design's controls on demand. Searching never submits a
// preview or writes text to browser storage, history or the page address.
export function textFinder(dialog, reveal) {
    const opener = dialog.querySelector('[data-find-copy]');
    const finder = dialog.querySelector('.hg-finder');
    const search = finder.querySelector('input');
    const results = finder.querySelector('.hg-hits');
    const status = finder.querySelector('[role=status]');

    function locationOf(input) {
        const panel = input.closest('[data-section]');
        const where = panel ? 'Section ' + panel.dataset.section : input.closest('[data-opening]') ? 'Opening' : 'Contact';
        const group = input.closest('fieldset')?.querySelector('legend').textContent;
        const label = input.labels[0].firstChild.textContent.trim();
        const hidden = panel?.querySelector('.hg-visibility input').checked;
        return [where, hidden && 'Draft only', group, label].filter(Boolean).join(' · ');
    }

    // Show the match even when it occurs late in a long introduction.
    function excerpt(node, value, term) {
        const offset = term ? value.toLowerCase().indexOf(term) : -1;
        if (offset < 0) {
            node.textContent = value || 'Empty';
            return;
        }
        const match = document.createElement('mark');
        match.textContent = value.slice(offset, offset + term.length);
        const before = value.slice(0, offset);
        node.replaceChildren(before.length > 30 ? '…' + [...before].slice(-24).join('') : before,
            match, value.slice(offset + term.length));
    }

    let entries = [];
    function filter() {
        const term = search.value.trim().toLowerCase();
        let count = 0;
        for (const {item, field, value, context} of entries) {
            item.hidden = !context.includes(term);
            if (!item.hidden) {
                excerpt(value, field.value, term);
                count++;
            }
        }
        results.scrollTop = 0;
        status.textContent = count ? count + (count === 1 ? ' field' : ' fields') + ' · Choose one to edit'
            : 'No matching text. Try a shorter phrase.';
    }

    opener.addEventListener('click', () => {
        results.replaceChildren();
        entries = [];
        for (const input of dialog.querySelectorAll('[data-field], [data-copy]')) {
            if (['form_phone', 'destination', 'address'].includes(input.dataset.field)) continue;
            const item = document.createElement('button');
            item.type = 'button';
            const title = document.createElement('span');
            title.textContent = locationOf(input);
            const value = document.createElement('bdi');
            const name = input.closest('fieldset')?.querySelector('[data-copy$=".heading"]');
            if (name && input !== name && name.value) {
                const packageName = document.createElement('strong');
                packageName.textContent = name.value;
                title.append(packageName);
            }
            item.append(title, value);
            entries.push({item, value, field: input, context: (title.textContent + ' ' + input.value).toLowerCase()});
            item.addEventListener('click', () => {
                finder.close();
                reveal(input);
            });
            results.append(item);
        }
        search.value = '';
        filter();
        finder.showModal();
        search.focus();
    });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            results.querySelector('button:not([hidden])')?.click();
        }
    });
    finder.querySelector('header button').addEventListener('click', () => finder.close());
    finder.addEventListener('close', () => {
        search.value = '';
        entries = [];
        results.replaceChildren();
    });
    return opener;
}
