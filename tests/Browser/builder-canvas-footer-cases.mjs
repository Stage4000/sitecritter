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

    async function footerLinks(t, width = 1440) {
        const view = await open(t, width, '1');
        const {call, launch, panel} = view;
        const titles = ['Cabins', 'Book a stay', 'Trail guide', 'Gallery', 'Directions', 'Events', 'Rooms', 'Dining', 'Rates'];
        for (const [i, title] of titles.entries()) {
            const created = await call({method: 'POST', path: base + '/pages', form: {
                _csrf: original._csrf, title, slug: '/visit-' + (i + 3), content_mode: 'blocks',
                block_stack_json: JSON.stringify([
                    {type: 'hero', heading: title, body: 'Escape to the coast.'},
                    {type: 'content', heading: 'Plan your visit', body: 'The lodge is open from May to September.'},
                ]),
            }});
            assert.equal(created.status, 302);
        }
        await launch();
        await panel.locator('[data-design-tab=links]').press('Enter');
        const chooser = panel.locator('.footer-chooser[open]');
        const box = id => chooser.locator('[value="' + id + '"]');
        const choose = panel.locator('[data-footer-choose]');
        const label = title => panel.getByRole('textbox', {name: 'Link text for ' + title, exact: true});
        return {...view, chooser, box, choose, label};
    }

    test('Site footer selects multiple pages in order and keeps labels across search, comparison and checked release', async t => {
        const {page, panel, frame, call, ready, save, chooser, box, choose, label} = await footerLinks(t);
        const before = await call({path: base});
        const search = chooser.getByRole('searchbox', {name: 'Find footer pages'});
        const apply = chooser.getByRole('button', {name: 'Update links'});
        await panel.locator('[data-footer-add-page]').selectOption('2');
        await label('Contact').fill('Ask about dates');
        await choose.press('Enter');
        assert.ok(await search.evaluate(el => el === document.activeElement));
        await search.fill('dates');
        assert.equal(await chooser.locator('label:visible').count(), 1);
        assert.ok(await box(2).isChecked());
        await search.fill('gallery');
        await search.press('Enter');
        assert.ok(await box(6).evaluate(el => el === document.activeElement));
        await box(6).press('Space');
        await search.fill('/VISIT-3');
        await search.press('Enter');
        await page.keyboard.press('Space');
        await search.fill('');
        await chooser.getByRole('button', {name: 'Selected only'}).press('Enter');
        assert.deepEqual(await chooser.locator('label:visible strong').allTextContents(), ['Contact', 'Gallery', 'Cabins']);
        assert.deepEqual(await chooser.locator('.footer-choice-number:visible').allTextContents(), ['1', '2', '3']);
        await apply.press('Enter');
        assert.ok(await choose.evaluate(el => el === document.activeElement));
        await ready();
        const labels = ['Ask about dates', 'Gallery', 'Cabins'];
        assert.deepEqual(await frame.locator('.sf-pages a').allTextContents(), labels);
        assert.equal(await frame.locator('a[href],form,script').count(), 0);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.equal(await frame.locator('.sf-pages').count(), 0);
        await panel.locator('[data-design-compare]').press('Enter');
        await ready();
        assert.equal((await call({path: base})).audits, before.audits);
        await save();
        const after = await call({path: base});
        assert.equal(after.audits, before.audits + 1);
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.selectedId, null);
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/visit-3/');
        const output = page.locator('footer .sf-pages a');
        assert.deepEqual(await output.allTextContents(), labels);
        assert.deepEqual(await output.evaluateAll(nodes => nodes.map(a => a.getAttribute('href'))),
            ['/contact/', '/visit-6/', '/visit-3/']);
        assert.equal(await page.locator('.footer-chooser, [data-footer-choose]').count(), 0);
    });

    test('Site footer ties button text to each destination and skips its saved place when links move', async t => {
        const {panel, frame, ready, label, choose, chooser, box, save} = await footerLinks(t);
        const action = panel.locator('[data-footer-action]');
        const text = panel.locator('[data-footer-field=actionLabel]');
        const held = panel.locator('[data-footer-reserved]');
        await choose.press('Enter');
        for (const id of [3, 4, 5]) await box(id).check();
        await chooser.locator('[data-footer-apply]').click();
        await label('Book a stay').fill('Stay with us');
        await panel.getByRole('button', {name: 'Use Book a stay as button'}).press('Enter');
        assert.ok(await text.evaluate(el => el === document.activeElement));
        assert.equal(await text.inputValue(), 'Stay with us');
        assert.match(await held.innerText(), /Stay with us/);
        assert.equal(await label('Book a stay').count(), 0);
        await text.fill('Reserve a cabin');
        await action.selectOption('2');
        assert.equal(await text.inputValue(), '');
        assert.equal(await text.getAttribute('placeholder'), 'Contact');
        await text.fill('Get in touch');
        await action.selectOption('4');
        assert.equal(await text.inputValue(), 'Reserve a cabin');
        await label('Cabins').press('Alt+ArrowDown');
        await ready();
        assert.deepEqual(await frame.locator('.sf-pages a').allTextContents(), ['Trail guide', 'Cabins']);
        assert.equal(await frame.locator('.sf-action span').textContent(), 'Reserve a cabin');
        await held.getByText('Return to links').press('Enter');
        assert.ok(await label('Book a stay').evaluate(el => el === document.activeElement));
        await ready();
        assert.deepEqual(await frame.locator('.sf-pages a').allTextContents(), ['Trail guide', 'Stay with us', 'Cabins']);
        await action.selectOption('4');
        await choose.press('Enter');
        assert.equal(await box(4).count(), 0);
        for (const id of [2, 6, 7, 8, 9]) await box(id).check();
        assert.ok(await box(1).isDisabled());
        assert.equal(await chooser.locator('[data-footer-tally]').innerText(), '8 of 8 slots used');
        await chooser.locator('[data-footer-apply]').press('Enter');
        assert.ok(await panel.locator('[data-footer-add-page]').isDisabled());
        await held.getByText('Free link slot').press('Enter');
        assert.ok(await panel.locator('[data-footer-add-page]').isEnabled());
        assert.equal(await action.inputValue(), '4');
        await ready();
        await save();
        assert.equal(await frame.locator('.sf-pages a').count(), 7);
        assert.equal(await frame.locator('.sf-action span').textContent(), 'Reserve a cabin');
        assert.ok(await held.isHidden());
    });

    test('Site footer page chooser cancels without writing and fits a narrow phone and enlarged text', async t => {
        const {page, panel, call, choose, chooser, box} = await footerLinks(t, 390);
        const before = await call({path: base});
        await choose.press('Enter');
        await box(2).press('Space');
        await box(2).press('Control+s');
        await box(2).press('Escape');
        assert.ok(await choose.evaluate(el => el === document.activeElement));
        assert.equal(await panel.locator('[data-footer-items] li').count(), 0);
        await choose.press('Enter');
        assert.ok(!await box(2).isChecked());
        await chooser.locator('[data-footer-search]').fill('no matching page');
        await chooser.getByText('No pages match.').waitFor();
        await chooser.getByText('Show all pages').press('Enter');
        await box(3).press('Space');
        const apply = chooser.locator('[data-footer-apply]');
        for (const [width, height, zoom] of [[1200, 820, 100], [768, 1024, 100], [640, 320, 100], [320, 568, 100],
            [1200, 800, 200], [320, 568, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', zoom);
            await box(11).focus();
            await apply.focus();
            assert.deepEqual(await chooser.evaluate(el => [el, ...el.querySelectorAll('.footer-chooser-body, label, button, header')]
                .filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1).map(n => n.className || n.textContent)),
                [], width + ' at ' + zoom + '%');
            assert.ok(await apply.evaluate(el => {
                const bounds = el.getBoundingClientRect();
                return bounds.bottom <= innerHeight + 1 && bounds.top >= 0;
            }));
        }
        await apply.press('Escape');
        assert.equal((await call({path: base})).audits, before.audits);
        assert.ok(await panel.locator('[data-design-save]').isDisabled());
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
