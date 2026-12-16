import assert from 'node:assert/strict';

export function registerCanvasLibraryCases({test, fixture, mount, origin, base}) {
    async function setup(t, width = 1440) {
        const {context, requests, unexpected} = await mount(t, fixture(t), {width, js: true, dark: width < 600});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas'), []);
        });
        const editor = page.getByRole('dialog', {name: 'Visual editor'});
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const add = editor.locator('[data-canvas-add]');
        const tray = editor.locator('.visual-library');
        const button = name => tray.getByRole('button', {name, exact: true});
        const search = tray.getByRole('searchbox', {name: 'Search blocks'});
        const items = tray.locator('[data-insert]');
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        await add.press('Enter');
        return {page, editor, ready, stack, add, tray, button, search, items};
    }

    test('Canvas library switches categories and pages with one shared filter and a fixed insertion point', async t => {
        const {page, editor, stack, add, tray, button, search, items} = await setup(t);
        const original = await stack();
        const group = tray.getByRole('group', {name: 'Block categories'});
        const select = tray.locator('[data-palette-category]');
        const options = await select.evaluate(el => Array.from(el.options, item => [item.value, item.label]));
        assert.deepEqual(await group.locator('button').evaluateAll(nodes =>
            nodes.map(el => [el.dataset.libraryCategory, el.textContent])), options);
        assert.equal(await select.isHidden(), true);
        assert.ok(await search.evaluate(el => el === document.activeElement));
        await button('Before').click();
        const target = tray.locator('[data-place-target]');
        const position = await target.boundingBox();
        const results = tray.locator('.visual-library-results');
        assert.equal(await items.count(), 24);
        await results.evaluate(el => el.scrollTop = el.scrollHeight);
        assert.ok(await results.evaluate(el => el.scrollTop > 0));
        assert.deepEqual(await target.boundingBox(), position);
        await button('Next blocks').press('Enter');
        assert.match(await tray.locator('[data-palette-result-status]:focus').innerText(), /^25–48/);
        assert.equal(await results.evaluate(el => el.scrollTop), 0);

        await button('All blocks').press('ArrowDown');
        assert.equal(await select.inputValue(), options[1][0]);
        assert.equal(await group.locator('[aria-pressed=true]:focus').innerText(), options[1][1]);
        await page.keyboard.press('End');
        assert.equal(await select.inputValue(), options.at(-1)[0]);
        await button('Galleries & media').click();
        assert.equal(await select.inputValue(), 'gallery');
        assert.deepEqual(await items.evaluateAll(nodes => [...new Set(nodes.map(el => el.dataset.insert))]), ['gallery']);
        await button('My sections').press('Enter');
        assert.equal(await group.isHidden(), true);
        await tray.locator('[data-section-message]').filter({hasText: /No saved sections/}).waitFor();
        await button('Starter blocks').press('Enter');
        assert.equal(await button('Galleries & media').getAttribute('aria-pressed'), 'true');
        await button('Forms').press('Enter');
        assert.equal(await items.first().isDisabled(), true);
        await button('Only blocks that fit').press('Space');
        assert.equal(await items.count(), 0);
        assert.match(await tray.locator('[data-palette-empty]').innerText(), /fit this draft/);
        await button('Reset starter filters').press('Enter');
        assert.equal(await button('All blocks').getAttribute('aria-pressed'), 'true');
        assert.equal(await button('Before').getAttribute('aria-pressed'), 'true');
        assert.equal(await items.count(), 24);
        await search.press('Escape');
        assert.ok(await add.evaluate(el => el === document.activeElement));
        assert.deepEqual(await stack(), original);

        await editor.locator('[data-canvas-done]').press('Enter');
        const source = page.locator('#block-studio [data-palette]');
        assert.equal(await source.count(), 1);
        assert.equal(await source.locator('.visual-library-categories, .visual-library-results, .visual-placement, [data-library-icon]').count(), 0);
        await page.locator('[data-open-palette]').first().press('Enter');
        await source.locator('[data-palette-category]').selectOption('gallery');
        await source.locator('[data-palette-reset]').press('Enter');
        assert.equal(await source.locator('[data-palette-category]').inputValue(), '');
        assert.deepEqual(await stack(), original);
    });

    test('Canvas library keeps thumbnails, keyboard preview, favorites and recent insertions on a phone', async t => {
        const {page, ready, stack, add, tray, button, search, items} = await setup(t, 390);
        const original = await stack();
        await page.setViewportSize({width: 390, height: 844});
        await tray.getByRole('combobox', {name: 'Block category'}).selectOption('header');
        await search.fill('Studio project spotlight');
        await search.press('Enter');
        assert.deepEqual(await stack(), original);
        await search.press('ArrowDown');
        assert.ok(await items.evaluate(el => el === document.activeElement));
        assert.match(await items.locator('.studio-layout-sheet').getAttribute('src'), /^\/assets\/builder-demos\/block-layouts-/);
        await page.keyboard.press('Tab');
        const preview = button('Preview');
        assert.ok(await preview.evaluate(el => el === document.activeElement));
        await preview.press('Enter');
        const sample = page.locator('dialog[open]:has([data-layout-add])');
        await sample.frameLocator('iframe:visible').locator('[data-builder-block]').waitFor();
        await page.keyboard.press('Escape');
        await sample.waitFor({state: 'detached'});
        assert.ok(await preview.evaluate(el => el === document.activeElement));
        await button('Favorite block').press('Space');
        await button('Reset starter filters').click();
        await button('Favorites').click();
        assert.equal(await items.count(), 1);
        assert.equal(await button('Favorite block').getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await stack(), original);
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        const inserted = await stack();
        assert.equal(inserted[1].style.layout, 'hero-invitation-running-start');
        assert.deepEqual([inserted[0], ...inserted.slice(2)], original);
        await add.click();
        await button('Recent blocks').click();
        assert.equal(await items.count(), 1);
        assert.match(await items.innerText(), /Studio project spotlight/);
        await button('Clear recent blocks').click();
        assert.equal(await items.count(), 0);
        await button('Close').click();
        assert.deepEqual(await stack(), inserted);
    });

    test('Canvas library keeps the target and category while resizing, with search and paging visible at 200% text', async t => {
        const {page, editor, stack, add, tray, button, items} = await setup(t);
        await button('Before').click();
        await button('Galleries & media').click();
        const heading = 'A gallery of the studio';
        await editor.locator('.studio-heading-field input').fill(heading);
        await tray.locator('[data-place-target]').filter({hasText: heading}).waitFor();
        assert.equal(await button('Before').getAttribute('aria-pressed'), 'true');
        await page.setViewportSize({width: 768, height: 900});
        const category = tray.getByRole('combobox', {name: 'Block category'});
        assert.equal(await category.inputValue(), 'gallery');
        await category.selectOption('faq');
        await page.setViewportSize({width: 1440, height: 900});
        assert.equal(await button('Questions & answers').getAttribute('aria-pressed'), 'true');
        assert.equal(await items.first().getAttribute('data-insert'), 'faq');

        const visibleFocus = () => tray.evaluate(el => {
            const rect = el.getBoundingClientRect();
            const focus = document.activeElement.getBoundingClientRect();
            const head = el.querySelector('.studio-palette-head');
            const top = getComputedStyle(head).position === 'sticky' ? head.getBoundingClientRect().bottom : rect.top;
            return focus.top >= top - 1 && focus.bottom <= rect.bottom + 1;
        });
        for (const [width, height, font] of [[320, 568, 100], [640, 360, 100], [768, 960, 100], [1200, 800, 200], [320, 568, 200]]) {
            await button('Close').press('Enter');
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            await add.press('Enter');
            assert.ok(await visibleFocus(), 'search at ' + width + ' with ' + font + '% text');
            assert.ok(await tray.evaluate(el => [el, ...el.querySelectorAll('.visual-library-results, .studio-palette-grid, .studio-preset-card')]
                .every(node => node.scrollWidth <= node.clientWidth + 1)));
            await button('Next blocks').press('Enter');
            assert.ok(await visibleFocus(), 'page status at ' + width + ' with ' + font + '% text');
            assert.match(await tray.locator('[data-palette-result-status]:focus').textContent(), /^25–48/);
            if (font === 200 && width === 320) {
                for (const item of [items.first(), items.nth(1)]) {
                    await item.focus();
                    const label = await item.locator('strong').boundingBox();
                    const box = await tray.boundingBox();
                    assert.ok(label.y + label.height / 2 >= box.y && label.y + label.height / 2 <= box.y + box.height);
                }
            }
            if (font === 100) {
                const card = await items.first().boundingBox();
                const panel = await tray.boundingBox();
                assert.ok(card.y >= panel.y && card.y < panel.y + panel.height);
            }
        }
        assert.equal((await stack())[0].heading, heading);
    });
}
