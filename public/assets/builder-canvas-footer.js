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
        const items = social ? draft.details.social_links || [] : draft.items;
        const target = social ? profiles : list;
        const anchor = social ? '.sf-profiles' : '.sf-pages';
        const add = social ? addProfile : addPage;
        if (social) {
            add.disabled = items.length >= 10;
        } else {
            const ids = new Set(items.map(item => item.id));
            const available = current.pages.filter(page => !ids.has(page.id) && page.id !== draft.action);
            add.disabled = !available.length || items.length >= 8;
            add.replaceChildren(new Option(add.disabled ? 'All links added' : 'Choose a page', ''));
            for (const page of available) add.add(new Option(page.title, page.id));
        }
        target.replaceChildren();
        for (const [index, item] of items.entries()) {
            const page = social ? null : pages.get(item.id);
            const name = social ? 'profile ' + (index + 1) : page.title;
            const row = find('[data-footer-row]').content.firstElementChild.cloneNode(true);
            row.querySelector('strong').textContent = social ? 'Profile ' + (index + 1)
                : page.path + (draft.action === page.id ? ' · Featured' : '');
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
                items.splice(index, 1);
                items.splice(next, 0, item);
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
                items.splice(index, 1);
                showRows(social, Math.min(index, items.length - 1));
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
    action.addEventListener('change', () => {
        draft.action = action.value;
        if (!action.value) draft.actionLabel = buttonText.value = '';
        showRows(false);
        edit(true, false, '.sf-action');
    });
    addPage.addEventListener('change', () => {
        if (!addPage.value || addPage.disabled) return;
        draft.items.push({id: addPage.value, label: ''});
        showRows(false, draft.items.length - 1);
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
