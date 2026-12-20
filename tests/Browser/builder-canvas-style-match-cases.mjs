import assert from 'node:assert/strict';

export function registerStyleMatchCases({test, open, origin, base, publicOrigin}) {
    const focused = locator => locator.evaluate(el => el === document.activeElement);

    async function show({editor, press}) {
        await press('Match styles');
        const panel = editor.getByRole('dialog', {name: 'Match styles'});
        const find = key => panel.locator('[data-match-' + key + ']');
        const property = key => find('property="' + key + '"');
        const ready = () => panel.locator('[data-organize-frame][aria-busy=false] iframe').waitFor({state: 'attached'});
        const frame = panel.frameLocator('[data-organize-frame] iframe');
        const row = i => find('list').locator('input').nth(i);
        const toggle = panel.locator('[data-organize-view]');
        await ready();
        return {panel, find, property, ready, frame, row, toggle};
    }

    test('Match styles copies chosen groups to several blocks in one undoable edit through checked release', async t => {
        const tools = await open(t);
        const {page, editor, stack, ready, press, writes} = tools;
        const original = await stack();
        const view = await show(tools);
        const {panel, find, property, row, frame} = view;
        assert.ok(await focused(property('tone')));
        assert.equal(await find('tone').textContent(), 'Dark');
        assert.equal(await find('animation').textContent(), 'Gentle rise');
        assert.ok(await find('apply').isDisabled());
        assert.equal(await panel.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await frame.locator('script, form, a[href]').count(), 0);
        await property('spacing').press('Space');
        await row(0).press('Space');
        await view.ready();
        assert.ok(await find('all').evaluate(input => input.indeterminate));
        await frame.getByRole('heading', {name: 'Studio map'}).click();
        await view.ready();
        assert.ok(await find('all').isChecked());
        assert.equal(await frame.locator('[data-match-picked][data-tone=dark][data-animation=rise]').count(), 2);
        assert.equal(await frame.locator('[data-match-picked][data-space-top=s16]').count(), 1);
        assert.deepEqual(await find('list').locator('li small').allTextContents(),
            ['Background · Animation', 'Background · Animation']);
        assert.match(await find('count').textContent(), /2 blocks/);
        await find('original').press('Enter');
        await view.ready();
        assert.ok(await find('apply').isDisabled());
        assert.equal(await frame.locator('[data-match-picked][data-tone=dark]').count(), 0);
        await find('original').press('Enter');
        await view.ready();
        assert.deepEqual(await stack(), original);
        await find('apply').press('Enter');
        await ready();
        assert.equal(await panel.count(), 0);
        const expected = structuredClone(original);
        for (const i of [1, 2]) Object.assign(expected[i].style, {tone: 'dark', animation: 'rise'});
        assert.deepEqual(await stack(), expected);
        assert.equal(await editor.locator('[data-panel=design]').getAttribute('aria-pressed'), 'true');
        assert.equal(await editor.locator('#visual-section').inputValue(), '1');
        assert.ok(await focused(editor.locator('#visual-section')));
        await press('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.ok(await tools.button('Undo block change').isDisabled());
        await press('Redo block change');
        await ready();
        assert.deepEqual(await stack(), expected);
        assert.deepEqual(writes(), []);
        await press('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.deepEqual(writes().map(r => r.result.status), [200]);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), expected);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('[data-match-source],[data-match-picked],.style-match').count(), 0);
        assert.deepEqual(await page.locator('[data-builder-block][data-tone=dark][data-animation=rise]').evaluateAll(blocks =>
            blocks.map(block => [block.dataset.layout, block.dataset.spaceTop, block.dataset.spaceBottom])),
            [['hero-invitation-running-start', undefined, undefined], ['split', 's16', undefined], ['stacked', 's0', 's0']]);
    });

    test('Match styles clears absent edges and animation and keeps the separate style clipboard', async t => {
        const tools = await open(t);
        const {stack, ready, choose, press, writes} = tools;
        await press('Copy style');
        await choose(1);
        const before = await stack();
        const view = await show(tools);
        const {find, property} = view;
        assert.match(await find('spacing').textContent(), /Top 16 px.*Bottom Auto/);
        await property('tone').uncheck();
        await find('all').check();
        await view.ready();
        await find('apply').press('Enter');
        await ready();
        const expected = structuredClone(before);
        for (const i of [0, 2]) {
            const {style} = expected[i];
            Object.assign(style, {spacing: 'compact', space_top: 's16'});
            delete style.space_bottom;
            delete style.animation;
        }
        assert.deepEqual(await stack(), expected);
        await press('Paste style');
        await ready();
        assert.deepEqual((await stack())[0], before[0]);
        assert.deepEqual(writes(), []);
    });

    test('Match styles ignores hidden blocks and equivalent values, and Escape restores the untouched design', async t => {
        const tools = await open(t, 1440, [
            {type: 'content', heading: 'Not published', body: 'A private note.', draft_only: true},
            {type: 'content', heading: 'Studio map', body: 'Different title placement.', style: {tone: 'dark', animation: 'rise'}},
        ]);
        const {page, button, choose, stack, writes} = tools;
        const before = await stack();
        const {panel, row, find, property, ready, frame} = await show(tools);
        assert.ok(await row(2).isDisabled());
        assert.equal(await frame.getByText('Not published').count(), 0);
        await row(3).press('Space');
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('note').textContent(), /already match/);
        await find('all').check();
        await ready();
        assert.equal(await frame.locator('[data-match-picked]').count(), 3);
        assert.equal(await find('count').textContent(), '2 blocks will change');
        assert.ok(!(await row(2).isChecked()));
        for (const key of ['tone', 'animation', 'spacing']) await property(key).uncheck();
        assert.ok(await find('apply').isDisabled());
        await property('spacing').check();
        await ready();
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Escape');
        assert.equal(await panel.count(), 0);
        assert.ok(await focused(button('Match styles')));
        assert.deepEqual(await stack(), before);
        await choose(3);
        assert.ok(await button('Match styles').isHidden());
        assert.deepEqual(writes(), []);
    });

    test('Match styles keeps a proposal on a failed or mismatched preview and refuses a stale revision at Apply', async t => {
        const tools = await open(t, 768);
        const {page, stack, writes} = tools;
        const before = await stack();
        const {row, ready, frame, find} = await show(tools);
        const old = await frame.locator('html').evaluate(el => el.outerHTML);
        await page.route('**/builder/canvas', route => route.fulfill({status: 503, body: '{}'}), {times: 1});
        await row(0).check();
        await find('retry').waitFor();
        assert.ok(await find('apply').isDisabled());
        await page.route('**/builder/canvas', route => route.fulfill({json: {html: old}}), {times: 1});
        await find('retry').press('Enter');
        await ready();
        assert.match(await find('note').textContent(), /did not match/);
        assert.ok(await find('apply').isDisabled());
        assert.ok(await row(0).isChecked());
        await find('retry').press('Enter');
        await ready();
        assert.ok(await find('apply').isEnabled());
        await page.locator('input[name=access_revision]').evaluate(el => { el.value = '123456'; });
        await find('apply').press('Enter');
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('note').textContent(), /page changed/);
        await find('close').press('Enter');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Match styles cannot apply an older response after a second selection', async t => {
        const tools = await open(t);
        const {page, stack, writes} = tools;
        const before = await stack();
        const {row, ready, frame, find} = await show(tools);
        let release;
        const held = new Promise(resolve => { release = resolve; });
        await page.route('**/builder/canvas', async route => {
            await held;
            await route.fulfill({status: 503, body: '{}'});
        }, {times: 1});
        try {
            const pending = page.waitForRequest('**/builder/canvas');
            await row(0).check();
            await pending;
            assert.ok(await find('apply').isDisabled());
            await row(1).check();
            await row(0).uncheck();
            await ready();
        } finally {
            release();
        }
        assert.equal(await frame.locator('[data-match-picked]').getAttribute('data-canvas-block'), '2');
        await find('apply').press('Enter');
        await tools.ready();
        const after = await stack();
        assert.deepEqual(after.slice(0, 2), before.slice(0, 2));
        assert.deepEqual(after[2].style, {...before[0].style, layout: before[2].style.layout});
        assert.deepEqual(writes(), []);
    });

    test('Match styles selects from a touch preview and skips a section emptied in Content', async t => {
        const tools = await open(t, 390, [], true);
        const {editor, press, choose, ready, stack, writes} = tools;
        await choose(1);
        await press('Content');
        for (const name of ['Heading', 'Body text']) {
            await editor.getByRole('textbox', {name, exact: true}).fill('');
        }
        await ready();
        await choose(0);
        await press('Design');
        const before = await stack();
        const view = await show(tools);
        const {find, row, toggle, frame} = view;
        assert.ok(await row(0).isDisabled());
        assert.equal(await find('list').locator('li small').first().textContent(), 'No visible content');
        await toggle.tap();
        await frame.getByText('Studio map', {exact: true}).tap();
        await view.ready();
        assert.equal(await frame.locator('[data-match-picked]').getAttribute('data-canvas-block'), '2');
        await toggle.tap();
        assert.ok(await row(1).isChecked());
        assert.ok(await find('all').isChecked());
        await find('apply').tap();
        await ready();
        const after = await stack();
        assert.deepEqual(after.slice(0, 2), before.slice(0, 2));
        assert.equal(after[2].style.tone, 'dark');
        assert.deepEqual(writes(), []);
    });

    test('Match styles fits phones, landscape, dark mode, high contrast and enlarged text', async t => {
        const tools = await open(t, 320, [
            {type: 'content', heading: 'A'.repeat(118), body: 'Arrival times', style: {space_top: 's160', space_bottom: 's112'}},
        ]);
        const {page, stack, choose, writes} = tools;
        await choose(3);
        const before = await stack();
        const {panel, toggle, find, ready, frame} = await show(tools);
        await find('all').check();
        await ready();
        const issues = [];
        async function check(width, height, scale, view) {
            const failed = await panel.evaluate(root => {
                const nodes = [root, ...root.querySelectorAll('header, section, footer, button, ol, li, label, h2, .match-properties, .organize-devices')];
                return nodes.filter(el => el.getClientRects().length && (
                    el.scrollWidth > el.clientWidth + 1 ||
                    (el.matches('button,label') && (el.offsetHeight < 44 || el.offsetWidth < 44))
                )).map(el => [el.className || el.tagName, el.clientWidth, el.scrollWidth, el.innerText.slice(0, 18)]);
            });
            if (view === 'list' && height <= 360) {
                assert.ok(await panel.evaluate(root => {
                    const properties = root.querySelector('.match-properties').getBoundingClientRect();
                    const list = root.querySelector('ol').getBoundingClientRect();
                    return list.height >= 120 && list.right <= properties.left + 1
                        && properties.bottom <= root.querySelector('footer').getBoundingClientRect().top + 1;
                }), 'A landscape phone must have room for both settings and destinations');
            }
            if (failed.length) issues.push({width, height, scale, view, failed});
        }
        for (const [width, height, scale] of [[320, 568, 1], [390, 844, 1], [568, 320, 1], [640, 360, 1],
            [768, 920, 1], [1024, 540, 1], [1440, 950, 1], [736, 520, 2], [320, 640, 2]]) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({forcedColors: scale === 2 ? 'active' : 'none'});
            await page.evaluate(n => { document.documentElement.style.fontSize = n * 100 + '%'; }, scale);
            await check(width, height, scale, 'list');
            if (await toggle.isVisible()) await toggle.press('Enter');
            await panel.locator('iframe').waitFor();
            await check(width, height, scale, 'preview');
            assert.equal(await frame.locator('[data-match-picked]').count(), 3);
            if (await toggle.isVisible()) await toggle.press('Enter');
        }
        assert.deepEqual(issues, []);
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });
}
