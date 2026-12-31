import assert from 'node:assert/strict';

export function registerShareCardCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const cover = '/assets/builder-demos/studio-hero.webp';
    const garden = '/assets/builder-demos/stay-hero.webp';
    const intro = 'Explore our boarding house on the lake, meet the makers and plan a weekend in the mountains.';
    const hero = {
        type: 'hero', heading: 'The quiet end of the lake', subheading: 'Pine Lodge', body: intro,
        image_url: garden, image_alt: 'Pine Lodge at sunset',
        style: {layout: 'hero-retreat-picture-poster', tone: 'light', spacing: 'normal'},
    };
    const room = {type: 'content', heading: 'A place to make things', body: 'Work by the window.',
        image_url: cover, image_alt: 'An artist’s desk & a studio window'};
    const hidden = {...room, heading: 'Draft only', image_url: '/assets/builder-demos/flowers-hero.webp', draft_only: true};
    const remote = {...room, image_url: 'https://example.org/hidden.jpg', image_alt: 'External photo'};
    const all = [hero, hidden, room, remote];
    const focus = el => el.evaluate(node => node === document.activeElement);

    async function start(t, {blocks = all, width = 1440, choice = '', writes = [], touch = false, holdSave} = {}) {
        const call = fixture(t);
        const before = await call({path});
        const result = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Pine Lodge', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks), share_card: choice,
        }});
        assert.equal(result.status, 302, result.body.slice(0, 220));
        const serve = async input => {
            const response = await call(input);
            if (input.path === path && input.method === 'POST') await holdSave?.(input);
            return response;
        };
        const {context, requests, unexpected} = await mount(t, serve, {width, js: true, touch, dark: width <= 390});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(9000);
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await page.goto(origin + path + '#design');
        await ready();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const setup = editor.locator('[data-canvas-setup]');
        const trigger = editor.locator('[data-share-open]');
        const modal = editor.locator('.share-editor[open]');
        const find = key => modal.locator('[data-share-' + key + ']');
        const options = find('choices').locator('button');
        const open = async () => {
            if (!await trigger.isVisible()) await setup.press('Enter');
            await trigger.press('Enter');
            await modal.waitFor();
        };
        const field = name => page.locator('#builder-editor-form [name="' + name + '"]').first();
        return {call, requests, page, editor, ready, stack, setup, trigger, modal, find, options, open, field};
    }

    test('Share card applies one photo by keyboard and publishes the reviewed title and local media only after approval', async t => {
        const {call, page, editor, ready, stack, trigger, open, find, options, field} =
            await start(t, {blocks: [hero, hidden, room], writes: [[path, 200], [base + '/releases', 200]]});
        const modules = await page.evaluate(() => performance.getEntriesByType('resource')
            .filter(entry => new URL(entry.name).pathname === '/assets/builder-canvas-page.js').length);
        assert.equal(modules, 1, 'Page and site settings should load one copy of the same module');
        const before = await stack();
        const title = 'Studios & "cabins" by the lake';
        await open();
        assert.ok(await focus(find('close')));
        assert.equal(await find('mode="off"').getAttribute('aria-pressed'), 'true');
        assert.ok(await find('apply').isDisabled());
        assert.equal(await options.count(), 2);
        await find('mode="photo"').press('Enter');
        await page.keyboard.press('Tab');
        assert.ok(await focus(options.first()));
        await page.keyboard.press('ArrowRight');
        assert.ok(await focus(options.last()));
        assert.equal(await find('photo-label').textContent(), room.image_alt);
        await find('title').fill(title);
        await find('intro').press('Enter');
        assert.equal(await find('heading').textContent(), title);
        assert.equal(await find('excerpt').textContent(), intro);
        await find('layout="compact"').press('Space');
        assert.equal(await page.locator('.layout-link[open]').count(), 0, 'social preview controls must not open public layout sharing');
        assert.equal(await find('cover').getAttribute('height'), '400');
        await find('layout="search"').press('Space');
        assert.ok(await find('cover').isHidden());
        await find('layout="wide"').press('Enter');
        assert.equal(await find('cover').getAttribute('width'), '1200');
        await find('layout="compare"').press('Enter');
        assert.deepEqual(await find('heading').allTextContents(), [title, title, title]);
        assert.equal(await field('share_card').inputValue(), '');
        await find('apply').press('Enter');
        await ready();
        assert.ok(await focus(trigger));
        assert.match(await trigger.textContent(), /With photo/);
        assert.equal(await field('share_card').inputValue(), cover);
        assert.equal(await field('seo_title').inputValue(), title);
        assert.equal(await field('seo_description').inputValue(), intro);
        assert.deepEqual(await stack(), before);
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
        const meta = key => page.locator('head meta[property="og:' + key + '"]').getAttribute('content');
        const canonical = await page.locator('link[rel=canonical]').getAttribute('href');
        assert.equal(await meta('url'), canonical);
        assert.equal(await meta('title'), title);
        assert.equal(await meta('description'), intro);
        assert.equal(await meta('image:alt'), room.image_alt);
        const src = await page.getByAltText(room.image_alt).getAttribute('src');
        assert.match(src, /^\/media\/[a-f0-9]{64}\.webp$/);
        assert.equal(await meta('image'), new URL(src, canonical).href);
        assert.equal(await page.locator('meta[name="twitter:card"]').getAttribute('content'), 'summary_large_image');
        assert.equal(await page.locator('[data-share-open],.share-editor,[data-canvas-block]').count(), 0);
        assert.equal(await page.getByText('Draft only').count(), 0);
        await page.goto(origin + path + '#design');
        await ready();
        await open();
        assert.equal(await find('title').inputValue(), title);
        assert.equal(await find('description').inputValue(), intro);
        assert.equal(await options.last().getAttribute('aria-pressed'), 'true');
        assert.ok(await find('apply').isDisabled());
    });

    test('Share card compares the same copy in three examples and marks only visible clipping', async t => {
        const {page, open, modal, find, options, field} = await start(t);
        await open();
        const traffic = [];
        page.on('request', req => traffic.push(req.url()));
        await find('layout="compare"').press('Enter');
        assert.match(await find('hint').textContent(), /Link cards are off/);
        assert.ok(await find('apply').isDisabled());
        const cards = find('card');
        assert.deepEqual(await cards.evaluateAll(nodes => nodes.map(el => el.dataset.shareCard)), ['wide', 'compact', 'search']);
        await find('mode="photo"').press('Enter');
        const dimensions = () => find('cover').evaluateAll(items => items.map(canvas => canvas.hidden
            ? null : [canvas.width, canvas.height]));
        assert.deepEqual(await dimensions(), [[1200, 630], [400, 400], null]);
        const large = await cards.first().boundingBox();
        const compact = await cards.nth(1).boundingBox();
        assert.ok(large.x + large.width < compact.x && Math.abs(large.y - compact.y) < 2);
        const title = 'Studio stays';
        const description = 'A quiet room by the lake with an east-facing window and a desk.';
        await find('title').fill(title);
        await find('description').fill(description);
        const warnings = modal.locator('[data-share-shortened]:visible');
        assert.equal(await warnings.count(), 1);
        assert.equal(await warnings.innerText(), 'Description shortened');
        await warnings.press('Enter');
        assert.ok(await focus(find('description')));
        await find('description').fill('Walk to the lake.');
        assert.equal(await warnings.count(), 0);
        const long = '<i>Very long</i> '.repeat(12);
        await find('title').fill(long);
        assert.equal(await warnings.count(), 3);
        assert.equal(await cards.locator('i').count(), 0);
        await warnings.last().click();
        assert.ok(await focus(find('title')));
        assert.equal(await find('title').inputValue(), long);
        await options.first().press('End');
        assert.equal(await find('photo-label').textContent(), room.image_alt);
        assert.deepEqual(await dimensions(), [[1200, 630], [400, 400], null]);
        await find('mode="text"').press('Enter');
        assert.deepEqual(await dimensions(), [null, null, null]);
        await find('reset').press('Enter');
        assert.deepEqual(await find('heading').allTextContents(), ['Pine Lodge', 'Pine Lodge', 'Pine Lodge']);
        assert.ok(await find('apply').isDisabled());
        await find('close').press('Enter');
        assert.equal(await field('share_card').inputValue(), '');
        assert.deepEqual(traffic, []);
    });

    test('Share card discards edits on cancel and reset and refuses stale or paused drafts without a write', async t => {
        const {page, modal, trigger, open, field, options, find, stack} = await start(t);
        const before = await stack();
        const original = await field('seo_title').inputValue();
        const network = [];
        page.on('request', r => { if (r.resourceType() === 'image') network.push(r.url()); });
        await open();
        assert.equal(await options.count(), 2);
        await find('mode="photo"').click();
        await options.first().press('End');
        assert.ok(await focus(options.last()));
        await options.last().press('Home');
        assert.ok(await focus(options.first()));
        await find('title').fill('<b>Editorial</b> & the lake');
        assert.equal(await find('heading').locator('b').count(), 0);
        await find('description').fill('🌱');
        assert.equal(await find('description-count').textContent(), '1 character');
        await page.keyboard.press('Control+s');
        await find('reset').press('Enter');
        assert.ok(await focus(find('mode="off"')));
        assert.equal(await find('title').inputValue(), original);
        assert.ok(await find('apply').isDisabled());
        await find('mode="text"').press('Space');
        await find('intro').press('Enter');
        await page.keyboard.press('Escape');
        assert.ok(await modal.isHidden());
        assert.ok(await focus(trigger));
        assert.equal(await field('share_card').inputValue(), '');
        assert.equal(await field('seo_description').inputValue(), '');
        await open();
        await find('mode="text"').click();
        const form = page.locator('#builder-editor-form');
        await form.evaluate(node => node.dataset.draftPaused = 'true');
        assert.ok(await find('apply').isDisabled());
        await form.evaluate(node => node.dataset.draftPaused = 'false');
        assert.ok(await find('apply').isEnabled());
        await field('access_revision').evaluate(node => node.value = String(Number(node.value) + 1));
        await find('apply').press('Enter');
        assert.match(await find('status').innerText(), /Close and reopen/);
        assert.ok(await find('apply').isDisabled());
        await find('close').press('Enter');
        assert.equal(await field('share_card').inputValue(), '');
        assert.deepEqual(await stack(), before);
        assert.deepEqual(network, []);
    });

    test('Share card offers text for pages with only external and unpublished photos', async t => {
        const {field, find, open, options, trigger} = await start(t, {blocks: [remote, hidden]});
        await open();
        assert.equal(await options.count(), 0);
        assert.ok(await find('mode="photo"').isDisabled());
        assert.match(await find('help').innerText(), /Only loaded site photos/);
        await find('mode="text"').press('Enter');
        await find('apply').press('Enter');
        assert.equal(await field('share_card').inputValue(), 'text');
        assert.match(await trigger.textContent(), /Text only/);
        await open();
        await find('mode="off"').press('Enter');
        await find('apply').press('Enter');
        assert.equal(await field('share_card').inputValue(), '');
        assert.match(await trigger.textContent(), /Off/);
    });

    test('Share card drops a removed picture on save and does not silently select a different page photo', async t => {
        const {page, editor, ready, field, find, open, options, trigger} =
            await start(t, {blocks: [hero, room], choice: cover, writes: [[path, 200]]});
        await editor.locator('#visual-section').selectOption('1');
        await editor.locator('[data-canvas-remove]').press('Enter');
        await ready();
        await open();
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('status').innerText(), /photo is unavailable/);
        assert.equal(await options.count(), 1);
        assert.equal(await options.first().getAttribute('aria-pressed'), 'false');
        await find('mode="photo"').press('Enter');
        assert.equal(await options.first().getAttribute('aria-pressed'), 'true');
        await page.keyboard.press('Escape');
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor({state: 'attached'});
        assert.equal(await field('share_card').inputValue(), 'text');
        assert.match(await trigger.textContent(), /Text only/);
        await page.reload();
        await ready();
        await open();
        assert.equal(await find('mode="text"').getAttribute('aria-pressed'), 'true');
        assert.ok(await find('cover').isHidden());
    });

    test('Share card preserves a newer Off selection while the previous save falls back to text', async t => {
        const gate = Promise.withResolvers();
        const holdSave = () => gate.promise;
        const {page, editor, field, ready} = await start(t, {
            blocks: [hero, room], choice: cover, writes: [[path, 200], [path, 200]], holdSave,
        });
        await editor.locator('#visual-section').selectOption('1');
        await editor.locator('[data-canvas-remove]').press('Enter');
        await ready();
        await editor.locator('[data-canvas-done]').press('Enter');
        await page.getByText('Search listing and page appearance', {exact: true}).press('Enter');
        const share = field('share_card');
        const save = page.locator('#builder-save-button');
        const form = page.locator('#builder-editor-form');
        const intercepted = page.waitForRequest(r => r.method() === 'POST' && r.url() === origin + path);
        try {
            await save.press('Enter');
            const request = await intercepted;
            assert.equal(new URLSearchParams(request.postData()).get('share_card'), cover);
            await share.selectOption('');
        } finally {
            gate.resolve();
        }
        await page.locator('#builder-editor-form[aria-busy=false]').waitFor({state: 'attached'});
        assert.equal(await share.inputValue(), '');
        assert.equal(await form.getAttribute('data-unsaved'), 'true');
        await save.press('Enter');
        await page.locator('#builder-editor-form[data-unsaved=false]').waitFor({state: 'attached'});
        await page.reload();
        assert.equal(await field('share_card').inputValue(), '');
    });

    test('Share card stays usable with touch, zoom, long copy, high contrast and keyboard shortcuts', async t => {
        const {page, modal, open, find, options, field} = await start(t, {width: 320, touch: true});
        await open();
        const jump = find('jump');
        await jump.tap();
        assert.ok(await focus(find('mode="off"')));
        await find('mode="photo"').tap();
        await options.last().tap();
        await find('title').fill('W'.repeat(255));
        await find('description').fill('Workshop '.repeat(60));
        assert.equal(await find('title-count').textContent(), '255 / 255');
        await jump.tap();
        assert.ok(await focus(find('layout="wide"')));
        const widths = [[320, 568], [390, 844], [568, 320], [768, 1024], [844, 390], [1200, 800], [1440, 900],
            [320, 620, 2], [390, 844, 2], [768, 1024, 2], [1440, 900, 2]];
        for (const [width, height, zoom = 1] of widths) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => document.documentElement.style.fontSize = (z * 100) + '%', zoom);
            // The test changes viewport and text size together. Let the new
            // dialog geometry paint before exercising the next real touch target.
            await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
            for (const layout of ['wide', 'compact', 'search', 'compare']) {
                const target = find('layout="' + layout + '"');
                assert.ok(await target.isVisible(), [width,height,zoom,layout,'visible touch target'].join(' '));
                await target.scrollIntoViewIfNeeded();
                try { await target.tap(); }
                catch (error) { throw new Error('Share layout touch failed at ' + [width,height,zoom,layout].join(' '), {cause:error}); }
                assert.equal(await target.getAttribute('aria-pressed'), 'true');
                if (layout === 'compare') assert.equal(await find('card').count(), 3);
                else assert.equal(await find('card').getAttribute('data-share-card'), layout);
                const bad = await modal.evaluate(node => {
                    const all = node.querySelectorAll('header,footer,.share-body,.share-stage,.share-copy,.share-card,'
                        + '.share-fields,.share-field,.studio-field,.studio-label,button');
                    return [node, ...all].filter(el => el.clientWidth && (el.scrollWidth > el.clientWidth + 1
                        || (el.matches('button') && el.offsetHeight < 44))).map(el => el.className || el.innerText);
                });
                assert.deepEqual(bad, [], [width, height, zoom, layout, ...bad].join(' '));
            }
        }
        await page.emulateMedia({forcedColors: 'active'});
        assert.notEqual(await find('mode="photo"').evaluate(n => getComputedStyle(n).outlineStyle), 'none');
        await find('apply').tap();
        assert.equal(await field('share_card').inputValue(), cover);
        assert.equal(await field('seo_title').inputValue(), 'W'.repeat(255));
    });

    test('Share card starts with a new public page and can be turned off in the basic form without scripts', async t => {
        const call = fixture(t);
        await call({path: base, control: 'empty_pages'});
        const setup = await mount(t, call, {width: 768, js: true});
        const page = await setup.context.newPage();
        page.setDefaultTimeout(9000);
        await page.goto(origin + base + '/pages/create?design=studio#design');
        const editor = page.locator('dialog.visual-editor[open]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await editor.locator('[data-canvas-setup]').press('Enter');
        await editor.locator('[data-page-field=title]').fill('Artist weekends');
        await editor.locator('.visual-page-search summary').press('Enter');
        await editor.locator('[data-page-field=exclude_from_search]').press('Space');
        await editor.locator('[data-share-open]').press('Enter');
        const modal = editor.locator('.share-editor[open]');
        await modal.locator('[data-share-title]').fill('');
        assert.equal(await modal.locator('[data-share-heading]').textContent(), 'Artist weekends');
        await modal.locator('[data-share-mode=text]').press('Enter');
        await modal.locator('[data-share-layout=search]').press('Enter');
        assert.match(await modal.locator('[data-share-hint]').textContent(), /skip this page/);
        await modal.locator('[data-share-apply]').press('Enter');
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design-1$/);
        const saved = new URL(page.url()).pathname;
        const classic = await mount(t, call, {width: 768, js: false});
        const form = await classic.context.newPage();
        form.setDefaultTimeout(9000);
        await form.goto(origin + saved);
        const share = form.getByLabel('Link preview', {exact: true});
        await form.getByText('Search listing and page appearance', {exact: true}).press('Enter');
        assert.equal(await share.inputValue(), 'text');
        await share.selectOption('');
        const posted = form.waitForResponse(r => r.request().method() === 'POST');
        await form.locator('#builder-save-button').press('Enter');
        const response = await posted;
        assert.equal(response.status(), 302);
        assert.equal(response.headers().location, saved);
        const reopened = await classic.context.newPage();
        await reopened.goto(origin + saved);
        assert.equal(await reopened.locator('#builder-page-share').inputValue(), '');
        assert.ok(await reopened.locator('#builder-page-exclude-search').isChecked());
        assert.deepEqual([...setup.unexpected, ...classic.unexpected], []);
        const writes = [...setup.requests, ...classic.requests].filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        assert.deepEqual(writes.map(r => [r.path, r.result.status]), [[base + '/pages', 302], [saved, 302]]);
    });
}
