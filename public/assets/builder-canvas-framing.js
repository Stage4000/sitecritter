import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';
import {placementImage} from './builder-canvas-image-placements.js?v=2';
import {focusControl} from './builder-canvas-photos.js?v=7';

// Keep the actual image box, including the layout's fit, mask and default
// position. Scale the whole viewport only after the browser has laid it out.
function framePhoto({frame, doc, image, viewport}) {
    const view = doc.defaultView;
    const rect = image.getBoundingClientRect();
    if (!rect.width || !rect.height || !viewport.clientWidth || !viewport.clientHeight) return false;
    view.scrollBy({top: rect.top - (view.innerHeight - rect.height) / 2, behavior: 'instant'});
    const {top, right, bottom, left, width, height} = image.getBoundingClientRect();
    const scale = Math.min(viewport.clientWidth / width, viewport.clientHeight / height, 2);
    const x = (viewport.clientWidth - width * scale) / 2 - left * scale;
    const y = (viewport.clientHeight - height * scale) / 2 - top * scale;
    frame.style.clipPath = 'inset(' + [top, view.innerWidth - right, view.innerHeight - bottom, left]
        .map(edge => Math.max(0, edge) + 'px').join(' ') + ')';
    frame.style.transform = 'translate(' + x + 'px,' + y + 'px) scale(' + scale + ')';
    return true;
}

// With object-fit: cover the spare space moves in proportion to the focus.
// Only draw a guide when the browser exposes that position as percentages.
function cropArea(image) {
    const css = image.ownerDocument.defaultView.getComputedStyle(image);
    const ratio = (parseFloat(css.width) / parseFloat(css.height)) / (image.naturalWidth / image.naturalHeight);
    const circle = css.borderRadius === '50%';
    if (!Number.isFinite(ratio) || ratio <= 0) return;
    if (css.objectFit !== 'cover' || (!circle && Math.abs(ratio - 1) < .001)) {
        if (['contain', 'fill', 'cover', 'scale-down'].includes(css.objectFit)) return null;
        return;
    }
    const position = css.objectPosition.split(' ');
    if (position.length !== 2 || !position.every(v => /^\d+(?:\.\d+)?%$/.test(v))) return;
    const [x, y] = position.map(parseFloat);
    const width = Math.min(1, ratio), height = Math.min(1, 1 / ratio);
    return {left: x * (1 - width) + '%', top: y * (1 - height) + '%',
        width: width * 100 + '%', height: height * 100 + '%', borderRadius: circle ? '50%' : ''};
}

