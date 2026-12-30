(() => {
    'use strict';

    const form = document.querySelector('[data-photo-page]');
    if (!form) return;
    const list = form.querySelector('[data-list]');
    const prototype = form.querySelector('[data-row]').content.firstElementChild;
    const choices = Array.from(form.querySelectorAll('[data-choice]'));
    const limit = Number(form.dataset.limit);
    const idOf = row => row.querySelector('[data-photo-id]').value;
    const nameOf = row => row.querySelector('[data-filename]').textContent;
    const status = form.querySelector('[data-status]');
    const open = form.querySelector('button[value="open"]');
    const removed = form.querySelector('[data-removed]');
    let lastRemoval = null;
    const selection = () => Array.from(list.children);

    // Draw small layout samples from the already loaded selection. No extra
    // photo requests, file copies or image data in the submission.
    const samples = form.querySelectorAll('[data-sample]');
    function samplePhotos() {
        const photos = selection().slice(0, 4).map(row => row.querySelector('img'));
        const ready = photos.length > 0 && photos.every(photo => photo.complete && photo.naturalWidth > 0);
        const grid = [[0, 0, 142, 88], [146, 0, 142, 88], [0, 92, 142, 88], [146, 92, 142, 88]];
        const frames = {
            grid, full: grid,
            lead: [[0, 0, 288, 104], [0, 108, 142, 72], [146, 108, 142, 72]],
            story: [[0, 0, 158, 180], [162, 0, 126, 88], [162, 92, 126, 88]],
        };
        let rendered = false;
        for (const canvas of samples) {
            const context = canvas.getContext('2d');
            canvas.hidden = !ready || !context;
            if (canvas.hidden) continue;
            const layout = canvas.dataset.sample;
            const cells = photos.length === 1 ? [[0, 0, 288, layout === 'lead' ? 124 : 180]]
                : photos.length === 2 && (layout === 'grid' || layout === 'full')
                    ? [[0, 0, 142, 180], [146, 0, 142, 180]] : frames[layout];
            context.clearRect(0, 0, canvas.width, canvas.height);
            cells.forEach(([x, y, w, h], index) => {
                const photo = photos[index];
                if (!photo) return;
                const fit = layout === 'full' ? Math.min : Math.max;
                const scale = fit(w / photo.naturalWidth, h / photo.naturalHeight);
                const width = scale * photo.naturalWidth;
                const height = scale * photo.naturalHeight;
                context.save();
                context.beginPath();
                context.rect(x, y, w, h);
                context.clip();
                context.drawImage(photo, x + (w - width) / 2, y + (h - height) / 2, width, height);
                context.restore();
            });
            rendered = true;
        }
        form.querySelector('[data-sample-hint]').hidden = !rendered;
    }

    list.addEventListener('load', samplePhotos, true);
    function refresh(message = '') {
        const rows = selection();
        const ids = rows.map(idOf);
        rows.forEach((row, index) => {
            row.querySelector('[data-position]').textContent = index + 1;
            row.querySelector('[data-move="earlier"]').disabled = index === 0;
            row.querySelector('[data-move="later"]').disabled = index === rows.length - 1;
        });
        for (const choice of choices) {
            const rank = ids.indexOf(choice.value) + 1;
            choice.checked = rank > 0;
            choice.disabled = !rank && rows.length >= limit;
            choice.closest('label').querySelector('[data-rank]').textContent = rank || '';
        }
        form.querySelectorAll('[data-count]').forEach(node => { node.textContent = rows.length; });
        form.querySelector('[data-empty]').hidden = rows.length > 0;
        form.querySelector('[data-limit-hint]').hidden = rows.length < limit;
        open.disabled = rows.length === 0;
        removed.hidden = !lastRemoval || rows.length >= limit;
        samplePhotos();
        if (message) status.textContent = message + ' ' + rows.length + ' of ' + limit + ' selected.';
    }

    function add(choice) {
        const card = choice.closest('label');
        const name = card.querySelector('[data-source-name]').textContent;
        const row = prototype.cloneNode(true);
        const id = choice.value;
        const field = row.querySelector('[data-photo-id]');
        field.name = 'photos[]';
        field.value = id;
        row.querySelector('img').src = card.querySelector('img').src;
        row.querySelectorAll('[data-text]').forEach(input => { input.name = input.dataset.text + '[' + id + ']'; });
        row.querySelector('[data-default]').textContent = card.querySelector('[data-source-alt]').textContent;
        const filename = row.querySelector('[data-filename]');
        filename.textContent = name;
        filename.title = name;
        row.querySelectorAll('[data-subject]').forEach(label => { label.textContent = name; });
        row.querySelectorAll('[data-move]').forEach(button => { button.value = button.dataset.move + ':' + id; });
        list.append(row);
        refresh('Added ' + name + '.');
    }

    function remove(row) {
        lastRemoval = {row, index: selection().indexOf(row)};
        row.remove();
        removed.querySelector('[data-removed-name]').textContent = nameOf(row);
        refresh('Removed ' + nameOf(row) + '. Undo removal is available after the list.');
    }
    function restore(focusRow) {
        if (!lastRemoval || list.children.length >= limit) return;
        const {row, index} = lastRemoval;
        lastRemoval = null;
        list.insertBefore(row, list.children[index] || null);
        refresh('Restored ' + nameOf(row) + '.');
        if (focusRow) row.querySelector('summary').focus();
    }
    form.querySelector('[data-restore]').addEventListener('click', () => restore(true));

    for (const choice of choices) {
        // Submit each id exactly once, in the order shown in the list.
        choice.removeAttribute('name');
        choice.addEventListener('change', () => {
            const rows = selection();
            const current = rows.find(row => idOf(row) === choice.value);
            if (current && !choice.checked) {
                remove(current);
            } else if (!current && choice.checked && rows.length < limit) {
                if (lastRemoval && idOf(lastRemoval.row) === choice.value) restore(false);
                else add(choice);
            } else {
                refresh();
            }
        });
    }
    list.addEventListener('click', event => {
        const action = event.target.closest('[data-move]');
        if (!action || action.disabled) return;
        event.preventDefault();
        const row = action.closest('[data-selection]');
        const next = row.nextElementSibling;
        const previous = row.previousElementSibling;
        if (action.dataset.move === 'remove') {
            remove(row);
            const choice = choices.find(input => input.value === idOf(row));
            const adjacent = next || previous;
            const target = adjacent ? adjacent.querySelector('[data-move="remove"]') : choice || form.elements.namedItem('q');
            target.focus();
            return;
        }
        if (action.dataset.move === 'earlier' && previous) list.insertBefore(row, previous);
        if (action.dataset.move === 'later' && next) list.insertBefore(next, row);
        refresh('Moved ' + nameOf(row) + ' to position ' + (selection().indexOf(row) + 1) + '.');
        (action.disabled ? row.querySelector('[data-move]:enabled') : action).focus();
    });

    form.addEventListener('submit', event => {
        if (event.submitter !== open) return;
        const title = form.elements.namedItem('title');
        if (!title.value.trim()) {
            event.preventDefault();
            title.setCustomValidity('Enter a page title.');
            title.reportValidity();
            title.setCustomValidity('');
        }
    });
    // Search and paging carry the selection in the same form. Only warn when
    // leaving it behind. Do not put filenames or unsaved copy in browser storage.
    let continuing = false;
    form.addEventListener('submit', event => { continuing = !event.defaultPrevented; });
    window.addEventListener('pageshow', () => { continuing = false; });
    window.addEventListener('beforeunload', event => {
        if (continuing) return;
        const fields = form.elements;
        if (!list.children.length && !lastRemoval && fields.namedItem('title').value === 'Gallery'
            && !fields.namedItem('intro').value && !fields.namedItem('destination')?.value
            && !fields.namedItem('button_label')?.value) return;
        event.preventDefault();
        event.returnValue = '';
    });

    const update = form.querySelector('[data-update]');
    if (update) update.hidden = true;
    refresh();
    document.querySelector('[data-photo-notice]')?.focus();
})();
