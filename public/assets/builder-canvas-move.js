import {clearance} from './builder-canvas-position.js?v=1';

// Keep the strip and drop cue outside the authored page. Only the grip owns a
// pointer gesture, so selecting text and scrolling the page still work normally.
const moveStyles = `
    main { display: flow-root }
    main > [data-canvas-block][data-selected] {
        margin-top: var(--canvas-gap, 0px);
        scroll-margin-top: var(--canvas-gap, 0px);
    }
    [data-canvas-toolbar], [data-canvas-drop] {
        position: fixed; z-index: 12;
        font: 650 var(--canvas-label-size, 13px)/1.2 system-ui;
        color: white; background: #b51b34;
        box-shadow: 0 0 0 .1em white, 0 0 0 .18em #281b2b20, 0 .22em .72em #24162035;
        user-select: none;
    }
    [data-canvas-toolbar]:not([hidden]) {
        display: flex; right: .55em; z-index: 13; max-width: calc(100% - 1.1em);
        overflow: hidden; border-radius: .65em; background: white;
    }
    [data-canvas-toolbar] > * {
        font: inherit; border: 0; margin: 0; padding: 0 .72em;
        color: inherit; background: #b51b34; white-space: nowrap;
    }
    [data-canvas-action]:not([hidden]) {
        display: inline-flex; flex: none; align-items: center; justify-content: center;
        gap: .45em; min-width: 2.8em; background: white; color: #362f39;
        cursor: pointer; touch-action: manipulation;
    }
    [data-canvas-action] + [data-canvas-action] { box-shadow: inset .08em 0 #ece9ee }
    [data-canvas-action] svg { width: 1.35em; height: 1.35em; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linejoin: round; stroke-linecap: round }
    [data-canvas-action]:enabled:hover { background: #fceef1; color: #a51630 }
    [data-canvas-action]:enabled:active { background: #f7dae1 }
    [data-canvas-action]:disabled { color: #b3abb5; cursor: not-allowed }
    [data-canvas-toolbar] button:focus-visible { outline: .16em solid currentColor; outline-offset: -.3em }
    [data-canvas-label] {
        display: block; align-content: center; overflow: hidden; text-overflow: ellipsis;
    }
    [data-canvas-move] {
        cursor: grab; touch-action: none;
    }
    [data-canvas-move]::before {
        content: ""; display: inline-block; vertical-align: middle; margin-right: .5em;
        width: 1em; height: 1.5em;
        background: radial-gradient(circle, currentColor 31%, transparent 36%) 0 0 / .5em .5em;
    }
    [data-canvas-move]:hover, [data-canvas-moving] [data-canvas-move] { background: #86122a }
    [data-canvas-moving] [data-canvas-move] { cursor: grabbing }
    [data-canvas-moving] [data-canvas-action]:not([hidden]) { display: none }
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

export function createBlockMover({frame, read, reorder, onActiveChange, design, duplicate, insertBefore}) {
    const doc = frame.contentDocument;
    const view = frame.contentWindow;
    const sections = [...doc.querySelectorAll('main > section[data-canvas-block]')];
    if (!sections.length) return {sync() {}, cancel() {}, resize() {}};

    const style = doc.createElement('style');
    style.textContent = moveStyles;
    doc.head.append(style);
    const toolbar = doc.createElement('div');
    toolbar.dataset.canvasToolbar = '';
    toolbar.setAttribute('role', 'group');
    const before = action('before', 'Add block before', 'M12 3v10M7 8h10M3 16h18v5H3z', insertBefore);
    const copy = action('duplicate', 'Duplicate block', 'M9 9h12v12H9zM15 6V3H3v12h3', () => duplicate.click());
    const edit = action('design', 'Design block', 'M4 4h13v7H4zM17 7h4v7H12v3M11 17h2v4h-2z', design);
    const label = doc.createElement('span');
    label.textContent = 'Design';
    edit.append(label);
    const movable = sections.length > 1;
    const grip = doc.createElement(movable ? 'button' : 'span');
    grip.dataset.canvasLabel = '';
    if (movable) {
        grip.type = 'button';
        grip.tabIndex = -1;
        grip.dataset.canvasMove = '';
        grip.setAttribute('aria-description', 'You can also move this block in Layers or Block settings.');
    }
    toolbar.append(before, copy, edit, grip);
    const line = doc.createElement('div');
    const caption = doc.createElement('span');
    line.append(caption);
    line.dataset.canvasDrop = '';
    toolbar.hidden = line.hidden = true;
    doc.body.append(toolbar, line);

    let selected;
    let drag;
    let animation;
    let scale;

    // Keyboard equivalents live in the editor outside this non-tabbable
    // preview. These shortcuts invoke the same commands as Block settings.
    function action(name, title, path, run) {
        const button = doc.createElement('button');
        button.type = 'button';
        button.tabIndex = -1;
        button.dataset.canvasAction = name;
        button.title = title;
        button.setAttribute('aria-label', title);
        const icon = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('aria-hidden', 'true');
        icon.setAttribute('viewBox', '0 0 24 24');
        const shape = doc.createElementNS(icon.namespaceURI, 'path');
        shape.setAttribute('d', path);
        icon.append(shape);
        button.append(icon);
        button.addEventListener('click', event => {
            event.preventDefault();
            if (drag || frame.inert || !frame.isConnected || toolbar.hidden || button.disabled) return;
            if (read().index === Number(selected.dataset.canvasBlock)) run();
        });
        return button;
    }

    function sync() {
        cancel();
        const {index, blocks, labels} = read();
        selected = sections.find(section => section.hasAttribute('data-selected') && Number(section.dataset.canvasBlock) === index);
        toolbar.hidden = !selected;
        if (!selected) return;
        toolbar.setAttribute('aria-label', 'Actions for ' + labels[index]);
        before.disabled = doc.querySelector('[data-visual-add]').hidden;
        copy.disabled = duplicate.disabled;
        grip.textContent = (index + 1) + '. ' + blocks[index].type;
        if (movable) {
            grip.title = 'Drag to move ' + labels[index];
            grip.setAttribute('aria-label', grip.title);
        }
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
        if (toolbar.hidden) return;
        if (!drag?.moving) {
            const gap = parseFloat(view.getComputedStyle(selected).marginTop);
            toolbar.style.top = selected.getBoundingClientRect().top - gap + 6 / scale + 'px';
            return;
        }
        toolbar.style.top = Math.max(0, Math.min(view.innerHeight - grip.offsetHeight, drag.y - drag.offset)) + 'px';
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
        if (!movable || drag || frame.inert || toolbar.hidden || !event.isPrimary || event.button !== 0) return;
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
    // Measure in editor pixels even in a scaled desktop preview.
    // Borrow only the missing clearance from outside the section.
    function resize() {
        const width = frame.getBoundingClientRect().width;
        scale = width / frame.clientWidth || 1;
        const height = (width < 420 ? 38 : 34) / scale;
        const available = sections.map(section => clearance(section, 'Top'));
        doc.body.style.setProperty('--canvas-label-size', 13 / scale + 'px');
        toolbar.style.height = height + 'px';
        label.hidden = width < 380;
        before.hidden = width < 190;
        // Allow a 44px handle beside the toolbar, with room for large
        // headlines whose first line extends beyond its line box.
        const clearanceNeeded = 56 / scale;
        sections.forEach((section, i) => {
            section.style.setProperty('--canvas-gap', Math.max(0, clearanceNeeded - available[i]) + 'px');
        });
        align();
    }
    const position = new ResizeObserver(resize);
    position.observe(frame);
    position.observe(frame.parentElement);
    resize();
    frame.addEventListener('canvas-dispose', () => {
        cancel();
        position.disconnect();
        frame.ownerDocument.removeEventListener('keydown', escape, true);
    }, {once: true});
    return {sync, cancel, resize};
}
