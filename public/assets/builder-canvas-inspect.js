// Inspect only the items in the picker's current result page. The existing
// tile remains the authority for capacity, disabled states and selection.
export function imageInspection(panel) {
    const template = panel.querySelector('template[data-media-inspection]')?.content;
    if (!template) return {wrap: tile => tile, clear() {}};

    const viewer = template.querySelector('dialog').cloneNode(true);
    const find = selector => viewer.querySelector(selector);
    const title = find('#inspect-title');
    const stage = find('.inspect-scroller');
    const message = find('.inspect-notice');
    const dimensions = find('[data-inspect-size]');
    const select = find('.inspect-select');
    const previous = find('[data-inspect-prev]');
    const next = find('[data-inspect-next]');
    const zoom = find('.inspect-zoom');
    const entries = [];
    let index = 0;
    let opener;
    let gesture;

    function close() {
        if (!viewer.open) return;
        gesture = null;
        viewer.close();
        viewer.remove();
        stage.replaceChildren();
        if (opener?.isConnected) opener.focus({preventScroll:true});
        opener = null;
    }

    function setZoom(actual) {
        gesture = null;
        stage.classList.remove('is-dragging');
        stage.classList.toggle('is-actual', actual);
        stage.tabIndex = actual ? 0 : -1;
        zoom.textContent = actual ? 'Fit image' : 'Actual size';
        // Open on the center, then leave both axes free for keyboard or touch.
        stage.scrollLeft = actual ? (stage.scrollWidth - stage.clientWidth) / 2 : 0;
        stage.scrollTop = actual ? (stage.scrollHeight - stage.clientHeight) / 2 : 0;
        if (actual) stage.focus({preventScroll:true});
    }

    function action(tile, available) {
        const selected = tile.getAttribute('aria-pressed') === 'true';
        const disabled = tile.getAttribute('aria-disabled') === 'true';
        select.disabled = !available || selected || disabled;
        select.textContent = !available ? 'Unavailable' : selected ? 'Selected'
            : disabled ? (tile.querySelector('small').textContent || 'Selection full') : 'Select image';
    }

    function show(position) {
        if (!viewer.open || !entries[position]) return;
        index = position;
        const {tile, item} = entries[index];
        title.textContent = item.original_name;
        find('[data-inspect-index]').textContent = 'Image ' + (index + 1) + ' of ' + entries.length;
        find('[data-inspect-description]').textContent = item.alt_text || 'No library description';
        previous.setAttribute('aria-disabled', String(index === 0));
        next.setAttribute('aria-disabled', String(index === entries.length - 1));
        setZoom(false);
        dimensions.textContent = '';
        select.disabled = zoom.disabled = true;
        select.textContent = 'Select image';
        message.textContent = 'Loading image…';

        // A late load or failure must never update a newer preview. Use the
        // validated picker record, never a path reconstructed from a filename.
        const image = document.createElement('img');
        image.alt = item.alt_text;
        image.draggable = false;
        image.referrerPolicy = 'no-referrer';
        image.hidden = true;
        stage.replaceChildren(image);
        const unavailable = () => {
            if (image.parentNode !== stage) return;
            message.textContent = 'Image unavailable. Try another image or return to the library.';
            action(tile, false);
        };
        if (tile.hasAttribute('data-missing')) return unavailable();
        image.onerror = unavailable;
        image.onload = () => {
            if (image.parentNode !== stage) return;
            if (!image.naturalWidth || tile.hasAttribute('data-missing')) return unavailable();
            image.hidden = false;
            message.textContent = '';
            dimensions.textContent = image.naturalWidth + ' × ' + image.naturalHeight + ' px';
            zoom.disabled = false;
            action(tile, true);
        };
        image.src = item.public_path;
    }

    // The browser owns touch panning at actual size. At fit size a horizontal
    // swipe can browse photos without capturing vertical scrolling or zoom.
    stage.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0 || zoom.disabled) {
            gesture = null;
            return;
        }
        const pan = stage.classList.contains('is-actual');
        if (pan && event.pointerType === 'touch') return;
        if (event.target !== stage.firstElementChild) return;
        stage.setPointerCapture(event.pointerId);
        gesture = {id:event.pointerId, x:event.clientX, y:event.clientY, left:stage.scrollLeft, top:stage.scrollTop, pan};
        if (pan) stage.classList.add('is-dragging');
    });
    // A native horizontal fling can swallow the next tap on a control.
    // Claim only single-finger horizontal gestures while the image is fitted.
    stage.addEventListener('touchmove', event => {
        if (!gesture || gesture.pan || !event.cancelable || event.touches.length !== 1) return;
        const finger = event.touches[0];
        if (Math.abs(finger.clientX - gesture.x) > 2 * Math.abs(finger.clientY - gesture.y)) {
            event.preventDefault();
        }
    }, {passive:false});
    stage.addEventListener('pointermove', event => {
        if (gesture?.id !== event.pointerId || !gesture.pan) return;
        stage.scrollLeft = gesture.left + gesture.x - event.clientX;
        stage.scrollTop = gesture.top + gesture.y - event.clientY;
    });
    stage.addEventListener('pointerup', event => {
        if (gesture?.id !== event.pointerId || gesture.pan) return;
        const dx = event.clientX - gesture.x, dy = event.clientY - gesture.y;
        if (Math.abs(dx) >= 50 && Math.abs(dx) > 2 * Math.abs(dy)) show(index + (dx < 0 ? 1 : -1));
    });
    stage.addEventListener('lostpointercapture', () => {
        stage.classList.remove('is-dragging');
        gesture = null;
    });

    previous.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));
    zoom.addEventListener('click', () => setZoom(!stage.classList.contains('is-actual')));
    find('.inspect-close').addEventListener('click', close);
    select.addEventListener('click', () => {
        const tile = entries[index].tile;
        if (!tile.isConnected || tile.getAttribute('aria-pressed') === 'true' ||
            tile.getAttribute('aria-disabled') === 'true') return;
        close();
        tile.click();
        tile.focus();
    });

    viewer.addEventListener('cancel', event => {
        event.preventDefault();
        event.stopPropagation();
        close();
    });
    viewer.addEventListener('keydown', event => {
        // Escape belongs to this dialog. Keep editor shortcuts out of it, too.
        event.stopPropagation();
        if (event.defaultPrevented || event.isComposing) return;
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            return;
        }
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }
        if (event.target === stage && stage.classList.contains('is-actual')) return;
        const targets = {ArrowLeft:index - 1, ArrowRight:index + 1, Home:0, End:entries.length - 1};
        if (Object.hasOwn(targets, event.key)) {
            event.preventDefault();
            show(targets[event.key]);
        }
    });

    function wrap(tile, item) {
        const position = entries.push({tile, item}) - 1;
        const row = document.createElement('div');
        row.className = 'media-item';
        const inspect = template.querySelector('button').cloneNode(true);
        inspect.setAttribute('aria-label', 'Preview ' + item.original_name);
        inspect.setAttribute('aria-keyshortcuts', 'P');
        inspect.title = 'Preview image (P)';
        inspect.addEventListener('click', () => {
            if (viewer.open || !tile.isConnected) return;
            opener = row.contains(document.activeElement) ? document.activeElement : inspect;
            title.textContent = item.original_name;
            panel.append(viewer);
            viewer.showModal();
            show(position);
        });
        row.append(tile, inspect);
        return row;
    }
    return {wrap, clear() {
        close();
        entries.length = 0;
    }};
}
