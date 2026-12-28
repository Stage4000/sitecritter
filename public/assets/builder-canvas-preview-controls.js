// Some engines do not deliver even parent-installed listeners in a
// scriptless preview. Keep the sandbox and route edits through the inspector.
export function canEditPreview(doc) {
    let received = false;
    doc.addEventListener('canvas-probe', () => { received = true; }, {once: true});
    doc.dispatchEvent(new Event('canvas-probe'));
    return received;
}

export function previewControls({preview, choose, edit}) {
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

    function show(index, blocks) {
        const block = blocks[index];
        bar.hidden = !block;
        if (!block) return;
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
