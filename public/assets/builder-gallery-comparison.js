// The same reader runs in the owner's Try comparison and in checked HTML.
// Only the caller resolves images. Never use a caption as markup or a URL.
export function openPhotoComparison(trigger, photos, heading) {
    const doc = trigger.ownerDocument;
    if (photos.length < 2 || !trigger.isConnected) return;
    function node(tag, name, text = '') {
        const el = doc.createElement(tag);
        el.className = name;
        el.textContent = text;
        return el;
    }
    function button(label, action) {
        const control = node('button', '', label);
        control.type = 'button';
        control.addEventListener('click', action);
        return control;
    }
    const dialog = node('dialog', 'sc-compare');
    dialog.setAttribute('aria-label', 'Compare photos');
    const bar = node('div', 'sc-pair-bar');
    const title = node('strong', '', heading || 'Compare photos');
    title.dir = 'auto';
    const close = button('×', () => dialog.close());
    close.setAttribute('aria-label', 'Close comparison');
    close.autofocus = true;
    bar.append(title, close);

    const stage = node('div', 'sc-pair-stage');
    const divider = node('span', 'sc-pair-edge');
    divider.setAttribute('aria-hidden', 'true');
    const slider = node('input', 'sc-pair-slider');
    slider.type = 'range';
    slider.min = '0';
    slider.max = '100';
    slider.value = '50';
    slider.setAttribute('aria-label', 'Photo divider');
    function reveal() {
        stage.style.setProperty('--divider', slider.value + '%');
        slider.setAttribute('aria-valuetext', slider.value + '% left photo, ' + (100 - slider.valueAsNumber) + '% right photo');
    }
    slider.addEventListener('input', reveal);
    reveal();

    const controls = node('div', 'sc-pair-controls');
    const modes = node('div', 'sc-pair-modes');
    modes.setAttribute('role', 'group');
    modes.setAttribute('aria-label', 'Comparison view');
    let separate = false;
    const revealMode = button('Divider', () => { separate = false; display(); });
    const split = button('Side by side', () => { separate = true; display(); });
    modes.append(revealMode, split);
    const swap = button('Swap sides', () => {
        const a = left.index;
        change(left, right.index);
        change(right, a);
    });
    swap.className = 'sc-pair-swap';
    swap.setAttribute('aria-label', 'Swap sides');
    swap.title = 'Swap sides';
    swap.textContent = '⇄';
    controls.append(modes, swap);
    const details = node('div', 'sc-pair-details');
    const status = node('div', 'sc-pair-status');
    status.setAttribute('role', 'status');
    const retry = button('Retry photos', () => {
        close.focus({preventScroll: true});
        for (const side of [left, right]) {
            if (side.state === 'error') change(side, side.index);
        }
    });

    function createSide(name) {
        const pane = node('div', 'sc-pair-picture');
        const group = node('div', 'sc-pair-choice');
        const text = node('bdi', 'sc-pair-caption');
        const label = node('span', 'sc-pair-label');
        group.append(label, text);
        const select = node('select', '');
        const side = {pane, label, select, text, name, index: -1, state: 'loading'};
        if (photos.length > 2) {
            select.setAttribute('aria-label', name + ' photo');
            photos.forEach(({number, caption, alt}, i) => {
                const detail = caption || alt;
                const option = node('option', '', 'Photo ' + number + (detail ? ' · ' + detail : ''));
                option.value = String(i);
                select.append(option);
            });
            select.addEventListener('change', () => change(side, select.selectedIndex));
            group.classList.add('sc-pair-pick');
            group.append(select);
        }
        stage.append(pane);
        details.append(group);
        return side;
    }

    const left = createSide('Left');
    const right = createSide('Right');
    function display() {
        const error = [left, right].filter(side => side.state === 'error');
        const ready = left.state === 'loaded' && right.state === 'loaded';
        const paired = separate || !ready;
        stage.toggleAttribute('data-separate', paired);
        slider.hidden = divider.hidden = paired;
        split.setAttribute('aria-pressed', String(separate));
        revealMode.setAttribute('aria-pressed', String(!separate));
        revealMode.disabled = split.disabled = !ready;
        if (ready) {
            const ratio = Math.max(left.ratio, right.ratio);
            stage.style.setProperty('--ratio', Math.min(3, Math.max(.65, ratio)) * (paired ? 2 : 1));
        }
        retry.hidden = !error.length;
        status.textContent = error.length
            ? 'Couldn’t load ' + error.map(side => 'photo ' + photos[side.index].number).join(' or ') + '.'
            : ready ? 'Left photo ' + photos[left.index].number + ', right photo ' + photos[right.index].number + '.'
                : 'Loading photos…';
        status.classList.toggle('sc-pair-sr', ready);
    }

    function change(side, index) {
        const photo = photos[index];
        side.state = 'loading';
        side.index = index;
        side.label.textContent = side.name + ' · ' + String(photo.number).padStart(2, '0');
        side.text.textContent = photo.caption || (photos.length > 2 ? 'Photo ' + photo.number : '');
        side.text.hidden = !side.text.textContent;
        if (photos.length > 2) {
            side.select.selectedIndex = index;
            const other = side === left ? right : left;
            Array.from(other.select.options).forEach((option, i) => { option.disabled = i === index; });
        }
        const image = node('img', '');
        image.alt = photo.alt;
        function finish(state) {
            if (!dialog.open || image.parentElement !== side.pane) return;
            if (state === 'loaded') side.ratio = image.naturalWidth / image.naturalHeight;
            side.state = state;
            display();
        }
        image.addEventListener('error', () => finish('error'), {once: true});
        image.addEventListener('load', () => finish('loaded'), {once: true});
        side.pane.replaceChildren(image);
        display();
        image.src = photo.src;
    }

    stage.append(slider, divider);
    dialog.append(bar, stage, status, retry, controls, details);
    dialog.addEventListener('close', () => {
        dialog.remove();
        // Native close restores focus before this queued event. A visitor
        // may already have moved on to the next gallery or another control.
        if (trigger.isConnected && (!doc.activeElement || doc.activeElement === doc.body)) {
            trigger.focus({preventScroll: true});
        }
    }, {once: true});
    doc.body.append(dialog);
    dialog.showModal();
    close.focus({preventScroll: true});
    change(left, 0);
    change(right, 1);
}

