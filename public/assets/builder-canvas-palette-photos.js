import {photosIn, snapshot, suggestions, readPhoto} from './builder-photo-sources.js?v=1';
import {colorsFromAccent, roles} from './builder-palette.js?v=1';

// Nothing is sampled until the owner opens the chooser. Use decoded photos
// from the currently reviewed page and keep the original pixels in the tab.
export function photoPalettes({find, form, previewDocument, signal}, apply) {
    const details = find('.palette-photos');
    const summary = details.querySelector('summary');
    const samples = find('[data-palette-samples]');
    const include = find('[data-palette-include]');
    const canvas = samples.querySelector('canvas');
    const options = find('[data-palette-options]');
    const source = find('#palette-source');
    const empty = find('[data-palette-empty]');
    const refresh = find('[data-palette-refresh]');
    const device = find('[data-palette-local]');
    const input = device.querySelector('input');
    const pick = find('[data-palette-photo-file]');
    const status = find('[data-palette-file-status]');
    const photos = () => photosIn(previewDocument(), form.dataset.serviceId);
    let local;
    let ticket = 0;
    let choices = [], active, selected, draft;
    let visible = false;
    let restore;

    function clear(message = '') {
        active = null;
        choices = [];
        samples.hidden = true;
        source.replaceChildren();
        options.replaceChildren();
        canvas.width = 1;
        empty.textContent = message;
        refresh.hidden = !visible;
    }

    function sync() {
        const palette = draft.palette;
        for (const button of options.children) {
            const choice = colorsFromAccent(button.dataset.swatch);
            const matches = roles.every(role => palette[role] === choice[role]);
            const accent = draft.source === 'site' && draft.color === button.dataset.swatch;
            button.setAttribute('aria-pressed', String(matches && (!include.checked || accent)));
        }
    }

    function use(button) {
        const photo = local && active === local ? local : photos().find(item => item.image === active?.image);
        if (!visible || !photo || photo.url !== active.url) {
            clear('The photo changed. Refresh the list to choose another.');
            summary.focus();
            return;
        }
        const color = button.dataset.swatch;
        restore = color;
        apply(colorsFromAccent(color), include.checked ? color : null);
    }

    function draw() {
        active = choices[source.selectedIndex];
        if (!active) return;
        selected = active.url;
        try {
            const photo = active === local ? local.image : snapshot(active.image);
            const colors = suggestions(photo);
            const scale = Math.min(1, 600 / Math.max(photo.width, photo.height));
            canvas.width = Math.max(1, Math.round(photo.width * scale));
            canvas.height = Math.max(1, Math.round(photo.height * scale));
            canvas.getContext('2d').drawImage(photo, 0, 0, canvas.width, canvas.height);
            empty.textContent = colors.length ? '' : 'No solid colors found. Try another photo.';
            for (const [index, color] of colors.entries()) {
                let button = options.children[index];
                if (!button) {
                    button = document.createElement('button');
                    button.type = 'button';
                    button.append(document.createElement('span'));
                    roles.forEach(() => button.append(document.createElement('i')));
                    button.addEventListener('click', () => use(button));
                    options.append(button);
                }
                button.dataset.swatch = color;
                button.setAttribute('aria-label', 'Use palette from ' + color.toUpperCase());
                button.style.setProperty('--swatch', color);
                button.firstChild.textContent = color.toUpperCase();
                const palette = colorsFromAccent(color);
                roles.forEach((role, i) => { button.children[i + 1].style.backgroundColor = palette[role]; });
            }
            while (options.children.length > colors.length) options.lastChild.remove();
            sync();
            if (restore && summary.matches(':focus')) {
                const choice = [...options.children].find(item => item.dataset.swatch === restore);
                // Opening the site accent controls and reloading suggestions
                // can change the length of a phone's scrolling settings pane.
                choice?.focus();
                choice?.scrollIntoView({block: 'nearest'});
            }
        } catch {
            options.replaceChildren();
            canvas.width = 1;
            empty.textContent = 'This photo could not be sampled. Choose another photo or use your accent.';
        }
    }

    function populate() {
        choices = photos();
        if (local) choices.unshift(local);
        if (!choices.length) return clear('No loaded photos here. Choose another page or use your accent.');
        const index = choices.findIndex(photo => photo.url === selected);
        source.replaceChildren(...choices.map(({name}, i) => new Option((i + 1) + '. ' + name, String(i))));
        source.selectedIndex = Math.max(index, 0);
        samples.hidden = false;
        refresh.hidden = false;
        draw();
    }

    function cancel() {
        ticket++;
        pick.removeAttribute('aria-busy');
        status.textContent = '';
    }

    function discard() {
        cancel();
        local = selected = restore = null;
        include.checked = false;
        clear();
    }

    function update() {
        if (!details.open) return discard();
        device.hidden = !visible || !window.createImageBitmap;
        if (visible) populate();
        else clear('Return to the current preview to sample a photo.');
    }

    pick.addEventListener('click', () => input.click());
    input.addEventListener('change', async () => {
        const file = input.files[0];
        input.value = '';
        if (!file || !details.open || !visible) return;
        const request = ++ticket;
        const current = () => request === ticket && details.open && visible && !signal.aborted;
        pick.setAttribute('aria-busy', 'true');
        status.textContent = 'Reading photo…';
        try {
            const image = await readPhoto(file);
            if (!current()) return;
            local = {url: 'device', name: 'On this device', image};
            selected = local.url;
            status.textContent = 'Close Palettes from photos to remove this image.';
            populate();
        } catch {
            if (current()) status.textContent = 'Choose a readable JPG, PNG or WebP up to 2 MB.';
        } finally {
            if (current()) pick.removeAttribute('aria-busy');
        }
    });
    details.addEventListener('toggle', update);
    source.addEventListener('change', () => {
        cancel();
        draw();
    });
    include.addEventListener('change', sync);
    refresh.addEventListener('click', update);
    signal.addEventListener('abort', discard, {once: true});
    return (available, value) => {
        draft = value;
        visible = available;
        if (!visible) cancel();
        // Never let a previous page's image stand under a new page title.
        const focused = details.contains(document.activeElement) && document.activeElement !== summary;
        if (focused && !visible) summary.focus();
        update();
        if (visible) restore = null;
    };
}
