import assert from 'node:assert/strict';

// Exercise the real insertion and movement controls over server-rendered HTML.
// Pick one example per family for regular CI. The release audit visits each
// authored picker entry once, including designs added after this test.
export function registerCanvasGeometryCases({test, fixture, mount, origin, base}) {
    test('Canvas geometry keeps the toolbar and Add clear of authored content and honors spacing presets', async t => {
        const call = fixture(t);
        const {context, unexpected} = await mount(t, call, {width: 1440, js: true});
        const page = await context.newPage();
        await page.goto(origin + base + '/pages/1');
        await page.addStyleTag({url: origin + '/assets/builder-canvas-design.css'});
        const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(el =>
            JSON.parse(el.textContent).map(row => row.content));
        const sample = new Map(catalog.map(block => [block.type, block]));
        assert.ok(sample.size >= 12);
        const selected = process.env.BUILDER_CANVAS_MATRIX === 'full' ? catalog : [...sample.values()];
        assert.equal(new Set(selected.map(block => block.style.layout)).size, selected.length);
        // No more than one contact form in a valid stack.
        const groups = selected.filter(block => block.type === 'form').map(block => [block]);
        selected.filter(block => block.type !== 'form').forEach((block, i) => groups[i % groups.length].push(block));
        let checked = 0;
        for (const blocks of groups) {
            const response = await call({method: 'POST', path: base + '/canvas', form: {
                _csrf: 'authoring-release-token', page_id: '0', title: 'Layout inspection',
                accent_color: '#146154', block_stack_json: JSON.stringify(blocks),
            }});
            assert.equal(response.status, 200);
            const {html} = JSON.parse(response.body);
            const result = await page.evaluate(inspect, {html, blocks});
            assert.deepEqual(result.layouts, blocks.map(block => block.style.layout));
            assert.deepEqual(result.issues, []);
            checked += result.layouts.length;
        }
        assert.equal(checked, selected.length);
        assert.deepEqual(unexpected, []);
        t.diagnostic(checked + ' layouts, ' + checked * 6 + ' preset checks, ' + checked * 8 + ' control placements and ' + checked * 16 + ' spacing handles.');
    });
}

