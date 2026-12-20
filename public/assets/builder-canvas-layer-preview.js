// Never initiate requests for lazy, broken or off-site images. On narrow
// layouts the first photo can be several screens below the heading, so use
// a cover or contact sheet instead of clipping the top of the section.
function paintPhotos(context, block) {
    const images = [...block.querySelectorAll('img')].filter(image =>
        image.complete && image.naturalWidth && image.currentSrc
        && new URL(image.currentSrc).origin === location.origin && image.getClientRects().length
    ).slice(0, 4);
    if (!images.length) return false;
    const {width, height} = context.canvas;
    const gap = 4;
    const half = (width - gap) / 2;
    const row = (height - gap) / 2;
    const left = images.length === 3 ? width * .6 : half;
    for (const [index, image] of images.entries()) {
        const pair = images.length === 3 && index > 0;
        const right = pair || index % 2;
        const bottom = index >= 2;
        const w = images.length === 1 ? width : right ? width - left - gap : left;
        const h = pair || images.length === 4 ? row : height;
        const scale = Math.max(w / image.naturalWidth, h / image.naturalHeight);
        const position = image.ownerDocument.defaultView.getComputedStyle(image).objectPosition;
        const [x, y] = position.split(' ').map(part => part.endsWith('%') ? parseFloat(part) / 100 : .5);
        context.drawImage(image,
            (image.naturalWidth - w / scale) * x, (image.naturalHeight - h / scale) * y,
            w / scale, h / scale, right ? left + gap : 0, bottom ? row + gap : 0, w, h);
    }
    return true;
}

// These are visual landmarks, not a second copy of the website. Read only
// visible geometry and already decoded photos from the isolated editor frame.
// No HTML, image URLs, pixels or private page text leave the editor.
function paint(tile, block) {
    const box = block.getBoundingClientRect();
    if (!box.width || !box.height) return;
    const context = tile.getContext('2d');
    if (!context) return;
    context.resetTransform();
    context.fillStyle = '#fff';
    context.fillRect(0, 0, tile.width, tile.height);
    if (paintPhotos(context, block)) {
        tile.hidden = false;
        return;
    }
    const view = block.ownerDocument.defaultView;
    const style = node => view.getComputedStyle(node);
    const scale = tile.width / box.width;
    const height = tile.height / scale;
    const offset = Math.max(0, (height - box.height) / 2);
    context.setTransform(scale, 0, 0, scale, 0, 0);
    for (const node of [block.ownerDocument.body, block.parentElement, block]) {
        context.fillStyle = style(node).backgroundColor;
        context.fillRect(0, 0, box.width, height);
    }
    context.translate(-box.left, offset - box.top);
    const range = block.ownerDocument.createRange();

    function visit(node) {
        const rect = node.getBoundingClientRect();
        const css = style(node);
        if (css.display !== 'contents' && (!rect.width || !rect.height || rect.top >= box.top + height)) return;
        if (css.visibility !== 'visible' || css.opacity === '0') return;
        if (node !== block) {
            context.fillStyle = css.backgroundColor;
            context.fillRect(rect.x, rect.y, rect.width, rect.height);
        }
        for (const child of node.childNodes) {
            if (child.nodeType === Node.ELEMENT_NODE) visit(child);
            if (child.nodeType !== Node.TEXT_NODE || !child.textContent.trim()) continue;
            // Represent each line by its actual measure. Emphasize headings
            // without trying to make a paragraph legible at thumbnail scale.
            range.selectNodeContents(child);
            const strong = parseInt(css.fontWeight, 10) >= 600 || node.closest('h1,h2,h3');
            context.fillStyle = css.color;
            context.globalAlpha = strong ? .94 : .55;
            for (const line of range.getClientRects()) {
                const thickness = Math.max(2 / scale, line.height * (strong ? .66 : .42));
                context.fillRect(line.x, line.y + (line.height - thickness) / 2, line.width, thickness);
            }
            context.globalAlpha = 1;
        }
    }
    visit(block);
    tile.hidden = false;
}

// Watch just the rows in the open drawer. A new render invalidates every
// source position, including while the old frame is still visible after a move.
export function layerPreviews({list, stage, previewDocument}) {
    const visible = new Set();
    const near = new IntersectionObserver(entries => {
        for (const {target, isIntersecting} of entries) {
            const tile = target.querySelector('canvas');
            if (isIntersecting && list.contains(target)) visible.add(tile);
            else visible.delete(tile);
        }
        schedule();
    }, {root: list.closest('.visual-layers'), rootMargin: '100px'});
    const size = new ResizeObserver(schedule);
    const state = new MutationObserver(refresh);
    let doc, task;

    function schedule() {
        cancelAnimationFrame(task);
        task = requestAnimationFrame(() => {
            if (!doc || doc !== previewDocument()) return;
            for (const tile of visible) {
                const source = doc.querySelector('[data-canvas-block="' + tile.dataset.layerPreview + '"]');
                if (source) paint(tile, source);
            }
        });
    }

    function refresh() {
        size.disconnect();
        doc?.removeEventListener('load', schedule, true);
        doc = previewDocument();
        for (const tile of list.querySelectorAll('canvas')) tile.hidden = true;
        if (!doc) return;
        size.observe(doc.querySelector('main'));
        doc.addEventListener('load', schedule, true);
        schedule();
    }

    function clear() {
        state.disconnect();
        near.disconnect();
        size.disconnect();
        visible.clear();
        doc?.removeEventListener('load', schedule, true);
        doc = null;
        cancelAnimationFrame(task);
    }

    function show() {
        clear();
        for (const tile of list.querySelectorAll('canvas')) near.observe(tile.parentElement);
        state.observe(stage, {attributes: true, attributeFilter: ['aria-busy']});
        refresh();
    }

    return {show, clear};
}
