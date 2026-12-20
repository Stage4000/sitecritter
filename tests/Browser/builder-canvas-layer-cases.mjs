import assert from 'node:assert/strict';

const photo = '/assets/builder-demos/studio-hero.webp';
const detail = '/assets/builder-demos/studio-detail.webp';
const hero = {type: 'hero', heading: 'Walk the shore', image_url: photo, image_alt: 'Old town pier',
    button: {label: 'Join the walk', url: 'https://example.test/private-target'}};
const body = {type: 'content', heading: hero.heading, body: 'Meet at the lighthouse.'};
const draft = {type: 'content', heading: 'Private notes', body: 'Invite the neighbors', draft_only: true};

export function registerLayerCases({test, start, base}) {
    async function workspace(t, options = {}) {
        const app = await start(t, {blocks: [hero, draft, body], ...options});
        const {editor} = app;
        const show = () => editor.locator('[data-canvas-layers]').press('Enter');
        const layers = editor.locator('#visual-layers');
        const rows = layers.locator('li button');
        const selected = () => editor.locator('.visual-fields :is(input,textarea):focus')
            .evaluate(input => input.value.slice(input.selectionStart, input.selectionEnd));
        return {...app, layers, rows, show, selected};
    }

    test('Visual layers use current photos, retain source positions across gaps and never request another preview', async t => {
        const {page, editor, bar, show, layers, rows, stack, selected} = await workspace(t);
        const before = await stack();
        const image = editor.frameLocator('[data-canvas-preview] iframe:visible').locator('main img').first();
        await image.evaluate(node => node.decode());
        const extra = [];
        page.on('request', request => extra.push(request.url()));
        await show();
        const tile = rows.first().locator('canvas:visible');
        await tile.waitFor();
        assert.equal(await tile.getAttribute('aria-hidden'), 'true');
        assert.equal(await rows.nth(1).locator('canvas').count(), 0);
        assert.match(await rows.nth(1).textContent(), /Draft only/);
        assert.equal(await rows.nth(2).locator('canvas').getAttribute('data-layer-preview'), '2');
        assert.ok(await tile.evaluate(el => {
            const pixels = el.getContext('2d').getImageData(0, 0, el.width, el.height);
            return new Set(new Uint32Array(pixels.data.buffer)).size > 500;
        }));
        await bar.fill('Walk the shore');
        assert.equal(await rows.count(), 2);
        await layers.getByRole('button', {name: 'Compact list'}).press('Enter');
        assert.equal(await rows.locator('canvas').count(), 0);
        assert.equal(await bar.inputValue(), hero.heading);
        await bar.press('ArrowDown');
        await page.keyboard.press('End');
        assert.ok(await rows.last().evaluate(row => row.matches(':focus')));
        await page.keyboard.press('Alt+ArrowUp');
        assert.deepEqual(await stack(), before);
        await page.keyboard.press('Enter');
        assert.equal(await editor.locator('#visual-section').inputValue(), '2');
        assert.equal(await selected(), body.heading);
        await show();
        assert.equal(await layers.locator('[data-layer-view=compact]').getAttribute('aria-pressed'), 'true');
        await layers.getByRole('button', {name: 'Block previews'}).press('Enter');
        await tile.waitFor();
        await bar.press('ArrowDown');
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Home');
        await page.keyboard.press('ArrowUp');
        assert.ok(await bar.evaluate(el => el.matches(':focus')));
        await page.keyboard.press('Escape');
        assert.equal(await rows.count(), 0);
        assert.deepEqual(await stack(), before);
        assert.deepEqual(extra, []);
    });

    test('Visual layers jump to the matching editable field across all block types without searching hidden metadata', async t => {
        const blocks = [
            hero, body, {type: 'cta', heading: 'Events', button: {label: 'Reserve a spot', url: '/'}},
            {type: 'features', items: ['Wooden boats', 'Tide pools']},
            {type: 'gallery', items: [photo, detail], photo_settings: [null, {caption: 'Lanterns after dark'}]},
            {type: 'faq', entries: [{question: 'How far?', answer: 'One mile.'},
                {question: 'Where?', answer: 'Meet by the Café [east].'}]},
            {type: 'facts', facts: [{value: '12', label: 'Sailboats'}]},
            {type: 'cards', items: [{heading: 'North'}, {heading: 'South', button: {label: 'Read the map', url: '/'}}]},
            {type: 'process', steps: [{heading: 'Prepare', body: 'Pack an umbrella.'}]},
            {type: 'testimonials', quotes: [{quote: 'I love it', name: 'Mona', role: 'Curator'}]},
            {type: 'pricing', body: 'Season passes', plans: [{heading: 'Pair', price: '$90', features: ['Gear', 'Lunch']}]},
            {type: 'form', message_hint: 'Include your dates', submit_label: 'Ask us', success_message: 'See you soon.'},
            draft,
        ];
        const {editor, bar, show, rows, stack, selected} = await workspace(t, {blocks});
        const original = await stack();
        await show();
        for (const query of ['private-target', 'studio-hero.webp', 'Old town pier', 'image_url', 'draft_only']) {
            await bar.fill(query);
            assert.equal(await rows.count(), 0, query);
        }
        for (const [position, term] of [[0, 'Join the walk'], [1, 'lighthouse'], [2, 'Reserve a spot'], [3, 'Tide pools'],
            [4, 'Lanterns'], [5, 'Café [east]'], [6, 'Sailboats'], [7, 'Read the map'], [8, 'umbrella'], [9, 'Curator'],
            [10, 'passes'], [10, 'Lunch'], [11, 'Include your dates'], [11, 'Ask us'], [11, 'See you soon'], [12, 'neighbors']]) {
            await bar.fill(term.toUpperCase());
            assert.equal(await rows.count(), 1, term);
            assert.equal(await rows.locator('mark').textContent(), term);
            await bar.press('Enter');
            assert.equal(await editor.locator('#visual-section').inputValue(), String(position));
            assert.equal(await selected(), term, term);
            await show();
        }
        assert.deepEqual(await stack(), original);
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
    });

    test('Visual layers find the exact words in a long folded answer and clear the highlight on edit or return', async t => {
        const fragment = 'This walk includes paved paths, wooden crossings and steps. ';
        const answer = fragment.repeat(21) + '\n\nBring a folding chair.';
        const blocks = [hero, {type: 'faq', heading: 'Questions', entries: [
            {question: 'How do I get there?', answer: 'Take the ferry.'},
            {question: 'Where can I sit?', answer},
        ]}];
        const {page, editor, show, bar, selected, stack, ready} = await workspace(t, {blocks, width: 320});
        const original = await stack();
        const view = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const details = view.locator('details[open]');
        const marks = () => view.locator('main').evaluate(() => {
            const range = [...(CSS.highlights.get('layer-match') || [])][0];
            if (!range) return null;
            const rect = range.getBoundingClientRect();
            return [range.toString(), rect.top >= 0 && rect.bottom <= innerHeight];
        });
        for (const action of ['return', 'edit']) {
            await show();
            await bar.fill('folding chair');
            await bar.press('Enter');
            assert.equal(await selected(), 'folding chair');
            assert.equal(await details.count(), 1);
            assert.deepEqual(await marks(), ['folding chair', true]);
            const field = editor.locator('textarea:focus');
            assert.ok(await field.evaluate(input => input.scrollTop > 0), 'Scroll to the match in the editor');
            if (action === 'return') {
                // The match label replaces Photos on this phone. Keep Back
                // after the resize observer has refit the bottom of the page.
                await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                assert.ok(await editor.locator('[data-locate][data-back]').isVisible());
                await page.keyboard.press('Alt+Shift+L');
                assert.equal(await details.count(), 0);
                assert.equal(await marks(), null);
                assert.deepEqual(await stack(), original);
            } else {
                await page.keyboard.insertText('blanket');
                assert.equal(await marks(), null);
                await ready();
                const saved = structuredClone(original);
                saved[1].entries[1].answer = answer.replace('folding chair', 'blanket');
                assert.deepEqual(await stack(), saved);
                await editor.locator('[data-canvas-undo]').press('Enter');
                assert.deepEqual(await stack(), original);
            }
        }
    });

    test('Visual layers keep 30 blocks keyboard accessible through resizing, zoom and phone dock changes', async t => {
        const blocks = Array.from({length: 30}, (_, index) => ({
            type: 'content', heading: 'Shoreline walk ' + (index + 1), body: 'Day trip ' + (index + 1),
        }));
        const {page, editor, bar, show, layers, rows, stack} = await workspace(t, {blocks, width: 390});
        const before = await stack();
        const dock = editor.locator('[data-canvas-dock]');
        await dock.press('End');
        const split = await dock.getAttribute('aria-valuenow');
        await show();
        assert.ok(await dock.isHidden());
        assert.equal(await rows.count(), 30);
        await bar.press('ArrowDown');
        await page.keyboard.press('End');
        await rows.last().locator('canvas:visible').waitFor();
        assert.ok(await rows.last().evaluate(node => node.matches(':focus')));
        await page.keyboard.press('Home');
        await page.keyboard.press('ArrowUp');
        assert.ok(await bar.evaluate(el => el.matches(':focus')));
        await bar.fill('day trip 30');
        for (const [width, height, scale] of [[320, 568, 1], [768, 900, 1], [1200, 740, 1], [568, 320, 2], [320, 660, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(scale => { document.documentElement.style.fontSize = scale * 100 + '%'; }, scale);
            assert.deepEqual(await layers.evaluate(element =>
                [element, ...element.querySelectorAll('li,button,input')].filter(node => node.scrollWidth > node.clientWidth + 1)
                    .map(node => [node.tagName, node.scrollWidth, node.clientWidth])), [], width + 'px at ' + scale);
            await rows.first().scrollIntoViewIfNeeded();
            assert.ok(await rows.first().evaluate(node => {
                const rect = node.getBoundingClientRect();
                return node.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
            }));
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        await page.setViewportSize({width: 390, height: 950});
        await rows.first().press('Enter');
        assert.ok(await dock.isVisible());
        assert.equal(await dock.getAttribute('aria-valuenow'), split);
        assert.equal(await editor.locator('#visual-section').inputValue(), '29');
        assert.deepEqual(await stack(), before);
    });

    test('Visual layers clear obsolete images during reordering, keep keyboard focus and recover from a failed preview', async t => {
        let release;
        const held = new Promise(resolve => { release = resolve; });
        let first = true;
        const serve = call => async request => {
            const result = await call(request);
            if (request.path === base + '/canvas' && first && JSON.parse(request.form.block_stack_json)[0].draft_only) {
                first = false;
                await held;
                return {...result, status: 500};
            }
            return result;
        };
        const {editor, show, rows, stack, ready} = await workspace(t, {serve});
        const original = await stack();
        await show();
        await rows.first().locator('canvas:visible').waitFor();
        try {
            await rows.first().press('Alt+ArrowDown');
            assert.ok(await rows.nth(1).evaluate(el => el.matches(':focus')));
            assert.equal(await rows.locator('canvas:visible').count(), 0);
            assert.deepEqual(await stack(), [original[1], original[0], original[2]]);
        } finally {
            release();
        }
        await editor.locator('[data-canvas-retry]').waitFor();
        assert.equal(await rows.locator('canvas:visible').count(), 0);
        await editor.locator('[data-canvas-retry]').press('Enter');
        await ready();
        await rows.nth(1).locator('canvas:visible').waitFor();
        assert.equal(await rows.first().locator('canvas').count(), 0);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), original);
    });

    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') {
        test('Visual layers inventory covers the complete authored picker at three widths', {timeout: 900000}, async t => {
            const {page, call, editor, rows, show, ready, stack} = await workspace(t);
            const path = base + '/pages/1';
            const edit = page.url();
            const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(el =>
                JSON.parse(el.textContent).map(entry => entry.content));
            const ids = catalog.map(block => block.style.layout);
            assert.equal(new Set(ids).size, catalog.length);
            // Build real pages, respecting the one-contact-form constraint.
            const pages = catalog.filter(block => block.type === 'form').map(block => [block]);
            assert.ok(pages.length);
            catalog.filter(block => block.type !== 'form').forEach((block, index) => pages[index % pages.length].push(block));
            const widths = [320, 768, 1200];
            let checked = 0;
            for (const blocks of pages) {
                await page.goto('about:blank');
                const current = (await call({path})).pages.find(p => Number(p.id) === 1);
                const saved = await call({path, method: 'POST', form: {
                    _csrf: 'authoring-release-token', title: 'Shoreline walks', slug: '/', is_homepage: '1',
                    access_revision: String(current.current_revision_id), content_mode: 'blocks',
                    block_stack_json: JSON.stringify(blocks),
                }});
                assert.equal(saved.status, 302, blocks[0].style.layout);
                await page.goto(edit);
                await ready();
                const before = await stack();
                for (const width of widths) {
                    await page.setViewportSize({width, height: 860});
                    await editor.locator('[data-device="' + (width === 320 ? 'fit' : width) + '"]').press('Enter');
                    await show();
                    const result = await rows.evaluateAll(checkTiles);
                    assert.equal(result.width, width);
                    assert.deepEqual(result.layouts, blocks.map(block => block.style.layout));
                    assert.deepEqual(result.issues, [], width + 'px');
                    await page.keyboard.press('Escape');
                }
                assert.deepEqual(await stack(), before);
                checked += blocks.length;
                t.diagnostic(checked + ' layouts checked at ' + widths.join(', ') + 'px');
            }
            assert.equal(checked, ids.length);
        });
    }
}

async function checkTiles(rows) {
    const frame = document.querySelector('[data-canvas-preview] iframe');
    const view = frame.contentDocument;
    const issues = [];
    const layouts = [];
    for (const [index, row] of rows.entries()) {
        const tile = row.querySelector('canvas');
        const block = view.querySelector('[data-canvas-block="' + index + '"]');
        layouts.push(block?.dataset.layout);
        row.scrollIntoView({block: 'nearest'});
        for (let n = 0; tile?.hidden && n < 30; ++n) {
            await new Promise(resolve => requestAnimationFrame(resolve));
        }
        if (!tile || tile.hidden || tile.dataset.layerPreview !== String(index)) {
            issues.push([block?.dataset.layout, 'missing preview']);
            continue;
        }
        if (row.scrollWidth > row.clientWidth + 1) issues.push([block.dataset.layout, 'overflow']);
        const data = tile.getContext('2d').getImageData(0, 0, tile.width, tile.height);
        const pixels = new Uint32Array(data.data.buffer);
        if (!pixels.some(value => value !== pixels[0])) issues.push([block.dataset.layout, 'blank preview']);
    }
    return {width: view.defaultView.innerWidth, layouts, issues};
}
