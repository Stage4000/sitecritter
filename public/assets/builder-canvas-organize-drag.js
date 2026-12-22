// Positions refer to gaps in the remaining rows after lifting the selection.
// Keep the DOM and the checked page preview intact until pointer release.
export function connectOrganizerMoves({list, stack, move, signal}) {
    const row = index => list.children[index];
    const placement = list.parentElement.querySelector('[data-organize-placement]');
    const indexOf = target => Array.prototype.indexOf.call(list.children, target.closest('li'));
    let drag;
    let animation;

    function clearMark() {
        cancelAnimationFrame(animation);
        drag.mark?.removeAttribute('data-drop');
        placement.hidden = true;
        drag.mark = drag.at = undefined;
    }

    function cancel() {
        if (!drag) return false;
        clearMark();
        const {id, lifted} = drag;
        drag = null;
        for (const index of lifted) row(index).removeAttribute('data-lifted');
        if (list.hasPointerCapture(id)) list.releasePointerCapture(id);
        return true;
    }

    function track(scroll = true) {
        clearMark();
        const {x, y, remaining, destinations, lifted, from} = drag;
        const box = list.getBoundingClientRect();
        const top = Math.max(0, box.top);
        const bottom = Math.min(innerHeight, box.bottom);
        if (x < box.left || x > box.right || y < top || y > bottom) return;

        const source = row(from).getBoundingClientRect();
        if (y < source.top || y > source.bottom) {
            let at = 0;
            for (const index of remaining) {
                const bounds = row(index).getBoundingClientRect();
                if (y < bounds.top + bounds.height / 2) break;
                at++;
            }
            if (destinations.some(choice => choice.at === at)) {
                const before = row(remaining[at]);
                const after = row(remaining[at - 1]);
                const useAfter = !before || (after && y - after.getBoundingClientRect().bottom
                    < before.getBoundingClientRect().top - y);
                drag.at = at;
                drag.mark = useAfter ? after : before;
                drag.mark.dataset.drop = useAfter ? 'after' : 'before';
                placement.textContent = lifted.size === 1 ? 'Move to position ' + (at + 1)
                    : 'Move ' + lifted.size + ' blocks to ' + (at + 1) + '–' + (at + lifted.size);
                placement.hidden = false;
            }
        }
        if (!scroll) return;
        const edge = Math.min(40, (bottom - top) / 4);
        const step = y < top + edge ? -8 : y > bottom - edge ? 8 : 0;
        if (!step) return;
        const before = list.scrollTop;
        list.scrollTop += step;
        if (before !== list.scrollTop) animation = requestAnimationFrame(() => track());
    }

    list.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0 || drag || !event.target.closest('[data-organize-grip]')) return;
        const from = indexOf(event.target);
        const {destinations} = stack.choices(from);
        if (!destinations.length) return;
        const lifted = stack.moving(from);
        const remaining = [...stack.rows.keys()].filter(index => !lifted.has(index));
        drag = {from, lifted, remaining, destinations, id: event.pointerId, start: event.clientY};
        list.setPointerCapture(drag.id);
        event.preventDefault();
    });

    list.addEventListener('pointermove', event => {
        if (event.pointerId !== drag?.id) return;
        if (!drag.active) {
            if (Math.abs(event.clientY - drag.start) < 5) return;
            drag.active = true;
            for (const index of drag.lifted) row(index).setAttribute('data-lifted', '');
        }
        drag.x = event.clientX;
        drag.y = event.clientY;
        track();
    });

    list.addEventListener('pointerup', event => {
        if (event.pointerId !== drag?.id) return;
        if (drag.active) {
            drag.x = event.clientX;
            drag.y = event.clientY;
            track(false);
        }
        const {from, at} = drag;
        cancel();
        if (at !== undefined) move(from, at);
    });

    for (const type of ['pointercancel', 'lostpointercapture']) {
        list.addEventListener(type, event => { if (event.pointerId === drag?.id) cancel(); });
    }
    window.addEventListener('blur', cancel, {signal});
    window.addEventListener('resize', cancel, {signal});
    signal.addEventListener('abort', cancel, {once: true});

    list.addEventListener('keydown', event => {
        if (!event.altKey || event.metaKey || event.ctrlKey || event.shiftKey || event.isComposing) return;
        if (!event.target.matches('input') || !['ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        cancel();
        const from = indexOf(event.target);
        const lifted = stack.moving(from);
        const last = stack.rows.length - lifted.size;
        // For a scattered group move past its first or last selected row.
        const at = {
            ArrowUp: Math.max(0, Math.min(...lifted) - 1),
            ArrowDown: Math.min(last, Math.max(...lifted) - lifted.size + 2),
            Home: 0, End: last,
        };
        move(from, at[event.key]);
    });
    return cancel;
}
