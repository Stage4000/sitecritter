import assert from 'node:assert/strict';

export function registerCanvasContactCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function setup(t, width = 1440, blank = false) {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 600});
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + base + '/pages/create' + (blank ? '' : '?design=gather') + '#design');
        const dialog = page.locator('.visual-editor[open]');
        const panel = dialog.locator('.visual-inspector');
        const frame = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        const section = frame.locator('section#contact');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const field = key => panel.locator('[data-contact-slot=' + key + '] :is(input, textarea)');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        if (!blank) {
            await ready();
            await section.locator('.contact-emblem').click();
        }
        return {page, call, dialog, panel, section, ready, field, stack, writes};
    }

    for (const [width, name, layout] of [
        [320, 'Project enquiry studio', 'studio'],
        [768, 'Private event request', 'ticket'],
        [1200, 'Editorial correspondence', 'letter'],
    ]) {
        test('Contact studio inserts ' + name + ' from the shared block library by keyboard', async t => {
            const {page, dialog, section, ready, stack, writes} = await setup(t, width, true);
            await dialog.getByRole('button', {name: 'Add a block', exact: true}).press('Enter');
            const tray = dialog.locator('.visual-library');
            const search = tray.getByRole('searchbox', {name: 'Search blocks'});
            await search.fill(name);
            await search.press('ArrowDown');
            const choice = tray.locator('[data-insert=form]:focus');
            assert.equal(await choice.locator('strong').textContent(), name);
            assert.match(await choice.locator('.studio-layout-sheet').getAttribute('src'), /^\/assets\/builder-demos\/block-layouts-\d+\.webp/);
            await page.keyboard.press('Enter');
            await ready();
            const id = 'section-form-contact-' + layout;
            assert.equal(await section.getAttribute('data-layout'), id);
            const inserted = await stack();
            assert.equal(inserted.length, 1);
            assert.equal(inserted[0].style.layout, id);
            assert.equal(await section.locator('small').textContent(), inserted[0].message_hint);
            assert.equal(await section.locator('form').count(), 0);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            assert.deepEqual(writes(), []);
        });
    }

    test('Contact studio keeps the question and inline introduction through layout changes and undo', async t => {
        const {page, dialog, panel, section, ready, field, stack, writes} = await setup(t);
        const intro = 'Where would you like to sit?';
        await section.locator('.content-copy').click();
        const edit = section.locator('[data-canvas-text]');
        await edit.fill(intro);
        await edit.blur();
        await ready();
        assert.equal((await stack()).at(-1).intro, intro);
        // Inert controls cannot receive a Playwright click. Use the actual
        // painted bounds to exercise pointer routing through the preview.
        const target = async (selector, key) => {
            const element = section.locator(selector);
            await element.scrollIntoViewIfNeeded();
            const box = await element.boundingBox();
            assert.ok(box);
            await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
            assert.ok(await field(key).evaluate(el => el === document.activeElement), key);
        };
        await target('textarea', 'message_label');
        await field('message_label').fill('Tell us about the occasion');
        await ready();
        await target('small', 'message_hint');
        await field('message_hint').fill('Include a date and the size of the group.');
        await ready();
        await field('phone').check();
        await ready();
        await target('[name=phone]', 'phone');
        assert.equal(await panel.locator('[data-contact-count]').innerText(), '4 fields');
        await target('button', 'submit');
        const original = await stack();
        await panel.locator('[data-panel=design]').press('Enter');
        for (const name of ['studio', 'letter']) {
            const id = 'section-form-contact-' + name;
            await panel.locator('[data-contact-choice=' + id + ']').press('Enter');
            await ready();
            assert.equal(await section.getAttribute('data-layout'), id);
            assert.equal(await section.locator('#contact-message-label').textContent(), 'Tell us about the occasion');
            assert.equal(await section.locator('small').textContent(), 'Include a date and the size of the group.');
        }
        for (let i = 0; i < 2; i++) {
            await dialog.locator('[data-canvas-undo]').press('Enter');
            await ready();
        }
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Contact studio previews the real confirmation as plain text and delivers one message after release', async t => {
        const {page, call, dialog, panel, section, ready, field, writes} = await setup(t);
        const message = 'Thanks <b>so much</b>.\nWe’ll check the date and email you.';
        const label = 'Tell us about your evening';
        await panel.locator('[data-contact-fields] summary').press('Enter');
        await field('message_label').fill(label);
        await field('phone').check();
        await field('submit').fill('Plan my event');
        await panel.locator('[data-contact-response] summary').press('Enter');
        await field('receipt').fill(message);
        await ready();
        const open = panel.locator('[data-contact-preview]');
        await open.press('Enter');
        const preview = dialog.locator('.contact-receipt[open]');
        const receipt = preview.frameLocator('iframe');
        assert.equal(await preview.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        await receipt.locator('.site-note').filter({hasText: 'We’ll check'}).waitFor();
        assert.equal(await receipt.locator('.site-note').textContent(), message);
        assert.equal(await receipt.locator('script, .site-note b').count(), 0);
        await page.keyboard.press('Escape');
        await preview.waitFor({state: 'detached'});
        assert.ok(await open.evaluate(el => el === document.activeElement));
        assert.deepEqual(writes(), []);
        assert.equal(await panel.locator('.contact-delivery a').getAttribute('href'), '/services/10/forms');
        await dialog.locator('[data-canvas-save]').click();
        await page.waitForURL(/pages\/\d+#design/);
        await ready();
        assert.equal(await section.locator('#contact-message-label').textContent(), label);
        assert.equal(await section.locator('form').count(), 0);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        assert.match(await page.getByRole('status').innerText(), /Checked release selected/);
        await page.goto(publicOrigin + '/gather/');
        const live = page.locator('#contact');
        const question = live.getByRole('textbox', {name: label, exact: true});
        assert.equal(await question.getAttribute('aria-describedby'), 'contact-message-hint');
        await live.locator('[name=name]').fill('Robin Grove');
        await live.locator('[name=email]').fill('sample@example.test');
        await live.locator('[name=phone]').fill('5550101234');
        await question.fill('A table for six on Friday.');
        const posted = page.waitForRequest(req => req.method() === 'POST' && req.url().startsWith(origin + '/forms/submit/'));
        await live.getByRole('button', {name: 'Plan my event'}).press('Enter');
        const request = await posted;
        await page.waitForURL(/forms\/submit/);
        assert.equal(await page.locator('.site-note').textContent(), message);
        assert.equal(await page.locator('.site-note b').count(), 0);
        const form = Object.fromEntries(new URLSearchParams(request.postData()));
        assert.match(form.form_attempt, /^[a-f0-9]{32}$/);
        const retry = await call({path: new URL(request.url()).pathname, method: 'POST', form});
        assert.equal(retry.status, 200);
        assert.match(retry.body, /Message received/);
        await page.goto(origin + '/services/10/forms');
        const entry = page.getByRole('link', {name: /Robin Grove.*Read message/});
        assert.equal(await entry.count(), 1);
        assert.match(await entry.innerText(), /Email notifications were off/);
        await entry.press('Enter');
        await page.getByText('A table for six on Friday.', {exact: true}).waitFor();
    });
}
