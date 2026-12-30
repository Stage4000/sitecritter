import {makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// Use the last accepted editor response, never a serialization of the live
// editing DOM. The sandbox has no scripts or controls. Its gaps and the
// numbered rows outside it share source indices, including missing sections.
export function placementPreview({panel, source, blocks, entry, photos, signal, current, ready, fail}) {
    const scroll = panel.querySelector('.place-scroll');
    const paper = panel.querySelector('.place-paper');
    const frame = previewFrame('Current draft');
    const spaces = [];
    const markers = [];
    const widths = panel.querySelectorAll('[data-place-size]');
    let size = 1200;
    let height = 0;
    let scale;
    let selected;
    let centers = [];
    let body;
    frame.inert = true;
    frame.tabIndex = -1;
    frame.hidden = true;
    const resize = new ResizeObserver(() => measure(false));
    const timer = setTimeout(() => fail('The page took too long to load. Go back to blocks and try again.'), 10000);
    signal.addEventListener('abort', () => {
        clearTimeout(timer);
        resize.disconnect();
        frame.dispatchEvent(new Event('canvas-dispose'));
    }, {once: true});

    function mark(index, reveal) {
        if (!markers[index]) return;
        selected?.removeAttribute('data-current');
        selected = markers[index];
        selected.dataset.current = '';
        if (reveal) scroll.scrollTop = paper.offsetTop + centers[index] - scroll.clientHeight / 2;
    }

    // Size the sheet to its contents so a touch swipe and a mouse wheel
    // scroll the same surface. Keep targets in editor pixels at every zoom.
    function measure(reveal) {
        if (!body || !paper.clientWidth || signal.aborted) return;
        const next = paper.clientWidth / size;
        if (scale !== next) {
            scale = next;
            frame.style.width = size + 'px';
            frame.style.transform = 'scale(' + scale + ')';
            body.style.setProperty('--place-unit', (1 / scale) + 'px');
        }
        const gap = Math.ceil(markers[0].offsetHeight / scale) + 'px';
        if (body.style.getPropertyValue('--place-gap') !== gap) body.style.setProperty('--place-gap', gap);
        const total = Math.ceil(body.getBoundingClientRect().height);
        if (total !== height) {
            height = total;
            frame.style.height = total + 'px';
        }
        paper.style.height = Math.ceil(height * scale) + 'px';
        centers = spaces.map(space => {
            const box = space.getBoundingClientRect();
            return (box.top + box.height / 2) * scale;
        });
        for (const [index, marker] of markers.entries()) marker.style.top = centers[index] + 'px';
        mark(current(), reveal);
    }

    for (const button of widths) {
        button.addEventListener('click', () => {
            size = Number(button.dataset.placeSize);
            for (const other of widths) other.setAttribute('aria-pressed', String(button === other));
            paper.style.maxWidth = size === 390 ? '390px' : '';
            measure(true);
        });
    }

    frame.addEventListener('load', () => {
        clearTimeout(timer);
        const doc = frame.contentDocument;
        const main = doc?.querySelector('body > main');
        const unavailable = 'Reopen the editor to refresh the page preview.';
        if (!main || doc.querySelector('script, form')) return fail(unavailable);
        const sections = new Map();
        let last = -1;
        for (const section of main.querySelectorAll(':scope > [data-canvas-block]')) {
            const index = Number(section.dataset.canvasBlock);
            if (!Number.isInteger(index) || index <= last || !blocks[index] || blocks[index].draft) return fail(unavailable);
            sections.set(index, section);
            last = index;
        }
        makeReadOnly(doc, photos);
        body = doc.body;
        const style = doc.createElement('style');
        style.textContent = `
            html,body { min-height: 0; height: auto; overflow: hidden; margin: 0 }
            body { display: flow-root }
            [data-space-row] { height: var(--place-gap); background: #f6f6f9 }
            [data-unrendered] {
                display: grid; place-items: center; min-height: calc(76 * var(--place-unit));
                background: #fff; color: #565165; font: 600 calc(13 * var(--place-unit))/1.4 system-ui;
                overflow-wrap: anywhere; text-align: center;
            }
        `;
        doc.head.append(style);
        // Work backwards so every omitted block gets its own two boundaries.
        let before = null;
        for (let index = blocks.length; index >= 0; index--) {
            const block = blocks[index];
            if (block) {
                before = sections.get(index) ?? main.insertBefore(doc.createElement('div'), before);
                if (!sections.has(index)) {
                    before.dataset.unrendered = '';
                    before.textContent = block.type + (block.draft ? ' · Draft only' : ' · No preview');
                }
            }
            const space = doc.createElement('div');
            space.dataset.spaceRow = '';
            spaces[index] = main.insertBefore(space, before);
            before = space;
        }
        for (const index of spaces.keys()) {
            const marker = document.createElement('div');
            marker.className = 'place-slot';
            const label = document.createElement('span');
            label.textContent = entry.title;
            marker.append(label);
            paper.append(marker);
            markers.push(marker);
        }
        frame.hidden = false;
        measure(true);
        resize.observe(paper);
        resize.observe(body);
        resize.observe(markers[0]);
        ready();
    }, {once: true, signal});

    frame.srcdoc = source.defaultView.frameElement.srcdoc;
    paper.append(frame);

    function target(x, y) {
        const box = scroll.getBoundingClientRect();
        const page = paper.getBoundingClientRect();
        if (!centers.length || x < page.left || x >= page.right || y < box.top || y >= box.bottom) return null;
        const offset = y - page.top;
        const next = centers.findIndex((center, i) => i && offset < (centers[i - 1] + center) / 2);
        return next < 0 ? centers.length - 1 : next - 1;
    }

    return {scroll, target, mark, marker: () => selected.getBoundingClientRect()};
}
