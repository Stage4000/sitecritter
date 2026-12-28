// Some engines do not deliver even parent-installed listeners in a
// scriptless preview. Keep the sandbox and route edits through the inspector.
export function canEditPreview(doc) {
    let received = false;
    doc.addEventListener('canvas-probe', () => { received = true; }, {once: true});
    doc.dispatchEvent(new Event('canvas-probe'));
    return received;
}

export function previewControls({preview, choose, edit, photo}) {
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

    function show(index, blocks, hasPhoto) {
        const block = blocks[index];
        bar.hidden = !block;
        if (!block) return;
        image.hidden = !hasPhoto;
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
