import assert from 'node:assert/strict';
import {siteDesignHarness} from './builder-site-design-harness.mjs';

export function registerCanvasFooterCases(options) {
    const {test, fixture, origin, publicOrigin, base} = options;
    const {open, endpoint, original, send} = siteDesignHarness(options, 'footer');

    test('Site footer keeps inline edits, supports keyboard link ordering and compares the saved design', async t => {
        const {editor, panel, frame, ready, launch, save, call, before, page, opener} = await open(t);
        const canvas = editor.frameLocator('[data-canvas-preview] iframe:visible');
        await canvas.locator('h1').click();
        await canvas.locator('[data-canvas-text]').fill('My unsaved menu');
        await canvas.locator('[data-canvas-text]').press('Enter');
        await launch();
        await panel.locator('[data-design-layout=card]').press('Enter');
        await panel.locator('[data-footer-field=headline]').fill('Meet us here');
        await panel.locator('[data-design-tab=links]').press('Enter');
        const add = panel.locator('[data-footer-add-page]');
        await add.selectOption('1');
        await add.selectOption('2');
        const label = panel.getByRole('textbox', {name: 'Link text for Contact'});
        await label.fill('Visit');
        await label.press('Alt+ArrowUp');
        assert.ok(await label.evaluate(el => el === document.activeElement));
        await ready();
        assert.deepEqual(await frame.locator('.sf-pages a').allTextContents(), ['Visit', 'Home']);
        assert.equal(await frame.locator('h1').textContent(), 'My unsaved menu');
        assert.equal(await frame.locator('a[href],form,script').count(), 0);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.equal(await frame.locator('.sc-footer').count(), 0);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        await save();
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'hidden'});
        assert.ok(await opener.evaluate(el => el === document.activeElement));
        await editor.locator('[data-close-pages]').press('Enter');
        await canvas.locator('.sc-footer h2').click();
        await ready();
        assert.equal(await panel.locator('[data-footer-field=headline]').inputValue(), 'Meet us here');
        assert.equal(await canvas.locator('h1').textContent(), 'My unsaved menu');
        assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'true');
        const after = await call({path: base});
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.selectedId, before.selectedId);
        assert.equal(after.audits, before.audits + 1);
    });

    test('Site footer publishes real page, contact and profile links on every checked page', async t => {
        const {page, panel, launch, ready, save, frame} = await open(t, 1440, '1');
        await launch();
        await panel.locator('[data-design-layout=spotlight]').press('Enter');
        await panel.locator('[data-footer-field=headline]').fill('A seat at our table');
        await panel.locator('[data-design-tab=details]').press('Enter');
        await panel.locator('[data-footer-detail=business_email]').fill('hello@grove.example');
        await panel.locator('[data-footer-detail=business_phone]').fill('+1 (555) 010-1234');
        await panel.locator('[data-footer-field=hours]').fill('Open Wednesday to Sunday');
        await panel.locator('[data-design-tab=links]').press('Enter');
        await panel.locator('[data-footer-add-page]').selectOption('2');
        await panel.locator('[data-footer-action]').selectOption('2');
        await panel.locator('[data-footer-field=actionLabel]').fill('Reserve a table');
        await panel.locator('[data-footer-add-profile]').press('Enter');
        await panel.getByRole('textbox', {name: 'Profile 1 name'}).fill('Our journal');
        await panel.getByRole('textbox', {name: 'Profile 1 URL'}).fill('https://journal.example/grove');
        await ready();
        assert.equal(await frame.locator('footer a[href]').count(), 0);
        await save();
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const footer = page.locator('footer.sf-spotlight');
        assert.equal(await page.locator('script,[data-design-save]').count(), 0);
        assert.equal(await footer.locator('[href="/contact/"]').count(), 1);
        assert.equal(await footer.locator('[href="tel:+15550101234"]').count(), 1);
        assert.equal(await footer.locator('[href="mailto:hello@grove.example"]').count(), 1);
        assert.equal(await footer.getByText('Our journal').locator('..').getAttribute('href'), 'https://journal.example/grove');
        for (const width of [1200, 768, 320]) {
            await page.setViewportSize({width, height: 820});
            assert.ok(await footer.evaluate(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().right <= innerWidth));
        }
        await footer.getByRole('link', {name: 'Reserve a table'}).press('Enter');
        await page.waitForURL(publicOrigin + '/contact/');
        assert.equal(await footer.locator('h2').textContent(), 'A seat at our table');
        assert.match(await footer.innerText(), /Open Wednesday to Sunday/);
    });

    test('Site footer keeps invalid email and sensitive profile links out of preview and saves', async t => {
        const {page, panel, launch, ready, save, call} = await open(t, 320);
        await launch();
        const bodies = [];
        page.on('request', request => bodies.push(request.postData() || ''));
        const button = panel.locator('[data-design-save]');
        await panel.locator('[data-design-tab=details]').press('Enter');
        const email = panel.locator('[data-footer-detail=business_email]');
        await email.fill('bad-email');
        assert.equal(await email.getAttribute('aria-invalid'), 'true');
        assert.ok(await button.isDisabled());
        await email.fill('info@grove.example');
        await panel.locator('[data-design-tab=links]').press('Enter');
        await panel.locator('[data-footer-add-profile]').press('Enter');
        const url = panel.getByRole('textbox', {name: 'Profile 1 URL'});
        await panel.getByRole('textbox', {name: 'Profile 1 name'}).fill('Journal');
        await url.fill('https://journal.example/?access_token=private-value');
        assert.equal(await url.getAttribute('aria-invalid'), 'true');
        assert.ok(await button.isDisabled());
        await panel.getByRole('button', {name: 'Remove profile 1'}).press('Enter');
        await ready();
        await save();
        assert.ok(bodies.length > 0 && !bodies.some(body => /bad-email|private-value/.test(body)));
        await panel.locator('[data-design-tab=design]').press('Enter');
        await panel.locator('[data-design-layout=original]').press('Enter');
        await ready();
        await save();
        const {design} = JSON.parse((await send(call)).body).snapshot;
        assert.equal(design.layout, 'original');
        assert.equal(design.details.business_email, 'info@grove.example');
    });

    test('Site footer keeps local edits during a conflict and reloads only on request', async t => {
        const {panel, launch, ready, call} = await open(t, 390);
        await launch();
        const saved = JSON.parse((await send(call)).body).snapshot;
        const design = JSON.stringify({...saved.design, layout: 'card', headline: 'Saved elsewhere'});
        assert.equal((await send(call, {...original, operation: 'save', version: saved.version, design})).status, 200);
        const field = panel.locator('[data-footer-field=headline]');
        await field.fill('On this phone');
        await ready();
        await panel.locator('[data-design-save]').press('Enter');
        await panel.locator('[data-design-conflict]').waitFor();
        assert.equal(await field.inputValue(), 'On this phone');
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
        await panel.locator('[data-design-reload]').press('Enter');
        await panel.locator('[data-design-conflict]').waitFor({state: 'hidden'});
        await ready();
        assert.equal(await field.inputValue(), 'Saved elsewhere');
    });

    test('Site footer denies changed actors and invalid writes without disclosing settings or mutating pages', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        const snapshot = JSON.parse((await send(call)).body).snapshot;
        const design = {...snapshot.design, layout: 'columns'};
        const form = {...original, operation: 'save', version: snapshot.version, design: JSON.stringify(design)};
        for (const [status, fields] of [
            [403, {_csrf: ''}], [403, {identity: '2:1:10:20'}], [403, {identity: '1:1:10:21'}],
            [422, {operation: 'publish'}], [422, {version: ''}], [422, {design: '[]'}],
            [422, {design: JSON.stringify({...design, action: '999'})}],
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
}
