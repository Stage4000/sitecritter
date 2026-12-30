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

    // Use only available pixels from the corresponding tile or open image.
    // Keep a numbered target for an offscreen lazy tile, even if it never loads.
    function photoStrip(photos, select) {
        const strip = element('div');
        strip.className = 'gallery-strip';
        strip.setAttribute('role', 'group');
        strip.setAttribute('aria-label', 'Choose a photo');
        const cleanups = [];
        const buttons = photos.map(({tile, caption, alt}, i) => {
            const label = 'Show photo ' + (i + 1) + ' of ' + photos.length;
            const detail = caption || alt;
            const button = control(label + (detail ? ' — ' + detail : ''), String(i + 1), () => select(i));
            button.tabIndex = -1;
            const draw = () => paint(button, tile);
            if (tile.complete) draw();
            else {
                tile.addEventListener('load', draw, {once: true});
                cleanups.push(() => tile.removeEventListener('load', draw));
            }
            strip.append(button);
            return button;
        });

        function paint(button, source) {
            if (!source.naturalWidth || button.querySelector('canvas')) return;
            const canvas = element('canvas');
            canvas.width = 144;
            canvas.height = 108;
            canvas.setAttribute('aria-hidden', 'true');
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            const scale = Math.max(canvas.width / source.naturalWidth, canvas.height / source.naturalHeight);
            const w = source.naturalWidth * scale;
            const h = source.naturalHeight * scale;
            ctx.drawImage(source, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
            button.replaceChildren(canvas);
        }

        const reveal = () => {
            const current = strip.querySelector('[aria-current]');
            if (!current) return;
            strip.scrollLeft = current.offsetLeft - (strip.clientWidth - current.offsetWidth) / 2;
            strip.scrollTop = current.offsetTop - (strip.clientHeight - current.offsetHeight) / 2;
        };
        const watcher = typeof ResizeObserver === 'function' ? new ResizeObserver(reveal) : null;
        watcher?.observe(strip);
        return {
            node: strip, reveal,
            loaded: (i, source) => paint(buttons[i], source),
            select(i) {
                const follow = strip.contains(doc.activeElement);
                for (const button of buttons) {
                    button.removeAttribute('aria-current');
                    button.tabIndex = -1;
                }
                const active = buttons[i];
                active.tabIndex = 0;
                active.setAttribute('aria-current', 'true');
                if (follow) active.focus({preventScroll: true});
                reveal();
            },
            destroy() {
                watcher?.disconnect();
                cleanups.forEach(cleanup => cleanup());
            },
        };
    }

    function photoDetail(close) {
        const stage = element('div');
        stage.className = 'gallery-stage';
        const size = control('1:1 Actual size', '1:1', () => zoom());
        size.setAttribute('role', 'switch');
        size.setAttribute('aria-checked', 'false');
        size.title = 'View at actual size';
        const hint = element('span', 'Actual size');
        hint.className = 'gallery-size-label';
        size.append(hint);
        let photo, drag;
        const actual = () => stage.hasAttribute('data-actual');

        function reset() {
            drag = null;
            stage.removeAttribute('data-actual');
            stage.removeAttribute('tabindex');
            stage.removeAttribute('role');
            stage.removeAttribute('aria-label');
            size.setAttribute('aria-checked', 'false');
            size.title = 'View at actual size';
        }
        function zoom(point) {
            if (!photo || size.hidden) return;
            if (actual()) {
                reset();
                size.focus({preventScroll: true});
                return;
            }
            const box = photo.getBoundingClientRect();
            const x = point ? (point.clientX - box.left) / box.width : .5;
            const y = point ? (point.clientY - box.top) / box.height : .5;
            stage.setAttribute('data-actual', '');
            stage.tabIndex = 0;
            stage.setAttribute('role', 'region');
            stage.setAttribute('aria-label', 'Actual size. Use arrows to pan, Enter to fit.');
            size.setAttribute('aria-checked', 'true');
            size.title = 'Fit photo';
            stage.focus({preventScroll: true});
            stage.scrollLeft = x * photo.clientWidth - stage.clientWidth / 2;
            stage.scrollTop = y * photo.clientHeight - stage.clientHeight / 2;
        }
        function measure() {
            const canZoom = photo && (photo.naturalWidth > stage.clientWidth || photo.naturalHeight > stage.clientHeight);
            if (!canZoom) {
                if (size === doc.activeElement || stage === doc.activeElement) close.focus({preventScroll: true});
                reset();
            }
            size.hidden = !canZoom;
            stage.toggleAttribute('data-detail', !!canZoom);
        }
        const watcher = typeof ResizeObserver === 'function' ? new ResizeObserver(measure) : null;
        watcher?.observe(stage);
        stage.addEventListener('keydown', event => {
            if (event.target !== stage || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                zoom();
            }
        });

        // The browser handles touch panning and pinch zoom. Mouse drag uses
        // the same scrollable surface and never changes the selected photo.
        stage.addEventListener('pointerdown', event => {
            drag = null;
            // Some desktop engines report an empty type for a primary mouse.
            // Touch and pen retain their native scrolling behaviour.
            if (!actual() || event.button !== 0 || event.target !== photo) return;
            if (event.pointerType && event.pointerType !== 'mouse') return;
            photo.setPointerCapture(event.pointerId);
            drag = {id: event.pointerId, x: event.clientX, y: event.clientY, left: stage.scrollLeft, top: stage.scrollTop};
        });
        stage.addEventListener('pointermove', event => {
            if (!drag || event.pointerId !== drag.id || !(event.buttons & 1)) return;
            const dx = drag.x - event.clientX;
            const dy = drag.y - event.clientY;
            if (Math.abs(dx) + Math.abs(dy) > 4) drag.moved = true;
            if (!drag.moved) return;
            stage.scrollLeft = drag.left + dx;
            stage.scrollTop = drag.top + dy;
        });
        stage.addEventListener('click', event => {
            if (event.target === photo && !drag?.moved && !event.ctrlKey && !event.metaKey) zoom(event);
        });
        return {
            stage, size, actual,
            clear() { photo = null; measure(); },
            loaded(source) { photo = source; measure(); },
            destroy() { watcher?.disconnect(); },
        };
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
        // A saved release can predate the new dialog styles. Its navigator
        // must continue to work in the current scriptless review.
        const styled = doc.defaultView.getComputedStyle(photos[index].tile).getPropertyValue('--gallery-detail').trim() === '1';
        const detail = styled ? photoDetail(close) : null;
        const strip = styled && photos.length > 2 ? photoStrip(photos, i => {
            if (i !== index) show(i - index);
        }) : null;
        function fitCaption() {
            if (!detail) return;
            if (caption.scrollHeight > caption.clientHeight + 1) {
                caption.tabIndex = 0;
                caption.setAttribute('role', 'region');
                caption.setAttribute('aria-label', 'Photo caption');
            } else {
                caption.removeAttribute('tabindex');
                caption.removeAttribute('role');
                caption.removeAttribute('aria-label');
            }
            strip?.reveal();
        }
        const captionSize = detail && typeof ResizeObserver === 'function' ? new ResizeObserver(fitCaption) : null;
        if (detail) {
            captionSize?.observe(caption);
            dialog.classList.add('gallery-detail');
            const heading = photos[index].tile.closest('.gallery-grid').parentElement.getAttribute('aria-label');
            if (heading) {
                const name = element('bdi', heading);
                name.className = 'gallery-name';
                bar.prepend(name);
            }
            bar.append(detail.size);
            const footer = element('div');
            footer.className = 'gallery-end';
            footer.append(caption);
            if (strip) footer.append(strip.node);
            detail.stage.append(feedback);
            dialog.append(bar, detail.stage, footer);
        } else {
            dialog.append(bar, feedback, caption);
        }

        function show(change) {
            index = (index + change + photos.length) % photos.length;
            const photo = photos[index];
            // Updating src in place can leave the previous bitmap under
            // the next caption. Only the current request may expose a photo.
            start = null;
            if (doc.activeElement === retry) close.focus({preventScroll: true});
            detail?.clear();
            strip?.select(index);
            image?.remove();
            const incoming = element('img');
            image = incoming;
            incoming.hidden = true;
            incoming.draggable = false;
            incoming.alt = photo.alt;
            message.textContent = 'Loading photo…';
            retry.hidden = true;
            feedback.hidden = false;
            incoming.addEventListener('load', () => {
                if (image !== incoming) return;
                incoming.hidden = false;
                feedback.hidden = true;
                detail?.loaded(incoming);
                strip?.loaded(index, incoming);
            }, {once: true});
            incoming.addEventListener('error', () => {
                if (image !== incoming) return;
                message.textContent = 'Photo unavailable.' + (photo.alt ? ' ' + photo.alt : '');
                retry.hidden = false;
            }, {once: true});
            if (detail) detail.stage.append(incoming);
            else caption.before(incoming);
            incoming.src = photo.src;
            caption.textContent = photo.caption;
            caption.hidden = !photo.caption;
            caption.scrollTop = 0;
            count.textContent = 'Photo ' + (index + 1) + ' of ' + photos.length;
            if (dialog.open) fitCaption();
            if (!strip?.node.contains(doc.activeElement)) dialog.scrollTop = 0;
        }

        if (photos.length > 1) {
            bar.append(control('Previous photo', '←', () => show(-1)), control('Next photo', '→', () => show(1)));
            dialog.addEventListener('keydown', event => {
                if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
                if (event.target === detail?.stage || event.target === caption) return;
                const step = {ArrowLeft: -1, ArrowRight: 1, Home: -index, End: photos.length - 1 - index};
                if (!Object.hasOwn(step, event.key)) return;
                event.preventDefault();
                if (step[event.key]) show(step[event.key]);
            });

            // Keep vertical scrolling and pinch zoom native. A second finger
            // or a browser-cancelled gesture must never advance the photo.
            dialog.addEventListener('pointerdown', event => {
                start = !detail?.actual() && event.target === image && event.pointerType === 'touch' && event.isPrimary ? event : null;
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
        dialog.addEventListener('close', () => {
            image = null;
            captionSize?.disconnect();
            strip?.destroy();
            detail?.destroy();
            dialog.remove();
        }, {once: true});
        show(0);
        doc.body.append(dialog);
        dialog.showModal();
        fitCaption();
    }

    const actions = new Map();
    for (const grid of doc.querySelectorAll('main [data-builder-block] .gallery-grid')) {
        const photos = [];
        for (const tile of grid.querySelectorAll(':scope > .gallery-card')) {
            const image = tile.querySelector(':scope > img');
            const button = tile.querySelector(':scope > button.gallery-zoom:not([inert])');
            if (!button || !image || !image.src) continue;
            const index = photos.length;
            photos.push({tile: image, src: image.src, alt: image.alt, caption: tile.querySelector('.gallery-caption')?.textContent || ''});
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
