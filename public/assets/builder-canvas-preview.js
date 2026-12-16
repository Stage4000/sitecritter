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

export function localImages(doc) {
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

// The preview is a second modal. Closing it restores the same inspector,
// block selection and scroll position, even after a failed or cancelled load.
export function connectPagePreview({dialog, render, signal, prepare, publish, device}) {
    const review = dialog.querySelector('[data-page-review]');
    const viewport = review.querySelector('.visual-preview');
    const note = review.querySelector('[data-review-note]');
    const state = review.querySelector('[data-review-state]');
    const retry = review.querySelector('[data-review-retry]');
    const back = review.querySelector('[data-review-back]');
    const widths = review.querySelectorAll('[data-review-size]');
    const label = review.querySelector('[data-review-width]');
    const next = review.querySelector('[data-review-next]');
    const observer = new ResizeObserver(resize);
    let size = 'fit';
    let current;

    function resize() {
        if (review.open) label.textContent = fitPreview(viewport, size);
    }

    function stop() {
        current?.abort();
        current = null;
        viewport.replaceChildren();
        next.hidden = true;
    }

    function close() {
        stop();
        observer.disconnect();
        review.close();
        if (signal.aborted) return;
        // Rotation may move the preview command from the header to the rail.
        const buttons = Array.from(dialog.querySelectorAll('[data-canvas-review]'));
        buttons.find(button => button.getClientRects().length)?.focus({preventScroll: true});
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    }

    function fail(message, canRetry = true) {
        stop();
        viewport.setAttribute('aria-busy', 'false');
        state.textContent = message;
        retry.hidden = !canRetry;
    }

    function display(html, request) {
        const frame = previewFrame('Full page preview');
        frame.style.visibility = 'hidden';
        frame.addEventListener('load', () => {
            if (current !== request) return;
            const doc = frame.contentDocument;
            if (!doc?.querySelector('main') || doc.querySelector('[data-canvas-block]')) {
                fail('Page preview unavailable. Return to the editor or try again.');
                return;
            }
            makeReadOnly(doc);
            doc.addEventListener('keydown', shortcuts);
            frame.style.visibility = '';
            viewport.setAttribute('aria-busy', 'false');
            note.hidden = true;
            next.hidden = false;
        }, {once: true});
        frame.srcdoc = html;
        viewport.replaceChildren(frame);
    }

    async function load() {
        stop();
        const request = new AbortController();
        current = request;
        const timeout = setTimeout(() => request.abort(), 12000);
        note.hidden = false;
        viewport.setAttribute('aria-busy', 'true');
        state.textContent = 'Preparing page preview…';
        if (retry === document.activeElement) back.focus();
        retry.hidden = true;
        try {
            const {issue, html} = await render(request.signal, {view: 'page'});
            if (current !== request) return;
            if (issue) fail(issue, false);
            else display(html, request);
        } catch {
            if (current === request) fail('Couldn’t load the page. Your edits are still in the editor.');
        } finally {
            clearTimeout(timeout);
        }
    }

    function choose(width) {
        size = width;
        widths.forEach(control => control.setAttribute('aria-pressed', String(control.dataset.reviewSize === size)));
        resize();
    }

    dialog.querySelectorAll('[data-canvas-review]').forEach(button => button.addEventListener('click', () => {
        prepare();
        review.querySelector('[data-review-title]').textContent = dialog.querySelector('[data-canvas-page]').textContent;
        review.showModal();
        back.focus();
        // Respect the width explicitly chosen for the canvas. Preview-only
        // switches never change the author's working layout.
        choose(device() || 'fit');
        observer.observe(viewport);
        load();
    }));
    widths.forEach(button => button.addEventListener('click', () => choose(button.dataset.reviewSize)));
    review.addEventListener('keydown', shortcuts);
    review.addEventListener('cancel', event => {
        event.preventDefault();
        event.stopPropagation();
        close();
    });
    next.addEventListener('click', () => {
        close();
        publish();
    });
    back.addEventListener('click', close);
    retry.addEventListener('click', load);
    signal.addEventListener('abort', close, {once: true});
}
