import {openImageLibrary} from './builder-canvas-media.js?v=photo-stack-release-composed-20261230';

// Use the same Site images, bundled illustrations and upload queue as Content.
// Selecting a file only proposes a change. The page editor owns the single undo.
export function photoPicker({panel, dialog, form, signal, sameOriginImage, hasUploads, rememberUpload,
    current, pathOf, images, ready, apply}) {
    // Reserve original gallery paths too, so Restore photo is always safe.
    function reserved(row) {
        const siblings = row.gallery === undefined ? [row] : images.filter(other => row.index === other.index);
        const paths = siblings.flatMap(other => [other.path, pathOf(other)]);
        return new Set(paths.map(sameOriginImage).filter(Boolean));
    }
    const valid = path => path && sameOriginImage(path) === path;
    const media = {dialog, form, signal, current: ready};

    function replace(button) {
        const row = current();
        if (!row || !ready()) return;
        const paths = reserved(row);
        openImageLibrary({
            ...media,
            pick: {
                rememberUpload, limit: 1, paths: [...paths], hasUploads: hasUploads(),
                apply([path], description) {
                    if (!ready() || row !== current() || !valid(path) || paths.has(path)) return false;
                    apply(new Map([[row, {path, description}]]));
                    return true;
                },
            },
            refresh() {
                if (panel.open) button.focus({preventScroll: true});
            },
        });
    }

    function batch(button, slots) {
        if (!ready() || slots.length < 2) return;
        // Disable a photo only when none of the available destinations can take it.
        const occupied = new Map(slots.map(row => [row, reserved(row)]));
        const allowed = (row, path) => !occupied.get(row).has(path);
        const paths = [...occupied.get(slots[0])].filter(path => slots.every(row => !allowed(row, path)));
        const limit = Math.min(slots.length, 12);
        let selected;
        openImageLibrary({
            ...media,
            pick: {
                rememberUpload, paths, limit, adding: true, gallery: true, hasUploads: hasUploads(),
                match(assets) {
                    if (!ready() || !assets.length || assets.length > limit ||
                        !assets.every(asset => valid(asset.public_path))) return false;
                    selected = assets;
                    return true;
                },
            },
            refresh(accepted) {
                if (!panel.open) return;
                if (accepted && selected && ready()) {
                    matchPhotos({panel, signal, button, slots, selected, allowed, sameOriginImage, ready, apply});
                } else button.focus();
            },
        });
    }

    // A replacement shared across different blocks must obey the same
    // site and gallery rules as a placement made directly in Media.
    return {replace, batch, canReplace: (row, path) => valid(path) && !reserved(row).has(path)};
}

// Show the actual before/after pairs. A selection may cover just part of a page.
// A swap must still fit both galleries and can never repeat an existing photo.
function matchPhotos({panel, signal, button, slots, selected, allowed, sameOriginImage, ready, apply}) {
    const modal = panel.querySelector('[data-images-matching]').content.firstElementChild.cloneNode(true);
    const find = key => modal.querySelector('[data-match-' + key + ']');
    const accept = find('accept');
    const pairs = [];
    const notice = find('notice');

    function thumbnail(node, path) {
        const local = path && sameOriginImage(path);
        if (!local) {
            node.textContent = path ? 'No preview' : 'Choose';
            return;
        }
        if (node.firstElementChild?.getAttribute('src') === local) return;
        const image = document.createElement('img');
        image.alt = '';
        image.src = local;
        image.onerror = () => { if (node.contains(image)) node.textContent = 'Unavailable'; };
        node.replaceChildren(image);
    }

    function close() {
        signal.removeEventListener('abort', close);
        modal.close();
        modal.remove();
        if (!signal.aborted && panel.open) button.focus();
    }

    function update() {
        const missing = pairs.filter(pair => !pair.slot).length;
        accept.disabled = Boolean(missing) || !ready();
        notice.textContent = !ready() ? 'The draft changed. Reopen Page images.'
            : missing ? 'Choose a different destination for each photo.'
            : 'Replacements clear old crops and gallery captions. Review before applying.';
        for (const {slot, select, swatch, heading} of pairs) {
            heading.textContent = slot ? 'Replace · ' + slot.name : 'Replace';
            select.value = slot ? String(slots.indexOf(slot)) : '';
            thumbnail(swatch, slot?.path);
        }
    }

    for (const asset of selected) {
        const row = find('row').content.firstElementChild.cloneNode(true);
        const select = row.querySelector('select');
        const name = asset.original_name;
        const path = asset.public_path;
        row.querySelector('[data-match-name]').textContent = name;
        thumbnail(row.querySelector('[data-match-to]'), path);
        select.setAttribute('aria-label', 'Place ' + name);
        select.add(new Option('Select destination', ''));
        for (const [i, slot] of slots.entries()) {
            const option = new Option(slot.source + ' · ' + slot.name, String(i));
            option.disabled = !allowed(slot, path);
            select.add(option);
        }
        const slot = slots.find(item => allowed(item, path) && !pairs.some(p => p.slot === item));
        // Keep the placement number visible in the field. Show the full
        // block name for the active destination even on a narrow phone.
        const pair = {select, swatch: row.querySelector('[data-match-from]'),
            heading: row.querySelector('[data-match-heading]'), asset, slot};
        select.onchange = () => {
            const next = select.value === '' ? undefined : slots[Number(select.value)];
            const other = next && pairs.find(p => p !== pair && p.slot === next);
            if (other) other.slot = pair.slot && allowed(pair.slot, other.asset.public_path) ? pair.slot : undefined;
            pair.slot = next;
            update();
        };
        pairs.push(pair);
        find('list').append(row);
    }
    update();
    accept.onclick = () => {
        if (!ready()) return update();
        const changes = new Map();
        for (const {asset, slot} of pairs) {
            if (!slot || changes.has(slot) || !allowed(slot, asset.public_path)) return update();
            changes.set(slot, {path: asset.public_path, description: asset.alt_text.trim()});
        }
        close();
        apply(changes);
    };
    find('cancel').onclick = close;
    signal.addEventListener('abort', close, {once: true});
    modal.addEventListener('cancel', event => { event.preventDefault(); close(); });
    panel.append(modal);
    modal.showModal();
    pairs[0].select.focus();
}
