// Reuse only pictures already rendered in this site's active canvas. Do not
// turn an address from the draft, an alt text or private media into a request.
function pictures(doc, service) {
    const paths = new Map();
    if (!/^[1-9]\d*$/.test(service)) return paths;
    const local = new RegExp('^/(?:assets/builder-demos|uploads/service-' + service + ')/[a-zA-Z0-9_-]+\\.(?:png|jpe?g|gif|webp)$');
    for (const image of doc?.querySelectorAll('main [data-canvas-block] img') || []) {
        if (!image.complete || !image.naturalWidth || !image.currentSrc || !image.getClientRects().length) continue;
        const url = new URL(image.currentSrc);
        const src = image.getAttribute('src');
        if (url.origin !== location.origin || !local.test(url.pathname) || url.search || url.hash
            || (src !== url.pathname && src !== url.href) || paths.has(url.pathname)) continue;
        const label = image.alt.trim() || 'Photo ' + (paths.size + 1);
        paths.set(url.pathname, {image, label});
    }
    return paths;
}

function paint(canvas, image) {
    const scale = Math.max(canvas.width / image.naturalWidth, canvas.height / image.naturalHeight);
    const w = image.naturalWidth * scale;
    const h = image.naturalHeight * scale;
    const context = canvas.getContext('2d');
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
}

