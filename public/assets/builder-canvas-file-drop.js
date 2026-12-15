// Native file drags are different from the editor's pointer-driven block
// moves. Only a drop supplies bytes. No request starts without confirmation.
export const dropStyles = [
    '[data-image-drop] { outline: 3px dashed #b51b34 !important; outline-offset: -4px !important; }',
    '[data-image-drop-hint] { position:fixed; z-index:2147483647; inset:auto 0 10px; margin:auto; padding:9px 16px;',
    'width:fit-content; max-width:95%; border-radius:12px; background:#911a2b; color:white; text-align:center;',
    'font:600 15px/1.4 system-ui; pointer-events:none; box-shadow:0 0 0 2px white; }',
].join('\n');

export function bindFileDrop(root, identify, receive, signal) {
    let marked, hint;
    function clear() {
        marked?.removeAttribute('data-image-drop');
        hint?.remove();
        marked = hint = null;
    }
    function drag(event) {
        if (event.defaultPrevented || !event.dataTransfer?.types.includes('Files')) return;
        // Even a miss must not make the browser leave a draft to open the file.
        event.preventDefault();
        const target = event.target.closest ? identify(event.target) : null;
        if (event.type === 'drop') {
            clear();
            if (target && event.dataTransfer.files.length) receive(target, Array.from(event.dataTransfer.files));
            return;
        }
        event.dataTransfer.dropEffect = target ? 'copy' : 'none';
        if (marked === target?.element) return;
        clear();
        if (!target) return;
        marked = target.element;
        marked.setAttribute('data-image-drop', '');
        if (target.message) {
            hint = marked.ownerDocument.createElement('div');
            hint.dataset.imageDropHint = '';
            hint.textContent = target.message;
            marked.ownerDocument.body.append(hint);
        }
    }
    root.addEventListener('dragover', drag, {signal});
    root.addEventListener('drop', drag, {signal});
    root.addEventListener('dragleave', event => {
        if (!event.relatedTarget || !marked?.contains(event.relatedTarget)) clear();
    }, {signal});
    root.addEventListener('dragend', clear, {signal});
    signal?.addEventListener('abort', clear, {once: true});
}

export function canvasFileTarget(target, blocks) {
    const block = target.closest('[data-canvas-block]');
    if (!block || target.closest('[data-canvas-text], [data-canvas-action], [data-canvas-move]')) return null;
    const index = Number(block.dataset.canvasBlock);
    const kind = blocks[index]?.kind;
    if (kind === 'content' || kind === 'hero') {
        return {index, element: block.querySelector('.hero-image') || block, message: 'Drop to choose an image for this block'};
    }
    if (kind === 'cards' || kind === 'testimonials') {
        // Incomplete entries may be omitted by the renderer. Only trust the
        // marker that already maps this rendered item to its settings.
        const entry = target.closest('.builder-entry');
        const item = entry?.querySelector('[data-canvas-entry]')?.dataset.canvasEntry;
        if (!item || !/^\d+$/.test(item)) return null;
        return {index, item, element: entry.querySelector('img') || entry, message: 'Drop to choose an image for this item'};
    }
    if (kind !== 'gallery') return null;
    const tile = target.closest('.gallery-card');
    const photos = [...block.querySelectorAll('.gallery-card')];
    if (!tile && photos.length >= 12) return null;
    return tile
        ? {index, photo: photos.indexOf(tile), element: tile, message: 'Drop to replace this photo'}
        : {index, element: block, message: 'Drop to add a gallery photo'};
}
