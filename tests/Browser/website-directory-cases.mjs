import {test} from 'node:test';
import {registerSavedReviewCases} from './saved-page-review-cases.mjs';
import {registerSavedPageCases} from './website-saved-page-cases.mjs';
import {registerWordingCases} from './website-wording-cases.mjs';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {mkdirSync, readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';

const origin = 'https://platform.example.test';
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const assets = snapshotUiAssets(fileURLToPath(new URL('../../', import.meta.url)));
assets.set('/assets/sitecritter-guide-mascot.webp', {
    type: 'image',
    contentType: 'image/webp',
    body: readFileSync(new URL('../../public/assets/sitecritter-guide-mascot.webp', import.meta.url)),
});

async function directory(t, browser, {width = 1200, theme = 'light', script = true, saveData = false, allowSave = false} = {}) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./website-directory-fixture.php', import.meta.url))]);
    const lines = createInterface({input: child.stdout, crlfDelay: Infinity})[Symbol.asyncIterator]();
    const completed = once(child, 'exit');
    let stderr = '', pending = Promise.resolve();
    child.stderr.on('data', data => stderr += data);
    function fixture(input) {
        const next = pending.then(async () => {
            child.stdin.write(JSON.stringify(input) + '\n');
            const line = await lines.next();
            assert.equal(line.done, false, stderr);
            return JSON.parse(line.value);
        });
        pending = next.catch(() => {});
        return next;
    }

    const context = await browser.newContext({viewport: {width, height: 980}, colorScheme: theme, javaScriptEnabled: script});
    if (script) await context.addInitScript(({theme, saveData}) => {
        if (window !== window.top) return;
        localStorage.setItem('sitecritter:appearance', theme);
        if (saveData) Object.defineProperty(navigator, 'connection', {value: {saveData}});
    }, {theme, saveData});
    const errors = [], previews = [], saves = [];
    t.after(async () => {
        await context.close();
        await pending;
        child.stdin.end();
        assert.equal((await completed)[0], 0, stderr);
        assert.equal(stderr, '');
        assert.deepEqual(errors, []);
    });
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType: 'text/css', body: bootstrap});
        }
        const asset = localUiResponse(assets, origin, url, request.resourceType());
        if (asset) return route.fulfill(asset);
        // A protected Builder frame can reject a bundled image in Firefox.
        // Only the top-level editor can recover its fixture art. Never serve
        // a fetch from the saved preview, another site or an arbitrary path.
        if (request.resourceType() === 'fetch' && request.method() === 'GET' && url.origin === origin
            && request.frame() === page.mainFrame() && !url.search && !request.headers().referer) {
            const editor = new URL(request.frame().url());
            const photo = /^\/assets\/builder-demos\/(flowers|studio|surf)-(hero|detail)\.webp$/.exec(url.pathname);
            const owner = photo?.[1] === 'surf' ? '/services/9/builder/pages/3' : '/services/10/builder/pages/1';
            if (photo && editor.origin === origin && editor.pathname === owner) {
                const image = localUiResponse(assets, origin, url, 'image');
                assert.ok(image, 'Missing local fixture photo');
                return route.fulfill(image);
            }
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
        if (allowSave && request.method() === 'POST' && url.href === origin + '/services/10/builder/pages/1'
            && request.headers().accept === 'application/json' && saves.length === 0) {
            const response = await fixture({path: url.pathname, save: request.postData(), accept: request.headers().accept});
            saves.push({status: response.status, writes: response.writes});
            return route.fulfill({body: response.body, headers: response.headers, status: response.status});
        }
        if (url.origin === origin && request.method() === 'POST' && /^\/services\/(9|10)\/builder\/canvas$/.test(url.pathname)) {
            const canvas = Object.fromEntries(new URLSearchParams(request.postData()));
            const response = await fixture({path: url.pathname, canvas});
            if (response.status !== 200 || response.writes !== 0) errors.push('Unexpected canvas response ' + response.status);
            return route.fulfill({body: response.body, headers: response.headers, status: response.status});
        }
        if (url.origin !== origin || request.method() !== 'GET' || request.resourceType() !== 'document') {
            errors.push('Unexpected request ' + url.href);
            return route.abort();
        }
        const response = await fixture({path: url.pathname + url.search});
        if (response.writes !== 0) errors.push('Unexpected write while browsing ' + url.pathname);
        if (url.pathname.endsWith('/preview')) {
            previews.push({url: url.href, status: response.status, headers: response.headers, referrer: request.headers().referer});
            if (response.status === 302) {
                // WebKit cannot fulfill an intercepted redirect. Other engines can
                // skip interception on the follow-up. Assert the original redirect,
                // then load its real destination through the same offline fixture.
                const headers = new Headers(response.headers);
                assert.equal(headers.get('location'), '/login');
                const login = await fixture({path: '/login'});
                assert.equal(login.status, 200);
                assert.equal(login.writes, 0);
                assert.match(login.body, /action="\/login"/);
                return route.fulfill({body: login.body, status: login.status, contentType: 'text/html',
                    headers: {...login.headers, 'Content-Security-Policy': "default-src 'none'; form-action 'none'; base-uri 'none'"}});
            }
        }
        await route.fulfill({body: response.body, headers: response.headers, status: response.status, contentType: 'text/html'});
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.setDefaultTimeout(7000);
    const cards = page.locator('.directory-list');
    const fern = cards.getByRole('article', {name: 'Fern & Field'});
    const open = fern.getByRole('button', {name: /Saved homepage/});
    const dialog = page.getByRole('dialog');
    const shot = async name => {
        if (!process.env.WEBSITE_DIRECTORY_SHOTS) return;
        const destination = resolve(process.env.WEBSITE_DIRECTORY_SHOTS);
        mkdirSync(destination, {recursive: true});
        await page.screenshot({path: resolve(destination, name + '-' + width + '-' + theme + '.png'), fullPage: name !== 'preview'});
    };
    return {page, fixture, previews, saves, cards, fern, open, dialog, shot};
}

