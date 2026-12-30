import {bindFileDrop} from './builder-canvas-file-drop.js?v=1';
import {openImageLibrary} from './builder-canvas-media.js?v=photo-stack-release-composed-20261230';

// This is an alternate presentation of the native uploaded-image select.
// Keep its duplicate checks, gallery limits, history, and draft serialization.
export function connectImageChoices(dialog, signal, form, bindings) {
    const service = form.dataset.serviceId;
    const fields = dialog.querySelector('.visual-fields');
    const template = dialog.querySelector('[data-site-images]');
    const rows = new Map();
    const local = new RegExp('^/uploads/service-' + service + '/[A-Za-z0-9_-]+\\.(png|jpe?g|gif|webp)$', 'i');

    function launch(media, button, files) {
        const binding = bindings.get(media);
        const details = media.querySelector('.studio-media-controls');
        const pick = binding.beginPick();
        openImageLibrary({
            dialog, form, signal, pick, files, upload: button.hasAttribute('data-open-upload'),
            current: () => details.open && fields.contains(media) && binding === bindings.get(media),
            refresh(applied) {
                if (applied || files) details.open = false;
                sync();
                if (!fields.contains(media)) return;
                if (applied || files) {
                    const selected = media.querySelector(pick.gallery ? '[data-visual-photo][aria-pressed=true]' : '.photo-change');
                    const target = selected || details.querySelector('summary');
                    target.focus({preventScroll: true});
                    target.scrollIntoView({block: 'center'});
                    if (applied) media.dispatchEvent(new Event('builder:show-photo', {bubbles: true}));
                } else if (!button.isConnected) details.querySelector('[data-open-images]')?.focus();
            },
        });
    }

    function drop(media, files, photo) {
        const binding = bindings.get(media);
        const details = media.querySelector('.studio-media-controls');
        if (!binding || !fields.contains(media) || !media.getClientRects().length) return;
        if (binding.block.type === 'gallery') {
            if (photo !== undefined) {
                const tile = media.querySelector('[data-visual-photo="' + photo + '"]');
                if (!tile) return;
                tile.click();
                binding.replaceAt(photo);
            } else if (details.hasAttribute('data-replace-photo')) binding.replaceAt(null);
        }
        details.open = true;
        sync();
        const upload = details.querySelector('[data-open-upload]');
        if (upload && !upload.disabled) launch(media, upload, files);
    }

    bindFileDrop(dialog, target => {
        const area = target.closest('.photo-change, [data-visual-photo], .photo-heading, .visual-image-launch');
        if (!area || !fields.contains(area)) return null;
        const media = area.closest('.studio-media');
        const position = area.dataset.visualPhoto ?? area.closest('.studio-media-controls')?.dataset.replacePhoto;
        const photo = position === undefined ? undefined : Number(position);
        if (photo === undefined && bindings.get(media)?.block.type === 'gallery' && media.querySelectorAll('[data-visual-photo]').length >= 12) return null;
        return {media, photo, element: area};
    }, ({media, photo}, files) => drop(media, files, photo), signal);

    function choices(details) {
        const media = details.closest('.studio-media');
        const binding = bindings.get(media);
        const select = details.querySelector('select');
        if (!binding || !select) return;
        const input = details.querySelector('.studio-field input, .studio-field textarea');
        const gallery = input.tagName === 'TEXTAREA';
        const replacing = details.hasAttribute('data-replace-photo');
        const assets = Array.from(select.options).filter(option => local.test(option.value));

        const panel = template.content.firstElementChild.cloneNode(true);
        const actions = panel.querySelector('.visual-image-launch');
        const quick = panel.querySelector('[data-media-quick]');
        quick.hidden = !assets.length;
        for (const button of actions.querySelectorAll('button')) {
            button.addEventListener('click', () => launch(media, button));
        }
        const grid = panel.querySelector('[data-image-grid]');
        const note = panel.querySelector('[data-image-note]');
        const count = panel.querySelector('[data-image-count]');
        const tools = panel.querySelector('.visual-image-tools');
        const search = tools.querySelector('input');
        const clear = tools.querySelector('[data-image-clear]');
        const turn = tools.querySelector('[data-image-turn]');
        const [prev, next] = turn.querySelectorAll('button');
        const paths = () => input.value.split('\n').map(path => path.trim()).filter(Boolean);
        const pageSize = 6;
        const searchable = assets.length > pageSize;
        let matches = assets;
        let start = 0;
        let lastValue = input.value;
        let used = paths();

        function paintSelection() {
            const full = gallery && !replacing && used.length >= 12;
            for (const button of actions.querySelectorAll('button')) button.disabled = full;
            if (!gallery) select.value = assets.find(option => option.value === used[0])?.value || '';
            for (const tile of grid.children) {
                const chosen = used.includes(tile.dataset.siteImage);
                tile.setAttribute('aria-pressed', String(chosen));
                tile.setAttribute('aria-disabled', String(chosen || full));
            }
            note.textContent = full ? 'Remove an image before adding another.' : '';
        }

        function show(offset) {
            start = offset;
            grid.replaceChildren();
            for (const option of matches.slice(start, start + pageSize)) {
                const tile = document.createElement('button');
                tile.type = 'button';
                tile.dataset.siteImage = option.value;
                tile.title = option.label;
                tile.setAttribute('aria-label', (replacing ? 'Replace with ' : gallery ? 'Add ' : 'Use ') + option.label);
                const image = document.createElement('img');
                image.alt = '';
                image.loading = 'lazy';
                image.addEventListener('error', () => { tile.textContent = option.label; }, {once: true});
                image.src = option.value;
                tile.append(image);
                tile.addEventListener('click', () => {
                    if (tile.getAttribute('aria-disabled') === 'true') return;
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', {bubbles: true}));
                    if (used.includes(option.value) && !note.textContent) {
                        note.textContent = gallery ? 'Added to gallery.' : 'Image changed. Check its description below.';
                    }
                });
                grid.append(tile);
            }
            prev.disabled = !start;
            next.disabled = start + pageSize >= matches.length;
            turn.hidden = matches.length <= pageSize;
            if (searchable) {
                if (!matches.length) count.textContent = 'No matching images';
                else if (turn.hidden) count.textContent = matches.length === 1 ? '1 match' : matches.length + ' matches';
                else count.textContent = (start + 1) + '–' + (start + grid.childElementCount) + ' of ' + matches.length;
            }
            paintSelection();
        }

        function reset(path) {
            search.value = '';
            clear.hidden = true;
            matches = assets;
            const index = assets.findIndex(option => path ? option.value === path : used.includes(option.value));
            show(index < 0 ? 0 : index - index % pageSize);
        }

        function mark() {
            // Native select, URL field and media uploads can all change a photo.
            // Leave the search and current page alone on unrelated block edits.
            if (lastValue === input.value) return;
            lastValue = input.value;
            const current = paths();
            const added = assets.find(option => !used.includes(option.value) && current.includes(option.value));
            used = current;
            if (added && !matches.slice(start, start + pageSize).includes(added)) reset(added.value);
            else paintSelection();
        }

        function turnPage(offset) {
            show(offset);
            grid.firstElementChild.focus();
        }

        if (!searchable) tools.remove();
        const normalize = name => name.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
        search.addEventListener('input', () => {
            const terms = normalize(search.value).trim().split(/\s+/).filter(Boolean);
            if (!terms.length) return reset();
            clear.hidden = false;
            matches = assets.filter(option => {
                const name = normalize(option.label);
                return terms.every(term => name.includes(term));
            });
            show(0);
        });
        function clearSearch() {
            reset();
            search.focus();
        }
        clear.addEventListener('click', clearSearch);
        panel.addEventListener('keydown', event => {
            if (event.isComposing || event.altKey || event.ctrlKey || event.metaKey) return;
            if (event.key === 'Escape' && search.value) {
                event.preventDefault();
                clearSearch();
            } else if (event.target === search && ['ArrowDown', 'Enter'].includes(event.key)) {
                event.preventDefault();
                grid.firstElementChild?.focus();
            } else if (grid.contains(event.target) && ['PageDown', 'PageUp'].includes(event.key)) {
                const button = event.key === 'PageDown' ? next : prev;
                if (button.disabled) return;
                event.preventDefault();
                button.click();
            }
        });
        prev.addEventListener('click', () => turnPage(start - pageSize));
        next.addEventListener('click', () => turnPage(start + pageSize));
        details.querySelector('summary').after(panel);
        reset();
        rows.set(details, {panel, mark, first: select.options[1]?.value});
    }

    function sync() {
        for (const [details, row] of rows) {
            if (!details.open || !fields.contains(details) || row.first !== details.querySelector('select')?.options[1]?.value) {
                row.panel.remove();
                rows.delete(details);
            } else row.mark();
        }
        for (const details of fields.querySelectorAll('.studio-media-controls[open]')) {
            if (!rows.has(details)) choices(details);
        }
    }

    function release() {
        for (const row of rows.values()) row.panel.remove();
        rows.clear();
    }

    // Clicking a photo on the canvas focuses its summary. Bring the controls
    // below it into view too, even when that disclosure was already open.
    fields.addEventListener('focusin', event => {
        if (event.target.matches('.studio-media-controls[open] > summary')) {
            event.target.parentElement.scrollIntoView({block: 'nearest'});
        }
    }, {signal});
    fields.addEventListener('toggle', event => {
        if (!event.target.matches('.studio-media-controls')) return;
        sync();
        if (event.target.open && event.target.querySelector('summary') === document.activeElement) {
            event.target.scrollIntoView({block: 'nearest'});
        }
    }, {capture: true, signal});
    fields.addEventListener('builder:photo-mode', event => {
        const details = event.target;
        rows.get(details)?.panel.remove();
        rows.delete(details);
        sync();
    }, {signal});
    return {sync, release, drop};
}