export function connectPhotoComparisons(doc) {
    if (!doc.defaultView?.HTMLDialogElement?.prototype.showModal) return;
    const review = doc !== document;
    for (const grid of doc.querySelectorAll('main [data-builder-block] .gallery-grid[data-compare-photos]')) {
        const photos = [];
        grid.querySelectorAll(':scope > .gallery-card').forEach((card, index) => {
            const tile = card.querySelector(':scope > img');
            const src = tile?.getAttribute('src');
            // The protected site preview maps bundled files to object URLs.
            // Visitor pages may only reuse their own snapshot media.
            if (!src || !(review ? src.startsWith('blob:') : /^\/media\/[a-f0-9]{64}\.(webp|jpe?g|gif|png)$/.test(src))) return;
            if (photos.some(photo => photo.src === src)) return;
            photos.push({src, number: index + 1, alt: tile.alt, caption: card.querySelector('.gallery-caption')?.textContent || ''});
        });
        if (photos.length < 2) continue;
        const heading = grid.parentElement.querySelector('h2')?.textContent || '';
        const trigger = doc.createElement('button');
        trigger.type = 'button';
        trigger.className = 'sc-compare-open';
        trigger.textContent = 'Compare photos';
        trigger.setAttribute('aria-haspopup', 'dialog');
        if (heading) trigger.setAttribute('aria-description', heading);
        grid.after(trigger);
        trigger.addEventListener('click', event => {
            if (!event.defaultPrevented) openPhotoComparison(trigger, photos, heading);
        });
    }
}
