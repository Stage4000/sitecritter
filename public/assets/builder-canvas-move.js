// Keep the grip and drop cue outside the authored page. Only the grip owns a
// pointer gesture, so selecting text and scrolling the page still work normally.
const moveStyles = `
    main { display: flow-root }
    main > [data-canvas-block][data-selected] {
        margin-top: var(--canvas-gap, 0px);
        scroll-margin-top: var(--canvas-gap, 0px);
    }
    [data-canvas-move], [data-canvas-drop] {
        position: fixed; z-index: 12;
        font: 650 var(--canvas-label-size, 13px)/1.2 system-ui;
        color: white; background: #b51b34;
        box-shadow: 0 0 0 2px white, 0 2px 8px #24162035;
        user-select: none;
    }
    [data-canvas-move] {
        right: 6px; margin: 0; padding: 0 .85em 0 .65em;
        z-index: 13; max-width: 46%; border: 0; border-radius: .5em;
        cursor: grab; touch-action: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    [data-canvas-move]::before {
        content: ""; display: inline-block; vertical-align: middle; margin-right: .5em;
        width: 1em; height: 1.5em;
        background: radial-gradient(circle, currentColor 31%, transparent 36%) 0 0 / .5em .5em;
    }
    [data-canvas-move]:hover, [data-canvas-moving] [data-canvas-move] { background: #86122a }
    [data-canvas-moving] [data-canvas-move] { cursor: grabbing }
    [data-canvas-moving] [data-selected] { opacity: .55 }
    [data-canvas-moving] [data-visual-add] { visibility: hidden }
    [data-canvas-drop] { left: 0; right: 0; height: 4px; pointer-events: none }
    [data-canvas-drop] span {
        position: absolute; left: 6px; max-width: 48%; padding: .45em .7em;
        background: inherit; border-radius: .35em; box-shadow: inherit;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    [data-canvas-drop=before] span { top: 2px }
    [data-canvas-drop=after] span { bottom: 2px }
`;

