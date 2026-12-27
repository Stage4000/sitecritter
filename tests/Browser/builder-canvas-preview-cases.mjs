import assert from 'node:assert/strict';
import {registerDraftScreenCases} from './builder-canvas-screen-cases.mjs';

export function registerCanvasPreviewCases({test, fixture, mount, origin, base}) {
    async function editor(t, path = 'create?design=studio', width = 1440, setup = null) {
        const call = fixture(t);
        if (setup) await setup(call);
        const before = await call({path: base});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500, touch: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        const errors = [];
        const previews = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('request', request => {
            if (request.url() !== origin + base + '/canvas') return;
            const body = new URLSearchParams(request.postData());
            if (body.get('view') === 'page') previews.push(Object.fromEntries(body));
        });
        const dialog = page.locator('dialog.visual-editor');
        const command = name => dialog.locator('[data-canvas-' + name + ']:visible').press('Enter');
        const review = dialog.locator('[data-page-review]');
        const result = review.frameLocator('iframe:visible');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const loaded = () => review.locator('.visual-preview[aria-busy=false] iframe:visible').waitFor();
        const field = name => dialog.locator('[data-page-field="' + name + '"]');
        const noWrites = async (expected = before) => {
            assert.deepEqual(requests.filter(r => r.method !== 'GET' && r.path !== base + '/canvas').map(r => r.path), []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
            const after = await call({path: base});
            for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) {
                assert.deepEqual(after[key], expected[key], key);
            }
        };
        await page.goto(origin + base + '/pages/' + path + '#design');
        await ready();
        return {page, call, dialog, review, result, loaded, ready, command, previews, field, noWrites};
    }

    registerDraftScreenCases({test, editor, base});

    test('Canvas whole-page preview checks body, access, path and menu without writing a revision', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        const form = {
            _csrf: 'authoring-release-token', page_id: '2', title: 'Visits', accent_color: '#184736',
            block_stack_json: JSON.stringify([{type: 'content', heading: 'Visit our studio'}]),
            view: 'page', menu: 'visible', path: '/visit',
        };
        for (const [status, overrides, extra] of [
            [200, {}], [422, {view: ['page']}], [422, {view: 'release'}], [422, {menu: ['visible']}],
            [422, {menu: 'private'}], [422, {path: ['/visit']}], [422, {path: 'x'.repeat(256)}],
            [413, {block_stack_json: 'x'.repeat(262120), path: 'x'.repeat(100)}],
            [403, {_csrf: ''}, {query: {_csrf: form._csrf}}], [404, {page_id: '999999'}],
            [404, {}, {control: 'hold'}], [200, {}, {control: 'unhold'}], [403, {}, {control: 'revoke_role'}],
        ]) {
            const state = await call({path: base + '/canvas', method: 'POST', form: {...form, ...overrides}, ...extra});
            assert.equal(state.status, status);
            assert.match(state.headers['Cache-Control'], /private.*no-store/);
            const data = JSON.parse(state.body);
            if (status === 200) {
                assert.match(data.html, /<a href="\/visit">Visits<\/a>/);
                assert.match(data.html, /Visit our studio/);
                assert.doesNotMatch(data.html, /data-canvas-|<script/);
            } else assert.equal('html' in data, false);
            for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) {
                assert.deepEqual(state[key], before[key], key);
            }
        }
    });

    test('Canvas whole-page preview includes unsaved content, responds to menu changes and restores the inspector', async t => {
        const {dialog, page, loaded, command, ready, review, result, field, previews, noWrites} = await editor(t);
        const edit = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        await edit.locator('h1').click();
        await edit.locator('[data-canvas-text]').fill('An open studio by the sea');
        await dialog.locator('#visual-section').selectOption('1');
        await command('setup');
        await field('title').fill('The workroom');
        await field('slug').fill('Visit Our Workroom');
        await field('accent_color').fill('#244078');
        await ready();
        await command('review');
        await loaded();
        assert.equal(await review.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await review.locator('iframe').getAttribute('referrerpolicy'), 'no-referrer');
        assert.equal(await result.locator('header nav .links a').last().textContent(), 'The workroom');
        assert.equal(await result.locator('h1').textContent(), 'An open studio by the sea');
        assert.equal(await result.locator('html').evaluate(e => getComputedStyle(e).getPropertyValue('--accent').trim()), '#244078');
        assert.equal(await result.locator('script, [data-canvas-block], [data-canvas-move], [data-selected], a[href], form[action], [contenteditable]').count(), 0);
        assert.equal(await result.locator('input:not([inert]), textarea:not([inert]), button:not([inert])').count(), 0);
        assert.equal(previews[0].path, 'Visit Our Workroom');
        assert.equal(previews[0].menu, 'visible');
        assert.deepEqual(Object.keys(previews[0]).sort(), ['_csrf','accent_color','block_stack_json','menu','page_id','path','title','view']);
        for (const width of [390, 768, 1200]) {
            await review.locator('[data-review-size="' + width + '"]').press('Enter');
            const dimensions = await result.locator('html').evaluate(el => [el.clientWidth, el.scrollWidth]);
            assert.deepEqual(dimensions, [width, width]);
        }
        assert.equal(previews.length, 1, 'device changes reuse the preview document');
        await page.setViewportSize({width: 390, height: 844});
        await result.locator('h1').click();
        await page.keyboard.press('Escape');
        await review.waitFor({state: 'hidden'});
        assert.equal(await review.locator('iframe').count(), 0);
        assert.ok(await dialog.locator('[data-canvas-review]:visible').evaluate(el => el === document.activeElement));
        assert.ok(await field('slug').isVisible());
        await field('hide_from_navigation').press('Space');
        await command('review');
        await loaded();
        assert.equal(previews.at(-1).menu, 'hidden');
        assert.deepEqual(await result.locator('header nav .links a').allTextContents(), ['Home', 'Contact']);
        await review.locator('[data-review-back]').press('Enter');
        await dialog.locator('[data-page-back]').press('Enter');
        assert.equal(await dialog.locator('#visual-section').inputValue(), '1');
        assert.equal(await edit.locator('h1').textContent(), 'An open studio by the sea');
        assert.ok(await edit.locator('[data-canvas-block="1"][data-selected]').isVisible());
        await noWrites();
    });

    test('Canvas whole-page preview starts at the chosen device and keeps preview resizing separate', async t => {
        const {dialog, review, result, loaded, command, noWrites} = await editor(t, '1');
        await dialog.locator('[data-device="390"]').click();
        await command('review');
        await loaded();
        assert.equal(await result.locator('html').evaluate(el => el.clientWidth), 390);
        await review.locator('[data-review-size="1200"]').click();
        assert.equal(await result.locator('html').evaluate(el => el.clientWidth), 1200);
        await review.locator('[data-review-back]').click();
        assert.equal(await dialog.locator('[data-device="390"]').getAttribute('aria-pressed'), 'true');
        await noWrites();
    });

    test('Canvas whole-page preview discards failed and superseded documents without disturbing unsaved typing', async t => {
        const {dialog, page, loaded, command, review, result, noWrites} = await editor(t);
        let mode = 'fail';
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        let started;
        const delayed = new Promise(resolve => { started = resolve; });
        await page.route('**/builder/canvas', async route => {
            if (new URLSearchParams(route.request().postData()).get('view') !== 'page') return route.fallback();
            if (mode === 'fail') return route.abort();
            if (mode === 'delay') {
                started();
                await hold;
                return route.fulfill({json: {html: '<main>Superseded</main>'}});
            }
            if (mode === 'denied') return route.fulfill({status: 403, json: {}});
            return route.fallback();
        });
        await command('review');
        const retry = review.locator('[data-review-retry]');
        await retry.waitFor();
        assert.equal(await review.locator('iframe').count(), 0);
        mode = 'delay';
        await retry.press('Enter');
        await delayed;
        await page.keyboard.press('Escape');
        await review.waitFor({state: 'hidden'});
        mode = 'ok';
        await dialog.locator('.visual-fields .studio-heading-field input').fill('After cancelling');
        await command('review');
        await loaded();
        release();
        assert.equal(await result.locator('h1').textContent(), 'After cancelling');
        await review.locator('[data-review-back]').click();
        mode = 'denied';
        await command('review');
        await review.getByText(/Check your session/).waitFor();
        assert.ok(await retry.isHidden());
        await page.keyboard.press('Escape');
        assert.equal(await dialog.locator('.visual-fields .studio-heading-field input').inputValue(), 'After cancelling');
        await noWrites();
    });

    test('Canvas site pages searches by keyboard, switches editors, and adds a fresh page without a save', async t => {
        const {dialog, page, ready, command, noWrites} = await editor(t, '1');
        const drawer = dialog.locator('#visual-pages');
        const filter = drawer.locator('[data-page-filter]');
        await command('pages');
        assert.ok(await filter.evaluate(el => el === document.activeElement));
        assert.equal(await drawer.locator('[aria-current=page] strong').textContent(), 'Home');
        assert.equal(await drawer.locator('[data-page-count]').textContent(), '2 of 2 pages');
        await filter.fill('carpentry');
        await filter.press('Enter');
        assert.ok(await drawer.getByText(/No matching pages/).isVisible());
        await filter.fill('/contact');
        await filter.press('ArrowDown');
        const link = drawer.getByRole('link', {name: /Contact/});
        assert.ok(await link.evaluate(el => el === document.activeElement));
        assert.equal(await link.getAttribute('target'), null);
        await link.press('Enter');
        await page.waitForURL(origin + base + '/pages/2#design');
        await ready();
        assert.equal(await dialog.locator('[data-canvas-page]').textContent(), 'Contact');
        await command('pages');
        await drawer.locator('[data-current-page]').press('Enter');
        assert.ok(await drawer.isHidden());
        assert.equal(await dialog.locator('[data-page-field=slug]').inputValue(), '/contact');
        await command('pages');
        await drawer.locator('[data-page-create]').press('Enter');
        await page.waitForURL(origin + base + '/pages/create#design');
        await dialog.locator('.visual-blank').waitFor();
        assert.ok(await dialog.locator('[data-canvas-review]:visible').isDisabled());
        await command('publish');
        await dialog.locator('[data-release-preview]').filter({hasText: 'Add a block'}).press('Enter');
        assert.ok(await dialog.locator('[data-palette-search]').isVisible());
        await noWrites();
    });

    test('Canvas site pages keeps unsaved edits in the original tab until a confirmed draft save', async t => {
        const {dialog, page, ready, command, field, noWrites} = await editor(t, '2', 390);
        const drawer = dialog.locator('#visual-pages');
        await command('setup');
        await field('title').fill('Visit our workshop');
        await ready();
        await command('pages');
        assert.equal(await drawer.locator('[data-current-page] strong').textContent(), 'Visit our workshop');
        const home = drawer.locator('a[href$="/1#design"]');
        await drawer.locator('#visual-pages-note').waitFor();
        assert.ok(await drawer.locator('a').evaluateAll(links => links.every(link =>
            link.target === '_blank' && link.relList.contains('noopener') && link.hasAttribute('aria-describedby'))));
        const newTab = page.context().waitForEvent('page');
        await home.press('Enter');
        const next = await newTab;
        await next.waitForURL(origin + base + '/pages/1#design');
        await next.locator('dialog.visual-editor[open]').waitFor();
        assert.equal(await next.evaluate(() => window.opener), null);
        await next.close();
        assert.equal(await field('title').inputValue(), 'Visit our workshop');
        await noWrites();
        await command('save');
        await dialog.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.ok(await drawer.locator('#visual-pages-note').isHidden());
        assert.equal(await home.getAttribute('target'), null);
        await page.keyboard.press('Escape');
        await drawer.waitFor({state: 'hidden'});
        await field('title').waitFor({state: 'visible'});
        await page.keyboard.press('Escape');
        // Wait for the native dialog cancel handler to restore Block settings.
        await dialog.locator('#visual-section').waitFor({state: 'visible'});
    });

    test('Canvas page tools and preview remain reachable at compact widths, 200% text and landscape', async t => {
        const {dialog, page, review, command, loaded, ready, field, noWrites} = await editor(t);
        // A long title and the unsaved status compete with both action groups
        // on a short screen when the device switcher stays in the header.
        await command('setup');
        await field('title').fill('Studio workshop '.repeat(7));
        await dialog.locator('[data-page-back]').click();
        await ready();
        function inaccessible(nodes) {
            const bad = [];
            for (const el of nodes) {
                const box = el.getBoundingClientRect();
                const cx = box.left + box.width / 2;
                const cy = box.top + box.height / 2;
                if (!el.contains(document.elementFromPoint(cx,cy)) || el.scrollWidth > el.clientWidth + 2 ||
                    box.left < -1 || box.right > innerWidth + 1 || box.bottom > innerHeight + 1) {
                    bad.push([el.title, box.x, box.y, box.width, box.height, el.clientWidth, el.scrollWidth]);
                }
            }
            return bad;
        }
        for (const [width, height, font] of [
            [1440, 940, 100], [1200, 800, 200], [768, 900, 200], [736, 476, 200], [667, 375, 100],
            [667, 375, 200], [640, 360, 200], [390, 844, 100], [320, 568, 200],
        ]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => { document.documentElement.style.fontSize = size + '%'; }, font);
            const toolbar = dialog.locator(':is(.visual-tools,.visual-top) button:visible:enabled');
            assert.deepEqual(await toolbar.evaluateAll(inaccessible), [], 'editor ' + width);
            await command('review');
            await loaded();
            assert.deepEqual(await review.locator('button:visible').evaluateAll(inaccessible), [], 'preview ' + width);
            assert.ok(await review.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await review.locator('[data-review-back]').press('Enter');
        }
        await noWrites();
    });

    for (const sheet of ['page', 'setting-index']) test('Canvas styles load on demand and recover from a missing stylesheet without losing the native form · ' + sheet, async t => {
        const call = fixture(t);
        const {context, requests} = await mount(t, call, {width: 1200, js: true, dark: false});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const loads = [];
        page.on('request', request => {
            const path = new URL(request.url()).pathname;
            if (path.startsWith('/assets/builder-canvas-') && path.endsWith('.css')) loads.push(path);
        });
        const missing = '**/assets/builder-canvas-' + sheet + '.css*';
        await page.route(missing, route => route.abort());
        await page.goto(origin + base + '/pages/create?design=studio');
        const first = page.locator('.studio-card .studio-heading-field input').first();
        await first.fill('Before opening the editor');
        assert.deepEqual(loads, []);
        const open = page.locator('[data-canvas-open]');
        await open.press('Enter');
        await page.locator('[data-canvas-error]').filter({hasText: /Visual editor unavailable/}).waitFor();
        assert.equal(await page.locator('dialog.visual-editor').count(), 0);
        assert.equal(await first.inputValue(), 'Before opening the editor');
        await page.unroute(missing);
        await open.press('Enter');
        const editor = page.locator('dialog.visual-editor');
        await editor.frameLocator('[data-canvas-preview] iframe:visible').getByText('Before opening the editor').waitFor();
        const count = loads.length;
        assert.deepEqual([...loads].sort(), ['button-links', 'contact', 'design', 'dock', 'find', 'finder', 'image-review', 'items', 'layers', 'layouts', 'library', 'links', 'locate', 'media', 'organize', 'page', 'photos', 'place', 'release', 'samples', 'selection-list', 'setting-index', 'site', 'starters', 'style-match', 'styles', 'try', 'workflow', sheet]
            .map(name => '/assets/builder-canvas-' + name + '.css').sort(), 'only the failed stylesheet is retried');
        await editor.locator('[data-canvas-done]').click();
        await open.press('Enter');
        await editor.locator('#visual-section').waitFor();
        assert.equal(loads.length, count);
        assert.equal(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').length, 0);
    });

    test('Canvas fits a narrowing workspace until the author selects a device explicitly', async t => {
        const {page, dialog, noWrites} = await editor(t);
        const chosen = value => dialog.locator('[data-device="' + value + '"][aria-pressed="true"]').waitFor();
        const preview = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        await chosen('1200');
        await page.setViewportSize({width: 390, height: 844});
        await chosen('fit');
        assert.ok(await dialog.locator('[data-canvas-page]').isVisible());
        assert.ok(await preview.locator('html').evaluate(el => el.clientWidth <= 390));
        await dialog.locator('[data-device="1200"]').press('Enter');
        await page.setViewportSize({width: 768, height: 900});
        await chosen('1200');
        assert.equal(await preview.locator('html').evaluate(el => el.clientWidth), 1200);
        await dialog.locator('[data-device="fit"]').press('Enter');
        await page.setViewportSize({width: 1440, height: 940});
        await chosen('fit');
        assert.ok(await preview.locator('html').evaluate(el => el.clientWidth < 1200));
        await noWrites();
    });
}
