const outline = `
    [data-canvas-block] [data-canvas-item],
    .gallery-card[data-canvas-item] > img:only-child {
        outline: 2px solid #c32440;
        outline-offset: 3px;
    }
    /* Follow the image's own corner radius when there is no caption. */
    .gallery-card[data-canvas-item]:has(> img:only-child) { outline: none; }
`;

// Only ever decorate the editable frame. Empty entries have no visitor markup,
// so their source index, not their position on the rendered page, is the key.
export function canvasItem(block, choice) {
    if (!block || !choice) return null;
    if (choice.hasAttribute('data-visual-photo')) {
        // External and unavailable photos keep their original gallery card.
        return block.querySelectorAll('.gallery-grid .gallery-card')[Number(choice.dataset.visualPhoto)];
    }
    const slot = choice.dataset.editorEntry;
    if (!/^\d+$/.test(slot)) return null;
    const marker = block.querySelector('[data-canvas-entry="' + slot + '"]');
    return marker?.closest('.builder-entry, .builder-price-card, .builder-fact-list li, .builder-faq-entries details');
}

export function itemTarget(block, choice) {
    const entry = canvasItem(block, choice);
    if (!entry || entry.getClientRects().length) return entry;
    // Some editorial grids use display: contents to distribute the entry's
    // children across columns. Prefer the quote or title over a badge or avatar.
    const label = entry.querySelector('blockquote, h3');
    if (label?.getClientRects().length) return label;
    return Array.from(entry.children).find(child => child.getClientRects().length);
}

function reveal(target) {
    // Keep the inspector, outer page and keyboard focus stationary. Coordinates
    // here are in the iframe's own viewport, even on a scaled desktop canvas.
    const view = target.ownerDocument.defaultView;
    const box = target.getBoundingClientRect();
    const above = box.top - 6;
    const below = box.bottom + 6 - view.innerHeight;
    // The item may already be visible, or tall enough to fill the viewport.
    if (above < 0 && below < 0) view.scrollBy({top: Math.max(above, below), behavior: 'instant'});
    if (above > 0 && below > 0) view.scrollBy({top: Math.min(above, below), behavior: 'instant'});
}

export function connectCanvasSelection({dialog, fields, frame, index, signal}) {
    const sidebar = dialog.querySelector('.visual-inspector');
    const content = fields.querySelector('[data-panel-body="content"]');
    let pending;
    let placement;

    function sync(explicit = false) {
        if (signal.aborted) return;
        const choice = content.hidden || sidebar.dataset.view === 'page' ? null :
            content.querySelector('[data-editor-entry]:not([hidden]), [data-visual-photo][aria-pressed="true"]');
        // A move or removal invalidates the old document's numeric positions.
        // Keep only the latest explicit choice, and only while its node survives.
        if (explicit) pending = choice;
        if (pending !== choice) pending = null;
        const current = frame();
        const doc = current?.isConnected && !current.inert ? current.contentDocument : null;
        if (!doc) return;
        const block = doc.querySelector('[data-selected][data-canvas-block="' + index() + '"]');
        const target = itemTarget(block, choice);
        const previous = doc.querySelector('[data-canvas-item]');
        if (previous !== target) previous?.removeAttribute('data-canvas-item');
        if (target) {
            if (!doc.head.querySelector('[data-item-style]')) {
                const style = doc.createElement('style');
                style.dataset.itemStyle = '';
                style.textContent = outline;
                doc.head.append(style);
                // A responsive layout can switch the entry to display: contents.
                const view = doc.defaultView;
                const resize = () => sync();
                view.addEventListener('resize', resize);
                current.addEventListener('canvas-dispose', () => view.removeEventListener('resize', resize), {once: true});
            }
            if (target !== previous) target.setAttribute('data-canvas-item', '');
            if (pending) reveal(target);
        }
        // Wait for the newly rendered frame, then reveal the actual image.
        // Phone layouts often place it below the text in a tall section.
        if (placement && current !== placement.frame) {
            const {media} = placement;
            placement = null;
            if (block && content.contains(media) && media.getClientRects().length) {
                const entry = target?.closest('.builder-entry, .gallery-card');
                const photo = (choice ? entry : block)?.querySelector('img, .canvas-image-note');
                if (photo?.getClientRects().length) reveal(photo);
            }
        }
        pending = null;
    }

    fields.addEventListener('builder:show-photo', event => {
        placement = {frame: frame(), media: event.target};
    }, {signal});
    fields.addEventListener('builder:pick-item', () => sync(true), {signal});
    fields.addEventListener('focusin', event => {
        if (event.target.matches('input, textarea')) pending = null;
        sync();
    }, {signal});
    fields.addEventListener('input', () => { pending = placement = null; }, {signal});
    fields.addEventListener('click', event => {
        // A click on a caption in the canvas also activates its tile via JS.
        // Update the outline without pulling the author's page back to the photo.
        if (event.target.closest('[data-visual-photo]')) sync(event.isTrusted);
    }, {signal});
    fields.addEventListener('keydown', event => {
        if (event.target.matches('[data-visual-photo]') && !event.altKey &&
            (event.key === 'ArrowRight' || event.key === 'ArrowLeft')) sync(true);
    }, {signal});

    const mode = new MutationObserver(() => sync());
    mode.observe(content, {attributeFilter: ['hidden']});
    mode.observe(sidebar, {attributeFilter: ['data-view']});
    signal.addEventListener('abort', () => mode.disconnect(), {once: true});
    return {sync};
}
