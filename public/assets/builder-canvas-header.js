import {headerPreview} from './builder-canvas-header-preview.js?v=1';
import {headerStore, sameDesign} from './builder-canvas-header-store.js?v=1';
import {openImageLibrary} from './builder-canvas-media.js?v=2';
import {connectAccent} from './builder-canvas-page.js?v=6';

export function connectSiteHeader(context) {
    const {dialog, signal, commit} = context;
    const template = dialog.querySelector('[data-header-template]');
    if (!template) return;
    function open(opener) {
        if (dialog.querySelector('.site-header-editor[open]')) return;
        commit();
        const panel = template.content.firstElementChild.cloneNode(true);
        dialog.append(panel);
        editHeader(context, panel, opener);
    }
    for (const opener of dialog.querySelectorAll('[data-site-header]')) {
        opener.addEventListener('click', () => open(opener), {signal});
    }
    return open;
}

function editHeader({dialog, form, render, signal, rememberUpload, saved}, panel, opener) {
    const lifetime = new AbortController();
    const find = selector => panel.querySelector(selector);
    const all = selector => panel.querySelectorAll(selector);
    const settings = find('fieldset');
    const save = find('[data-header-save]');
    const notice = find('[data-header-message]');
    const confirmation = find('[data-header-confirm]');
    const compare = find('[data-header-compare]');
    const conflict = find('[data-header-conflict]');
    const brand = find('[data-header-brand]');
    const custom = find('[data-header-custom]');
    const pageColor = form.elements.namedItem('accent_color').value;
    const syncColor = connectAccent(panel, custom, pageColor, lifetime.signal, 'Match page accent');
    const logo = find('.header-logo');
    const action = find('[data-header-action]');
    const announcement = find('[data-header-notice]');
    const destination = find('[data-header-notice-page]');
    const rows = find('[data-header-items]');
    const store = headerStore(form, panel.dataset.identity);
    const preview = headerPreview({panel, render, signal: lifetime.signal, shortcuts, ready(value) {
        rendered = value;
        controls();
    }});
    let current;
    let draft;
    let pending = false;
    let rendered = false;
    let comparing = false;
    let uncertain = false;
    let blocked = false;
    let pages;
    const dirty = () => !!draft && (uncertain || !sameDesign(current.design, draft));

    function message(text, error = false) {
        notice.textContent = text;
        notice.classList.toggle('header-warning', error);
    }

    function controls() {
        const changed = dirty();
        save.disabled = !rendered || (!changed && !current?.logoUnavailable) || pending || comparing || blocked;
        settings.disabled = pending || !current;
        compare.hidden = !changed || current?.logoUnavailable;
        compare.disabled = pending;
        compare.textContent = comparing ? 'Show changes' : 'Show saved';
        compare.setAttribute('aria-pressed', String(comparing));
        conflict.hidden = !blocked;
        find('[data-header-reload]').disabled = pending;
    }

    function close() {
        signal.removeEventListener('abort', close);
        lifetime.abort();
        panel.close();
        panel.remove();
        if (!signal.aborted) opener.focus({preventScroll: true});
    }

    function back() {
        if (pending && current) return;
        if (!dirty()) return close();
        if (!confirmation.hidden) return keep();
        confirmation.hidden = false;
        message('Discard your header changes? Your page edits will stay here.');
        find('[data-header-keep]').focus();
    }

    function keep() {
        confirmation.hidden = true;
        describe();
        find('[data-header-close]').focus();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            back();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            if (!save.disabled) save.click();
        }
    }

    function describe() {
        if (blocked) message('The saved site changed. Load the latest header to replace your edits.', true);
        else if (uncertain) message('Save not confirmed. Check the preview and retry.', true);
        else if (comparing) message('Showing the previously saved header on this page.');
        else if (dirty() && draft.layout === 'original') message('Saving Original removes custom branding, menu labels and announcements across the site.', true);
        else if (current.logoUnavailable && draft.mark === 'text') message('The saved logo is unavailable. Choose a new logo or save the brand name instead.', true);
        else if (dirty()) message('Unsaved header. Publish a checked release to update all pages.');
        else message('Shared by all pages. Page edits are saved separately.');
    }

    function choose(selector, attribute, value) {
        for (const button of all(selector)) {
            button.setAttribute('aria-pressed', String(button.dataset[attribute] === value));
        }
    }

    function sync() {
        choose('[data-header-layout]', 'headerLayout', draft.layout);
        choose('[data-header-tone]', 'headerTone', draft.tone);
        choose('[data-header-mark]', 'headerMark', draft.logo ? 'logo' : draft.mark);
        custom.value = draft.color;
        panel.style.setProperty('--site-accent', draft.color);
        syncColor();
        destination.value = draft.noticePage;
        find('[data-header-destination]').hidden = !draft.notice || pages.size === 0;
        find('[data-header-notice-help]').hidden = !draft.noticePage;
        find('[data-header-original]').hidden = draft.layout !== 'original';
        logo.hidden = !draft.logo;
        const image = logo.querySelector('img');
        if (!draft.logo) image.removeAttribute('src');
        else if (image.getAttribute('src') !== draft.logo) image.src = draft.logo;
        find('[data-header-only]').checked = draft.mark === 'logo-only';
    }

    function edit(immediate = true, layout = false) {
        if (!layout && draft.layout === 'original') draft.layout = 'studio';
        confirmation.hidden = true;
        comparing = false;
        sync();
        describe();
        preview.update(draft, immediate);
    }

    function chooseLogo(button) {
        openImageLibrary({
            dialog, form, signal: lifetime.signal, current: () => panel.open && !pending,
            pick: {
                logo: true, hasUploads: true, limit: 1, paths: [], rememberUpload,
                apply([path]) {
                    if (!store.local.test(path)) return false;
                    draft.logo = path;
                    if (draft.mark !== 'logo-only') draft.mark = 'logo';
                    edit();
                    return true;
                },
            },
            refresh: () => button.focus({preventScroll: true}),
        });
    }

    function showMenu() {
        const empty = !draft.items.length;
        find('[data-header-empty]').hidden = !empty;
        find('[data-header-links]').hidden = empty;
        find('[data-header-feature]').hidden = !draft.action;
        action.replaceChildren(new Option('No button', ''));
        rows.replaceChildren();
        const items = draft.items.filter(item => item.id !== draft.action);
        const ordered = draft.action ? [...items, draft.items.find(item => item.id === draft.action)] : items;
        for (const [index, item] of ordered.entries()) {
            const page = pages.get(item.id);
            action.add(new Option(item.label || page.title, item.id));
            const row = find('[data-header-row]').content.firstElementChild.cloneNode(true);
            const label = row.querySelector('input');
            label.value = item.label;
            label.placeholder = page.title;
            label.setAttribute('aria-label', 'Menu label for ' + page.title);
            row.querySelector('label span').textContent = page.path;
            label.addEventListener('input', () => {
                item.label = label.value.trim();
                action.options[index + 1].textContent = item.label || page.title;
                edit(false);
            });
            const featured = item.id === draft.action;
            row.classList.toggle('header-action-row', featured);
            const move = direction => {
                if (featured || !items[index + direction]) return;
                // Leave the pinned button in its original position in the underlying order.
                const a = draft.items.indexOf(item);
                const b = draft.items.indexOf(items[index + direction]);
                [draft.items[a], draft.items[b]] = [draft.items[b], draft.items[a]];
                showMenu();
                rows.children[index + direction].querySelector('input').focus();
                edit();
                message('Moved ' + (item.label || page.title) + ' to position ' + (index + direction + 1) + '.');
            };
            for (const button of row.querySelectorAll('button')) {
                const step = Number(button.dataset.direction);
                button.disabled = featured || !items[index + step];
                button.setAttribute('aria-label', 'Move ' + page.title + (step < 0 ? ' up' : ' down'));
                button.addEventListener('click', () => move(step));
            }
            row.addEventListener('keydown', event => {
                if (event.altKey && ['ArrowDown','ArrowUp'].includes(event.key)) {
                    event.preventDefault();
                    move(event.key === 'ArrowDown' ? 1 : -1);
                }
            });
            rows.append(row);
        }
        action.value = draft.action;
    }

    function install(snapshot) {
        current = snapshot;
        pages = new Map(current.pages.map(page => [page.id, page]));
        draft = structuredClone(current.design);
        if (draft.layout === 'original') draft.color = pageColor;
        uncertain = comparing = blocked = false;
        confirmation.hidden = true;
        brand.value = draft.brand;
        brand.placeholder = current.name;
        announcement.value = draft.notice;
        destination.replaceChildren(new Option('No link', ''));
        for (const page of current.pages) destination.add(new Option(page.title, page.id));
        sync();
        showMenu();
        controls();
        describe();
        preview.update(draft, true);
    }

    async function load() {
        if (pending) return;
        pending = true;
        controls();
        const result = await store.request(lifetime.signal);
        if (lifetime.signal.aborted) return;
        pending = false;
        if (result.snapshot) {
            if (current) saved(result.snapshot.design.layout);
            install(result.snapshot);
            return;
        }
        controls();
        if (!current) preview.failed(result.issue);
        message(result.issue, true);
    }

    async function submit() {
        if (save.disabled) return;
        pending = true;
        confirmation.hidden = true;
        controls();
        message('Saving the site header…');
        const result = await store.request(lifetime.signal, current, draft);
        if (lifetime.signal.aborted) return;
        pending = false;
        if (result.snapshot) {
            install(result.snapshot);
            saved(current.design.layout);
            message('Header saved. Publish a checked release to update the visitor site.');
            find('[data-header-close]').focus();
            return;
        }
        blocked = !!result.conflict;
        uncertain = !blocked;
        controls();
        if (blocked) {
            describe();
            find('[data-header-reload]').focus();
        } else {
            message(result.issue, true);
            save.focus();
        }
    }

    for (const tab of all('[data-header-tab]')) {
        tab.addEventListener('click', () => {
            choose('[data-header-tab]', 'headerTab', tab.dataset.headerTab);
            for (const content of all('[data-header-content]')) content.hidden = content.dataset.headerContent !== tab.dataset.headerTab;
        });
    }
    for (const button of all('[data-header-layout]')) {
        button.addEventListener('click', () => {
            draft.layout = button.dataset.headerLayout;
            edit(true, true);
        });
    }
    for (const button of all('[data-header-mark]')) {
        button.addEventListener('click', () => {
            if (button.dataset.headerMark === 'logo') return chooseLogo(button);
            draft.mark = button.dataset.headerMark;
            draft.logo = '';
            edit();
        });
    }
    for (const button of all('[data-header-tone]')) {
        button.addEventListener('click', () => { draft.tone = button.dataset.headerTone; edit(); });
    }
    custom.addEventListener('input', () => { draft.color = custom.value; edit(false); });
    brand.addEventListener('input', () => { draft.brand = brand.value.trim(); edit(false); });
    announcement.addEventListener('input', () => {
        draft.notice = announcement.value.trim();
        if (!draft.notice) draft.noticePage = '';
        edit(false);
    });
    destination.addEventListener('change', () => { draft.noticePage = destination.value; edit(); });
    find('[data-header-logo]').addEventListener('click', event => chooseLogo(event.currentTarget));
    find('[data-header-only]').addEventListener('change', event => {
        draft.mark = event.target.checked ? 'logo-only' : 'logo';
        edit();
    });
    action.addEventListener('change', () => { draft.action = action.value; showMenu(); edit(); });
    find('[data-header-close]').addEventListener('click', back);
    find('[data-header-keep]').addEventListener('click', keep);
    find('[data-header-discard]').addEventListener('click', close);
    find('[data-header-reload]').addEventListener('click', load);
    find('[data-header-retry]').addEventListener('click', () => {
        if (!current) load();
        else preview.update(comparing ? current.design : draft, true);
    });
    compare.addEventListener('click', () => {
        comparing = !comparing;
        preview.update(comparing ? current.design : draft, true);
        describe();
    });
    save.addEventListener('click', submit);
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); back(); });
    window.addEventListener('beforeunload', event => {
        if (!dirty()) return;
        event.preventDefault();
        event.returnValue = true;
    }, {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    panel.showModal();
    load();
}
