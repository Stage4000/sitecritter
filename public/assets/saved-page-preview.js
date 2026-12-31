// Keep the frame invisible and inert until both the destination and saved-page
// markup have been verified. Call the returned function when changing selections.
export function loadFrame(parent, url, complete, title = 'Saved homepage') {
    const frame = document.createElement('iframe');
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.setAttribute('aria-hidden', 'true');
    frame.setAttribute('inert', '');
    frame.referrerPolicy = 'no-referrer';
    frame.tabIndex = -1;
    frame.title = title;
    frame.width = 1200;
    frame.height = 760;
    frame.style.visibility = 'hidden';
    let stopped = false;
    const timer = setTimeout(() => finish(false), 15000);

    function stop() {
        stopped = true;
        clearTimeout(timer);
        frame.onload = frame.onerror = null;
        frame.remove();
    }

    function finish(ok) {
        if (stopped) return;
        clearTimeout(timer);
        frame.onload = frame.onerror = null;
        if (!ok) stop();
        complete(ok ? frame : null);
    }

    frame.onerror = () => finish(false);
    frame.onload = () => {
        // A sign-in redirect, stale revision, hold or HTML error is never a cover.
        let banner;
        try {
            const doc = frame.contentDocument;
            if (doc?.URL === url && doc.querySelector('body > main')) {
                banner = doc.querySelector('body > .preview-banner');
            }
        } catch {
            // A different origin cannot be inspected or shown here.
        }
        if (banner) banner.remove();
        finish(Boolean(banner));
    };
    frame.src = url;
    parent.replaceChildren(frame);
    return stop;
}

export function fit(frame, width, space) {
    const scale = Math.min(space / width, 1);
    frame.style.transform = 'scale(' + scale + ')';
    frame.style.visibility = 'visible';
    return scale;
}

export function createInspector(dialog, label, failure) {
    const stage = dialog.querySelector('.directory-stage');
    const paper = stage.firstElementChild;
    const message = dialog.querySelector('[role="status"]');
    const devices = dialog.querySelectorAll('[data-width]');
    const desktop = 1200;
    let opener;
    let cancel;

    let review;
    function dispose() {
        review?.dispose();
        review = null;
        cancel?.();
    }

    for (const device of devices) {
        device.addEventListener('click', () => {
            for (const other of devices) other.setAttribute('aria-pressed', String(device === other));
            review?.resize();
        });
    }
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        dispose();
        // Native dialogs restore focus before dispatching the asynchronous close event.
        // Only recover a lost trigger. A keyboard user may already be on another control.
        if (document.activeElement === document.body || dialog.contains(document.activeElement)) {
            opener?.focus({preventScroll: true});
        }
    });

    return function inspect(button, url, editor, title, unavailable) {
        dispose();
        opener = button;
        dialog.querySelector('h2').textContent = title;
        dialog.querySelector('footer [target]').href = url;
        dialog.querySelector('footer .btn').href = editor + '#design';
        dialog.querySelector('footer').hidden = true;
        message.textContent = 'Loading ' + label.toLowerCase() + '…';
        paper.removeAttribute('style');
        stage.hidden = false;
        dialog.showModal();
        stage.scrollTop = stage.scrollLeft = 0;
        const initial = stage.clientWidth < 600 ? 390 : desktop;
        for (const option of devices) option.setAttribute('aria-pressed', String(Number(option.dataset.width) === initial));
        cancel = loadFrame(paper, url, frame => {
            if (!frame) {
                message.textContent = failure;
                stage.hidden = true;
                opener = unavailable(button);
                return;
            }
            message.textContent = '';
            dialog.querySelector('footer').hidden = false;
            review = reviewPage(dialog, stage, paper, frame, editor);
        }, label);
    };
}