export function createBlockMover({frame, read, reorder, onActiveChange}) {
    const doc = frame.contentDocument;
    const view = frame.contentWindow;
    const sections = [...doc.querySelectorAll('main > section[data-canvas-block]')];
    if (sections.length < 2) return {sync() {}, cancel() {}};

    const style = doc.createElement('style');
    style.textContent = moveStyles;
    doc.head.append(style);
    const grip = doc.createElement('button');
    grip.type = 'button';
    grip.tabIndex = -1;
    grip.dataset.canvasMove = '';
    const line = doc.createElement('div');
    const caption = doc.createElement('span');
    line.append(caption);
    line.dataset.canvasDrop = '';
    grip.hidden = line.hidden = true;
    doc.body.append(grip, line);

    let selected;
    let drag;
    let animation;
    let scale;

    function sync() {
        cancel();
        const {index, blocks, labels} = read();
        selected = sections.find(section => section.hasAttribute('data-selected') && Number(section.dataset.canvasBlock) === index);
        grip.hidden = !selected;
        if (grip.hidden) return;
        grip.textContent = (index + 1) + '. ' + blocks[index].type;
        grip.title = 'Drag to move ' + labels[index];
        grip.setAttribute('aria-label', grip.title);
        grip.setAttribute('aria-description', 'You can also move this block in Layers or Block settings.');
        align();
    }

    // Pointer coordinates and section bounds share the frame's coordinate
    // system even when the desktop preview is scaled down to fit the workspace.
    function inside(x, y) {
        if (x < 0 || x >= doc.documentElement.clientWidth || y < 0 || y >= view.innerHeight) return false;
        // The Pages and Layers drawers can cover part of a wide preview.
        // Capture still delivers pointer events over those controls.
        const {left, top} = frame.getBoundingClientRect();
        return frame.ownerDocument.elementFromPoint(left + x * scale, top + y * scale) === frame;
    }

    function destination(x, y) {
        if (!inside(x, y)) return;
        for (const section of sections) {
            const {top, bottom} = section.getBoundingClientRect();
            if (y < top || y >= bottom) continue;
            const anchor = Number(section.dataset.canvasBlock);
            const before = y < (top + bottom) / 2;
            // Use source positions, including gaps for unrendered blocks.
            // Removing the source shifts every subsequent insertion point up.
            const slot = before ? anchor : anchor + 1;
            const to = slot > drag.from ? slot - 1 : slot;
            if (to === drag.from) return;
            return {anchor, to, before, edge: before ? top : bottom};
        }
    }

    function align() {
        if (grip.hidden) return;
        if (!drag?.moving) {
            const gap = parseFloat(view.getComputedStyle(selected).marginTop);
            grip.style.top = selected.getBoundingClientRect().top - gap + 4 + 'px';
            return;
        }
        grip.style.top = Math.max(0, Math.min(view.innerHeight - grip.offsetHeight, drag.y - drag.offset)) + 'px';
        const target = destination(drag.x, drag.y);
        line.hidden = !target;
        if (!target) return;
        const {anchor, before, edge} = target;
        line.dataset.canvasDrop = before ? 'before' : 'after';
        line.style.top = Math.max(0, Math.min(view.innerHeight - 4, edge - 2)) + 'px';
        caption.textContent = (before ? 'Before ' : 'After ') + (anchor + 1) + '. ' + drag.blocks[anchor].type;
    }

    function scroll(now) {
        animation = null;
        if (!drag?.moving || !inside(drag.x, drag.y)) return;
        const edge = Math.min(80 / scale, view.innerHeight / 5);
        const distance = Math.min(0, drag.y - edge) + Math.max(0, drag.y + edge - view.innerHeight);
        if (!distance) return;
        const previous = view.scrollY;
        const elapsed = drag.time ? Math.min(32, now - drag.time) : 16;
        drag.time = now;
        view.scrollBy(0, distance * elapsed / 64);
        if (view.scrollY !== previous) animation = requestAnimationFrame(scroll);
    }

    function cancel(restoreScroll = false) {
        if (!drag) return;
        if (restoreScroll) view.scrollTo(0, drag.scroll);
        // Let the browser release capture on pointerup. Releasing on Escape
        // would send a stray click to the page and commit an inline edit.
        drag = null;
        cancelAnimationFrame(animation);
        animation = null;
        delete doc.body.dataset.canvasMoving;
        line.hidden = true;
        align();
        onActiveChange?.(false);
    }

    grip.addEventListener('pointerdown', event => {
        if (drag || frame.inert || grip.hidden || !event.isPrimary || event.button !== 0) return;
        const {index, blocks} = read();
        if (index !== Number(selected.dataset.canvasBlock)) return;
        event.preventDefault();
        grip.setPointerCapture(event.pointerId);
        drag = {
            id: event.pointerId, from: index, blocks, start: event.clientY, scroll: view.scrollY,
            offset: event.clientY - grip.getBoundingClientRect().top,
        };
        // Keep this frame alive from press through release, including time
        // spent holding the grip before the pointer crosses the drag threshold.
        onActiveChange?.(true);
    });
    grip.addEventListener('pointermove', event => {
        if (event.pointerId !== drag?.id) return;
        if (!drag.moving && Math.abs(event.clientY - drag.start) * scale < 5) return;
        drag.moving = true;
        drag.x = event.clientX;
        drag.y = event.clientY;
        doc.body.dataset.canvasMoving = '';
        align();
        if (!animation) animation = requestAnimationFrame(scroll);
    });
    grip.addEventListener('pointerup', event => {
        if (event.pointerId !== drag?.id) return;
        const {from, moving} = drag;
        const target = moving && destination(event.clientX, event.clientY);
        cancel(!target);
        if (target && !frame.inert && read().index === from) reorder(from, target.to);
    });
    for (const name of ['pointercancel', 'lostpointercapture']) {
        grip.addEventListener(name, event => {
            if (event.pointerId === drag?.id) cancel(true);
        });
    }

    // Preventing pointerdown keeps the current caret intact. Escape can thus
    // arrive in either the parent editor or the preview's inline text field.
    function escape(event) {
        if (!drag || event.key !== 'Escape') return;
        event.preventDefault();
        event.stopPropagation();
        cancel(true);
    }
    doc.addEventListener('keydown', escape, true);
    frame.ownerDocument.addEventListener('keydown', escape, true);
    view.addEventListener('scroll', align);
    // Leave the authored layout intact. Tight sections need a little space
    // outside their top edge for a grip that won't cover text or a badge.
    function resize() {
        scale = frame.getBoundingClientRect().width / frame.clientWidth || 1;
        const size = 13 / scale;
        const height = Math.round(size * 2.4);
        const padding = sections.map(section => parseFloat(view.getComputedStyle(section).paddingTop));
        doc.body.style.setProperty('--canvas-label-size', size + 'px');
        grip.style.height = height + 'px';
        sections.forEach((section, i) => {
            section.style.setProperty('--canvas-gap', Math.max(0, height + 12 - padding[i]) + 'px');
        });
        align();
    }
    const position = new ResizeObserver(resize);
    position.observe(frame);
    resize();
    frame.addEventListener('canvas-dispose', () => {
        cancel();
        position.disconnect();
        frame.ownerDocument.removeEventListener('keydown', escape, true);
    }, {once: true});
    return {sync, cancel};
}
