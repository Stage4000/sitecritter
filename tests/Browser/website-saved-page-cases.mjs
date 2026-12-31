import {test} from 'node:test';
import assert from 'node:assert/strict';

const library = '/websites?view=pages';
const home = '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=3&preview_from=pages';

export function registerSavedPageCases({browser, directory, origin, fits}) {
    for (const [width, theme] of [[320, 'dark'], [390, 'light'], [768, 'dark'], [1200, 'light'], [1440, 'dark']]) {
        test('Saved pages open the matching site, version and editor at ' + width, async t => {
            const {page, cards, dialog, fixture, previews, shot} = await directory(t, browser(), {width, theme});
            await fixture({control: 'versions'});
            const result = await page.goto(origin + library);
            assert.equal(result.headers()['cache-control'], 'private, no-store');
            assert.equal(await page.locator('.site-customer-nav [aria-current]').getAttribute('href'), library);
            const articles = cards.getByRole('article');
            assert.equal(await articles.count(), 3);
            assert.deepEqual(await cards.locator('.directory-state').allTextContents(),
                ['Published revision', 'Unpublished edits', 'Draft only']);
            assert.doesNotMatch(await page.content(), /Hidden studio|Other customer|not-yours\.example|Garden flowers/);
            await page.locator('.library-guide summary').press('Enter');
            await page.getByText(/means a different version/).waitFor();
            await fits(page);
            await page.locator('.library-guide summary').press('Space');
            const fern = cards.getByRole('article', {name: 'Home Fern & Field #10'});
            const open = fern.getByRole('button', {name: /Preview/});
            await fern.scrollIntoViewIfNeeded();
            await open.waitFor();
            assert.equal(await fern.locator('iframe').getAttribute('src'), origin + home);
            assert.match(await fern.frameLocator('iframe').locator('main').innerText(), /flowers/i);
            const wedding = cards.getByRole('article', {name: /Wedding enquiries/});
            assert.equal(await wedding.locator('.btn-primary').getAttribute('href'), '/services/10/builder/pages/2#design');
            assert.equal(await wedding.locator('.btn-outline-secondary').getAttribute('href'), '/services/10/builder/releases');
            await fits(page);
            await shot('saved-pages');
            await open.press('Enter');
            await dialog.locator('footer:visible').waitFor();
            assert.equal(await dialog.locator('h2').textContent(), 'Home · Fern & Field #10');
            assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
            assert.ok(await dialog.locator('iframe').evaluate(frame => frame.inert));
            assert.equal(await dialog.getByRole('link', {name: 'Edit page'}).getAttribute('href'), '/services/10/builder/pages/1#design');
            assert.equal(await dialog.getByRole('link', {name: 'Open in new tab'}).getAttribute('href'), origin + home);
            for (const [name, pixels] of [['Desktop', 1200], ['Tablet', 768], ['Phone', 390]]) {
                await dialog.getByRole('button', {name}).press('Space');
                assert.equal(await dialog.frameLocator('iframe').locator('html').evaluate(el => el.ownerDocument.defaultView.innerWidth), pixels);
                await fits(page);
            }
            await page.keyboard.press('Escape');
            await open.and(page.locator(':focus')).waitFor();
            for (const preview of previews) {
                assert.equal(preview.status, 200);
                assert.equal(preview.referrer, undefined);
                assert.match(preview.url, /reviewed_revision=[234]&preview_from=pages$/);
                assert.equal(preview.headers['Cache-Control'], 'private, no-store');
                assert.match(preview.headers['Content-Security-Policy'], /default-src 'none'.*form-action 'none'/);
            }
            const list = page.getByRole('navigation', {name: 'Page layout'}).getByRole('link', {name: 'List'});
            await list.press('Enter');
            await page.waitForURL(/layout=list/);
            await page.locator('.directory-rows').waitFor();
            const before = previews.length;
            await wedding.scrollIntoViewIfNeeded();
            await wedding.getByRole('button', {name: /Preview/}).waitFor();
            assert.equal(await page.locator('iframe').count(), 0);
            await fits(page);
            await wedding.getByRole('button', {name: /Preview/}).press('Enter');
            await dialog.locator('footer:visible').waitFor();
            assert.equal(previews.length, before + 1);
            assert.match(await dialog.frameLocator('iframe').locator('main').innerText(), /When is the wedding/);
            assert.ok(await dialog.locator('iframe').evaluate(frame => frame.inert));
            assert.equal(await dialog.locator('footer .btn').getAttribute('href'), '/services/10/builder/pages/2#design');
            await page.keyboard.press('Escape');
            await fixture({control: 'unusual'});
            await page.reload();
            assert.match(await cards.innerText(), /<img src=/);
            assert.equal(await cards.locator('img').count(), 0);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fits(page);
            await page.goto(origin + library);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fits(page);
        });
    }

    for (const script of [false, true]) {
        test('Saved pages recover from an empty search without switching websites, script=' + script, async t => {
            const {page, fixture, cards, previews} = await directory(t, browser(), {width: 320, theme: 'dark', script, saveData: true});
            await fixture({control: 'versions'});
            await page.goto(origin + library + '&layout=list&site=10');
            const search = page.getByRole('searchbox');
            await page.getByLabel('Page version').selectOption('changed');
            await search.fill('Missing page');
            await search.press('Enter');
            await page.getByText(/No saved pages match/).waitFor();
            assert.equal(await page.getByRole('link', {name: /Create page/}).count(), 0);
            await fits(page);
            const reset = page.getByRole('link', {name: 'Show all pages for website #10'});
            assert.equal(await reset.getAttribute('href'), library + '&layout=list&site=10#website-results');
            await reset.press('Enter');
            await page.waitForURL(origin + library + '&layout=list&site=10#website-results');
            assert.equal(await search.inputValue(), '');
            assert.equal(await page.getByLabel('Page version').inputValue(), 'all');
            assert.equal(await cards.getByRole('article').count(), 2);
            assert.doesNotMatch(await cards.innerText(), /Surf|Hidden studio/);
            assert.equal(await page.getByRole('link', {name: 'Create page · Fern & Field #10'}).getAttribute('href'),
                '/services/10/builder/pages/create#design');
            await page.goto(origin + library + '&site=11');
            await page.getByText('There are no saved pages to show for this website.').waitFor();
            assert.equal(await page.locator('.directory-library a[href*="/services/"]').count(), 0);
            assert.doesNotMatch(await page.locator('.directory-library').innerText(), /Hidden studio/);
            await page.locator('.directory-empty').getByRole('link', {name: 'Choose a website'}).press('Enter');
            await page.waitForURL(origin + '/websites');
            assert.deepEqual(previews, []);
        });

        test('Saved pages preserve scoped native search without automatic previews with script=' + script, async t => {
            const {page, fixture, cards, previews} = await directory(t, browser(), {width: 390, script, saveData: true});
            await fixture({control: 'versions'});
            await page.goto(origin + '/websites');
            await page.locator('.directory-actions').getByRole('link', {name: 'Saved pages'}).press('Enter');
            await page.waitForURL(origin + library);
            const fern = cards.getByRole('article', {name: 'Home Fern & Field #10'});
            assert.equal(await fern.locator('a.directory-preview').getAttribute('href'), home);
            await fern.getByRole('link', {name: /Only this site/}).press('Enter');
            await page.waitForURL(/site=10/);
            assert.equal(await cards.getByRole('article').count(), 2);
            const create = page.getByRole('link', {name: 'Create page · Fern & Field #10'});
            assert.equal(await create.getAttribute('href'), '/services/10/builder/pages/create#design');
            await page.getByLabel('Page version').selectOption('changed');
            const query = page.getByRole('searchbox');
            await query.fill('fern-field.example');
            await query.press('Enter');
            await page.waitForURL(/version=changed/);
            assert.equal(await cards.getByRole('article').count(), 1);
            assert.ok(await fern.isVisible());
            assert.equal(await query.inputValue(), 'fern-field.example');
            await fits(page);
            await query.fill('/contact');
            await query.press('Enter');
            await page.getByText(/No saved pages match/).waitFor();
            assert.equal(await create.count(), 0);
            await page.getByRole('link', {name: 'Try another search'}).press('Enter');
            await query.and(page.locator(':focus')).waitFor();
            await page.getByLabel('Page version').selectOption('draft');
            await query.press('Enter');
            await page.waitForURL(/version=draft/);
            assert.equal(await cards.locator('h3').innerText(), 'Wedding enquiries');
            await page.getByRole('link', {name: 'Search all websites'}).press('Enter');
            await page.waitForURL(url => !url.searchParams.has('site'));
            assert.equal(await query.inputValue(), '/contact');
            assert.equal(await page.getByLabel('Page version').inputValue(), 'draft');
            await page.goto(origin + library + '&site=11');
            assert.equal(await page.getByRole('link', {name: /Create page/}).count(), 0);
            assert.equal(await page.locator('.directory-library a[href*="/services/"]').count(), 0);
            assert.deepEqual(previews, []);
            assert.equal((await fixture({path: library})).writes, 0);
        });
    }

    for (const script of [false, true]) {
        test('Saved pages recover from an empty filter without losing the chosen site or layout, script=' + script, async t => {
            const {page, fixture, cards, previews} = await directory(t, browser(), {width: 320, script, saveData: true});
            await fixture({control: 'versions'});
            const url = origin + library + '&layout=list&site=10';
            await page.goto(url);
            const query = page.getByRole('searchbox', {name: 'Find a page'});
            assert.equal(await query.getAttribute('aria-describedby'), 'library-search-hint');
            assert.equal(await page.locator('#library-search-hint').innerText(), 'Title, path, site or domain');
            await query.fill('/contact');
            await page.getByLabel('Page version').selectOption('changed');
            await page.getByRole('button', {name: 'Search', exact: true}).press('Enter');
            await page.getByText(/No saved pages match/).waitFor();
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            assert.match(await page.locator('#website-results').innerText(), /Unpublished edits/);
            for (const version of ['all', 'draft', 'published', 'changed']) {
                const native = page.getByLabel('Page version');
                await native.selectOption(version);
                const current = page.locator('.library-choice span:visible');
                assert.equal(await current.count(), 1);
                assert.equal(await current.innerText(), await native.locator('option:checked').innerText());
                assert.equal(await current.getAttribute('aria-hidden'), 'true');
                await native.scrollIntoViewIfNeeded();
                assert.ok(await native.evaluate(field => {
                    const r = field.getBoundingClientRect();
                    return document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2) === field;
                }));
                await fits(page);
            }
            await fits(page);
            const retry = page.getByRole('link', {name: 'Search all versions'});
            const scoped = page.getByRole('link', {name: 'Show all pages for website #10'});
            const empty = page.url();
            await retry.press('Enter');
            await page.waitForURL(url + '&q=%2Fcontact#website-results');
            assert.equal(await query.inputValue(), '/contact');
            assert.equal(await page.getByLabel('Page version').inputValue(), 'all');
            assert.equal(await cards.locator('h3').innerText(), 'Wedding enquiries');
            await page.goto(empty);
            await scoped.press('Enter');
            await page.waitForURL(url + '#website-results');
            assert.equal(await query.inputValue(), '');
            assert.equal(await cards.getByRole('article').count(), 2);
            assert.doesNotMatch(await cards.innerText(), /West Pier Surf|Other customer/);
            assert.equal(await retry.count(), 0);
            assert.equal(await scoped.count(), 0);
            assert.deepEqual(previews, []);
            assert.equal((await fixture({path: library})).writes, 0);
        });
    }

    test('Saved pages are searchable from the tool finder and keep filters and position when changing layout', async t => {
        const {page, fixture, cards} = await directory(t, browser());
        await fixture({control: 'page-batch'});
        await page.goto(origin + '/websites?layout=list');
        await page.getByRole('button', {name: 'Find a tool'}).press('Control+k');
        const find = page.getByRole('dialog').getByRole('searchbox');
        await find.fill('unpublished changes');
        await find.press('Enter');
        await page.waitForURL(origin + library);
        await page.goto(origin + library + '&q=Studio%20%26&site=10&version=draft&layout=list&return=https://example.invalid');
        assert.equal(await cards.locator('h3').count(), 12);
        await page.getByRole('link', {name: 'Older pages'}).press('Enter');
        await page.waitForURL(/older=/);
        const position = new URL(page.url()).searchParams.get('older');
        assert.deepEqual(await cards.locator('h3').allTextContents(), ['Studio & work 2', 'Studio & work 1']);
        await page.getByRole('link', {name: 'Cards', exact: true}).press('Enter');
        await page.waitForURL(url => !url.searchParams.has('layout'));
        const params = new URL(page.url()).searchParams;
        assert.deepEqual(Object.fromEntries(params), {view: 'pages', site: '10', version: 'draft', q: 'Studio &', older: position});
        assert.equal(await cards.locator('h3').count(), 2);
        await page.getByRole('link', {name: 'Newer pages'}).press('Enter');
        await page.waitForURL(/newer=/);
        assert.equal(await cards.locator('h3').count(), 12);
        await page.getByRole('link', {name: 'Clear filters'}).press('Enter');
        await page.waitForURL(origin + library + '#website-results');
        await page.goto(origin + library + '&older=01&version=draft');
        await page.getByRole('alert').waitFor();
        assert.equal(await cards.count(), 0);
        await page.getByRole('link', {name: 'Reload first page'}).press('Enter');
        await page.waitForURL(url => !url.searchParams.has('older'));
        assert.equal(await cards.locator('h3').count(), 12);
    });

    for (const [control, status] of [['peer', 409], ['revoke', 404], ['pause', 404], ['hold', 404], ['signed-out', 302]]) {
        test('Saved pages discard stale previews and restore keyboard focus after ' + control, async t => {
            const {page, fixture, cards, dialog, previews} = await directory(t, browser());
            const path = library + '&site=10&q=Home';
            await page.goto(origin + path);
            const open = cards.getByRole('button', {name: /Preview/});
            await open.waitFor();
            await fixture({control});
            await open.press('Enter');
            await dialog.getByText(/Preview unavailable/).waitFor();
            assert.equal(previews.at(-1).status, status);
            if (status === 404) {
                const denied = await fixture({path: home});
                assert.equal(denied.status, 404);
                assert.equal(denied.writes, 0);
                assert.equal(denied.headers['Cache-Control'], 'private, no-store');
                assert.match(denied.headers['Content-Security-Policy'], /default-src 'none'.*frame-ancestors 'self'/);
                assert.equal(denied.body, 'The saved page preview is unavailable. Return to Builder and choose a saved page.');
                const font = await fixture({path: home + '&preview_font=' + 'a'.repeat(64) + '.woff2'});
                assert.equal(font.status, 404);
                assert.equal(font.body, '');
                assert.equal(font.writes, 0);
            }
            assert.equal(await page.locator('iframe').count(), 0);
            assert.equal(await dialog.getByRole('link').count(), 0);
            await page.keyboard.press('Escape');
            const refresh = cards.getByRole('link', {name: 'Refresh saved pages'});
            await refresh.and(page.locator(':focus')).waitFor();
            assert.equal(await refresh.getAttribute('href'), path);
            if (control === 'peer') {
                const stale = await fixture({path: home});
                assert.equal(stale.status, 409);
                assert.match(stale.body, /href="\/websites\?view=pages"/);
                assert.doesNotMatch(stale.body, /homepage|release review/);
                await refresh.press('Enter');
                await open.waitFor();
                assert.notEqual(await cards.locator('iframe').getAttribute('src'), origin + home);
            }
        });
    }

    test('Saved pages preview requires the current revision and embedded visitor mode', async t => {
        const {fixture} = await directory(t, browser());
        await fixture({control: 'members'});
        const response = await fixture({path: home});
        assert.equal(response.status, 200);
        assert.match(response.body, /Join the flower club/);
        assert.doesNotMatch(response.body, /Garden flowers|city weddings/);
        for (const path of [home + '&access_preview=active', home + '&history_revision=1',
            home.replace('reviewed_revision=3&', ''), home.replace('embedded=1&', '')]) {
            const result = await fixture({path});
            assert.equal(result.status, 404);
            assert.equal(result.body, '');
            assert.equal(result.writes, 0);
        }
    });
}