// Only index the rendered sections of this verified frame, on demand.
// Never include private draft copy, send a query or persist it across pages.
function connectSectionSearch(lens, blocks, signal, choose) {
    const toggle = lens.querySelector('.section-find-toggle');
    const panel = lens.parentElement.querySelector('#section-find');
    const input = panel.querySelector('input');
    const result = panel.querySelector('span');
    const buttons = panel.querySelectorAll('[data-step]');
    const normalize = text => text.normalize('NFC').toLowerCase().replace(/\s+/g, ' ').trim();
    let index;
    let matches = [];
    let current = -1;

    function announce() {
        const message = !input.value.trim() ? '' : !matches.length ? 'No sections found'
            : current < 0 ? matches.length + ' matching' : (current + 1) + ' of ' + matches.length;
        if (result.textContent !== message) result.textContent = message;
        for (const button of buttons) button.disabled = !matches.length;
    }

    function step(direction) {
        if (!matches.length) return;
        const start = current < 0 && direction < 0 ? 0 : current;
        current = (start + direction + matches.length) % matches.length;
        const block = matches[current];
        const query = normalize(input.value);
        // A section title or body hit stays a section. Only jump to a photo
        // when a description or caption singles out one rendered placement.
        const inCopy = [...block.querySelectorAll('h1,h2,h3,p:not(.gallery-caption),li,figcaption,a')]
            .some(el => !el.closest('[data-gallery-view]') && normalize(el.textContent).includes(query));
        const hits = inCopy ? [] : reviewImages(block).filter(image => {
            const caption = image.parentElement.querySelector('.gallery-caption')?.textContent || '';
            return normalize(image.alt).includes(query) || normalize(caption).includes(query);
        });
        choose(block, hits.length === 1 ? hits[0] : null);
        announce();
    }

    function dismiss() {
        input.value = '';
        matches = [];
        current = -1;
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        announce();
    }

    toggle.hidden = !blocks.length;
    dismiss();
    toggle.addEventListener('click', () => {
        if (!panel.hidden) return dismiss();
        panel.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        input.focus();
    }, {signal});
    input.addEventListener('input', () => {
        const query = normalize(input.value);
        index ??= blocks.map(block => normalize(block.innerText + ' ' +
            [...block.querySelectorAll('img[alt]')].map(image => image.alt).join(' ')));
        matches = query ? blocks.filter((_, i) => index[i].includes(query)) : [];
        current = -1;
        if (matches.length) step(1);
        else {
            choose(null);
            announce();
        }
    }, {signal});
    panel.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            dismiss();
            toggle.focus();
        } else if (event.target === input && event.key === 'Enter') {
            event.preventDefault();
            step(event.shiftKey ? -1 : 1);
        }
    }, {signal});
    for (const button of buttons) {
        button.addEventListener('click', () => step(Number(button.dataset.step)), {signal});
    }
    signal.addEventListener('abort', dismiss, {once: true});
    return block => {
        if (panel.hidden) return;
        const next = matches.indexOf(block);
        if (next === current) return;
        current = next;
        announce();
    };
}

// Match the order of imagePlacements in Page images. A reused file can
// have different captions and crops. Never count viewer clones or use a
// URL to identify a placement.
function reviewImages(block) {
    return [...block.querySelectorAll('.hero-image > img, .gallery-grid > .gallery-card > img, .builder-entry > img.builder-entry-image')];
}

function photoLabel(image, index) {
    const title = image.parentElement.querySelector('.gallery-caption, h3, figcaption strong');
    const name = (title?.textContent || image.alt || '').trim().replace(/\s+/g, ' ');
    return (index + 1) + ' · ' + (name || 'Photo');
}

function photoAt(images, {x, y}) {
    // A headline or call to action can be painted over a hero image. Respect
    // stacking and clipping without ever forwarding a click into the frame.
    const hit = images[0]?.ownerDocument.elementFromPoint(x, y);
    const tile = hit?.closest('.gallery-card, .hero-image');
    return images.indexOf(tile?.querySelector(':scope > img') ?? hit);
}

// A horizontal gallery can have its own scroll position inside the inert
// frame. Move only that strip, never the dashboard behind the dialog.
function revealPhoto(image) {
    const strip = image.closest('.gallery-grid');
    if (!strip || strip.scrollWidth <= strip.clientWidth) return;
    const imageRect = image.getBoundingClientRect();
    const bounds = strip.getBoundingClientRect();
    if (imageRect.left < bounds.left || imageRect.right > bounds.right) {
        strip.scrollTo({left: strip.scrollLeft + imageRect.left - bounds.left
            + (imageRect.width - strip.clientWidth) / 2, behavior: 'instant'});
    }
}