export function openShareCard({form, dialog, signal, opener, template, previewDocument, fallback, fallbackTitle, commit}) {
    const doc = previewDocument();
    const photos = pictures(doc, form.dataset.serviceId);
    const modal = template.content.firstElementChild.cloneNode(true);
    dialog.append(modal);
    const find = key => modal.querySelector('[data-share-' + key + ']');
    const field = key => form.elements.namedItem(key)?.value || '';
    const selection = () => [field('seo_title'), field('seo_description'), field('share_card')];
    const identity = () => JSON.stringify([form.dataset.serviceId, form.dataset.pageId, field('access_revision'),
        field('access_visibility'), field('title'), field('slug'), form.querySelector('#builder-page-exclude-search')?.checked,
        form.querySelector('[data-stack-input]')?.value, ...selection()]);
    const initial = identity();
    const [originalTitle, originalDescription, originalChoice] = selection();
    const intro = doc?.querySelector('main [data-canvas-block] .content-copy')?.innerText.trim().replace(/\s+/g, ' ') || '';
    const title = find('title');
    const description = find('description');
    const list = find('list');
    const sample = list.firstElementChild;
    const choices = find('choices');
    const modes = modal.querySelectorAll('[data-share-mode]');
    const layouts = modal.querySelectorAll('[data-share-layout]');
    const apply = find('apply');
    const reset = find('reset');
    const fields = modal.querySelector('.share-fields');
    const body = modal.querySelector('.share-body');
    const jump = find('jump');
    let mode, photo, layout = 'wide';

    function issue() {
        if (form.getAttribute('aria-busy') === 'true') return 'Wait for the page to finish saving.';
        if (form.dataset.draftPaused === 'true' || initial !== identity()) {
            return 'The page changed. Close and reopen Link preview.';
        }
        if (mode === 'photo' && (!photos.has(photo) || doc !== previewDocument() || !doc?.contains(photos.get(photo).image))) {
            return 'The photo is unavailable. Reopen Link preview or choose Text only.';
        }
        return '';
    }

    function choice() {
        return mode === 'off' ? '' : mode === 'text' ? 'text' : photo;
    }

    function state() {
        const problem = issue();
        const changed = choice() !== originalChoice || originalTitle !== title.value || originalDescription !== description.value;
        apply.disabled = !changed || Boolean(problem);
        reset.disabled = !changed;
        const status = find('status');
        status.toggleAttribute('data-problem', Boolean(problem));
        const message = problem || 'Apply updates this draft. Save and publish separately.';
        if (status.textContent !== message) status.textContent = message;
    }

    // Measure the actual line clamps after layout. Even with the same copy,
    // a square photo or larger type can leave a different amount of room.
    const clipped = node => node.scrollHeight > node.clientHeight + 1;
    function measure() {
        for (const item of list.children) {
            const heading = clipped(item.querySelector('[data-share-heading]'));
            const excerpt = clipped(item.querySelector('[data-share-excerpt]'));
            const button = item.querySelector('[data-share-shortened]');
            button.hidden = !heading && !excerpt;
            if (button.hidden) continue;
            const warning = heading && excerpt ? 'Title and description shortened' :
                heading ? 'Title shortened' : 'Description shortened';
            if (button.textContent !== warning) button.textContent = warning;
            button.title = heading ? 'Edit search title' : 'Edit description';
            button.setAttribute('aria-label', warning + '. ' + button.title);
            button.onclick = () => {
                const input = heading ? title : description;
                input.focus();
                input.scrollIntoView({block: 'nearest'});
            };
        }
    }
    const resize = new ResizeObserver(measure);
    resize.observe(list);

    function copy() {
        const titleText = title.value.trim() || title.placeholder;
        const descriptionText = description.value.trim() || fallback;
        for (const item of list.children) {
            item.querySelector('[data-share-heading]').textContent = titleText;
            const excerpt = item.querySelector('[data-share-excerpt]');
            excerpt.textContent = descriptionText;
            excerpt.hidden = !descriptionText;
        }
        measure();
        find('title-count').textContent = [...title.value].length + ' / 255';
        const length = [...description.value].length;
        find('description-count').textContent = length + (length === 1 ? ' character' : ' characters');
        find('intro').disabled = intro === description.value;
        state();
    }

    function preview() {
        const image = photos.get(photo);
        const compare = layout === 'compare';
        const views = compare ? ['wide', 'compact', 'search'] : [layout];
        list.parentElement.toggleAttribute('data-comparing', compare);
        list.replaceChildren(...views.map((view, index) => {
            const example = index ? sample.cloneNode(true) : sample;
            const heading = example.querySelector('h3');
            heading.hidden = !compare;
            heading.textContent = {wide: 'Large card', compact: 'Compact card', search: 'Search result'}[view];
            example.querySelector('[data-share-card]').dataset.shareCard = view;
            const cover = example.querySelector('[data-share-cover]');
            cover.hidden = view === 'search' || mode !== 'photo' || !image;
            if (!cover.hidden) {
                cover.width = view === 'wide' ? 1200 : 400;
                cover.height = view === 'wide' ? 630 : 400;
                paint(cover, image.image);
            }
            return example;
        }));
        for (const control of layouts) {
            control.setAttribute('aria-pressed', String(control.dataset.shareLayout === layout));
        }
        for (const control of modes) {
            control.setAttribute('aria-pressed', String(control.dataset.shareMode === mode));
            if (control.dataset.shareMode === 'photo') control.disabled = !photos.size;
        }
        find('images').hidden = mode !== 'photo' || !photos.size;
        find('photo-label').textContent = image?.label || '';
        for (const [path, item] of photos) {
            item.button.setAttribute('aria-pressed', String(path === photo));
            item.button.tabIndex = path === photo ? 0 : -1;
        }
        const unavailable = !photos.size ? ' Only loaded site photos on this page are available.' : '';
        const help = {
            off: 'No link card will be added. Apps may still create a preview.' + unavailable,
            text: 'Share the title and description without specifying a picture.' + unavailable,
            photo: 'Use a photo already shown on this page. Removing it leaves a text card.',
        };
        find('help').textContent = help[mode];
        const searchHidden = form.querySelector('#builder-page-exclude-search')?.checked;
        find('hint').textContent = compare
            ? (mode === 'off' ? 'Link cards are off. ' : '') + (searchHidden ? 'Search engines have been asked to skip this page. ' : '')
                + 'Examples only. Apps can crop photos and shorten text. Your edits keep the full wording.'
            : layout === 'search'
            ? searchHidden ? 'You’ve asked search engines to skip this page.' : 'Example search result. Search engines choose what to show.'
            : mode === 'off' ? 'Example only. Turn on a link card to include it in the release.'
            : 'Example preview. Apps can change the crop, shorten text or keep an older preview.';
        copy();
    }

    function restore() {
        title.value = originalTitle;
        description.value = originalDescription;
        mode = !originalChoice ? 'off' : originalChoice === 'text' ? 'text' : 'photo';
        photo = mode === 'photo' ? originalChoice : photos.keys().next().value;
        preview();
    }

    function close() {
        signal.removeEventListener('abort', close);
        watch.disconnect();
        resize.disconnect();
        modal.close();
        modal.remove();
        if (!signal.aborted && opener.isConnected) opener.focus({preventScroll: true});
    }

    function showPhoto(path) {
        photo = path;
        preview();
        photos.get(path).button.scrollIntoView({block: 'nearest'});
    }

    const paths = Array.from(photos.keys());
    for (const [path, item] of photos) {
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('aria-label', item.label);
        const tile = document.createElement('canvas');
        tile.width = 210;
        tile.height = 140;
        tile.setAttribute('aria-hidden', 'true');
        paint(tile, item.image);
        button.append(tile);
        button.addEventListener('click', () => showPhoto(path));
        item.button = button;
        choices.append(button);
    }
    choices.addEventListener('keydown', event => {
        const index = paths.indexOf(photo);
        const columns = getComputedStyle(choices).gridTemplateColumns.split(' ').length;
        const next = {ArrowRight: index + 1, ArrowLeft: index - 1, ArrowDown: index + columns, ArrowUp: index - columns,
            Home: 0, End: paths.length - 1}[event.key];
        if (typeof next !== 'number') return;
        event.preventDefault();
        if (paths[next]) {
            showPhoto(paths[next]);
            photos.get(photo).button.focus({preventScroll: true});
        }
    });
    for (const button of modes) button.addEventListener('click', () => {
        mode = button.dataset.shareMode;
        if (mode === 'photo' && !photos.has(photo)) photo = paths[0];
        if (layout === 'search') layout = 'wide';
        preview();
        if (mode === 'photo') photos.get(photo).button.scrollIntoView({block: 'nearest'});
    });
    for (const button of layouts) button.addEventListener('click', () => {
        layout = button.dataset.shareLayout;
        preview();
    });
    const pageTitle = field('title').trim() || 'Untitled page';
    title.placeholder = fallbackTitle || pageTitle;
    description.placeholder = fallback || 'What can a visitor do on this page?';
    find('page').textContent = pageTitle;
    find('path').textContent = field('slug').trim();
    find('intro').hidden = !intro || [...intro].length > 500;
    find('intro').addEventListener('click', () => {
        description.value = intro;
        description.focus();
        copy();
    });
    title.addEventListener('input', copy);
    description.addEventListener('input', copy);
    find('close').addEventListener('click', close);
    // On phones both panels share a scroll area. Offer the other end of
    // the editor without hiding either one or changing the selected view.
    function updateJump() {
        const label = body.scrollTop < 32 ? 'Edit' : 'Preview';
        if (jump.textContent !== label) jump.textContent = label;
    }
    body.addEventListener('scroll', updateJump);
    jump.addEventListener('click', () => {
        const edit = body.scrollTop < 32;
        const target = edit ? fields.querySelector('[aria-pressed=true]:enabled') || fields.querySelector('button')
            : modal.querySelector('[data-share-layout][aria-pressed=true]');
        target.focus({preventScroll: true});
        if (edit) fields.scrollIntoView({block: 'start'});
        else body.scrollTop = 0;
        updateJump();
    });
    reset.addEventListener('click', () => {
        restore();
        fields.querySelector('[aria-pressed=true]:enabled')?.focus();
    });
    apply.addEventListener('click', () => {
        state();
        if (apply.disabled) return;
        close();
        commit(title.value, description.value, choice());
    });
    modal.addEventListener('cancel', event => { event.preventDefault(); close(); });
    modal.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.ctrlKey || event.metaKey) {
            const key = event.key.toLowerCase();
            if (key === 's' || (!event.target.matches('input,textarea') && ['z', 'y'].includes(key))) event.preventDefault();
        }
    });
    const watch = new MutationObserver(state);
    watch.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    signal.addEventListener('abort', close, {once: true});
    modal.showModal();
    restore();
    updateJump();
}
