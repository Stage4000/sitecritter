import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';

const origin = 'https://article-library.example.test';
const library = '/services/10/articles';
const fixture = fileURLToPath(new URL('./blog-draft-comparison-fixture.php', import.meta.url));

async function visit(t, browser, bootstrap, width, theme, javaScriptEnabled) {
    const context = await browser.newContext({
        viewport: {width, height: 900}, colorScheme: theme, javaScriptEnabled, serviceWorkers: 'block',
    });
    const unexpected = [];
    t.after(async () => {
        await context.close();
        assert.deepEqual(unexpected, [], 'The comparison is read-only and contacts no outside service.');
    });
    await context.route('**/*', route => {
        const request = route.request(), url = new URL(request.url());
        if (request.method() === 'GET') {
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType: 'text/css', body: bootstrap});
            }
            if (url.origin === origin) {
                if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
                if (/^\/assets\/(?:app\.css|panel-product\.css|article-text-limits\.js|article-draft\.js|media-picker\.js)$/.test(url.pathname)) {
                    return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                        body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
                }
                if (/^\/uploads\/service-10\/(stay-hero|table-hero|table-detail)\.webp$/.test(url.pathname)) {
                    const name = url.pathname.split('/').at(-1);
                    return route.fulfill({contentType: 'image/webp',
                        body: readFileSync(new URL('../../public/assets/builder-demos/' + name, import.meta.url))});
                }
                if (/^\/services\/10\/articles(?:\/\d+(?:\/preview)?)?$/.test(url.pathname)) {
                    const data = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php',
                        [fixture, url.pathname + url.search], {encoding: 'utf8'}));
                    return route.fulfill({...data, contentType: 'text/html'});
                }
            }
        }
        unexpected.push([request.method(), url.pathname]);
        return route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(8000);
    await page.goto(origin + library);
    return page;
}

async function activate(locator) {
    await locator.focus();
    assert.ok(await locator.evaluate(el => document.activeElement === el && el.getBoundingClientRect().height >= 43.5));
    await locator.press('Enter');
}

