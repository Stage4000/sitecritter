import {descriptionError} from './builder-canvas-image-placements.js?v=2';

// Only the new file and its library description travel between placements.
// The selected photo's crop, caption and description edits belong to it alone.
export function photoReuse({panel, images, edits, picker, sameOriginImage, photo, current, ready, apply, signal}) {
    const opener = panel.querySelector('[data-images-reuse]');
    const original = row => sameOriginImage(row.path);
    function others(row) {
        const path = original(row);
        return images.filter(item => item !== row && original(item) === path);
    }
    function excluded(item, asset) {
        if (edits.has(item)) return 'Already edited here';
        if (!picker.canReplace(item, asset.path)) return 'Already in this gallery';
        if (descriptionError(item, asset.description)) return 'Choose a shorter description for this use separately';
        return '';
    }

    let check;
    function update() {
        const row = current();
        const asset = edits.get(row)?.photo;
        const eligible = asset && !asset.smaller && original(row)
            ? others(row).filter(item => !excluded(item, asset)) : [];
        opener.hidden = !eligible.length;
        opener.textContent = eligible.length === 1 ? 'Replace 1 other use' : 'Replace ' + eligible.length + ' other uses';
        opener.disabled = !ready();
        check?.();
    }

    function open() {
        const row = current();
        const asset = edits.get(row)?.photo;
        if (!ready() || !asset || asset.smaller || !original(row)) return;
        const modal = panel.querySelector('[data-images-reuse-dialog]').content.firstElementChild.cloneNode(true);
        const find = key => modal.querySelector('[data-reuse-' + key + ']');
        const confirm = find('confirm');
        const all = find('all');
        const entries = new Map();
        for (const item of others(row)) {
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'checkbox';
            const reason = excluded(item, asset);
            input.disabled = Boolean(reason);
            if (!reason) entries.set(item, input);
            const text = document.createElement('span');
            const name = document.createElement('strong');
            name.textContent = item.name;
            text.append(item.source, name);
            const context = reason || (item.gallery !== undefined && item.caption ? item.caption : item.original);
            if (context) {
                const detail = document.createElement('small');
                detail.textContent = context;
                text.append(detail);
            }
            label.append(input, text);
            find('list').append(label);
        }
        if (!entries.size) return;
        photo(find('before'), row, row.path);
        photo(find('after'), row, asset.path);
        const selected = () => [...entries.keys()].filter(item => entries.get(item).checked);
        const stale = () => !ready() || row !== current() || edits.get(row)?.photo !== asset ||
            [...entries.keys()].some(item => excluded(item, asset));
        check = () => {
            const n = selected().length;
            const changed = stale();
            all.disabled = changed;
            all.textContent = n === entries.size ? 'Clear selection' : 'Select all';
            confirm.disabled = changed || !n;
            find('status').textContent = changed ? 'The page changed. Close and reopen Page images.' : n + ' selected';
        };
        all.hidden = entries.size < 2;
        all.onclick = () => {
            const select = selected().length !== entries.size;
            for (const input of entries.values()) input.checked = select;
            check();
        };
        find('list').onchange = check;

        function close() {
            signal.removeEventListener('abort', close);
            check = null;
            modal.close();
            modal.remove();
            if (!signal.aborted) opener.focus();
        }
        find('close').onclick = find('cancel').onclick = close;
        modal.oncancel = event => {
            event.preventDefault();
            event.stopPropagation();
            close();
        };
        confirm.onclick = () => {
            if (stale()) return check();
            const rows = selected();
            if (!rows.length) return;
            close();
            apply(new Map(rows.map(item => [item, {path: asset.path, description: asset.description}])));
        };
        signal.addEventListener('abort', close, {once: true});
        panel.append(modal);
        check();
        modal.showModal();
    }
    opener.onclick = open;
    return {update};
}
