import assert from 'node:assert/strict';
import {registerLayoutCatalogTest} from './builder-layout-catalog.mjs';

export function registerCanvasLayoutCases({test, fixture, mount, origin, publicOrigin, base}) {
    registerLayoutCatalogTest({test, fixture, mount, origin, base});

    async function open(t, width = 1440, touch = false) {
        const call = fixture(t);
        await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, touch, dark: width < 500});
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
        const compare = panel.getByRole('button', {name: 'Compare layouts', exact: true});
        const expand = panel.locator('[data-layout-expand]');
        const side = letter => panel.locator('[data-layout-side="' + letter + '"]');
        const layout = id => panel.locator('[data-layout-id="' + id + '"]');
        const active = panel.locator('.layout-frame[data-selected]');
        const chosen = () => active.locator('.visual-preview[aria-busy=false] iframe:visible').waitFor();
        return {page, editor, ready, panel, loaded, stack, writes, preview, selected, browse, search, use, start, requests,
            compare, expand, side, layout, active, chosen};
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
        await panel.getByRole('button', {name: 'Compare layouts', exact: true}).press('Enter');
        await panel.locator('[data-layout-id="' + layout + '"]').click();
        await panel.locator('[data-selected] .visual-preview[aria-busy=false] iframe:visible').waitFor();
        assert.equal(await use.innerText(), 'Use layout B');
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

    test('Layout browser compares two alternatives with the same edited content and applies only the chosen side', async t => {
        const {page, editor, ready, panel, start, layout, side, compare, active, chosen, use, search, stack, writes, requests} = await open(t);
        await editor.locator('.studio-heading-field input').fill('Choose your own view');
        await ready();
        const before = await stack();
        const first = 'hero-product-stage';
        const second = 'hero-retreat-picture-poster';
        const frames = panel.locator('.layout-frame');
        const renders = () => requests.filter(request => request.path === base + '/canvas').length;
        await start();
        await layout(first).press('Enter');
        await chosen();
        const initial = renders();
        await compare.press('Enter');
        await frames.last().locator('.visual-preview[aria-busy=false] iframe').waitFor();
        assert.equal(renders(), initial, 'comparing with the original reuses its verified response');
        assert.equal(await side('A').getAttribute('aria-pressed'), 'true');
        assert.match(await side('B').innerText(), /Current layout/);
        await search.fill('retreat picture poster');
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await chosen();
        assert.equal(await panel.locator('iframe:visible').count(), 2);
        assert.equal(await side('B').getAttribute('aria-pressed'), 'true');
        assert.equal(await use.innerText(), 'Use layout B');
        const pair = renders();
        assert.equal(pair, initial + 1);
        for (const [i, id] of [first, second].entries()) {
            const frame = frames.nth(i).frameLocator('iframe');
            const hero = frame.locator('main [data-canvas-block="0"]');
            assert.equal(await hero.getAttribute('data-layout'), id);
            assert.equal(await hero.locator('h1').textContent(), before[0].heading);
            assert.equal(await hero.locator('img').first().getAttribute('src'), new URL(before[0].image_url, origin).href);
            assert.equal(await frame.locator('a[href], script, form').count(), 0);
            assert.equal(await frames.nth(i).locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        }
        for (const width of [768, 390, 1200]) {
            await panel.locator('[data-layout-width="' + width + '"]').press('Enter');
            assert.deepEqual(await frames.locator('iframe').evaluateAll(items => items.map(item => item.contentWindow.innerWidth)),
                [width, width]);
        }
        // The left preview stays in place while the picker filters away both options.
        await search.fill('does not exist');
        const firstDoc = frames.first().frameLocator('iframe');
        await firstDoc.locator('h1').click();
        assert.equal(await side('A').getAttribute('aria-pressed'), 'true');
        await side('A').press('ArrowRight');
        assert.equal(await side('B').evaluate(button => button === document.activeElement), true);
        await side('B').press('ArrowLeft');
        assert.equal(await active.frameLocator('iframe').locator('[data-canvas-block="0"]').getAttribute('data-layout'), first);
        assert.equal(await use.innerText(), 'Use layout A');
        assert.equal(renders(), pair);
        assert.deepEqual(await stack(), before);
        await use.press('Enter');
        await ready();
        assert.deepEqual(await stack(), [{...before[0], style: {...before[0].style, layout: first}}, ...before.slice(1)]);
        await page.keyboard.press('Control+z');
        await ready();
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Layout browser keeps a phone comparison through search, expansion, scrolling and cancellation', async t => {
        const {page, panel, start, layout, side, compare, expand, chosen, use, search, stack, writes, browse, requests} = await open(t, 390, true);
        await page.setViewportSize({width: 390, height: 844});
        await start();
        const before = await stack();
        const initial = requests.length;
        assert.ok(await search.evaluate(input => input !== document.activeElement));
        await compare.tap();
        assert.ok(await search.evaluate(input => input !== document.activeElement));
        assert.ok(await use.isDisabled());
        await side('B').tap();
        assert.ok(await search.evaluate(input => input === document.activeElement));
        await search.press('ArrowDown');
        await page.keyboard.press('PageDown');
        assert.match(await panel.locator('[data-layout-count]').textContent(), /^9–16/);
        await page.keyboard.press('End');
        assert.equal(await panel.locator('[data-layout-id]').last().evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Home');
        await page.keyboard.press('ArrowUp');
        assert.ok(await search.evaluate(input => input === document.activeElement));
        assert.equal(requests.length, initial, 'browsing tiles by keyboard does not render unchosen layouts');
        await search.fill('gather round the table');
        await layout('hero-product-stage').tap();
        await chosen();
        const count = requests.length;
        const selected = panel.locator('[data-selected] .visual-preview');
        const small = await selected.boundingBox();
        await expand.tap();
        assert.ok(await search.isHidden());
        assert.ok((await selected.boundingBox()).height > small.height + 200);
        assert.equal(await panel.locator('iframe:visible').count(), 1);
        const scroll = await selected.locator('iframe').evaluate(frame => {
            frame.contentWindow.scrollTo(0, 95);
            return frame.contentWindow.scrollY;
        });
        assert.ok(scroll > 0);
        await side('A').tap();
        assert.ok(await use.isDisabled());
        await side('B').tap();
        assert.ok(await use.isEnabled());
        assert.equal(await selected.locator('iframe').evaluate(frame => frame.contentWindow.scrollY), scroll);
        await page.keyboard.press('Escape');
        assert.equal(await search.inputValue(), 'gather round the table');
        assert.ok(await expand.evaluate(el => el === document.activeElement));
        await compare.tap();
        assert.equal(await panel.locator('iframe').count(), 1);
        assert.equal(await selected.frameLocator('iframe').locator('[data-canvas-block="0"]').getAttribute('data-layout'), 'hero-product-stage');
        assert.equal(requests.length, count);
        await page.keyboard.press('Escape');
        assert.ok(await browse.evaluate(el => el === document.activeElement));
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Layout browser ignores superseded comparisons and discards both options on rejected access', async t => {
        const {page, panel, start, layout, side, compare, chosen, use, stack, writes} = await open(t);
        await start();
        const before = await stack();
        const first = layout('hero-product-stage');
        const second = layout('hero-retreat-picture-poster');
        const third = layout('hero-event-billboard');
        await first.press('Enter');
        await chosen();
        await compare.press('Enter');
        await panel.locator('.layout-frame').last().locator('iframe:visible').waitFor();
        let release;
        const delayed = new Promise(resolve => { release = resolve; });
        let mode = 'slow';
        await page.route('**/builder/canvas', async route => {
            if (mode === 'slow') await delayed;
            if (mode === 'denied') return route.fulfill({status: 403});
            if (mode === 'malformed') return route.fulfill({json: {
                html: '<main><section data-canvas-block="0" data-layout="hero-retreat-picture-poster"></section><form></form></main>',
            }});
            return route.fallback();
        });
        try {
            const pending = page.waitForRequest('**/builder/canvas');
            await second.press('Enter');
            await pending;
            assert.ok(await use.isDisabled());
            await side('A').press('Enter');
            assert.equal(await use.innerText(), 'Use layout A');
            assert.ok(await use.isEnabled());
            mode = 'ok';
            await third.press('Enter');
            await chosen();
        } finally { release(); }
        const target = panel.locator('[data-selected]').frameLocator('iframe').locator('[data-canvas-block="0"]');
        assert.equal(await target.getAttribute('data-layout'), 'hero-event-billboard');
        mode = 'malformed';
        await second.press('Enter');
        await panel.getByText(/could not be verified/).waitFor();
        assert.ok(await use.isDisabled());
        assert.equal(await panel.locator('iframe').count(), 1);
        await side('A').press('Enter');
        assert.equal(await target.getAttribute('data-layout'), 'hero-product-stage');
        mode = 'denied';
        await third.press('Enter');
        await panel.getByText(/Check your session/).waitFor();
        assert.ok(await use.isDisabled());
        assert.ok(await compare.isDisabled());
        assert.equal(await panel.locator('iframe').count(), 0);
        await panel.getByRole('button', {name: 'Original', exact: true}).press('Enter');
        await panel.getByText(/Check your session/).waitFor();
        assert.equal(await panel.locator('iframe').count(), 0);
        assert.ok(await use.isDisabled());
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Layout browser locates a selection across result pages and reopens on the applied layout', async t => {
        const {page, panel, start, search, chosen, use, ready, requests, writes} = await open(t);
        const reveal = panel.locator('[data-layout-reveal]');
        const focused = panel.locator('[data-layout-id]:focus');
        const tiles = panel.locator('[data-layout-id]');
        const current = panel.locator('[data-layout-id][aria-pressed=true]');
        await start();
        await search.press('ArrowDown');
        await page.keyboard.press('End');
        const id = await focused.getAttribute('data-layout-id');
        await page.keyboard.press('Enter');
        await chosen();
        const count = requests.length;
        await page.keyboard.press('Home');
        assert.equal(await current.count(), 0);
        await reveal.press('Enter');
        assert.equal(await focused.getAttribute('data-layout-id'), id);
        await search.fill('nonexistent');
        assert.equal(await tiles.count(), 0);
        assert.equal(await reveal.getAttribute('aria-label'), 'Show selected layout and reset search');
        await reveal.press('Enter');
        assert.equal(await search.inputValue(), '');
        assert.equal(await focused.getAttribute('data-layout-id'), id);
        assert.equal(requests.length, count);
        await use.press('Enter');
        await ready();
        await start();
        assert.equal(await current.getAttribute('data-layout-id'), id);
        assert.ok(await current.evaluate(el => {
            const grid = el.parentElement.getBoundingClientRect();
            const box = el.getBoundingClientRect();
            return box.top >= grid.top && box.bottom <= grid.bottom;
        }));
        assert.ok(await use.isDisabled());
        await page.keyboard.press('Escape');
        assert.deepEqual(writes(), []);
    });

    test('Layout browser keeps search, results and navigation separate at narrow and enlarged text sizes', async t => {
        const {page, panel, start, search, writes, compare, layout, chosen, expand} = await open(t);
        await start();
        await search.fill('not-a-real-layout');
        await panel.getByRole('button', {name: 'Clear search'}).click();
        await compare.press('Enter');
        await layout('hero-product-stage').press('Enter');
        await chosen();
        const turnPage = async (name, range) => {
            const button = panel.getByRole('button', {name, exact: true});
            await button.focus();
            assert.ok(await button.evaluate(el => el.matches(':focus')), name);
            await page.keyboard.press('Enter');
            assert.match(await panel.locator('[data-layout-count]').innerText(), range);
            assert.ok(await panel.locator('[data-layout-id]').first().evaluate(el => el.matches(':focus')));
        };
        for (const [width, height, font] of [
            [320, 568, 100], [390, 844, 100], [768, 950, 100], [1200, 800, 100],
            [320, 568, 200], [640, 360, 200], [1200, 800, 200],
        ]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            await turnPage('Next layouts', /^9–16 of /);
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
            await turnPage('Previous layouts', /^1–8 of /);
            for (const expanded of [false, true]) {
                if (expanded) await expand.press('Enter');
                const preview = await panel.evaluate(el => {
                    const layout = el.querySelector('.layout-boards');
                    const frame = layout.querySelector('[data-selected] iframe');
                    const rect = frame.getBoundingClientRect();
                    const controls = el.querySelectorAll('.layout-toolbar button, .layout-controls button, .layout-sides button');
                    const fits = [...controls].every(button => {
                        const box = button.getBoundingClientRect();
                        return box.height >= 44 && box.left >= 0 && box.right <= innerWidth + 1;
                    });
                    return fits && layout.scrollWidth <= layout.clientWidth + 1 && rect.height > 60 &&
                        rect.top >= 0 && rect.bottom <= innerHeight + 1 && rect.right <= innerWidth + 1;
                });
                assert.ok(preview, width + 'px / ' + font + '% / expanded ' + expanded);
            }
            await page.keyboard.press('Escape');
            assert.ok(await search.isVisible());
        }
        await page.keyboard.press('Escape');
        assert.deepEqual(writes(), []);
    });
}
