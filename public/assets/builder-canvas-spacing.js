import {clearance} from './builder-canvas-position.js?v=1';

// Keep the handles in the editor. Nothing is injected into the authored
// section, and the hit targets stay the same size on a scaled canvas.
export function mountSpacingGuides(dialog, controls, ranges, {showSizes, adjust, cancel, commit}) {
    const stage = dialog.querySelector('[data-canvas-preview]');
    const toggle = controls.querySelector('[data-space-guides]');
    const note = controls.querySelector('#visual-spacing-note');
    const layer = controls.querySelector('template').content.firstElementChild.cloneNode(true);
    const bands = Array.from(layer.querySelectorAll('[data-space-band]'));
    const lifetime = new AbortController();
    const {signal} = lifetime;
    const observer = new ResizeObserver(sync);
    const enabled = () => toggle.getAttribute('aria-pressed') === 'true';
    let section, frame, view, tools, drag, metrics;

    function geometry() {
        if (!section?.isConnected || !frame.isConnected || frame.inert || !frame.clientWidth) return;
        const style = view.getComputedStyle(section);
        const rem = parseFloat(view.getComputedStyle(section.ownerDocument.documentElement).fontSize);
        return {
            sizes: [parseFloat(style.paddingTop), parseFloat(style.paddingBottom)],
            scale: frame.getBoundingClientRect().width / frame.clientWidth,
            // Invert BuilderBlockSpacing::css() for the drag distance only.
            // Read the actual padding, including authored presets, from the page.
            ratio: Math.min(rem / 16, Math.max(rem / 32, view.innerWidth / 1200)),
        };
    }

    // Scrolling only translates the two bands. Re-measuring every image or
    // replacing labels here can make long galleries expensive to scroll.
    function position() {
        if (layer.hidden) return;
        const {scale, sizes} = metrics;
        const box = section.getBoundingClientRect();
        bands[0].style.top = box.top * scale + 'px';
        bands[1].style.top = (box.bottom - sizes[1]) * scale + 'px';
    }

    function align() {
        const {sizes, scale} = metrics;
        const box = section.getBoundingClientRect();
        // In a preview without in-frame actions both edges are free.
        const toolbar = tools?.getBoundingClientRect() ?? {left: view.innerWidth, bottom: box.top};
        const add = section.ownerDocument.querySelector('[data-visual-add]')?.getBoundingClientRect();
        bands[0].toggleAttribute('data-compact', toolbar.left * scale < 110);
        bands[0].style.setProperty('--tools-left', (toolbar.left * scale - 3) + 'px');
        // At zero padding, borrow the same clearance as the block toolbar.
        const gap = parseFloat(view.getComputedStyle(section).marginTop) * scale;
        bands[0].style.setProperty('--above', gap + 'px');
        // Full-bleed photographs can occupy part or all of the padding.
        bands[0].style.setProperty('--safe-edge', clearance(section, 'Top') * scale + 'px');
        bands[1].style.setProperty('--safe-edge', clearance(section, 'Bottom') * scale + 'px');
        bands[0].style.setProperty('--tools-bottom', Math.max(0, (toolbar.bottom - box.top) * scale + 3) + 'px');
        const insert = add?.height ? add.top - box.bottom + sizes[1] : sizes[1];
        bands[1].style.setProperty('--insert-top', Math.max(0, insert * scale - 2) + 'px');
        bands.forEach((band, i) => {
            band.style.height = sizes[i] * scale + 'px';
            band.querySelector('[data-space-size]').textContent = Math.round(sizes[i]) + ' px';
        });
        position();
    }

    function sync() {
        if (signal.aborted) return;
        metrics = geometry();
        const visible = controls.getClientRects().length > 0;
        if (drag && (!metrics || !visible || drag.scale !== metrics.scale || drag.ratio !== metrics.ratio)) {
            stop();
            metrics = geometry();
        }
        toggle.disabled = !metrics;
        layer.hidden = !metrics || !visible || !enabled();
        // The toolbar uses scale-adjusted em units. Reserve one compact
        // handle's width when a long block name would take the entire row.
        if (tools) tools.style.maxWidth = layer.hidden ? '' : 'calc(100% - 5.5em)';
        showSizes(metrics?.sizes, metrics?.ratio);
        note.textContent = !metrics ? 'Guides need a visible block. Custom sizes are shown for desktop.'
            : layer.hidden ? 'Sizes shown at ' + view.innerWidth + ' px wide. Spacing adapts to the screen.'
            : 'Drag a guide down to add space or up to reduce it.';
        if (!layer.hidden) align();
    }

    // Only scroll the preview, never the surrounding inspector. Tall sections
    // can have just one edge in view at phone widths.
    function reveal(index) {
        if (layer.hidden || drag) return;
        const box = bands[index].querySelector('button').getBoundingClientRect();
        const viewport = stage.getBoundingClientRect();
        const distance = box.top < viewport.top + 6 ? box.top - viewport.top - 6
            : Math.max(0, box.bottom - viewport.bottom + 6);
        if (distance) view.scrollBy({top: distance / metrics.scale, behavior: 'instant'});
        position();
    }

    function stop() {
        if (!drag) return;
        drag = null;
        delete layer.dataset.dragging;
        cancel();
    }

    function select(target) {
        if (target === section) return sync();
        stop();
        if (section) {
            tools?.style.removeProperty('max-width');
            tools = null;
            observer.unobserve(frame);
            observer.unobserve(section);
            observer.unobserve(section.ownerDocument.body);
            view.removeEventListener('scroll', position);
            frame.removeEventListener('canvas-dispose', detach);
        }
        section = target;
        if (section) {
            tools = section.ownerDocument.querySelector('[data-canvas-toolbar]');
            view = section.ownerDocument.defaultView;
            frame = view.frameElement;
            observer.observe(frame);
            observer.observe(section, {box: 'border-box'});
            observer.observe(section.ownerDocument.body);
            view.addEventListener('scroll', position);
            frame.addEventListener('canvas-dispose', detach);
        }
        sync();
    }

    function detach() { select(null); }

    toggle.setAttribute('aria-pressed', 'false');
    toggle.addEventListener('click', () => {
        toggle.setAttribute('aria-pressed', String(!enabled()));
        sync();
        reveal(0);
    }, {signal});
    bands.forEach((band, i) => {
        const thumb = band.querySelector('button');
        const range = ranges[i];
        range.addEventListener('focus', () => reveal(i), {signal});
        thumb.addEventListener('click', event => {
            if (event.detail === 0) range.focus();
        });
        thumb.addEventListener('pointerdown', event => {
            const current = geometry();
            if (!event.isPrimary || event.button !== 0 || drag || !current || layer.hidden) return;
            event.preventDefault();
            thumb.setPointerCapture(event.pointerId);
            drag = {...current, id: event.pointerId, start: event.clientY};
            range.focus({preventScroll: true});
            range.scrollIntoView({block: 'nearest'});
        });
        thumb.addEventListener('pointermove', event => {
            if (drag?.id !== event.pointerId) return;
            const delta = event.clientY - drag.start;
            if (Math.abs(delta) < 3) {
                delete layer.dataset.dragging;
                cancel();
                return;
            }
            layer.dataset.dragging = band.dataset.spaceBand;
            adjust(i, (drag.sizes[i] + delta / drag.scale) / drag.ratio);
        });
        thumb.addEventListener('pointerup', event => {
            if (drag?.id !== event.pointerId) return;
            drag = null;
            delete layer.dataset.dragging;
            commit(i);
            reveal(i);
        });
        for (const name of ['pointercancel', 'lostpointercapture']) {
            thumb.addEventListener(name, event => {
                if (drag?.id === event.pointerId) stop();
            });
        }
    });
    dialog.addEventListener('keydown', event => {
        if (!drag) return;
        if (event.key === 'Escape') event.preventDefault();
        stop();
    }, {capture: true, signal});
    controls.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented || layer.hidden) return;
        event.preventDefault();
        toggle.click();
        toggle.focus({preventScroll: true});
    }, {signal});
    window.addEventListener('blur', stop, {signal});
    stage.append(layer);
    observer.observe(controls);
    observer.observe(stage);
    return {
        select, sync,
        remove() {
            lifetime.abort();
            detach();
            observer.disconnect();
            layer.remove();
        },
    };
}
