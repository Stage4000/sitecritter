import assert from 'node:assert/strict';

export function registerSettingIndexCases({test, setup, origin, base, publicOrigin}) {
    function finder(dialog) {
        const open = dialog.getByRole('button', {name: 'Find a block setting'});
        const menu = dialog.getByRole('dialog', {name: 'Find a block setting'});
        const button = name => menu.getByRole('button', {name, exact: true});
        const search = menu.getByRole('searchbox', {name: 'Search settings and values'});
        const results = menu.locator('.setting-results button');
        async function jump(query) {
            await open.press('Enter');
            await search.fill(query);
            await search.press('Enter');
            await menu.waitFor({state: 'detached'});
        }
        return {open, menu, button, search, results, jump};
    }

    test('Setting index shares a short landscape dock with readable Content and Design tabs', async t => {
        const {dialog, page, call, ready, writes} = await setup(t, 568);
        await page.setViewportSize({width: 568, height: 320});
        await call({path: base, control: 'empty_pages'});
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const {open, search} = finder(dialog);
        const tabs = dialog.locator('.visual-tabs [data-panel]');
        const labels = await tabs.evaluateAll(items => items.map(tab => {
            const range = document.createRange();
            range.selectNodeContents(tab.lastChild);
            return [tab.textContent.trim(), range.getClientRects().length, tab.scrollWidth <= tab.clientWidth + 1];
        }));
        assert.deepEqual(labels, [['Content', 1, true], ['Design', 1, true]]);
        await tabs.last().press('Tab');
        assert.equal(await open.evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Enter');
        await search.fill('Heading');
        await search.press('Enter');
        assert.equal(await dialog.locator('.studio-heading-field input:focus').count(), 1);
        assert.deepEqual(writes(), []);
    });

    for (const width of [320, 1440]) test('Setting index finds live block values across tabs without editing at ' + width, async t => {
        const {dialog, page, call, stack, ready, writes} = await setup(t, width);
        await page.setViewportSize({width, height: width === 320 ? 650 : 900});
        await call({path: base, control: 'empty_pages'});
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const {open, menu, button, results, search, jump} = finder(dialog);
        const heading = dialog.locator('.studio-heading-field input');
        await heading.fill('Layout <img> · L’été at the lake');
        await ready();
        const original = await stack();
        assert.ok(await open.locator('svg').isVisible(), 'icon remains visible on phones');
        await heading.press('Alt+Shift+j');
        await menu.waitFor();
        assert.equal(await search.evaluate(el => el === document.activeElement), true);
        assert.equal(await menu.locator('img').count(), 0);
        await search.fill('été');
        assert.equal(await results.count(), 1);
        assert.match(await results.first().textContent(), /Layout <img>/);
        await search.press('Control+s');
        await search.press('Escape');
        assert.equal(await search.inputValue(), '');
        await button('Design').press('Enter');
        assert.equal(await button('Heading').count(), 0);
        await search.fill('not a setting');
        await button('Show all settings').press('Enter');
        assert.equal(await search.evaluate(el => el === document.activeElement), true);
        await search.fill('layout');
        await search.press('ArrowDown');
        assert.equal(await page.evaluate(() => document.activeElement.getAttribute('aria-label')), 'Layout');
        await page.keyboard.press('End');
        await page.keyboard.press('Escape');
        await search.press('Escape');
        assert.ok(await heading.evaluate(el => el === document.activeElement), 'return to the shortcut origin');
        await open.press('Enter');
        await search.press('Escape');
        assert.ok(await open.evaluate(el => el === document.activeElement));
        await jump('top padding');
        assert.equal(await dialog.locator('[data-space=top]:focus').count(), 1);
        await jump('Heading font');
        assert.ok(await dialog.locator('[data-design-type][open] select:focus').count());
        await jump('alt text');
        assert.ok(await dialog.locator('.studio-media-controls[open] input:focus').count());
        await jump('l’ete');
        assert.ok(await heading.evaluate(el => el === document.activeElement));
        await open.press('Enter');
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await page.emulateMedia({forcedColors: 'active'});
        for (const [w, h] of [[320, 568], [768, 940], [670, 320]]) {
            await page.setViewportSize({width: w, height: h});
            await search.fill('style');
            assert.ok(await menu.evaluate(el => {
                const list = el.querySelector('.setting-results');
                return list.clientHeight >= 44 && [list, el, el.parentNode.querySelector('.visual-tabs')]
                    .every(part => part.scrollWidth <= part.clientWidth + 1);
            }), 'setting rows remain reachable at ' + w);
        }
        await button('Close setting search').click();
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Setting index targets the right nested row through save and a checked visitor release', async t => {
        const {dialog, page, call, stack, ready, command, writes, selector} = await setup(t);
        const before = await call({path: base + '/pages/1'});
        const blocks = [
            {type: 'pricing', heading: 'Stay near the lake', plans: [
                {heading: 'Harbour house', price: '$225', unit: 'night', features: ['Terrace']},
                {heading: 'Garden suite', price: '$150', unit: 'night', features: ['Patio'],
                    button: {label: 'Check dates', url: '#contact'}},
            ]},
            {type: 'form', heading: 'Get in touch', enabled: true, submit_label: 'Send'},
        ];
        const saved = await call({method: 'POST', path: base + '/pages/1', form: {
            _csrf: 'authoring-release-token', title: 'Lake lodge', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        await page.goto(origin + base + '/pages/1#design');
        await ready();
        const original = await stack();
        const {open, results, search, jump} = finder(dialog);
        const active = page.locator('.visual-fields :focus');
        await jump('garden suite button text');
        assert.ok(await dialog.locator('[data-editor-entry="1"] .studio-entry-action[open] input:focus').count());
        assert.equal(await active.inputValue(), 'Check dates');
        assert.deepEqual(writes(), []);
        assert.deepEqual(await stack(), original);
        await active.fill('Ask about the suite');
        await jump('package 2 price');
        assert.equal(await active.inputValue(), '$150');
        await active.fill('$165');
        await ready();
        await selector.selectOption('1');
        await open.press('Enter');
        await search.fill('package 2 price');
        assert.equal(await results.filter({hasText: '$165'}).count(), 0);
        await search.fill('thank you');
        await search.press('Enter');
        assert.ok(await dialog.locator('[data-contact-response][open] textarea:focus').count());
        await active.fill('We received your request.');
        await ready();
        assert.deepEqual((await stack())[0].plans[0], original[0].plans[0]);
        assert.deepEqual(writes(), []);
        await command('save');
        await dialog.getByText('Saved', {exact: true}).first().waitFor();
        await page.reload();
        await ready();
        await selector.selectOption('0');
        await jump('package 2 price');
        assert.equal(await active.inputValue(), '$165');
        assert.equal(writes().length, 1);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        await page.getByRole('link', {name: 'Ask about the suite'}).waitFor();
        assert.match(await page.locator('main').innerText(), /\$225[\s\S]*\$165/);
        assert.doesNotMatch(await page.content(), /setting-index|Search settings and values/);
    });
}
