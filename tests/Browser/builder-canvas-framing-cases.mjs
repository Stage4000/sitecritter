import assert from 'node:assert/strict';

function controls({panel, find}) {
    const dialog = panel.locator('dialog.photo-framing[open]');
    const item = key => dialog.locator('[data-framing-' + key + ']');
    const open = async () => {
        await find('framing').click();
        await panel.locator('.photo-framing[data-ready]').waitFor();
    };
    const point = dialog.locator('.photo-surface');
    const positions = selector => item('size').locator('iframe').evaluateAll((frames, target) =>
        frames.map(frame => frame.contentDocument.querySelector(target).style.objectPosition), selector);
    return {dialog, item, point, open, positions};
}

export function registerFramingCases({test, photos, hero, gallery, cards, portrait, story, base, path, origin, publicOrigin}) {
    const poster = {...hero, style: {layout: 'hero-retreat-picture-poster', tone: 'light', spacing: 'normal'}};

    test('Photo framing uses the authored layouts, a single snapshot and one reversible checked edit', async t => {
        const session = await photos(t, {blocks: [poster, gallery], writes: [[path, 200], [base + '/releases', 200]]});
        const {page, editor, panel, find, stack, ready, release, publish, items, canvases} = session;
        const {dialog, item, point, open, positions} = controls(session);
        const before = await stack();
        await items.first().click();
        const start = canvases().length;
        await open();
        assert.ok(await item('use').isDisabled());
        const frames = item('size').locator('iframe');
        assert.deepEqual(await frames.evaluateAll(elements => elements.map(f => [f.contentWindow.innerWidth,
            f.getAttribute('sandbox'), f.inert, f.contentDocument.querySelectorAll('script, form, a[href]').length])),
        [[1200, 'allow-same-origin', true, 0], [390, 'allow-same-origin', true, 0]]);
        assert.equal(await item('fit').last().textContent(), 'Full photo');
        assert.ok(await item('guide').last().isHidden());
        await item('guide').first().press('Enter');
        const guide = point.locator('.framing-guide');
        const original = await guide.boundingBox();
        const source = await point.boundingBox();
        assert.ok(Math.abs(original.width - source.width) < 1 && original.height < source.height * .85);
        await point.press('ArrowDown');
        await point.press('Shift+ArrowRight');
        const moved = await guide.boundingBox();
        assert.ok(Math.abs(moved.y - original.y - (source.height - original.height) * .05) < 1);
        assert.deepEqual(await positions('[data-canvas-block="0"] img'), ['43% 70%', '43% 70%']);
        assert.deepEqual(await positions('.gallery-card:nth-child(2) img'), ['22% 81%', '22% 81%']);
        assert.equal(canvases().length, start + 1);
        assert.deepEqual(await stack(), before);
        await item('use').press('Enter');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await find('framing').evaluate(el => el.matches(':focus')));
        assert.equal(await find('apply').textContent(), 'Apply 1');
        assert.deepEqual(await stack(), before);
        await find('apply').click();
        await panel.waitFor({state: 'detached'});
        await ready();
        const after = structuredClone(before);
        after[0].image_focus = [43, 70];
        assert.deepEqual(await stack(), after);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), after);
        await publish();
        await release.locator('[data-release-action]').press('Enter');
        await release.locator('[data-release-state][data-confirmed]').waitFor();
        await release.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const published = page.getByRole('img', {name: hero.image_alt, exact: true});
        assert.deepEqual(await published.evaluateAll(images => images.map(img => img.style.objectPosition)),
            ['43% 70%', '22% 81%']);
        assert.equal(await page.locator('.photo-framing, [data-framing-guide]').count(), 0);
    });

    test('Photo framing handles gallery defaults, nested cards, round portraits and a full photo', async t => {
        const session = await photos(t, {blocks: [gallery, cards, portrait, story]});
        const {panel, items, find, ready, stack} = session;
        const {dialog, item, point, open, positions} = controls(session);
        const expected = await stack();
        await items.nth(1).click();
        await open();
        await dialog.getByRole('button', {name: 'Reset focus'}).click();
        await item('use').click();
        delete expected[0].photo_settings[1].focus;
        await items.nth(3).click();
        await open();
        await point.press('ArrowRight');
        assert.deepEqual(await positions('[data-canvas-block="1"] .builder-entry-image'), ['55% 50%', '55% 50%']);
        await item('use').click();
        expected[1].items[1].image_focus = [55, 50];
        await items.nth(4).click();
        await open();
        await item('guide').last().click();
        assert.equal(await point.locator('.framing-guide').evaluate(el => el.style.borderRadius), '50%');
        await point.press('ArrowUp');
        await point.press('Escape');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await panel.isVisible());
        assert.equal(await find('apply').textContent(), 'Apply 2');
        await items.nth(5).click();
        await open();
        assert.equal(await dialog.locator('[data-framing-guide]:visible').count(), 0);
        assert.match(await item('status').textContent(), /Both views show the full photo/);
        await item('cancel').click();
        await find('apply').click();
        await panel.waitFor({state: 'detached'});
        await ready();
        assert.deepEqual(await stack(), expected);
    });

    test('Photo framing follows touch movement, reflows at double text and resets an interrupted drag', async t => {
        const session = await photos(t, {width: 320, touch: true, blocks: [poster]});
        const {items, page, find, canvases, stack} = session;
        const {dialog, item, point, open, positions} = controls(session);
        const before = await stack();
        await items.first().tap();
        await open();
        const count = canvases().length;
        for (const [width, height, scale] of [[768, 900, 100], [390, 844, 100], [640, 360, 100], [320, 640, 200], [320, 568, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', scale);
            const overflow = await dialog.evaluate(root => [root, ...root.querySelectorAll('button, section, figcaption, footer, figure')]
                .filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className));
            assert.deepEqual(overflow, [], 'Width ' + width + ' at ' + scale + '%');
            if (scale === 100 && height >= 568) {
                assert.ok(await dialog.evaluate(el => el.scrollHeight <= el.clientHeight + 1));
                assert.ok(await dialog.locator('button:visible').evaluateAll(buttons =>
                    buttons.every(el => el.clientHeight + 2 >= 44 && el.offsetWidth >= 44)));
            }
        }
        await item('guide').first().tap();
        const cdp = await page.context().newCDPSession(page);
        const box = await point.boundingBox();
        const touch = (type, x, y) => cdp.send('Input.dispatchTouchEvent', {
            type, touchPoints: x ? [{x: box.x + x * box.width, y: box.y + y * box.height}] : [],
        });
        await touch('touchStart', .6, .4);
        await touch('touchMove', .75, .2);
        const target = '[data-canvas-block="0"] img';
        assert.deepEqual(await positions(target), ['75% 20%', '75% 20%']);
        await touch('touchCancel');
        await page.waitForFunction(() =>
            document.querySelector('.photo-framing .photo-marker')?.style.top === '65%');
        assert.deepEqual(await positions(target), ['42% 65%', '42% 65%']);
        assert.ok(await item('use').isDisabled());
        await touch('touchStart', .6, .4);
        await touch('touchEnd');
        assert.deepEqual(await positions(target), ['60% 40%', '60% 40%']);
        assert.equal(canvases().length, count);
        await item('cancel').tap();
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), before);
    });

    test('Photo framing keeps external URLs offline, rejects a mismatched render and rechecks the page at Use focus', async t => {
        const external = {...story, image_url: 'https://example.org/private.jpg?secret=abc'};
        const session = await photos(t, {blocks: [poster, external]});
        const {items, panel, find, page, stack, canvases} = session;
        const {dialog, item, point} = controls(session);
        const before = await stack();
        await items.nth(1).click();
        assert.ok(await find('framing').isHidden());
        await items.first().click();
        await find('text').fill('The lodge next to the lake');
        const old = canvases().at(-1).result;
        await page.route('**/builder/canvas', route => route.fulfill({status: 200, contentType: 'application/json', body: old.bytes}), {times: 1});
        await find('framing').click();
        await item('retry').waitFor();
        assert.equal(await dialog.locator('iframe').count(), 0);
        assert.ok(await item('use').isDisabled());
        await item('retry').click();
        await panel.locator('.photo-framing[data-ready]').waitFor();
        assert.ok(await item('size').locator('iframe').evaluateAll(frames => frames.every(frame =>
            !frame.contentDocument.querySelector('img[src*="example.org"]'))));
        await point.press('ArrowLeft');
        await page.locator('[name=access_revision]').evaluate(el => el.value = '987654');
        await item('use').click();
        assert.match(await item('status').textContent(), /page changed/);
        assert.equal(await dialog.locator('iframe').count(), 0);
        assert.ok(await item('use').isDisabled());
        assert.ok(await item('retry').isHidden());
        await item('cancel').click();
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), before);
    });
}