// Use one verified, inert document for every size. Scale the paper, leaving
// the viewport width (and therefore the page's breakpoints) unchanged.
function reviewPage(dialog, stage, paper, frame, editor) {
    const lifetime = new AbortController();
    const {signal} = lifetime;
    const lens = dialog.querySelector('.directory-lens');
    const picker = lens.querySelector('select');
    const photoField = lens.querySelector('[data-review-photos]');
    const photoPicker = photoField.querySelector('select');
    const zoom = key => lens.querySelector('[data-zoom="' + key + '"]');
    const doc = frame.contentDocument;
    const blocks = [...doc.querySelectorAll('main > section[data-builder-block]')];
    // loadFrame verified the exact destination. Use only the revision from
    // that URL and a server-supplied position, never a visible list index.
    const revision = new URL(doc.URL).searchParams.get('reviewed_revision');
    const edit = lens.querySelector('[data-section-edit]');
    const hint = dialog.querySelector('[data-section-hint]');
    function position(block) {
        const value = block?.dataset.editPosition;
        return /^[1-9]\d{0,18}$/.test(revision) && /^(?:[1-9]|[12]\d|30)$/.test(value) ? value : null;
    }
    const canSelect = blocks.some(position);
    hint.hidden = !canSelect;
    hint.textContent = blocks.some(block => position(block) && reviewImages(block).length)
        ? ' · Choose a section or photo to edit' : ' · Choose a section to edit';
    stage.toggleAttribute('data-pick', canSelect);
    const guide = document.createElement('div');
    guide.className = 'directory-highlight';
    guide.hidden = true;
    paper.append(guide);

    picker.add(new Option('Top of page', ''));
    blocks.forEach((block, index) => {
        const name = block.querySelector('h1, h2, h3')?.textContent.trim().replace(/\s+/g, ' ');
        picker.add(new Option((index + 1) + '. ' + (name || 'Section'), String(index)));
    });
    picker.parentElement.hidden = !blocks.length;
    lens.hidden = false;

    let scale = 1;
    let fitScale = 1;
    let requested = null;
    let pinned;
    let images = [];
    let photo;
    const editLabel = edit.querySelector('span');
    let snapped = false;
    let top = 0;
    let drag;

    const syncSearch = connectSectionSearch(lens, blocks, signal, (block, match) => {
        if (block) selectSection(block, true, {match});
        else {
            pinned = undefined;
            track();
        }
    });

    function setPhotos(block, {point, match} = {}) {
        images = position(block) ? reviewImages(block) : [];
        if (!images.length && document.activeElement === photoPicker) picker.focus({preventScroll: true});
        photoField.hidden = !images.length;
        photoPicker.replaceChildren();
        if (images.length) {
            photoPicker.add(new Option('Choose a photo', ''));
            images.forEach((image, i) => photoPicker.add(new Option(photoLabel(image, i), String(i + 1))));
            if (point) photoPicker.selectedIndex = photoAt(images, point) + 1;
            else if (match) photoPicker.selectedIndex = images.indexOf(match) + 1;
        }
        photo = images[photoPicker.selectedIndex - 1];
    }

    function highlight() {
        syncSearch(pinned);
        const number = position(pinned);
        if (number) {
            const target = editor + '#design-' + number + '-review-' + revision;
            edit.href = photo ? target + '-photo-' + photoPicker.selectedIndex : target;
            editLabel.textContent = photo ? 'Edit photo ' + photoPicker.selectedIndex : 'Edit section';
            edit.setAttribute('aria-label', editLabel.textContent + (photo ? ' in ' : ' ') + picker.selectedOptions[0].text);
        } else {
            if (edit.hidden && guide.hidden && !pinned) return;
            if (document.activeElement === edit) picker.focus({preventScroll: true});
            edit.removeAttribute('href');
            edit.removeAttribute('aria-label');
        }
        edit.hidden = !number;
        guide.hidden = !pinned;
        if (!pinned) return;
        const rect = (photo || pinned).getBoundingClientRect();
        guide.style.left = photo ? Math.round(rect.left * scale) + 'px' : '';
        guide.style.width = photo ? Math.round(rect.width * scale) + 'px' : '';
        guide.style.top = Math.round(rect.top * scale) + 'px';
        guide.style.height = Math.round(rect.height * scale) + 'px';
    }

    function track() {
        if (pinned && Math.abs(stage.scrollTop - top) < 2) return;
        pinned = undefined;
        if (images.length) setPhotos();
        highlight();
        const y = stage.scrollTop / scale;
        const index = blocks.findLastIndex(block => block.getBoundingClientRect().top <= y + 1);
        picker.selectedIndex = index + 1;
    }

    // Save the reading position inside the actual section. A stack of cards
    // can get much taller on a phone, so a percentage of the page would drift.
    function remember() {
        track();
        if (pinned && (snapped || photo)) return () => (photo || pinned).getBoundingClientRect().top;
        if (!stage.scrollTop) return () => 0;
        if (stage.scrollTop + stage.clientHeight >= stage.scrollHeight - 1) return () => doc.documentElement.scrollHeight;
        const y = stage.scrollTop / scale;
        const block = (pinned && !snapped ? blocks.findLast(node => node.getBoundingClientRect().top <= y + 1)
            : blocks[picker.selectedIndex - 1]) || doc.body;
        const rect = block.getBoundingClientRect();
        const fraction = (y - rect.top) / Math.max(1, rect.height);
        return () => {
            const next = block.getBoundingClientRect();
            return next.top + fraction * next.height;
        };
    }

    let pendingResize;
    let restore;
    function resizePreview() {
        if (!stage.clientWidth) return;
        const y = restore && Math.abs(stage.scrollTop - top) < 2 ? restore : remember();
        const center = (stage.scrollLeft + stage.clientWidth / 2) / Math.max(1, paper.offsetWidth);
        const pan = paper.offsetWidth > stage.clientWidth;
        const width = Number(dialog.querySelector('[data-width][aria-pressed=true]').dataset.width);
        const changed = Number(frame.width) !== width;
        frame.width = width;
        // WebKit can retain the previous viewport until paint. Carry the
        // original reading anchor through this pass instead of calculating
        // a new fraction in a section that has already moved.
        if (changed && doc.documentElement.clientWidth !== width) {
            restore = y;
            top = stage.scrollTop;
            stage.setAttribute('aria-busy', 'true');
            cancelAnimationFrame(pendingResize);
            pendingResize = requestAnimationFrame(() => {
                pendingResize = requestAnimationFrame(() => {
                    pendingResize = null;
                    resizePreview();
                    stage.removeAttribute('aria-busy');
                });
            });
            return;
        }
        if (pendingResize) return;
        restore = null;
        frame.height = 760;
        const height = doc.documentElement.scrollHeight;
        frame.height = height;
        fitScale = Math.min(1, stage.clientWidth / width);
        scale = Math.max(fitScale, requested ?? fitScale);
        frame.style.transform = 'scale(' + scale + ')';
        frame.style.visibility = 'visible';
        paper.style.width = Math.floor(width * scale) + 'px';
        paper.style.height = Math.ceil(height * scale) + 'px';
        stage.toggleAttribute('data-pan', paper.offsetWidth > stage.clientWidth);
        // An observer can run in the middle of native keyboard scrolling.
        // Even writing the same offset back can stop WebKit before Home lands.
        const left = pan ? center * paper.offsetWidth - stage.clientWidth / 2 : 0;
        if (photo) locatePhoto();
        else if (Math.abs(left - stage.scrollLeft) >= .5) stage.scrollLeft = left;
        const nextTop = y() * scale;
        if (Math.abs(nextTop - stage.scrollTop) >= .5) stage.scrollTop = nextTop;
        top = stage.scrollTop;
        highlight();

        lens.querySelector('[data-preview-width]').textContent = width + ' px';
        const percent = Math.round(scale * 100) + '%';
        zoom('actual').textContent = percent;
        zoom('actual').setAttribute('aria-label', 'Current zoom ' + percent + '. Show at actual size');
        zoom('fit').setAttribute('aria-pressed', String(requested === null));
        zoom('out').setAttribute('aria-disabled', String(scale <= fitScale));
        zoom('in').setAttribute('aria-disabled', String(scale >= 2));
    }

    function locatePhoto() {
        revealPhoto(photo);
        const rect = photo.getBoundingClientRect();
        stage.scrollLeft = (rect.left + rect.width / 2) * scale - stage.clientWidth / 2;
    }

    function showSelection(scroll) {
        restore = null;
        snapped = scroll;
        if (scroll) {
            if (photo) locatePhoto();
            else stage.scrollLeft = 0;
            stage.scrollTop = ((photo || pinned)?.getBoundingClientRect().top || 0) * scale;
        }
        top = stage.scrollTop;
        highlight();
    }

    function selectSection(block, scroll, target) {
        pinned = block;
        setPhotos(block, target);
        picker.selectedIndex = blocks.indexOf(block) + 1;
        showSelection(scroll);
    }
    photoPicker.addEventListener('change', () => {
        photo = images[photoPicker.selectedIndex - 1];
        showSelection(true);
    }, {signal});
    picker.addEventListener('change', () => selectSection(blocks[picker.selectedIndex - 1], true), {signal});
    stage.addEventListener('scroll', track, {signal, passive: true});
    for (const button of lens.querySelectorAll('[data-zoom]')) {
        button.addEventListener('click', () => {
            if (button.getAttribute('aria-disabled') === 'true') return;
            const value = button.dataset.zoom;
            if (value === 'fit') requested = null;
            else if (value === 'actual') requested = 1;
            else {
                const step = value === 'in' ? Math.floor(scale * 4) + 1 : Math.ceil(scale * 4) - 1;
                requested = step / 4 > fitScale ? step / 4 : null;
            }
            resizePreview();
        }, {signal});
    }

    // Keep the preview itself inert. A tap on the scaled paper selects
    // a section just like the picker, without following a visitor link.
    let tap;
    paper.addEventListener('pointerdown', event => {
        tap = canSelect && event.isPrimary && event.button === 0
            ? {id: event.pointerId, x: event.clientX, y: event.clientY} : null;
    }, {signal});
    paper.addEventListener('pointermove', event => {
        if (tap && Math.hypot(event.clientX - tap.x, event.clientY - tap.y) > 6) tap = null;
    }, {signal});
    paper.addEventListener('pointercancel', () => { tap = null; }, {signal});
    paper.addEventListener('pointerup', event => {
        if (event.pointerId !== tap?.id) return;
        const moved = Math.hypot(event.clientX - tap.x, event.clientY - tap.y) > 6;
        tap = null;
        if (moved) return;
        const bounds = paper.getBoundingClientRect();
        const x = (event.clientX - bounds.left) / scale;
        const y = (event.clientY - bounds.top) / scale;
        // A painted control may extend over an adjacent section. Prefer the
        // section that owns the real topmost hit, just as photoAt respects
        // image stacking. Keep the existing vertical fallback for blank paper.
        const hitBlock = doc.elementFromPoint(x, y)?.closest('main > section[data-builder-block]');
        const hitIndex = blocks.indexOf(hitBlock);
        const index = hitIndex >= 0 ? hitIndex : blocks.findIndex(block => {
            const rect = block.getBoundingClientRect();
            return y >= rect.top && y < rect.bottom;
        });
        if (index < 0 || !position(blocks[index])) return;
        selectSection(blocks[index], false, {point: {x, y}});
    }, {signal});

    // Touch and keyboard scrolling stay native. A mouse can also drag the
    // magnified page across the viewport without hunting for its scrollbar.
    paper.addEventListener('pointerdown', event => {
        // Firefox can report an empty type for a primary pointing device.
        // Leave identified touch and pen gestures to native scrolling.
        if ((event.pointerType && event.pointerType !== 'mouse') || !event.isPrimary
            || event.button || !stage.hasAttribute('data-pan')) return;
        drag = {x: event.clientX + stage.scrollLeft, y: event.clientY + stage.scrollTop};
        paper.setPointerCapture(event.pointerId);
        stage.focus({preventScroll: true});
    }, {signal});
    function pan(event) {
        if (!drag || !paper.hasPointerCapture(event.pointerId)) return;
        stage.scrollLeft = drag.x - event.clientX;
        stage.scrollTop = drag.y - event.clientY;
    }
    paper.addEventListener('pointermove', pan, {signal});
    // Fast drags can end between two coalesced pointer moves.
    paper.addEventListener('pointerup', pan, {signal});
    paper.addEventListener('lostpointercapture', () => { drag = undefined; }, {signal});

    // Give the existing paper more room without creating a second frame or
    // dropping the selected section when the new height clamps scrollTop.
    const room = dialog.querySelector('[data-room]');
    function setMode(show) {
        dialog.toggleAttribute('data-reading', !show);
        room.setAttribute('aria-expanded', String(show));
        room.title = show ? 'Hide preview tools' : 'Show preview tools';
        room.setAttribute('aria-label', room.title);
    }
    function showTools(show) {
        setMode(show);
        dialog.scrollTop = 0;
        // Rebuilding the section picker here would drop the chosen photo.
        if (pinned) showSelection(snapped);
    }
    room.hidden = false;
    room.addEventListener('click', () => showTools(dialog.hasAttribute('data-reading')), {signal});
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.isComposing || !dialog.hasAttribute('data-reading')) return;
        event.preventDefault();
        showTools(true);
        room.focus();
    }, {signal});
    signal.addEventListener('abort', () => {
        setMode(true);
        room.hidden = true;
    }, {once: true});

    const resizer = new ResizeObserver(resizePreview);
    resizePreview();
    resizer.observe(stage);
    resizer.observe(doc.querySelector('body > main'));
    return {
        resize: resizePreview,
        dispose() {
            lifetime.abort();
            resizer.disconnect();
            cancelAnimationFrame(pendingResize);
            stage.removeAttribute('aria-busy');
            guide.remove();
            hint.hidden = edit.hidden = true;
            edit.removeAttribute('href');
            edit.removeAttribute('aria-label');
            stage.removeAttribute('data-pick');
            setPhotos();
            editLabel.textContent = 'Edit section';
            picker.replaceChildren();
            stage.removeAttribute('data-pan');
            lens.hidden = true;
        },
    };
}