export function registerDraftComparison(getBrowser, bootstrap) {
    test('search and topic filters can be removed independently inside a release group', async t => {
        const page = await visit(t, getBrowser(), bootstrap, 320, 'dark', false);
        await page.goto(origin + library + '?check_release=1&release_filter=changed&q=Dining&topic=Island%20life');
        const titles = () => page.locator('article.message-card h3').allTextContents();
        const activeChanges = count => page.getByRole('link', {name: 'Changed ' + count, exact: true}).getAttribute('aria-current');
        assert.deepEqual(await titles(), ['Dining on the outer islands']);
        await page.getByRole('searchbox', {name: 'Search saved titles or summaries'}).fill('Harbor');
        await activate(page.getByRole('button', {name: 'Filter drafts'}));
        await page.waitForURL(url => url.hash === '#draft-results');
        assert.equal(new URL(page.url()).searchParams.get('release_filter'), 'changed');
        assert.equal(await page.getByRole('heading', {name: 'No drafts match your filters'}).count(), 1);
        const reset = page.getByRole('link', {name: 'Clear search and topic', exact: true});
        assert.equal(await reset.getAttribute('href'), library + '?check_release=1&release_filter=changed#article-selected-release');
        assert.equal(await activeChanges(0), 'page');
        await activate(page.getByRole('link', {name: 'Clear search', exact: true}));
        await page.waitForURL(url => !url.searchParams.has('q'));
        assert.equal(new URL(page.url()).searchParams.get('topic'), 'Island life');
        assert.deepEqual(await titles(), ['Dining on the outer islands', 'Timber houses of the islands']);
        await activate(page.getByRole('link', {name: 'Clear topic', exact: true}));
        await page.waitForURL(url => !url.searchParams.has('topic'));
        assert.equal(await activeChanges(2), 'page');
        assert.deepEqual(await titles(), ['Dining on the outer islands', 'Timber houses of the islands']);
        await page.goto(origin + library + '?check_release=1&release_filter=changed&topic=People');
        assert.equal(await page.getByRole('heading', {name: 'No drafts in this group'}).count(), 1);
        await activate(page.getByRole('link', {name: 'See all matching drafts'}));
        await page.waitForURL(url => !url.searchParams.has('release_filter'));
        assert.deepEqual(await titles(), ['Inside the sail loft']);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    });

    for (const [width, theme, scripts] of [[390, 'light', false], [1440, 'dark', true]]) {
        test(`verified release groups reach earlier drafts and retain the return journey at ${width}px`, {timeout: 60000}, async t => {
            const page = await visit(t, getBrowser(), bootstrap, width, theme, scripts);
            const first = page.locator('article.message-card').first();
            const comparison = page.getByRole('navigation', {name: 'Filter by release version'});
            const link = name => page.getByRole('link', {name, exact: true});
            const group = name => comparison.getByRole('link', {name, exact: true});
            const titles = () => page.locator('article.message-card h3').allTextContents();

            assert.ok((await first.boundingBox()).y < 800);
            assert.equal(await page.locator('#article-draft-2').count(), 0, 'The old draft starts outside the first page.');
            assert.equal(await comparison.count(), 0, 'Opening the library does not check a release.');
            await activate(link('Check selected release'));
            await comparison.waitFor();
            assert.equal(await group('All drafts 32').getAttribute('aria-current'), 'page');
            await activate(group('Changed 2'));
            await page.waitForURL(url => url.searchParams.get('release_filter') === 'changed');
            assert.deepEqual(await titles(), ['Dining on the outer islands', 'Timber houses of the islands']);
            assert.equal(await group('Changed 2').getAttribute('aria-current'), 'page');
            await first.locator('img').evaluate(img => img.decode());
            assert.equal(await first.locator('img').getAttribute('src'), '/uploads/service-10/table-detail.webp');
            await activate(link('Preview saved draft: Timber houses of the islands'));
            await activate(link('Back to draft'));
            const draftForm = page.locator('form[data-article-draft]');
            assert.equal(new URL(await draftForm.getAttribute('action'), origin).searchParams.get('release_filter'), 'changed');
            await activate(link('Back to saved drafts'));
            await page.waitForURL(url => url.hash === '#article-draft-2');
            assert.equal(await page.evaluate(() => document.activeElement.id), 'article-draft-2');
            await activate(link('Change photo for Dining on the outer islands'));
            await page.waitForURL(url => url.hash === '#article-photo');
            const photo = page.locator('#article-photo');
            await photo.waitFor();
            assert.equal(await photo.inputValue(), '31');
            assert.ok(await photo.evaluate(el => el === document.activeElement));
            await activate(link('Back to saved drafts'));
            await activate(group('Not included 28'));
            await activate(link('Older articles'));
            await page.waitForURL(url => url.searchParams.has('before'));
            assert.equal((await titles()).length, 3);
            assert.equal(await group('Not included 28').getAttribute('aria-current'), 'page');
            const same = group('Same version 2');
            const sameUrl = new URL(await same.getAttribute('href'), origin);
            await Promise.all([
                page.waitForURL(sameUrl.href, {waitUntil: 'domcontentloaded'}),
                activate(same),
            ]);
            const expected = ['Inside the sail loft', 'A year at the fish market'];
            for (const name of expected) {
                await page.locator('article.message-card').getByRole('heading', {name, exact: true}).waitFor();
            }
            assert.deepEqual(await titles(), expected);
            assert.ok(!new URL(page.url()).searchParams.has('before'));
            await activate(link('Add photo for Inside the sail loft'));
            await photo.waitFor();
            assert.equal(await photo.inputValue(), '');
            await activate(link('Back to saved drafts'));
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        });
    }
}
