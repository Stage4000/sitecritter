import assert from 'node:assert/strict';

export function registerPlacementCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const gallery = 'Chapter-break image essay';
    const layout = 'section-gallery-chapter-break-essay';
    const hero = {type: 'hero', heading: 'At the letterpress'};
    const text = heading => ({type: 'content', heading});
    const focused = target => target.evaluate(el => el === document.activeElement);

    async function start(t, {blocks = [hero, text('Our print shop')], width = 1440, touch = false, writes = []} = {}) {
        const call = fixture(t);
        const before = await call({path});
        const result = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Print weekends', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302, result.body.slice(0, 180));
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, touch, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.setDefaultTimeout(8500);
        page.on('pageerror', e => errors.push(e.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        await page.goto(origin + path + '#design');
        const editor = page.locator('.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await ready();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const open = () => editor.locator('[data-canvas-add]').press('Enter');
        const tray = editor.locator('.visual-library');
        const panel = editor.locator('.canvas-place[open]');
        const add = panel.locator('[data-place-add]');
        const position = panel.getByRole('combobox', {name: 'Position'});
        const index = () => position.evaluate(el => el.selectedIndex);
        const search = tray.locator('[data-palette-search]');
        const card = tray.locator('.studio-preset-card').filter({hasText: gallery});
        const grip = card.getByRole('button', {name: 'Place on page'});
        const placed = () => panel.locator('[data-place-add]:enabled').waitFor();
        const choose = async () => {
            await open();
            await search.fill(gallery);
            await grip.press('Enter');
            await placed();
        };
        const canvases = () => requests.filter(r => r.path === base + '/canvas').length;
        return {page, editor, ready, stack, open, tray, panel, add, position, index, search, card, grip, placed, choose, canvases, call};
    }

    test('Place block changes the shared insertion point without moving the active block or clearing search', async t => {
        const {page, editor, ready, stack, open, tray, search, card, grip, placed, index} = await start(t, {
            width: 390, touch: true, blocks: [hero, text('In the studio'), text('Open evenings')],
        });
        const original = await stack();
        await open();
        await search.fill(gallery);
        const reference = tray.getByRole('combobox', {name: 'Reference block'});
        await reference.selectOption({index: 2});
        assert.equal(await editor.locator('#visual-section').inputValue(), '0');
        await tray.getByRole('button', {name: 'Before', exact: true}).tap();
        await grip.tap();
        await placed();
        assert.equal(await index(), 2);
        await page.keyboard.press('Escape');
        assert.equal(await search.inputValue(), gallery);
        await tray.getByRole('button', {name: 'After', exact: true}).tap();
        await tray.locator('[data-select-many]').tap();
        const group = editor.locator('.block-selection[open]');
        assert.equal(await group.locator('#selection-position').evaluate(el => el.selectedIndex), 3);
        await page.keyboard.press('Escape');
        assert.equal(await reference.inputValue(), '2');
        await search.fill(gallery);
        await card.locator('[data-insert]').tap();
        await ready();
        const inserted = await stack();
        assert.deepEqual(inserted.slice(0, 3), original);
        assert.equal(inserted.at(-1).style.layout, layout);
    });

    test('Place block carries the exact insertion and device through preview, undo and a checked visitor release', async t => {
        const {page, editor, ready, stack, choose, panel, add, position, index, canvases, call} = await start(t, {
            writes: [[path, 200], [base + '/releases', 200]],
        });
        const title = 'A workshop by the river';
        const heading = editor.locator('.studio-heading-field input');
        await heading.fill(title);
        await ready();
        const original = await stack();
        const count = canvases();
        await choose();
        assert.ok(await focused(position));
        assert.equal(await index(), 1);
        const sheet = panel.frameLocator('iframe');
        assert.equal(await sheet.locator('h1').textContent(), title);
        assert.equal(await sheet.locator('a[href], script, form, input:not([inert])').count(), 0);
        assert.equal(await panel.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        await position.press('End');
        assert.equal(await index(), 2);
        await panel.locator('[data-place-size="390"]').press('Enter');
        assert.equal(await panel.locator('iframe').evaluate(el => el.contentWindow.innerWidth), 390);
        assert.equal(canvases(), count, 'Placement reused the existing draft');
        const trial = editor.locator('.block-try[open]');
        const show = panel.getByRole('button', {name: 'Preview here'});
        const preview = async () => {
            await show.press('Enter');
            await trial.locator('[data-try-add]:enabled').waitFor();
            const frame = trial.locator('iframe:visible');
            assert.equal(await frame.evaluate(el => el.contentWindow.innerWidth), 390);
            const chosen = frame.contentFrame().locator('[data-try-block]');
            assert.equal(await chosen.getAttribute('data-canvas-block'), '2');
            assert.equal(await chosen.getAttribute('data-layout'), layout);
        };
        await preview();
        await trial.getByRole('button', {name: 'Back to placement'}).press('Enter');
        assert.ok(await focused(show));
        assert.equal(await index(), 2);
        assert.deepEqual(await stack(), original);
        await add.press('Enter');
        await ready();
        assert.ok(await focused(editor.locator('#visual-section')));
        const selected = await stack();
        assert.deepEqual(selected.slice(0, 2), original);
        assert.equal(selected[2].style.layout, layout);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), selected);
        await heading.fill('In the print room');
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await page.locator('main :is(h1,h2)').allTextContents(), [title, 'Our print shop', 'In the print room']);
        assert.equal(await page.locator('main > section').last().getAttribute('data-layout'), layout);
        assert.equal(await page.locator('.place-slot,[data-space-row],[data-canvas-block]').count(), 0);
    });

    test('Place block keeps draft-only and incomplete sections at their real positions and restores filtered results on Escape', async t => {
        const {page, editor, stack, open, tray, panel, add, position, index, search, card, placed, ready} = await start(t, {
            blocks: [hero, {...text('Private notes'), draft_only: true}, {type: 'form', enabled: false}, text('Dates')],
        });
        const original = await stack();
        await open();
        await tray.locator('[data-place=before]').press('Enter');
        await search.fill(gallery);
        await search.press('ArrowDown');
        await page.keyboard.press('p');
        await placed();
        assert.equal(await index(), 0);
        assert.equal(await panel.locator('.place-slot').count(), 5);
        assert.deepEqual(await panel.frameLocator('iframe').locator('[data-unrendered]').allTextContents(),
            ['Text · Draft only', 'Contact form · No preview']);
        const order = panel.locator('.place-order button');
        await order.nth(3).click();
        assert.equal(await index(), 3);
        await page.keyboard.press('ArrowUp');
        assert.equal(await index(), 2);
        assert.ok(await focused(order.nth(2)));
        await page.keyboard.press('Escape');
        assert.ok(await focused(card.locator('[data-insert]')));
        assert.equal(await search.inputValue(), gallery);
        assert.deepEqual(await stack(), original);
        await page.keyboard.press('p');
        await placed();
        assert.equal(await index(), 0);
        await position.press('ArrowDown');
        await position.press('ArrowDown');
        await add.press('Enter');
        await ready();
        const blocks = await stack();
        assert.equal(blocks[2].style.layout, layout);
        assert.deepEqual([...blocks.slice(0, 2), ...blocks.slice(3)], original);
        await editor.locator('[data-canvas-undo]').click();
        assert.deepEqual(await stack(), original);
    });

    test('Place block can accept an alternative from Try on page at the proposed position', async t => {
        const {editor, open, panel, grip, placed, position, ready, stack} = await start(t);
        await open();
        await grip.press('Enter');
        await placed();
        await position.press('Home');
        await panel.locator('[data-place-try]').press('Enter');
        const trial = editor.locator('.block-try[open]');
        await trial.locator('[data-try-add]:enabled').waitFor();
        await trial.locator('[data-try-prev]').press('Enter');
        await trial.frameLocator('iframe:visible').locator('[data-try-block][data-layout="hero-invitation-running-start"]').waitFor();
        await trial.locator('[data-try-add]:enabled').press('Enter');
        await ready();
        assert.equal(await panel.count(), 0);
        assert.equal(await trial.count(), 0);
        assert.equal((await stack())[0].style.layout, 'hero-invitation-running-start');
        assert.ok(await focused(editor.locator('#visual-section')));
    });

    test('Place block checks saving, revision and the complete page byte limit again before adding', async t => {
        const {page, choose, panel, grip, placed, add, stack} = await start(t);
        const original = await stack();
        await choose();
        const form = page.locator('form:has([data-stack-input])');
        await form.evaluate(el => el.setAttribute('aria-busy', 'true'));
        assert.ok(await add.isDisabled());
        await form.evaluate(el => el.removeAttribute('aria-busy'));
        assert.ok(await add.isEnabled());
        const revision = form.locator('[name=access_revision]');
        const first = await revision.inputValue();
        await revision.evaluate(el => { el.value = '99999'; });
        await add.press('Enter');
        assert.ok(await add.isDisabled());
        assert.match(await panel.getByRole('status').innerText(), /page changed/);
        await page.keyboard.press('Escape');
        await revision.evaluate((el, value) => { el.value = value; }, first);
        await grip.press('Enter');
        await placed();
        const limit = Number(await page.locator('[data-stack-input]').getAttribute('data-page-limit'));
        await page.locator('[name=seo_description]').evaluate((el, bytes) => { el.value = 'é'.repeat(bytes / 2); }, limit);
        await add.press('Enter');
        assert.match(await panel.getByRole('status').innerText(), /too large to save/);
        assert.ok(await add.isDisabled());
        assert.deepEqual(await stack(), original);
    });

    test('Place block preserves member restrictions, single forms, ordinary insertion and multi-select', async t => {
        const {page, editor, ready, open, search, tray, stack} = await start(t, {blocks: [hero, {type: 'form', enabled: false}]});
        await open();
        await tray.locator('[data-library-category=form]').click();
        assert.ok(await tray.locator('[data-insert]').first().isDisabled());
        assert.equal(await tray.locator('.place-grip').count(), 0);
        await page.keyboard.press('Escape');
        await editor.locator('[data-canvas-done]').press('Enter');
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        await open();
        await search.fill(gallery);
        assert.equal(await tray.locator('.place-grip').count(), 0);
        await search.fill('Text section');
        await tray.locator('.place-grip').first().waitFor();
        await tray.locator('[data-select-many]').press('Enter');
        assert.equal(await tray.locator('.place-grip:visible').count(), 0);
        await page.keyboard.press('Escape');
        await search.fill('Text section');
        await tray.locator('.place-grip').first().waitFor();
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        assert.equal((await stack())[1].type, 'content');
    });

    for (const touch of [false, true]) {
        test('Place block cancels and scrolls a ' + (touch ? 'touch grip' : 'mouse thumbnail') + ' drag without stray insertions', async t => {
            const {page, editor, open, tray, card, grip, placed, panel, stack, ready} = await start(t, {
                blocks: [hero, ...Array.from({length: 9}, (_, i) => text('Workshop ' + (i + 1)))],
                width: touch ? 390 : 1440, touch,
            });
            if (touch) await page.setViewportSize({width: 390, height: 780});
            const original = await stack();
            await open();
            const session = await page.context().newCDPSession(page);
            const send = (type, ...touchPoints) => session.send('Input.dispatchTouchEvent', {type, touchPoints});
            const move = (x, y) => touch ? send('touchMove', {x, y}) : page.mouse.move(x, y, {steps: 4});
            const drop = () => touch ? send('touchEnd') : page.mouse.up();
            const drag = async () => {
                const trigger = touch ? grip : card.locator('[data-insert]');
                await trigger.click({trial: true});
                const box = await trigger.boundingBox();
                const x = box.x + box.width / 2, y = box.y + box.height / 2;
                if (touch) await send('touchStart', {x, y});
                else {
                    await page.mouse.move(x, y);
                    await page.mouse.down();
                }
                await move(x, y + 30);
                await placed();
                const area = await panel.locator('.place-scroll').boundingBox();
                await move(area.x + area.width / 2, area.y + area.height - 5);
            };
            await drag();
            if (touch) await send('touchCancel');
            else {
                await page.keyboard.press('Escape');
                await drop();
            }
            await panel.waitFor({state: 'detached'});
            assert.ok(await tray.isVisible());
            assert.deepEqual(await stack(), original);
            await drag();
            await move(32, 28);
            await drop();
            await panel.waitFor({state: 'detached'});
            assert.deepEqual(await stack(), original);
            await drag();
            await panel.locator('.place-slot[data-current]:last-child').waitFor();
            assert.ok(await panel.locator('.place-scroll').evaluate(el => el.scrollTop > 0));
            assert.deepEqual(await stack(), original);
            await drop();
            await ready();
            const added = await stack();
            assert.deepEqual(added.slice(0, -1), original);
            assert.equal(added.at(-1).style.layout, layout);
            await editor.locator('[data-canvas-undo]').press('Enter');
            assert.deepEqual(await stack(), original);
        });
    }

    test('Place block can drag the selected thumbnail after returning from its full preview', async t => {
        const {page, editor, choose, panel, index, ready, stack} = await start(t);
        await choose();
        const original = await stack();
        await panel.locator('[data-place-try]').press('Enter');
        await editor.locator('[data-try-add]:enabled').waitFor();
        await page.keyboard.press('Escape');
        const thumbnail = panel.locator('.place-sample');
        await thumbnail.click();
        assert.equal(await index(), 1, 'Clicking the selected thumbnail keeps the current position');
        const from = await thumbnail.boundingBox();
        const to = await panel.locator('.place-slot').last().boundingBox();
        await page.mouse.move(from.x + 24, from.y + 24);
        await page.mouse.down();
        await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, {steps: 8});
        assert.ok(await panel.locator('.place-drag').isVisible());
        assert.equal(await index(), 2);
        await page.mouse.up();
        await ready();
        const result = await stack();
        assert.deepEqual(result.slice(0, 2), original);
        assert.equal(result.at(-1).style.layout, layout);
    });

    test('Place block keeps screen targets aligned at phone and desktop widths, in landscape and with 200% text', async t => {
        const {page, open, grip, panel, placed, index, ready, stack} = await start(t, {width: 390, touch: true});
        await open();
        await grip.tap();
        await placed();
        for (const [width, height, zoom] of [[320, 640, 1], [768, 950, 1], [1200, 900, 1], [844, 390, 1], [960, 900, 2], [550, 820, 2], [320, 680, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, zoom);
            await page.emulateMedia({forcedColors: width === 844 ? 'active' : 'none'});
            for (const size of [390, 1200]) {
                await panel.locator('[data-place-size="' + size + '"]').tap();
                await panel.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                const errors = await panel.evaluate(el => {
                    const issues = [el, ...el.querySelectorAll('.place-header,.place-settings,.place-actions,.place-scroll,.place-sample,button')]
                        .filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1)
                        .map(n => n.className + ' ' + n.clientWidth + '/' + n.scrollWidth);
                    const frame = el.querySelector('iframe');
                    const box = frame.getBoundingClientRect();
                    const scale = box.width / frame.clientWidth;
                    const rows = frame.contentDocument.querySelectorAll('[data-space-row]');
                    for (const [i, marker] of el.querySelectorAll('.place-slot').entries()) {
                        const row = rows[i].getBoundingClientRect();
                        const expected = box.top + scale * (row.top + row.height / 2);
                        const actual = marker.getBoundingClientRect();
                        if (Math.abs(actual.top + actual.height / 2 - expected) > 1) issues.push('Gap ' + i);
                    }
                    return issues;
                });
                assert.deepEqual(errors, [], [width, zoom, size, ...errors].join(' '));
            }
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        const first = panel.locator('.place-slot').first();
        await first.scrollIntoViewIfNeeded();
        const marker = await first.boundingBox();
        await page.touchscreen.tap(marker.x + marker.width / 2, marker.y + marker.height / 2);
        assert.equal(await index(), 0);
        await panel.locator('[data-place-add]').tap();
        await ready();
        assert.equal((await stack())[0].style.layout, layout);
    });
}
