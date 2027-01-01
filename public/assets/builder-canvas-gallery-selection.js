// In a scriptless preview some engines suppress even parent-installed
// listeners inside the frame. Native focus still identifies the exact photo.
// Keep these shortcuts out of the tab order. The inspector owns keyboard use.
export function connectGallerySelection(frame, reveal) {
    const doc = frame.contentDocument;
    const cards = doc.querySelectorAll('[data-canvas-block] .gallery-card');
    if (!cards.length) return;
    const targets = new WeakSet();
    function register(node) {
        if (!node.matches?.('img, .canvas-image-note, .gallery-caption')
            || node.closest('[inert], button, form, a, summary') || node.hasAttribute('tabindex')) return;
        node.tabIndex = -1;
        node.style.cursor = 'pointer';
        targets.add(node);
    }

    // Decoding and recovery can add or replace an image *after* frame load.
    const changes = new MutationObserver(records => {
        for (const record of records) record.addedNodes.forEach(register);
    });
    for (const card of cards) {
        card.querySelectorAll('img, .canvas-image-note, .gallery-caption').forEach(register);
        changes.observe(card, {childList: true, subtree: true});
    }

    let pending;
    let previous;
    function check() {
        if (document.hidden || !frame.isConnected || frame.contentDocument !== doc || document.activeElement !== frame) return;
        const target = doc.activeElement;
        if (target !== previous && targets.has(target) && target.isConnected && doc.getSelection()?.isCollapsed) {
            reveal(target);
        }
        previous = target;
        // A press on empty space can enter the frame before the next photo
        // gets focus. Stop as soon as focus returns to the parent.
        if (document.activeElement === frame) pending = setTimeout(check, 100);
    }

    function enter() {
        clearTimeout(pending);
        previous = null;
        // The frame acquires focus before the element inside it.
        pending = setTimeout(check, 0);
    }
    window.addEventListener('blur', enter);
    frame.addEventListener('canvas-dispose', () => {
        window.removeEventListener('blur', enter);
        clearTimeout(pending);
        changes.disconnect();
    }, {once: true});
}
