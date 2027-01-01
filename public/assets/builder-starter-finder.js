(() => {
    const root = document.querySelector('[data-starter-import]');
    const dialog = root?.querySelector('.si-finder');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const search = dialog.querySelector('input');
    const list = dialog.querySelector('ul');
    const count = dialog.querySelector('[role=status]');
    const more = dialog.querySelector('[data-more]');
    const normalize = text => text.normalize('NFC').toLowerCase();
    const pages = Array.from(root.querySelectorAll('#si-addresses option'), option => ({
        path: option.value, title: option.label, text: normalize(option.label + ' ' + option.value),
    }));
    let target;
    let matches;

    function append() {
        const start = list.childElementCount;
        for (const page of matches.slice(start, start + 12)) {
            const row = document.createElement('li');
            const pick = document.createElement('button');
            pick.type = 'button';
            if (target.value === page.path) pick.setAttribute('aria-current', 'true');
            const title = document.createElement('bdi');
            title.textContent = page.title;
            const path = document.createElement('small');
            path.dir = 'ltr';
            path.textContent = page.path;
            pick.append(title, path);
            pick.addEventListener('click', () => {
                target.value = page.path;
                // Use the same pending-edit check as a native selection.
                target.dispatchEvent(new Event('input', {bubbles: true}));
                target.dispatchEvent(new Event('change', {bubbles: true}));
                dialog.close();
                target.focus();
            });
            list.append(row);
            row.append(pick);
        }
        more.hidden = list.childElementCount >= matches.length;
        count.textContent = matches.length
            ? list.childElementCount + ' of ' + matches.length + (matches.length === 1 ? ' page' : ' pages')
            : 'No saved pages found. Try another title or address.';
        if (start) list.children[start].firstElementChild.focus();
    }

    function filter() {
        const words = normalize(search.value.trim()).split(/\s+/);
        matches = pages.filter(page => words.every(word => page.text.includes(word)));
        list.replaceChildren();
        append();
    }

    dialog.querySelector('[data-cancel]').addEventListener('click', () => dialog.close());
    more.addEventListener('click', append);
    search.addEventListener('input', filter);
    for (const button of root.querySelectorAll('[data-find-page]')) {
        button.addEventListener('click', () => {
            target = document.getElementById(button.dataset.findPage);
            search.value = '';
            filter();
            dialog.showModal();
            dialog.scrollTop = 0;
            search.focus();
        });
        button.hidden = false;
    }
})();
