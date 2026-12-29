import assert from 'node:assert/strict';

export function registerInsidePagesCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function fit(page, root) {
        const width = page.viewportSize().width;
        assert.deepEqual(await root.evaluate((el, max) => {
            const bounds = el.getBoundingClientRect();
            return [bounds.left >= -1, bounds.right <= max + 1, el.scrollWidth <= el.clientWidth + 1];
        }, width), [true, true, true]);
    }

    async function editHeading(editor, value) {
        const host = editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible');
        await host.waitFor();
        assert.equal(await host.getAttribute('sandbox'), 'allow-same-origin');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const controls = editor.getByRole('group', {name: 'Block preview controls'});
        // In engines that suppress parent listeners in a scriptless frame, the editor
        // explicitly directs the author to settings. Exercise that path only there.
        if (await controls.isVisible()) {
            assert.equal(await host.getAttribute('title'), 'Block preview');
            assert.match(await editor.locator('[data-canvas-status]').textContent(), /Preview only/);
            await controls.getByRole('button', {name: /Edit Hero in settings/}).press('Enter');
            const field = editor.locator('.studio-heading-field input');
            assert.ok(await field.evaluate(el => el === document.activeElement));
            await field.fill(value);
        } else {
            await frame.locator('h1').click();
            const input = frame.locator('[data-canvas-text]');
            await input.fill(value);
            await input.press('Enter');
        }
        await frame.getByRole('heading', {name: value, exact: true, level: 1}).waitFor();
        await host.waitFor();
    }

    test('Inside pages offer native previews, keep the original Contact page and reject mixed sources', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: false});
        const page = await context.newPage();
        page.setDefaultTimeout(7500);
        await page.goto(origin + base);
        const shelf = page.locator('.inside-pages');
        await shelf.locator('summary').press('Space');
        const starts = shelf.getByRole('link', {name: /^Start /});
        assert.deepEqual(await starts.allTextContents(), ['Start About', 'Start Services', 'Start Project', 'Start Contact']);
        for (const size of [100, 200]) {
            await page.evaluate(size => document.documentElement.style.fontSize = size + '%', size);
            await fit(page, shelf);
            for (const action of await starts.all()) {
                await fit(page, action);
                assert.ok((await action.boundingBox()).height >= 44);
            }
        }
        for (const [index, title] of ['About', 'Services', 'Project', 'Contact'].entries()) {
            const key = 'inside-' + title.toLowerCase();
            const url = base + '/pages/create?design=' + key;
            assert.equal(await starts.nth(index).getAttribute('href'), url + '#design');
            const preview = shelf.getByRole('link', {name: 'Preview ' + title + ' in a new tab'});
            assert.equal(await preview.getAttribute('href'), url + '&design_preview=1');
            const [tab] = await Promise.all([context.waitForEvent('page'), preview.press('Enter')]);
            await tab.waitForURL(origin + url + '&design_preview=1');
            await tab.getByText('Sending is off in preview.', {exact: true}).waitFor();
            assert.equal(await tab.locator('h1').count(), 1);
            assert.equal(await tab.locator('form,script').count(), 0);
            for (const width of [320, 768, 1200]) {
                await tab.setViewportSize({width, height: 860});
                for (const size of [100, 200]) {
                    await tab.evaluate(size => document.documentElement.style.fontSize = size + '%', size);
                    await fit(tab, tab.locator('html'));
                    for (const section of await tab.locator('[data-builder-block]').all()) await fit(tab, section);
                }
            }
            await tab.close();
        }
        await starts.last().press('Enter');
        await page.waitForURL(origin + base + '/pages/create?design=inside-contact#design');
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/contact-2');
        assert.equal(await page.locator('#builder-page-title').inputValue(), 'Project inquiry');
        assert.equal(requests.filter(r => r.method === 'POST').length, 0);
        assert.deepEqual(unexpected, []);
        for (const extra of [{copy_page_id: '1'}, {template_page_id: '2'}, {design_style: 'ink'},
            {design_sections: 'flowers.hero,flowers.form'}, {design: ['inside-about']}]) {
            const result = await call({path: base + '/pages/create', query: {design: 'inside-about', design_preview: '1', ...extra}});
            assert.equal(result.status, 404);
            assert.equal(result.headers['Cache-Control'], 'private, no-store');
            assert.match(result.headers['Content-Security-Policy'], /form-action 'none'/);
        }
        assert.equal((await call({path: base})).audits, before.audits);
        await call({path: base, control: 'empty_pages'});
        await page.goto(origin + base);
        assert.equal(await page.locator('.inside-pages').count(), 0);
    });

    test('Inside pages preserve pending edits and carry an edited service from the Pages drawer to a private inquiry', async t => {
        const call = fixture(t);
        const {context, unexpected} = await mount(t, call, {width: 1440, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        await page.goto(origin + base + '/pages/1#design');
        const editor = page.locator('.visual-editor[open]');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const heading = frame.locator('h1');
        await ready();
        const original = await heading.textContent();
        await editHeading(editor, 'My unfinished homepage');
        await editor.locator('[data-canvas-pages]:visible').press('Enter');
        const shelf = editor.locator('#visual-pages .inside-pages');
        const start = shelf.getByRole('link', {name: 'Start Services'});
        await shelf.locator('summary').press('Enter');
        assert.equal(await start.getAttribute('target'), '_blank');
        assert.equal(await start.getAttribute('aria-describedby'), 'visual-pages-note');
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 840});
            await start.focus();
            await fit(page, shelf);
            await fit(page, start);
        }
        const [draft] = await Promise.all([context.waitForEvent('page'), start.press('Enter')]);
        draft.setDefaultTimeout(8000);
        await draft.waitForURL(origin + base + '/pages/create?design=inside-services#design');
        assert.equal(await draft.evaluate(() => window.opener), null);
        await editor.locator('[data-close-pages]').press('Enter');
        assert.equal(await heading.textContent(), 'My unfinished homepage');
        const studio = draft.locator('.visual-editor[open]');
        const canvas = studio.frameLocator('[data-canvas-preview] iframe:visible');
        const title = 'A garden for all seasons';
        const rendered = text => canvas.getByRole('heading', {level: 1, name: text, exact: true}).waitFor();
        const sample = 'From a single bed to a whole garden.';
        await rendered(sample);
        await editHeading(studio, title);
        await studio.locator('[data-canvas-undo]').press('Enter');
        await rendered(sample);
        await studio.locator('[data-canvas-redo]').press('Enter');
        await rendered(title);
        await studio.locator('[data-canvas-save]').press('Enter');
        await draft.waitForURL(/\/builder\/pages\/3#design/);
        await draft.reload();
        await rendered(title);
        const layouts = await canvas.locator('[data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout));
        assert.equal(layouts.length, 4);
        assert.equal((await call({path: base})).selectedId, null);
        await draft.goto(origin + base + '/releases');
        await draft.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await draft.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        assert.match(await draft.getByRole('status').innerText(), /Checked release selected/);
        const plain = await mount(t, call, {width: 320, js: false});
        const visitor = await plain.context.newPage();
        visitor.setDefaultTimeout(8000);
        await visitor.goto(publicOrigin + '/');
        assert.equal(await visitor.locator('h1').textContent(), original);
        await visitor.locator('header summary').press('Enter');
        await visitor.getByRole('link', {name: 'Services', exact: true}).press('Enter');
        await visitor.waitForURL(publicOrigin + '/services/');
        assert.equal(await visitor.locator('h1').textContent(), title);
        assert.deepEqual(await visitor.locator('[data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout)), layouts);
        await visitor.getByRole('link', {name: 'Describe your project'}).press('Enter');
        await visitor.waitForURL(/\/services\/#contact$/);
        const live = visitor.locator('#contact');
        await live.locator('[name=name]').fill('River Reed');
        await live.locator('[name=email]').fill('river@example.test');
        await live.getByRole('radio', {name: 'A planting plan', exact: true}).press('Space');
        await live.locator('[name=message]').fill('A shaded balcony for herbs.');
        await live.getByRole('button', {name: 'Send inquiry'}).press('Enter');
        await visitor.waitForURL(origin + '/forms/submit/20/3');
        await visitor.getByText('Thank you. Your inquiry has been submitted.', {exact: true}).waitFor();
        await draft.goto(origin + '/services/10/forms');
        const receipt = draft.getByRole('link', {name: /River Reed.*Read message/});
        assert.equal(await receipt.count(), 1);
        assert.ok(!(await draft.locator('body').innerText()).includes('A planting plan'));
        await receipt.press('Enter');
        assert.equal(await draft.locator('.message-choice dd').textContent(), 'A planting plan');
        assert.ok((await draft.locator('body').innerText()).includes('A shaded balcony for herbs.'));
        assert.deepEqual(plain.unexpected, []);
        assert.deepEqual(unexpected, []);
    });
}
