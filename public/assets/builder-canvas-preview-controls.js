// Some engines do not deliver even parent-installed listeners in a
// scriptless preview. Keep the sandbox and all input controls in the parent.
export function canEditPreview(doc) {
    let received = false;
    doc.addEventListener('canvas-probe', () => { received = true; }, {once: true});
    doc.dispatchEvent(new Event('canvas-probe'));
    return received;
}

// A scriptless frame can withhold click events, yet still move native focus
// to the exact text or photo under the pointer. These are inspector shortcuts,
// never inputs or extra Tab stops. Keep the external controls available too.
export function protectedSelection(frame, reveal) {
    const doc = frame.contentDocument;
    const targets = new WeakSet();
    const content = [
        'h1', 'h2', '.builder-block-copy > .lead', '.builder-block-copy > .content-copy',
        '.builder-entry h3', '.builder-entry .content-copy', '.builder-entry blockquote p',
        '.builder-entry figcaption strong', '.builder-entry figcaption span',
        '.builder-fact-list strong', '.builder-fact-list span', '.builder-faq-entries .content-copy',
        '.builder-price-card h3', '.builder-price-card .content-copy', '.builder-price-value',
        '.builder-price-unit', '.builder-price-badge', 'img', '.gallery-caption', '.canvas-image-note',
    ];
    const selector = ':is(' + content.join(',') + ')';
    function register(target) {
        if (!target.matches?.(selector) || !target.closest('[data-canvas-block]')
            || target.closest('form, button, a, summary, [inert]') || target.hasAttribute('tabindex')) return;
        target.tabIndex = -1;
        target.setAttribute('data-canvas-pick', '');
        targets.add(target);
    }
    doc.querySelectorAll('[data-canvas-block] ' + selector).forEach(register);
    // A decoded image or an error note can replace a gallery target after
    // this frame is displayed. Register it in the same parent-owned selection
    // loop instead of installing a second, competing gallery focus handler.
    const changes = new MutationObserver(records => {
        for (const record of records) for (const node of record.addedNodes) {
            register(node);
            node.querySelectorAll?.(selector).forEach(register);
        }
    });
    for (const block of doc.querySelectorAll('[data-canvas-block]')) {
        changes.observe(block, {childList: true, subtree: true});
    }
    frame.addEventListener('canvas-dispose', () => changes.disconnect(), {once: true});
    let previous;
    return () => {
        const target = document.activeElement === frame && doc.activeElement;
        if (target === previous) return;
        previous = target;
        if (!targets.has(target) || !target.isConnected || !doc.getSelection()?.isCollapsed) return;
        reveal(frame, target);
        if (document.activeElement !== frame) previous = null;
    };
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
