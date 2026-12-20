// The local entry always renders the live page form. Other entries carry
// identifiers for a checked, read-only request, never another editable form.
export function designPages({panel, form, sample, signal, change}) {
    const find = key => panel.querySelector('[data-design-' + key + ']');
    const browser = panel.querySelector('.design-page-browser');
    const controls = panel.querySelector('.design-page-controls');
    const settings = panel.querySelector('.site-design-controls');
    const opener = find('page');
    const expand = find('expand');
    const search = find('page-search');
    const list = find('page-list');
    const status = find('page-status');
    const local = {
        title: sample ? 'Sample page' : form.elements.namedItem('title').value.trim() || 'Untitled page',
        path: sample ? '' : form.elements.namedItem('slug').value.trim(),
    };
    let entries = [local];
    let active = local;
    let destination;
    let disabled = true;

    function neighbor(delta) {
        return entries[(entries.indexOf(active) + delta + entries.length) % entries.length];
    }

    function describe() {
        const here = active === local;
        const label = here ? (sample ? 'Sample page' : 'This draft') : active.hidden ? 'Unlisted page' : 'Saved page';
        const description = here && sample ? label : label + ' · ' + active.title + (active.path ? ' · ' + active.path : '');
        find('page-name').textContent = here ? (sample ? 'Pages' : label) : active.title;
        opener.title = description;
        opener.setAttribute('aria-label', 'Choose a page to preview. ' + description);
        for (const [name, delta] of [['previous', -1], ['next', 1]]) {
            const button = find(name);
            const page = neighbor(delta);
            const title = page === local && !sample ? 'This draft' : page.title;
            button.title = 'Preview ' + name + ' page · ' + title;
            button.setAttribute('aria-label', button.title);
        }
        status.textContent = description;
        if (sample) panel.querySelector('[data-style-example]').hidden = !here;
        find('preview').setAttribute('aria-label', sample && here ? 'Sample page for site styles' : 'Preview of ' + active.title);
        find('return').textContent = sample ? 'Back to sample page' : 'Back to this draft';
    }

    function choose(entry, fragment = '') {
        if (disabled || !entry) return;
        if (browser.open) browser.close();
        if (active === entry) return;
        active = entry;
        destination = fragment;
        describe();
        change();
    }

    function rowText(tag, value) {
        const el = document.createElement(tag);
        el.textContent = value;
        return el;
    }

    const searchable = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase();
    function rows() {
        const term = searchable(search.value.trim());
        list.replaceChildren();
        for (const entry of entries) {
            const here = entry === local;
            const kind = here ? (sample ? 'Sample' : 'Editing') : entry.hidden ? 'Unlisted' : 'Saved';
            if (term && ![entry.title, entry.path, kind].some(text => searchable(text).includes(term))) continue;
            const row = document.createElement('button');
            row.type = 'button';
            row.setAttribute('aria-current', String(entry === active));
            row.dataset.previewPage = here ? 'current' : entry.id;
            row.append(rowText('strong', entry.title), rowText('small', entry.path || (sample ? 'Example content' : 'In this editor')),
                rowText('span', kind));
            row.addEventListener('click', () => choose(entry));
            list.append(row);
        }
        list.scrollTop = 0;
        const count = list.childElementCount;
        find('page-total').textContent = count ? count + (count === 1 ? ' page' : ' pages')
            : 'No matches. Try another name or address.';
    }

    opener.addEventListener('click', () => {
        search.value = '';
        rows();
        browser.showModal();
        search.focus();
        list.querySelector('[aria-current=true]')?.scrollIntoView({block: 'nearest'});
    });
    browser.addEventListener('cancel', event => { event.preventDefault(); browser.close(); });
    browser.addEventListener('input', event => event.stopPropagation());
    browser.addEventListener('change', event => event.stopPropagation());
    browser.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            browser.close();
        } else if (event.target === search && event.key === 'Enter') {
            event.preventDefault();
            list.firstElementChild?.click();
        } else if (list.contains(event.target) && (event.key === 'Home' || event.key === 'End')) {
            event.preventDefault();
            (event.key === 'Home' ? list.firstElementChild : list.lastElementChild).focus();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const fromSearch = !list.contains(event.target);
            const next = event.key === 'ArrowDown'
                ? (fromSearch ? list.firstElementChild : event.target.nextElementSibling)
                : (fromSearch ? list.lastElementChild : event.target.previousElementSibling);
            (next || search).focus();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    });
    search.addEventListener('input', rows);
    find('page-close').addEventListener('click', () => browser.close());
    find('previous').addEventListener('click', () => choose(neighbor(-1)));
    find('next').addEventListener('click', () => choose(neighbor(1)));
    find('return').addEventListener('click', () => {
        choose(local);
        opener.focus();
    });

    function resize(expanded) {
        settings.hidden = expanded;
        panel.classList.toggle('design-expanded', expanded);
        expand.setAttribute('aria-pressed', String(expanded));
        expand.title = expanded ? 'Show settings' : 'Expand preview';
        expand.setAttribute('aria-label', expand.title);
    }
    expand.hidden = false;
    expand.addEventListener('click', () => resize(!settings.hidden));
    signal.addEventListener('abort', () => { if (browser.open) browser.close(); }, {once: true});

    function jump(doc, fragment) {
        const target = doc.getElementById(fragment);
        if (!target?.matches('main section[data-builder-block]')) return;
        for (const menu of doc.querySelectorAll('body > header details[open]')) menu.open = false;
        target.tabIndex = -1;
        target.focus({preventScroll: true});
        target.scrollIntoView({block: 'start'});
    }

    // Resolve only known page paths before makeReadOnly strips every href.
    // The browser never follows links, even in a custom header or footer.
    function connect(doc) {
        const paths = new Map();
        for (const entry of entries) {
            if (!entry.path || entry.hidden) continue;
            const path = entry.path.replace(/\/$/, '');
            paths.set(path, paths.has(path) ? null : entry);
        }
        for (const link of doc.querySelectorAll('body > header a[href], body > footer a[href]')) {
            const href = link.getAttribute('href');
            const [path, fragment] = href.split('#', 2);
            if (fragment !== undefined && (!link.matches('.sc-header .links a')
                || !/^(contact|section-[a-z0-9]+(?:-[a-z0-9]+)*)$/.test(fragment))) continue;
            const entry = path.startsWith('/') ? paths.get(path.replace(/\/$/, '')) : !path && fragment ? active : null;
            if (!entry || (entry === active ? !fragment : controls.hidden)) continue;
            link.setAttribute('role', 'link');
            link.tabIndex = 0;
            link.title = 'Preview ' + (fragment ? link.textContent.trim() + ' · ' : '') + entry.title;
            link.setAttribute('aria-description', link.title);
            link.style.cursor = 'pointer';
            function visit(event) {
                event.preventDefault();
                if (disabled || signal.aborted || !doc.defaultView?.frameElement || doc.defaultView.frameElement.inert) return;
                if (entry === active) return jump(doc, fragment);
                choose(entry, fragment);
                opener.focus({preventScroll: true});
            }
            link.addEventListener('click', visit);
            link.addEventListener('keydown', event => { if (event.key === 'Enter') visit(event); });
        }
    }

    return {
        // A cross-page jump needs the new frame's final size and scroll position.
        afterLayout(doc) {
            if (destination) jump(doc, destination);
            destination = '';
        },
        get target() { return active === local ? null : active; },
        get expanded() { return settings.hidden; },
        collapse() {
            if (!settings.hidden) return;
            resize(false);
            expand.focus({preventScroll: true});
        },
        install(pages) {
            entries = [local, ...pages.filter(page => page.id !== form.dataset.pageId)];
            active = entries.find(page => page.id === active.id) || local;
            controls.hidden = entries.length < 2;
            describe();
        },
        disable(value) {
            disabled = value;
            for (const button of controls.querySelectorAll('button')) button.disabled = disabled;
            find('return').disabled = disabled;
        },
        connect,
    };
}
