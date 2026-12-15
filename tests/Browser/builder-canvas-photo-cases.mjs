import assert from 'node:assert/strict';

export function registerCanvasPhotoCases({test, fixture, mount, origin, base}) {
    const sample = '/uploads/service-10/sample.png';

    async function setup(t, width = 1440) {
        const call = fixture(t);
        const {context, unexpected, requests} = await mount(t, call, {width, js: true, dark: width < 600});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const {bytes} = await call({photo: true});
        await page.route(origin + '/uploads/service-10/shoot-*.png', route => route.fulfill({contentType: 'image/png', body: bytes}));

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
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        return {page, editor, media, panel, search, tiles, ready, command, stack, writes, toggle, browse};
    }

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
        await panel.waitFor({state: 'detached'});
        await toggle();
        assert.equal(await chosen.getAttribute('data-site-image'), sample);
        for (const [width, font] of [[320, 100], [320, 200], [768, 100], [1200, 200]]) {
            await page.setViewportSize({width, height: 740});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', font);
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
