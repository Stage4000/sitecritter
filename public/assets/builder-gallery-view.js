// Shared by the checked visitor document and the parent of its scriptless
// preview. The latter supplies a sanitized document and only local blobs.
// No fetches, HTML interpolation or cross-page state.
export function connectGalleryViews(doc) {
    if (typeof doc.createElement('dialog').showModal !== 'function') return;

    function element(tag, text = '') {
        const node = doc.createElement(tag);
        if (text) node.textContent = text;
        return node;
    }

    function control(name, symbol, action) {
        const button = element('button');
        button.type = 'button';
        button.setAttribute('aria-label', name);
        button.title = name;
        button.append(element('span', symbol));
        button.addEventListener('click', action);
        return button;
    }

    function view(photos, index) {
        const dialog = element('dialog');
        dialog.className = 'gallery-reader';
        dialog.setAttribute('aria-label', 'Full photos');
        const bar = element('div');
        bar.className = 'gallery-bar';
        const count = element('span');
        count.setAttribute('role', 'status');
        const feedback = element('div');
        feedback.className = 'gallery-feedback';
        const message = element('span');
        message.setAttribute('aria-live', 'polite');
        const retry = element('button', 'Try again');
        retry.type = 'button';
        retry.addEventListener('click', () => {
            close.focus();
            show(0);
        });
        feedback.append(message, retry);
        let image;
        let start;
        const caption = element('p');
        const close = control('Close photo', '×', () => dialog.close());
        close.autofocus = true;
        bar.append(count);
        dialog.append(bar, feedback, caption);

        function show(change) {
            index = (index + change + photos.length) % photos.length;
            const photo = photos[index];
            // Updating src in place can leave the previous bitmap under
            // the next caption. Only the current request may expose a photo.
            start = null;
            image?.remove();
            const incoming = element('img');
            image = incoming;
            incoming.hidden = true;
            incoming.alt = photo.alt;
            message.textContent = 'Loading photo…';
            retry.hidden = true;
            feedback.hidden = false;
            incoming.addEventListener('load', () => {
                if (image !== incoming) return;
                incoming.hidden = false;
                feedback.hidden = true;
            }, {once: true});
            incoming.addEventListener('error', () => {
                if (image !== incoming) return;
                message.textContent = 'Photo unavailable.' + (photo.alt ? ' ' + photo.alt : '');
                retry.hidden = false;
            }, {once: true});
            caption.before(incoming);
            incoming.src = photo.src;
            caption.textContent = photo.caption;
            caption.hidden = !photo.caption;
            count.textContent = 'Photo ' + (index + 1) + ' of ' + photos.length;
            dialog.scrollTop = 0;
        }

        if (photos.length > 1) {
            bar.append(control('Previous photo', '←', () => show(-1)), control('Next photo', '→', () => show(1)));
            dialog.addEventListener('keydown', event => {
                if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
                if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
                event.preventDefault();
                show(event.key === 'ArrowRight' ? 1 : -1);
            });

            // Keep vertical scrolling and pinch zoom native. A second finger
            // or a browser-cancelled gesture must never advance the photo.
            dialog.addEventListener('pointerdown', event => {
                start = event.target === image && event.pointerType === 'touch' && event.isPrimary ? event : null;
            });
            dialog.addEventListener('pointercancel', () => { start = null; });
            dialog.addEventListener('pointerup', event => {
                const first = start;
                start = null;
                if (!first || event.pointerId !== first.pointerId) return;
                const distance = first.clientX - event.clientX;
                if (Math.abs(distance) >= 48 && Math.abs(distance) > 2 * Math.abs(first.clientY - event.clientY)) {
                    show(distance > 0 ? 1 : -1);
                }
            });
        }
        bar.append(close);
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const box = dialog.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right
                || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
        });
        dialog.addEventListener('close', () => dialog.remove(), {once: true});
        show(0);
        doc.body.append(dialog);
        dialog.showModal();
    }

    const actions = new Map();
    for (const grid of doc.querySelectorAll('main [data-builder-block] .gallery-grid')) {
        const photos = [];
        for (const tile of grid.querySelectorAll(':scope > .gallery-card')) {
            const image = tile.querySelector(':scope > img');
            const button = tile.querySelector(':scope > button.gallery-zoom:not([inert])');
            if (!button || !image || !image.src) continue;
            const index = photos.length;
            photos.push({src: image.src, alt: image.alt, caption: tile.querySelector('.gallery-caption')?.textContent || ''});
            actions.set(button, () => view(photos, index));
        }
    }
    // In block selection mode the review has first refusal on clicks.
    doc.addEventListener('click', event => {
        const action = actions.get(event.target.closest?.('button.gallery-zoom'));
        if (!action || event.defaultPrevented) return;
        event.preventDefault();
        action();
    });
}
