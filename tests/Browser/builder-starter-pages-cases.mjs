import assert from 'node:assert/strict';
import {test} from 'node:test';
import {registerStarterReviewCases} from './builder-starter-review-cases.mjs';

async function checkFit(page) {
    for (const percent of [100, 200]) {
        const issues = await page.evaluate(scale => {
            document.documentElement.style.fontSize = scale + '%';
            const failures = document.documentElement.scrollWidth > innerWidth ? ['document'] : [];
            for (const el of document.querySelectorAll('[data-starter-import] :is(button, a, input, label, h2, h3, p)')) {
                const rect = el.getBoundingClientRect();
                if (!rect.width) continue;
                if (rect.left < -1 || rect.right > innerWidth + 1 || (el.tagName !== 'INPUT' && el.scrollWidth > el.clientWidth + 1)) {
                    failures.push(el.id || el.className || el.tagName);
                }
            }
            return failures;
        }, percent);
        assert.deepEqual(issues, [], 'Chooser reflows at ' + percent + '%');
    }
    await page.evaluate(() => document.documentElement.style.fontSize = '');
}

export function registerStarterPagesCases({environment, origin, base}) {
    const open = async env => {
        const {fixture, page} = env;
        const before = await fixture({control: 'template_catalog', path: base});
        await page.goto(origin + base);
        const gallery = page.locator('[data-starter-gallery]');
        await gallery.locator(':scope > summary').press('Enter');
        const cafe = gallery.getByRole('article', {name: 'Restaurant and Cafe Launch'});
        const action = cafe.getByRole('link', {name: /^Choose pages to add/});
        assert.ok((await action.boundingBox()).y + (await action.boundingBox()).height <=
            (await cafe.locator('.starter-replace summary').boundingBox()).y, 'Add and replace controls stay separate');
        await action.press('Enter');
        const chooser = page.locator('[data-starter-import]');
        await chooser.getByRole('heading', {name: 'Choose pages to add'}).waitFor();
        return {before, chooser, path: new URL(page.url()).pathname};
    };

    registerStarterReviewCases({environment, origin, base, open, checkFit});

    for (const [width, js] of [[320, false], [1440, true]]) {
        test('Starter pages add related drafts with keyboard review and no replacement at ' + width + 'px', async t => {
            const env = await environment(t, width, js ? 'light' : 'dark', js);
            const {page, posts, fixture} = env;
            const {before, chooser} = await open(env);
            assert.equal(await chooser.getByLabel('Page title for Home').inputValue(), 'Stay for lunch');
            const menu = chooser.getByRole('checkbox', {name: /^Menu/});
            const table = chooser.getByRole('checkbox', {name: /^Reservations/});
            const submit = () => chooser.getByRole('button', {name: /Review pages/}).press('Enter');
            if (js) {
                const sample = chooser.frameLocator('iframe');
                assert.equal(await chooser.locator('iframe').getAttribute('sandbox'), '');
                await sample.getByText('Stay for lunch.', {exact: true}).first().waitFor({state: 'attached'});
                const labels = await sample.locator('header nav a').allTextContents();
                assert.equal(labels.filter(label => label === 'Home').length, 1);
                assert.equal(labels.filter(label => label === 'Stay for lunch').length, 1);
                const history = await page.evaluate(() => window.history.length);
                await chooser.getByRole('button', {name: 'Preview Menu sample here'}).press('Enter');
                await sample.getByText('The lunch menu', {exact: true}).first().waitFor({state: 'attached'});
                assert.equal(await page.evaluate(() => window.history.length), history, 'Switching samples leaves Back available');
                assert.equal(await chooser.locator('iframe').getAttribute('sandbox'), '');
                await chooser.getByRole('button', {name: 'Select all'}).press('Enter');
                assert.equal(await chooser.locator('[data-count]').innerText(), '3 of 3 selected');
                await chooser.getByRole('button', {name: 'Clear selection'}).press('Enter');
            } else {
                const link = chooser.getByRole('link', {name: 'Preview Menu sample in a new tab'});
                const popup = page.waitForEvent('popup');
                await link.press('Enter');
                const preview = await popup;
                await preview.getByRole('heading', {name: 'The lunch menu'}).waitFor();
                await preview.close();
            }
            await menu.press('Space');
            await table.press('Space');
            await chooser.getByLabel('Page title for Reservations').fill('Lunch & conversation');
            await chooser.getByLabel('Page address for Reservations').fill('/contact');
            await checkFit(page);
            await submit();
            await chooser.getByRole('alert').waitFor();
            assert.equal(posts.at(-1).status, 422);
            const address = chooser.getByLabel('Page address for Reservations');
            assert.equal(await address.getAttribute('aria-invalid'), 'true');
            await chooser.getByRole('alert').getByRole('link').press('Enter');
            assert.ok(await address.evaluate(el => el === document.activeElement));
            assert.equal(await table.isChecked(), true);
            await address.fill('/book-a-table');
            await submit();
            await chooser.getByRole('heading', {name: 'Review your drafts'}).waitFor();
            await chooser.getByText('Updated from /reservations', {exact: true}).first().waitFor();
            await checkFit(page);
            await chooser.getByRole('button', {name: 'Change selection'}).press('Enter');
            await address.waitFor();
            assert.equal(await address.inputValue(), '/book-a-table');
            assert.equal(await chooser.getByLabel('Page title for Reservations').inputValue(), 'Lunch & conversation');
            await submit();
            await chooser.getByRole('button', {name: 'Add 2 drafts and edit'}).waitFor();
            for (const post of posts) {
                assert.deepEqual(post.pages, before.pages);
                assert.equal(post.audits, before.audits);
            }
            await chooser.getByRole('button', {name: 'Add 2 drafts and edit'}).press('Enter');
            await page.waitForURL(new RegExp(base + '/pages/[0-9]+#design$'));
            const saved = await fixture({path: base});
            assert.equal(saved.pages.length, before.pages.length + 2);
            for (const original of before.pages) assert.deepEqual(saved.pages.find(p => p.id === original.id), original);
            const added = saved.pages.find(p => p.slug === '/menu');
            assert.equal(new URL(page.url()).pathname, base + '/pages/' + added.id);
            assert.equal(JSON.parse(added.current_content_json).sections[0].button.url, '/book-a-table');
            assert.equal(saved.pages.find(p => p.slug === '/book-a-table').title, 'Lunch & conversation');
            assert.equal(saved.selectedId, before.selectedId);
            assert.equal(saved.releaseCount, before.releaseCount);
        });
    }

    test('Starter pages connect an omitted design page to a saved page only on the new drafts', async t => {
        const env = await environment(t, 390, 'light');
        const {page, fixture, posts} = env;
        const {before, chooser, path} = await open(env);
        await chooser.getByRole('checkbox', {name: /^Menu/}).press('Space');
        await chooser.getByText('Link to saved pages instead', {exact: true}).press('Enter');
        const mapping = chooser.getByLabel('Buttons to Reservations (/reservations)');
        assert.equal(await mapping.locator('option[value="/contact"]').textContent(), 'Contact · /contact');
        await mapping.selectOption('/contact');
        await checkFit(page);
        await chooser.getByRole('button', {name: /Review pages/}).press('Enter');
        await chooser.getByText(/Updated from \/reservations .*Saved page/).first().waitFor();
        const submitted = posts.at(-1).form;
        const key = Object.keys(submitted).find(k => k.startsWith('link_') && submitted[k] === '/contact');
        assert.ok(key);
        const forged = await fixture({path, method: 'POST', form: {...submitted, [key]: '/foreign-page'}});
        assert.equal(forged.status, 422);
        assert.deepEqual(forged.pages, before.pages);
        await chooser.getByRole('button', {name: 'Change selection'}).press('Enter');
        await mapping.waitFor();
        assert.equal(await mapping.inputValue(), '/contact');
        await chooser.getByRole('button', {name: /Review pages/}).press('Enter');
        await chooser.getByRole('button', {name: 'Add 1 draft and edit'}).press('Enter');
        await page.waitForURL(new RegExp(base + '/pages/[0-9]+#design$'));
        const saved = await fixture({path: base});
        assert.equal(saved.pages.length, before.pages.length + 1);
        for (const original of before.pages) assert.deepEqual(saved.pages.find(p => p.id === original.id), original);
        const draft = saved.pages.find(p => p.slug === '/menu');
        const blocks = JSON.parse(draft.current_content_json).sections;
        assert.equal(blocks[0].button.url, '/contact');
        assert.equal(blocks.at(-1).button.url, '/contact');
    });

    for (const [width, js] of [[320, true], [768, false]]) {
        test('Starter pages find saved destinations by title and preserve exact addresses at ' + width + 'px', async t => {
            const env = await environment(t, width, js ? 'dark' : 'light', js);
            const {page, fixture, posts} = env;
            const title = 'Café & 茶 <Terrace>';
            await fixture({control: 'saved_destinations', path: base});
            const {before, chooser, path} = await open(env);
            assert.ok(before.pages.length > 50);
            await chooser.getByRole('checkbox', {name: /^Menu/}).press('Space');
            await chooser.getByText('Link to saved pages instead').press('Enter');
            const field = chooser.getByLabel('Buttons to Reservations (/reservations)');
            const find = chooser.getByRole('button', {name: 'Find page for Reservations'});
            const dialog = chooser.getByRole('dialog', {name: 'Find a saved page'});
            const search = dialog.getByLabel('Search by title or address');
            const results = dialog.getByRole('listitem');
            const targets = chooser.locator('#si-addresses option');
            assert.equal(await targets.count(), before.pages.length);
            assert.equal(await targets.evaluateAll(options => options.find(o => o.value === '/p48').label), title);
            if (js) {
                await find.press('Enter');
                assert.ok(await search.evaluate(el => el === document.activeElement));
                assert.equal(await results.count(), 12);
                await checkFit(page);
                await dialog.getByRole('button', {name: 'Show more pages'}).press('Enter');
                assert.equal(await results.count(), 24);
                assert.ok(await results.nth(12).evaluate(el => el.contains(document.activeElement)));
                await search.fill('Nobody here');
                await dialog.getByText(/No saved pages found/).waitFor();
                assert.equal(await results.count(), 0);
                await search.press('Escape');
                await dialog.waitFor({state: 'hidden'});
                assert.equal(await field.inputValue(), '');
                assert.ok(await find.evaluate(el => el === document.activeElement));
                await find.press('Enter');
                await search.fill('CAFE\u0301 茶');
                assert.equal(await results.count(), 2);
                assert.equal(await results.first().locator('small').textContent(), '/p48');
                assert.equal(await dialog.locator('terrace').count(), 0);
                await checkFit(page);
                await dialog.getByRole('button', {name: title + ' /p48'}).press('Enter');
                assert.ok(await field.evaluate(el => el === document.activeElement));
            } else {
                assert.equal(await find.count(), 0);
                await field.fill('/p48');
            }
            assert.equal(await field.inputValue(), '/p48');
            assert.equal(posts.length, 0);
            await chooser.getByRole('button', {name: /Review pages/}).press('Enter');
            const review = chooser.locator('[data-review]');
            await review.waitFor();
            assert.deepEqual(await review.locator('.si-saved-title').allTextContents(), [title, title]);
            const links = review.frameLocator('.sr-window iframe').locator('main a');
            await links.first().waitFor({state: 'attached'});
            assert.deepEqual(await links.evaluateAll(nodes => nodes.map(a => a.getAttribute('href'))), ['/p48', '/p48']);
            await review.locator('.sr-connect summary').press('Enter');
            const selected = review.getByLabel('Saved page for Reservations');
            if (js) {
                await find.press('Enter');
                await search.fill('/p4');
                assert.equal(await dialog.locator('[aria-current=true] small').textContent(), '/p48');
                await dialog.getByRole('button', {name: title + ' /p49'}).press('Enter');
                assert.equal(await review.locator('[data-add]').isVisible(), false);
                await review.locator('[data-update]').waitFor();
            } else {
                await selected.fill('/p49');
            }
            assert.equal(await selected.inputValue(), '/p49');
            await review.getByRole('button', {name: 'Update links for Reservations'}).press('Enter');
            await review.locator('.sr-links strong').filter({hasText: '/p49'}).first().waitFor();
            await checkFit(page);
            for (const post of posts) {
                assert.deepEqual(post.pages, before.pages);
                assert.equal(post.audits, before.audits);
            }
            for (const actor of [2, 3]) {
                const other = await fixture({path, actor});
                assert.equal(other.status, 404);
                assert.doesNotMatch(Buffer.from(other.bodyBase64, 'base64').toString(), /Café|p48|Terrace/);
            }
            await fixture({path, actor: 1});
            await review.getByRole('button', {name: 'Add 1 draft and edit'}).press('Enter');
            await page.waitForURL(new RegExp(base + '/pages/[0-9]+#design$'));
            const saved = await fixture({path: base});
            assert.equal(saved.pages.length, before.pages.length + 1);
            assert.equal(saved.releaseCount, before.releaseCount);
            for (const old of before.pages) assert.deepEqual(saved.pages.find(p => p.id === old.id), old);
            const blocks = JSON.parse(saved.pages.find(p => p.slug === '/menu').current_content_json).sections;
            assert.deepEqual([blocks[0].button.url, blocks.at(-1).button.url], ['/p49', '/p49']);
        });
    }

    test('Starter pages reject stale, replayed, forged and foreign reviews without writing a subset', async t => {
        const env = await environment(t, 390, 'dark', false);
        const {fixture, page, posts} = env;
        const {before, chooser, path} = await open(env);
        await chooser.getByRole('checkbox', {name: /^Menu/}).press('Space');
        await chooser.getByRole('button', {name: /Review pages/}).press('Enter');
        await chooser.getByText(/No matching Builder page/).first().waitFor();
        const add = chooser.getByRole('button', {name: 'Add 1 draft and edit'});
        const form = await chooser.locator('form').evaluate(node => Object.fromEntries(new FormData(node)));
        form.action = 'add';
        assert.ok(form.version && form._csrf);
        const field = Object.keys(form).find(k => k.startsWith('slug_') && form[k] === '/menu');
        assert.ok(field);
        for (const [actor, patch, status] of [[1, {_csrf: ''}, 403], [2, {}, 404], [3, {}, 404],
            [1, {version: ''}, 409], [1, {[field]: '/unreviewed'}, 409], [1, {[field]: ['unexpected']}, 422]]) {
            const denied = await fixture({method: 'POST', path, actor, form: {...form, ...patch}});
            assert.equal(denied.status, status);
            assert.match(denied.headers['Cache-Control'], /no-store/);
            assert.deepEqual(denied.pages, before.pages);
            assert.equal(denied.audits, before.audits);
            if (actor !== 1) assert.doesNotMatch(Buffer.from(denied.bodyBase64, 'base64').toString(), /Synthetic Site|Lunch menu|restaurant and cafe/i);
        }
        const newer = await fixture({path: base + '/pages', method: 'POST', actor: 1,
            form: {_csrf: form._csrf, title: 'Saved elsewhere', slug: '/elsewhere', content_mode: 'blocks',
                block_stack_json: JSON.stringify([{type: 'content', heading: 'Other tab', body: 'Existing work.'}])}});
        assert.equal(newer.pages.length, before.pages.length + 1);
        await add.press('Enter');
        await page.getByText(/The design, your choices or your site changed/).waitFor();
        assert.equal(posts.at(-1).status, 409);
        assert.deepEqual(posts.at(-1).pages, newer.pages);
        assert.equal(posts.at(-1).audits, newer.audits);
        await chooser.getByRole('button', {name: /Review pages/}).press('Enter');
        await add.press('Enter');
        await page.waitForURL(new RegExp(base + '/pages/[0-9]+#design$'));
        const accepted = posts.at(-1);
        assert.equal(accepted.pages.length, newer.pages.length + 1);
        const replay = await fixture({path, method: 'POST', form: accepted.form});
        assert.equal(replay.status, 409);
        assert.deepEqual(replay.pages, accepted.pages);
        assert.equal(replay.audits, accepted.audits);
    });
}
