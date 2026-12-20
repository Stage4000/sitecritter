import assert from 'node:assert/strict';

export function registerWebsiteBlockCases({test, session, origin, base, review, endpoint, token, save}) {
    async function setup(t, width, editor = false) {
        const tools = await session(t, width);
        const {page, call, dialog, ready, start} = tools;
        const blocks = [
            {type: 'hero', heading: 'Open studios', body: 'Meet the artists in the courtyard.'},
            {type: 'content', heading: 'Unannounced dates', body: 'Draft agenda', draft_only: true},
            {type: 'content', body: ''},
            {type: 'cta', heading: 'Open studios', button: {label: 'Plan a visit', url: '/contact'}},
            {type: 'content', heading: 'Directions', body: 'Use the north entrance.'},
        ];
        const saved = await call({path: base + '/pages/1', method: 'POST', form: {
            _csrf: token, title: 'Gallery walk', slug: '/', is_homepage: '1', access_revision: '3',
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        const revision = String(saved.pages.find(p => Number(p.id) === 1).current_revision_id);
        const canvas = page.locator('dialog.visual-editor[open]');
        if (editor) {
            await page.goto(origin + base + '/pages/1#design');
            await canvas.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
            await canvas.locator('[data-canvas-publish]').press('Enter');
            await canvas.locator('[data-release-website]').press('Enter');
        } else {
            await page.goto(origin + review);
            await start.press('Enter');
        }
        await ready('/');
        return {...tools, revision, canvas, phone: dialog.frameLocator('.wpv-phone iframe')};
    }

    for (const width of [320, 1440]) {
        test('Website preview selects the saved block directly in the open editor at ' + width + 'px', async t => {
            const {page, control, dialog, phone, frame, requests, canvas} = await setup(t, width, true);
            const before = requests.length;
            await control('compare').press('Enter');
            if (width === 320) await control('side="phone"').press('Enter');
            await dialog.locator('.wpv-phone[aria-busy=false] iframe').waitFor();
            await control('pick').press('Enter');
            const menu = control('block');
            assert.ok(await menu.evaluate(el => el === document.activeElement));
            assert.deepEqual(await menu.locator('option').allTextContents(), [
                'Block 1 · Open studios', 'Block 4 · Open studios', 'Block 5 · Directions',
            ]);
            await menu.press('End');
            assert.equal(await menu.inputValue(), '5');
            assert.equal(await frame.locator('[data-picked] h2').textContent(), 'Directions');
            await phone.getByRole('link', {name: 'Plan a visit'}).click();
            assert.equal(await menu.inputValue(), '4');
            for (const view of [phone, frame]) {
                assert.equal(await view.locator('[data-picked] a').textContent(), 'Plan a visit');
            }
            assert.equal(await control('path').textContent(), '/');
            assert.ok(await control('continue').isDisabled());
            assert.ok(await control('resume').evaluate(el => el === document.activeElement));
            await page.keyboard.press('Enter');
            await dialog.waitFor({state: 'detached'});
            assert.ok(await canvas.locator('[data-release-panel]').isHidden());
            assert.equal(await canvas.locator('#visual-section').inputValue(), '3');
            assert.ok(await canvas.locator('#visual-section').evaluate(el => el === document.activeElement));
            const selected = canvas.frameLocator('[data-canvas-preview] iframe').locator('[data-selected]');
            assert.equal(await selected.getAttribute('data-canvas-block'), '3');
            assert.deepEqual(requests.slice(before), []);
        });
    }

    test('Website preview can cancel a block choice, follow links again and open a checked block in a new tab', async t => {
        const {page, frame, control, revision, ready, dialog, requests} = await setup(t, 1440);
        await control('size="390"').press('Enter');
        const scroll = () => frame.locator('main').evaluate(el => el.ownerDocument.scrollingElement.scrollTop);
        await frame.locator('main').evaluate(el => el.ownerDocument.scrollingElement.scrollTop = 50);
        const start = await scroll();
        await control('pick').press('Enter');
        await control('block').press('End');
        await page.keyboard.press('Escape');
        assert.equal(await scroll(), start);
        assert.ok(await control('pick').evaluate(el => el === document.activeElement));
        assert.equal(await frame.locator('[data-picked],style[data-block-picker]').count(), 0);
        assert.ok(await control('continue').isEnabled());
        await frame.getByRole('link', {name: 'Plan a visit'}).click();
        await ready('/contact');
        assert.ok(await control('pick').isHidden(), 'No guessed block shortcut on classic pages');
        await control('back').press('Enter');
        await ready('/');
        await control('pick').press('Enter');
        await control('block').selectOption('4');
        const jump = control('open-block');
        assert.equal(await jump.getAttribute('href'), base + '/pages/1#design-4-review-' + revision);
        assert.equal(await jump.getAttribute('rel'), 'noopener noreferrer');
        const [editor] = await Promise.all([page.waitForEvent('popup'), jump.press('Enter')]);
        editor.setDefaultTimeout(8000);
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
        assert.equal(await editor.locator('#visual-section').inputValue(), '3');
        assert.ok(await editor.locator('#visual-section').evaluate(el => el === document.activeElement));
        assert.equal(await editor.evaluate(() => window.opener), null);
        assert.ok(await dialog.isVisible());
        assert.equal(requests.filter(r => r.path === endpoint).length, 1);
    });

    test('Website preview offers no block shortcut for an incomplete or out-of-order map', async t => {
        const {page, call, start, control, ready} = await session(t, 768);
        await save(call);
        await page.goto(origin + review);
        for (const positions of [[1, 2], [2, 2, 3], [3, 2, 1], [1, 2, 31]]) {
            await page.route('**/releases/preview?*', async route => {
                const query = Object.fromEntries(new URL(route.request().url()).searchParams);
                const data = JSON.parse((await call({path: endpoint, query})).body);
                data.pages[0].positions = positions;
                await route.fulfill({json: data});
            }, {times: 1});
            await start.press('Enter');
            await ready('/');
            assert.ok(await control('pick').isHidden());
            assert.ok(await control('edit').isVisible());
            await control('close').press('Enter');
        }
    });

    test('Website preview will not jump if the open editor moves to a different revision', async t => {
        const {page, control, canvas, dialog} = await setup(t, 768, true);
        await control('pick').press('Enter');
        await control('block').selectOption('5');
        await page.locator('input[name=access_revision]').evaluate(field => { field.value = '98'; });
        await control('resume').press('Enter');
        await dialog.waitFor({state: 'detached'});
        assert.match(await canvas.locator('[data-release-note]').textContent(), /editor changed/);
        assert.equal(await canvas.locator('#visual-section').inputValue(), '0');
        assert.ok(await canvas.locator('[data-release-panel]').isVisible());
    });

    test('Website preview does not select a different block after the checked page changes', async t => {
        const {page, call, control} = await setup(t, 320);
        await control('pick').click();
        // Choose a block that also exists in the replacement stack. The
        // revision guard must reject it even though the index is in range.
        await control('block').selectOption('1');
        await save(call, 'New layout');
        const [editor] = await Promise.all([page.waitForEvent('popup'), control('open-block').click()]);
        editor.setDefaultTimeout(8000);
        const warning = editor.locator('[data-canvas-error]');
        await warning.waitFor();
        assert.ok(await warning.evaluate(el => el === document.activeElement));
        assert.equal(await warning.getByRole('link', {name: 'Review the latest saved website'}).getAttribute('href'), origin + review);
        assert.equal(await editor.locator('dialog.visual-editor[open]').count(), 0);
    });
}
