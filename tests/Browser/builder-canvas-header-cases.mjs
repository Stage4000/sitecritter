import assert from 'node:assert/strict';

export function registerCanvasHeaderCases({test, fixture, mount, origin, publicOrigin, base}) {
    const endpoint = base + '/header';
    const token = 'authoring-release-token';
    const scope = '1:1:10:20';
    const original = {operation: 'read', identity: scope, _csrf: token};
    const send = (call, form = original) => call({method: 'POST', path: endpoint, form});

    async function open(t, width = 1440, path = 'create?design=gather') {
        const call = fixture(t);
        const before = await call({path: base});
        const {context, unexpected, requests} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8500);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        t.after(() => {
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
        });
        await page.goto(origin + base + '/pages/' + path + '#design');
        const editor = page.locator('.visual-editor[open]');
        const panel = editor.locator('.site-header-editor[open]');
        const frame = panel.frameLocator('[data-header-preview] iframe:visible');
        const opener = editor.locator('#visual-pages [data-site-header]');
        const ready = () => panel.locator('[data-header-preview][aria-busy=false] iframe:visible').waitFor();
        const launch = async () => {
            await editor.locator('[data-canvas-pages]:visible').press('Enter');
            await opener.press('Enter');
            await ready();
        };
        const save = async () => {
            await panel.locator('[data-header-save]:enabled').press('Enter');
            await panel.getByText(/Header saved/).waitFor();
            await ready();
        };
        return {page, editor, panel, opener, frame, ready, save, launch, call, requests, before};
    }

    test('Site header preserves unsaved text, reorders saved links, compares and saves only the shared header', async t => {
        const {page, editor, panel, opener, frame, ready, save, launch, call, before, requests} = await open(t);
        const block = editor.frameLocator('[data-canvas-preview] iframe:visible');
        await block.locator('h1').click();
        await block.locator('[data-canvas-text]').fill('Keep this draft');
        await block.locator('[data-canvas-text]').press('Enter');
        await launch();
        const nav = frame.locator('header nav');
        const links = nav.locator('.links a');
        await panel.locator('[data-header-layout=journal]').press('Enter');
        await panel.locator('[data-header-brand]').fill('Town & Field');
        await ready();
        assert.ok((await nav.locator('.brand').innerText()).includes('Town & Field'));
        assert.equal(await frame.locator('h1').textContent(), 'Keep this draft');
        assert.equal(await frame.locator('a[href],form,script').count(), 0);
        await panel.locator('[data-header-tab=menu]').press('Enter');
        const label = panel.getByRole('textbox', {name: 'Menu label for Contact'});
        await label.fill('Reserve');
        await label.press('Alt+ArrowUp');
        assert.ok(await label.evaluate(el => el === document.activeElement));
        await ready();
        assert.deepEqual(await links.allTextContents(), ['Reserve', 'Home', 'The garden room']);
        await panel.locator('[data-header-action]').selectOption({label: 'Reserve'});
        await ready();
        assert.deepEqual(await links.allTextContents(), ['Home', 'The garden room', 'Reserve']);
        await panel.locator('[data-header-compare]').press('Enter');
        await ready();
        assert.equal(await panel.locator('[data-header-save]').isDisabled(), true);
        assert.deepEqual(await links.allTextContents(), ['Home', 'Contact', 'The garden room']);
        await panel.locator('[data-header-compare]').press('Enter');
        await ready();
        await save();
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'hidden'});
        assert.ok(await opener.evaluate(el => el === document.activeElement));
        assert.equal(await block.locator('h1').textContent(), 'Keep this draft');
        assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'true');
        const after = await call({path: base});
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.selectedId, null);
        assert.equal(after.audits, before.audits + 1);
        assert.deepEqual(requests.filter(r => r.method !== 'GET' && r.path !== base + '/canvas').map(r => r.path),
            [endpoint, endpoint]);
        await editor.locator('[data-close-pages]').press('Enter');
        await block.locator('header.sc-header').waitFor();
        assert.equal(await block.locator('header a[href]').count(), 0);
        await block.locator('header .brand').click();
        await ready();
        assert.equal(await panel.locator('[data-header-brand]').inputValue(), 'Town & Field');
        await panel.locator('[data-header-close]').press('Enter');
        const second = await page.context().newPage();
        second.setDefaultTimeout(8500);
        await second.goto(origin + base + '/pages/1#design');
        await second.frameLocator('[data-canvas-preview] iframe:visible').locator('header.sc-header').waitFor();
        assert.equal(await block.locator('h1').textContent(), 'Keep this draft');
    });

    test('Site header matches a page accent, supports keyboard color entry and restores the original navigation', async t => {
        const {panel, frame, launch, ready, save, call} = await open(t, 390);
        await launch();
        const hex = panel.getByRole('textbox', {name: 'Brand hex color'});
        const color = panel.locator('[data-header-custom]');
        const accent = await color.inputValue();
        const match = panel.getByRole('button', {name: 'Match page'});
        assert.equal(await match.getAttribute('aria-disabled'), 'true');
        await panel.getByRole('radio', {name: 'Crimson'}).press('ArrowRight');
        assert.equal(await color.inputValue(), '#f68a42');
        await hex.fill('0f');
        assert.equal(await hex.getAttribute('aria-invalid'), 'true');
        await hex.press('Escape');
        assert.equal(await hex.inputValue(), '#F68A42');
        assert.ok(await panel.locator('[data-header-confirm]').isHidden());
        await hex.fill('032C47');
        await hex.press('Enter');
        await ready();
        assert.equal(await hex.inputValue(), '#032C47');
        assert.ok(parseFloat(await panel.locator('[data-accent-ratio]').innerText()) >= 4.5);
        await match.press('Enter');
        assert.equal(await color.inputValue(), accent);
        await ready();
        await save();
        assert.equal(JSON.parse((await send(call)).body).snapshot.design.color, accent);
        await panel.locator('[data-header-layout=original]').press('Enter');
        await ready();
        assert.match(await panel.locator('[data-header-message]').innerText(), /removes custom branding/);
        assert.equal(await frame.locator('header.sc-header').count(), 0);
        await save();
        assert.equal(JSON.parse((await send(call)).body).snapshot.design.layout, 'original');
    });

    test('Site header selects a local logo, publishes reviewed media and keeps visitor navigation usable without scripts', async t => {
        const {page, panel, editor, frame, ready, save, launch} = await open(t, 1440, '1');
        await launch();
        await panel.locator('[data-header-layout=island]').click();
        await panel.locator('[data-header-tone=ink]').click();
        await panel.locator('[data-header-brand]').fill('Birch Studio');
        await panel.locator('[data-header-mark=logo]').press('Enter');
        const picker = editor.locator('.visual-media[open]');
        assert.equal(await picker.locator('[data-source=art]').isVisible(), false);
        await picker.getByRole('button', {name: 'Synthetic sample.png'}).click();
        await picker.getByRole('button', {name: 'Use logo'}).press('Enter');
        await panel.locator('[data-header-only]').check();
        await ready();
        await frame.locator('nav .brand img').evaluate(el => el.decode());
        assert.equal(await frame.locator('nav .brand img').getAttribute('alt'), 'Birch Studio');
        await panel.locator('[data-header-tab=menu]').press('Enter');
        await panel.locator('[data-header-action]').selectOption('2');
        await panel.locator('[data-header-tab=notice]').press('Enter');
        await panel.locator('[data-header-notice]').fill('Spring dates are open');
        await panel.locator('[data-header-notice-page]').selectOption('2');
        await ready();
        assert.equal(await frame.locator('header .sc-notice').textContent(), 'Spring dates are open');
        assert.equal(await frame.locator('header .sc-notice').getAttribute('href'), null);
        await save();
        await panel.locator('[data-header-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('script').count(), 0);
        assert.equal(await page.locator('header .sc-notice').getAttribute('href'), '/contact/');
        assert.ok(!(await page.content()).includes('Private library metadata'));
        const logo = page.getByRole('img', {name: 'Birch Studio'});
        await logo.evaluate(el => el.decode());
        assert.match(await logo.getAttribute('src'), /^\/media\/[a-f0-9]{64}\.png$/);
        for (const width of [1200, 768, 320]) {
            await page.setViewportSize({width, height: 820});
            assert.equal(await page.locator('nav .links a').count(), 2);
            const trigger = page.locator('nav summary');
            assert.equal(await trigger.isVisible(), width <= 768);
            if (width <= 768) {
                await trigger.press('Enter');
                await page.locator('nav .sc-action').waitFor();
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                await trigger.press('Space');
                assert.equal(await page.locator('nav .sc-action').isVisible(), false);
            }
        }
        await page.locator('nav summary').press('Enter');
        await page.locator('nav .sc-action').press('Enter');
        await page.waitForURL(publicOrigin + '/contact/');
        assert.equal(await page.locator('nav [aria-current]').textContent(), 'Contact');
        await page.setViewportSize({width: 1200, height: 820});
        assert.ok(await page.locator('nav .sc-action').isVisible());
    });

    test('Site header waits for logo placement and never copies a private image description to the page', async t => {
        const {page, panel, editor, frame, launch, call, before, ready, save} = await open(t, 390);
        await launch();
        await panel.locator('[data-header-brand]').fill('Juniper');
        await panel.locator('[data-header-mark=logo]').press('Enter');
        const picker = editor.locator('.visual-media[open]');
        const asset = {id: 1, original_name: 'Sample.png', public_path: '/uploads/service-10/sample.png',
            alt_text: 'Private ' + '写真'.repeat(80)};
        const {bytes} = await call({photo: true});
        let uploads = 0;
        await page.route(origin + '/services/10/media/picker', route => {
            if (route.request().method() !== 'POST') return route.fallback();
            uploads++;
            return route.fulfill({json: {service: 10, asset, reused: true}});
        });
        const button = name => picker.getByRole('button', {name, exact: true});
        await button('Upload').press('Enter');
        await picker.locator('input[type=file]').setInputFiles({name: asset.original_name, mimeType: 'image/png', buffer: bytes});
        assert.equal(uploads, 0);
        await button('Upload image').press('Enter');
        await button('Use logo').waitFor();
        assert.equal(uploads, 1);
        assert.ok(await picker.locator('[data-media-description]').isHidden());
        await button('Use logo').press('Enter');
        await ready();
        await frame.locator('nav .brand img').evaluate(el => el.decode());
        assert.equal((await send(call)).audits, before.audits);
        await save();
        const after = await send(call);
        assert.equal(JSON.parse(after.body).snapshot.design.logo, asset.public_path);
        assert.ok(!after.body.includes('Private '));
        assert.deepEqual(after.pages, before.pages);
    });

    test('Site header keeps edits through a conflict and only reloads the saved site on explicit choice', async t => {
        const {panel, page, launch, call, ready} = await open(t, 390, 'create');
        await launch();
        const saved = JSON.parse((await send(call)).body).snapshot;
        const design = JSON.stringify({...saved.design, layout: 'studio', brand: 'Newer edit'});
        assert.equal((await send(call, {...original, operation: 'save', version: saved.version, design})).status, 200);
        const field = panel.locator('[data-header-brand]');
        await field.fill('This phone');
        await ready();
        await panel.locator('[data-header-save]').press('Enter');
        await panel.locator('[data-header-conflict]').waitFor();
        assert.equal(await field.inputValue(), 'This phone');
        assert.ok(await panel.locator('[data-header-save]').isDisabled());
        await page.keyboard.press('Escape');
        await panel.locator('[data-header-keep]').press('Enter');
        assert.equal(await field.inputValue(), 'This phone');
        await panel.locator('[data-header-reload]').press('Enter');
        await panel.locator('[data-header-conflict]').waitFor({state: 'hidden'});
        await ready();
        assert.equal(await field.inputValue(), 'Newer edit');
        await field.fill('Discard me');
        await page.keyboard.press('Escape');
        await panel.locator('[data-header-discard]').click();
        assert.equal(JSON.parse((await send(call)).body).snapshot.design.brand, 'Newer edit');
    });

    test('Site header rejects changed sessions, wrong website identities and invalid writes without affecting the draft', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        const snapshot = JSON.parse((await send(call)).body).snapshot;
        const form = {...original, version: snapshot.version, operation: 'save', design: JSON.stringify({
            ...snapshot.design, layout: 'island', brand: 'Unconfirmed name',
        })};
        for (const [status, fields] of [
            [403, {_csrf: ''}], [403, {identity: '2:1:10:20'}], [403, {identity: '1:1:10:21'}],
            [422, {version: ''}], [422, {operation: 'publish'}], [422, {design: '[]'}],
        ]) {
            const result = await send(call, {...form, ...fields});
            assert.equal(result.status, status);
            assert.match(result.headers['Cache-Control'], /private.*no-store/);
            assert.ok(!result.body.includes('Synthetic Site'));
        }
        for (const actor of [null, 2, 3]) {
            const result = await call({method: 'POST', path: endpoint, form, actor});
            assert.equal(result.status, 403);
            assert.ok(!result.body.includes('Synthetic Site'));
        }
        await call({path: base, actor: 1});
        const after = await send(call);
        assert.deepEqual(JSON.parse(after.body).snapshot, snapshot);
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits);
    });

    test('Site header can retry a committed save after a lost response without duplicating the event', async t => {
        const {panel, page, launch, ready, save, before, call} = await open(t);
        await launch();
        await panel.locator('[data-header-brand]').fill('Rowan Studio');
        await ready();
        await page.route(origin + endpoint, async route => {
            const fields = Object.fromEntries(new URLSearchParams(route.request().postData()));
            const result = await send(call, fields);
            assert.equal(result.status, 200);
            await route.abort('connectionreset');
        }, {times: 1});
        await panel.locator('[data-header-save]').press('Enter');
        await panel.getByText('Save could not be confirmed.', {exact: false}).waitFor();
        const committed = await send(call);
        assert.equal(committed.audits, before.audits + 1);
        await save();
        const after = await send(call);
        assert.equal(after.audits, committed.audits);
        assert.deepEqual(after.pages, before.pages);
        assert.deepEqual(JSON.parse(after.body).snapshot, JSON.parse(committed.body).snapshot);
    });

    test('Site header refuses an unrelated receipt and keeps the original draft through a retry', async t => {
        const {page, panel, launch, ready, save, before, call} = await open(t, 768);
        await launch();
        const snapshot = JSON.parse((await send(call)).body).snapshot;
        const field = panel.locator('[data-header-brand]');
        await field.fill('Willow House');
        await ready();
        await page.route(origin + endpoint, route => route.fulfill({json: {conflict: false, snapshot: {
            ...snapshot, identity: '1:1:11:21', version: 'f'.repeat(64),
        }}}), {times: 1});
        await panel.locator('[data-header-save]').press('Enter');
        await panel.getByText('Save could not be confirmed.', {exact: false}).waitFor();
        assert.equal(await field.inputValue(), 'Willow House');
        assert.equal((await send(call)).audits, before.audits);
        await save();
        const after = await send(call);
        assert.equal(after.audits, before.audits + 1);
        assert.equal(JSON.parse(after.body).snapshot.design.brand, 'Willow House');
        assert.deepEqual(after.pages, before.pages);
    });
}
