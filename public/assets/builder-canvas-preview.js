// Both surfaces read a snapshot of the same page form. No revision, tracking
// request, or third-party connection is needed to see changes before saving.
export function createRenderer(form, payload) {
    const service = form.dataset.serviceId;
    if (!/^[1-9]\d*$/.test(service)) throw new Error('Missing website');
    const field = name => form.elements.namedItem(name);

    return async function render(signal, {view = 'blocks', blocks = payload.value, header = null, footer = null, styles = null} = {}) {
        const body = new URLSearchParams({
            _csrf: field('_csrf').value,
            page_id: form.dataset.pageId,
            title: field('title').value,
            accent_color: field('accent_color').value,
            block_stack_json: blocks,
        });
        if (view !== 'blocks') {
            body.set('view', view);
            if (header) body.set('header', JSON.stringify(header));
            if (footer) body.set('footer', JSON.stringify(footer));
            if (styles) body.set('styles', JSON.stringify(styles));
            body.set('path', field('slug').value);
            body.set('menu', field('access_visibility')?.value === 'members' ? 'members'
                : form.querySelector('#builder-page-hide-navigation').checked ? 'hidden' : 'visible');
        }

        const response = await fetch('/services/' + service + '/builder/canvas', {
            method: 'POST', mode: 'same-origin', credentials: 'same-origin', redirect: 'error',
            headers: {Accept: 'application/json'}, cache: 'no-store', signal, body,
        });
        if (response.status === 403 || response.status === 404) {
            return {issue: 'Check your session and website access before continuing.'};
        }
        if (response.status === 413) {
            return {issue: 'Shorten this page to preview it. Your edits are still here.'};
        }
        const result = await response.json();
        if (response.status === 422) {
            return {issue: typeof result.message === 'string' ? result.message : 'Check your block settings to preview this page.'};
        }
        if (!response.ok || typeof result.html !== 'string') throw new Error('Preview unavailable');
        return {html: result.html};
    };
}

export function previewFrame(title) {
    const frame = document.createElement('iframe');
    frame.title = title;
    // No scripts, form submissions, popups or top-level navigation. The
    // parent needs DOM access to select a block and restore scroll.
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.setAttribute('referrerpolicy', 'no-referrer');
    return frame;
}

export function fitPreview(preview, size) {
    preview.style.maxWidth = size === 'fit' ? 'none' : size + 'px';
    const available = preview.clientWidth;
    if (!available) return '';
    const width = size === 'fit' ? Math.max(320, available) : Number(size);
    const scale = Math.min(1, available / width);
    const height = Math.floor(preview.clientHeight / scale);
    preview.style.setProperty('--frame-width', width + 'px');
    preview.style.setProperty('--frame-height', height + 'px');
    preview.style.setProperty('--frame-scale', String(scale));
    return width + ' px';
}

export function localImages(doc, frame = null) {
    // In a scriptless srcdoc, Firefox may report a blocked lazy photo as
    // incomplete even after frame load, without delivering another error event.
    // Check only visible editor images. Never retry a request or change its URL.
    const Observer = frame && doc.defaultView?.IntersectionObserver;
    const visible = Observer && new Observer(entries => {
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
    if (visible) frame.addEventListener('canvas-dispose', () => visible.disconnect(), {once: true});

    // The preview policy permits local images only. Keep the editing
    // target usable even when a link is external or a local file is gone.
    for (const image of Array.from(doc.images)) {
        const unavailable = message => {
            const note = doc.createElement('span');
            note.className = 'canvas-image-note';
            note.textContent = message;
            image.replaceWith(note);
        };
        if (new URL(image.src, location.href).origin !== location.origin) {
            unavailable('External image hidden in this preview');
        } else if (image.complete && !image.naturalWidth) {
            unavailable('Image unavailable');
        } else {
            image.addEventListener('error', () => unavailable('Image unavailable'), {once: true});
            if (image.loading === 'lazy' && !image.complete && typeof image.decode === 'function') visible?.observe(image);
        }
    }
}

export function makeReadOnly(doc) {
    localImages(doc);
    doc.querySelectorAll('form, input, textarea, button, select').forEach(control => {
        control.removeAttribute('action');
        control.inert = true;
    });
    doc.querySelectorAll('a').forEach(link => {
        link.removeAttribute('href');
        link.removeAttribute('target');
    });
}
