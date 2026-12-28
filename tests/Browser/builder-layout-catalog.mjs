import assert from 'node:assert/strict';

// The insertion preview exercises each design's own sample. The layout
// browser instead has to render the SAME edited block in every layout of
// its type, without inserting sample content or writing any revisions.
export function registerLayoutCatalogTest({test, fixture, mount, origin, base}) {
    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS !== '1') return;
    test('Layout browser checks every compatible design using edited content at four widths', {timeout: 900000}, async t => {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width: 1440, js: true});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const path = base + '/pages/1';
        await page.goto(origin + path);
        const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(el => JSON.parse(el.textContent));
        const remaining = new Map(catalog.map(({id, content}) => [id, content.type]));
        assert.equal(remaining.size, catalog.length);
        assert.ok(remaining.size >= 1000);

        const editor = page.locator('.visual-editor');
        const panel = editor.locator('.visual-layouts');
        const viewport = panel.locator('[data-selected] .visual-preview[aria-busy=false]');
        const tiles = panel.locator('button[data-layout-id]');
        const next = panel.locator('[data-layout-next]');
        const stack = page.locator('[data-stack-input]');
        const seen = new Set();
        for (const type of new Set(remaining.values())) {
            const content = catalog.find(entry => entry.content.type === type).content;
            const block = {...content, heading: 'From the studio — ' + type};
            const before = await call({path});
            const response = await call({path, method: 'POST', form: {
                _csrf: 'authoring-release-token', title: 'Layout review', slug: '/', is_homepage: '1',
                access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
                content_mode: 'blocks', block_stack_json: JSON.stringify([block]),
            }});
            assert.equal(response.status, 302, type);
            // Reload the updated page even if only the URL fragment changed.
            await page.goto('about:blank');
            await page.goto(origin + path + '#design');
            await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
            const original = await stack.inputValue();
            await editor.locator('[data-panel=design]').press('Enter');
            await editor.locator('[data-browse-layouts]').press('Enter');
            await viewport.locator('iframe').waitFor();
            await panel.locator('[data-layout-compare]').press('Enter');
            await tiles.first().press('Home');
            for (;;) {
                for (const tile of await tiles.all()) {
                    const id = await tile.getAttribute('data-layout-id');
                    assert.ok(id && !seen.has(id), id);
                    seen.add(id);
                    // Older compositions are still offered alongside the
                    // authored catalog. Verify them without inflating its count.
                    if (remaining.has(id)) {
                        assert.equal(remaining.get(id), type, id);
                        remaining.delete(id);
                    }
                    await tile.press('Enter');
                    await viewport.waitFor();
                    const issue = await viewport.evaluate((el, expected) => {
                        const frame = el.querySelector('iframe');
                        if (!frame) return el.nextElementSibling.textContent;
                        const doc = frame.contentDocument;
                        const target = doc.querySelector('main [data-canvas-block="0"]');
                        if (target?.dataset.layout !== expected.id || !target.textContent.includes(expected.heading)) {
                            return 'Wrong layout or missing edited heading';
                        }
                        if (doc.querySelector('a[href], form, script')) return 'Interactive preview';
                        // Probe the actual document at the device widths, plus
                        // a smaller phone, without another call to the server.
                        const initial = frame.style.width;
                        for (const width of [320, 390, 768, 1200]) {
                            frame.style.width = width + 'px';
                            const rect = target.getBoundingClientRect();
                            if (doc.defaultView.innerWidth !== width || doc.documentElement.scrollWidth > width + 1 ||
                                rect.width < 1 || rect.height < 1 || rect.left < -1 || rect.right > width + 1) {
                                return 'Missing or overflowing block at ' + width + 'px';
                            }
                        }
                        frame.style.width = initial;
                        return '';
                    }, {id, heading: block.heading});
                    assert.equal(issue, '', id + ' ' + issue);
                    assert.ok(await panel.locator('iframe').count() <= 2);
                }
                if (await next.isDisabled()) break;
                await next.press('Enter');
            }
            await page.keyboard.press('Escape');
            assert.equal(await stack.inputValue(), original);
            t.diagnostic(type + ' complete, ' + remaining.size + ' authored layouts left');
        }
        assert.deepEqual([...remaining.keys()], []);
        assert.deepEqual(errors, []);
        assert.deepEqual(unexpected, []);
        assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas'), []);
        t.diagnostic(catalog.length + ' authored layouts and ' + (seen.size - catalog.length) + ' other compositions');
    });
}
