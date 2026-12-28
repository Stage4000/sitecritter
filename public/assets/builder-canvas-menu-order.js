// Preview the insertion boundary while the pointer is captured. Only a valid
// release calls the same move used by the keyboard and the arrow buttons.
export function menuDrag(list, panel, signal, groupFor) {
    const controls = list.closest('fieldset');
    const bar = panel.querySelector('.menu-overview');
    let drag;
    let animation;

    function stop() {
        if (!drag) return;
        const {id, source, line} = drag;
        drag = null;
        cancelAnimationFrame(animation);
        if (list.hasPointerCapture(id)) list.releasePointerCapture(id);
        source.removeAttribute('data-moving');
        line?.removeAttribute('data-boundary');
    }

    function track(scroll = false) {
        cancelAnimationFrame(animation);
        if (!drag) return;
        if (controls.disabled || !list.getClientRects().length) return stop();
        const {start, rows, tails, x, y} = drag;
        const rect = list.getBoundingClientRect();
        const box = controls.getBoundingClientRect();
        const top = Math.max(box.top, bar.getBoundingClientRect().bottom);
        drag.line?.removeAttribute('data-boundary');
        drag.target = start;
        if (x < rect.left || x > rect.right || y < top || y > box.bottom) return;
        if (scroll) {
            // Stop at the first or last sibling, before the fieldset's
            // padding scrolls the last available destination past the pointer.
            const first = rows[0].getBoundingClientRect().top;
            const last = tails.at(-1).getBoundingClientRect().bottom;
            const change = y < top + 30 ? -Math.min(8, Math.max(0, top - first))
                : y > box.bottom - 30 ? Math.min(8, Math.max(0, last - box.bottom)) : 0;
            const before = controls.scrollTop;
            if (change) controls.scrollTop += change;
            if (before !== controls.scrollTop) animation = requestAnimationFrame(() => track(true));
        }
        if (y < rect.top || y > rect.bottom) return;
        for (const [i, row] of rows.entries()) {
            const bounds = row.getBoundingClientRect();
            const middle = bounds.top + bounds.height / 2;
            if (i < start && y < middle) {
                drag.target = i;
                break;
            }
            if (i > start && y > middle) drag.target = i;
        }
        if (drag.target === start) return;
        const before = drag.target < start;
        drag.line = (before ? rows : tails)[drag.target];
        drag.line.dataset.boundary = before ? 'before' : 'after';
    }

    list.addEventListener('pointerdown', event => {
        if (drag || !event.isPrimary || event.button || controls.disabled || !event.target.closest('[data-menu-grip]')) return;
        const source = event.target.closest('[data-menu-id]');
        const group = groupFor(source.dataset.menuId);
        if (!group) return;
        const nodes = new Map([...list.children].map(row => [row.dataset.menuId, row]));
        const start = group.ids.indexOf(source.dataset.menuId);
        if (start < 0) return;
        drag = {
            id: event.pointerId, start, target: start, source, origin: event.clientY, commit: group.commit,
            rows: group.ids.map(id => nodes.get(id)), tails: group.tails.map(id => nodes.get(id)),
        };
        event.preventDefault();
        list.setPointerCapture(event.pointerId);
    }, {signal});

    list.addEventListener('pointermove', event => {
        if (event.pointerId !== drag?.id) return;
        if (!drag.moving && Math.abs(event.clientY - drag.origin) < 5) return;
        drag.moving = true;
        drag.source.dataset.moving = '';
        drag.x = event.clientX;
        drag.y = event.clientY;
        track(true);
    }, {signal});

    list.addEventListener('pointerup', event => {
        if (event.pointerId !== drag?.id) return;
        if (!drag.moving) return stop();
        drag.x = event.clientX;
        drag.y = event.clientY;
        track();
        if (!drag) return;
        const {target, start, commit} = drag;
        stop();
        if (target !== start) commit(target - start);
    }, {signal});

    for (const type of ['lostpointercapture', 'pointercancel']) {
        list.addEventListener(type, event => { if (event.pointerId === drag?.id) stop(); }, {signal});
    }
    panel.addEventListener('keydown', event => {
        if (!drag) return;
        stop();
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
        }
    }, {capture: true, signal});
    window.addEventListener('blur', stop, {signal});
    window.addEventListener('resize', stop, {signal});
    signal.addEventListener('abort', stop, {once: true});
    return stop;
}
