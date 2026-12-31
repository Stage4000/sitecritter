// Some engines do not deliver even parent-installed listeners in a
// scriptless preview. Keep the sandbox and all input controls in the parent.
export function canEditPreview(doc) {
    let received = false;
    doc.addEventListener('canvas-probe', () => { received = true; }, {once: true});
    doc.dispatchEvent(new Event('canvas-probe'));
    return received;
}

export function previewControls({preview, choose, edit, photo, write}) {
    const bar = document.createElement('div');
    bar.className = 'visual-preview-controls';
    bar.setAttribute('role', 'group');
    bar.setAttribute('aria-label', 'Block preview controls');
    bar.hidden = true;

    function button(name, action) {
        const el = document.createElement('button');
        el.type = 'button';
        el.setAttribute('aria-label', name);
        el.title = name;
        el.addEventListener('click', action);
        bar.append(el);
        return el;
    }

    const previous = button('Previous block', () => step(-1));
    const current = button('Edit block', edit);
    const image = button('Photo settings', photo);
    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icon.setAttribute('aria-hidden', 'true');
    icon.setAttribute('width', '20');
    icon.setAttribute('height', '20');
    icon.setAttribute('viewBox', '0 0 24 24');
    const outline = document.createElementNS(icon.namespaceURI, 'path');
    outline.setAttribute('fill', 'none');
    outline.setAttribute('stroke', 'currentColor');
    outline.setAttribute('stroke-width', '1.8');
    outline.setAttribute('stroke-linejoin', 'round');
    outline.setAttribute('d', 'M3 4h18v16H3z M3 17l6-6 5 5 3-3 4 4 M17 9a1.5 1.5 0 1 1-3 0 1.5 1.5 0 1 1 3 0');
    icon.append(outline);
    image.append(icon);

    // Keep the full name on the button when the preview column only fits icons.
    const pencil = icon.cloneNode(true);
    pencil.classList.add('visual-preview-pencil');
    pencil.querySelector('path').setAttribute('d', 'M4 16 16 4a2.8 2.8 0 0 1 4 4L8 20l-5 1z M14 6l4 4');
    current.append(pencil);
    const text = button('Choose text to edit', write);
    text.setAttribute('aria-haspopup', 'dialog');
    const type = icon.cloneNode(true);
    type.querySelector('path').setAttribute('d', 'M3 8V5h13v3M9.5 5v14M6 19h7M14 13v-2h8v2M18 11v8m-2 0h4');
    text.append(type);
    const next = button('Next block', () => step(1));
    const position = document.createElement('span');
    const label = document.createElement('strong');
    current.append(position, label);
    preview.after(bar);

    function step(delta) {
        const wasFocused = document.activeElement;
        choose(delta);
        // Keep keyboard focus usable when the last step disables its button.
        if (bar.contains(wasFocused) && wasFocused.disabled) current.focus();
    }

    function show(index, blocks, hasPhoto, hasText) {
        const block = blocks[index];
        bar.hidden = !block;
        if (!block) return;
        image.hidden = !hasPhoto;
        text.hidden = !hasText;
        previous.disabled = index === 0;
        next.disabled = index === blocks.length - 1;
        position.textContent = (index + 1) + ' / ' + blocks.length;
        label.textContent = 'Edit ' + block.type;
        const name = label.textContent + ' in settings, block ' + (index + 1) + ' of ' + blocks.length;
        current.setAttribute('aria-label', name);
        current.title = name;
    }

    return {show, hide() { bar.hidden = true; }};
}

// Run after localImages has removed external and already broken images.
// Read-only previews share the same renderer without this editor behavior.
export function watchLazyImages(doc, frame) {
    // In a scriptless srcdoc, Firefox may report a blocked lazy photo as
    // incomplete even after frame load, without delivering another error event.
    // Check only visible editor images. Never retry a request or change its URL.
    const Observer = doc.defaultView?.IntersectionObserver;
    if (!Observer) return;
    const visible = new Observer(entries => {
        for (const {target, isIntersecting} of entries) {
            if (!isIntersecting) continue;
            visible.unobserve(target);
            if (!target.isConnected || target.complete) continue;
            target.decode().catch(error => {
                if (error.name === 'EncodingError' && frame.isConnected && frame.contentDocument === doc
                    && target.isConnected && !target.naturalWidth) {
                    // The browser may still display its native alternative text.
                    // Keep it and the original image target, alongside the hint.
                    const hint = doc.createElement('span');
                    hint.className = 'canvas-image-note canvas-image-hint';
                    hint.textContent = 'Image unavailable in this preview';
                    target.after(hint);
                    const clear = () => hint.remove();
                    target.addEventListener('load', clear, {once: true});
                    target.addEventListener('error', clear, {once: true});
                }
            });
        }
    });
    frame.addEventListener('canvas-dispose', () => visible.disconnect(), {once: true});
    for (const image of doc.images) {
        if (image.loading === 'lazy' && !image.complete && typeof image.decode === 'function') visible.observe(image);
    }
}
