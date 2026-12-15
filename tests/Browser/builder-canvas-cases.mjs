import assert from 'node:assert/strict';

export function registerCanvasCases({test, fixture, mount, origin, publicOrigin, base}) {
    const canvas = base + '/canvas';
    const create = origin + base + '/pages/create?design=studio';
    const waitForPreview = dialog => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();

    test('Visual editor refresh is scoped, body-only, bounded and read-only', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        const form = {
            _csrf: 'authoring-release-token', page_id: '1', title: 'Results', accent_color: '#184736',
            block_stack_json: JSON.stringify([{type: 'content', heading: 'Ready to review'}]),
        };
        for (const [status, overrides, extra] of [
            [200, {}], [200, {page_id: '0'}],
            [403, {_csrf: ''}, {query: {_csrf: form._csrf}}], [403, {_csrf: ['invalid']}],
            [404, {page_id: '1x'}], [404, {page_id: '9999'}],
            [422, {block_stack_json: ['{}']}], [422, {accent_color: '#000;'}],
            [422, {title: 'a'.repeat(256)}], [422, {block_stack_json: '[{"type":"unknown"}]'}],
            [413, {block_stack_json: 'x'.repeat(262145)}],
            [404, {}, {control: 'hold'}], [200, {}, {control: 'unhold'}],
            [403, {}, {control: 'revoke_role'}],
        ]) {
            const state = await call({path: canvas, method: 'POST', form: {...form, ...overrides}, ...extra});
            assert.equal(state.status, status);
            assert.match(state.headers['Cache-Control'], /private.*no-store/);
            assert.match(state.headers['Content-Type'], /application\/json/);
            assert.equal(state.headers['X-Content-Type-Options'], 'nosniff');
            const data = JSON.parse(state.body);
            if (status === 200) assert.match(data.html, /Ready to review/);
            else assert.equal('html' in data, false);
            for (const key of ['pages', 'audits', 'revision', 'releaseCount', 'selectedId']) {
                assert.deepEqual(state[key], before[key], key);
            }
        }
    });

    for (const width of [320, 1440]) test('Visual editor picks, rearranges and saves the displayed design at ' + width, async t => {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width === 320});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(create);
        await page.locator('[data-canvas-open]').press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Visual editor'});
        const button = name => dialog.getByRole('button', {name, exact: true});
        await waitForPreview(dialog);
        const frame = dialog.frameLocator('iframe:visible');
        const first = frame.locator('[data-canvas-block="0"]');
        assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await frame.locator('a[href], form[action], script').count(), 0);
        const viewport = () => frame.locator('html').evaluate(el => {
            const width = el.ownerDocument.defaultView.innerWidth;
            return {width, overflow: el.scrollWidth > width};
        });
        if (width === 1440) assert.deepEqual(await viewport(), {width: 1200, overflow: false});
        await button('Fit').press('Enter');
        const fit = await viewport();
        for (const [device, size] of [['Phone', 390], ['Tablet', 768], ['Desktop', 1200], ['Fit', fit.width]]) {
            await button(device).press('Enter');
            assert.deepEqual(await viewport(), {width: size, overflow: false});
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
        }
        const inspector = dialog.getByRole('complementary', {name: 'Block settings'});
        await inspector.waitFor();
        for (const [part, selector] of [
            ['.lead', '.studio-subheading-field input'], ['.content-copy', '.studio-body-field textarea'],
            ['h1', '.studio-heading-field input'],
        ]) {
            await first.locator(part).first().click();
            const input = frame.locator('[data-canvas-text]');
            assert.equal(await input.inputValue(), await inspector.locator(selector).inputValue(), part);
            await input.press('Escape');
            assert.ok(await inspector.isVisible());
        }
        for (const [part, selector] of [['a.button', '.studio-link-field input'], ['img', '.studio-media-controls summary']]) {
            await first.locator(part).first().click();
            assert.ok(await page.evaluate(selector => document.activeElement.matches(selector), selector), part);
        }
        assert.equal(page.url(), create);
        const heading = 'Sunlit rooms & custom furniture';
        await dialog.locator('.studio-heading-field input').fill(heading);
        await waitForPreview(dialog);
        assert.equal(await first.locator('h1').innerText(), heading);
        await dialog.locator('#visual-section').selectOption('1');
        await button('Move selected block up').press('Enter');
        await waitForPreview(dialog);
        const order = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.equal((await order())[1].heading, heading);
        await button('Undo block change').press('Enter');
        await waitForPreview(dialog);
        assert.equal((await order())[0].heading, heading);
        await button('Back to page editor').press('Enter');
        await dialog.waitFor({state: 'hidden'});
        assert.equal(await page.locator('.studio-card .studio-heading-field input').first().inputValue(), heading);
        const untouched = await call({path: base});
        assert.deepEqual(untouched.pages, []);
        assert.equal(untouched.audits, before.audits);
        assert.ok(requests.filter(r => r.method === 'POST').every(r => r.path === canvas));

        await page.locator('[data-canvas-open]').press('Enter');
        await waitForPreview(dialog);
        await button('Create page').press('Enter');
        await page.waitForURL(/\/builder\/pages\/[0-9]+#design-1$/);
        const saves = requests.filter(r => r.method === 'POST' && r.path !== canvas);
        assert.equal(saves.length, 1);
        assert.equal(saves[0].result.status, 302);
        assert.equal(saves[0].result.selectedId, null);
        await page.goto(page.url().split('#')[0] + '/preview');
        await page.getByRole('heading', {name: heading}).waitFor();
        assert.equal(await page.locator('[data-canvas-block]').count(), 0);
        if (width === 1440) {
            await page.goto(origin + base + '/releases');
            await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
            await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
            await page.getByRole('status').waitFor();
            await page.goto(publicOrigin + '/');
            await page.getByRole('heading', {name: heading}).waitFor();
            assert.equal(await page.locator('[data-canvas-block]').count(), 0);
            assert.equal(await page.locator('form[action]').count(), 1);
        }
        assert.deepEqual(unexpected, []);
        assert.deepEqual(errors, []);
    });

    test('Visual editor targets the exact subitem even when earlier incomplete rows are omitted', async t => {
        const call = fixture(t);
        const before = await call({path: base + '/pages/1'});
        const stack = [
            {type: 'cards', heading: 'Design services', items: [
                {heading: 'Research'}, {heading: 'Planning', body: 'Review the scale'},
                {heading: 'Lighting', body: 'Choose a finish', button: {label: 'See materials', url: '/contact'},
                    image_url: '/uploads/service-10/sample.png'},
            ]},
            {type: 'faq', entries: [{}, {question: 'Where?', answer: 'Brooklyn'}]},
            {type: 'pricing', plans: [{heading: 'Unfinished'}, {heading: 'Visit', price: '$85', features: ['Samples']}]},
            {type: 'facts', facts: [{}, {value: '4', label: 'Offices'}]},
            {type: 'testimonials', quotes: [{}, {quote: 'Thank you', name: 'Robin', role: 'Client'}]},
            {type: 'process', steps: [{}, {heading: 'Sketch', body: 'Start with a pencil.'}]},
            {type: 'content', heading: 'Sample image'},
            {type: 'gallery', heading: 'Materials', items: ['/uploads/service-10/sample.png']},
        ];
        const saved = await call({path: base + '/pages/1', method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Studio', slug: '/', is_homepage: '1', content_mode: 'blocks',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            block_stack_json: JSON.stringify(stack),
        }});
        assert.equal(saved.status, 302);
        const {context, unexpected} = await mount(t, call, {width: 1200, js: true});
        const page = await context.newPage();
        await page.goto(origin + base + '/pages/1');
        await page.locator('[data-canvas-open]').press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Visual editor'});
        await waitForPreview(dialog);
        const frame = dialog.frameLocator('iframe:visible');
        assert.equal(await frame.locator('.builder-cards .builder-entry').count(), 2);
        assert.equal(await frame.locator('.builder-cards img').getAttribute('alt'), '', 'Explicitly decorative card');
        assert.equal(await frame.locator('.gallery-card img').getAttribute('alt'), 'Private library metadata');
        await dialog.locator('#visual-section').selectOption('6');
        const image = dialog.locator('.studio-media-controls');
        await image.locator('summary').press('Enter');
        await image.getByLabel('Image URL', {exact: true}).fill('https://other.example.invalid/photo.jpg');
        await waitForPreview(dialog);
        await image.locator('summary').press('Enter');
        await frame.getByText('External image hidden in this preview').click({timeout: 4000});
        assert.ok(await dialog.locator('.studio-media-controls').evaluate(el => el.open));
        assert.deepEqual(unexpected, []);
        await image.getByLabel('Image URL', {exact: true}).fill('');
        await waitForPreview(dialog);
        for (const [selector, value] of [
            ['.builder-cards h3', 'Lighting'], ['.builder-cards .content-copy', 'Choose a finish'],
            ['.builder-entry-action', 'See materials'], ['.builder-faq summary', 'Where?'],
            ['.builder-faq .content-copy', 'Brooklyn'], ['.builder-price-features li', 'Samples'],
            ['.builder-fact-list span', 'Offices'], ['figcaption span', 'Client'],
            ['.builder-process .content-copy', 'Start with a pencil.'], ['.builder-price-value', '$85'],
        ]) {
            await frame.locator(selector).last().click({timeout: 4000});
            assert.equal(await page.evaluate(() => document.activeElement.value), value, selector);
        }
        await dialog.locator('[data-entry-property=price]:focus').fill('$90');
        await waitForPreview(dialog);
        assert.equal(await frame.locator('.builder-price-value').innerText(), '$90');
        assert.equal((await call({path: base})).audits, saved.audits);
        const response = page.waitForResponse(request => request.url() === origin + base + '/pages/1' && request.request().method() === 'POST');
        await dialog.getByRole('button', {name: 'Save draft'}).press('Enter');
        assert.equal((await response).status(), 200);
        await dialog.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.ok(await dialog.isVisible(), 'Saving a draft keeps the selected block open');
        assert.equal(await dialog.locator('[data-entry-property=price]').last().inputValue(), '$90');
        const state = await call({path: base + '/pages/1/preview'});
        assert.equal(state.selectedId, null);
        assert.ok(state.body.includes('$90'));
        assert.ok(!state.body.includes('data-canvas-entry'));
        assert.deepEqual(unexpected, []);
    });

    test('Visual editor retries a failed render, keeps unsaved edits and returns to the shared picker', async t => {
        const call = fixture(t);
        const {context, unexpected, requests} = await mount(t, call, {width: 768, js: true});
        const page = await context.newPage();
        await page.goto(create);
        const open = page.locator('[data-canvas-open]');
        await open.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Visual editor'});
        await waitForPreview(dialog);
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await page.setViewportSize({width: 320, height: 568});
        for (const selector of ['.visual-top', '.visual-devices', '.visual-arrange', '.visual-inspector']) {
            assert.ok(await dialog.locator(selector).evaluate(el => el.scrollWidth <= el.clientWidth + 1), selector);
        }
        const back = await dialog.locator('[data-canvas-done]').boundingBox();
        const undo = await dialog.locator('[data-canvas-undo]').boundingBox();
        assert.ok(back.x + back.width <= undo.x);
        await page.route(origin + canvas, route => route.abort(), {times: 1});
        const heading = 'Still here';
        await dialog.locator('.studio-heading-field input').fill(heading);
        const retry = dialog.getByRole('button', {name: 'Try again'});
        await retry.waitFor();
        assert.equal(await dialog.locator('iframe').count(), 0);
        assert.equal(await dialog.locator('.studio-heading-field input').inputValue(), heading);
        await retry.press('Enter');
        await waitForPreview(dialog);
        await dialog.frameLocator('iframe').getByRole('heading', {name: heading}).waitFor();
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.equal(await page.locator('.studio-card .studio-heading-field input').first().inputValue(), heading);
        await open.press('Enter');
        await dialog.locator('[data-canvas-add]').press('Enter');
        assert.equal(await dialog.locator('[data-place=after]').getAttribute('aria-pressed'), 'true');
        await page.locator('[data-palette-search]').waitFor();
        assert.equal(JSON.parse(await page.locator('[data-stack-input]').inputValue())[0].heading, heading);
        assert.ok(requests.filter(r => r.method === 'POST').every(r => r.path === canvas));
        assert.deepEqual(unexpected, []);
    });
}
