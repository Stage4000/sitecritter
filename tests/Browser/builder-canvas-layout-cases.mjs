import assert from 'node:assert/strict';

export function registerCanvasLayoutCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function open(t, width = 1440) {
        const call = fixture(t);
        await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const editor = page.locator('.visual-editor');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const panel = page.getByRole('dialog', {name: 'Choose a layout'});
        const loaded = () => panel.locator('.visual-preview[aria-busy=false] iframe:visible').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        const preview = panel.frameLocator('iframe:visible');
        const selected = editor.locator('#visual-section');
        const browse = editor.locator('[data-browse-layouts]');
        const search = panel.getByRole('searchbox', {name: 'Search layouts'});
        const use = panel.getByRole('button', {name: 'Use layout'});
        const start = async () => {
            await editor.locator('[data-panel=design]').press('Enter');
            await browse.press('Enter');
            await loaded();
        };
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        return {page, editor, ready, panel, loaded, stack, writes, preview, selected, browse, search, use, start, requests};
    }

    test('Layout browser compares the real edited block, cancels cleanly and applies one undoable change through release', async t => {
        const {page, editor, ready, panel, loaded, stack, writes, preview, browse, search, use, start, requests} = await open(t);
        const heading = 'A room to gather in';
        await editor.locator('.studio-heading-field input').fill(heading);
        await editor.locator('[data-panel=design]').click();
        await editor.locator('[data-value=roomy]').click();
        await editor.getByLabel('Page-load animation').selectOption('rise');
        await ready();
        const original = await stack();
        const before = original[0];
        const layout = 'hero-product-stage';
        await start();
        assert.ok(await search.evaluate(el => el.matches(':focus')));
        assert.ok(await use.isDisabled());
        const hero = preview.locator('[data-canvas-block="0"]');
        assert.equal(await hero.getAttribute('data-layout'), before.style.layout);
        await search.fill('gather round the table');
        assert.equal(await panel.locator('[data-layout-id]').count(), 1);
        await search.press('ArrowDown');
        assert.equal(await panel.locator('button:focus').getAttribute('data-layout-id'), layout);
        await page.keyboard.press('Enter');
        await loaded();
        assert.equal(await hero.getAttribute('data-layout'), layout);
        assert.equal(await hero.locator('h1').textContent(), heading);
        assert.equal(await hero.locator('img').first().getAttribute('src'), new URL(before.image_url, origin).href);
        assert.equal(await hero.locator('a').textContent(), before.button.label);
        assert.equal(await preview.locator('a[href],form[action],script').count(), 0);
        assert.equal(await panel.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await panel.locator('iframe').getAttribute('referrerpolicy'), 'no-referrer');
        const responses = requests.length;
        const compare = panel.getByRole('button', {name: 'Original'});
        await compare.click();
        await loaded();
        assert.ok(await use.isDisabled());
        assert.equal(await hero.getAttribute('data-layout'), before.style.layout);
        await compare.click();
        await loaded();
        assert.equal(await hero.getAttribute('data-layout'), layout);
        for (const size of [768, 390, 1200]) {
            await panel.locator('[data-layout-width="' + size + '"]').click();
            assert.equal(await hero.evaluate(el => el.ownerDocument.defaultView.innerWidth), size);
        }
        assert.equal(requests.length, responses, 'comparing and resizing reuse the two preview documents');
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Escape');
        assert.ok(await browse.evaluate(el => el.matches(':focus')));
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);

        await start();
        await panel.locator('[data-layout-id="' + layout + '"]').click();
        await loaded();
        await use.press('Enter');
        await ready();
        const expected = [{...before, style: {...before.style, layout}}, ...original.slice(1)];
        assert.deepEqual(await stack(), expected);
        assert.equal(await editor.locator('[data-layout-options] select').inputValue(), layout);
        await page.keyboard.press('Control+z');
        await ready();
        assert.deepEqual(await stack(), original);
        await page.keyboard.press('Control+y');
        await ready();
        assert.deepEqual(await stack(), expected);
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').click();
        await page.waitForURL(/\/builder\/pages\/\d+#design-1$/);
        await ready();
        assert.equal((await stack())[0].style.layout, layout);
        assert.equal(writes().length, 1);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const published = page.locator('[data-layout="' + layout + '"]');
        assert.equal(await published.locator('h1').textContent(), heading);
        assert.equal(await published.getAttribute('data-spacing'), 'roomy');
        assert.equal(await published.getAttribute('data-animation'), 'rise');
        assert.equal(await published.locator('a').getAttribute('href'), before.button.url);
        assert.equal(await page.locator('[data-canvas-block], [data-layout-dialog], .visual-layouts').count(), 0);
    });

    test('Layout browser keeps the selected block through keyboard history and changes only the chosen form', async t => {
        const {page, editor, panel, ready, selected, start, stack, loaded, use, writes, preview} = await open(t, 320);
        await selected.selectOption('2');
        const prior = await stack();
        await editor.locator('.studio-heading-field input').fill('Session details');
        await editor.locator('[data-canvas-undo]').click();
        await ready();
        assert.equal(await selected.inputValue(), '2');
        assert.deepEqual(await stack(), prior);
        await page.keyboard.press('Control+Shift+z');
        await ready();
        assert.equal((await stack())[2].heading, 'Session details');
        assert.equal(await selected.inputValue(), '2');
        await selected.selectOption('3');
        const initial = await stack();
        assert.equal(initial[3].type, 'form');
        await start();
        const alternative = panel.locator('button[data-layout-id][aria-pressed=false]').first();
        const id = await alternative.getAttribute('data-layout-id');
        await alternative.press('Enter');
        await loaded();
        assert.equal(await preview.locator('[data-canvas-block="3"]').getAttribute('data-layout'), id);
        assert.ok(await use.isEnabled());
        await use.click();
        await ready();
        const form = initial[3];
        assert.deepEqual(await stack(), [...initial.slice(0, 3), {...form, style: {...form.style, layout: id}, layout: id}]);
        assert.equal(await selected.inputValue(), '3');
        await page.keyboard.press('Control+z');
        await ready();
        assert.equal(await selected.inputValue(), '3');
        assert.deepEqual(await stack(), initial);
        assert.deepEqual(writes(), []);
    });

    test('Layout browser handles a late response, session loss and a changed draft without applying an unseen layout', async t => {
        const {page, start, loaded, panel, preview, stack, use, writes} = await open(t);
        const before = await stack();
        await start();
        let release;
        const pause = new Promise(resolve => { release = resolve; });
        let mode = 'slow';
        await page.route('**/builder/canvas', async route => {
            if (mode === 'slow') await pause;
            else if (mode === 'denied') return route.fulfill({status: 403});
            else if (mode === 'error') return route.fulfill({status: 500});
            return route.fallback();
        });
        const first = panel.locator('[data-layout-id=hero-product-stage]');
        const second = panel.locator('[data-layout-id=hero-retreat-picture-poster]');
        const pending = page.waitForRequest('**/builder/canvas');
        try {
            await first.click();
            await pending;
            assert.ok(await use.isDisabled());
            mode = 'normal';
            await second.click();
            await loaded();
        } finally {
            release();
        }
        const hero = preview.locator('[data-canvas-block="0"]');
        assert.equal(await hero.getAttribute('data-layout'), 'hero-retreat-picture-poster');
        mode = 'denied';
        await first.click();
        await panel.getByText(/Check your session/).waitFor();
        assert.ok(await use.isDisabled());
        assert.ok(await panel.locator('[data-layout-retry]').isHidden());
        assert.equal(await panel.locator('iframe').count(), 0);
        mode = 'error';
        await second.click();
        await panel.locator('[data-layout-retry]').waitFor();
        mode = 'normal';
        await panel.locator('[data-layout-retry]').click();
        await loaded();
        assert.equal(await hero.getAttribute('data-layout'), 'hero-retreat-picture-poster');
        await page.locator('.visual-fields .studio-heading-field input').evaluate(input => {
            input.value = 'Updated while previewing';
            input.dispatchEvent(new Event('input', {bubbles: true}));
        });
        await use.click();
        await panel.getByText(/Your page changed/).waitFor();
        assert.ok(await use.isDisabled());
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), [{...before[0], heading: 'Updated while previewing'}, ...before.slice(1)]);
        assert.deepEqual(writes(), []);
    });

    test('Layout browser keeps search, results and navigation separate at narrow and enlarged text sizes', async t => {
        const {page, panel, start, search, writes} = await open(t);
        await start();
        await search.fill('not-a-real-layout');
        await panel.getByRole('button', {name: 'Clear search'}).click();
        for (const [width, height, font] of [
            [320, 568, 100], [390, 844, 100], [768, 950, 100], [1200, 800, 100],
            [320, 568, 200], [640, 360, 200], [1200, 800, 200],
        ]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            await panel.locator('[data-layout-next]').press('Enter');
            assert.match(await panel.locator('[data-layout-count]').innerText(), /^9–16/);
            assert.ok(await panel.locator('[data-layout-id]').first().evaluate(el => el.matches(':focus')));
            assert.ok(await panel.evaluate(el => {
                const grid = el.querySelector('[data-layout-results]');
                const items = Array.from(grid.children);
                if ([el, grid, ...el.querySelectorAll('.layout-picker,.layout-controls,.layout-toolbar,.layout-pager')]
                    .some(node => node.scrollWidth > node.clientWidth + 1)) return false;
                return items.every((item, i) => {
                    const rect = item.getBoundingClientRect();
                    const graphic = item.firstElementChild.getBoundingClientRect();
                    return graphic.bottom <= rect.bottom && items.slice(i + 1).every(other => {
                        const b = other.getBoundingClientRect();
                        return rect.right <= b.left || rect.bottom <= b.top;
                    });
                });
            }), width + 'px / ' + font + '%');
            await panel.locator('[data-layout-prev]').press('Enter');
        }
        await page.keyboard.press('Escape');
        assert.deepEqual(writes(), []);
    });
}
