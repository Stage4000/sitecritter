import assert from 'node:assert/strict';
import {registerStarterOutlineCases} from './builder-canvas-starter-outline-cases.mjs';

export function registerCanvasStarterCases({test, fixture, mount, origin, publicOrigin, base}) {
    const create = base + '/pages/create';

    test('Kept design opens only a built-in first page in the current website and never creates a draft on its own', async t => {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.goto(origin + base);
        const memory = 'sitecritter.start-design';
        const remember = value => page.evaluate(([id, key]) => sessionStorage.setItem(id, key), [memory, value]);
        const suggestion = page.locator('.kept-design');
        await remember('flowers');
        await page.reload();
        assert.equal(await suggestion.count(), 0, 'a site with saved pages keeps its normal navigation');
        const before = await call({path: base, control: 'empty_pages'});
        for (const key of ['constructor', '__proto__', 'https://elsewhere.invalid', 'flowers&copy_page_id=1',
            'flowers:stay.hero,rooms.pricing', 'flowers:stay.hero,stay.hero,stay.form', 'flowers:stay.hero,studio.pricing,stay.form',
            'flowers:stay.hero,stay.form:other', 'flowers:stay.hero,__proto__.content,stay.form', 'flowers:stay.hero,stay.form&copy_page_id=1']) {
            await remember(key);
            await page.reload();
            assert.equal(await suggestion.isVisible(), false);
            assert.equal(await suggestion.locator('[data-use-kept]').getAttribute('href'), null);
        }
        await remember('surf');
        await page.reload();
        await suggestion.getByRole('button', {name: 'Forget design'}).press('Space');
        assert.equal(await suggestion.isVisible(), false);
        assert.equal(await page.evaluate(id => sessionStorage.getItem(id), memory), null);
        assert.ok(await page.getByRole('link', {name: 'Create your first page'}).isVisible());

        await remember('flowers');
        await page.reload();
        const start = suggestion.getByRole('link', {name: 'Start with this design'});
        assert.equal(await start.getAttribute('href'), origin + create + '?design=flowers#design');
        assert.equal(await page.getByRole('link', {name: 'Start from scratch'}).getAttribute('href'), create + '#design');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await start.press('Enter');
        await page.waitForURL(origin + create + '?design=flowers#design');
        const editor = page.locator('dialog.visual-editor[open]');
        const canvas = editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible');
        assert.equal(await canvas.locator('main h1').innerText(), 'Let it grow wild.');
        assert.deepEqual(requests.filter(r => r.method !== 'GET' && r.path !== base + '/canvas'), []);
        const after = await call({path: base});
        for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) {
            assert.deepEqual(after[key], before[key], key);
        }
        assert.deepEqual(unexpected, []);
        assert.deepEqual(errors, []);
    });

    async function open(t, {path = 'create', width = 1440, seed = true} = {}) {
        const call = fixture(t);
        const before = await call(seed ? {path: base, control: 'installed_page_sets'} : {path: base});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(8000);
        const editor = page.locator('dialog.visual-editor[open]');
        const command = name => editor.locator('[data-canvas-' + name + ']:visible').press('Enter');
        const chooser = editor.locator('dialog.canvas-starters[open]');
        const search = chooser.getByRole('searchbox');
        const use = chooser.locator('[data-starter-use]');
        const preview = chooser.frameLocator('iframe:visible');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const noWrites = async () => {
            assert.deepEqual(requests.filter(r => r.method !== 'GET' && r.path !== base + '/canvas').map(r => r.path), []);
            const now = await call({path: base});
            for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) {
                assert.deepEqual(now[key], before[key], key);
            }
        };
        t.after(() => {
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
        });
        await page.goto(origin + base + '/pages/' + path + '#design');
        let opener;
        if (path === 'create') {
            opener = editor.locator('.visual-blank [data-page-gallery]');
        } else {
            await ready();
            await command('pages');
            opener = editor.locator('#visual-pages [data-page-gallery]');
        }
        await opener.press('Enter');
        await chooser.waitFor();
        return {call, page, editor, context, chooser, search, use, preview, ready, command, opener, noWrites, requests};
    }

    registerStarterOutlineCases({test, open, origin, create});

    test('Page set switcher follows a companion outside the filter and returns to the same result', async t => {
        const {page, chooser, use, preview, search, noWrites, requests} = await open(t, {width: 320});
        const term = 'walking holiday guide walks';
        await search.fill(term);
        assert.equal(await chooser.locator('[data-starter-count]').innerText(), '1 page');
        const match = chooser.locator('button[data-starter-page]:visible');
        const card = chooser.locator('[data-kind=set]:visible');
        const destination = await card.locator('[data-starter-slug="/stay"]').getAttribute('data-starter-page');
        assert.equal(await card.locator('img.starter-art').getAttribute('src'), '/assets/builder-demos/cover-walk-river.webp');
        const initial = requests.filter(r => r.path === create).length;
        await search.press('Enter');
        await use.waitFor();
        await preview.getByRole('heading', {name: 'River path or ridge?'}).waitFor();
        assert.match(await chooser.locator('#starter-action-note').textContent(), /\/stay/);
        const related = chooser.getByRole('combobox', {name: 'Preview another page in this design'});
        assert.deepEqual(await related.locator('option').allTextContents(),
            ['1. Welcome · /', '2. Walks · /walks', '3. Plan a stay · /stay']);
        assert.equal(await related.evaluate(el => el.selectedIndex), 1);
        assert.equal(await chooser.locator('[data-starter-step]:visible').count(), 0);
        await chooser.getByRole('button', {name: 'Back to page designs'}).press('Tab');
        assert.ok(await related.evaluate(el => el.matches(':focus')));
        await related.press('End');
        await preview.getByRole('heading', {name: 'A little planning before you arrive'}).waitFor();
        await use.waitFor();
        assert.equal(await use.getAttribute('href'), origin + destination + '#design');
        assert.equal(await use.innerText(), 'Use this page');
        assert.equal(await use.getAttribute('target'), null);
        assert.match(await chooser.locator('#starter-action-note').textContent(), /Only this page/);
        assert.doesNotMatch(await chooser.locator('#starter-action-note').textContent(), /\/stay/);
        assert.equal(await preview.locator('script,form,a[href]').count(), 0);
        assert.equal(requests.filter(r => r.path === create).length, initial + 2);
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: width < 768 ? 640 : 900});
            for (const size of ['100%', '200%']) {
                await page.evaluate(value => { document.documentElement.style.fontSize = value; }, size);
                assert.ok(await chooser.evaluate(el => el.scrollWidth <= el.clientWidth + 1), width + ' at ' + size);
                assert.ok(await related.evaluate(el => el.clientWidth >= 44 && el.offsetHeight >= 44));
            }
        }
        await related.press('Escape');
        assert.equal(await search.inputValue(), term);
        assert.ok(await match.evaluate(el => el.matches(':focus')));
        await search.fill('artist residency');
        await search.press('Enter');
        await use.waitFor();
        assert.equal(await related.count(), 0);
        assert.equal(await use.getAttribute('href'), origin + create + '?design=residency#design');
        assert.equal(await use.innerText(), 'Use this design');
        await noWrites();
    });

    test('Page set switcher withholds a stale destination and recovers after an unavailable page', async t => {
        const {page, chooser, search, use, preview, noWrites} = await open(t);
        await search.fill('textile design studio collection');
        const card = chooser.locator('[data-kind=set]:visible');
        assert.equal(await card.locator('img.starter-art').getAttribute('src'), '/assets/builder-demos/cover-cloth-check.webp');
        const contact = await card.locator('[data-starter-slug="/commissions"]').getAttribute('data-starter-page');
        await search.press('Enter');
        await use.waitFor();
        const related = chooser.locator('[data-starter-related]');
        assert.equal(await preview.locator('main img').count(), 3);
        await page.route('**/pages/create?*design_preview=1', route => route.fulfill({
            contentType: 'text/html', body: '<main><div data-builder-block>Not a sample</div><form></form></main>',
        }), {times: 1});
        await related.selectOption({index: 2});
        const retry = chooser.getByRole('button', {name: 'Try again'});
        await retry.waitFor();
        assert.equal(await use.getAttribute('href'), null);
        assert.ok(await use.isHidden());
        assert.equal(await chooser.locator('iframe, [data-outline-jump] option').count(), 0);
        await retry.press('Enter');
        await preview.getByRole('heading', {name: 'Begin with the room'}).waitFor();
        await use.waitFor();
        assert.equal(await use.getAttribute('href'), origin + contact + '#design');
        assert.equal(await chooser.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        await noWrites();
    });

    test('Page set switcher keeps unsaved work while opening only the chosen page for editing', async t => {
        const {page, editor, context, chooser, opener, search, use, command, noWrites} = await open(t, {path: '2', width: 390});
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await command('setup');
        const field = editor.locator('[data-page-field=title]');
        await field.fill('Notes from the loom');
        await command('pages');
        await opener.press('Enter');
        await search.fill('textile design studio commissions');
        await search.press('Enter');
        await use.waitFor();
        const card = chooser.locator('[data-kind=set]:not([hidden])');
        const destination = await card.locator('[data-starter-slug="/collection"]').getAttribute('data-starter-page');
        await chooser.locator('[data-starter-related]').selectOption({index: 1});
        await use.waitFor();
        assert.equal(await use.getAttribute('href'), origin + destination + '#design');
        assert.equal(await use.getAttribute('target'), '_blank');
        assert.equal(await use.getAttribute('rel'), 'noopener');
        assert.match(await chooser.locator('#starter-action-note').textContent(), /new tab/);
        const opened = context.waitForEvent('page', {timeout: 9000});
        await use.press('Enter');
        const next = await opened;
        await next.waitForURL(origin + destination + '#design');
        assert.equal(await next.evaluate(() => window.opener), null);
        await next.locator('dialog.visual-editor[open]').frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible')
            .getByRole('heading', {name: 'Studies in repetition'}).waitFor();
        assert.equal(await next.locator('#builder-page-slug').inputValue(), '/collection');
        await next.close();
        assert.equal(await field.inputValue(), 'Notes from the loom');
        await noWrites();
    });

    test('Canvas page designs preview every active single page without writing or following links', {timeout: 90000}, async t => {
        const {page, chooser, use, preview, noWrites, requests} = await open(t);
        const covers = await chooser.locator('.starter-art').evaluateAll(nodes => nodes.map(node =>
            node instanceof HTMLImageElement ? 'image:' + node.getAttribute('src') : 'svg:' + node.innerHTML));
        assert.equal(covers.length, 22, 'every installed page set renders its own cover');
        assert.equal(new Set(covers).size, 22, 'every installed page set has its own cover');
        assert.ok(covers.includes('image:/assets/builder-demos/auto-detail.webp'));
        const buttons = chooser.locator('[data-starter-page]');
        const paths = await buttons.evaluateAll(nodes => nodes.map(node => node.dataset.starterPage));
        assert.equal(paths.length, 85, '66 installed pages plus all 19 standalone designs');
        assert.equal(new Set(paths).size, paths.length, 'each preview destination is unique');
        assert.equal(paths.filter(path => path.startsWith(create + '?template_page_id=')).length, 66);
        assert.equal(requests.filter(r => r.path === create).length, 1, 'no preview until a page is chosen');
        assert.equal(await chooser.locator('form,[name=template_id]').count(), 0);
        for (const [index, path] of paths.entries()) {
            if (!index) await buttons.first().press('Enter');
            else await chooser.getByRole('button', {name: 'Next design'}).press('Enter');
            await use.waitFor();
            assert.equal(await use.getAttribute('href'), origin + path + '#design');
            assert.equal(await use.getAttribute('target'), null);
            assert.equal(await chooser.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await preview.locator('a[href],form,script').count(), 0);
            const blocks = await preview.locator('main [data-builder-block]').count();
            assert.ok(blocks >= 2);
            assert.equal(await chooser.locator('.starter-outline button').count(), blocks);
            assert.equal(await chooser.locator('[data-outline-jump] option').count(), blocks);
            for (const width of [320, 768, 1200]) {
                await page.setViewportSize({width, height: width === 320 ? 568 : 860});
                await page.evaluate(() => new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done))));
                assert.ok(await chooser.evaluate(el => el.scrollWidth <= el.clientWidth), path + ' chooser at ' + width);
                assert.ok(await preview.locator('html').evaluate(el => el.scrollWidth <= el.clientWidth), path + ' preview at ' + width);
            }
        }
        assert.ok(await chooser.getByRole('button', {name: 'Next design'}).isDisabled());
        await chooser.getByRole('button', {name: 'Phone', exact: true}).press('Enter');
        assert.equal(await preview.locator('html').evaluate(el => el.clientWidth), 390);
        await chooser.getByRole('button', {name: 'Desktop', exact: true}).press('Enter');
        assert.equal(await preview.locator('html').evaluate(el => el.clientWidth), 1200);
        await noWrites();
    });

    test('Canvas page designs launch from the overview and save a second page through checked publication', async t => {
        const call = fixture(t);
        const {context, unexpected, requests} = await mount(t, call, {width: 768, js: true});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        await page.goto(origin + base);
        await page.getByRole('link', {name: 'Create page', exact: true}).press('Enter');
        const editor = page.locator('dialog.visual-editor[open]');
        const title = editor.locator('[data-page-field=title]');
        const slug = editor.locator('[data-page-field=slug]');
        const suggest = editor.locator('[data-address-suggestion]');
        await title.fill('Contact');
        assert.equal(await suggest.textContent(), 'Use /contact-2');
        await slug.fill('/chosen');
        await title.fill('  L’été — Dining & Events!  ');
        assert.equal(await slug.inputValue(), '/chosen', 'typing a title cannot replace a chosen address');
        assert.equal(await suggest.textContent(), 'Use /lete-dining-events');
        await suggest.press('Enter');
        assert.equal(await slug.inputValue(), '/lete-dining-events');
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/lete-dining-events');
        assert.ok(await slug.evaluate(el => el.matches(':focus')));
        await editor.locator('.visual-blank [data-page-gallery]').press('Enter');
        const gallery = editor.locator('.canvas-starters');
        await gallery.getByRole('searchbox').fill('private events');
        await gallery.getByRole('searchbox').press('Enter');
        const use = gallery.locator('[data-starter-use]:visible');
        await use.waitFor();
        assert.equal(await use.getAttribute('target'), '_blank');
        assert.equal(await use.getAttribute('href'), origin + create + '?design=gather#design');
        const popup = context.waitForEvent('page', {timeout: 9000});
        await use.press('Enter');
        const next = await popup;
        next.setDefaultTimeout(10000);
        const draft = next.locator('dialog.visual-editor[open]');
        const frame = draft.frameLocator('[data-canvas-preview] iframe:visible');
        await frame.getByRole('heading', {name: 'The room is yours.'}).waitFor();
        assert.equal(await next.locator('#builder-page-slug').inputValue(), '/gather');
        assert.equal(await next.locator('#is_homepage').isChecked(), false);
        assert.equal(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').length, 0);
        const headline = 'An evening in the garden';
        await frame.locator('h1').click();
        await frame.locator('[data-canvas-text]').fill(headline);
        await frame.locator('[data-canvas-text]').press('Enter');
        await draft.locator('[data-canvas-save]').press('Enter');
        await next.waitForURL(/\/pages\/\d+#design-1$/);
        await frame.getByRole('heading', {name: headline}).waitFor();
        assert.equal((await call({path: base})).selectedId, null);
        await next.goto(origin + base + '/releases');
        await next.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await next.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await next.getByRole('status').waitFor();
        await next.goto(publicOrigin + '/gather/');
        await next.getByRole('heading', {name: headline}).waitFor();
        assert.equal(await next.locator('main [data-builder-block]').count(), 5);
        assert.equal(await next.locator('main form').count(), 1);
        assert.equal(await next.locator('main img').count(), 2);
        for (const image of await next.locator('main img').all()) await image.evaluate(el => el.decode());
        assert.equal(await next.locator('.visual-editor,[data-canvas-block]').count(), 0);
        assert.equal(await slug.inputValue(), '/lete-dining-events');
        assert.deepEqual(unexpected, []);
    });

    test('Canvas page designs filter inside a set and open only that editable template page', async t => {
        const {page, chooser, use, preview, search, editor, ready, noWrites} = await open(t, {width: 390});
        await chooser.locator('[data-filter=set]').click();
        await search.fill('menu appointments');
        await search.press('Enter');
        assert.equal(await chooser.locator('iframe').count(), 0);
        await chooser.locator('[data-starter-clear]').press('Enter');
        assert.ok(await search.evaluate(el => document.activeElement === el));
        await search.fill('restaurant menu');
        // The refreshed Restaurant starter and the Menu inside the template
        // set both legitimately match these words. Assert the exact destinations
        // and keyboard order before opening only the intended template page.
        assert.equal(await chooser.locator('[data-filter=""]').getAttribute('aria-pressed'), 'true');
        assert.equal(await chooser.locator('[data-starter-count]').textContent(), '2 pages');
        const matches = chooser.locator('button[data-starter-page]:visible');
        assert.deepEqual(await matches.evaluateAll(buttons => buttons.map(button => button.dataset.starterPage)), [
            base + '/pages/create?design=supper', base + '/pages/create?template_page_id=7',
        ]);
        await chooser.locator('[data-filter=set]').click();
        assert.equal(await chooser.locator('[data-filter=set]').getAttribute('aria-pressed'), 'true');
        assert.equal(await chooser.locator('[data-starter-count]').textContent(), '1 page');
        assert.deepEqual(await matches.evaluateAll(buttons => buttons.map(button => button.dataset.starterPage)), [base + '/pages/create?template_page_id=7']);
        await chooser.locator('[data-filter=""]').click();
        assert.equal(await chooser.locator('[data-starter-count]').textContent(), '2 pages');
        await search.press('ArrowDown');
        const restaurant = matches.first();
        assert.match(await restaurant.innerText(), /At the table/);
        assert.ok(await restaurant.evaluate(el => document.activeElement === el));
        await restaurant.press('ArrowDown');
        const menu = matches.last();
        assert.equal(await menu.textContent(), 'Menu');
        assert.ok(await menu.evaluate(el => document.activeElement === el));
        await menu.press('Home');
        assert.ok(await restaurant.evaluate(el => document.activeElement === el));
        await restaurant.press('ArrowUp');
        assert.ok(await search.evaluate(el => document.activeElement === el));
        await search.press('ArrowDown');
        await restaurant.press('End');
        assert.ok(await menu.evaluate(el => document.activeElement === el));
        await page.keyboard.press('Enter');
        const heading = await preview.locator('h1').textContent();
        assert.match(await chooser.locator('#starter-action-note').textContent(), /\/reservations/);
        await page.keyboard.press('Escape');
        assert.doesNotMatch(await chooser.locator('#starter-action-note').textContent(), /\/reservations/);
        assert.equal(await search.inputValue(), 'restaurant menu');
        assert.ok(await menu.evaluate(el => document.activeElement === el));
        await menu.press('Enter');
        // Reopening starts a fresh preview. The link has no destination until it loads.
        await use.waitFor();
        const destination = origin + create + '?template_page_id=7#design';
        assert.equal(await use.getAttribute('href'), destination);
        await use.press('Enter');
        await page.waitForURL(destination);
        await ready();
        assert.equal(await editor.frameLocator('[data-canvas-preview] iframe:visible').locator('h1').textContent(), heading);
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/menu');
        assert.equal(await page.locator('#is_homepage').isChecked(), false);
        await noWrites();
    });

    test('Canvas page designs keep dirty settings in the original tab and restore keyboard focus', async t => {
        const {page, editor, context, chooser, opener, search, use, command, noWrites} = await open(t, {path: '2', width: 390, seed: false});
        assert.equal(await chooser.locator('[data-filter]').count(), 0);
        await page.keyboard.press('Escape');
        assert.ok(await opener.evaluate(el => document.activeElement === el));
        await page.keyboard.press('Escape');
        await command('setup');
        const field = editor.locator('[data-page-field=title]');
        await field.fill('Visiting hours');
        await command('pages');
        await opener.press('Enter');
        const blank = chooser.locator('[data-starter-blank]');
        assert.equal(await blank.getAttribute('target'), '_blank');
        await search.fill('artist residency');
        await search.press('Enter');
        await use.waitFor();
        assert.equal(await use.getAttribute('target'), '_blank');
        assert.equal(await use.getAttribute('rel'), 'noopener');
        assert.match(await chooser.locator('#starter-action-note').textContent(), /new tab/);
        const opened = context.waitForEvent('page', {timeout: 9000});
        await use.press('Enter');
        const next = await opened;
        await next.waitForURL(origin + create + '?design=residency#design');
        assert.equal(await next.evaluate(() => window.opener), null);
        await next.locator('dialog.visual-editor[open]').waitFor();
        await next.close();
        assert.equal(await field.inputValue(), 'Visiting hours');
        await noWrites();
    });

    test('Design layout opens a mixed selection in a separate tab while the canvas has edits', async t => {
        const {page, editor, context, chooser, opener, search, use, command, noWrites} = await open(t, {path: '2', width: 390, seed: false});
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await command('setup');
        const field = editor.locator('[data-page-field=title]');
        await field.fill('Unfinished notes');
        await command('pages');
        await opener.press('Enter');
        await search.fill('florist');
        await search.press('Enter');
        await use.waitFor();
        const customize = chooser.locator('[data-mix-design]');
        await customize.press('Enter');
        const layout = page.locator('dialog.design-layout[open]');
        const start = layout.locator('[data-edit][href]');
        await start.waitFor();
        assert.equal(await start.getAttribute('target'), '_blank');
        assert.equal(await start.innerText(), 'Edit in new tab');
        assert.equal(await start.getAttribute('rel'), 'noopener');
        await layout.locator('li [data-action=swap]').first().press('Enter');
        await layout.locator('.layout-options button:has([data-swatch="studio.hero"])').press('Enter');
        await layout.locator('[data-apply]:enabled').press('Enter');
        await start.waitFor();
        assert.match(await layout.locator('[data-note]').textContent(), /new tab/);
        const opened = context.waitForEvent('page', {timeout: 9000});
        await start.press('Enter');
        const next = await opened;
        await next.waitForURL(url => url.pathname === create && url.searchParams.get('design') === 'flowers'
            && url.searchParams.get('design_sections') === 'studio.hero,flowers.content,flowers.process,flowers.faq,flowers.form');
        assert.equal(await next.evaluate(() => window.opener), null);
        await next.frameLocator('[data-canvas-preview] iframe:visible').getByText('Rooms with a point of view.').waitFor();
        await next.close();
        await page.keyboard.press('Escape');
        assert.ok(await customize.evaluate(el => document.activeElement === el));
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        assert.equal(await field.inputValue(), 'Unfinished notes');
        await noWrites();
    });

    test('Canvas page designs fail closed on access changes, incorrect responses and delayed previews', async t => {
        const {page, call, search, chooser, use, preview, noWrites} = await open(t);
        await call({path: base, control: 'hold'});
        await search.fill('restaurant menu');
        assert.equal(await chooser.locator('[data-starter-count]').innerText(), '2 pages');
        for (const query of [{design: 'supper', design_preview: '1'}, {template_page_id: '7', design_preview: '1'}]) {
            const denied = await call({path: create, query});
            assert.equal(denied.status, 404, 'both offered preview types require current service admission');
        }
        await search.press('Enter');
        const retry = chooser.getByRole('button', {name: 'Try again'});
        await retry.waitFor();
        assert.equal(await use.getAttribute('href'), null);
        await call({path: base, control: 'unhold'});
        await page.route('**/pages/create?*design_preview=1', route =>
            route.fulfill({contentType: 'text/html', body: '<main>Sign in</main>'}), {times: 1});
        await retry.press('Enter');
        await retry.waitFor();
        assert.equal(await use.getAttribute('href'), null);
        await retry.press('Enter');
        await use.waitFor();
        await page.keyboard.press('Escape');

        let release;
        const gate = new Promise(resolve => { release = resolve; });
        const held = page.waitForRequest('**/pages/create?design=rooms&design_preview=1');
        await page.route('**/pages/create?design=rooms&design_preview=1', async route => {
            await gate;
            await route.fulfill({contentType: 'text/html', body: '<main><section data-builder-block>Delayed</section></main>'});
        }, {times: 1});
        await search.fill('rooms and rates');
        await search.press('Enter');
        try {
            await held;
            await page.keyboard.press('Escape');
            await search.fill('the colour lab');
            await search.press('Enter');
            await preview.getByRole('heading', {name: 'Mix a room in colour.'}).waitFor();
        } finally { release(); }
        assert.equal(await use.getAttribute('href'), origin + create + '?design=materials#design');
        await noWrites();
    });
}