export function compareCrops({panel, row, src, render, blocks, signal, initial, inspect, stale, accept}) {
    const modal = panel.querySelector('[data-images-framing-dialog]').content.firstElementChild.cloneNode(true);
    const find = key => modal.querySelector('[data-framing-' + key + ']');
    const opener = panel.querySelector('[data-images-framing]');
    const viewports = [...modal.querySelectorAll('[data-framing-size]')];
    const use = find('use');
    const status = find('status');
    const retry = find('retry');
    let point = initial;
    let views = [];
    let request;
    let timer;
    const outline = document.createElement('span');
    outline.className = 'framing-guide';
    outline.hidden = true;
    const resize = new ResizeObserver(() => {
        views.forEach(framePhoto);
        drawGuide();
    });

    function drawGuide() {
        outline.hidden = true;
        for (const {image, viewport} of views) {
            const figure = viewport.parentElement;
            const button = figure.querySelector('[data-framing-guide]');
            const area = cropArea(image);
            const label = figure.querySelector('[data-framing-fit]');
            const fit = area === null ? 'Full photo' : '';
            if (label.textContent !== fit) label.textContent = fit;
            if (button.hidden !== !area) button.hidden = !area;
            if (area && button.getAttribute('aria-pressed') === 'true') {
                Object.assign(outline.style, area);
                outline.hidden = false;
            }
        }
    }
    for (const button of modal.querySelectorAll('[data-framing-guide]')) {
        button.onclick = () => {
            const show = button.getAttribute('aria-pressed') !== 'true';
            for (const other of modal.querySelectorAll('[data-framing-guide]')) {
                other.setAttribute('aria-pressed', String(other === button && show));
            }
            drawGuide();
        };
    }

    function stop() {
        clearTimeout(timer);
        request?.abort();
        resize.disconnect();
        views = [];
        outline.hidden = true;
        for (const viewport of viewports) {
            viewport.replaceChildren();
            viewport.parentElement.querySelector('[data-framing-guide]').hidden = true;
            viewport.parentElement.querySelector('[data-framing-fit]').textContent = '';
        }
        use.disabled = true;
        delete modal.dataset.ready;
    }

    function close() {
        stop();
        signal.removeEventListener('abort', close);
        modal.close();
        modal.remove();
        if (!signal.aborted) opener.focus({preventScroll: true});
    }

    function failed(issue = '') {
        stop();
        status.textContent = issue || 'We couldn’t verify both previews. Try again.';
        retry.hidden = Boolean(stale());
    }

    function preview(value) {
        for (const {image} of views) {
            image.style.objectPosition = value ? value[0] + '% ' + value[1] + '%' : '';
        }
        drawGuide();
    }

    function changed(value) {
        point = value;
        use.disabled = !views.length || String(point) === String(initial);
    }

    async function measure(viewport, response, signal) {
        const width = Number(viewport.dataset.framingSize);
        const result = await loadBlockFrame({
            render: async () => response, blocks, signal, inspect, viewport, title: 'Photo at ' + width + ' px',
        });
        if (!result?.details || signal.aborted) return;
        const {frame, doc} = result;
        const image = placementImage(doc, row);
        if (!image || image.src !== new URL(src, location.href).href) return;
        frame.inert = true;
        frame.width = width;
        frame.height = width === 390 ? 844 : 900;
        frame.hidden = false;
        image.loading = 'eager';
        await result.photos.decode(image);
        if (signal.aborted || !image.naturalWidth || !image.isConnected) return;
        return {image, viewport, doc, frame};
    }

    async function load() {
        stop();
        retry.hidden = true;
        const conflict = stale();
        if (conflict) return failed(conflict);
        status.textContent = 'Preparing both views…';
        request = new AbortController();
        const {signal} = request;
        timer = setTimeout(() => failed('The preview took too long. Try again.'), 15000);
        try {
            // Fetch one snapshot. Moving the focus point never requests a render.
            const response = await render(signal, {view: 'editor', blocks});
            if (signal.aborted) return;
            const issue = stale() || response.issue;
            if (issue) return failed(issue);
            const measured = await Promise.all(viewports.map(viewport => measure(viewport, response, signal)));
            if (signal.aborted) return;
            const problem = stale();
            if (problem || measured.some(view => !view || !framePhoto(view))) return failed(problem);
            clearTimeout(timer);
            views = measured;
            for (const view of views) {
                resize.observe(view.viewport);
                resize.observe(view.doc.body);
                resize.observe(view.image);
            }
            modal.dataset.ready = '';
            preview(point);
            changed(point);
            status.textContent = views.every(view => cropArea(view.image) === null)
                ? 'Both views show the full photo. Focus will apply if you choose a layout that crops it.'
                : 'Focus applies to this use of the photo only.';
        } catch {
            if (!signal.aborted) failed(stale());
        }
    }

    find('name').textContent = row.source + ' · ' + row.name;
    find('source').append(focusControl(src, initial, changed, preview));
    find('source').querySelector('.photo-surface').prepend(outline);
    find('close').onclick = find('cancel').onclick = close;
    retry.onclick = load;
    use.onclick = () => {
        if (use.disabled || views.length !== viewports.length) return;
        const issue = stale();
        if (issue) return failed(issue);
        accept(point);
        close();
    };
    modal.addEventListener('cancel', event => {
        event.preventDefault();
        event.stopPropagation();
        close();
    });
    signal.addEventListener('abort', close, {once: true});
    panel.append(modal);
    modal.showModal();
    load();
}
