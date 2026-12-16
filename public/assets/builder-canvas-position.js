// Measure inside the unsaved preview. Spacing on the visitor page is never
// increased to accommodate an editor control. Full-bleed photos can use the
// space normally occupied by section padding.
export function clearance(section, edge) {
    if (!section) return 0;
    const view = section.ownerDocument.defaultView;
    let available = parseFloat(view.getComputedStyle(section)['padding' + edge]);
    const box = section.getBoundingClientRect();
    for (const image of section.querySelectorAll('img, .canvas-image-note')) {
        const photo = image.getBoundingClientRect();
        if (!photo.height) continue;
        const distance = edge === 'Top' ? photo.top - box.top : box.bottom - photo.bottom;
        available = Math.min(available, distance);
    }
    return Math.max(0, available);
}

export const insertStyles = `
    main > [data-selected] { margin-bottom: var(--insert-gap, 0px) }
    [data-visual-add] {
        position: absolute; z-index: 10; margin: 0; padding: 0;
        color: #fff; background: #bb1834; border: 3px solid white;
        box-shadow: 0 2px 8px #24162035; cursor: pointer;
        font: 400 27px/1 system-ui; border-radius: 50%;
        width: 44px; height: 44px; left: 50%;
        transform-origin: top center;
        transform: translateX(-50%) scale(var(--insert-scale, 1));
    }
    [data-visual-add]:hover { background: #86122a }
    [data-visual-add][hidden] { display: none }
`;

export function createInsertButton(frame, add) {
    const doc = frame.contentDocument;
    const button = doc.createElement('button');
    button.type = 'button';
    button.textContent = '+';
    button.title = 'Add block here';
    button.setAttribute('aria-label', 'Add block after');
    button.dataset.visualAdd = '';
    button.tabIndex = -1;
    button.hidden = true;
    doc.body.append(button);

    // Always reserve a 44px physical target, even on a scaled desktop canvas.
    // Borrow empty padding on either side before adding any editor-only space.
    function align() {
        const target = doc.querySelector('[data-selected]');
        button.hidden = !target || add.disabled;
        if (button.hidden) return;
        const scale = frame.getBoundingClientRect().width / frame.clientWidth || 1;
        // Include room for tight display type extending beyond its line box.
        const needed = 32 / scale;
        const shift = Math.max(0, needed - clearance(target, 'Bottom'));
        const gap = Math.max(0, shift + needed - clearance(target.nextElementSibling, 'Top'));
        target.style.setProperty('--insert-gap', gap + 'px');
        button.style.top = target.getBoundingClientRect().bottom + frame.contentWindow.scrollY + shift - 22 / scale + 'px';
        button.style.setProperty('--insert-scale', 1 / scale);
    }
    const observer = new ResizeObserver(align);
    observer.observe(doc.body);
    observer.observe(frame);
    observer.observe(frame.parentElement);
    frame.addEventListener('canvas-dispose', () => observer.disconnect(), {once: true});
    return {button, align};
}