// Runs inside Chromium. Keep the rendered sections intact and use real text
// ranges, not their containers, to measure what could be covered by an action.
async function inspect({html, blocks}) {
    const {createInsertButton, insertStyles} = await import('/assets/builder-canvas-position.js');
    const {createBlockMover} = await import('/assets/builder-canvas-move.js');
    const {mountSpacingGuides} = await import('/assets/builder-canvas-spacing.js');
    const wrapper = document.createElement('div');
    wrapper.style.cssText = 'position:fixed;top:0;left:0;height:900px';
    const stage = document.createElement('div');
    stage.dataset.canvasPreview = '';
    const controls = document.querySelector('[data-canvas-dialog]').content.querySelector('.visual-spacing').cloneNode(true);
    controls.hidden = false;
    wrapper.append(stage, controls);
    document.body.append(wrapper);
    const frame = document.createElement('iframe');
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.style.cssText = 'position:fixed;top:0;left:0;height:900px;border:0;transform-origin:0 0;width:1200px';
    const loaded = new Promise(resolve => frame.addEventListener('load', resolve, {once: true}));
    frame.srcdoc = html;
    stage.append(frame);
    await loaded;
    const doc = frame.contentDocument;
    const style = doc.createElement('style');
    style.textContent = insertStyles;
    doc.head.append(style);
    const insert = createInsertButton(frame, {disabled: false});
    const sections = [...doc.querySelectorAll('[data-canvas-block]')];
    const layouts = sections.map(section => section.dataset.layout);
    const labels = blocks.map(block => block.heading);
    const issues = [];
    let index;
    const mover = createBlockMover({
        frame, read: () => ({blocks, labels, index}), duplicate: {disabled: false},
        design() {}, insertBefore() {},
    });
    const strip = doc.querySelector('[data-canvas-toolbar]');
    const guides = mountSpacingGuides(wrapper, controls, controls.querySelectorAll('input'), {showSizes() {}});
    controls.querySelector('[data-space-guides]').setAttribute('aria-pressed', 'true');
    const grips = stage.querySelectorAll('[data-space-band] button');
    if (grips.length !== 2) throw new Error('Both spacing handles are required');

    function intersects(box, control) {
        return box.width > 0 && box.height > 0 && box.left < control.right && box.right > control.left &&
            box.top < control.bottom && box.bottom > control.top;
    }
    function obscured(section, control) {
        const walker = doc.createTreeWalker(section, NodeFilter.SHOW_TEXT);
        const range = doc.createRange();
        while (walker.nextNode()) {
            const node = walker.currentNode;
            if (!node.textContent.trim()) continue;
            // Chromium can supply ranges for unpainted answers inside closed details.
            if (node.parentElement.closest('details:not([open])') && !node.parentElement.closest('summary')) continue;
            range.selectNodeContents(node);
            if (Array.from(range.getClientRects()).some(rect => intersects(rect, control))) return node.parentElement.tagName;
        }
        for (const el of section.querySelectorAll('img, input, textarea, button')) {
            const box = el.getBoundingClientRect();
            if (!intersects(box, control)) continue;
            const grid = el.closest('.gallery-grid');
            if (grid && getComputedStyle(grid).overflowY === 'auto' && !intersects(grid.getBoundingClientRect(), control)) continue;
            return el.tagName;
        }
    }

    for (const [width, available] of [[320, 304], [768, 768], [1200, 939], [1200, 304]]) {
        wrapper.style.width = available + 'px';
        frame.style.width = width + 'px';
        frame.style.transform = 'scale(' + available / width + ')';
        for (const el of sections) {
            delete el.dataset.spaceTop;
            delete el.dataset.spaceBottom;
        }
        if (width !== 1200 || available === 939) {
            for (const [preset, min, vw, max] of [['compact', 16, 3, 32], ['roomy', 48, 10, 112]]) {
                for (const el of sections) el.dataset.spacing = preset;
                const expected = Math.max(min, Math.min(width * vw / 100, max));
                for (const el of sections) {
                    const {paddingTop, paddingBottom} = getComputedStyle(el);
                    if ([paddingTop, paddingBottom].some(p => Math.abs(parseFloat(p) - expected) > .1)) {
                        issues.push([el.dataset.layout, width, preset, paddingTop, paddingBottom]);
                    }
                }
            }
        }
        for (const tight of [false, true]) {
            for (const el of sections) {
                el.dataset.spacing = blocks[Number(el.dataset.canvasBlock)].style.spacing || 'normal';
                if (tight) el.dataset.spaceTop = el.dataset.spaceBottom = 's0';
            }
            for (const question of doc.querySelectorAll('.builder-faq-entries details')) question.open = tight;
            mover.resize();
            for (const el of sections) {
                index = Number(el.dataset.canvasBlock);
                el.dataset.selected = '';
                insert.align();
                mover.sync();
                const top = strip.getBoundingClientRect();
                const bottom = insert.button.getBoundingClientRect();
                if (top.left < 0 || top.right > width + 1 || bottom.width * available / width < 43.9) {
                    issues.push([el.dataset.layout, width, available, 'action bounds']);
                }
                const overlap = obscured(el, top) || obscured(el, bottom) ||
                    (el.nextElementSibling && obscured(el.nextElementSibling, bottom));
                if (overlap) issues.push([el.dataset.layout, width, available, tight, overlap]);
                guides.select(el);
                for (const grip of grips) {
                    const box = grip.getBoundingClientRect();
                    const scale = available / width;
                    // The handles stay at editor scale. Compare in page coordinates.
                    const hit = new DOMRect(box.x / scale, box.y / scale, box.width / scale, box.height / scale);
                    const reason = box.height < 44 || box.width < 44 || box.left < 0 || box.right > available + 1
                        ? 'handle bounds' : intersects(hit, top) || intersects(hit, bottom) ? 'toolbar' : obscured(el, hit);
                    if (reason) issues.push([el.dataset.layout, width, available, tight, grip.getAttribute('aria-label'), reason]);
                }
                delete el.dataset.selected;
            }
        }
    }
    frame.dispatchEvent(new Event('canvas-dispose'));
    guides.remove();
    wrapper.remove();
    return {layouts, issues};
}
