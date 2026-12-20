// Moving the pointer only changes the insertion line. Commit one move on
// release inside the list. The rest of the row remains a normal scroll target.
export function itemDrag(list, move, signal) {
    let drag, animation;
    const row = index => list.children[index];

    function clear() {
        if (!drag) return false;
        cancelAnimationFrame(animation);
        const {id, start, target} = drag;
        drag = null;
        row(start).removeAttribute('data-lifted');
        row(start).style.removeProperty('--lift');
        row(target).removeAttribute('data-drop');
        if (list.hasPointerCapture(id)) list.releasePointerCapture(id);
        return true;
    }

    function track() {
        const {start, x, y, offset} = drag;
        const box = list.getBoundingClientRect();
        const source = row(start);
        const original = source.getBoundingClientRect();
        const inside = x >= box.left && x <= box.right && y >= box.top && y <= box.bottom;
        row(drag.target).removeAttribute('data-drop');
        drag.target = start;
        source.toggleAttribute('data-lifted', inside);
        if (!inside) return;
        const lift = Math.max(box.top - original.top, Math.min(box.bottom - original.bottom, y - original.top - offset));
        source.style.setProperty('--lift', lift + 'px');
        for (let i = 0; i < list.children.length; i++) {
            if (i === start) continue;
            const {top, height} = row(i).getBoundingClientRect();
            if (i < start && y < top + height / 2) {
                drag.target = i;
                break;
            }
            if (i > start && y > top + height / 2) drag.target = i;
        }
        if (drag.target !== start) row(drag.target).dataset.drop = drag.target < start ? 'before' : 'after';

        // A phone can only show a few entries at once. Continue scrolling
        // while the grip is held at an edge, even without a pointermove.
        const step = y < box.top + 32 ? -8 : y > box.bottom - 32 ? 8 : 0;
        const before = list.scrollTop;
        if (step) list.scrollTop += step;
        if (before !== list.scrollTop) animation = requestAnimationFrame(track);
    }

    list.addEventListener('pointerdown', event => {
        if (drag || !event.isPrimary || event.button !== 0 || !event.target.closest('[data-grip]')) return;
        const item = event.target.closest('li');
        const start = Number(item.dataset.editorEntry);
        const {clientY: y, pointerId: id} = event;
        drag = {id, start, target: start, y, offset: y - item.getBoundingClientRect().top};
        list.setPointerCapture(id);
        event.preventDefault();
    });
    list.addEventListener('pointermove', event => {
        if (event.pointerId !== drag?.id) return;
        if (!drag.moving && Math.abs(event.clientY - drag.y) < 5) return;
        drag.moving = true;
        drag.x = event.clientX;
        drag.y = event.clientY;
        cancelAnimationFrame(animation);
        track();
    });
    list.addEventListener('pointerup', event => {
        if (event.pointerId !== drag?.id) return;
        if (drag.moving) {
            drag.x = event.clientX;
            drag.y = event.clientY;
            cancelAnimationFrame(animation);
            track();
        }
        const {start, target, moving} = drag;
        clear();
        if (!moving || start !== target) move(start, target);
    });
    for (const type of ['lostpointercapture', 'pointercancel']) {
        list.addEventListener(type, event => { if (event.pointerId === drag?.id) clear(); });
    }
    window.addEventListener('blur', clear, {signal});
    window.addEventListener('resize', clear, {signal});
    signal.addEventListener('abort', clear, {once: true});
    return clear;
}
