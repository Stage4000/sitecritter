import assert from 'node:assert/strict';

export function registerImageReviewCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const cabin = '/assets/builder-demos/stay-hero.webp';
    const room = '/assets/builder-demos/stay-detail.webp';
    const plate = '/assets/builder-demos/table-detail.webp';
    const upload = '/uploads/service-10/sample.png';
    const hero = {type: 'hero', heading: 'Stay at Pine Lodge', image_url: cabin, image_alt: 'Our lodge',
        body: 'A quiet weekend above the lake.', image_focus: [42, 65]};
    const gallery = {type: 'gallery', heading: 'Around the lake', items: [room, cabin, plate],
        photo_settings: [null, {alt: 'Our lodge', caption: 'The west terrace', focus: [22, 81]}, {alt: ''}]};
    const cards = {type: 'cards', heading: 'Choose your adventure', items: [
        {heading: 'Mountain trail', body: 'A day on foot.'},
        {heading: 'Wild dinners', body: 'From the kitchen garden.', image_url: plate, image_alt: 'Squash and greens'},
    ]};
    const portrait = {type: 'testimonials', heading: 'Our guests', quotes: [
        {name: 'Jane Hall', quote: 'We will be back!', image_url: upload, image_alt: ''},
    ]};
    const story = {type: 'content', heading: 'The pine forest', body: 'Meet our guides before heading out.',
        image_url: cabin, image_alt: 'Under the trees'};
    const draft = {...hero, draft_only: true, heading: 'Next season'};
    const all = [hero, draft, gallery, cards, portrait, story];
    const focused = node => node.evaluate(el => document.activeElement === el);

    async function start(t, {width = 1440, blocks = all, touch = false, writes = []} = {}) {
        const call = fixture(t);
        const {pages} = await call({path});
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Pine Lodge', slug: '/', is_homepage: '1',
            access_revision: String(pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302, saved.body.slice(0, 140));
        const {context, requests, unexpected} = await mount(t, call, {width, touch, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await page.goto(origin + path + '#design');
        await ready();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const release = editor.locator('[data-release-panel]');
        const publish = () => editor.locator('[data-canvas-publish]').press('Enter');
        const trigger = release.locator('[data-release-images]');
        const panel = editor.locator('dialog.image-review[open]');
        const find = key => panel.locator('[data-images-' + key + ']');
        const items = find('list').locator('button');
        const loaded = () => panel.locator('[data-images-search]:enabled').waitFor();
        const open = async () => { await publish(); await trigger.press('Enter'); await loaded(); };
        const canvases = () => requests.filter(r => r.path === base + '/canvas');
        return {page, editor, stack, release, trigger, panel, find, items, ready, loaded, open, publish, canvases, call};
    }

    test('Page images verifies descriptions across five block types, undo, save and checked visitor output', async t => {
        const {page, editor, stack, release, trigger, panel, find, items, ready, open, publish, canvases, call} =
            await start(t, {writes: [[path, 200], [base + '/releases', 200]]});
        const before = await stack();
        await open();
        assert.ok(await focused(find('search')));
        assert.match(await trigger.textContent(), /7 images/);
        assert.equal(await items.count(), 7);
        assert.equal(await panel.getByText('Next season').count(), 0);
        assert.ok(!await find('back').isVisible());
        await items.first().locator('img').evaluate(image => image.decode());
        const count = canvases().length;
        const lodge = 'Pine Lodge with a stone terrace & covered porch';
        const portraitText = 'Jane at the trailhead';
        const salad = 'Pumpkin with <rosemary> & thyme';
        await find('search').fill('WEST TERRACE');
        assert.equal(await items.count(), 1);
        await find('search').press('ArrowDown');
        await page.keyboard.press('Enter');
        assert.ok(await focused(find('text')));
        assert.equal(await find('text').inputValue(), 'Our lodge');
        assert.equal(await find('text').getAttribute('maxlength'), '180');
        await find('text').fill(lodge);
        assert.equal(await find('copy').textContent(), 'Copy to 1 matching use');
        await find('copy').press('Enter');
        assert.equal(await find('apply').textContent(), 'Apply 2');
        await find('undo').press('Enter');
        assert.equal(await find('apply').textContent(), 'Apply 1');
        await find('copy').press('Enter');
        await find('search').fill('');
        await find('filter').selectOption('changed');
        assert.equal(await items.count(), 2);
        await find('filter').selectOption('reused');
        assert.equal(await items.count(), 5);
        await find('filter').selectOption('empty');
        assert.equal(await items.count(), 2);
        await find('search').press('Enter');
        await page.keyboard.press('End');
        await page.keyboard.press('Enter');
        assert.equal(await find('name').textContent(), 'Jane Hall');
        await find('text').fill(portraitText);
        await find('filter').selectOption('all');
        await items.nth(4).click();
        await find('text').fill(salad);
        assert.ok(!await find('copy').isVisible(), 'the empty description on the same file is independent');
        await items.nth(1).click();
        assert.match(await find('text').inputValue(), /Illustrated bedroom/);
        assert.equal(await find('status').textContent(), 'From library');
        await find('decorative').click();
        assert.equal(await find('status').textContent(), 'Decorative');
        await items.last().click();
        await find('text').fill('A forest clearing');
        assert.equal(await find('apply').textContent(), 'Apply 6');
        assert.ok(!await find('content').isVisible());
        assert.equal(canvases().length, count, 'local edits never submit individual descriptions');
        assert.deepEqual(await stack(), before);
        const expected = structuredClone(before);
        expected[0].image_alt = lodge;
        expected[2].photo_settings[0] = {alt: ''};
        expected[2].photo_settings[1].alt = lodge;
        expected[3].items[1].image_alt = salad;
        expected[4].quotes[0].image_alt = portraitText;
        expected[5].image_alt = 'A forest clearing';
        await find('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        await release.waitFor();
        assert.deepEqual(await stack(), expected);
        assert.ok(!await release.locator('[data-release-review]').isVisible());
        await release.locator('[data-release-close]').press('Enter');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), expected);
        const alternatives = [lodge, '', lodge, '', salad, portraitText, 'A forest clearing'];
        const descriptions = root => root.locator('main [data-builder-block] img').evaluateAll(list => list.map(i => i.alt));
        assert.deepEqual(await descriptions(editor.frameLocator('[data-canvas-preview] iframe:visible')), alternatives);

        await publish();
        await release.locator('[data-release-action]').press('Enter');
        await release.locator('[data-release-state][data-confirmed]').waitFor();
        await release.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const consent = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await consent.isChecked());
        await consent.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await descriptions(page), alternatives);
        assert.equal(await page.locator('.gallery-caption').textContent(), 'The west terrace');
        assert.equal(await page.locator('.gallery-card img').nth(1).evaluate(i => i.style.objectPosition), '22% 81%');
        assert.equal(await page.locator('rosemary, .image-review, [data-canvas-block]').count(), 0);
    });

    test('Page images uses keyboard search, discards edits and opens the correct Content controls', async t => {
        const more = structuredClone(all);
        more[3].items[0].image_url = room;
        const {page, editor, stack, trigger, publish, panel, find, items, loaded} = await start(t, {blocks: more});
        const original = await stack();
        const settings = editor.locator('[data-images-open]');
        await editor.locator('[data-canvas-setup]').press('Enter');
        await settings.press('Enter');
        await loaded();
        const search = find('search');
        await search.fill('No pictures match');
        assert.equal(await items.count(), 0);
        assert.ok(await find('detail').isHidden());
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        assert.ok(await focused(search));
        await search.press('ArrowDown');
        await page.keyboard.press('ArrowRight');
        assert.ok(await focused(items.nth(1)));
        await page.keyboard.press('End');
        assert.ok(await focused(items.last()));
        await page.keyboard.press('Home');
        await page.keyboard.press('Enter');
        await find('next').press('Enter');
        assert.match(await find('source').textContent(), /Photo 1/);
        await find('prev').press('Enter');
        await find('text').fill('A smaller lodge');
        await find('copy').press('Enter');
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(settings));
        assert.deepEqual(await stack(), original);

        await settings.press('Enter');
        await loaded();
        await search.fill('terrace');
        await find('content').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.equal(await editor.locator('#visual-section').inputValue(), '2');
        assert.ok(await focused(editor.locator('[data-visual-photo="1"][aria-pressed=true]')));
        const shortcut = editor.locator('[data-images-inspector]');
        await shortcut.press('Enter');
        await loaded();
        assert.match(await find('source').textContent(), /Photo 2/);
        await panel.press('Escape');
        assert.ok(await focused(shortcut));
        await editor.locator('[data-panel=design]').press('Enter');
        assert.ok(await shortcut.isHidden());
        await publish();
        await trigger.press('Enter');
        await loaded();
        await search.fill('Wild dinners');
        await find('content').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.equal(await editor.locator('#visual-section').inputValue(), '3');
        const picker = editor.locator('.visual-fields [data-editor-entry="1"] .studio-media-controls');
        assert.ok(await focused(picker.locator('summary')));
        assert.ok(await picker.evaluate(node => node.open));
        await shortcut.press('Enter');
        await loaded();
        assert.equal(await find('name').textContent(), 'Wild dinners');
        assert.ok(await focused(find('text')));
        await panel.press('Escape');
        assert.deepEqual(await stack(), original);
    });

    test('Page images validates UTF-8 and gallery length, protects unrelated uses and preserves sparse settings', async t => {
        const repeat = {type: 'gallery', heading: 'Rooms', items: [room, cabin, room]};
        const {open, stack, panel, find, items, canvases, ready} = await start(t, {blocks: [hero, repeat, gallery]});
        const original = await stack();
        await open();
        const count = canvases().length;
        await find('text').fill('a'.repeat(181));
        assert.ok(!await find('copy').isVisible(), 'never truncate a hero description for the gallery');
        await find('text').fill('雪'.repeat(134));
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('error').textContent(), /Shorten/);
        await items.last().click();
        await find('fix').click();
        assert.equal(await find('text').inputValue(), '雪'.repeat(134));
        await find('before').locator('summary').press('Enter');
        assert.equal(await find('before').locator('p').textContent(), 'Our lodge');
        await find('text').fill('Two\nlines');
        assert.match(await find('error').textContent(), /single line/);
        await find('reset').click();
        assert.equal(await find('text').inputValue(), 'Our lodge');
        assert.ok(await find('apply').isDisabled());
        await items.nth(3).click();
        await find('text').fill('Garden room, looking west');
        await items.nth(1).click();
        await find('text').fill('The lake room');
        assert.equal(await find('copy').textContent(), 'Copy to 1 matching use');
        await find('copy').click();
        assert.equal(canvases().length, count);
        await find('apply').click();
        await panel.waitFor({state: 'detached'});
        await ready();
        original[1].photo_settings = [{alt: 'The lake room'}, null, {alt: 'Garden room, looking west'}];
        original[2].photo_settings[0] = {alt: 'The lake room'};
        assert.deepEqual(await stack(), original);
    });

    test('Page images keeps external images offline and rejects stale or mismatched responses before applying', async t => {
        const remote = {...story, image_url: 'https://example.org/private.jpg?secret=abc'};
        const {page, stack, publish, trigger, panel, find, items, loaded, ready, canvases, call} =
            await start(t, {blocks: [hero, remote]});
        const original = await stack();
        const canvas = '**/builder/canvas';
        const once = handler => page.route(canvas, handler, {times: 1});
        await publish();
        await once(route => route.fulfill({status: 503, body: '{}'}));
        await trigger.press('Enter');
        await find('retry').waitFor();
        assert.match(await find('notice').textContent(), /preview/);
        await find('retry').press('Enter');
        await loaded();
        await items.nth(1).click();
        assert.match(await find('photo').textContent(), /External image hidden/);
        assert.equal(await panel.locator('img[src*="example.org"]').count(), 0);
        assert.doesNotMatch(await panel.innerText(), /secret=|private\.jpg/);
        await find('text').fill('A wooded glade');
        const result = canvases().at(-1).result;
        await once(route => route.fulfill({status: 200, contentType: 'application/json', body: result.bytes}));
        await find('apply').press('Enter');
        await find('retry').waitFor();
        assert.match(await find('notice').textContent(), /didn’t match/);
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), original);

        const changeRevision = () => page.locator('[name=access_revision]').evaluate(el => { el.value = '987654'; });
        await once(async route => {
            await changeRevision();
            const form = Object.fromEntries(new URLSearchParams(route.request().postData()));
            const proposed = await call({path: base + '/canvas', method: 'POST', form});
            assert.equal(proposed.status, 200);
            await route.fulfill({json: JSON.parse(proposed.body)});
        });
        await find('retry').click();
        await find('notice').getByText(/page changed/).waitFor();
        assert.ok(await find('apply').isDisabled());
        await panel.press('Escape');
        await ready();
        assert.ok(await focused(trigger));
        assert.deepEqual(await stack(), original);
    });

    test('Page images guards pending saves and page-size limits and never appears for members or hidden photos', async t => {
        for (const mode of ['draft', 'members', 'pending']) {
            await t.test(mode, async t => {
                const blocks = mode === 'draft' ? [draft, {type: 'content', heading: 'About', body: 'By the lake.'}] : [hero];
                const {page, editor, stack, ready, publish, trigger, panel, find, loaded, canvases} = await start(t, {blocks});
                const before = await stack();
                if (mode === 'members') {
                    await editor.locator('[data-canvas-done]').click();
                    await page.locator('[name=access_visibility]').selectOption('members');
                    await page.locator('[data-builder-content-link]').click();
                    await ready();
                }
                if (mode !== 'pending') {
                    await editor.locator('[data-canvas-setup]').press('Enter');
                    assert.ok(await editor.locator('[data-images-open]').isHidden());
                    await publish();
                    assert.ok(await trigger.isHidden());
                    return;
                }
                await publish();
                const form = page.locator('#builder-editor-form');
                await form.evaluate(el => el.setAttribute('aria-busy', 'true'));
                await trigger.press('Enter');
                assert.match(await find('notice').textContent(), /finish saving/);
                await form.evaluate(el => el.removeAttribute('aria-busy'));
                await find('retry').click();
                await loaded();
                await find('text').fill('A snowy cabin');
                const count = canvases().length;
                const limit = Number(await page.locator('[data-stack-input]').getAttribute('data-page-limit'));
                assert.ok(limit > 0);
                await form.evaluate((el, size) => {
                    const field = document.createElement('input');
                    field.name = 'over_budget';
                    field.value = '雪'.repeat(Math.ceil(size / 3));
                    el.append(field);
                }, limit);
                await find('apply').press('Enter');
                assert.match(await find('notice').textContent(), /too large to save/);
                assert.equal(canvases().length, count);
                await form.evaluate(el => { el.dataset.draftPaused = 'true'; });
                assert.match(await find('notice').textContent(), /page changed/);
                assert.ok(await find('apply').isDisabled());
                await panel.press('Escape');
                assert.deepEqual(await stack(), before);
            });
        }
    });

    test('Page images keeps search and editing reachable at phone, tablet, desktop and enlarged sizes', async t => {
        const long = 'Lakeside'.repeat(11);
        const {page, panel, open, stack, find, items, trigger} = await start(t, {
            width: 390, touch: true, blocks: [{...hero, heading: long}, gallery, portrait],
        });
        const assertFit = async () => {
            const overflow = await panel.evaluate(root => {
                const nodes = [root, ...root.querySelectorAll('header, footer, section, button, [data-images-list], .image-review-body')];
                return nodes.filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1)
                    .map(el => [el.className || el.tagName, el.clientWidth, el.scrollWidth]);
            });
            assert.deepEqual(overflow, []);
        };
        const before = await stack();
        await open();
        for (const [width, height, zoom] of [[320, 640, 100], [390, 844, 100], [768, 920, 100],
            [1200, 800, 100], [1440, 900, 100], [1024, 720, 200], [667, 375, 100], [320, 640, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', zoom);
            if (await find('back').isVisible()) await find('back').tap();
            await assertFit();
            assert.ok(await items.locator('small').evaluateAll(labels => labels.every(label =>
                label.scrollWidth <= label.clientWidth + 1 && label.scrollHeight <= label.clientHeight + 1)),
                'keep the item number visible even in a narrow gallery');
            const preview = await items.first().locator('.image-swatch').boundingBox();
            assert.ok(preview.height >= 78 && preview.width > 100, 'the grid keeps photos readable when rows exceed the viewport');
            await items.first().tap();
            await find('text').fill('Snow falls on the cabin porch');
            await assertFit();
            await find('reset').tap();
            assert.equal(await find('text').inputValue(), 'Our lodge');
            await find('next').tap();
            assert.match(await find('source').textContent(), /Gallery/);
            if (await find('back').isVisible()) await find('back').tap();
        }
        await find('close').tap();
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(trigger));
        assert.deepEqual(await stack(), before);
    });

    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') {
        test('Page images reviews every authored image placement and verifies one complete edit per batch',
            {timeout: 900000}, async t => {
                const {page, call, editor, ready, stack, panel, items, find, open} = await start(t);
                const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(el => JSON.parse(el.textContent));
                assert.ok(catalog.length >= 1000);
                assert.equal(new Set(catalog.map(entry => entry.id)).size, catalog.length);
                // Use the stored schema and the rendered canvas as independent checks
                // on the number, order and specific destinations of the edits.
                const photos = block => {
                    if (block.type === 'gallery') return block.items;
                    return (block.quotes || block.items || [block]).flatMap(item => item.image_url || []);
                };
                const designs = catalog.filter(entry => photos(entry.content).length);
                assert.ok(designs.length > 0);
                let total = 0;
                for (let offset = 0; offset < designs.length; offset += 15) {
                    const batch = designs.slice(offset, offset + 15);
                    const blocks = batch.map(entry => entry.content);
                    const sources = blocks.flatMap(photos);
                    const ids = batch.map(entry => entry.id).join(', ');
                    await page.goto('about:blank');
                    const current = (await call({path})).pages.find(p => Number(p.id) === 1);
                    const saved = await call({path, method: 'POST', form: {
                        _csrf: 'authoring-release-token', title: 'Review photos', slug: '/', is_homepage: '1',
                        access_revision: String(current.current_revision_id), content_mode: 'blocks',
                        block_stack_json: JSON.stringify(blocks),
                    }});
                    assert.equal(saved.status, 302, ids);
                    await page.goto(origin + path + '#design');
                    await ready();
                    const expected = await stack();
                    await open();
                    assert.equal(await items.count(), sources.length, ids);
                    assert.deepEqual(await items.locator('img').evaluateAll(list => list.map(img => img.getAttribute('src'))), sources, ids);
                    for (const width of [320, 768, 1200]) {
                        await page.setViewportSize({width, height: 850});
                        assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1), ids);
                        assert.ok(await items.evaluateAll(list => list.every(node =>
                            node.scrollWidth <= node.clientWidth + 1 && node.querySelector('.image-swatch').clientHeight >= 78)), ids);
                    }
                    const alternatives = sources.map((_, index) => 'Page image ' + (total + index + 1));
                    await items.evaluateAll((buttons, descriptions) => {
                        const input = document.querySelector('.image-review[open] [data-images-text]');
                        buttons.forEach((button, i) => {
                            button.click();
                            input.value = descriptions[i];
                            input.dispatchEvent(new Event('input', {bubbles: true}));
                        });
                    }, alternatives);
                    assert.equal(await find('apply').textContent(), 'Apply ' + sources.length, ids);
                    await find('apply').press('Enter');
                    await panel.waitFor({state: 'detached'});
                    await ready();
                    let index = 0;
                    for (const block of expected) {
                        if (block.type === 'gallery') {
                            block.photo_settings = block.items.map((_, i) => ({
                                ...block.photo_settings?.[i], alt: alternatives[index++],
                            }));
                        } else {
                            for (const row of block.items || block.quotes || [block]) {
                                if (row.image_url) row.image_alt = alternatives[index++];
                            }
                        }
                    }
                    assert.deepEqual(await stack(), expected, ids);
                    const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
                    assert.deepEqual(await frame.locator('main [data-builder-block] img')
                        .evaluateAll(list => list.map(img => img.alt)), alternatives, ids);
                    total += sources.length;
                }
                t.diagnostic(designs.length + ' distinct designs · ' + total + ' image placements · 320, 768 and 1200px');
            });
    }
}
