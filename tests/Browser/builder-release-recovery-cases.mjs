import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

export function registerReleaseRecoveryCases({test, fixture, mount, save, origin, base, publicOrigin, root}) {
    test('Release page choices repair a saved button in the visual editor before a different page is published', async t => {
        const call = fixture(t);
        const {context, unexpected} = await mount(t, call, {width: 1440, js: true, dark: false});
        const errors = [];
        context.on('page', page => page.on('pageerror', error => errors.push(error.message)));
        const state = await call({path: base});
        const home = state.pages.find(row => row.slug === '/');
        const create = async (path, title, slug, blocks, extra = {}) => {
            const result = await call({method: 'POST', path, form: {
                _csrf: 'authoring-release-token', title, slug, content_mode: 'blocks',
                block_stack_json: JSON.stringify(blocks), ...extra,
            }});
            assert.equal(result.status, 302);
        };
        await create(base + '/pages', 'Visit the studio', '/visit', [
            {type: 'content', heading: 'Getting here', body: 'The entrance faces the courtyard.'},
        ]);
        await create(base + '/pages/' + home.id, 'Portrait studio', '/', [
            {type: 'content', heading: 'Notes', body: 'Private draft notes.', draft_only: true},
            {type: 'cta', heading: 'The studio', body: 'Meet us at the studio.',
                button: {label: 'Plan a visit', url: '/contact'}},
        ], {is_homepage: '1', access_revision: String(home.current_revision_id)});

        const review = await context.newPage();
        review.setDefaultTimeout(10000);
        await review.goto(origin + base);
        await review.getByRole('link', {name: 'Choose pages', exact: true}).press('Enter');
        const omit = review.getByLabel('Leave out Contact (/contact)', {exact: true});
        await omit.waitFor();
        await omit.press('Space');
        assert.ok(await omit.isChecked());
        // A deferred script may clear the entry fragment while the owner
        // checks Contact. That history change has no HTTP response.
        await review.waitForLoadState('load');
        assert.ok(await omit.isChecked());
        const submit = async (name, action) => {
            const [response] = await Promise.all([
                review.waitForResponse(r => r.request().method() === 'POST' && r.request().isNavigationRequest()
                    && r.frame() === review.mainFrame() && r.url() === origin + base + '/releases'),
                review.waitForEvent('load'),
                review.getByRole('button', {name, exact: true}).press('Enter'),
            ]);
            assert.equal(response.status(), 200);
            assert.equal(new URLSearchParams(response.request().postData()).get('action'), action);
        };
        await submit('Check page choices', 'check_pages');
        const report = review.locator('#release-page-review');
        const [editor] = await Promise.all([
            review.waitForEvent('popup'),
            report.getByRole('link', {name: 'Edit Portrait studio in a new tab'}).press('Enter'),
        ]);
        editor.setDefaultTimeout(10000);
        const canvas = editor.locator('dialog.visual-editor[open]');
        await canvas.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
        assert.equal(await canvas.locator('#visual-section').inputValue(), '1');
        assert.ok(await canvas.locator('[data-edit-link]').evaluate(el => el === document.activeElement));
        await editor.keyboard.press('Enter');
        const picker = editor.getByRole('dialog', {name: 'Button destination'});
        await picker.locator('[data-link-kind=page]').press('Enter');
        await picker.getByRole('searchbox').fill('/visit');
        await picker.getByRole('radio').check();
        await picker.getByRole('button', {name: 'Apply link'}).press('Enter');
        const readLink = async () => JSON.parse(await editor.locator('[data-stack-input]').inputValue())[1].button.url;
        assert.equal(await readLink(), '/visit');
        await canvas.locator('[data-canvas-undo]').press('Enter');
        assert.equal(await readLink(), '/contact');
        await canvas.locator('[data-canvas-redo]').press('Enter');
        assert.equal(await readLink(), '/visit');
        await canvas.locator('[data-canvas-publish]').press('Enter');
        await canvas.locator('[data-release-action]').press('Enter');
        await canvas.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.close();

        assert.ok(await omit.isChecked());
        await submit('Check page choices', 'check_pages');
        assert.match(await report.innerText(), /No broken internal links found/);
        await submit('Save redirect draft', 'save');
        const saved = await call({path: base + '/releases'});
        assert.equal(saved.selectedId, null);
        assert.equal(saved.releaseCount, 0);
        await review.getByLabel('I approve selecting this reviewed release.').press('Space');
        await submit('Publish checked release', 'publish');
        assert.equal((await call({path: base + '/releases'})).releaseCount, 1);
        await review.goto(publicOrigin + '/');
        assert.doesNotMatch(await review.locator('body').innerText(), /Private draft notes/);
        const action = review.getByRole('link', {name: 'Plan a visit', exact: true});
        assert.equal(await action.getAttribute('href'), '/visit');
        // Playwright bypasses route interception on the second hop of an HTTP
        // redirect. Verify the real canonical response, then keep its exact
        // target inside this offline browser fixture with a fresh navigation.
        const canonical = await call({public: true, path: '/visit', method: 'GET'});
        assert.equal(canonical.status, 308);
        assert.equal(canonical.headers.Location, publicOrigin + '/visit/');
        await review.route(publicOrigin + '/visit', route => route.fulfill({
            status: 200, headers: {refresh: '0; url=' + canonical.headers.Location}, body: '',
        }), {times: 1});
        await action.press('Enter');
        await review.getByRole('heading', {name: 'Getting here', exact: true}).waitFor();
        assert.equal(review.url(), canonical.headers.Location);
        // The visitor adapter deliberately sends an empty 404 for an excluded address.
        const excluded = await call({public: true, method: 'GET', path: '/contact/'});
        assert.equal(excluded.status, 404);
        assert.equal(excluded.bytes.length, 0);
        assert.deepEqual(unexpected, []);
        assert.deepEqual(errors, []);
    });

    test('Release page choices repair an excluded page promoted to homepage without a script', async t => {
        const call = fixture(t);
        const switches = [];
        const {context, unexpected} = await mount(t, async input => {
            const result = await call(input);
            if (input.method !== 'POST' || input.path !== base + '/homepage') return result;
            // WebKit cannot fulfill a routed 302. Capture the unmodified response,
            // finish this browser request locally, then open the exact Location below.
            switches.push(result);
            return {status: 200, headers: {'Content-Type': 'text/plain'}, bytes: Buffer.alloc(0)};
        }, {width: 320, js: false, dark: true});
        let page = await context.newPage();
        page.setDefaultTimeout(8000);
        const submit = async name => {
            const [response] = await Promise.all([
                page.waitForNavigation(),
                page.getByRole('button', {name, exact: true}).press('Enter'),
            ]);
            assert.equal(response.status(), 200);
        };
        await page.goto(origin + base);
        await page.getByRole('link', {name: 'Choose pages', exact: true}).press('Enter');
        await page.getByLabel('Leave out Contact (/contact)').press('Space');
        await submit('Save redirect draft');
        const prior = await call({path: base + '/releases'});
        assert.equal(prior.releaseCount, 0);
        await page.goto(origin + base);
        await page.getByText('Change the saved homepage', {exact: true}).press('Enter');
        await page.getByLabel('New homepage', {exact: true}).selectOption({label: 'Contact (/contact)'});
        await page.getByLabel('New address for the current homepage').fill('/welcome');
        const confirm = page.getByLabel('Change both saved page addresses');
        await confirm.press('Space');
        assert.ok(await confirm.isChecked());
        await submit('Save homepage switch');
        assert.equal(switches.length, 1);
        const moved = switches[0];
        assert.equal(moved.status, 302);
        assert.equal(moved.headers.Location, base + '#link-review');
        page = await context.newPage();
        page.setDefaultTimeout(8000);
        await page.goto(new URL(moved.headers.Location, origin).href);
        assert.equal(page.url(), origin + base + '#link-review');
        const summary = page.locator('[data-page-plan]');
        assert.match(await summary.innerText(), /The saved homepage is left out/);
        await summary.getByRole('link', {name: 'Review the homepage before publishing'}).press('Enter');
        const home = page.getByLabel('Leave out Contact (/)', {exact: true});
        await home.waitFor();
        assert.ok(await home.isChecked());
        assert.match(await home.locator('..').innerText(), /Clear this checkbox/);
        await home.press('Space');
        await submit('Check page choices');
        assert.match(await page.locator('#release-page-review').innerText(), /2 of 2 remaining pages scanned/);
        assert.equal((await call({path: base + '/releases'})).revision, prior.revision);
        await submit('Save redirect draft');
        assert.ok(await home.isDisabled());
        assert.equal(await home.isChecked(), false);
        const saved = await call({path: base + '/releases'});
        assert.equal(saved.revision, prior.revision + 1);
        assert.equal(saved.releaseCount, 0);
        await page.goto(origin + base);
        assert.match(await summary.innerText(), /No pages left out/);
        assert.deepEqual(unexpected, []);
    });

    test('Large photos point to saved blocks and shared originals stay counted until the last replacement', async t => {
        const call = fixture(t);
        const {context, unexpected} = await mount(t, call, {width: 390, js: true, dark: false});
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        const releases = base + '/releases';
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        async function publish() {
            assert.equal(await approval.isChecked(), false);
            await approval.check();
            await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
            await page.getByRole('status').first().waitFor();
            return call({path: releases});
        }

        await page.goto(origin + releases);
        const first = await publish();
        assert.ok(first.selectedId);
        const original = (await call({public: true, path: '/'})).bytes;
        const image = key => '/assets/builder-demos/' + key + '.webp';
        const photos = [
            'courtyard-hero', 'bakery-detail', 'flowers-detail', 'courtyard-detail', 'vinyl-hero',
            'surf-hero', 'bakery-hero', 'gardens-detail', 'stoneware-hero', 'surf-detail', 'pilates-detail',
            'vinyl-detail', 'flowers-hero', 'stay-hero', 'stoneware-detail', 'portraits-detail',
            'portraits-hero', 'table-hero', 'advisory-hero',
        ].map(image);
        const large = image('gardens-hero');
        const lead = {type: 'hero', heading: 'A walk in the gardens', image_url: large, image_alt: 'Private test description'};
        const home = [{type: 'content', body: 'Draft note', draft_only: true}, lead,
            {type: 'gallery', heading: 'At home', items: photos.slice(0, 10)}];
        const visit = [{type: 'gallery', heading: 'On location', items: [...photos.slice(10), large]}];
        async function draft(id, blocks) {
            const path = id ? base + '/pages/' + id : base + '/pages';
            const state = await call({path: base});
            const revision = state.pages.find(p => Number(p.id) === id)?.current_revision_id;
            const result = await call({method: 'POST', path, form: {
                _csrf: 'authoring-release-token', title: id === 1 ? 'Home' : 'Visit & explore', slug: id === 1 ? '/' : '/visit',
                ...(id === 1 ? {is_homepage: '1'} : {}), ...(id ? {access_revision: String(revision)} : {}),
                content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
            }});
            assert.equal(result.status, 302, result.body.match(/.{0,30}(?:alert-danger|invalid-feedback).{0,260}/g)?.join());
            return result;
        }
        await draft(1, home);
        const saved = await draft(null, visit);
        await page.goto(origin + releases);
        const blocked = await call({path: releases});
        assert.equal(blocked.releaseCount, 1);
        assert.equal(blocked.selectedId, first.selectedId);
        assert.deepEqual(blocked.pages, saved.pages);
        assert.deepEqual((await call({public: true, path: '/'})).bytes, original);
        assert.equal(await approval.count(), 0);
        assert.match(blocked.body, /six-megabyte snapshot limit/);
        assert.doesNotMatch(blocked.body, /Private test description|gardens-hero|\/media\/[a-f0-9]{64}/);
        assert.equal(blocked.headers['Cache-Control'], 'private, no-store');

        for (const [actor, status] of [[2, 404], [3, 403], [null, 302]]) {
            const denied = await call({path: releases, actor});
            assert.equal(denied.status, status);
            assert.doesNotMatch(denied.body, /release-photos|Visit &amp; explore|Private test description/);
        }
        await call({path: base, actor: 1});
        const fallback = await mount(t, call, {width: 320, js: false, dark: true});
        const plain = await fallback.context.newPage();
        plain.setDefaultTimeout(10000);
        await plain.goto(origin + releases);
        await plain.getByRole('link', {name: 'Review large photos'}).press('Enter');
        const plainReport = plain.getByRole('region', {name: 'Largest images in this release'});
        await plainReport.getByRole('link', {name: /Visit & explore Block 1 · Image 10/}).focus();
        assert.ok(await plainReport.evaluate(box => box.scrollWidth <= box.clientWidth && box.getBoundingClientRect().right <= innerWidth));
        await plain.getByRole('button', {name: 'Recheck release size'}).press('Enter');
        await plain.waitForURL(origin + releases + '#builder-review-result');
        await plain.locator('#builder-review-result:focus').waitFor();
        assert.equal(await plain.evaluate(() => document.activeElement.id), 'builder-review-result');
        assert.ok(await plainReport.isVisible());
        assert.deepEqual(fallback.unexpected, []);
        await plain.close();

        const jump = page.getByRole('link', {name: 'Review large photos'});
        const report = page.getByRole('region', {name: 'Largest images in this release'});
        await jump.press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'release-photos');
        assert.deepEqual(await report.getByRole('heading', {level: 3}).allTextContents(),
            ['662.5 KB', '571.8 KB', '483.6 KB']);
        assert.equal(await report.getByText('2 locations').count(), 1);
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 900});
            await page.evaluate(size => document.documentElement.style.fontSize = size, width === 320 ? '200%' : '100%');
            assert.ok(await report.evaluate(box => [box, ...box.querySelectorAll('a, button, h3, p')].every(el =>
                el.scrollWidth <= el.clientWidth + 1 && el.getBoundingClientRect().right <= innerWidth + 1)), 'layout at ' + width);
        }
        const replace = async (name, block, index) => {
            const link = report.getByRole('link', {name});
            const href = await link.getAttribute('href');
            assert.match(href, new RegExp('#design-' + block + '-review-[0-9]+-photo-' + (index + 1) + '$'));
            const [tab] = await Promise.all([page.waitForEvent('popup'), link.press('Enter')]);
            tab.setDefaultTimeout(10000);
            await tab.setViewportSize({width: 1440, height: 900});
            const editor = tab.locator('dialog.visual-editor[open]');
            await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
            assert.equal(await tab.evaluate(() => window.opener), null);
            assert.equal(await editor.locator('#visual-section').inputValue(), String(block - 1));
            const panel = editor.locator('dialog.image-review[open]');
            await panel.locator('[data-images-search]:enabled').waitFor();
            const tile = panel.locator('[data-images-list] button').nth(index);
            assert.equal(await tile.getAttribute('aria-pressed'), 'true');
            assert.equal(await panel.locator('[data-images-list] button[aria-pressed=true]').count(), 1);
            await panel.locator('[data-images-replace]').press('Enter');
            const library = editor.locator('dialog.visual-media[open]');
            await library.locator('[data-source=art]').press('Enter');
            await library.locator('.media-grid [data-path="' + image('studio-hero') + '"]').press('Space');
            await library.locator('[data-media-apply]').press('Enter');
            await panel.locator('[data-images-apply]').press('Enter');
            await panel.waitFor({state: 'detached'});
            await editor.locator('[data-canvas-save]').press('Enter');
            await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
            await tab.goto(origin + base);
            await tab.goto(origin + href);
            const stale = tab.locator('[data-canvas-error]:visible');
            await stale.waitFor();
            assert.match(await stale.innerText(), /page changed/);
            assert.equal(await editor.count(), 0);
            await tab.close();
            await report.getByRole('button', {name: 'Recheck release size'}).press('Enter');
        };
        await replace(/Home Block 2 · Image 1/, 2, 0);
        await report.getByRole('link', {name: /Home Block 2 · Image 1/}).waitFor({state: 'detached'});
        assert.equal(await report.getByText('2 locations').count(), 0);
        assert.equal(await approval.count(), 0);
        assert.deepEqual((await call({public: true, path: '/'})).bytes, original);
        await replace(/Visit & explore Block 1 · Image 10/, 1, 9);
        await approval.waitFor();
        assert.equal(await report.count(), 0);
        const final = await publish();
        assert.notEqual(final.selectedId, first.selectedId);
        assert.equal(final.releaseCount, 2);
        const expected = readFileSync(new URL('public' + image('studio-hero'), root));
        const sources = [];
        for (const path of ['/', '/visit/']) {
            await page.goto(publicOrigin + path);
            const img = path === '/' ? page.locator('main img').first() : page.locator('main img').last();
            const src = await img.getAttribute('src');
            assert.match(src, /^\/media\/[a-f0-9]{64}\.webp$/);
            sources.push(src);
            assert.deepEqual((await call({public: true, path: src})).bytes, expected);
            assert.ok(await img.evaluate(async el => { await el.decode(); return el.naturalWidth > 0; }));
        }
        assert.equal(sources[0], sources[1]);
        assert.deepEqual(unexpected, []);
    });

    test('Publish distinguishes an unavailable destination from page edits and a missing domain', async t => {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width: 390, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const path = base + '/pages/1';
        const releases = base + '/releases';
        const editor = page.locator('dialog.visual-editor[open]');
        const panel = editor.locator('[data-release-panel]');
        const open = async () => {
            await page.goto(origin + path + '#design');
            await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
            await editor.locator('[data-canvas-publish]').press('Enter');
            await panel.waitFor();
        };
        await save(call);
        await page.goto(origin + releases);
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').first().waitFor();
        const first = await call({path: releases});
        assert.ok(first.selectedId);
        const bytes = (await call({public: true, path: '/'})).bytes;
        const held = await call({control: 'missing_destination', path: base});
        assert.equal(held.selectedId, first.selectedId);
        assert.match(held.body, /Check publishing/);
        await open();
        const note = panel.locator('[data-release-note]');
        const check = panel.getByRole('link', {name: 'Check publishing'});
        assert.ok(await panel.locator('[data-release-website]').isHidden());
        assert.match(await note.textContent(), /can’t confirm the publishing address/);
        await panel.locator('[data-release-preview]').press('Enter');
        const preview = editor.locator('[data-page-review]');
        await preview.frameLocator('iframe:visible').getByRole('heading', {name: 'Our services'}).waitFor();
        await preview.locator('[data-review-next]').press('Enter');
        await check.press('Enter');
        await page.waitForURL(origin + releases);
        assert.equal(requests.filter(r => r.path === releases + '/preview').length, 0);
        const help = page.getByRole('region', {name: 'Website preview and publishing'});
        await page.getByRole('link', {name: 'See next steps'}).press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'release-address-help');
        assert.match(await help.innerText(), /service #10/);
        assert.equal(await page.locator('[value=publish], [data-preview-candidate]').count(), 0);
        assert.equal(await page.getByRole('link', {name: 'preview individual pages'}).getAttribute('href'), '#release-saved-pages');
        await help.locator('summary').press('Enter');
        const message = help.getByRole('textbox', {name: 'Message to SiteCritter support'});
        assert.ok(await message.evaluate(el => el.readOnly));
        const text = await message.inputValue();
        assert.equal(text, 'Please check the publishing address for service #10. Builder can’t confirm where to publish the saved website.');
        const clipboard = async deny => page.evaluate(deny => {
            Object.defineProperty(navigator, 'clipboard', {configurable: true, value: {
                writeText: async value => {
                    if (deny) throw new Error('Denied');
                    window.copiedNote = value;
                },
            }});
        }, deny);
        await clipboard(true);
        const copy = help.getByRole('button', {name: 'Copy support note'});
        await copy.press('Enter');
        await help.getByRole('status').filter({hasText: 'copy command'}).waitFor();
        assert.ok(await message.evaluate(el => el === document.activeElement && el.selectionStart === 0 && el.selectionEnd === el.value.length));
        await clipboard(false);
        await copy.press('Enter');
        await help.getByRole('status').filter({hasText: 'Support note copied'}).waitFor();
        assert.equal(await page.evaluate(() => window.copiedNote), text);
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 870});
            await page.evaluate(size => document.documentElement.style.fontSize = size, width === 320 ? '200%' : '100%');
            assert.ok(await help.evaluate(box => [box, ...box.querySelectorAll('summary,textarea,button,p')].every(el =>
                el.scrollWidth <= el.clientWidth + 1 && el.getBoundingClientRect().right <= innerWidth + 1)), 'layout at ' + width);
        }

        const foreign = await call({path: releases, control: 'foreign_destination'});
        assert.equal(foreign.selectedId, first.selectedId);
        assert.equal(foreign.audits, first.audits);
        assert.doesNotMatch(foreign.body, /other-owner\.invalid|Connect a domain \(new tab\)/);
        await open();
        assert.ok(await panel.locator('[data-release-website]').isHidden());
        await check.press('Enter');
        await help.waitFor();
        assert.doesNotMatch(await page.locator('body').innerText(), /other-owner\.invalid/);
        const plain = await mount(t, call, {width: 320, js: false, dark: false});
        const native = await plain.context.newPage();
        native.setDefaultTimeout(8000);
        await native.goto(origin + releases);
        await native.getByRole('link', {name: 'See next steps'}).press('Enter');
        await native.locator('.release-address-help summary').press('Space');
        assert.equal(await native.getByRole('textbox', {name: 'Message to SiteCritter support'}).inputValue(), text);
        assert.ok(await native.locator('[data-copy-address-note]').isHidden());
        const restored = await call({path: releases, control: 'restore_destination'});
        assert.equal(restored.selectedId, first.selectedId);
        assert.equal(restored.audits, first.audits);
        assert.deepEqual((await call({public: true, path: '/'})).bytes, bytes);
        await native.getByRole('button', {name: 'Recheck saved pages'}).press('Enter');
        await native.waitForURL(origin + releases + '#builder-review-result');
        await native.locator('#builder-review-result:focus').waitFor();
        assert.equal(await native.evaluate(() => document.activeElement.id), 'builder-review-result');
        assert.equal(await native.locator('#release-address-help').count(), 0);
        await open();
        assert.ok(await panel.locator('[data-release-website]').isVisible());
        const previewRequest = {path: releases + '/preview', query: {candidate: first.selectedId}};
        assert.equal((await call(previewRequest)).status, 200);
        for (const control of ['pending_primary', 'changed_primary']) {
            const held = await call({path: releases, control});
            assert.equal(held.selectedId, first.selectedId);
            assert.equal(held.audits, first.audits);
            const denied = await call(previewRequest);
            assert.equal(denied.status, 409);
            // Re-enter the editor so the page reflects the new server state.
            await page.goto(origin + base);
            await open();
            assert.ok(await panel.locator('[data-release-website]').isHidden(),
                control + ' should not offer a full preview after the server refused it');
            assert.match(await note.innerText(), /can’t confirm the publishing address/);
            await check.press('Enter');
            await page.getByRole('link', {name: 'See next steps'}).press('Enter');
            const domain = help.getByRole('link', {name: 'Review primary domain (new tab)'});
            assert.equal(await domain.getAttribute('href'), '/services/10#primary-domain');
            assert.equal(await domain.getAttribute('rel'), 'noopener noreferrer');
            assert.doesNotMatch(await help.innerText(), /new-site\.invalid|site\.customer-1\.invalid|Connect a domain/);
            assert.equal(await page.locator('[value=publish], [data-preview-candidate]').count(), 0);
            await native.goto(origin + releases);
            await native.getByRole('link', {name: 'See next steps'}).press('Enter');
            const next = native.getByRole('link', {name: 'Review primary domain (new tab)'});
            await next.focus();
            assert.ok(await next.evaluate(a => a.getBoundingClientRect().right <= innerWidth && a.scrollWidth <= a.clientWidth));
        }
        const ready = await call({path: releases, control: 'restore_primary'});
        assert.equal(ready.audits, first.audits);
        assert.equal(ready.selectedId, first.selectedId);
        assert.deepEqual((await call({public: true, path: '/'})).bytes, bytes);
        await open();
        assert.ok(await panel.locator('[data-release-website]').isVisible());
        const noDomain = await call({path: releases, control: 'remove_domain'});
        assert.doesNotMatch(noDomain.body, /id="release-address-help"|data-copy-address-note/);
        assert.match(noDomain.body, /Connect a domain \(new tab\)/);
        await page.goto(origin + base);
        await open();
        assert.ok(await panel.locator('[data-release-website]').isHidden());
        assert.match(await note.innerText(), /Connect a domain before/);
        await check.press('Enter');
        await page.getByRole('link', {name: 'Review domain setup'}).press('Enter');
        const target = page.locator('#release-domain-help');
        await target.locator('a').waitFor();
        assert.equal(await target.locator('a').getAttribute('href'), '/services/10#primary-domain');
        assert.equal(requests.filter(r => r.path === releases + '/preview').length, 0);
        assert.equal(noDomain.selectedId, first.selectedId);
        assert.deepEqual(plain.unexpected, []);
        assert.deepEqual(unexpected, []);
    });

    test('Button destinations follow saved release exclusions and the local form visibility', async t => {
        const call = fixture(t);
        const path = base + '/pages/1';
        const releases = base + '/releases';
        const before = await call({path});
        const content = [
            {type: 'hero', heading: 'Garden visits', body: 'Contact us to arrange a guided visit.', button: {label: 'Plan your visit', url: '/contact'}},
            {type: 'form', heading: 'Ask a question', enabled: false,
                submit_label: 'Send', success_message: 'Thank you for your message.'},
        ];
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Seaside gardens', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(content),
        }});
        assert.equal(saved.status, 302);
        const omit = await call({path: releases, method: 'POST', form: {
            _csrf: 'authoring-release-token', action: 'save', revision: String(saved.revision), redirects: '', omitted: ['2'],
        }});
        assert.equal(omit.status, 200);
        const {context, requests, unexpected} = await mount(t, call, {width: 390, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const editor = page.locator('dialog.visual-editor[open]');
        const links = page.getByRole('dialog', {name: 'Button destination'});
        const options = links.locator('[data-link-results] input');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const open = async () => {
            await page.goto(origin + path + '#design');
            await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
            await editor.getByRole('button', {name: 'Edit link'}).press('Enter');
            await links.waitFor();
        };
        await open();
        assert.equal((await stack())[1].enabled, false);

        assert.ok(omit.body.includes('saved link needs review'), 'A button to the excluded page blocks selection');
        const pageTab = links.getByRole('button', {name: 'Page', exact: true});
        await pageTab.press('Enter');
        assert.equal(await options.count(), 0);
        assert.ok(await links.getByRole('button', {name: 'Apply link'}).isDisabled());
        assert.match(await links.innerText(), /left out of the saved release/);
        const choices = links.getByRole('link', {name: 'Review page choices (new tab)'});
        assert.equal(await choices.getAttribute('href'), releases + '#redirect-draft');
        assert.equal(await choices.getAttribute('rel'), 'noopener noreferrer');
        assert.equal((await stack())[0].button.url, '/contact', 'Never erase an existing destination');
        assert.equal(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').length, 0);
        for (const [width, scale] of [[320, 200], [390, 100], [768, 200], [1440, 100]]) {
            await page.setViewportSize({width, height: 850});
            await page.evaluate(n => document.documentElement.style.fontSize = n + '%', scale);
            await choices.focus();
            assert.ok(await choices.evaluate(el => el.getBoundingClientRect().height >= 44 &&
                el.getBoundingClientRect().right <= innerWidth && el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await links.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        }
        const [tab] = await Promise.all([page.waitForEvent('popup'), choices.press('Enter')]);
        tab.setDefaultTimeout(8000);
        await tab.waitForURL(origin + releases + '#redirect-draft');
        const checkbox = tab.locator('input[name="omitted[]"][value="2"]');
        assert.ok(await checkbox.isChecked());
        assert.equal(await tab.evaluate(() => window.opener), null);
        await checkbox.press('Space');
        const savedState = tab.waitForResponse(r => r.url() === origin + releases && r.request().method() === 'POST');
        await tab.getByRole('button', {name: 'Save redirect draft'}).press('Enter');
        assert.equal((await savedState).status(), 200);
        await tab.waitForLoadState();
        await tab.close();
        assert.equal(await options.count(), 0);
        await page.goto(origin + base);
        await open();
        assert.equal(await options.count(), 1);
        assert.equal(await links.locator('input:checked').inputValue(), '/contact');
        assert.equal(await choices.count(), 0);
        await links.getByRole('button', {name: 'Cancel'}).press('Enter');
        const final = await call({path: releases});
        assert.deepEqual(final.pages, saved.pages);
        assert.equal(final.releaseCount, 0);
        assert.equal(final.selectedId, null);
        await page.goto(origin + releases);
        const approve = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.equal(await approve.isChecked(), false);
        await approve.check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').first().waitFor();
        await page.goto(publicOrigin + '/');
        const visit = page.getByRole('link', {name: 'Plan your visit'});
        assert.equal(new URL(await visit.getAttribute('href'), publicOrigin).pathname.replace(/\/$/, ''), '/contact');
        // Playwright only intercepts the first hop of an HTTP redirect. Verify
        // the exact visitor response and keep the next GET on the same fixture.
        let redirected;
        await context.route(publicOrigin + '/contact', async route => {
            const response = await call({public: true, method: route.request().method(), path: '/contact'});
            redirected = [response.status, response.headers.Location];
            if (response.status !== 308 || response.headers.Location !== publicOrigin + '/contact/') return route.abort();
            return route.fulfill({status: 200, headers: {refresh: '0; url=' + response.headers.Location}, body: ''});
        }, {times: 1});
        await visit.press('Enter');
        await page.waitForURL(publicOrigin + '/contact/');
        assert.deepEqual(redirected, [308, publicOrigin + '/contact/']);
        await page.getByRole('heading', {name: 'Contact', exact: true}).first().waitFor();
        assert.deepEqual(unexpected, []);
    });
}
