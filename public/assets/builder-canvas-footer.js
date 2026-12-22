import {footerPageChooser} from './builder-canvas-footer-pages.js?v=1';

// Footer content is edited in place. Only saved public page IDs are choices.
// Business data follows Website settings. Empty link labels follow page titles.
export function footerFields({find, all, edit, message}) {
    const action = find('[data-footer-action]');
    const buttonText = find('[data-footer-field=actionLabel]');
    const addPage = find('[data-footer-add-page]');
    const addProfile = find('[data-footer-add-profile]');
    const contact = find('[data-footer-contacts]');
    const match = find('[data-match-header]');
    const headline = find('[data-footer-field=headline]');
    const email = find('[data-footer-detail=business_email]');
    const list = find('[data-footer-items]');
    const profiles = find('[data-footer-profiles]');
    const reserved = find('[data-footer-reserved]');
    const choose = find('[data-footer-choose]');
    const labels = new Map();
    const chooser = footerPageChooser({find, apply(items) {
        draft.items = items;
        showRows(false);
        edit(true, false, '.sf-pages');
        choose.focus();
    }});
    let current;
    let draft;
    let pages;

    function sync() {
        headline.placeholder = draft.details.business_name || current.name;
        const page = pages.get(draft.action);
        buttonText.placeholder = page?.title || '';
        find('[data-footer-button]').hidden = !page;
        contact.hidden = !draft.showContact;
        find('[data-footer-social]').hidden = !draft.showSocial;
        match.setAttribute('aria-disabled', String(draft.color === current.headerColor));
        match.style.setProperty('--footer-match', current.headerColor);
    }

    function invalid(field, bad) {
        if (bad) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
        return bad;
    }

    function validation() {
        const badEmail = invalid(email, email.validity.typeMismatch);
        find('#footer-email-help').hidden = !badEmail;
        let incomplete = 0;
        for (const [index, item] of (draft.details.social_links || []).entries()) {
            const row = profiles.children[index];
            const missing = invalid(row.querySelector('[data-footer-label]'), !item.label || item.label.includes('|'));
            const badUrl = invalid(row.querySelector('[type=url]'), !publicAddress(item.url));
            if (!incomplete && (missing || badUrl)) incomplete = index + 1;
        }
        if (incomplete) return 'In Links, give profile ' + incomplete + ' a name and public web address or remove it.';
        if (badEmail) return 'Check the public email in Details before saving.';
        return '';
    }

    function install(snapshot, value, links) {
        chooser.close();
        labels.clear();
        current = snapshot;
        draft = value;
        pages = links;
        match.hidden = !current.headerColor;
        find('[data-footer-destinations]').hidden = !pages.size;
        find('[data-footer-no-pages]').hidden = !!pages.size;
        find('[data-footer-unavailable]').hidden = draft.details.social_links !== null;
        find('[data-footer-social-controls]').hidden = draft.details.social_links === null;
        find('[data-footer-detail=business_name]').placeholder = current.name;
        for (const field of all('[data-footer-field]')) field.value = draft[field.dataset.footerField];
        for (const field of all('[data-footer-detail]')) field.value = draft.details[field.dataset.footerDetail];
        for (const field of all('[data-footer-toggle]')) field.checked = draft[field.dataset.footerToggle];
        action.replaceChildren(new Option('No button', ''));
        for (const page of current.pages) action.add(new Option(page.title, page.id));
        action.value = draft.action;
        showRows(false);
        showRows(true);
    }

    function showRows(social, focus) {
        const allItems = social ? draft.details.social_links || [] : draft.items;
        const items = social ? allItems : allItems.filter(item => item.id !== draft.action);
        const target = social ? profiles : list;
        const anchor = social ? '.sf-profiles' : '.sf-pages';
        const add = social ? addProfile : addPage;
        if (social) {
            add.disabled = items.length >= 10;
        } else {
            const ids = new Set(allItems.map(item => item.id));
            const held = allItems.find(item => item.id === draft.action);
            reserved.hidden = !held;
            if (held) {
                const page = pages.get(held.id);
                reserved.querySelector('strong').textContent = (held.label || page.title) + ' · ' + page.path;
            }
            find('[data-footer-count]').textContent = ids.size + ' / 8';
            choose.hidden = current.pages.length === 1 && !!draft.action;
            find('[data-footer-links-help]').hidden = !items.length;
            const available = current.pages.filter(page => !ids.has(page.id) && page.id !== draft.action);
            add.disabled = !available.length || ids.size >= 8;
            add.replaceChildren(new Option(ids.size >= 8 ? 'All 8 slots used' : add.disabled ? 'All pages in use' : 'Choose a page', ''));
            for (const page of available) add.add(new Option(page.title, page.id));
        }
        target.replaceChildren();
        for (const [index, item] of items.entries()) {
            const page = social ? null : pages.get(item.id);
            const name = social ? 'profile ' + (index + 1) : page.title;
            const row = find('[data-footer-row]').content.firstElementChild.cloneNode(true);
            row.querySelector('strong').textContent = social ? 'Profile ' + (index + 1) : page.title;
            const promote = row.querySelector('[data-footer-feature]');
            if (social) promote.remove();
            else {
                const path = document.createElement('small');
                path.textContent = page.path;
                row.querySelector('strong').append(path);
                promote.setAttribute('aria-label', 'Use ' + page.title + ' as button');
                promote.addEventListener('click', () => {
                    feature(item.id);
                    buttonText.focus();
                });
            }
            const label = row.querySelector('[data-footer-label]');
            label.previousElementSibling.textContent = social ? 'Profile name' : 'Link text';
            label.setAttribute('aria-label', social ? 'Profile ' + (index + 1) + ' name' : 'Link text for ' + name);
            label.placeholder = social ? 'Instagram' : page.title;
            label.maxLength = social ? 60 : 48;
            label.value = item.label;
            label.addEventListener('input', () => {
                item.label = label.value.trim();
                edit(false, false, anchor);
            });
            const url = row.querySelector('[data-footer-profile-url]');
            if (social) {
                const input = url.querySelector('input');
                input.value = item.url;
                input.setAttribute('aria-label', 'Profile ' + (index + 1) + ' URL');
                input.addEventListener('input', () => {
                    item.url = input.value.trim();
                    edit(false, false, anchor);
                });
            } else url.remove();
            const move = direction => {
                const next = index + direction;
                if (!items[next]) return;
                // Leave a reserved slot in place and move the visible rows.
                const from = allItems.indexOf(item);
                const to = allItems.indexOf(items[next]);
                [allItems[from], allItems[to]] = [allItems[to], allItems[from]];
                showRows(social, next);
                edit(true, false, anchor);
                message('Moved ' + (item.label || name) + ' to position ' + (next + 1) + '.');
            };
            for (const button of row.querySelectorAll('[data-footer-move]')) {
                const direction = Number(button.dataset.footerMove);
                button.disabled = !items[index + direction];
                button.setAttribute('aria-label', 'Move ' + name + (direction < 0 ? ' up' : ' down'));
                button.addEventListener('click', () => move(direction));
            }
            row.addEventListener('keydown', event => {
                if (event.altKey && ['ArrowDown','ArrowUp'].includes(event.key)) {
                    event.preventDefault();
                    move(event.key === 'ArrowDown' ? 1 : -1);
                }
            });
            const remove = row.querySelector('[data-footer-remove]');
            remove.setAttribute('aria-label', 'Remove ' + name);
            remove.addEventListener('click', () => {
                const remaining = items.length - 1;
                allItems.splice(allItems.indexOf(item), 1);
                showRows(social, Math.min(index, remaining - 1));
                edit(true, false, anchor);
            });
            target.append(row);
        }
        if (focus !== undefined) (target.children[focus]?.querySelector('input') || add).focus();
    }

    match.addEventListener('click', () => {
        if (!current.headerColor || draft.color === current.headerColor) return;
        draft.color = current.headerColor;
        edit();
    });
    for (const field of all('[data-footer-field]')) {
        const name = field.dataset.footerField;
        field.addEventListener('input', () => {
            draft[name] = field.value.trim();
            edit(false, false, name === 'hours' ? '.sf-contact' : name === 'actionLabel' ? '.sf-action' : '');
        });
    }
    for (const field of all('[data-footer-detail]')) {
        const name = field.dataset.footerDetail;
        field.addEventListener('input', () => {
            draft.details[name] = field.value.trim();
            edit(false, false, name === 'footer_text' ? '.sf-base' : name === 'business_name' ? '' : '.sf-contact');
        });
    }
    for (const field of all('[data-footer-toggle]')) {
        field.addEventListener('change', () => {
            draft[field.dataset.footerToggle] = field.checked;
            edit(true, false, field.dataset.footerToggle === 'showSocial' ? '.sf-base' : '.sf-contact');
        });
    }
    // Keep custom button labels with their destinations. A new button
    // starts with that page's link label or follows its live page title.
    function feature(id) {
        if (draft.action) labels.set(draft.action, draft.actionLabel);
        draft.action = action.value = id;
        const link = draft.items.find(item => item.id === id);
        draft.actionLabel = buttonText.value = labels.get(id) ?? link?.label ?? '';
        showRows(false);
        edit(true, false, id ? '.sf-action' : '.sf-pages');
    }
    action.addEventListener('change', () => feature(action.value));
    choose.addEventListener('click', () => chooser.open(pages, draft));
    find('[data-footer-restore]').addEventListener('click', () => {
        const index = draft.items.findIndex(item => item.id === draft.action);
        feature('');
        list.children[index]?.querySelector('input').focus();
    });
    find('[data-footer-release]').addEventListener('click', () => {
        draft.items = draft.items.filter(item => item.id !== draft.action);
        showRows(false);
        edit(true, false, '.sf-action');
        buttonText.focus();
    });
    addPage.addEventListener('change', () => {
        if (!addPage.value || addPage.disabled) return;
        draft.items.push({id: addPage.value, label: ''});
        showRows(false, list.children.length);
        edit(true, false, '.sf-pages');
    });
    addProfile.addEventListener('click', () => {
        draft.details.social_links.push({label: '', url: ''});
        showRows(true, draft.details.social_links.length - 1);
        edit(false);
    });

    return {install, sync, validation};
}

// Keep incomplete addresses and credentials out of preview requests as well
// as the final save. The server independently validates every submitted row.
function publicAddress(value) {
    if (!/^https?:\/\//i.test(value) || /[\s\\|]/.test(value)) return false;
    try {
        const url = new URL(value);
        if (url.username || url.password) return false;
        for (const part of [url.searchParams, new URLSearchParams(url.hash.slice(1))]) {
            for (const key of part.keys()) {
                if (/^(token|accesstoken|authtoken|apikey|password|secret|clientsecret)$/i.test(key.replace(/[^a-z]/ig,''))) return false;
            }
        }
        return true;
    } catch { return false; }
}
