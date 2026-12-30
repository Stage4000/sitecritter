import assert from 'node:assert/strict';
import {registerGalleryEditorCases} from './builder-gallery-organize-cases.mjs';
import {registerGalleryDetailCases} from './builder-gallery-detail-cases.mjs';

export function registerGalleryViewCases({test, open, gallery, mount, first, second, base, origin, publicOrigin}) {
    const expand = 'Let visitors enlarge photos';
    const fit = 'Fit whole photos in tiles';
    const viewer = '[data-gallery-view]:popover-open';
    const publish = async page => {
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
    };
    const focused = target => target.evaluate(el => el === document.activeElement);

    registerGalleryEditorCases({test, open, gallery, first, second, base, origin, publicOrigin, publish, focused});
    registerGalleryDetailCases({test, open, gallery, mount, publicOrigin, publish, focused});

    test('Gallery viewer stays local in site review and supports keys and touch on the checked site', async t => {
        const caption = 'Ceramics & glaze <b>detail</b>';
        const {page, call, ready} = await open(t, [
            {...gallery, items: [first, second], style: {expand_photos: true},
                photo_settings: [null, {caption, alt: 'Glazed cup'}]},
            {...gallery, items: [second], style: {expand_photos: true}, photo_settings: [{caption: 'Only photo'}]},
            {type: 'form', heading: 'Visit us', enabled: true},
        ], 390);
        await ready();
        const path = base + '/releases';
        await page.goto(origin + path);
        const before = await call({path});
        // WebKit reports local object URLs to Playwright's request router.
        await page.route(url => url.protocol === 'blob:' && url.origin === origin, route => route.continue());
        await page.locator('[data-review-walk]').press('Enter');
        const frame = page.frameLocator('.wpv-viewport iframe:visible');
        const shot = where => where.locator('.gallery-zoom').first();
        const inspect = async where => {
            const trigger = shot(where);
            await trigger.press('Enter');
            const panel = where.getByRole('dialog', {name: 'Full photos'});
            const close = panel.getByRole('button', {name: 'Close photo'});
            await panel.waitFor();
            assert.ok(await focused(close));
            await close.press('ArrowRight');
            await panel.locator('img').waitFor({state: 'visible'});
            assert.equal(await panel.locator('img').getAttribute('alt'), 'Glazed cup');
            assert.equal(await panel.locator('p').textContent(), caption);
            assert.equal(await panel.locator('b').count(), 0);
            assert.equal(await panel.getByRole('status').textContent(), 'Photo 2 of 2');
            await panel.getByRole('button', {name: 'Next photo'}).press('Enter');
            assert.equal(await panel.getByRole('status').textContent(), 'Photo 1 of 2');
            await panel.getByRole('button', {name: 'Previous photo'}).press('Space');
            assert.equal(await panel.getByRole('status').textContent(), 'Photo 2 of 2');
            await close.press('Escape');
            await panel.waitFor({state: 'detached'});
            assert.ok(await focused(trigger));
        };
        if (page.context().browser().browserType().name() === 'webkit') {
            // In WebKit even a listener installed by the parent can be
            // suppressed inside the scriptless frame. Check native access.
            const button = shot(frame);
            await button.press('Enter');
            const popup = frame.locator(viewer);
            await popup.waitFor();
            assert.ok(await focused(popup.getByRole('button', {name: 'Close photo'})));
            assert.ok(await popup.locator('img').evaluate(img => img.complete && img.naturalWidth > 0));
            await page.keyboard.press('Escape');
            await popup.waitFor({state: 'hidden'});
            assert.ok(await focused(button));
        } else {
            await inspect(frame);
        }
        assert.equal(await frame.locator('script, form, input:not([inert]), textarea:not([inert])').count(), 0);
        assert.match(await frame.locator('img').first().getAttribute('src'), /^blob:/);
        assert.equal(await page.locator('.wpv-viewport iframe:visible').getAttribute('sandbox'), 'allow-same-origin');
        await page.getByRole('button', {name: 'Close website preview'}).press('Enter');
        const after = await call({path});
        assert.deepEqual([after.selectedId, after.audits], [before.selectedId, before.audits]);

        await publish(page);
        const {context, unexpected, requests} = await mount(t, call, {width: 390, js: true, touch: true});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(6500);
        const errors = [];
        visitor.on('pageerror', error => errors.push(error.message));
        await visitor.goto(publicOrigin + '/');
        await inspect(visitor);
        const panel = visitor.locator('.gallery-reader');
        await shot(visitor).tap();
        await panel.waitFor();
        const image = panel.locator('img');
        await image.waitFor();
        const pointer = (type, x, y = 40, id = 1) => image.dispatchEvent('pointer' + type, {
            pointerType: 'touch', isPrimary: id === 1, pointerId: id, clientX: x, clientY: y,
        });
        await pointer('down', 200);
        await pointer('up', 110, 220);
        await pointer('down', 200);
        await pointer('cancel', 180);
        await pointer('up', 80);
        await pointer('down', 200);
        await pointer('down', 80, 40, 2);
        await pointer('up', 80);
        assert.equal(await panel.getByRole('status').textContent(), 'Photo 1 of 2');
        await pointer('down', 200);
        await pointer('up', 80);
        assert.equal(await panel.getByRole('status').textContent(), 'Photo 2 of 2');
        await panel.getByRole('button', {name: 'Close photo'}).tap();
        await panel.waitFor({state: 'detached'});
        const tile = visitor.locator('.gallery-zoom').last();
        await tile.tap();
        assert.equal(await panel.locator('p').textContent(), 'Only photo');
        assert.equal(await panel.getByRole('button').count(), 1);
        await panel.getByRole('button', {name: 'Close photo'}).tap();
        await panel.waitFor({state: 'detached'});
        assert.equal(visitor.url(), publicOrigin + '/');
        assert.deepEqual(unexpected, []);
        assert.deepEqual(errors, []);
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Gallery viewer never pairs a late or unavailable photo with the wrong caption and retries in place', async t => {
        const {page, call} = await open(t, [{
            ...gallery, items: [first, second], style: {expand_photos: true},
            photo_settings: [{caption: 'Reception'}, {caption: 'Materials', alt: 'A desk with swatches'}],
        }]);
        await publish(page);
        const {context, unexpected, requests} = await mount(t, call, {width: 390, js: true});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(6500);
        const published = await call({public: true, method: 'GET', path: '/'});
        const paths = [...new Set(published.body.match(/\/media\/[0-9a-f]{64}\.webp/g))];
        assert.equal(paths.length, 2);
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        const delay = async route => {
            await hold;
            await route.abort();
        };
        await visitor.route(publicOrigin + paths[1], delay);
        const trigger = visitor.locator('.gallery-zoom').first();
        const panel = visitor.getByRole('dialog', {name: 'Full photos'});
        const photo = panel.locator('img');
        const close = panel.getByRole('button', {name: 'Close photo'});
        try {
            await visitor.goto(publicOrigin + '/', {waitUntil: 'domcontentloaded'});
            await trigger.press('Enter');
            await photo.waitFor();
            assert.equal(await photo.getAttribute('src'), publicOrigin + paths[0]);
            await close.press('ArrowRight');
            await panel.getByText('Loading photo…').waitFor();
            assert.equal(await photo.isVisible(), false);
            assert.equal(await panel.locator('p').textContent(), 'Materials');
            await close.press('ArrowLeft');
            await photo.waitFor();
            assert.equal(await panel.locator('p').textContent(), 'Reception');
            await close.press('ArrowRight');
            await panel.getByText('Loading photo…').waitFor();
        } finally {
            release();
        }
        const retry = panel.getByRole('button', {name: 'Try again'});
        await retry.waitFor();
        assert.equal(await photo.isVisible(), false);
        assert.ok(await panel.getByText('Photo unavailable. A desk with swatches').isVisible());
        assert.equal(await panel.locator('p').textContent(), 'Materials');
        await visitor.unroute(publicOrigin + paths[1], delay);
        await retry.press('Enter');
        await photo.waitFor();
        assert.equal(await photo.getAttribute('src'), publicOrigin + paths[1]);
        assert.ok(await photo.evaluate(img => img.naturalWidth > 0));
        assert.ok(await focused(close));
        await close.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(trigger));
        assert.deepEqual(unexpected, []);
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Gallery stories mix architecture, craft and music through the keyboard picker and checked site', async t => {
        const intro = {type: 'content', heading: 'Open studios', body: 'See the places that inspire the work.'};
        const {page, editor, frame, stack, ready, command, caption, call, writes} = await open(t, [intro]);
        const designs = [
            ['Courtyard photo window', 'section-gallery-image-window', 320, 4],
            ['Maker’s portfolio insets', 'section-gallery-context-insets', 768, 4],
            ['Listening room filmstrip', 'section-gallery-filmstrip', 1320, 2],
        ];
        const tray = editor.locator('.visual-library');
        const search = tray.getByRole('searchbox', {name: 'Search blocks'});
        for (const [name, layout, width, count] of designs) {
            await page.setViewportSize({width, height: 860});
            await editor.locator('[data-canvas-add]').press('Enter');
            await search.fill(name);
            await search.press('ArrowDown');
            const choice = tray.locator('[data-insert=gallery]:focus');
            assert.equal(await choice.locator('strong').textContent(), name);
            assert.match(await choice.locator('.studio-layout-sheet').getAttribute('src'), /\/block-layouts-3\.webp/);
            await page.keyboard.press('Enter');
            await ready();
            const inserted = (await stack()).at(-1);
            assert.equal(inserted.style.layout, layout);
            assert.equal(inserted.style.expand_photos, true);
            assert.equal(inserted.items.length, count);
            assert.equal(await frame.locator('[data-layout="' + layout + '"] .gallery-card').count(), count);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        const before = await stack();
        const custom = 'Listening booth · original sleeve';
        await caption.fill(custom);
        await caption.blur();
        await ready();
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), before);
        await command('Redo block change');
        await ready();
        const saved = await stack();
        assert.equal(saved.at(-1).photo_settings[0].caption, custom);
        assert.equal(writes().length, 0);
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), saved);
        assert.equal(writes().length, 1);

        await publish(page);
        const {context, unexpected, requests} = await mount(t, call, {width: 320, js: true, touch: true});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(6500);
        await visitor.goto(publicOrigin + '/');
        const tiles = visitor.locator('.gallery-card img');
        const originals = await tiles.evaluateAll(images => images.map(img => img.getAttribute('src')));
        assert.equal(new Set(originals).size, 10);
        assert.ok(originals.every(url => /^\/media\/[0-9a-f]{64}\.webp$/.test(url)));
        for (const [width, zoom] of [[320, 200], [390, 100], [768, 100], [1320, 100]]) {
            await visitor.setViewportSize({width, height: 860});
            await visitor.evaluate(zoom => { document.documentElement.style.fontSize = zoom + '%'; }, zoom);
            assert.ok(await visitor.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            for (const [, layout] of designs) {
                const section = visitor.locator('[data-layout="' + layout + '"]');
                assert.ok(await section.locator('h2,.gallery-caption').evaluateAll(nodes =>
                    nodes.every(el => el.getClientRects().length && el.scrollWidth <= el.clientWidth + 1)));
            }
        }
        const rail = visitor.getByRole('region', {name: 'Photo gallery'});
        const view = rail.getByRole('button', {name: 'Enlarge photo 1 of 2'});
        const panel = visitor.getByRole('dialog', {name: 'Full photos'});
        await view.press('Enter');
        await panel.waitFor();
        assert.equal(await panel.locator('p').textContent(), custom);
        assert.equal(await panel.locator('img').getAttribute('src'), publicOrigin + originals[8]);
        await panel.getByRole('button', {name: 'Previous photo'}).tap();
        assert.equal(await panel.locator('img').getAttribute('src'), publicOrigin + originals[9]);
        await visitor.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(view));
        assert.deepEqual(unexpected, []);
        assert.ok(requests.every(r => r.method === 'GET'));
    });

    test('Gallery viewer preserves composition through undo, save, checked publication and a scriptless visitor', async t => {
        const caption = 'Hazel & oak <studio> “open”';
        const photo = {focus: [15, 80], alt: 'Garden table', caption};
        const {page, editor, ready, frame, command, writes, stack, call} = await open(t, [
            {...gallery, items: [first, second], photo_settings: [photo, {alt: ''}]},
            {...gallery, style: {layout: 'archive-storyboard', expand_photos: true}},
        ]);
        const toggle = name => editor.getByRole('checkbox', {name, exact: true});
        const tile = frame.locator('.gallery-card').first();
        const position = () => tile.locator('img').evaluate(img => [getComputedStyle(img).objectFit, getComputedStyle(img).objectPosition]);
        const before = await stack();
        assert.deepEqual(await position(), ['cover', '15% 80%']);
        await toggle(fit).press('Space');
        await ready();
        assert.deepEqual(await position(), ['contain', '50% 50%']);
        const savedCrop = editor.getByText('Your focus points are saved.', {exact: false});
        assert.equal(await savedCrop.isVisible(), true);
        await toggle(expand).press('Space');
        await ready();
        assert.equal(await tile.locator('.gallery-zoom').count(), 1);
        await tile.locator('img').click();
        assert.equal(await editor.locator('[data-visual-photo="0"]').first().getAttribute('aria-pressed'), 'true');
        await command('Undo block change');
        await ready();
        assert.equal((await stack())[0].style.expand_photos, undefined);
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), before);
        assert.equal(await savedCrop.isVisible(), false);
        assert.deepEqual(await position(), ['cover', '15% 80%']);
        await command('Redo block change');
        await ready();
        await command('Redo block change');
        await ready();
        const expected = await stack();
        assert.deepEqual(expected[0].photo_settings[0], photo);
        assert.equal(expected[0].style.fit_photos, true);
        assert.equal(expected[0].style.expand_photos, true);
        assert.equal(writes().length, 0);
        await editor.locator('[data-canvas-save]').click();
        await editor.locator('[data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), expected);
        assert.ok(await toggle(expand).isChecked());
        assert.ok(await toggle(fit).isChecked());
        assert.equal(writes().length, 1);

        await publish(page);
        const {context, unexpected, requests} = await mount(t, call, {width: 320, js: false, touch: true});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(5000);
        await visitor.goto(publicOrigin + '/');
        const photos = visitor.locator('.gallery-card');
        assert.equal(await photos.count(), 5);
        const trigger = i => photos.nth(i).locator('.gallery-zoom');
        const popup = visitor.locator(viewer);
        const close = popup.getByRole('button', {name: 'Close photo'});
        for (const i of [0, 1, 2, 4]) {
            await trigger(i).press('Enter');
            await popup.waitFor();
            assert.ok(await focused(close));
            const original = photos.nth(i).locator('img');
            const full = popup.locator('img');
            const src = await original.getAttribute('src');
            assert.match(src, /^\/media\/[0-9a-f]{64}\.(webp|png)$/);
            assert.equal(await full.getAttribute('src'), src);
            assert.equal(await full.getAttribute('alt'), await original.getAttribute('alt'));
            // decode() can stay pending in a Firefox document with JavaScript
            // disabled. Check the actual resource and its laid-out size.
            await visitor.waitForFunction(() => {
                const img = document.querySelector('[data-gallery-view]:popover-open img');
                return img?.complete && img.naturalWidth > 0 && img.naturalHeight > 0 && img.width > 0 && img.height > 0;
            });
            assert.equal(await full.evaluate(img => getComputedStyle(img).objectFit), 'contain');
            if (i === 0) assert.equal(await popup.locator('p').textContent(), caption);
            if (i === 1) assert.equal(await full.getAttribute('alt'), '');
            if (i % 2) await close.press('Space');
            else await visitor.keyboard.press('Escape');
            await popup.waitFor({state: 'hidden'});
            assert.ok(await focused(trigger(i)));
        }
        await trigger(0).press('Enter');
        await popup.waitFor();
        await visitor.keyboard.press('Tab');
        assert.ok(await focused(trigger(1)));
        assert.ok(await popup.evaluate(el => getComputedStyle(el).opacity === '0'), 'Focus must not be obscured');
        await visitor.keyboard.press('Escape');
        assert.equal(visitor.url(), publicOrigin + '/');
        assert.deepEqual(unexpected, []);
        assert.ok(requests.every(r => r.method === 'GET'));
    });
}
