// The desktop divider owns width. Phone screens share the remaining space
// between settings and the page, even when a notice or rotation changes it.
export function connectMobileDock(dialog, signal) {
    const inspector = dialog.querySelector('.visual-inspector');
    const stage = dialog.querySelector('.visual-stage');
    const bar = document.createElement('div');
    bar.className = 'visual-dock-bar';
    const grip = document.createElement('div');
    grip.tabIndex = 0;
    grip.dataset.canvasDock = '';
    grip.setAttribute('role', 'separator');
    grip.setAttribute('aria-orientation', 'horizontal');
    grip.setAttribute('aria-controls', inspector.id);
    grip.setAttribute('aria-label', 'Settings height');
    grip.title = 'Drag or use the arrow keys to resize. Tap to expand settings or restore equal space.';

    function step(label, direction) {
        const button = document.createElement('button');
        button.type = 'button';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.setAttribute('aria-controls', inspector.id);
        button.addEventListener('click', () => {
            if (button.getAttribute('aria-disabled') !== 'true') adjust(direction);
        });
        return button;
    }
    const expand = step('More space for settings', 1);
    const shrink = step('More space for the page', -1);
    bar.append(expand, grip, shrink);
    inspector.before(bar);

    // Fractional rows keep the chosen proportions after a resize. The
    // minimums leave a usable part of both panes on either side of the grip.
    const minimum = 30;
    const maximum = 70;
    let share = 50;
    function size(next) {
        share = Math.max(minimum, Math.min(maximum, next));
        dialog.style.setProperty('--dock-space', share + 'fr');
        dialog.style.setProperty('--stage-space', (100 - share) + 'fr');
        grip.setAttribute('aria-valuenow', String(Math.round(share)));
        expand.setAttribute('aria-disabled', String(share === maximum));
        shrink.setAttribute('aria-disabled', String(share === minimum));
    }
    grip.setAttribute('aria-valuemin', String(minimum));
    grip.setAttribute('aria-valuemax', String(maximum));
    size(share);

    function adjust(direction) {
        const height = inspector.getBoundingClientRect().height;
        size((height + direction * 32) * 100 / (height + stage.getBoundingClientRect().height));
    }
    function toggle() {
        size(Math.round(share) === 50 ? maximum : 50);
    }
    grip.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey) return;
        if (event.key === 'ArrowUp') adjust(1);
        else if (event.key === 'ArrowDown') adjust(-1);
        else if (event.key === 'Home') size(minimum);
        else if (event.key === 'End') size(maximum);
        else if (event.key === 'Enter' || event.key === ' ') toggle();
        else return;
        event.preventDefault();
    });

    let drag;
    grip.addEventListener('pointerdown', event => {
        if (event.button !== 0 || !event.isPrimary || drag) return;
        event.preventDefault();
        grip.setPointerCapture(event.pointerId);
        const height = inspector.getBoundingClientRect().height;
        // Keep focus on the draft, including unfinished text inside the frame.
        // Escape in that document must cancel this drag before the text edit.
        const frame = document.activeElement?.contentDocument;
        frame?.addEventListener('keydown', escape, true);
        drag = {
            id: event.pointerId, start: event.clientY, height, share, frame,
            total: height + stage.getBoundingClientRect().height,
        };
    });
    grip.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        const delta = drag.start - event.clientY;
        if (!drag.moved && Math.abs(delta) < 4) return;
        drag.moved = true;
        size((drag.height + delta) * 100 / drag.total);
    });
    grip.addEventListener('pointerup', event => {
        if (drag?.id !== event.pointerId) return;
        if (!drag.moved) toggle();
        finish();
    });
    function finish() {
        drag.frame?.removeEventListener('keydown', escape, true);
        drag = null;
    }
    function cancel() {
        const {id, share} = drag;
        finish();
        if (grip.hasPointerCapture(id)) grip.releasePointerCapture(id);
        size(share);
    }
    grip.addEventListener('lostpointercapture', event => {
        if (drag?.id === event.pointerId) cancel();
    });
    function escape(event) {
        if (!drag || event.key !== 'Escape') return;
        event.preventDefault();
        event.stopPropagation();
        cancel();
    }
    dialog.addEventListener('keydown', escape, true);

    // The page drawer normally focuses search without scrolling. On a
    // compact canvas that can leave its input below the visible area.
    function revealSearch() {
        const field = document.activeElement;
        if (field?.matches('input[type=search]') && stage.contains(field) && bar.offsetHeight) {
            field.scrollIntoView({block: 'nearest'});
        }
    }
    stage.addEventListener('focusin', revealSearch);

    // As the dock shrinks, let the entire panel scroll before the fixed
    // controls squeeze the editable fields into an unusable strip.
    const fields = inspector.querySelector('.visual-fields');
    const scroller = () => getComputedStyle(fields).overflowY === 'visible' ? inspector : fields;
    const resize = new ResizeObserver(() => {
        if (!bar.offsetHeight) {
            if (drag) cancel();
            return;
        }
        revealSearch();
        grip.setAttribute('aria-valuetext', inspector.clientHeight + ' pixels');
        const compact = inspector.clientHeight < 260;
        if (compact !== inspector.hasAttribute('data-short-dock')) {
            const from = scroller();
            const top = from.scrollTop;
            inspector.toggleAttribute('data-short-dock', compact);
            const to = scroller();
            if (from !== to) to.scrollTop = top;
        }
        const field = document.activeElement;
        if (fields.contains(field) && !field.closest('.photo-focus')) {
            field.scrollIntoView({block: 'nearest', inline: 'nearest'});
        }
    });
    resize.observe(inspector);
    signal.addEventListener('abort', () => resize.disconnect(), {once: true});
}
