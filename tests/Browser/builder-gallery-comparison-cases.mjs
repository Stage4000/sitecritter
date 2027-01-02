import assert from 'node:assert/strict';

export function registerGalleryComparisonCases({test, open, gallery, first, second, sample, mount, origin, publicOrigin, base}) {
    const title = 'Let visitors compare photos';
    const trigger = scope => scope.getByRole('button', {name: 'Compare photos', exact: true});
    const dialog = scope => scope.getByRole('dialog', {name: 'Compare photos'});
    const focused = element => element.evaluate(el => el === el.ownerDocument.activeElement);
    const publish = async page => {
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
    };

    test('Gallery comparison goes from inspector to a checked site without modifying crops or captions', async t => {
        const literal = 'Inside & out <b>studio</b>';
        const {page, editor, command, stack, ready, writes, call} = await open(t, [{
            ...gallery, items: [first, second, sample], photo_settings: [
                {caption: literal, focus: [30, 65]}, {alt: '', caption: 'Wood & linen'},
                {alt: 'Green painting', caption: 'Courtyard'},
            ],
        }], 390);
        const original = await stack();
        const option = editor.getByRole('checkbox', {name: title});
        const trial = editor.getByRole('button', {name: 'Try comparison'});
        assert.ok(!await option.isChecked());
        assert.ok(!await trial.isVisible());
        await option.press('Space');
        await ready();
        const desired = structuredClone(original);
        desired[0].style.compare_photos = true;
        assert.deepEqual(await stack(), desired);
        await trial.press('Enter');
        const panel = dialog(page);
        const divider = panel.getByRole('slider', {name: 'Photo divider'});
        await divider.waitFor();
        assert.ok(await focused(panel.getByRole('button', {name: 'Close comparison'})));
        assert.ok(await panel.locator('img').first().getAttribute('alt'));
        assert.equal(await panel.locator('img').last().getAttribute('alt'), '');
        await divider.press('ArrowLeft');
        assert.equal(await divider.inputValue(), '49');
        assert.equal(await divider.getAttribute('aria-valuetext'), '49% left photo, 51% right photo');
        await panel.getByLabel('Right photo').selectOption('2');
        await divider.waitFor();
        assert.equal(await panel.locator('img').last().getAttribute('alt'), 'Green painting');
        assert.equal(await panel.locator('.sc-pair-caption').first().textContent(), literal);
        assert.equal(await panel.locator('b').count(), 0);
        await divider.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(trial));
        assert.deepEqual(await stack(), desired);
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        await command('Redo block change');
        await ready();
        assert.deepEqual(await stack(), desired);
        assert.deepEqual(writes(), []);
        await command('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), desired);
        assert.equal(writes().length, 1);

        await page.goto(origin + base + '/releases');
        const before = await call({path: base + '/releases'});
        await page.route(url => url.protocol === 'blob:' && url.origin === origin, route => route.continue());
        await page.locator('[data-review-walk]').press('Enter');
        const review = page.frameLocator('.wpv-viewport iframe:visible');
        await review.locator('[data-compare-photos]').waitFor();
        assert.equal(await page.locator('.wpv-viewport iframe:visible').getAttribute('sandbox'), 'allow-same-origin');
        if (page.context().browser().browserType().name() === 'webkit') {
            // No dead button when a scriptless frame cannot deliver events.
            assert.equal(await trigger(review).count(), 0);
        } else {
            await trigger(review).press('Enter');
            const pair = dialog(review);
            const range = pair.getByRole('slider');
            await range.waitFor();
            assert.ok(await pair.locator('img').evaluateAll(list =>
                list.length === 2 && list.every(img => img.src.startsWith('blob:') && img.naturalWidth)));
            await range.press('Escape');
            // A closed dialog drops out of the role locator before its queued
            // close event removes the range input. Wait for actual DOM cleanup.
            await review.locator('dialog.sc-compare').waitFor({state: 'detached'});
            assert.ok(await focused(trigger(review)));
        }
        assert.equal(await review.locator('script, form, input:not([inert]), textarea:not([inert])').count(), 0);
        await page.getByRole('button', {name: 'Close website preview'}).press('Enter');
        const after = await call({path: base + '/releases'});
        assert.deepEqual([after.selectedId, after.audits], [before.selectedId, before.audits]);

        await publish(page);
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: true, touch: true});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(6500);
        await visitor.goto(publicOrigin + '/');
        const launch = trigger(visitor);
        const view = dialog(visitor);
        const range = view.getByRole('slider');
        const photos = view.locator('img');
        const alt = () => photos.evaluateAll(images => images.map(image => image.alt));
        await launch.tap();
        await range.waitFor();
        const left = await photos.first().getAttribute('alt');
        assert.ok(left);
        assert.deepEqual(await alt(), [left, '']);
        assert.equal(await photos.first().evaluate(img => getComputedStyle(img).objectFit), 'contain');
        const rect = await range.boundingBox();
        await range.tap({position: {x: rect.width * .25, y: rect.height / 2}});
        assert.ok(Number(await range.inputValue()) < 40);
        await range.press('End');
        assert.equal(await range.inputValue(), '100');
        await range.press('Home');
        assert.equal(await range.inputValue(), '0');
        const a = view.getByLabel('Left photo');
        const b = view.getByLabel('Right photo');
        assert.ok(await b.locator('option').first().isDisabled());
        await a.selectOption('2');
        await range.waitFor();
        assert.deepEqual(await alt(), ['Green painting', '']);
        await view.getByRole('button', {name: 'Swap sides'}).tap();
        await range.waitFor();
        assert.deepEqual(await alt(), ['', 'Green painting']);
        assert.deepEqual([await a.inputValue(), await b.inputValue()], ['1', '2']);
        await view.getByRole('button', {name: 'Side by side'}).press('Enter');
        assert.equal(await range.count(), 0);
        const l = await photos.first().boundingBox(), r = await photos.last().boundingBox();
        assert.ok(l.width > 0 && l.x + l.width <= r.x && l.y === r.y);
        for (const [width, scale] of [[320, 200], [768, 100], [1200, 200]]) {
            await visitor.setViewportSize({width, height: 790});
            await visitor.evaluate(value => document.documentElement.style.fontSize = value + '%', scale);
            assert.ok(await view.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        }
        await view.getByRole('button', {name: 'Divider'}).press('Space');
        await range.press('Escape');
        await view.waitFor({state: 'detached'});
        assert.ok(await focused(launch));
        assert.equal(visitor.url(), publicOrigin + '/');
        assert.equal(await visitor.locator('.gallery-card img').first().evaluate(img => img.style.objectPosition), '30% 65%');
        assert.deepEqual(unexpected, []);
        assert.ok(requests.every(r => r.method === 'GET'));

        const plain = await mount(t, call, {width: 390, js: false});
        const native = await plain.context.newPage();
        await native.goto(publicOrigin + '/');
        assert.equal(await trigger(native).count(), 0);
        assert.equal(await native.locator('.gallery-card img').count(), 3);
        assert.deepEqual(await native.locator('.gallery-caption').allTextContents(), [literal, 'Wood & linen', 'Courtyard']);
        assert.deepEqual(plain.unexpected, []);
    });

    test('Gallery comparison designs mix through keyboard insertion, editing, undo and a real checked release', async t => {
        const {page, editor, frame, stack, ready, caption, command, writes} = await open(t, [
            {type: 'content', heading: 'Field notes', body: 'Look at the materials, then explore the garden.'},
        ]);
        const tray = editor.locator('.visual-library');
        const search = tray.getByRole('searchbox', {name: 'Search blocks'});
        const designs = [
            ['Garden architecture · paired views', 'section-gallery-comparison-workboard', 320, 4],
            ['Ceramics · process and piece', 'section-gallery-whole-image-reader', 1200, 2],
        ];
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
            const block = (await stack()).at(-1);
            assert.equal(block.style.layout, layout);
            assert.equal(block.style.compare_photos, true);
            assert.equal(await frame.locator('[data-layout="' + layout + '"] .gallery-card').count(), count);
            assert.ok(await editor.getByLabel(title).isChecked());
        }
        const before = await stack();
        const text = 'Wheel marks below the rim';
        await caption.fill(text);
        await caption.blur();
        await ready();
        await command('Undo block change');
        await ready();
        assert.deepEqual(await stack(), before);
        await command('Redo block change');
        await ready();
        const desired = await stack();
        assert.equal(desired.at(-1).photo_settings[0].caption, text);
        assert.deepEqual(writes(), []);
        await command('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), desired);
        assert.equal(writes().length, 1);
        await publish(page);
        await page.goto(publicOrigin + '/');
        await trigger(page).last().waitFor();
        assert.equal(await trigger(page).count(), 2);
        for (const [width, scale] of [[320, 200], [390, 100], [768, 100], [1440, 100]]) {
            await page.setViewportSize({width, height: 820});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', scale);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            for (const [, layout] of designs) {
                const section = page.locator('[data-layout="' + layout + '"]');
                if (layout === 'section-gallery-whole-image-reader') {
                    const cards = section.locator('.gallery-card:has(> .gallery-caption)');
                    assert.equal(await cards.count(), 2);
                    assert.ok(await cards.evaluateAll(items => items.every(card => {
                        const image = card.querySelector('img').getBoundingClientRect();
                        const caption = card.querySelector('.gallery-caption').getBoundingClientRect();
                        return image.height > 0 && caption.height > 0 && image.bottom <= caption.top
                            && card.scrollHeight === card.clientHeight;
                    })), 'Each caption must follow its photo and fit inside its gallery card');
                }
                const launch = trigger(section);
                await launch.scrollIntoViewIfNeeded();
                assert.ok(await launch.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    return box.height >= 44 && box.left >= 0 && box.right <= innerWidth
                        && el.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
                }));
            }
        }
        // A visitor can already move to the next gallery while the first
        // dialog's close event is still queued. Cleanup must respect that move.
        const firstTrigger = trigger(page).first();
        const nextTrigger = trigger(page).last();
        await firstTrigger.press('Enter');
        const active = dialog(page);
        await active.getByRole('slider').waitFor();
        await nextTrigger.evaluate(next => {
            next.ownerDocument.querySelector('dialog.sc-compare[open]').close();
            next.focus();
        });
        await page.locator('dialog.sc-compare').waitFor({state: 'detached'});
        assert.ok(await focused(nextTrigger), 'cleanup must not take focus from the next gallery');
        for (const [, layout, , count] of designs) {
            const section = page.locator('[data-layout="' + layout + '"]');
            const originals = await section.locator('.gallery-card img').evaluateAll(images => images.map(image => image.src));
            assert.equal(new Set(originals).size, count);
            await trigger(section).press('Enter');
            const panel = dialog(page);
            await panel.getByRole('slider').waitFor();
            assert.deepEqual(await panel.locator('img').evaluateAll(images => images.map(image => image.src)), originals.slice(0, 2));
            if (count === 2) assert.equal(await panel.locator('.sc-pair-caption').first().textContent(), text);
            await panel.getByRole('button', {name: 'Close comparison'}).press('Space');
            // The native close event removes the dialog and restores focus later.
            // Complete that lifecycle before pressing Enter on the next gallery.
            await page.locator('dialog.sc-compare').waitFor({state: 'detached'});
            assert.ok(await focused(trigger(section)));
        }
    });

    test('Gallery comparison discards late failures and retries only the selected photo', async t => {
        const {page, call} = await open(t, [{
            ...gallery, style: {compare_photos: true},
            photo_settings: [null, {caption: 'Detail'}, {caption: 'Sample', alt: 'Three brush marks'}],
        }]);
        await publish(page);
        const published = await call({public: true, method: 'GET', path: '/'});
        const paths = published.body.match(/\/media\/[a-f0-9]{64}\.(?:webp|png)/g);
        assert.equal(paths.length, 3);
        const {context, requests, unexpected} = await mount(t, call, {width: 390, js: true});
        const visitor = await context.newPage();
        visitor.setDefaultTimeout(6500);
        const path = publicOrigin + paths[1];
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        const delay = async route => { await hold; await route.abort(); };
        await visitor.route(path, delay);
        const panel = dialog(visitor);
        const divider = panel.getByRole('slider');
        const picked = panel.getByLabel('Right photo');
        try {
            await visitor.goto(publicOrigin + '/', {waitUntil: 'domcontentloaded'});
            await trigger(visitor).press('Enter');
            await panel.getByText('Loading photos…').waitFor();
            assert.equal(await divider.count(), 0);
            const lost = visitor.waitForEvent('requestfailed', request => request.url() === path);
            await picked.selectOption('2');
            await divider.waitFor();
            release();
            await lost;
            await visitor.waitForLoadState('load');
            assert.equal(await panel.locator('img').last().getAttribute('alt'), 'Three brush marks');
            assert.equal(await panel.locator('.sc-pair-caption').last().textContent(), 'Sample');
            assert.ok(await divider.isVisible());
            await picked.selectOption('1');
            await panel.getByText('Couldn’t load photo 2.').waitFor();
            assert.equal(await divider.count(), 0);
            assert.equal(await panel.locator('.sc-pair-caption').last().textContent(), 'Detail');
            await visitor.unroute(path, delay);
            const retained = await panel.locator('img').first().elementHandle();
            await panel.getByRole('button', {name: 'Retry photos'}).press('Space');
            await divider.waitFor();
            assert.ok(await retained.evaluate(image => image.isConnected && image.naturalWidth > 0));
            assert.equal(await panel.locator('img').last().getAttribute('src'), paths[1]);
            assert.equal(await picked.inputValue(), '1');
            await divider.press('Escape');
            await panel.waitFor({state: 'detached'});
            assert.deepEqual(unexpected, []);
            assert.ok(requests.every(request => request.method === 'GET'));
        } finally {
            release();
        }
    });

    test('Gallery comparison ignores linked photos, explains insufficient choices and keeps the right missing item selected', async t => {
        const external = 'https://example.invalid/guest.jpg';
        const {page, editor, command, stack, ready, writes, frame, photo} = await open(t, [
            {...gallery, items: [first, second, external], style: {compare_photos: true}},
            {...gallery, items: [first, first, external], style: {compare_photos: true}},
        ], 390, second);
        const original = await stack();
        const cards = frame.locator('.gallery-card');
        await cards.nth(1).scrollIntoViewIfNeeded();
        await cards.nth(1).locator('.canvas-image-note').click();
        await editor.locator('[data-visual-photo="1"][aria-pressed=true]:focus').waitFor();
        await photo(2).getByText('Missing').waitFor();
        await command('Try comparison');
        const panel = dialog(page);
        await panel.getByText('Couldn’t load photo 2.').waitFor();
        assert.equal(await panel.getByRole('slider').count(), 0);
        assert.equal(await panel.locator('select').count(), 0);
        await page.unroute(origin + second);
        await panel.getByRole('button', {name: 'Retry photos'}).press('Enter');
        await panel.getByRole('slider').press('Escape');
        await panel.waitFor({state: 'detached'});
        await cards.last().locator('.canvas-image-note').click();
        await editor.locator('[data-visual-photo="2"][aria-pressed=true]:focus').waitFor();
        assert.equal(await editor.locator('#visual-section').inputValue(), '1');
        assert.equal(await editor.getByRole('button', {name: 'Try comparison'}).count(), 0);
        await editor.getByText(/^Use two different uploaded or sample photos/).waitFor();
        await cards.nth(1).locator('.gallery-caption').click();
        await editor.locator('[data-photo-caption] input:focus').waitFor();
        assert.equal(await editor.locator('#visual-section').inputValue(), '0');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });
}
