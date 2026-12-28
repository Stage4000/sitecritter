import assert from 'node:assert/strict';

export function registerBlockTryCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const home = {type: 'hero', heading: 'North shore weekends'};
    const studio = 'hero-invitation-running-start';
    const essay = 'section-gallery-chapter-break-essay';
    const focused = locator => locator.evaluate(el => el === document.activeElement);

    async function start(t, {width = 1440, blocks = [home], second, touch = false, writes = []} = {}) {
        const call = fixture(t);
        if (blocks.length) {
            const before = await call({path});
            const result = await call({path, method: 'POST', form: {
                _csrf: 'authoring-release-token', title: 'North shore journal', slug: '/', is_homepage: '1',
                access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
                content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
            }});
            assert.equal(result.status, 302, result.body.slice(0, 180));
        }
        if (second) {
            const target = base + '/pages/2';
            const before = await call({path: target});
            const result = await call({path: target, method: 'POST', form: {
                _csrf: 'authoring-release-token', title: 'Plan your visit', slug: '/visit', is_homepage: '0',
                access_revision: String(before.pages.find(p => Number(p.id) === 2).current_revision_id),
                content_mode: 'blocks', block_stack_json: JSON.stringify(second),
            }});
            assert.equal(result.status, 302, result.body.slice(0, 180));
        }
        const {context, requests, unexpected} = await mount(t, call,
            {width, js: true, touch, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(8500);
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await page.goto(origin + (blocks.length ? path : base + '/pages/create') + '#design');
        if (blocks.length) await ready();
        else await editor.locator('.visual-blank').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const tray = editor.locator('.visual-library');
        const open = () => editor.locator('[data-canvas-add]').press('Enter');
        const triggers = tray.getByRole('button', {name: 'Try on page', exact: true});
        const panel = editor.getByRole('dialog', {name: 'Try on page'});
        const find = key => panel.locator('[data-try-' + key + ']');
        const choices = find('list').locator('.studio-preset');
        const active = panel.frameLocator('.try-paper[data-active] iframe:visible').locator('[data-try-block]');
        const preview = id => panel.frameLocator('.try-paper[data-active] iframe:visible')
            .locator('[data-try-block][data-layout="' + id + '"]').waitFor();
        const canvases = () => requests.filter(r => r.method === 'POST' && r.path === base + '/canvas');
        return {page, call, editor, stack, ready, tray, open, triggers, panel, find, choices, active, preview, canvases};
    }

    test('Try on page shares lead text by block type and publishes only the selected proposal', async t => {
        const {page, editor, stack, ready, open, triggers, panel, find, preview, active, choices} = await start(t, {
            second: [{type: 'content', heading: 'Arrival', body: 'By train'}],
            writes: [[path, 200], [base + '/releases', 200]],
        });
        const original = await stack();
        const words = 'Make time for the lake';
        const body = 'A long weekend.\n\nBring a book & a friend.';
        await open();
        await triggers.first().press('Enter');
        await preview(studio);
        await find('link').selectOption('/visit');
        await preview(studio);
        await find('text').press('Enter');
        const heading = find('fields').getByLabel('Heading', {exact: true});
        assert.ok(await focused(heading));
        await heading.evaluate(input => input.addEventListener('input', () => {
            const panel = input.closest('dialog');
            const frame = panel.querySelector('[data-try-frame] iframe');
            input.dataset.guarded = String(panel.querySelector('[data-try-add]').disabled
                && frame?.inert && !frame.contentDocument.querySelector('[data-try-block]'));
        }, {once: true}));
        await heading.fill(words);
        assert.equal(await heading.getAttribute('data-guarded'), 'true');
        await heading.press('Enter');
        await find('fields').getByLabel('Body text', {exact: true}).fill(body);
        await find('fields').getByLabel('Button text', {exact: true}).fill('Getting here');
        await find('done').press('Enter');
        await preview(studio);
        await find('pin').press('Enter');
        await find('next').press('Enter');
        await preview(essay);
        assert.notEqual(await active.locator('h2').textContent(), words);
        await find('search').fill('Campaign poster');
        await choices.first().press('Enter');
        await preview('hero-campaign-poster');
        assert.equal(await active.locator('h2').textContent(), words);
        assert.equal(await find('link').inputValue(), '/contact/');
        await find('text').press('Enter');
        await heading.fill('Weekends on Lake Louise');
        await find('done').press('Enter');
        await preview('hero-campaign-poster');
        await panel.locator('.try-tabs button').first().press('Enter');
        await preview(studio);
        assert.equal(await active.locator('h2').textContent(), 'Weekends on Lake Louise');
        assert.equal(await find('link').inputValue(), '/visit');
        assert.deepEqual(await stack(), original);
        await find('add').press('Enter');
        await ready();
        const selected = await stack();
        assert.equal(selected[1].body, body);
        assert.equal(selected[1].button.label, 'Getting here');
        assert.equal(selected[1].button.url, '/visit');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        const consent = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await consent.isChecked());
        await consent.check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const published = page.locator('[data-layout="' + studio + '"]');
        assert.equal(await published.locator('h2').textContent(), selected[1].heading);
        assert.equal(await published.getByRole('link', {name: 'Getting here'}).getAttribute('href'), '/visit');
        assert.equal(await page.locator('[data-layout="hero-campaign-poster"],[data-try-fields]').count(), 0);
    });

    test('Try on page keeps the last picture inert while replacement frames load', async t => {
        const {open, triggers, find, preview, active, stack} = await start(t);
        const original = await stack();
        await open();
        await triggers.first().press('Enter');
        await preview(studio);
        await find('text').press('Enter');
        const frame = find('frame');
        // Observe the handoff itself. Waiting for a timer can miss a blank
        // between resolving the HTML request and decoding the new document.
        await frame.evaluate(viewport => {
            const log = [];
            viewport.swaps = log;
            const add = viewport.closest('dialog').querySelector('[data-try-add]');
            new MutationObserver(() => {
                if (!viewport.querySelector('iframe[hidden]')) return;
                const previous = viewport.querySelector('iframe:not([hidden])');
                log.push(Boolean(previous?.inert && !previous.contentDocument.querySelector('[data-try-block]')
                    && add.disabled && viewport.getAttribute('aria-busy') === 'true'));
            }).observe(viewport, {childList: true});
        });
        const heading = find('fields').getByLabel('Heading', {exact: true});
        for (const value of ['A morning by the lake', 'An evening on the shore']) {
            await heading.fill(value);
            await preview(studio);
            assert.equal(await active.locator('h2').textContent(), value);
            assert.equal(await frame.locator('iframe').count(), 1);
            assert.equal(await frame.locator('iframe').evaluate(el => el.inert), false);
            assert.ok(await find('add').isEnabled());
        }
        assert.deepEqual(await frame.evaluate(el => el.swaps), [true, true]);
        assert.deepEqual(await stack(), original);
    });

    test('Try on page rejects stale words, restores individual samples and forgets text on cancel', async t => {
        const {page, stack, open, triggers, panel, find, preview, active} = await start(t);
        const original = await stack();
        await open();
        await triggers.first().click();
        await preview(studio);
        const html = await panel.frameLocator('iframe').locator('html').evaluate(el => el.outerHTML);
        const title = await active.locator('h2').textContent();
        await find('text').click();
        const heading = find('fields').getByLabel('Heading', {exact: true});
        await heading.fill(' '.repeat(5));
        assert.equal(await heading.getAttribute('aria-invalid'), 'true');
        assert.ok(await find('add').isDisabled());
        await heading.fill('🦉'.repeat(49));
        assert.match(await find('fields').innerText(), /96 characters/);
        await page.route('**/builder/canvas', route => route.fulfill({json: {html}}), {times: 1});
        await heading.fill('The river <em>walk</em>');
        await panel.getByText(/did not match/).waitFor();
        assert.ok(await find('add').isDisabled());
        await find('retry').press('Enter');
        await preview(studio);
        assert.equal(await active.locator('h2').textContent(), 'The river <em>walk</em>');
        assert.equal(await active.locator('em').count(), 0);
        await panel.getByRole('button', {name: 'Restore sample heading', exact: true}).press('Enter');
        await preview(studio);
        assert.equal(await active.locator('h2').textContent(), title);
        await heading.fill('Only for this comparison');
        await heading.press('Escape');
        assert.ok(await focused(find('text')));
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        await triggers.first().press('Enter');
        await preview(studio);
        assert.equal(await active.locator('h2').textContent(), title);
        assert.deepEqual(await stack(), original);
    });

    test('Try on page text controls fit a phone, landscape, large text and forced colors', async t => {
        const {page, open, triggers, panel, find, preview, active} = await start(t, {width: 390, touch: true});
        await open();
        await triggers.first().tap();
        await preview(studio);
        await find('text').tap();
        for (const [width, height, zoom] of [[320, 650, 1], [844, 390, 1], [1200, 780, 1], [320, 650, 2]]) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({forcedColors: zoom === 2 ? 'active' : 'none'});
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, zoom);
            await find('fields').getByLabel('Heading', {exact: true}).fill('A day at the coast ' + width);
            assert.deepEqual(await panel.evaluate(el => [el, ...el.querySelectorAll(
                '[data-try-words],.try-text-body,.try-text-top,.try-text-actions,.try-text-label,.studio-field,button'
            )].filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1).map(n => n.outerHTML.slice(0, 100))), []);
        }
        await find('done').tap();
        await preview(studio);
        assert.equal(await active.locator('h2').textContent(), 'A day at the coast 320');
        await find('text').tap();
        await find('reset').tap();
        await find('done').tap();
        await preview(studio);
        assert.notEqual(await active.locator('h2').textContent(), 'A day at the coast 320');
    });

    test('Try on page compares designs with unsaved content, adds one editable block and publishes only the checked result', async t => {
        const {page, editor, ready, open, triggers, stack, panel, find, preview, active, canvases, call} = await start(t, {
            writes: [[path, 200], [base + '/releases', 200]],
        });
        const title = 'A night by the lake';
        const original = await stack();
        const heading = editor.locator('.studio-heading-field input');
        await heading.fill(title);
        await ready();
        const before = await stack();
        assert.notDeepEqual(original, before);
        await open();
        await triggers.first().press('Enter');
        await preview(studio);
        const first = panel.frameLocator('iframe').first();
        assert.equal(await first.locator('main h1').textContent(), title);
        assert.equal(await first.locator('a[href], script, form, input:not([inert])').count(), 0);
        assert.equal(await find('frame').locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        await find('pin').press('Enter');
        await find('next').press('Enter');
        await preview(essay);
        assert.equal(await panel.locator('iframe:visible').count(), 2);
        assert.equal(await active.getAttribute('data-canvas-block'), '1');
        const count = canvases().length;
        const tabs = panel.locator('.try-tabs button');
        await tabs.first().press('Enter');
        await preview(studio);
        await find('size="390"').press('Enter');
        for (const frame of await panel.locator('iframe').all()) {
            assert.equal(await frame.evaluate(el => el.contentWindow.innerWidth), 390);
        }
        await tabs.last().press('Enter');
        await preview(essay);
        assert.equal(canvases().length, count);
        assert.deepEqual(await stack(), before);
        await find('add').press('Enter');
        await ready();
        assert.ok(await focused(editor.locator('#visual-section')));
        const selected = await stack();
        assert.deepEqual(selected.slice(0, 1), before);
        assert.equal(selected.length, 2);
        assert.equal(selected[1].style.layout, essay);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), selected);
        await heading.fill('Rooms near the water');
        assert.equal((await stack())[1].heading, 'Rooms near the water');
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const consent = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await consent.isChecked());
        await consent.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('main h1').textContent(), title);
        assert.equal(await page.locator('[data-layout="' + essay + '"] h2').textContent(), 'Rooms near the water');
        assert.equal(await page.locator('[data-layout="' + studio + '"],[data-canvas-block],[data-try-block],.block-try').count(), 0);
        assert.ok(await page.locator('main img[src^="/media/"]').count() >= 3);
    });

    test('Try on page retains the search, position and favorite list after cancelling and can expand a single result', async t => {
        const {page, editor, open, triggers, tray, stack, panel, preview, find, choices} = await start(t);
        const original = await stack();
        await open();
        await tray.locator('[data-place=before]').press('Enter');
        const search = tray.locator('[data-palette-search]');
        await search.fill('Studio project spotlight');
        await tray.getByRole('button', {name: 'Favorite block'}).press('Space');
        await tray.getByRole('button', {name: 'Favorites', exact: true}).press('Enter');
        await search.press('ArrowDown');
        await page.keyboard.press('Tab');
        assert.ok(await focused(tray.getByRole('button', {name: 'Preview', exact: true})));
        await page.keyboard.press('Tab');
        assert.ok(await focused(triggers));
        await page.keyboard.press('Enter');
        await preview(studio);
        assert.equal(await choices.count(), 1);
        assert.equal(await find('position').evaluate(el => el.selectedIndex), 0);
        await find('pin').press('Enter');
        assert.equal(await choices.count(), 8);
        await find('search').fill('orchid-unmatched');
        assert.equal(await find('count').textContent(), 'No matches');
        await panel.getByRole('button', {name: 'Clear search'}).press('Enter');
        await find('search').press('ArrowDown');
        await page.keyboard.press('PageDown');
        assert.match(await find('count').textContent(), /^9–16/);
        await page.keyboard.press('Home');
        await page.keyboard.press('ArrowRight');
        assert.ok(await focused(choices.nth(1)));
        await page.keyboard.press('Enter');
        await preview(essay);
        await find('position').selectOption({index: 1});
        for (const side of await panel.locator('.try-paper').all()) {
            await side.frameLocator('iframe:visible').locator('[data-try-block][data-canvas-block="1"]').waitFor();
        }
        await find('pin').press('Control+s');
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(triggers));
        assert.equal(await search.inputValue(), 'Studio project spotlight');
        assert.equal(await tray.locator('[data-place=before]').getAttribute('aria-pressed'), 'true');
        assert.equal(await tray.locator('[data-palette-favorites]').getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await stack(), original);
        await search.press('Escape');
        await editor.locator('[data-canvas-done]').press('Enter');
        assert.equal(await page.locator('.studio-try, .block-try').count(), 0);
    });

    test('Try on page keeps a pinned option on preview failure and rejects mismatched layouts and a stale draft', async t => {
        const {page, open, triggers, stack, panel, preview, find} = await start(t);
        const before = await stack();
        await open();
        await triggers.first().click();
        await preview(studio);
        const old = await panel.frameLocator('iframe').locator('html').evaluate(el => el.outerHTML);
        await find('pin').click();
        await page.route('**/builder/canvas', route => route.fulfill({status: 503, body: '{}'}), {times: 1});
        await find('next').click();
        const retry = panel.locator('[data-active] [data-try-retry]');
        await retry.waitFor();
        assert.ok(await find('add').isDisabled());
        await page.route('**/builder/canvas', route => route.fulfill({json: {html: old}}), {times: 1});
        await retry.press('Enter');
        await panel.locator('[data-active] [role=status]').filter({hasText: /did not match/}).waitFor();
        assert.ok(await find('add').isDisabled());
        await panel.locator('.try-tabs button').first().click();
        await preview(studio);
        assert.ok(await find('add').isEnabled());
        await panel.locator('.try-tabs button').last().press('Enter');
        await retry.press('Enter');
        await preview(essay);
        const form = page.locator('form:has([data-stack-input])');
        await form.evaluate(el => el.setAttribute('aria-busy', 'true'));
        assert.ok(await find('add').isDisabled());
        await form.evaluate(el => el.removeAttribute('aria-busy'));
        assert.ok(await find('add').isEnabled());
        await form.locator('[name=access_revision]').evaluate(el => { el.value = '9999'; });
        await find('add').press('Enter');
        assert.ok(await find('add').isDisabled());
        assert.match(await panel.locator('[data-active] [role=status]').textContent(), /page changed/);
        await find('close').click();
        assert.deepEqual(await stack(), before);
    });

    test('Try on page adapts the comparison and chooser to touch, large text and forced colors', async t => {
        const {page, stack, open, triggers, panel, choices, find, active, preview, ready} = await start(t, {width: 390, touch: true});
        await page.setViewportSize({width: 390, height: 844});
        await open();
        await triggers.first().tap();
        await preview(studio);
        await find('pin').tap();
        await find('next').tap();
        await preview(essay);
        const tabs = panel.locator('.try-tabs button');
        async function fits() {
            for (const frame of await panel.locator('iframe:visible').all()) {
                const fitted = await frame.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    const parent = el.parentElement;
                    return Math.abs(box.width - parent.clientWidth) <= 1 && Math.abs(box.height - parent.clientHeight) <= 1;
                });
                assert.ok(fitted, 'Each visible frame fills its viewport when switching sides');
            }
            const issues = await panel.evaluate(el => [el, ...el.querySelectorAll(
                '.try-header,.try-stage,.try-tools,.try-tabs,.try-pages,.try-step,#try-choices,.try-search,[data-try-list],.try-footer,.try-pager,button'
            )].filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1)
                .map(n => n.className + ' ' + n.clientWidth + '/' + n.scrollWidth));
            assert.deepEqual(issues, []);
        }
        for (const [width, height, zoom] of [[320, 680, 1], [768, 950, 1], [1200, 880, 1], [844, 390, 1], [320, 680, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, zoom);
            await page.emulateMedia({forcedColors: width === 844 ? 'active' : 'none'});
            await tabs.first().tap();
            await preview(studio);
            await fits();
            await tabs.last().tap();
            await preview(essay);
            assert.equal(await active.getAttribute('data-canvas-block'), '1');
            const small = await find('browse').isVisible();
            if (small) await find('browse').tap();
            await fits();
            assert.ok(await choices.first().isVisible());
            if (small) await find('browse').tap();
        }
        await find('pin').tap();
        assert.equal(await panel.locator('iframe').count(), 1);
        await find('add').tap();
        await ready();
        assert.equal((await stack())[1].style.layout, essay);
    });

    test('Try on page discards a late response and can return a new page to empty with one undo', async t => {
        const {page, editor, stack, open, triggers, panel, find, preview, ready} = await start(t, {blocks: []});
        await open();
        await triggers.first().press('Enter');
        await preview(studio);
        assert.ok(await find('position').isDisabled());
        const held = Promise.withResolvers();
        const arrived = Promise.withResolvers();
        const finished = Promise.withResolvers();
        await page.route('**/builder/canvas', async route => {
            arrived.resolve();
            await held.promise;
            try {
                await route.fulfill({status: 503, body: '{}'});
            } finally {
                finished.resolve();
            }
        }, {times: 1});
        try {
            await find('next').press('Enter');
            await arrived.promise;
            assert.ok(await find('add').isDisabled());
            await find('prev').press('Enter');
            await preview(studio);
        } finally {
            held.resolve();
        }
        await finished.promise;
        assert.equal(await panel.locator('iframe').count(), 1);
        assert.equal(await panel.locator('[data-try-retry]:visible').count(), 0);
        assert.deepEqual(await stack(), []);
        await find('add').press('Enter');
        await ready();
        assert.deepEqual((await stack()).map(block => block.style.layout), [studio]);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await editor.locator('.visual-blank').waitFor();
        assert.deepEqual(await stack(), []);
    });

    test('Try on page lets either live pane win and places it before the selected block', async t => {
        const {ready, stack, open, tray, triggers, panel, find, active, preview, canvases} = await start(t);
        const before = await stack();
        await open();
        await tray.locator('[data-place=before]').press('Enter');
        await triggers.first().press('Enter');
        await preview(studio);
        await find('pin').press('Enter');
        await find('next').press('Enter');
        await preview(essay);
        const calls = canvases().length;
        const a = panel.frameLocator('iframe').first().locator('[data-try-block]');
        await a.click();
        await preview(studio);
        assert.equal(await active.getAttribute('data-canvas-block'), '0');
        assert.equal(await panel.locator('.try-tabs button').first().getAttribute('aria-pressed'), 'true');
        await active.evaluate(el => el.ownerDocument.defaultView.scrollTo(0, 10000));
        await find('locate').press('Enter');
        assert.ok(await active.evaluate(el => el.getBoundingClientRect().bottom > 0));
        await find('pin').press('Enter');
        assert.equal(await panel.locator('iframe').count(), 1);
        assert.equal(canvases().length, calls);
        assert.deepEqual(await stack(), before);
        await find('add').press('Enter');
        await ready();
        assert.equal((await stack())[0].style.layout, studio);
        assert.deepEqual((await stack()).slice(1), before);
    });

    test('Try on page respects member restrictions and stays out of multi-select', async t => {
        const {page, editor, ready, stack, open, tray, triggers, panel, find} = await start(t);
        await editor.locator('[data-canvas-done]').press('Enter');
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        const before = await stack();
        await open();
        const search = tray.locator('[data-palette-search]');
        await search.fill('Studio project spotlight');
        assert.ok(await tray.getByRole('button', {name: 'Preview', exact: true}).isVisible());
        assert.equal(await triggers.count(), 0);
        await search.fill('');
        await tray.getByRole('button', {name: 'Only blocks that fit'}).press('Enter');
        await triggers.first().press('Enter');
        await panel.locator('[data-try-add]:enabled').waitFor();
        await find('search').fill('Chapter-break image essay');
        assert.equal(await find('count').textContent(), 'No matches');
        await panel.press('Escape');
        await tray.locator('[data-select-many]').press('Enter');
        await editor.locator('.block-selection[open]').waitFor();
        assert.equal(await editor.locator('.studio-try:visible').count(), 0);
        assert.deepEqual(await stack(), before);
    });

    test('Try on page blocks oversized proposals before rendering or writing a draft', async t => {
        const {page, stack, open, triggers, find, panel, canvases} = await start(t);
        const before = await stack();
        const count = canvases().length;
        const limit = Number(await page.locator('[data-stack-input]').getAttribute('data-page-limit'));
        assert.ok(limit > 0);
        await page.locator('[name=seo_description]').evaluate((el, bytes) => {
            el.value = 'é'.repeat(bytes / 2 - 100);
        }, limit);
        await open();
        await triggers.first().press('Enter');
        assert.match(await panel.locator('[data-active] [role=status]').textContent(), /too large to save/);
        assert.ok(await find('add').isDisabled());
        assert.ok(await find('pin').isDisabled());
        assert.equal(canvases().length, count);
        await panel.press('Escape');
        assert.deepEqual(await stack(), before);
    });

    test('Try on page binds only the winning sample links to a saved section and keeps the catalog unchanged', async t => {
        const contact = {type: 'form', heading: 'Ask about your stay', enabled: true, submit_label: 'Send',
            success_message: 'Your note is on its way.'};
        const {page, ready, stack, editor, open, triggers, panel, preview, find, choices} = await start(t, {
            blocks: [home, contact],
            second: [{type: 'content', heading: 'Arriving by rail', body: 'Get off at North Station.', anchor: 'section-arrival'}],
        });
        const original = await stack();
        const cards = 'section-cards-dining-counter-dispatch';
        await open();
        await triggers.first().press('Enter');
        await preview(studio);
        const link = find('link');
        assert.equal(await link.inputValue(), '/contact/');
        assert.match(await find('hint').innerText(), /sample link/);
        assert.deepEqual(await link.locator('option').evaluateAll(items => items.map(item => item.value)),
            ['/contact/', '#contact', '/visit', '/visit/#section-arrival']);
        await link.selectOption('#contact');
        await preview(studio);
        await find('pin').press('Enter');
        await find('search').fill('Dining counter dispatch');
        await choices.first().press('Enter');
        await preview(cards);
        assert.equal(await link.inputValue(), '/contact/');
        assert.equal(await panel.getByLabel('2 button links').count(), 1);
        await link.selectOption('/visit/#section-arrival');
        await preview(cards);
        await panel.locator('.try-tabs button').first().press('Enter');
        assert.equal(await link.inputValue(), '#contact');
        await panel.locator('.try-tabs button').last().press('Enter');
        assert.equal(await link.inputValue(), '/visit/#section-arrival');
        assert.deepEqual(await stack(), original);
        await find('add').press('Enter');
        await ready();
        const inserted = (await stack()).find(block => block.style?.layout === cards);
        assert.deepEqual(inserted.items.map(item => item.button.url), ['/visit/#section-arrival', '/visit/#section-arrival']);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        await open();
        await triggers.first().press('Enter');
        await preview(studio);
        assert.equal(await link.inputValue(), '/contact/');
        await find('search').fill('Dining counter dispatch');
        await choices.first().press('Enter');
        await preview(cards);
        assert.equal(await link.inputValue(), '/contact/');
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), original);
    });

    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') {
        test('Try on page full catalog visits each compatible layout once at three preview widths', {timeout: 900000}, async t => {
            const {page, stack, open, triggers, panel, find, active} = await start(t, {width: 320});
            const original = await stack();
            const entries = await page.locator('[data-builder-authored-catalog]').evaluate(n =>
                JSON.parse(n.textContent).map(({id, name}) => [id, name]));
            const remaining = new Map(entries);
            assert.equal(remaining.size, entries.length);
            assert.ok(remaining.size >= 1000);
            await open();
            await triggers.first().press('Enter');
            const device = width => find('size="' + (width === 320 ? 'fit' : width) + '"');
            for (let i = 0; i < entries.length; i++) {
                if (i) await find('next').press('Enter');
                await active.waitFor();
                const id = await active.getAttribute('data-layout');
                assert.equal(await find('name').textContent(), remaining.get(id), id);
                assert.ok(remaining.delete(id));
                for (const width of [320, 768, 1200]) {
                    await device(width).press('Enter');
                    const visible = await active.evaluate((element, expected) => {
                        const doc = element.ownerDocument;
                        const rect = element.getBoundingClientRect();
                        return doc.defaultView.innerWidth === expected && doc.documentElement.scrollWidth <= expected + 1 &&
                            rect.height > 0 && rect.width > 0 && rect.left >= -1 && rect.right <= expected + 1 &&
                            rect.top < doc.defaultView.innerHeight && rect.bottom > 0;
                    }, width);
                    assert.ok(visible, id + ' at ' + width);
                }
                if ((i + 1) % 100 === 0) t.diagnostic((i + 1) + ' authored layouts previewed');
            }
            assert.equal(remaining.size, 0);
            assert.ok(await find('next').isDisabled());
            await panel.press('Escape');
            assert.deepEqual(await stack(), original);
        });
    }
}
