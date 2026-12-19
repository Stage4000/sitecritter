import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';

const controls = panel => name => panel.locator('[data-design-' + name + ']');
const focused = locator => locator.evaluate(el => el.ownerDocument.activeElement === el);
const accent = frame => frame.locator('html').evaluate(el => getComputedStyle(el).getPropertyValue('--accent').trim());

export function registerDesignPageCases(options) {
    const {test, fixture, origin, base} = options;
    const {open, endpoint, original, send} = siteDesignHarness(options, 'styles');

    async function revise(call, unlisted = false) {
        const path = base + '/pages/2';
        const state = await call({path});
        const result = await call({path, method: 'POST', form: {
            _csrf: original._csrf, title: 'Contact', slug: '/contact', hide_from_navigation: unlisted ? '1' : '0',
            access_revision: String(state.pages.find(p => Number(p.id) === 2).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify([
                {type: 'hero', heading: 'Visit the orchard', body: 'Open Saturdays',
                    button: {label: 'Our partners', url: 'https://example.test/partners'}},
                {type: 'form', heading: 'Reserve a tour', enabled: true, submit_label: 'Request a date'},
            ]),
        }});
        assert.equal(result.status, 302);
        return result;
    }

    test('Shared design keeps inline changes and scroll position across keyboard search, compare and save', async t => {
        const {editor, panel, page, frame, ready, save, call, before, launch} = await open(t);
        const c = controls(panel);
        const canvas = editor.frameLocator('[data-canvas-preview] iframe:visible');
        await canvas.locator('h1').click();
        await canvas.locator('[data-canvas-text]').fill('Dinner at the orchard');
        await canvas.locator('[data-canvas-text]').press('Enter');
        await launch();
        await panel.locator('[data-style-look=grove]').press('Enter');
        await ready();
        const y = await frame.locator('body').evaluate(el => {
            el.ownerDocument.defaultView.scrollTo(0, 380);
            return el.ownerDocument.defaultView.scrollY;
        });
        assert.ok(y > 0);
        await c('page').press('Enter');
        const search = c('page-search');
        assert.ok(await focused(search));
        await search.fill('no matches');
        await search.press('Enter');
        assert.match(await c('page-total').textContent(), /No matches/);
        await search.press('Control+s');
        await search.press('Escape');
        assert.ok(await focused(c('page')));
        await c('page').press('Enter');
        await search.fill('/CONTACT');
        await search.press('ArrowDown');
        const contact = panel.locator('[data-preview-page="2"]');
        assert.ok(await focused(contact));
        await contact.press('Enter');
        await ready();
        assert.equal(await c('page-name').textContent(), 'Contact');
        assert.equal(await frame.locator('h1').textContent(), 'Contact');
        assert.equal(await frame.locator('form,script,a[href]').count(), 0);
        assert.equal(await accent(frame), '#21634e');
        await c('compare').press('Enter');
        await ready();
        assert.equal(await frame.locator('h1').textContent(), 'Contact');
        assert.notEqual(await accent(frame), '#21634e');
        assert.ok(await c('save').isDisabled());
        await c('compare').press('Enter');
        await ready();
        await c('next').press('Enter');
        await ready();
        assert.equal(await frame.locator('h1').textContent(), 'Dinner at the orchard');
        assert.equal(await frame.locator('body').evaluate(el => el.ownerDocument.defaultView.scrollY), y);
        await c('previous').press('Enter');
        await ready();
        assert.equal((await send(call)).audits, before.audits);
        await save();
        const after = await send(call);
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits + 1);
        assert.equal(await frame.locator('h1').textContent(), 'Contact');
        await c('close').press('Enter');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        assert.equal(await canvas.locator('h1').textContent(), 'Dinner at the orchard');
        assert.equal(await accent(canvas), '#21634e');
        assert.match(page.url(), /\/pages\/create/);
    });

    for (const part of ['header', 'footer']) {
        test('Shared design follows a ' + part + ' menu item inside preview without navigating away', async t => {
            const {panel, page, frame, ready, launch, call, before, save} =
                await siteDesignHarness(options, part).open(t, 1200, '1');
            const c = controls(panel);
            await launch();
            await c('page').press('Enter');
            assert.deepEqual(await panel.locator('[data-preview-page]').evaluateAll(rows => rows.map(row => row.dataset.previewPage)),
                ['current', '2']);
            await c('page-close').click();
            if (part === 'header') {
                await panel.locator('[data-design-layout=journal]').press('Enter');
                await panel.locator('[data-header-brand]').fill('Town & Field');
            } else {
                await panel.locator('[data-design-layout=card]').press('Enter');
                await panel.locator('[data-footer-field=headline]').fill('Town & Field');
                await panel.locator('[data-design-tab=links]').press('Enter');
                await panel.locator('[data-footer-add-page]').selectOption('2');
            }
            await ready();
            const link = frame.locator(part).getByRole('link', {name: 'Contact'});
            assert.equal(await link.getAttribute('href'), null);
            if (part === 'header') await link.press('Enter');
            else await link.click();
            await ready();
            assert.ok(await focused(c('page')));
            assert.equal(await frame.locator('main h1').textContent(), 'Contact');
            assert.match(await frame.locator(part).textContent(), /Town & Field/);
            assert.equal(await frame.locator('a[href],script,form').count(), 0);
            assert.match(page.url(), /\/pages\/1#/);
            await save();
            const after = await send(call);
            assert.equal(after.audits, before.audits + 1);
            assert.deepEqual(after.pages, before.pages);
        });
    }

    test('Shared design rechecks the reviewed revision at save and refreshes without losing changes', async t => {
        const {panel, launch, frame, ready, save, call, requests} = await open(t, 390);
        const c = controls(panel);
        await launch();
        await panel.locator('[data-style-look=grove]').press('Enter');
        await ready();
        await c('page').press('Enter');
        await c('page-search').fill('contact');
        await c('page-search').press('Enter');
        await ready();
        const changed = await revise(call, true);
        await c('save').press('Enter');
        await c('retry').waitFor();
        assert.equal(requests.at(-1).result.status, 409);
        assert.ok(await c('save').isDisabled());
        assert.equal(await c('preview').locator('iframe').count(), 0);
        assert.match(await c('retry').textContent(), /Refresh pages/);
        assert.equal((await send(call)).audits, changed.audits);
        await c('retry').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), 'Visit the orchard');
        assert.match(await frame.locator('main').textContent(), /Reserve a tour/);
        assert.doesNotMatch(await frame.locator('header nav').textContent(), /Contact/);
        assert.equal(await frame.locator('script,form,a[href],main a[role=link]').count(), 0);
        assert.equal(await accent(frame), '#21634e');
        await c('page').press('Enter');
        await c('page-search').fill('unlisted');
        assert.equal(await panel.locator('[data-preview-page]').count(), 1);
        await c('page-search').press('Escape');
        await save();
        const after = await send(call);
        assert.deepEqual(after.pages, changed.pages);
        assert.equal(after.audits, changed.audits + 1);
    });

    test('Shared design rejects a misdirected preview and ignores delayed responses after returning to the draft', async t => {
        const {panel, page, frame, ready, launch, call, before} = await open(t);
        const c = controls(panel);
        const held = Promise.withResolvers();
        const release = Promise.withResolvers();
        let intercept = 'mismatch';
        await page.route(origin + endpoint, async route => {
            const form = Object.fromEntries(new URLSearchParams(route.request().postData()));
            if (form.operation !== 'preview') return route.fallback();
            const result = await send(call, form);
            const data = JSON.parse(result.body);
            if (intercept === 'mismatch') data.revision = '999';
            if (intercept === 'hold') {
                held.resolve();
                await release.promise;
            }
            await route.fulfill({status: result.status, headers: result.headers, body: JSON.stringify(data)});
        });
        await launch();
        await panel.locator('[data-style-look=grove]').press('Enter');
        await ready();
        const heading = await frame.locator('main h1').textContent();
        await c('next').press('Enter');
        await c('retry').waitFor();
        assert.equal(await c('preview').locator('iframe').count(), 0);
        assert.ok(await c('save').isDisabled());
        await c('return').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), heading);
        intercept = 'hold';
        try {
            await c('next').press('Enter');
            await held.promise;
            assert.equal(await c('preview').locator('iframe').count(), 0);
            assert.ok(await c('save').isDisabled());
            await c('previous').press('Enter');
        } finally {
            release.resolve();
        }
        await ready();
        assert.equal(await c('page-name').textContent(), 'This draft');
        assert.equal(await frame.locator('main h1').textContent(), heading);
        assert.equal(await accent(frame), '#21634e');
        assert.equal((await send(call)).audits, before.audits);
    });

    test('Shared design never silently replaces a draft with a different saved design during refresh', async t => {
        const {panel, ready, launch, call} = await open(t);
        const c = controls(panel);
        await launch();
        await panel.locator('[data-style-look=grove]').press('Enter');
        await ready();
        const {snapshot} = JSON.parse((await send(call)).body);
        const changed = await send(call, {...original, operation: 'save', version: snapshot.version,
            design: JSON.stringify({...snapshot.design, palette: 'slate'})});
        assert.equal(changed.status, 200);
        await c('next').press('Enter');
        await c('retry').waitFor();
        await c('retry').press('Enter');
        await c('reload').waitFor();
        assert.ok(await c('save').isDisabled());
        assert.equal(await panel.locator('[data-style-look=grove]').getAttribute('aria-pressed'), 'true');
        await c('reload').press('Enter');
        await ready();
        assert.ok(await c('save').isDisabled());
        assert.deepEqual((await send(call)).audits, changed.audits);
    });

    test('Shared design preview reads verify website, permission, page, revision and typed design without side effects', async t => {
        const call = fixture(t);
        const before = await send(call);
        const {snapshot} = JSON.parse(before.body);
        assert.ok(!Object.hasOwn(snapshot, 'previews'));
        const catalog = JSON.parse((await send(call, {...original, include_previews: '1'})).body).snapshot;
        assert.equal(catalog.version, snapshot.version);
        assert.deepEqual(catalog.pages, []);
        assert.equal(catalog.previews.length, 2);
        const [home, contact] = catalog.previews;
        assert.deepEqual(Object.keys(contact).sort(), ['hidden','id','path','revision','title']);
        const preview = {...original, operation: 'preview', version: snapshot.version, page_id: contact.id,
            revision: contact.revision, design: JSON.stringify({...snapshot.design, palette: 'grove'})};
        const result = await send(call, preview);
        assert.equal(result.status, 200);
        assert.match(result.headers['Cache-Control'], /private.*no-store/);
        assert.equal(result.headers['Cross-Origin-Resource-Policy'], 'same-origin');
        assert.match(result.headers['Content-Security-Policy'], /default-src 'none'/);
        const {html, ...receipt} = JSON.parse(result.body);
        assert.deepEqual(receipt, {part: 'styles', identity: original.identity, page: contact.id,
            revision: contact.revision, version: catalog.version});
        assert.match(html, /<h1[^>]*>Contact<\/h1>/);
        assert.match(html, /form-action 'none'/);
        assert.doesNotMatch(html, /<(form|script)\b/i);
        const header = siteDesignHarness(options, 'header');
        const latest = JSON.parse((await header.send(call)).body).snapshot;
        for (const logo of ['/uploads/service-10/missing.png', '/uploads/service-11/sample.png']) {
            const invalid = await header.send(call, {...preview, version: latest.version, design: JSON.stringify({
                ...latest.design, layout: 'studio', mark: 'logo', logo,
            })});
            assert.equal(invalid.status, 422);
            assert.match(JSON.parse(invalid.body).message, /logo/);
            assert.doesNotMatch(invalid.body, /uploads|Contact|<html/);
        }
        for (const [status, change] of [
            [403, {_csrf: ''}], [403, {identity: '1:1:10:21'}], [403, {page_id: '02'}], [403, {revision: []}],
            [409, {page_id: '75000'}], [409, {page_id: home.id}], [409, {revision: home.revision}],
            [409, {version: '0'.repeat(64)}], [422, {design: '{}'}], [422, {version: 'bad'}],
            [403, {operation: 'save', review_revision: contact.revision}],
            [403, {operation: 'save', review_page: contact.id}],
        ]) {
            const response = await send(call, {...preview, ...change});
            assert.equal(response.status, status, JSON.stringify(change));
            assert.doesNotMatch(response.body, /Synthetic Site|Contact|<html/);
        }
        for (const actor of [2, 3, null]) {
            const response = await call({method: 'POST', path: endpoint, form: preview, actor});
            assert.equal(response.status, 403);
            assert.equal(response.body, '{}');
        }
        for (const [control, restore] of [['revoke_role', 'restore_role'], ['hold', 'unhold']]) {
            const result = await call({method: 'POST', path: endpoint, form: preview, actor: 1, control});
            assert.equal(result.status, 403, control);
            assert.equal(result.body, '{}');
            await call({path: base, control: restore});
        }
        const after = await send(call);
        assert.deepEqual(after.pages, before.pages);
        assert.deepEqual(JSON.parse(after.body).snapshot, snapshot);
        assert.equal(after.audits, before.audits);
        assert.equal(after.releaseCount, before.releaseCount);
    });

    test('Shared design has a keyboard-accessible page browser and expandable preview at small widths and large text', async t => {
        const {page, panel, ready, launch, frame, call, before} = await open(t, 390, 'create');
        const c = controls(panel);
        await launch();
        await panel.locator('[data-style-look=clay]').press('Enter');
        await ready();
        const verifyFit = async () => {
            const overflow = await panel.evaluate(el => [el, ...el.querySelectorAll(
                '.site-design-caption,.design-page-controls,.design-page-browser,[data-design-page-list],[data-preview-page]'
            )].filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1)
                .map(n => [n.className || n.tagName, n.scrollWidth, n.clientWidth]));
            assert.deepEqual(overflow, [], JSON.stringify(page.viewportSize()));
        };
        for (const [width, height, size] of [[1440, 900, 100], [1200, 790, 100], [768, 900, 100], [390, 844, 100],
            [320, 568, 100], [320, 568, 200], [667, 375, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => { document.documentElement.style.fontSize = size + '%'; }, size);
            await c('page').press('Enter');
            await c('page-search').waitFor();
            await verifyFit();
            await c('page-search').press('ArrowUp');
            assert.ok(await focused(panel.locator('[data-preview-page="2"]')));
            await page.keyboard.press('Escape');
            assert.ok(await focused(c('page')));
            await c('expand').press('Enter');
            assert.equal(await c('expand').getAttribute('aria-pressed'), 'true');
            assert.ok(await panel.locator('.site-design-controls').isHidden());
            await verifyFit();
            await page.keyboard.press('Escape');
            assert.equal(await c('expand').getAttribute('aria-pressed'), 'false');
            assert.ok(await focused(c('expand')));
            assert.ok(await panel.locator('.site-design-controls').isVisible());
        }
        await c('page').press('Enter');
        await c('page-search').fill('contact');
        await c('page-search').press('Enter');
        await ready();
        assert.ok(await panel.locator('[data-style-example]').isHidden());
        assert.equal(await frame.locator('main h1').textContent(), 'Contact');
        await c('page').press('Enter');
        await panel.locator('[data-preview-page=current]').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), 'A place to make things.');
        assert.deepEqual((await send(call)).pages, before.pages);
    });

    test('Shared design returns to the draft when the last saved page disappears during editing', async t => {
        const {panel, call, frame, ready, launch} = await open(t);
        const c = controls(panel);
        await launch();
        const heading = await frame.locator('main h1').textContent();
        await call({path: base, control: 'empty_pages'});
        await c('next').press('Enter');
        await c('retry').waitFor();
        await c('retry').press('Enter');
        await ready();
        assert.ok(await c('page').isHidden());
        assert.ok(await focused(c('close')));
        assert.equal(await frame.locator('main h1').textContent(), heading);
    });

    test('Shared design finds accented titles and keeps the active page in view in a long phone list', async t => {
        const {panel, page, ready, launch, frame, call} = await open(t, 320);
        const c = controls(panel);
        await page.setViewportSize({width: 320, height: 568});
        const last = 'Café ' + 'Workshop'.repeat(7);
        for (let i = 1; i <= 12; i++) {
            const saved = await call({method: 'POST', path: base + '/pages', form: {
                _csrf: original._csrf, title: i === 12 ? last : 'Class ' + i, slug: '/workshop-' + i,
                content_mode: 'blocks', block_stack_json: JSON.stringify([
                    {type: 'hero', heading: 'Workshop ' + i, body: 'Open every Saturday'},
                ]),
            }});
            assert.equal(saved.status, 302);
        }
        await launch();
        await c('page').press('Enter');
        await c('page-search').press('ArrowDown');
        await page.keyboard.press('End');
        assert.match(await panel.locator('[data-preview-page]:focus').textContent(), /Café/);
        await page.keyboard.press('Home');
        assert.ok(await focused(panel.locator('[data-preview-page=current]')));
        await c('page-search').fill('CAFE');
        assert.equal(await c('page-total').textContent(), '1 page');
        await c('page-search').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), 'Workshop 12');
        assert.equal(await c('page-name').textContent(), last);
        assert.match(await c('previous').getAttribute('aria-label'), /Class 11/);
        assert.match(await c('next').getAttribute('aria-label'), /This draft/);
        await c('page').press('Enter');
        assert.ok(await c('page-list').evaluate(list => {
            const rect = list.getBoundingClientRect();
            const active = list.querySelector('[aria-current=true]').getBoundingClientRect();
            return list.scrollTop > 0 && active.bottom <= rect.bottom + 1 && active.top >= rect.top - 1
                && list.scrollWidth <= list.clientWidth + 1;
        }));
        await c('page-search').press('Escape');
        assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
    });
}
