import assert from 'node:assert/strict';
import {registerGalleryViewCases} from './builder-gallery-view-cases.mjs';
import {registerGalleryComparisonCases} from './builder-gallery-comparison-cases.mjs';
import {registerPhotoCopyCases} from './builder-photo-copy-cases.mjs';
import {registerCanvasMediaCases} from './builder-canvas-media-cases.mjs';

export function registerCanvasGalleryCases({test, fixture, mount, origin, publicOrigin, base}) {
    const first = '/assets/builder-demos/studio-hero.webp';
    const second = '/assets/builder-demos/studio-detail.webp';
    const sample = '/uploads/service-10/sample.png';
    const gallery = {
        type: 'gallery', heading: 'Inside our studio', items: [first, second, sample],
        style: {layout: 'split'},
        photo_settings: [null, {caption: 'Natural materials'}, {alt: '', caption: 'Palette'}],
    };
    async function open(t, blocks = [gallery], width = 1440, unavailable = null) {
        const call = fixture(t);
        const path = base + '/pages/1';
        const before = await call({path});
        const saved = await call({method: 'POST', path, form: {
            _csrf: 'authoring-release-token', title: 'Studio tour', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 600});
        const page = await context.newPage();
        if (unavailable) await page.route(origin + unavailable, route => route.fulfill({status: 404, body: ''}));
        page.setDefaultTimeout(8000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const editor = page.locator('.visual-editor');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        const photo = n => editor.locator('[data-visual-photo]').nth(n - 1);
        const command = name => editor.getByRole('button', {name, exact: true}).press('Enter');
        const focus = editor.locator('.photo-surface:visible');
        const caption = editor.getByLabel('Caption', {exact: true});
        const access = editor.getByRole('combobox', {name: 'Accessibility', exact: true});
        await page.goto(origin + path + '#design');
        await ready();
        return {page, editor, frame, stack, ready, writes, photo, command, focus, caption, access, call};
    }

    registerGalleryViewCases({test, open, gallery, mount, first, second, base, origin, publicOrigin});
    registerCanvasMediaCases({test, open, origin, publicOrigin, base});
    registerGalleryComparisonCases({test, open, gallery, first, second, sample, mount, origin, publicOrigin, base});
    registerPhotoCopyCases({test, open, origin});

    test('Gallery captions, decorative images, focus and keyboard order survive undo, saving and checked publication', async t => {
        const {page, editor, frame, stack, ready, writes, photo, command, focus, caption, access} = await open(t);
        const original = await stack();
        const inherited = await frame.locator('.gallery-card img').first().getAttribute('alt');
        assert.ok(inherited);
        await frame.locator('.gallery-card img').nth(1).click();
        assert.equal(await photo(2).getAttribute('aria-pressed'), 'true');
        assert.equal(await caption.inputValue(), 'Natural materials');
        await photo(2).press('ArrowRight');
        assert.equal(await access.inputValue(), 'decorative');
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.press('Tab');
        assert.equal(await editor.locator('button:focus').getAttribute('aria-label'), 'Move image 2 earlier');
        assert.deepEqual(await stack(), original);

        await frame.locator('.gallery-caption').first().click();
        assert.ok(await caption.evaluate(input => input === document.activeElement));
        await caption.fill('Oak, linen & stone');
        await access.selectOption('custom');
        assert.equal((await stack())[0].photo_settings[1].alt, undefined, 'An empty custom field should retain the library description');
        await editor.getByLabel('Image description (alt text)').fill('Green pencil on pale wood');
        await editor.locator('.photo-focus summary').press('Enter');
        await focus.press('ArrowLeft');
        await focus.press('Shift+ArrowDown');
        await ready();
        assert.equal(await frame.locator('.gallery-card img').nth(1).evaluate(img => img.style.objectPosition), '45% 51%');
        assert.equal(await photo(2).locator('img').evaluate(img => img.style.objectPosition), '45% 51%');
        const settings = {alt: 'Green pencil on pale wood', caption: 'Oak, linen & stone', focus: [45, 51]};
        assert.deepEqual((await stack())[0].photo_settings[1], settings);

        await photo(2).press('Alt+ArrowLeft');
        await ready();
        assert.deepEqual((await stack())[0].items, [second, first, sample]);
        assert.equal(await photo(1).getAttribute('aria-pressed'), 'true');
        assert.equal(await frame.locator('.gallery-card img').first().getAttribute('alt'), settings.alt);
        await command('Undo block change');
        await ready();
        assert.deepEqual((await stack())[0].photo_settings, [null, settings, gallery.photo_settings[2]]);
        await command('Redo block change');
        await ready();
        const expected = await stack();
        assert.deepEqual(expected[0].photo_settings, [settings, null, gallery.photo_settings[2]]);
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').click();
        await editor.locator('[data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), expected);
        assert.equal(writes().length, 1);

        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const cards = page.locator('.gallery-card');
        assert.deepEqual(await cards.locator('img').evaluateAll(images => images.map(img => img.alt)),
            [settings.alt, inherited, '']);
        assert.equal(await cards.first().locator('img').evaluate(img => getComputedStyle(img).objectPosition), '45% 51%');
        assert.equal(await page.locator('.photo-gallery,[data-canvas-block]').count(), 0);
        for (const width of [320, 768, 1200]) {
            await page.setViewportSize({width, height: 950});
            assert.deepEqual(await cards.locator('.gallery-caption').allTextContents(), [settings.caption, 'Palette']);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
    });

    test('Gallery replacement at capacity, cancellation and URL edits never exchange the wrong photo settings', async t => {
        const paths = [first, second, ...Array.from({length: 10}, (_, i) => 'https://images.example.invalid/p-' + i + '.jpg')];
        const data = paths.map((_, i) => ({caption: 'Scene ' + (i + 1), alt: 'Image at location ' + i, focus: [i, 55]}));
        const {editor, photo, stack, ready, writes, command} = await open(t, [{...gallery, items: paths, photo_settings: data}]);
        const original = await stack();
        await photo(2).press('Enter');
        await editor.locator('.photo-focus summary').press('Enter');
        await command('Replace image 2');
        const tile = editor.getByRole('button', {name: 'Replace with Synthetic sample.png'});
        assert.equal(await tile.getAttribute('aria-disabled'), 'false');
        assert.equal(await editor.evaluate(dialog => dialog.scrollTop), 0);
        await command('Cancel replacement');
        assert.deepEqual(await stack(), original);
        await command('Replace image 2');
        const link = editor.getByLabel('Replacement image URL');
        for (const value of ['javascript:void(0)', origin + '/uploads/service-99/photo.jpg', paths[3]]) {
            await link.fill(value);
            await link.press('Enter');
            assert.equal(await editor.locator('.photo-replace [role=status]').isVisible(), true);
            assert.deepEqual(await stack(), original);
        }
        await tile.press('Enter');
        await ready();
        assert.deepEqual((await stack())[0].items, [first, sample, ...paths.slice(2)]);
        assert.deepEqual((await stack())[0].photo_settings, [data[0], null, ...data.slice(2)]);
        assert.equal(await photo(2).getAttribute('aria-pressed'), 'true');
        assert.equal(await editor.locator('.studio-media-controls').evaluate(el => el.open), false);
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        await editor.locator('.studio-media-controls summary').press('Enter');
        await editor.getByLabel('Image URLs, one per line (up to 12)').fill([second, first, first].join('\n'));
        await ready();
        assert.deepEqual((await stack())[0].photo_settings, [data[1], data[0], null]);
        await photo(2).press('Enter');
        await command('Remove image 2');
        await ready();
        assert.deepEqual((await stack())[0].photo_settings, [data[1], null]);
        assert.deepEqual(writes(), []);
    });

    test('Gallery drafts never load cross-site or unrecognized local paths typed into the inspector', async t => {
        const {page, editor, photo, stack, ready, writes} = await open(t);
        const blocked = [
            '/uploads/service-55/private.png', '/uploads/service-55/../service-88/other.jpg',
            '/services/55/builder/project-media/' + 'a'.repeat(32),
            '/assets/builder-demos/unknown.webp', '/uploads/service-10/fake.svg',
        ];
        const seen = [];
        page.on('request', request => {
            if (request.resourceType() === 'image') seen.push(new URL(request.url()).pathname);
        });
        await editor.locator('.studio-media-controls summary').press('Enter');
        const urls = editor.getByLabel('Image URLs, one per line (up to 12)');
        await urls.fill([first, ...blocked].join('\n'));
        await editor.locator('[data-canvas-preview][aria-busy=false]').waitFor();
        assert.deepEqual((await stack())[0].items, [first, ...blocked], 'Leave invalid input available for correction');
        for (let i = 2; i <= blocked.length + 1; i++) {
            assert.equal(await photo(i).locator('img').count(), 0);
        }
        assert.deepEqual(seen.filter(path => path !== first && path !== second && path !== sample), []);
        await urls.fill([first, sample].join('\n'));
        await ready();
        assert.equal(await photo(2).locator('img').getAttribute('src'), sample);
        assert.deepEqual(writes(), []);
    });

    test('Gallery replaces linked photos without fetching them and restores library text after a decorative override', async t => {
        const {page, editor, frame, photo, command, caption, access, ready, stack, writes} = await open(t, [gallery], 390);
        await photo(3).press('Enter');
        await access.selectOption('library');
        await ready();
        assert.equal(await frame.locator('.gallery-card img').last().getAttribute('alt'), 'Private library metadata');
        await command('Replace image 3');
        await editor.getByLabel('Replacement image URL').fill('https://photos.example.invalid/garden.jpg');
        await command('Use link');
        await ready();
        await frame.getByText('External image hidden in this preview').click();
        assert.equal(await photo(3).getAttribute('aria-pressed'), 'true');
        assert.equal(await caption.inputValue(), '');
        assert.equal(await editor.locator('.photo-focus').count(), 0);
        assert.equal((await stack())[0].items[2], 'https://photos.example.invalid/garden.jpg');
        for (const [width, size] of [[320, 100], [320, 200], [768, 100], [1200, 200]]) {
            await page.setViewportSize({width, height: 790});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', size);
            await command('Replace image 3');
            assert.ok(await editor.evaluate(dialog => {
                const fields = dialog.querySelector('.visual-fields');
                return dialog.scrollTop === 0 && fields.scrollWidth <= fields.clientWidth + 1
                    && dialog.querySelector('.visual-header').getBoundingClientRect().top >= 0;
            }));
            await command('Cancel replacement');
        }
        assert.deepEqual(writes(), []);
    });

    test('Gallery keeps a canvas photo and its replacement action in reach, including missing and linked images', async t => {
        const items = [first, second, ...Array.from({length: 10}, (_, i) => 'https://example.invalid/scene-' + i + '.jpg')];
        const {page, editor, frame, ready, command, photo, stack, writes} = await open(t, [
            {type: 'gallery', heading: 'Inside our studio', items},
        ], 320, second);
        const before = await stack();
        await page.setViewportSize({width: 320, height: 740});
        const cards = frame.locator('.gallery-card');
        await cards.nth(1).getByText('Image unavailable').click();
        await photo(2).getByText('Missing').waitFor();
        assert.equal(await photo(2).getAttribute('aria-pressed'), 'true');
        assert.equal(await editor.locator('.photo-focus').count(), 0);
        await command('Replace image 2');
        const url = editor.getByLabel('Replacement image URL');
        await url.fill('https://example.invalid/unfinished.jpg');
        await url.press('Escape');
        assert.ok(await photo(2).evaluate(el => el === document.activeElement));
        assert.deepEqual(await stack(), before);

        await cards.last().getByText('External image hidden in this preview').click();
        assert.equal(await photo(12).getAttribute('aria-pressed'), 'true');
        for (const el of [photo(12), editor.getByRole('button', {name: 'Replace image 12'})]) {
            assert.ok(await el.evaluate(button => {
                const view = button.closest('.visual-fields').getBoundingClientRect();
                const box = button.getBoundingClientRect();
                return box.top >= view.top - 1 && box.bottom <= view.bottom + 1
                    && button.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
            }));
        }
        await command('Replace image 12');
        await command('Replace with Synthetic sample.png');
        await ready();
        assert.deepEqual((await stack())[0].items, [...items.slice(0, -1), sample]);
        assert.equal(await photo(12).getAttribute('aria-pressed'), 'true');
        for (const width of [320, 768]) {
            await page.setViewportSize({width, height: 900});
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            assert.ok(await editor.locator('.photo-tile').evaluateAll(tiles => tiles.every(tile =>
                tile.scrollWidth <= tile.clientWidth + 1 && tile.scrollHeight <= tile.clientHeight + 1)));
        }
        assert.deepEqual(writes(), []);
    });

    test('Card photo actions follow the selected entry and recover from missing or external previews', async t => {
        const items = [
            {heading: 'Workshop', body: 'A visit to our studio.', image_url: first, image_focus: [25, 60]},
            {heading: 'Garden', body: 'Early spring.', image_url: 'https://example.invalid/spring.jpg'},
            {heading: 'Kitchen', body: 'Fresh paint.', image_url: second},
        ];
        const {page, editor, frame, stack, ready, writes, command} = await open(t, [
            {type: 'cards', heading: 'Recent work', items},
        ], 390, second);
        const original = await stack();
        const cards = frame.locator('.builder-entry');
        const media = editor.locator('.studio-media:visible');
        const change = media.getByRole('button', {name: 'Replace image', exact: true});
        await cards.first().locator('img').click();
        assert.equal(await media.locator('.studio-images img').evaluate(img => img.style.objectPosition), '25% 60%');
        await cards.nth(1).getByText('External image hidden in this preview').click();
        assert.match(await change.textContent(), /External image/);
        assert.equal(await media.locator('.photo-focus').count(), 0);
        await cards.last().getByText('Image unavailable').click();
        await change.getByText('Image unavailable').waitFor();
        assert.equal(await media.locator('.photo-focus').count(), 0);
        await media.locator('.studio-media-controls summary').press('Enter');
        await change.press('Enter');
        assert.deepEqual(await stack(), original);
        await command('Use Synthetic sample.png');
        await ready();
        assert.equal(await change.getAttribute('aria-description'), null);
        assert.equal(await media.locator('.studio-images img').getAttribute('src'), sample);
        assert.equal(await media.locator('.photo-focus').count(), 1);
        assert.deepEqual((await stack())[0].items.map(item => item.image_url), [first, items[1].image_url, sample]);
        await command('Back to page editor');
        assert.equal(await page.locator('.photo-change').count(), 0);
        assert.deepEqual(writes(), []);
    });

    test('Gallery keeps the whole focus surface reachable when the phone dock changes size', async t => {
        const {page, editor, focus, stack, writes} = await open(t, [gallery], 320);
        const inView = () => page.waitForFunction(() => {
            const image = document.querySelector('.photo-surface img');
            if (!image?.naturalWidth) return false;
            const box = image.getBoundingClientRect();
            const dock = image.closest('.visual-inspector').getBoundingClientRect();
            const fields = image.closest('.visual-fields').getBoundingClientRect();
            return box.height >= 60 && box.top >= Math.max(dock.top, fields.top) - 1
                && box.bottom <= Math.min(dock.bottom, fields.bottom) + 1;
        });
        await page.setViewportSize({width: 320, height: 740});
        await editor.locator('.photo-focus summary').press('Enter');
        await inView();
        await focus.press('ArrowRight');
        await page.setViewportSize({width: 320, height: 568});
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await inView();
        await focus.press('Shift+ArrowDown');
        await inView();
        assert.deepEqual((await stack())[0].photo_settings[0].focus, [55, 51]);
        assert.deepEqual(writes(), []);
    });

    test('Image focus uses one history step per drag, resets on a changed source and follows a copied card', async t => {
        const {page, editor, frame, ready, writes, stack, focus, command} = await open(t, [
            {type: 'hero', heading: 'Open studio', image_url: first, image_alt: 'Studio'},
            {type: 'cards', heading: 'Materials', items: [{heading: 'Natural textiles', body: 'Handwoven', image_url: second}]},
        ]);
        await editor.locator('.photo-focus summary').click();
        await focus.locator('img[src]').evaluate(img => img.decode());
        const box = await focus.locator('img').boundingBox();
        await page.mouse.move(box.x + box.width / 4, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(box.x + box.width * .75, box.y + box.height * .25, {steps: 6});
        await page.mouse.up();
        await ready();
        assert.deepEqual((await stack())[0].image_focus, [75, 25]);
        await command('Undo block change');
        await ready();
        assert.equal((await stack())[0].image_focus, undefined);
        await command('Redo block change');
        await ready();
        await frame.locator('.hero-image img').first().click();
        await command('Use Synthetic sample.png');
        await ready();
        assert.equal((await stack())[0].image_focus, undefined);
        await editor.locator('#visual-section').selectOption('1');
        await editor.locator('.photo-focus summary:visible').press('Enter');
        await focus.press('ArrowUp');
        await ready();
        await command('Duplicate card 1');
        await ready();
        assert.deepEqual((await stack())[1].items.map(item => item.image_focus), [[50,45], [50,45]]);
        await editor.locator('.photo-focus summary:visible').press('Enter');
        await command('Reset focus');
        await ready();
        assert.deepEqual((await stack())[1].items[0].image_focus, [50,45]);
        assert.equal((await stack())[1].items[1].image_focus, undefined);
        assert.deepEqual(writes(), []);
    });
}
