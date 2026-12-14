import assert from 'node:assert/strict';

export function registerDesignCases({test, fixture, mount, origin, publicOrigin, base}) {
    const create = base + '/pages/create';
    const widths = [320, 768, 1200];

    test('One-page designs reject invalid and competing sources without writes', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        for (const query of [
            {design: 'studio', copy_page_id: '1'},
            {design: 'stay', template_page_id: '2'},
            {design: ['studio']}, {design: 'missing'}, {design_preview: '1'},
            {design: 'supper', design_preview: ['1']},
            {template_page_id: '1', design: 'studio', design_preview: '1'},
            {template_page_id: '1', copy_page_id: '2', design_preview: '1'},
            ...['0', '01', '7x', ['7'], '1234567890123456789012', '9999'].map(id =>
                ({template_page_id: id, design_preview: '1'})),
        ]) {
            const result = await call({path: create, query});
            assert.equal(result.status, 404);
            assert.match(result.headers['Cache-Control'], /no-store/);
            assert.deepEqual(result.pages, before.pages);
            assert.equal(result.audits, before.audits);
            assert.equal(result.releaseCount, before.releaseCount);
        }
        const preview = await call({path: create, query: {design: 'studio', design_preview: '1'}});
        assert.equal(preview.status, 200);
        assert.match(preview.headers['Content-Security-Policy'], /form-action 'none'/);
        assert.equal(preview.headers['X-Robots-Tag'], 'noindex');
        assert.deepEqual(preview.pages, before.pages);
    });

    test('One-page designs retain direct preview and editing without scripts', async t => {
        const call = fixture(t);
        const {context, unexpected, requests} = await mount(t, call, {width: 320, js: false});
        const page = await context.newPage();
        await page.goto(origin + base);
        const shelf = page.locator('.page-designs');
        await shelf.locator('summary').press('Enter');
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        for (const width of [320, 340, 390]) {
            await page.setViewportSize({width, height: 850});
            assert.ok(await shelf.locator('article').evaluateAll(cards =>
                cards.every(card => card.scrollWidth <= card.clientWidth)));
        }
        const card = shelf.locator('[data-page-design="stay"]');
        const popup = context.waitForEvent('page');
        await card.locator('.design-preview').press('Enter');
        const sample = await popup;
        await sample.getByRole('heading', {name: 'Wake up in the woods.'}).waitFor();
        assert.equal(await sample.locator('form').count(), 0);
        await sample.close();
        await card.locator('[data-use-design]').press('Enter');
        await page.locator('#builder-page-title').waitFor();
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/stay');
        assert.equal(await page.locator('#is_homepage').isChecked(), false);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.deepEqual(requests.filter(r => r.method !== 'GET'), []);
        assert.deepEqual(unexpected, []);
    });

    test('One-page designs navigate by keyboard, edit and ship the reviewed page', {timeout: 90000}, async t => {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width: 1200, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(12000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + base);
        const gallery = page.locator('.page-designs');
        assert.equal(await gallery.evaluate(el => el.open), true);
        await gallery.locator('summary').press('Enter');
        assert.equal(await gallery.evaluate(el => el.open), false);
        await page.getByRole('link', {name: 'Preview designs', exact: true}).press('Enter');
        assert.equal(await gallery.evaluate(el => el.open), true);
        const designs = gallery.locator('[data-page-design]');
        const keys = ['supper', 'stay', 'studio', 'workshop', 'advisory', 'gather', 'rooms', 'materials', 'office-hours', 'residency'];
        assert.deepEqual(await designs.evaluateAll(nodes => nodes.map(node => node.dataset.pageDesign)), keys);
        assert.deepEqual(requests.filter(r => r.path === create), []);
        const open = designs.first().locator('.design-preview');
        await open.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Design preview'});
        const frame = dialog.frameLocator('iframe');
        for (let i = 0; i < keys.length; ++i) {
            const item = designs.nth(i);
            if (i) await dialog.getByRole('button', {name: 'Next page'}).press('Enter');
            await dialog.locator('iframe').waitFor();
            assert.equal(await dialog.locator('[data-edit-preview]').getAttribute('href'),
                await item.locator('[data-use-design]').evaluate(link => link.href));
            assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.locator('form').count(), 0);
            assert.equal(await frame.locator('main [data-builder-block]').count() >= 4, true);
            assert.equal(await frame.locator('main img').count(), 2);
            for (const width of widths) {
                await page.setViewportSize({width, height: 850});
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                assert.equal(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth), true);
                assert.equal(await frame.locator('html').evaluate(el => el.scrollWidth <= el.clientWidth), true);
            }
        }
        await dialog.getByRole('button', {name: 'Phone width'}).press('Enter');
        assert.equal((await dialog.locator('iframe').boundingBox()).width, 390);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.equal(await open.evaluate(el => el === document.activeElement), true);
        await gallery.getByRole('link', {name: 'Preview Inside the studio'}).press('Enter');
        await frame.getByRole('heading', {name: 'Rooms with a point of view.'}).waitFor();
        await dialog.getByRole('link', {name: 'Use design'}).press('Enter');
        await page.locator('#builder-editor-form').waitFor();
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/');
        assert.equal(await page.locator('#is_homepage').isChecked(), true);
        assert.equal(await page.locator('#page-accent').inputValue(), '#315842');
        const editor = page.locator('dialog.visual-editor[open]');
        await editor.frameLocator('[data-canvas-preview] iframe:visible').getByRole('heading', {name: 'Rooms with a point of view.'}).waitFor();
        await editor.locator('[data-canvas-done]').press('Enter');
        await editor.waitFor({state: 'hidden'});
        const first = page.locator('.studio-card').first();
        if (!await first.evaluate(el => el.open)) await first.locator(':scope > summary').press('Enter');
        const heading = 'Bespoke rooms and lighting';
        await first.getByLabel('Heading', {exact: true}).fill(heading);
        const untouched = await call({path: base});
        assert.deepEqual(untouched.pages, []);
        assert.equal(untouched.audits, before.audits);
        assert.deepEqual(requests.filter(r => r.method !== 'GET').map(r => r.path), [base + '/canvas']);

        await page.locator('#builder-save-button').press('Enter');
        await page.waitForURL(/\/builder\/pages\/[0-9]+$/);
        const saved = requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        assert.equal(saved.length, 1);
        assert.equal(saved[0].result.status, 302);
        assert.equal(saved[0].result.headers.Location, new URL(page.url()).pathname);
        assert.equal(saved[0].result.selectedId, null);

        await page.goto(page.url() + '/preview');
        await page.getByRole('heading', {name: heading}).waitFor();
        assert.equal(await page.locator('form').count(), 0);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        const release = await call({path: base + '/releases'});
        assert.equal(release.releaseCount, 1);
        assert.ok(release.selectedId);
        await page.goto(publicOrigin + '/');
        await page.getByRole('heading', {name: heading}).waitFor();
        for (const width of widths) {
            await page.setViewportSize({width, height: 850});
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        }
        await page.locator('a[href="#contact"]').press('Enter');
        assert.equal(new URL(page.url()).hash, '#contact');
        assert.match(await page.locator('#contact form').getAttribute('action'), /^https:\/\/platform\.example\.test\/forms\/submit\/20\/\d+$/);
        assert.equal(await page.locator('main img').count(), 2);
        for (const image of await page.locator('main img').all()) {
            assert.match(await image.getAttribute('src'), /^\/media\/[a-f0-9]{64}\.webp$/);
            await image.evaluate(el => el.decode());
        }
        assert.deepEqual(unexpected, []);
        assert.deepEqual(errors, []);
    });
}