async function fits(page) {
    const measurements = await page.evaluate(() => ({
        screen: innerWidth, document: document.documentElement.scrollWidth,
        overflow: [...document.querySelectorAll('.site-directory article, .directory-controls, dialog[open], .directory-stage, .dashboard-recent, .dashboard-recent-board, .dashboard-recent-row')]
            .filter(node => node.clientWidth && node.scrollWidth > node.clientWidth + 1)
            .map(node => ({name: node.className || node.tagName, width: node.clientWidth, content: node.scrollWidth}))
    }));
    assert.ok(measurements.document <= measurements.screen, JSON.stringify(measurements));
    assert.deepEqual(measurements.overflow, []);
}

export function registerDirectoryCases(browser, assertContrast) {
    test('Customer domain dates are reachable from Websites without opening a Builder draft', async t => {
        const {page, previews, saves} = await directory(t, browser(), {width: 320, script: false});
        await page.goto(origin + '/websites');
        await fits(page);
        const link = page.getByRole('link', {name: 'Domain dates', exact: true});
        await Promise.all([page.waitForURL(origin + '/websites?view=domains'), link.press('Enter')]);
        await page.getByRole('heading', {name: 'Domain dates', exact: true}).waitFor();
        assert.equal(await page.locator('.dates-row').count(), 3);
        assert.doesNotMatch(await page.content(), /not-yours/);
        assert.equal(await page.getByRole('link', {name: 'View record for fern-field.example.test'}).getAttribute('href'),
            '/services/10#connected-domain-1');
        assert.deepEqual([previews, saves], [[], []]);
    });
    registerSavedPageCases({browser, directory, origin, fits});
    registerWordingCases({browser, directory, origin, fits});
    registerSavedReviewCases({browser, directory, origin, fits, assertContrast});
    for (const [width, theme] of [[320, 'dark'], [390, 'light'], [768, 'dark'], [1200, 'light'], [1440, 'dark']]) {
        test('Dashboard recent designs switch sites, inspect three widths and resume the right editor at ' + width, async t => {
            const {page, dialog, previews, fixture} = await directory(t, browser(), {width, theme});
            await page.goto(origin + '/dashboard');
            const recent = page.getByRole('region', {name: 'Recently updated pages'});
            const inspect = recent.getByRole('button', {name: /Inspect saved page/});
            const picker = recent.getByRole('combobox', {name: 'Choose a recent page'});
            const cover = recent.locator('iframe');
            const active = recent.locator('.dashboard-recent-row:visible');
            const next = recent.getByRole('button', {name: 'Next recent page'});
            await recent.scrollIntoViewIfNeeded();
            await inspect.waitFor();
            assert.equal(previews.length, 1, 'only the selected page is loaded');
            assert.equal(await picker.locator('option').count(), 3);
            assert.equal(await active.locator('h3').innerText(), 'Wedding enquiries');
            assert.equal(await active.locator('.dashboard-recent-meta span').innerText(), 'Draft only');
            assert.equal(await cover.getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await cover.getAttribute('tabindex'), '-1');
            assert.equal(await cover.getAttribute('inert'), '');
            assert.equal(await cover.getAttribute('aria-hidden'), 'true');
            assert.equal(await active.locator('.btn-primary').getAttribute('href'), '/services/10/builder/pages/2#design');
            await fits(page);
            await next.press('Enter');
            await inspect.waitFor();
            assert.ok(await next.evaluate(el => el === document.activeElement));
            assert.equal(await picker.inputValue(), '1');
            assert.equal(await cover.count(), 1);
            assert.match(await active.innerText(), /West Pier Surf/);
            assert.equal(await active.locator('.btn-primary').getAttribute('href'), '/services/9/builder/pages/3#design');
            assert.equal(await active.getByText('All pages').getAttribute('href'), '/services/9/builder');
            assert.equal(await active.getByText('Review & publish').getAttribute('href'), '/services/9/builder/releases');
            await picker.press('End');
            await inspect.waitFor();
            assert.equal(await picker.inputValue(), '2');
            assert.match(await active.innerText(), /Fern & Field/);
            assert.equal(await active.getByRole('link', {name: /^Preview /}).getAttribute('href'), '/services/10/builder/pages/1/preview');
            await inspect.press('Space');
            await dialog.locator('iframe').waitFor({state: 'visible'});
            const url = origin + '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=3&preview_from=dashboard';
            assert.equal(previews.length, 4);
            assert.equal(previews.at(-1).url, url);
            assert.equal(await dialog.getByRole('link', {name: 'Open in new tab'}).getAttribute('href'), url);
            assert.equal(await dialog.getByRole('link', {name: 'Edit page'}).getAttribute('href'), '/services/10/builder/pages/1#design');
            for (const [name, pixels] of [['Desktop', 1200], ['Tablet', 768], ['Phone', 390]]) {
                const button = dialog.getByRole('button', {name});
                await button.press('Space');
                assert.equal(await button.getAttribute('aria-pressed'), 'true');
                assert.equal(Number(await dialog.locator('iframe').getAttribute('width')), pixels);
                await fits(page);
            }
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            assert.ok(await inspect.evaluate(el => document.activeElement === el));
            await next.press('Space');
            await inspect.waitFor();
            assert.equal(await picker.inputValue(), '0');
            await recent.getByRole('button', {name: 'Previous recent page'}).press('Space');
            await inspect.waitFor();
            assert.equal(await picker.inputValue(), '2');
            for (const item of previews) {
                assert.equal(item.status, 200);
                assert.equal(item.referrer, undefined);
                assert.match(item.url, /embedded=1&reviewed_revision=[234]&preview_from=dashboard$/);
                assert.equal(item.headers['Cache-Control'], 'private, no-store');
                assert.match(item.headers['Content-Security-Policy'], /default-src 'none'.*form-action 'none'.*frame-ancestors 'self'/);
            }
            assert.equal((await fixture({path: '/dashboard'})).writes, 0);
            await fixture({control: 'unusual'});
            await page.reload();
            await recent.scrollIntoViewIfNeeded();
            await inspect.waitFor();
            assert.equal(await recent.locator('img').count(), 0);
            assert.match(await active.locator('h3').innerText(), /<img src=/);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await page.emulateMedia({forcedColors: 'active'});
            await fits(page);
        });
    }

    for (const script of [false, true]) {
        test('Dashboard recent designs retain native links without automatic requests with script=' + script, async t => {
            const {page, previews} = await directory(t, browser(), {width: 320, script, saveData: script});
            await page.goto(origin + '/dashboard');
            const recent = page.locator('.dashboard-recent');
            await recent.locator('summary').press('Space');
            assert.equal(await recent.getByRole('link').count(), 6);
            assert.equal(await recent.getByRole('link', {name: /Edit page Home West Pier Surf/}).getAttribute('href'),
                '/services/9/builder/pages/3#design');
            assert.deepEqual(previews, []);
            await fits(page);
        });
    }

    for (const [width, engagement] of [[390, 'focused older link'], [1440, 'opened disclosure'], [320, 'focused first link']]) {
        test('Dashboard recent designs keep an already used native list after a delayed module: ' + engagement, async t => {
            const {page, previews, fixture} = await directory(t, browser(), {width, theme: 'dark'});
            let capture, release;
            const waiting = new Promise(resolve => {capture = resolve;});
            const gate = new Promise(resolve => {release = resolve;});
            await page.route('**/assets/dashboard-recent-pages.js?**', async route => {
                capture();
                await gate;
                await route.fulfill({contentType: 'text/javascript',
                    body: readFileSync(new URL('../../public/assets/dashboard-recent-pages.js', import.meta.url))});
            }, {times: 1});
            await page.goto(origin + '/dashboard', {waitUntil: 'commit'});
            await waiting;
            const recent = page.getByRole('region', {name: 'Recently updated pages'});
            const disclosure = recent.locator('summary');
            const first = recent.getByRole('link', {name: /Edit page Wedding enquiries/});
            const older = recent.getByRole('link', {name: /Edit page Home West Pier Surf/});
            let focused = first;
            if (engagement !== 'focused first link') {
                await disclosure.press('Space');
                await older.waitFor();
                if (engagement === 'focused older link') focused = older;
                else focused = page.locator('a:visible').first();
            }
            try {
                await focused.focus();
                assert.equal(await focused.evaluate(el => el === document.activeElement), true);
                if (engagement === 'opened disclosure') {
                    assert.equal(await focused.evaluate(el => !!el.closest('.dashboard-recent')), false);
                }
            } finally {
                release();
                await page.waitForLoadState('load');
            }
            assert.equal(await focused.evaluate(el => el === document.activeElement), true, 'Late enhancement must not remove the active native control');
            assert.equal(await recent.locator('.dashboard-recent-board').isHidden(), true);
            if (engagement !== 'focused first link') {
                assert.equal(await recent.locator('details').evaluate(el => el.open), true);
                assert.equal(await older.getAttribute('href'), '/services/9/builder/pages/3#design');
                assert.equal(await recent.getByRole('link').count(), 6);
            } else {
                assert.equal(await first.getAttribute('href'), '/services/10/builder/pages/2#design');
                assert.equal(await recent.locator('details').evaluate(el => el.open), false);
            }
            assert.deepEqual(previews, []);
            assert.equal((await fixture({path: '/dashboard'})).writes, 0);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fits(page);
        });
    }

    test('Refreshing a failed dashboard cover returns to the selected site instead of the first page', async t => {
        const {page, previews, fixture} = await directory(t, browser(), {width: 320, theme: 'dark'});
        const recent = page.getByRole('region', {name: 'Recently updated pages'});
        const inspect = recent.getByRole('button', {name: /Inspect saved page/});
        const visible = recent.locator('.dashboard-recent-row:visible');
        const route = origin + '/dashboard?website_status=active';
        await page.goto(route);
        await recent.scrollIntoViewIfNeeded();
        await inspect.waitFor();
        await page.evaluate(() => history.replaceState({other: 'retained'}, ''));
        const current = '/services/9/builder/pages/3';
        await page.route('**' + current + '/preview?**', async request => {
            await request.fulfill({status: 503, contentType: 'text/html', body: '<main>Not a preview</main>'});
        }, {times: 1});
        await recent.getByRole('button', {name: 'Next recent page'}).press('Enter');
        const refresh = recent.getByRole('button', {name: 'Refresh dashboard'});
        await refresh.waitFor();
        assert.equal(await recent.locator('iframe').count(), 0);
        assert.match(await visible.innerText(), /West Pier Surf/);
        await Promise.all([page.waitForNavigation(), refresh.press('Enter')]);
        assert.equal(page.url(), route);
        await recent.scrollIntoViewIfNeeded();
        await inspect.waitFor();
        assert.equal(await visible.locator('.btn-primary').getAttribute('href'), current + '#design');
        assert.deepEqual(await page.evaluate(() => history.state), {other: 'retained'});
        assert.equal(previews.length, 2);
        assert.ok(previews.at(-1).url.startsWith(origin + current + '/preview?'));
        assert.equal(previews.at(-1).status, 200);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await fits(page);
        assert.equal((await fixture({path: '/dashboard'})).writes, 0);
    });

    test('Refreshing a failed dashboard cover drops a page that no longer belongs to the account', async t => {
        const {page, previews, fixture} = await directory(t, browser(), {width: 390});
        const recent = page.getByRole('region', {name: 'Recently updated pages'});
        const inspect = recent.getByRole('button', {name: /Inspect saved page/});
        await page.goto(origin + '/dashboard');
        await recent.scrollIntoViewIfNeeded();
        await inspect.waitFor();
        await fixture({control: 'revoke'});
        await recent.getByRole('button', {name: 'Previous recent page'}).press('Enter');
        const refresh = recent.getByRole('button', {name: 'Refresh dashboard'});
        await refresh.waitFor();
        assert.equal(previews.at(-1).status, 404);
        const count = previews.length;
        await Promise.all([page.waitForNavigation(), refresh.press('Enter')]);
        await recent.scrollIntoViewIfNeeded();
        await inspect.waitFor();
        assert.doesNotMatch(await recent.innerText(), /Fern|Wedding enquiries/);
        assert.match(await recent.innerText(), /West Pier Surf/);
        assert.equal(previews.length, count + 1);
        assert.ok(previews.at(-1).url.startsWith(origin + '/services/9/builder/pages/3/preview?'));
        assert.equal(await page.evaluate(() => history.state?.scRecentRefresh), undefined);
        assert.equal((await fixture({path: '/dashboard'})).writes, 0);
    });

    test('Dashboard recent designs revoke a slow selection and reject a substituted destination', {timeout: 25000}, async t => {
        const {page, previews} = await directory(t, browser());
        const delayed = '**/services/10/builder/pages/2/preview?**';
        let capture;
        const waiting = new Promise(resolve => { capture = resolve; });
        await page.route(delayed, capture, {times: 1});
        await page.goto(origin + '/dashboard', {waitUntil: 'domcontentloaded'});
        const recent = page.locator('.dashboard-recent');
        await recent.scrollIntoViewIfNeeded();
        const request = await waiting;
        const next = recent.getByRole('button', {name: 'Next recent page'});
        await next.press('Enter');
        const inspect = recent.getByRole('button', {name: /Inspect saved page/});
        await inspect.waitFor();
        await request.fulfill({contentType: 'text/html', body: '<main>Superseded</main>'});
        const frame = recent.locator('iframe');
        assert.equal(await frame.count(), 1);
        assert.match(await frame.getAttribute('src'), /services\/9\/builder\/pages\/3\/preview/);
        assert.equal(await frame.contentFrame().getByText('Superseded').count(), 0);
        await recent.locator('[data-preview]').last().evaluate(row => row.dataset.preview = 'https://untrusted.invalid/');
        await next.press('Enter');
        await recent.getByRole('button', {name: 'Refresh dashboard'}).waitFor();
        assert.equal(await frame.count(), 0);
        assert.equal(previews.length, 1);
        assert.equal(await recent.locator('.btn-primary:visible').getAttribute('href'), '/services/10/builder/pages/1#design');
    });

    test('Dashboard recent designs respect search, status, visitor access and standalone stale links', async t => {
        const {page, fixture, previews} = await directory(t, browser());
        await page.goto(origin + '/dashboard?service_search=westpier.example.test&website_status=active');
        const recent = page.locator('.dashboard-recent');
        await recent.scrollIntoViewIfNeeded();
        await recent.getByRole('button', {name: /Inspect saved page/}).waitFor();
        assert.equal(await recent.locator('select').count(), 0);
        assert.match(await recent.innerText(), /West Pier Surf/);
        assert.doesNotMatch(await recent.innerText(), /Fern & Field/);
        await page.goto(origin + '/dashboard?website_status=attention');
        assert.equal(await recent.count(), 0);
        assert.equal(previews.length, 1);
        const prefix = '/services/10/builder/pages/1/preview?';
        const path = prefix + 'embedded=1&reviewed_revision=3&preview_from=dashboard';
        for (const invalid of [prefix + 'preview_from=dashboard', path + '&access_preview=active',
            path + '&history_revision=1', path.replace('reviewed_revision=3&', ''), path.replace('embedded=1&', '')]) {
            const result = await fixture({path: invalid});
            assert.equal(result.status, 404);
            assert.equal(result.body, '');
        }
        await fixture({control: 'peer'});
        const stale = await fixture({path});
        assert.equal(stale.status, 409);
        assert.match(stale.body, /href="\/dashboard#dashboard-recent-heading"/);
        assert.doesNotMatch(stale.body, /release review/);
    });

    for (const [control, status] of [['peer', 409], ['revoke', 404], ['signed-out', 302]]) {
        test('Dashboard recent designs discard both previews after ' + control, async t => {
            const {page, fixture, previews, dialog} = await directory(t, browser());
            await page.goto(origin + '/dashboard?service_search=Fern');
            const recent = page.locator('.dashboard-recent');
            await recent.scrollIntoViewIfNeeded();
            const trigger = recent.getByRole('button', {name: /Inspect saved page/});
            await trigger.waitFor();
            await recent.getByRole('button', {name: 'Next recent page'}).press('Enter');
            await trigger.waitFor();
            await fixture({control});
            await trigger.press('Space');
            await dialog.getByText(/Preview unavailable/).waitFor();
            assert.equal(previews.at(-1).status, status);
            assert.equal(await page.locator('iframe').count(), 0);
            assert.equal(await dialog.getByRole('link').count(), 0);
            assert.equal(await dialog.locator('.directory-lens option').count(), 0);
            assert.ok(await dialog.locator('.directory-lens').isHidden());
            await page.keyboard.press('Escape');
            const refresh = recent.getByRole('button', {name: 'Refresh dashboard'});
            await page.locator('.dashboard-recent-state button:focus').waitFor();
            assert.ok(await refresh.evaluate(el => document.activeElement === el));
            if (control === 'peer') {
                await Promise.all([page.waitForNavigation(), refresh.press('Enter')]);
                assert.equal(page.url(), origin + '/dashboard?service_search=Fern');
                await recent.scrollIntoViewIfNeeded();
                await trigger.waitFor();
                assert.equal(previews.at(-1).status, 200);
            }
        });
    }

    for (const [width, theme] of [[320, 'dark'], [390, 'light'], [768, 'dark'], [1200, 'light'], [1440, 'dark']]) {
        test('Website directory opens saved home and resumes the latest page independently at ' + width, async t => {
            const {page, cards, open, fern, dialog, previews, fixture, shot} = await directory(t, browser(), {width, theme});
            const response = await page.goto(origin + '/websites');
            assert.equal(response.headers()['cache-control'], 'private, no-store');
            await open.waitFor();
            assert.equal(await page.locator('[aria-label="Customer management"] [aria-current="page"]').getAttribute('href'), '/websites');
            assert.equal(await page.locator('.directory-back').getAttribute('href'), '/dashboard#websites');
            if (width <= 390) {
                assert.ok((await open.boundingBox()).y < 800, 'The first preview is visible on phones.');
                const toggle = page.getByRole('button', {name: 'Find & filter'});
                assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
                await toggle.press('Enter');
                assert.ok(await page.getByRole('searchbox').evaluate(input => document.activeElement === input));
                await toggle.press('Space');
                assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
                await page.evaluate(() => window.scrollTo(0, 0));
            }
            assert.equal(await cards.getByRole('article').count(), 7);
            assert.doesNotMatch(await page.content(), /Hidden studio|not-yours\.example|Other customer|Garden flowers/);
            assert.match(await fern.innerText(), /Wedding enquiries/);
            assert.equal(await fern.getByRole('link', {name: /Continue editing/}).getAttribute('href'), '/services/10/builder/pages/2#design');
            assert.equal(await fern.getByRole('link', {name: /2 pages in Builder/}).getAttribute('href'), '/services/10/builder#builder-pages');
            assert.equal(await cards.getByRole('link', {name: /Create first page/}).getAttribute('href'), '/services/7/builder/pages/create#design');
            assert.equal(await cards.getByRole('article', {name: /Needle|Slow|City/}).locator('[href*="/builder"]').count(), 0);
            await fits(page);
            await shot('cards');
            const frame = fern.locator('iframe');
            assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.getAttribute('tabindex'), '-1');
            assert.equal(await frame.getAttribute('referrerpolicy'), 'no-referrer');
            assert.equal(await frame.evaluate(node => node.inert), true);
            assert.match(await frame.contentFrame().locator('main').innerText(), /flowers/i);
            await open.press('Enter');
            await dialog.waitFor();
            const enlarged = dialog.locator('iframe');
            await enlarged.waitFor({state: 'visible'});
            assert.equal(await dialog.getByRole('link', {name: 'Edit homepage'}).getAttribute('href'), '/services/10/builder/pages/1#design');
            assert.equal(await dialog.getByRole('link', {name: 'Open in new tab'}).getAttribute('href'),
                origin + '/services/10/builder/pages/1/preview?embedded=1&reviewed_revision=3&preview_from=websites');
            for (const [name, pixels] of [['Desktop', 1200], ['Tablet', 768], ['Phone', 390]]) {
                const device = dialog.getByRole('button', {name});
                await device.press('Space');
                assert.equal(await device.getAttribute('aria-pressed'), 'true');
                assert.equal(await enlarged.contentFrame().locator('body').evaluate(body => body.ownerDocument.defaultView.innerWidth), pixels);
                await fits(page);
            }
            await shot('preview');
            const region = dialog.getByRole('region');
            await region.press('PageDown');
            await page.waitForFunction(() => document.querySelector('.directory-stage').scrollTop > 0);
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            assert.ok(await open.evaluate(button => document.activeElement === button));
            await page.locator('dialog iframe').waitFor({state: 'detached'});
            // A quick move to the layout switch must survive the queued dialog close event.
            await open.press('Enter');
            await enlarged.waitFor({state: 'visible'});
            const list = page.locator('.directory-toolbar').getByRole('link', {name: 'List', exact: true});
            await list.evaluate(link => {
                document.querySelector('dialog.directory-dialog').close();
                link.focus();
            });
            await page.locator('dialog iframe').waitFor({state: 'detached'});
            assert.ok(await list.evaluate(link => document.activeElement === link));
            assert.ok(previews.length >= 2);
            for (const preview of previews) {
                assert.match(preview.url, /\/services\/(10\/builder\/pages\/1|9\/builder\/pages\/3)\/preview\?embedded=1&reviewed_revision=[34]&preview_from=websites$/);
                assert.equal(preview.status, 200);
                assert.equal(preview.referrer, undefined);
                assert.equal(preview.headers['Cache-Control'], 'private, no-store');
                assert.match(preview.headers['Content-Security-Policy'], /default-src 'none'.*form-action 'none'.*frame-ancestors 'self'/);
            }
            assert.equal((await fixture({path: '/websites'})).writes, 0);
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fits(page);
            await fixture({control: 'unusual'});
            await page.reload();
            assert.equal(await page.locator('.directory-site img').count(), 0);
            assert.match(await cards.innerText(), /<img src=/);
            await fits(page);
        });
    }

    test('Website directory can repeatedly cross the compact breakpoint without dropping resize notifications', async t => {
        const {page} = await directory(t, browser(), {width: 1440, saveData: true});
        const errors = [];
        await page.exposeFunction('recordLayoutError', message => errors.push(message));
        await page.addInitScript(() => window.addEventListener('error', event => window.recordLayoutError(event.message)));
        await page.goto(origin + '/websites');
        const toggle = page.locator('.directory-toggle');
        const search = page.locator('#directory-search');
        for (const width of [390, 1440, 320, 1440]) {
            await page.setViewportSize({width, height: 900});
            await (width < 700 ? toggle : search).waitFor({state: 'visible'});
            assert.equal(await toggle.isVisible(), width < 700);
            assert.equal(await search.isVisible(), width >= 700);
            await fits(page);
        }
        assert.deepEqual(errors, []);
    });

    test('Website directory keeps focused search and draft controls across compact resize', async t => {
        const {page, cards, previews, fixture} = await directory(t, browser(), {width: 390, saveData: true});
        await page.goto(origin + '/websites');
        const toggle = page.getByRole('button', {name: 'Find & filter'});
        const search = page.getByRole('searchbox');
        const tool = page.getByLabel('Open in', {exact: true});
        await toggle.waitFor();
        assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
        await page.setViewportSize({width: 1440, height: 980});
        await search.waitFor();
        await search.fill('Fern');
        await tool.selectOption('messages');
        await search.focus();
        await page.setViewportSize({width: 390, height: 980});
        await toggle.waitFor();
        assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
        assert.equal(await search.evaluate(input => input === document.activeElement), true);
        assert.equal(await search.inputValue(), 'Fern');
        assert.equal(await tool.inputValue(), 'messages');
        assert.equal(await cards.getByRole('article').count(), 7, 'No search submitted during resize');
        await fits(page);
        await search.press('Enter');
        await page.waitForURL(url => url.searchParams.get('q') === 'Fern' && url.searchParams.get('tool') === 'messages');
        await page.locator('#website-results:focus').waitFor({state: 'attached'});
        assert.equal(await cards.getByRole('article').count(), 1);
        assert.equal(await cards.getByRole('link', {name: /Messages/}).getAttribute('href'), '/services/10/forms');
        assert.deepEqual(previews, []);
        assert.equal((await fixture({path: '/websites'})).writes, 0);
    });

    test('Website directory replaces a hidden compact toggle focus without stealing unrelated focus', async t => {
        const {page, cards, previews} = await directory(t, browser(), {width: 390, theme: 'dark', saveData: true});
        await page.goto(origin + '/websites');
        const toggle = page.locator('.directory-toggle');
        const search = page.getByRole('searchbox');
        await toggle.waitFor();
        await toggle.focus();
        await page.setViewportSize({width: 1440, height: 980});
        await toggle.waitFor({state: 'hidden'});
        assert.equal(await search.evaluate(input => input === document.activeElement), true);
        await page.setViewportSize({width: 390, height: 980});
        await toggle.waitFor();
        assert.equal(await search.evaluate(input => input === document.activeElement), true);
        await toggle.press('Space');
        assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
        const listing = page.locator('.directory-toolbar').getByRole('link', {name: 'List', exact: true});
        await listing.focus();
        await page.setViewportSize({width: 1440, height: 980});
        await toggle.waitFor({state: 'hidden'});
        assert.equal(await listing.evaluate(link => link === document.activeElement), true);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await page.setViewportSize({width: 390, height: 980});
        await toggle.waitFor();
        assert.equal(await toggle.getAttribute('aria-expanded'), 'false', 'Explicit collapse persists for unrelated focus');
        assert.equal(await listing.evaluate(link => link === document.activeElement), true);
        assert.equal(await cards.getByRole('article').count(), 7);
        assert.deepEqual(previews, []);
        await fits(page);
    });

    for (const [width, script, theme] of [[320, false, 'light'], [1440, true, 'dark']]) {
        test('Website directory offers the right setup step without replacing a selected tool at ' + width, async t => {
            const {page, cards} = await directory(t, browser(), {width, theme, script, saveData: true});
            await page.goto(origin + '/websites');
            const pending = cards.getByRole('article', {name: 'Acorn Tools'});
            const paused = cards.getByRole('article', {name: 'Slow Travel'});
            const held = cards.getByRole('article', {name: 'City Coffee'});
            const status = pending.getByRole('link', {name: /Check setup status/});
            for (const layout of ['cards', 'list']) {
                if (layout === 'list') {
                    await page.locator('.directory-toolbar').getByRole('link', {name: 'List', exact: true}).press('Enter');
                    await page.waitForURL(url => url.searchParams.get('layout') === 'list');
                }
                assert.equal(await status.count(), 1, 'A queued site needs a direct route to setup progress.');
                assert.equal(await status.getAttribute('href'), '/services/6#website');
                for (const [site, id] of [[held, 4], [paused, 5]]) {
                    const hold = site.getByRole('link', {name: /Review hold/});
                    assert.equal(await hold.getAttribute('href'), '/services/' + id + '#service-hold');
                    assert.equal(await site.locator('a[href*="/builder"]').count(), 0);
                }
                const overview = pending.getByRole('link', {name: /Overview/});
                assert.equal(await overview.getAttribute('href'), '/services/6');
                await overview.focus();
                await page.keyboard.press('Tab');
                assert.ok(await status.evaluate(el => el === document.activeElement));
                assert.doesNotMatch(await page.content(), /Hidden studio|Other customer/);
                await fits(page);
                await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
                await fits(page);
                await page.evaluate(() => document.documentElement.style.removeProperty('font-size'));
            }
            await page.goto(origin + '/websites?tool=health');
            assert.equal(await pending.getByRole('link', {name: /Launch checklist/}).getAttribute('href'), '/services/6#site-health');
            assert.equal(await status.count(), 0);
            await page.goto(origin + '/websites?tool=connect-domain');
            assert.equal(await pending.getByRole('link', {name: /Review domain setup/}).getAttribute('href'), '/services/6#primary-domain');
            assert.equal(await held.getByRole('link', {name: /Review domain setup/}).getAttribute('href'), '/services/4#primary-domain');
        });
    }

    for (const script of [false, true]) {
        test('Website directory native search, filters and layout preserve the selected destination with script=' + script, async t => {
            const {page, cards, previews} = await directory(t, browser(), {width: 390, script, saveData: true});
            await page.goto(origin + '/websites?tool=messages');
            assert.equal(await cards.locator('a.directory-preview').count(), 2);
            const choose = async (name, key, value) => {
                const link = page.locator('.directory-toolbar').getByRole('link', {name, exact: true});
                await link.press('Enter');
                await page.waitForURL(url => url.searchParams.get(key) === value && url.hash === '#website-results');
                await page.locator('#website-results:focus').waitFor({state: 'attached'});
                assert.equal(await link.getAttribute('aria-current'), 'true');
                assert.equal(await page.getByLabel('Open in', {exact: true}).inputValue(), 'messages');
            };
            await choose('List', 'layout', 'list');
            await choose('In Builder', 'show', 'builder');
            assert.equal(await cards.getByRole('article').count(), 3);
            const search = page.getByRole('searchbox');
            await search.fill('#10');
            await search.press('Enter');
            await page.waitForURL(url => url.searchParams.get('q') === '#10');
            assert.equal(await cards.getByRole('article').count(), 1);
            assert.equal(await cards.getByRole('link', {name: /Messages/}).getAttribute('href'), '/services/10/forms');
            await choose('Cards', 'layout', null);
            assert.equal(await search.inputValue(), '#10');
            await choose('Needs attention', 'show', 'attention');
            await page.getByText('No websites match', {exact: false}).waitFor();
            await page.getByRole('link', {name: 'Clear search'}).press('Enter');
            await page.waitForURL(url => !url.searchParams.has('q'));
            assert.equal(await cards.getByRole('article').count(), 2);
            assert.equal(await cards.locator('[href$="/forms"]').count(), 0);
            await choose('In setup', 'show', 'setup');
            assert.equal(await cards.getByRole('article').count(), 1);
            assert.equal(await cards.locator('a.directory-preview').count(), 0);
            assert.deepEqual(previews, []);
            await fits(page);
        });
    }

    test('Website directory sidebar, paging, layout and recovery keep only valid scoped parameters', async t => {
        const {page, cards, fixture, previews} = await directory(t, browser());
        await fixture({control: 'many'});
        await page.goto(origin + '/services/10/switch-website?tool=messages');
        await page.getByRole('navigation', {name: 'Customer management'}).getByRole('link', {name: 'Websites', exact: true}).press('Enter');
        await page.waitForURL(origin + '/websites');
        await page.getByRole('link', {name: 'In setup', exact: true}).press('Enter');
        await page.waitForURL(/show=setup/);
        await page.getByLabel('Open in', {exact: true}).selectOption('health');
        await page.getByRole('searchbox').fill('Agency & Design');
        await page.getByRole('searchbox').press('Enter');
        await page.waitForURL(url => url.searchParams.get('q') === 'Agency & Design');
        assert.equal(await cards.getByRole('article').count(), 12);
        await page.getByRole('link', {name: 'Older websites'}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('older') === '107');
        assert.equal(await cards.getByRole('article').count(), 3);
        await page.locator('.directory-toolbar').getByRole('link', {name: 'List', exact: true}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('layout') === 'list');
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), {
            layout: 'list', show: 'setup', tool: 'health', older: '107', q: 'Agency & Design'
        });
        assert.equal(await cards.getByRole('article').count(), 3);
        assert.equal(await cards.getByRole('link', {name: /Launch checklist/}).first().getAttribute('href'), '/services/105#site-health');
        await page.getByRole('link', {name: 'Newer websites'}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('newer') === '105');
        assert.equal(await cards.getByRole('article').count(), 12);
        await page.goto(origin + '/websites?show=setup&layout=list&older[]=13&return=https://outside.invalid');
        await page.getByRole('alert').filter({hasText: 'list position'}).waitFor();
        const first = page.getByRole('link', {name: 'First page'});
        assert.equal(await first.getAttribute('href'), '/websites?show=setup&layout=list#website-results');
        await first.press('Enter');
        await cards.waitFor();
        assert.deepEqual(previews, []);
    });

    test('Website directory returns a stale standalone homepage preview to Websites without JavaScript', async t => {
        const {page, fern, fixture, previews} = await directory(t, browser(), {width: 390, script: false});
        await page.goto(origin + '/websites?q=%2310');
        const saved = fern.getByRole('link', {name: /Saved homepage/});
        const before = await saved.getAttribute('href');
        await fixture({control: 'peer'});
        const [tab] = await Promise.all([page.context().waitForEvent('page'), saved.press('Enter')]);
        await tab.getByRole('heading', {name: 'Saved preview changed'}).waitFor();
        assert.equal(previews.at(-1).status, 409);
        assert.equal(previews.at(-1).headers['Cache-Control'], 'private, no-store');
        assert.match(previews.at(-1).headers['Content-Security-Policy'], /frame-ancestors 'self'/);
        assert.match(await tab.getByRole('main').innerText(), /homepage changed.*Nothing was published/s);
        const back = tab.getByRole('link', {name: 'Return to Websites', exact: true});
        assert.equal(await back.getAttribute('href'), '/websites');
        await back.press('Enter');
        await tab.waitForURL(origin + '/websites');
        const refreshed = tab.getByRole('article', {name: 'Fern & Field'}).getByRole('link', {name: /Saved homepage/});
        assert.notEqual(await refreshed.getAttribute('href'), before);

        const normal = before.replace('&preview_from=websites', '');
        for (const path of [normal, normal + '&preview_from=https%3A%2F%2Foutside.invalid',
            before.replace('embedded=1', 'embedded=0')]) {
            const response = await fixture({path});
            assert.equal(response.status, 409);
            assert.match(response.body, /Reopen the release review/);
            assert.doesNotMatch(response.body, /Return to Websites|outside\.invalid/);
        }
        await fixture({control: 'revoke'});
        const revoked = await fixture({path: before});
        assert.equal(revoked.status, 404);
        assert.doesNotMatch(revoked.body, /Return to Websites|Fern & Field/);
    });

    test('Website directory removes a failed thumbnail without obscuring the rest of the site', async t => {
        const {page, fern} = await directory(t, browser());
        await page.route('**/pages/1/preview?*', route => route.fulfill({
            status: 404, contentType: 'text/html', body: '<main>Private error detail</main>',
        }));
        await page.goto(origin + '/websites?q=%2310');
        await fern.getByRole('link', {name: 'Refresh websites'}).waitFor();
        assert.equal(await fern.locator('iframe').count(), 0);
        assert.doesNotMatch(await page.content(), /Private error detail/);
        assert.equal(await fern.getByRole('link', {name: /Overview/}).getAttribute('href'), '/services/10');
    });

    for (const [control, status] of [['peer', 409], ['revoke', 404], ['signed-out', 302]]) {
        test('Website directory rejects a fresh preview after ' + control, async t => {
            const {page, open, dialog, fixture, previews} = await directory(t, browser());
            await page.goto(origin + '/websites?q=%2310');
            await open.waitFor();
            await fixture({control});
            await open.press('Enter');
            await dialog.getByText(/Preview unavailable/).waitFor();
            assert.equal(await dialog.locator('iframe').count(), 0);
            assert.equal(previews.at(-1).status, status);
            await dialog.getByRole('button', {name: 'Close'}).press('Enter');
            await dialog.waitFor({state: 'hidden'});
            await page.locator('.directory-cover a:focus').waitFor();
            assert.equal(await page.locator('.site-directory iframe').count(), 0);
            const refresh = page.getByRole('link', {name: 'Refresh websites'});
            assert.equal(await refresh.getAttribute('href'), '/websites?q=%2310');
            if (control === 'revoke') {
                await refresh.press('Enter');
                await page.getByText('No websites match', {exact: false}).waitFor();
                assert.equal(await page.locator('.directory-preview').count(), 0);
            }
        });
    }
}
