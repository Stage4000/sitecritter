import {openImageLibrary} from './builder-canvas-media.js?v=2';

export function headerFields({dialog, form, panel, signal, rememberUpload, find, all, choose, edit, message, active, store}) {
    let draft;
    let pages;
    const brand = find('[data-header-brand]');
    const logo = find('.header-logo');
    const action = find('[data-header-action]');
    const announcement = find('[data-header-notice]');
    const destination = find('[data-header-notice-page]');
    const rows = find('[data-header-items]');

    function sync() {
        choose('[data-header-mark]', 'headerMark', draft.logo ? 'logo' : draft.mark);
        destination.value = draft.noticePage;
        find('[data-header-destination]').hidden = !draft.notice || pages.size === 0;
        find('[data-header-notice-help]').hidden = !draft.noticePage;
        logo.hidden = !draft.logo;
        const image = logo.querySelector('img');
        if (!draft.logo) image.removeAttribute('src');
        else if (image.getAttribute('src') !== draft.logo) image.src = draft.logo;
        find('[data-header-only]').checked = draft.mark === 'logo-only';
    }

    function chooseLogo(button) {
        openImageLibrary({
            dialog, form, signal, current: active,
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

    function install(snapshot, value, links) {
        draft = value;
        pages = links;
        brand.value = draft.brand;
        brand.placeholder = snapshot.name;
        announcement.value = draft.notice;
        destination.replaceChildren(new Option('No link', ''));
        for (const page of snapshot.pages) destination.add(new Option(page.title, page.id));
        showMenu();
    }

    for (const button of all('[data-header-mark]')) {
        button.addEventListener('click', () => {
            if (button.dataset.headerMark === 'logo') return chooseLogo(button);
            draft.mark = button.dataset.headerMark;
            draft.logo = '';
            edit();
        });
    }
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
    return {sync, install};
}
