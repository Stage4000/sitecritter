import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const origin = 'https://platform.example.test';
const index = '/services/10/builder';

export function registerSavedPageCases({test, browser, bridge, bootstrap}) {
    async function open(t, width, script = true, prepare = null) {
        const call = bridge(t);
        const before = await call({path: index, selectInitialFixtureRelease: true});
        const snapshot = prepare ? await prepare(call, before) : before;
        const ctx = await browser().newContext({
            viewport: {width, height: 840}, javaScriptEnabled: script,
            colorScheme: width === 320 ? 'dark' : 'light',
        });
        t.after(async () => {
            await ctx.unrouteAll({behavior: 'wait'});
            await ctx.close();
        });
        const previews = [];
        await ctx.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            assert.equal(request.method(), 'GET');
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType: 'text/css', body: bootstrap});
            }
            assert.equal(url.origin, origin);
            if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            if (/^\/assets\/[a-z0-9.-]+\.(css|js)$/.test(url.pathname)) {
                return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                    body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            const preview = url.pathname.match(/^\/services\/10\/builder\/pages\/([12])\/preview$/);
            assert.ok(url.pathname === index || preview, url.pathname);
            if (preview) {
                const page = snapshot.pages.find(row => Number(row.id) === Number(preview[1]));
                assert.equal(url.search, '?reviewed_revision=' + page.current_revision_id);
            }
            const result = await call({path: url.pathname, query: Object.fromEntries(url.searchParams)});
            if (preview) previews.push([url.pathname, result.status]);
            return route.fulfill({status: result.status, contentType: 'text/html', body: result.body});
        });
        const page = await ctx.newPage();
        page.setDefaultTimeout(6000);
        return {page, call, before, snapshot, previews};
    }

    for (const width of [320, 768, 1440]) {
        test('Saved page browser follows visible drafts without saving or publishing at ' + width, async t => {
            const {page, before, call, previews} = await open(t, width);
            await page.goto(origin + index);
            assert.deepEqual(previews, []);
            const browse = page.getByRole('button', {name: 'Preview pages', exact: true});
            const dialog = page.getByRole('dialog', {name: 'Saved preview'});
            const select = dialog.getByRole('combobox', {name: 'Page to preview'});
            const frame = dialog.locator('iframe');
            await browse.press('Enter');
            await frame.waitFor();
            assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.getAttribute('referrerpolicy'), 'no-referrer');
            assert.equal(await select.locator('option').count(), 2);
            assert.equal(await dialog.getByRole('button', {name: 'Previous page'}).isDisabled(), true);
            const phone = dialog.getByRole('button', {name: 'Phone width'});
            if (width >= 768) {
                await phone.press('Enter');
                assert.equal((await frame.boundingBox()).width, 390);
                await phone.press('Enter');
                assert.ok((await frame.boundingBox()).width > 390);
            } else {
                assert.equal(await phone.count(), 0);
            }
            assert.deepEqual(previews, [[index + '/pages/1/preview', 200]]);
            await dialog.getByRole('button', {name: 'Next page'}).press('Enter');
            await page.frameLocator('dialog iframe').getByRole('heading', {name: 'Contact', exact: true}).waitFor();
            assert.equal(await dialog.getByRole('link', {name: 'Edit page'}).getAttribute('href'), origin + index + '/pages/2#design');
            assert.equal(await frame.evaluate(el => [...el.contentDocument.querySelectorAll('a,button,input')].every(node => node.inert)), true);
            assert.deepEqual(previews.at(-1), [index + '/pages/2/preview', 200]);
            await select.selectOption({index: 0});
            await frame.waitFor();
            for (const scale of [100, 200]) {
                await page.evaluate(size => document.documentElement.style.fontSize = size + '%', scale);
                assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            }
            await page.keyboard.press('Escape');
            await dialog.waitFor({state:'hidden'});
            // The native close event disposes the preview after the dialog becomes hidden.
            // Use the DOM locator: the accessible dialog is no longer discoverable.
            await page.locator('dialog iframe').waitFor({state:'detached'});
            assert.equal(await page.locator('dialog iframe').count(), 0);
            assert.ok(await browse.evaluate(el => el === document.activeElement));

            await page.getByLabel('Find by title or slug').fill('contact');
            const quick = page.getByRole('button', {name: 'Quick preview of Contact'});
            await quick.press('Enter');
            await frame.waitFor();
            assert.equal(await select.locator('option').count(), 1);
            assert.equal(await dialog.getByRole('button', {name: 'Next page'}).isDisabled(), true);
            await dialog.getByRole('button', {name: 'Close', exact: true}).press('Enter');
            await dialog.waitFor({state:'hidden'});
            // The native close event disposes the preview after the dialog becomes hidden.
            // Use the DOM locator: the accessible dialog is no longer discoverable.
            await page.locator('dialog iframe').waitFor({state:'detached'});
            assert.ok(await quick.evaluate(el => el === document.activeElement));
            await page.getByRole('checkbox', {name: 'Unpublished changes'}).check();
            assert.ok(await browse.isDisabled());
            assert.equal(await page.locator('.builder-page-row:visible').count(), 0);
            await page.getByRole('button', {name: 'Clear filters'}).press('Enter');
            assert.equal(await page.locator('.builder-page-row:visible').count(), 2);
            const after = await call({path: index});
            for (const key of ['selected', 'audits', 'revision', 'pages']) assert.deepEqual(after[key], before[key]);
        });
    }

    test('Saved page browser refuses to substitute another revision after a concurrent edit', async t => {
        const {page, before, call, previews} = await open(t, 390);
        await page.goto(origin + index);
        const changed = await call({path: index, saveNewContactSlug: true});
        assert.deepEqual(changed.selected, before.selected);
        await page.getByRole('button', {name: 'Quick preview of Contact'}).press('Enter');
        await page.getByText('This version is unavailable.', {exact: false}).waitFor();
        assert.deepEqual(previews, [[index + '/pages/2/preview', 409]]);
        assert.equal(await page.locator('dialog iframe').count(), 0);
        await page.keyboard.press('Escape');
        await page.reload();
        await page.getByLabel('Unpublished changes').check();
        const rows = page.locator('.builder-page-row:visible');
        assert.equal(await rows.count(), 1);
        assert.match(await rows.innerText(), /Unpublished edits/);
        assert.match(await rows.innerText(), /\/reach/);
        const after = await call({path: index});
        assert.deepEqual(after.selected, before.selected);
        assert.deepEqual(after.pages, changed.pages);
        assert.deepEqual(after.audits, changed.audits);
    });

    test('Saved page outlines combine with live filters and limit quick preview to visible drafts', async t => {
        const {page, call, previews, before, snapshot: edited} = await open(t, 390, true, async (call, before) => {
            const revision = before.pages.find(row => Number(row.id) === 2).current_revision_id;
            const edited = await call({method: 'POST', path: index + '/pages/2', form: {
                _csrf: 'publication-fixture-token', title: 'Contact', slug: '/contact', hide_from_navigation: '1',
                access_revision: String(revision), content_mode: 'blocks',
                block_stack_json: JSON.stringify([
                    {type: 'content', heading: 'Studio hours', body: 'Monday to Thursday'},
                    {type: 'content', heading: 'The studio', body: 'By appointment'},
                    {type: 'content', draft_only: true, heading: 'Working note', body: 'Private rehearsal'},
                    {type: 'form', enabled: true, heading: 'Contact us', submit_label: 'Send', success_message: 'Thank you'},
                ]),
            }});
            assert.equal(edited.status, 302);
            assert.deepEqual(edited.selected, before.selected);
            return edited;
        });
        await page.goto(origin + index);
        const rows = page.locator('.builder-page-row:visible');
        const feature = page.getByRole('combobox', {name: 'Pages with'});
        const cards = page.getByRole('button', {name: 'Cards', exact: true});
        const list = page.getByRole('button', {name: 'List', exact: true});
        assert.equal(await cards.getAttribute('aria-pressed'), 'true');
        assert.equal(await feature.locator('option[value="content"]').innerText(), 'Text (1)');
        assert.equal(await page.locator('#builder-pages').getByText('Private rehearsal').count(), 0);
        await feature.selectOption('form');
        assert.equal(await rows.count(), 1);
        assert.match(await rows.innerText(), /Text · Text · Form/);
        assert.match(await rows.innerText(), /1 draft-only block/);
        assert.match(await rows.innerText(), /Hidden from menu/);
        assert.equal(await rows.locator('.page-map use').count(), 3);
        const address = rows.getByText('/contact', {exact: true});
        assert.equal(await address.count(), 1);
        assert.ok(await address.isVisible());
        for (const width of [320, 390, 768, 1200, 1440]) {
            await page.setViewportSize({width, height: 844});
            for (const scale of [100, 200]) {
                await page.evaluate(scale => { document.documentElement.style.fontSize = scale + '%'; }, scale);
                assert.ok(await page.locator('#builder-pages').evaluate(panel => (
                    panel.scrollWidth <= panel.clientWidth + 1 &&
                    [...panel.querySelectorAll('tr:not([hidden]) .builder-row-actions a')].every(a =>
                        a.offsetHeight >= 44 && a.scrollWidth <= a.clientWidth + 1)
                )), 'page cards fit ' + width + ' at ' + scale + '%');
            }
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        await list.press('Enter');
        assert.equal(await list.getAttribute('aria-pressed'), 'true');
        assert.equal(await rows.locator('.page-map').isVisible(), false);
        assert.ok(await address.isVisible());
        assert.equal(await rows.getByRole('cell').count(), 5);
        await page.getByLabel('Unpublished changes').check();
        await page.getByLabel('Find by title or slug').fill('home');
        assert.equal(await rows.count(), 0);
        const preview = page.getByRole('button', {name: 'Preview pages', exact: true});
        assert.ok(await preview.isDisabled());
        await page.getByLabel('Find by title or slug').fill('contact');
        for (const key of ['held', 'unlisted', 'content']) {
            await feature.selectOption(key);
            assert.equal(await rows.count(), 1);
        }
        await cards.press('Enter');
        assert.deepEqual(previews, []);
        await preview.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Saved preview'});
        await dialog.locator('iframe').waitFor();
        assert.deepEqual(previews, [[index + '/pages/2/preview', 200]]);
        assert.ok(await dialog.getByRole('button', {name: 'Next page'}).isDisabled());
        await page.keyboard.press('Escape');
        // Wait for the close handler to discard the frame and restore the opener's focus.
        await page.locator('dialog.builder-quick-preview iframe').waitFor({state: 'detached'});
        await page.getByRole('button', {name: 'Clear filters'}).press('Enter');
        assert.equal(await feature.inputValue(), '');
        assert.equal(await rows.count(), 2);
        const after = await call({path: index});
        assert.deepEqual(after.selected, before.selected);
        assert.deepEqual(after.pages, edited.pages);
        assert.equal(after.audits, edited.audits);
    });

    test('Saved page version filter combines with native search and can be cleared without JavaScript', async t => {
        const {page, before, call, previews} = await open(t, 320, false);
        await call({path: index, saveNewContactSlug: true});
        await page.goto(origin + index);
        assert.equal(await page.getByRole('button', {name: 'Preview pages'}).count(), 0);
        assert.equal(await page.getByRole('group', {name: 'Page layout'}).count(), 0);
        assert.equal(await page.getByRole('combobox', {name: 'Pages with'}).count(), 0);
        await page.getByLabel('Find by title or slug').fill('reach');
        await page.getByLabel('Unpublished changes').check();
        await Promise.all([page.waitForURL(/page_changes=1/), page.getByRole('button', {name: 'Apply page filters'}).press('Enter')]);
        assert.equal(await page.getByLabel('Unpublished changes').isChecked(), true);
        assert.equal(await page.locator('.builder-page-row:visible').count(), 1);
        assert.equal(await page.getByRole('link', {name: /^Preview saved draft:/}).count(), 1);
        await page.getByRole('link', {name: 'Clear filters'}).press('Enter');
        await page.waitForURL(origin + index + '#builder-pages-heading');
        assert.equal(await page.locator('.builder-page-row:visible').count(), 2);
        assert.equal(await page.getByLabel('Unpublished changes').isChecked(), false);
        assert.deepEqual(previews, []);
        assert.deepEqual((await call({path: index})).selected, before.selected);
    });
}
