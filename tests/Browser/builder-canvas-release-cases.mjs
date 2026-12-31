import assert from 'node:assert/strict';

export function registerCanvasReleaseCases({test, fixture, mount, origin, base, publicOrigin}) {
    async function session(t, {pageId = '1', reply, restrictPreview = false} = {}) {
        const call = fixture(t);
        const path = base + '/pages/' + pageId;
        const serve = async request => {
            const result = await call(request);
            return reply && request.method === 'POST' && request.path === path ? reply(result) : result;
        };
        const {context, requests, unexpected} = await mount(t, serve, {width: 1440, js: true, dark: pageId === '2', restrictPreview});
        const page = await context.newPage();
        const errors = [];
        page.setDefaultTimeout(8500);
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
        });
        const dialog = page.locator('dialog.visual-editor');
        const panel = dialog.locator('[data-release-panel]');
        const publish = dialog.locator('[data-canvas-publish]');
        const action = panel.locator('[data-release-action]');
        const review = panel.locator('[data-release-review]');
        const heading = dialog.locator('.studio-heading-field input');
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
            .map(r => [r.path, r.result.status]);
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await page.goto(origin + path + '#design');
        await ready();
        return {call, path, page, dialog, panel, publish, action, review, heading, writes, ready};
    }

    test('Publish panel carries inline text through a confirmed draft, site review and explicit checked release', async t => {
        await publishText(t, false);
    });

    test('Publish panel carries a restricted preview heading through owner review to the visitor', async t => {
        await publishText(t, true);
    });

    async function publishText(t, restrictPreview) {
        const {call, path, page, dialog, panel, publish, action, review, writes, heading} = await session(t, {restrictPreview});
        const frame = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        const title = 'New work in the studio';
        const host = dialog.locator('[data-canvas-preview] iframe:visible');
        const restricted = await host.getAttribute('title') === 'Block preview';
        if (restrictPreview) assert.ok(restricted);
        if (restricted) {
            assert.equal(await host.getAttribute('sandbox'), 'allow-same-origin');
            if (restrictPreview) {
                await dialog.getByRole('button', {name: 'Choose text to edit', exact: true}).press('Enter');
                const picker = dialog.getByRole('dialog', {name: 'Edit block text'});
                await picker.getByRole('button', {name: 'Heading', exact: true}).press('Enter');
            } else {
                await heading.focus();
                await dialog.getByRole('button', {name: 'Edit on page', exact: true}).press('Enter');
            }
            const input = dialog.getByRole('textbox', {name: 'Heading on page', exact: true});
            await input.fill(title);
            assert.equal(await frame.locator('h1').textContent(), title);
            assert.equal(await frame.locator('[data-canvas-text],script,a[href],form[action]').count(), 0);
        } else {
            await frame.locator('h1').click();
            await frame.locator('[data-canvas-text]').fill(title);
        }
        await publish.click();
        assert.equal(await action.textContent(), 'Save draft');
        assert.equal(await review.getAttribute('href'), null);
        assert.ok(await panel.locator('[data-release-website]').isHidden());
        assert.deepEqual(writes(), []);
        await action.press('Enter');
        await review.waitFor();
        assert.equal(await panel.locator('[data-release-state]').textContent(), 'Draft saved');
        assert.ok(await review.evaluate(el => el.matches(':focus')));
        assert.equal(await review.getAttribute('href'), base + '/releases');
        assert.deepEqual(writes(), [[path, 200]]);
        await panel.locator('[data-release-preview]').press('Enter');
        const preview = dialog.locator('[data-page-review]');
        await preview.frameLocator('iframe:visible').getByRole('heading', {name: title}).waitFor();
        await preview.locator('[data-review-next]').press('Enter');
        await review.press('Enter');
        await page.waitForURL(origin + base + '/releases');
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        assert.deepEqual(writes(), [[path, 200]]);
        assert.equal((await call({path: base})).selectedId, null);
        await approval.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        await page.getByRole('heading', {name: title}).waitFor();
        assert.equal(await page.locator('[data-release-panel], [data-canvas-publish]').count(), 0);
        assert.deepEqual(writes(), [[path, 200], [base + '/releases', 200]]);
    }

    test('Publish panel withholds review during a save and while newer edits are unsaved', async t => {
        let resume;
        const held = new Promise(resolve => { resume = resolve; });
        const {dialog, heading, publish, panel, action, review, writes, path} = await session(t, {
            async reply(result) { await held; return result; },
        });
        try {
            await heading.fill('Earlier copy');
            await dialog.locator('[data-canvas-save]').click();
            await dialog.locator('[data-canvas-save-state][data-state=saving]').waitFor();
            await heading.fill('Newer copy');
            await publish.press('Enter');
            assert.equal(await review.getAttribute('href'), null);
            assert.ok(await action.isDisabled());
        } finally {
            resume();
        }
        await panel.getByText('Newer edits unsaved', {exact: true}).waitFor();
        assert.equal(await review.getAttribute('href'), null);
        await action.press('Enter');
        await review.waitFor();
        assert.deepEqual(writes(), [[path, 200], [path, 200]]);
        await review.press('Escape');
        assert.ok(await publish.evaluate(el => el.matches(':focus')));
        assert.equal(await heading.inputValue(), 'Newer copy');
    });

    test('Publish panel cannot review an unconfirmed save or lose a local correction', async t => {
        const {page, path, heading, publish, dialog, action, review, writes} = await session(t, {
            reply(result) {
                const data = JSON.parse(result.body);
                data.receipt.page_id = '9999';
                return {...result, bytes: Buffer.from(JSON.stringify(data))};
            },
        });
        await heading.fill('Keep my draft');
        await publish.press('Enter');
        await action.press('Enter');
        await action.filter({hasText: 'Compare drafts'}).waitFor();
        assert.equal(await review.getAttribute('href'), null);
        await page.keyboard.press('Control+s');
        await action.press('Enter');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await page.locator('[data-draft-recovery]').evaluate(el => el.matches(':focus')));
        assert.equal(await page.locator('.studio-heading-field input').first().inputValue(), 'Keep my draft');
        assert.deepEqual(writes(), [[path, 200]]);
    });

    test('Publish panel identifies missing new page details and keeps the selected position on create', async t => {
        const {page, dialog, panel, publish, action, review, ready, writes} = await session(t, {pageId: 'create?design=studio'});
        await dialog.locator('#visual-section').selectOption('1');
        await publish.click();
        await panel.locator('[data-release-setup]').click();
        await dialog.locator('[data-page-field=title]').fill('');
        await dialog.locator('[data-page-field=slug]').fill('');
        await publish.click();
        assert.equal(await review.getAttribute('href'), null);
        await action.press('Enter');
        await dialog.locator('[data-page-field=title]:focus').fill('Our studio');
        await dialog.locator('[data-page-field=slug]').fill('/studio');
        await publish.click();
        assert.equal(await action.textContent(), 'Create page');
        await action.click();
        await page.waitForURL(/\/pages\/\d+#design-2$/);
        await ready();
        assert.equal(await dialog.locator('#visual-section').inputValue(), '1');
        await publish.click();
        assert.equal(await review.getAttribute('href'), base + '/releases');
        assert.deepEqual(writes(), [[base + '/pages', 302]]);
    });

    test('Publish panel returns a rejected address directly to page settings and recovers in place', async t => {
        const {page, dialog, publish, action, review, path, writes} = await session(t, {pageId: '2'});
        await page.setViewportSize({width: 390, height: 844});
        const address = dialog.locator('[data-page-field=slug]');
        await dialog.locator('[data-canvas-setup]').click();
        await address.fill('/');
        await publish.click();
        await action.press('Enter');
        await action.filter({hasText: 'Fix page settings'}).waitFor();
        assert.equal(await review.getAttribute('href'), null);
        await action.press('Enter');
        assert.ok(await address.evaluate(el => el.matches(':focus') && el.getAttribute('aria-invalid') === 'true'));
        await address.fill('/visits');
        await publish.click();
        await action.press('Enter');
        await review.waitFor();
        assert.equal(await dialog.locator('[data-release-path]').textContent(), '/visits');
        assert.deepEqual(writes(), [[path, 422], [path, 200]]);
    });

    test('Publish panel keeps members-only pages in owner preview and never offers a public handoff', async t => {
        const {page, dialog, panel, publish, review, ready, writes} = await session(t);
        await dialog.locator('[data-canvas-done]').click();
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        await publish.click();
        assert.match(await panel.locator('[data-release-note]').textContent(), /Members-only/);
        assert.ok(await panel.locator('[data-release-website]').isHidden());
        assert.equal(await review.getAttribute('href'), null);
        await panel.locator('[data-release-preview]').click();
        await dialog.locator('[data-review-next]').click();
        assert.equal(await review.getAttribute('href'), null);
        assert.ok(await panel.isVisible());
        assert.deepEqual(writes(), []);
    });

    test('Publish panel stays reachable at phone, landscape, tablet and desktop sizes including 200% text', async t => {
        const {page, dialog, panel, publish, review, writes} = await session(t, {pageId: '2'});
        for (const [width, height, scale] of [[320, 568, 200], [390, 844, 100], [568, 320, 100], [768, 900, 200], [1440, 900, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(n => document.documentElement.style.fontSize = n + '%', scale);
            await publish.click();
            await review.waitFor();
            assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1), 'dialog at ' + width);
            for (const control of await panel.locator('a:visible,button:visible').all()) {
                await control.focus();
                assert.ok(await control.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    return el.scrollWidth <= el.clientWidth + 1 && el.contains(document.elementFromPoint(
                        box.left + box.width / 2, box.top + box.height / 2));
                }), (await control.textContent()).trim() + ' at ' + width);
            }
            await page.keyboard.press('Escape');
            await panel.waitFor({state: 'hidden'});
            assert.ok(await dialog.isVisible());
        }
        assert.deepEqual(writes(), []);
    });
}
