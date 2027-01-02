import assert from 'node:assert/strict';

export function registerCanvasPhotoCases({test, fixture, mount, origin, base}) {
    const sample = '/uploads/service-10/sample.png';
    const studio = '/assets/builder-demos/studio-hero.webp';
    const missing = '/assets/builder-demos/studio-detail.webp';

    function withoutPhoto(block) {
        const result = {...block, image_url: '', image_alt: ''};
        delete result.image_focus;
        return result;
    }

    async function setup(t, width = 1440, blocks = null, restrictEvents = false) {
        const call = fixture(t);
        const path = base + (blocks ? '/pages/1' : '/pages/create?design=studio');
        if (blocks) {
            const before = await call({path});
            const saved = await call({method: 'POST', path, form: {
                _csrf: 'authoring-release-token', title: 'Studio', slug: '/', is_homepage: '1',
                access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
                content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
            }});
            assert.equal(saved.status, 302);
        }
        const {context, unexpected, requests} = await mount(t, call, {width, js: true, dark: width < 600});
        const page = await context.newPage();
        if (restrictEvents) {
            // Keep the real sandbox and exercise the outside-frame controls even
            // in engines that normally allow the editor's parent listeners.
            await page.addInitScript(() => {
                document.addEventListener('load', ({target}) => {
                    if (target.matches?.('[data-canvas-preview] iframe')) {
                        target.contentDocument.addEventListener('canvas-probe', event => event.stopImmediatePropagation(), true);
                    }
                }, true);
            });
        }
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const {bytes} = await call({photo: true});
        await page.route(origin + '/uploads/service-10/shoot-*.png', route => route.fulfill({contentType: 'image/png', body: bytes}));
        if (blocks) await page.route(origin + missing, route => route.fulfill({status: 404, body: ''}));

        const editor = page.getByRole('dialog', {name: 'Visual editor'});
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const command = name => editor.locator('[data-canvas-' + name + ']').press('Enter');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        const media = editor.locator('.studio-media-controls');
        const toggle = () => media.locator('summary').press('Enter');
        const panel = media.getByRole('group', {name: 'Images from this site'});
        const search = panel.getByRole('searchbox', {name: 'Search site images'});
        const tiles = panel.locator('[data-site-image]');
        // Extend the native list only. All actual image changes use the real managed upload.
        async function browse(open = toggle) {
            await media.locator('select').evaluate(select => {
                for (let i = 13; i > 0; i--) {
                    select.add(new Option('Café daylight ' + i + '.png', '/uploads/service-10/shoot-' + i + '.png'), 1);
                }
                for (const path of ['https://other.invalid/test.png', '/uploads/service-100/test.png',
                    '/uploads/service-10/test.svg', '/uploads/service-10/../test.png']) {
                    select.add(new Option('Not searchable', path));
                }
            });
            await open();
            await search.waitFor();
        }
        const button = name => editor.getByRole('button', {name, exact: true});
        await page.goto(origin + path + '#design');
        await ready();
        return {call, page, editor, media, panel, search, tiles, ready, button, command, stack, writes, toggle, browse};
    }

    test('Canvas photo removal clears the source, description and crop in one undoable edit and saves the result', async t => {
        const alt = 'Sunlight falls across the desk';
        const {call, page, editor, media, ready, button, command, stack, writes} = await setup(t, 1440, [
            {type: 'hero', heading: 'Open studio', image_url: studio, image_alt: alt, image_focus: [36, 65]},
        ]);
        const initial = await stack();
        const image = editor.frameLocator('[data-canvas-preview] iframe:visible').locator('[data-selected] img');
        const remove = button('Remove image');
        await image.waitFor();
        await button('Replace image').press('Enter');
        await remove.press('Enter');
        await ready();
        assert.ok(await button('Choose image').evaluate(el => el === document.activeElement));
        assert.equal(await media.evaluate(el => el.open), false);
        assert.equal(await media.getByLabel('Image URL', {exact: true}).inputValue(), '');
        assert.equal(await media.getByLabel('Image description (alt text)').inputValue(), '');
        assert.equal(await remove.count(), 0);
        assert.equal(await editor.locator('.photo-focus').count(), 0);
        assert.equal(await image.count(), 0);
        const cleared = await stack();
        assert.deepEqual(cleared, [withoutPhoto(initial[0])]);
        await command('undo');
        await ready();
        assert.deepEqual(await stack(), initial);
        assert.equal(await image.getAttribute('alt'), alt);
        assert.equal(await editor.locator('.studio-images img').evaluate(el => el.style.objectPosition), '36% 65%');
        await command('redo');
        await ready();
        assert.deepEqual(await stack(), cleared);
        assert.deepEqual(writes(), []);
        await command('save');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await ready();
        assert.equal(writes().length, 1);
        assert.ok(await button('Choose image').isVisible());
        const preview = await call({path: base + '/pages/1/preview'});
        assert.equal(preview.status, 200);
        assert.ok(!preview.body.includes(studio) && !preview.body.includes(alt));
        await button('Back to page editor').press('Enter');
        assert.equal(await page.locator('.photo-single, .photo-info, .photo-change').count(), 0);
    });

    test('Canvas photo description shortcut brings the real alt field into the phone dock without losing focus', async t => {
        const {page, editor, media, ready, button, stack, writes, toggle} = await setup(t, 320, [
            {type: 'content', heading: 'The studio', body: 'Meet the team.'},
        ]);
        await page.setViewportSize({width: 320, height: 740});
        await button('Choose image').press('Enter');
        assert.ok(await media.locator('summary').evaluate(el => el === document.activeElement));
        await button('Use Synthetic sample.png').press('Enter');
        await ready();
        await toggle();
        const text = 'Marigolds, lavender, dahlias and pink roses growing under the east window.';
        const input = media.getByLabel('Image description (alt text)');
        await button('Set image description').press('Enter');
        await media.locator('[data-site-image]').first().waitFor();
        assert.ok(await input.evaluate(el => {
            const clip = el.closest('.visual-fields').getBoundingClientRect();
            const rect = el.getBoundingClientRect();
            return el === document.activeElement && rect.top >= clip.top - 1 && rect.bottom <= clip.bottom + 1;
        }));
        await input.fill(text);
        await ready();
        assert.ok(await input.evaluate(el => el === document.activeElement));
        assert.equal(await button('Edit image description').getAttribute('aria-description'), text);
        assert.equal((await stack())[0].image_alt, text);
        await toggle();
        for (const [width, font] of [[320, 100], [320, 200], [768, 100], [1200, 200]]) {
            await page.setViewportSize({width, height: 740});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', font);
            assert.ok(await editor.evaluate(el => el.scrollHeight <= el.clientHeight + 1));
            assert.ok(await editor.locator('.photo-single, .photo-info, .photo-change, .photo-info button')
                .evaluateAll(nodes => nodes.every(el => el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1)));
            const box = await button('Remove image').boundingBox();
            assert.ok(box.width >= 44 && box.height >= 44);
        }
        await button('Remove image').click();
        await ready();
        assert.ok(await button('Choose image').isVisible());
        assert.deepEqual(writes(), []);
    });

    test('Canvas photo removal targets only the selected card or quote, including missing and external images', async t => {
        const {editor, ready, button, command, stack, writes} = await setup(t, 390, [
            {type: 'cards', heading: 'Projects', items: [
                {heading: 'Kitchen', body: 'New windows.', image_url: missing, image_alt: 'Wildflowers'},
                {heading: 'Studio', body: 'New work.', image_url: 'https://other.invalid/room.jpg', image_alt: 'Skylight'},
            ]},
            {type: 'testimonials', heading: 'Clients', quotes: [
                {quote: 'Excellent work.', name: 'Mo', image_url: studio, image_alt: 'Mo in the studio', image_focus: [25, 70]},
                {quote: 'We love the garden.', name: 'Jess', image_url: sample},
            ]},
            {type: 'gallery', heading: 'Inside', items: [studio, sample]},
        ]);
        const initial = await stack();
        const nav = editor.locator('#visual-section');
        for (const [index, key, item, note] of [
            [0, 'items', 0, 'Image unavailable'],
            [0, 'items', 1, 'External image hidden in this preview'],
            [1, 'quotes', 0],
        ]) {
            await nav.selectOption(String(index));
            if (key === 'items') await editor.getByLabel('Edit card').selectOption(String(item));
            if (key === 'quotes') {
                const photos = editor.locator('[data-editor-entry] .photo-single .studio-photo img');
                assert.deepEqual(await photos.evaluateAll(nodes => nodes.map(img => img.loading)), ['eager', 'lazy']);
                const quotes = editor.getByLabel('Edit quote', {exact: true});
                await quotes.selectOption('1');
                await editor.locator('[data-editor-entry="1"] .photo-single .studio-photo img[loading="eager"]')
                    .waitFor({state: 'attached'});
                await quotes.selectOption('0');
            }
            if (note === 'Image unavailable') {
                assert.equal(await editor.locator('.photo-single .studio-photo img').evaluate(el => el.loading), 'eager');
            }
            if (note) await button('Replace image').getByText(note).waitFor();
            await button('Remove image').press('Enter');
            await ready();
            const expected = structuredClone(initial);
            expected[index][key][item] = withoutPhoto(initial[index][key][item]);
            assert.deepEqual(await stack(), expected);
            await command('undo');
            await ready();
            assert.deepEqual(await stack(), initial);
        }
        await nav.selectOption('2');
        assert.equal(await editor.locator('.photo-single').count(), 0);
        assert.equal(await editor.locator('[data-visual-photo]').count(), 2);
        assert.deepEqual(writes(), []);
    });

    test('Canvas photo search filters only this site, pages by keyboard and clears without changing the draft', async t => {
        const {page, panel, search, tiles, stack, writes, browse} = await setup(t);
        const before = await stack();
        const count = panel.locator('[data-image-count]');
        await browse();
        assert.equal(await count.textContent(), '1–6 of 14');
        await search.fill('dayLIGHT cafe');
        assert.equal(await count.textContent(), '1–6 of 13');
        await search.press('ArrowDown');
        assert.equal(await page.locator('[data-site-image]:focus').getAttribute('aria-label'), 'Use Café daylight 1.png');
        await page.keyboard.press('PageDown');
        assert.equal(await count.textContent(), '7–12 of 13');
        await page.keyboard.press('PageDown');
        assert.equal(await tiles.count(), 1);
        assert.ok(await panel.getByRole('button', {name: 'Next images'}).isDisabled());
        await page.keyboard.press('PageUp');
        assert.equal(await page.locator('[data-site-image]:focus').getAttribute('aria-label'), 'Use Café daylight 7.png');
        await page.keyboard.press('Escape');
        assert.ok(await search.evaluate(el => el === document.activeElement && !el.value));
        await search.fill('not searchable');
        assert.equal(await count.textContent(), 'No matching images');
        await search.press('Enter');
        assert.equal(await tiles.count(), 0);
        await panel.getByRole('button', {name: 'Clear image search'}).click();
        assert.equal(await count.textContent(), '1–6 of 14');
        assert.ok(await search.evaluate(el => el === document.activeElement && !el.value));
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Photo settings outside an event-restricted frame support keyboard choice, undo, redo and draft reload', async t => {
        const {page, editor, search, tiles, button, command, ready, stack, writes, browse, media} = await setup(t, 320, null, true);
        await page.setViewportSize({width: 320, height: 740});
        const before = await stack();
        const frame = editor.locator('[data-canvas-preview] iframe:visible');
        const controls = editor.getByRole('group', {name: 'Block preview controls'});
        await controls.waitFor();
        assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await frame.getAttribute('referrerpolicy'), 'no-referrer');
        const glyph = button('Photo settings').locator('svg[aria-hidden=true] path');
        assert.ok(await glyph.evaluate(path => {
            const box = path.getBoundingClientRect();
            return box.width >= 14 && box.height >= 12 && getComputedStyle(path).stroke !== 'none';
        }), 'the keyboard shortcut has a visible photo icon');
        await browse(() => button('Photo settings').press('Enter'));
        assert.ok(await media.locator('summary').evaluate(el => el === document.activeElement));
        await search.fill('sample');
        await search.press('Enter');
        assert.ok(await tiles.evaluate(el => el === document.activeElement));
        await page.keyboard.press('Enter');
        await ready();
        assert.equal((await stack())[0].image_url, sample);
        await command('undo');
        await ready();
        assert.deepEqual(await stack(), before);
        await command('redo');
        await ready();
        assert.equal((await stack())[0].image_url, sample);
        assert.deepEqual(writes(), []);
        await command('save');
        await page.waitForURL(/\/builder\/pages\/\d+#design-1$/);
        await ready();
        assert.equal((await stack())[0].image_url, sample);
        await button('Photo settings').press('Enter');
        // The native details toggle builds the site picker after the key event.
        await media.locator('[data-site-image][aria-pressed=true]').waitFor();
        assert.equal(await media.getByLabel('Choose from your media library').inputValue(), sample);
        assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(writes().length, 1);
    });

    test('Canvas photo search keeps the chosen image visible across reset, reopen and a real draft save', async t => {
        const {page, editor, media, panel, search, tiles, command, ready, stack, writes, toggle, browse} = await setup(t, 320);
        const image = editor.frameLocator('[data-canvas-preview] iframe:visible').locator('[data-selected] img').first();
        const searchInView = () => search.evaluate(el => {
            const clip = el.closest('.visual-fields').getBoundingClientRect();
            const rect = el.getBoundingClientRect();
            return rect.top >= clip.top - 1 && rect.bottom <= clip.bottom + 1;
        });
        await page.setViewportSize({width: 320, height: 740});
        await browse(() => image.click());
        assert.ok(await searchInView());
        await image.click();
        assert.ok(await searchInView(), 'clicking the photo again reveals the open picker');
        assert.ok(await media.locator('summary').evaluate(el => el === document.activeElement));
        await search.fill('sample');
        await search.press('Enter');
        assert.ok(await tiles.evaluate(el => el === document.activeElement));
        assert.notEqual((await stack())[0].image_url, sample);
        await page.keyboard.press('Enter');
        await ready();
        assert.equal((await stack())[0].image_url, sample);
        assert.equal(await tiles.getAttribute('aria-pressed'), 'true');
        await page.keyboard.press('Escape');
        const chosen = panel.locator('[aria-pressed=true]');
        assert.equal(await chosen.getAttribute('data-site-image'), sample);
        assert.equal(await panel.locator('[data-image-count]').textContent(), '13–14 of 14');
        await toggle();
        // A closed native details hides its accessible group before the queued
        // toggle handler physically removes the old picker. Wait for teardown.
        await media.locator('[data-media-quick]').waitFor({state: 'detached'});
        await toggle();
        await media.locator('[data-media-quick]').waitFor({state: 'visible'});
        assert.ok(await media.evaluate(details => details.open));
        assert.equal(await chosen.getAttribute('data-site-image'), sample);
        for (const [width, font] of [[320, 100], [320, 200], [768, 100], [1200, 200]]) {
            await page.setViewportSize({width, height: 740});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', font);
            assert.ok(await media.evaluate(details => details.open), 'the photo picker stays open at ' + width + 'px / ' + font + '%');
            assert.ok(await panel.evaluate(el => [el, ...el.querySelectorAll('div')]
                .every(node => node.scrollWidth <= node.clientWidth + 1)));
        }
        const select = media.getByLabel('Choose from your media library');
        assert.equal(await select.inputValue(), sample);
        await media.getByLabel('Image URL', {exact: true}).fill('');
        assert.equal(await select.inputValue(), '');
        assert.equal(await chosen.count(), 0);
        await select.selectOption(sample);
        await ready();
        assert.deepEqual(writes(), []);
        await command('save');
        await page.waitForURL(/\/builder\/pages\/\d+#design-1$/);
        await ready();
        assert.equal((await stack())[0].image_url, sample);
        await toggle();
        await chosen.waitFor();
        assert.equal(await search.count(), 0, 'the one-photo list stays compact');
        assert.equal(writes().length, 1);
    });

    test('Canvas photo search follows a gallery selection from the native picker and respects the twelve-photo limit', async t => {
        const {editor, media, panel, search, tiles, ready, command, stack, writes, browse} = await setup(t);
        await command('add');
        await editor.locator('[data-palette-search]').fill('Gallery');
        await editor.locator('[data-insert=gallery]').first().press('Enter');
        await ready();
        await browse();
        const initial = Array.from({length: 11}, (_, i) => 'https://example.invalid/photo-' + i + '.png');
        await media.getByLabel('Image URLs, one per line (up to 12)').fill(initial.join('\n'));
        await search.fill('daylight');
        await media.getByLabel('Choose from your media library').selectOption(sample);
        await ready();
        assert.equal(await search.inputValue(), '');
        assert.equal(await panel.locator('[aria-pressed=true]').getAttribute('data-site-image'), sample);
        await search.fill('cafe');
        assert.match(await panel.locator('[data-image-note]').textContent(), /Remove an image/);
        assert.equal(await panel.locator('[data-site-image][aria-disabled=true]').count(), 6);
        await tiles.first().press('Enter');
        assert.deepEqual((await stack())[1].items, [...initial, sample]);
        await command('undo');
        await ready();
        assert.deepEqual((await stack())[1].items, initial);
        assert.deepEqual(writes(), []);
    });
}
