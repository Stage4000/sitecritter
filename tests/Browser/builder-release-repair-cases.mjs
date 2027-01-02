import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

const origin = 'https://release-review.example.test';
const release = '/services/10/builder/releases';

async function activate(locator) {
    await locator.focus();
    assert.ok(await locator.evaluate(el => document.activeElement === el && el.getBoundingClientRect().height >= 43.5));
    await locator.press('Enter');
}

export {ready as openRelease};

async function ready(t, dependencies, width, scripts, fixture = {}, start = release) {
    const call = dependencies.bridge(t);
    const context = await dependencies.browser().newContext({
        viewport: {width, height: 950}, reducedMotion: 'reduce', javaScriptEnabled: scripts,
        serviceWorkers: 'block', colorScheme: scripts ? 'dark' : 'light',
    });
    const requests = [], unexpected = [];
    t.after(async () => {
        await context.close();
        assert.deepEqual(unexpected, [], 'Reviews and links must stay on the private panel.');
    });
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType: 'text/css', body: dependencies.bootstrap});
        }
        if (url.origin === origin && request.method() === 'GET' && url.pathname === '/assets/builder-visitor-paths.css') {
            return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public/assets/builder-visitor-paths.css', import.meta.url))});
        }
        if (url.origin === origin) {
            if (request.method() === 'GET' && ['/assets/builder-listing-editor.css', '/assets/builder-gallery-comparison.css'].includes(url.pathname)) {
                return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            // The release review can open a native editor in a new tab. Serve
            // only its three shipped, same-origin modules (including the one
            // transitive import), while retaining the unexpected-request check.
            if (request.method() === 'GET' && request.resourceType() === 'script' && url.search === '?v=1' && [
                '/assets/builder-page-copy.js', '/assets/builder-page-address.js', '/assets/builder-listing-editor.js',
            ].includes(url.pathname)) {
                return route.fulfill({contentType: 'application/javascript', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if (request.method() === 'GET' && url.pathname === '/assets/builder-canvas-local-photos.js') {
                return route.fulfill({contentType: 'application/javascript', body: readFileSync(new URL('../../public/assets/builder-canvas-local-photos.js', import.meta.url))});
            }
            if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            if (start !== release && request.method() === 'GET' && request.resourceType() === 'image' && !url.search && [
                '/assets/builder-demos/cover-gardens-detail.webp',
                '/assets/builder-demos/cover-gardens-hero.webp',
                '/assets/builder-demos/cover-courtyard-hero.webp',
                '/assets/builder-demos/cover-courtyard-detail.webp',
                '/assets/builder-demos/cover-flowers-detail.webp',
                '/assets/builder-demos/cover-bakery-hero.webp',
                '/assets/builder-demos/cover-pilates-detail.webp',
                '/assets/builder-demos/cover-stoneware-hero.webp',
            ].includes(url.pathname)) {
                return route.fulfill({contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if (/^\/assets\/(?:builder-(?:website-preview|release-pages)\.(?:css|js)|builder-release-choices\.js|builder-website-(?:document|devices|blocks|links)\.js|builder-(?:canvas-preview|canvas-preview-controls|site-icon)\.js)$/.test(url.pathname)) {
                return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript',
                    body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if (/^\/assets\/(app\.css|panel-product\.css|block-studio\.css|builder-page-copy\.css|sitecritter-guide-mascot\.webp|scenes\/sitecritter-release-scene-v1-640\.webp)$/.test(url.pathname)) {
                return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'image/webp',
                    body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if (start !== release && /^\/assets\/[a-z0-9.-]+\.(?:css|js)$/.test(url.pathname)) {
                return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript',
                    body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if ((start !== release && url.pathname === start && request.method() === 'GET') ||
                /^\/services\/10\/builder\/(?:releases|pages\/\d+(?:\/preview)?)$/.test(url.pathname)) {
                const params = new URLSearchParams(request.postData() || '');
                const form = Object.fromEntries(params);
                if (params.has('omitted[]')) form.omitted = params.getAll('omitted[]');
                const result = await call({method: request.method(), path: url.pathname, query: Object.fromEntries(url.searchParams), form});
                requests.push({path: url.pathname, form, result});
                if (result.location) {
                    return route.fulfill({status: 200, contentType: 'text/html', headers: {refresh: '0;url=' + result.location}, body: ''});
                }
                return route.fulfill({status: result.status, contentType: 'text/html', body: result.body,
                    headers: result.csp ? {'Content-Security-Policy': result.csp} : {}});
            }
        }
        unexpected.push(url.href);
        return route.abort();
    });
    const initial = await call({fixtureMovedDestination: true, ...fixture});
    const page = await context.newPage();
    page.setDefaultTimeout(8000);
    page.on('pageerror', error => unexpected.push(error.message));
    await page.goto(origin + start);
    const button = name => page.getByRole('button', {name, exact: true});
    const link = name => page.getByRole('link', {name, exact: true});
    const submit = async name => {
        const [res] = await Promise.all([page.waitForNavigation(), activate(button(name))]);
        assert.equal(res.status(), 200);
        return requests.at(-1).result;
    };
    const unchanged = result => {
        assert.equal(result.selected.id, initial.selected.id);
        assert.equal(result.revision, initial.revision);
        assert.equal(result.audits, initial.audits);
    };
    return {page, requests, call, button, link, initial, submit, unchanged};
}

export function registerReleaseRepairCases(dependencies) {
    dependencies.test('Long moved addresses wrap in the suggested fix and comparison at 320px with doubled text', async t => {
        const {page, submit, unchanged, initial} = await ready(t, dependencies, 320, false, {fixtureLongMove: true});
        const destination = '/' + 's'.repeat(190);
        const fits = async () => {
            await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        };
        await fits();
        unchanged(await submit('Draft redirect from /rooms to ' + destination));
        await fits();
        const saved = await submit('Save redirect draft');
        assert.equal(saved.selected.id, initial.selected.id);
        assert.deepEqual(await page.locator('#release-page-2 .release-page-diff code').allTextContents(), ['/rooms', destination]);
        await fits();
    });

    dependencies.test('Rechecking the release keeps CSRF and ownership checks and never rebases an older redirect form', async t => {
        const call = dependencies.bridge(t);
        const start = await call({fixtureMovedDestination: true});
        const redirectRules = ['/rooms -> /suites', '/earlier -> /'];
        const fields = {_csrf: 'publication-fixture-token', revision: start.revision,
            redirects: redirectRules.join('\n'), omitted: ['4', '3']};
        const saved = await call({method: 'POST', form: {...fields, action: 'save'}});
        assert.equal(saved.status, 200);
        const recheck = (updates = {}, customer = 1) => call({method: 'POST', customer,
            form: {...fields, revision: saved.revision, action: 'recheck', ...updates}});
        const current = await recheck({omitted: ['3', '4'], redirects: redirectRules.join('\r\n')});
        assert.equal(current.status, 200);
        assert.match(current.body, /data-workspace-unsaved="false"/);
        assert.match(current.body, /value="publish"/);
        const stale = await recheck({revision: start.revision, redirects: '/retain -> /'});
        assert.match(stale.body, /Another save changed this draft/);
        assert.match(stale.body, /readonly>\/retain -&gt; \/<\/textarea>/);
        assert.doesNotMatch(stale.body, /value="publish"/);
        const multibyte = await recheck({redirects: 'é'.repeat(4097)});
        assert.ok(multibyte.body.includes('é'.repeat(4097)));
        assert.doesNotMatch(multibyte.body, /value="publish"/);
        const tooLong = await recheck({action: 'save', redirects: 'é'.repeat(4097)});
        assert.equal(tooLong.status, 409);
        assert.ok(tooLong.body.includes('é'.repeat(4097)));
        assert.doesNotMatch(tooLong.body, /value="publish"/);
        const denied = await recheck({_csrf: 'invalid'});
        assert.equal(denied.status, 409);
        assert.equal((await recheck({}, 2)).status, 404);
        const mixed = await recheck({stage_move: 'a'.repeat(64)});
        assert.equal(mixed.status, 409);
        for (const response of [current, stale, multibyte, tooLong, denied, mixed, await call({})]) {
            assert.equal(response.revision, saved.revision);
            assert.equal(response.audits, saved.audits);
            assert.equal(response.selected.id, start.selected.id);
        }
    });

    for (const [width, scripts] of [[390, false], [768, true], [1200, false], [1440, true]]) {
        dependencies.test('A shared moved destination can be staged and checked before explicit selection at ' + width + 'px', async t => {
            const {page, requests, call, button, link, initial, submit, unchanged} = await ready(t, dependencies, width, scripts);
            const checks = page.getByRole('region', {name: 'Saved link checks'});
            const publish = button('Publish checked release');
            assert.ok((await page.getByRole('heading', {name: 'Review saved website'}).boundingBox()).y < 450);
            if (width === 768 || width === 1200) {
                const menu = page.locator('.site-navigation-compact summary');
                await activate(menu);
                assert.ok(await page.locator('.site-navigation-compact [aria-current]').isVisible());
                await activate(menu);
            }
            assert.equal(await publish.count(), 0);
            assert.equal(await page.locator('.release-page-diff').count(), 0, 'No candidate comparison while the checks fail.');
            await activate(link('See what needs fixing'));
            assert.equal(await page.evaluate(() => document.activeElement.id), 'saved-link-checks');
            assert.equal(await checks.locator('.release-link-group').count(), 1);
            assert.deepEqual(await checks.locator('bdi').allTextContents(), ['Explore our rooms', 'Plan your stay']);
            assert.equal(await checks.locator('a[href^="/rooms"]').count(), 0);
            await activate(link('1 link to review on Weekend guide'));
            assert.equal(await page.evaluate(() => document.activeElement.id), 'release-link-1');

            const rules = page.locator('#redirect-rules');
            await rules.fill('/earlier -> /');
            const omission = page.getByLabel('Leave out Terrace dining (/terrace)');
            await omission.check();
            const stage = await submit('Draft redirect from /rooms to /suites');
            unchanged(stage);
            assert.equal(requests.at(-1).form.action, undefined);
            assert.equal(await rules.inputValue(), '/earlier -> /\n/rooms -> /suites');
            assert.ok(await omission.isChecked());
            assert.equal(await publish.count(), 0);
            assert.equal(await page.locator('[name=stage_move]').count(), 0, 'A pending form is never restaged from a stale warning.');
            assert.equal(new URL(page.url()).hash, '#redirect-draft');

            const saved = await submit('Save redirect draft');
            assert.equal(saved.selected.id, initial.selected.id);
            assert.equal(saved.revision, initial.revision + 1);
            assert.ok(await checks.getByText(/Saved redirects cover/).isVisible());
            const diff = page.locator('#release-page-2 .release-page-diff');
            assert.deepEqual(await diff.locator('code').allTextContents(), ['/rooms', '/suites']);
            assert.deepEqual(await diff.locator('dt').allTextContents(), ['Selected', 'In this review']);
            await page.getByRole('checkbox', {name: 'Show changed pages only'}).press('Space');
            assert.deepEqual(await page.locator('#release-page-list li:visible strong').allTextContents(), ['Guest suites']);
            const rechecked = await submit('Recheck saved pages');
            assert.ok(await checks.getByRole('status').isVisible());
            assert.equal(rechecked.selected.id, initial.selected.id);
            assert.equal(rechecked.revision, saved.revision);
            assert.equal(rechecked.audits, saved.audits);
            assert.equal(await page.locator('[data-workspace-unsaved]').getAttribute('data-workspace-unsaved'), 'false');
            assert.ok(await page.getByRole('checkbox', {name: 'Leave out Terrace dining (/terrace)'}).isChecked());
            const current = requests.length;
            await activate(publish);
            assert.equal(requests.length, current, 'A release still requires explicit approval.');
            await page.getByLabel('I approve selecting this reviewed release.').press('Space');
            const selected = await submit('Publish checked release');
            assert.notEqual(selected.selected.id, initial.selected.id);
            const destination = 'https://site.customer-1.invalid/';
            assert.deepEqual(selected.redirects, {
                '/earlier': destination, '/earlier/': destination, '/rooms': destination + 'suites/', '/rooms/': destination + 'suites/',
            });
            const response = await call({admittedRequest: {host: 'site.customer-1.invalid', method: 'GET', target: '/rooms/'}});
            assert.equal(response.status, 308);
            assert.equal(response.headers.Location, 'https://site.customer-1.invalid/suites/');
            assert.equal(await page.locator('.release-page-diff').count(), 0);
            await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        });
    }

    dependencies.test('A native editor fix in another tab can be rechecked without losing pending redirects or exclusions', async t => {
        const {page, requests, call, button, link, initial, submit} = await ready(t, dependencies, 320, false);
        const rules = page.locator('#redirect-rules');
        const omission = page.getByLabel('Leave out Terrace dining (/terrace)');
        await rules.fill('/keep-this -> /suites');
        await omission.check();
        for (const [id, source] of [[1, 'Home (/)'], [3, 'Weekend guide (/guide)']]) {
            const [editor] = await Promise.all([page.waitForEvent('popup'), activate(link('Edit ' + source + ' in a new tab'))]);
            const path = '/services/10/builder/pages/' + id;
            await editor.waitForURL(origin + path);
            editor.setDefaultTimeout(8000);
            assert.equal(await editor.locator('#button_url').inputValue(), '/rooms');
            await editor.locator('#button_url').fill('/suites');
            await Promise.all([
                editor.waitForResponse(r => r.request().method() === 'GET' && r.url() === origin + path),
                editor.locator('#builder-save-button').press('Enter'),
            ]);
            await editor.close();
            const savedVersion = await call({});
            const fresh = await submit('Recheck saved pages');
            assert.equal(fresh.audits, savedVersion.audits);
            assert.equal(fresh.revision, initial.revision);
            assert.equal(fresh.selected.id, initial.selected.id);
            assert.equal(requests.at(-1).form.action, 'recheck');
            assert.match(await page.getByRole('status').innerText(), /Saved pages rechecked\./);
            assert.equal(await rules.inputValue(), '/keep-this -> /suites');
            assert.ok(await omission.isChecked());
            assert.equal(await button('Publish checked release').count(), 0, 'The reviewed release is held until edits are resolved.');
            assert.equal(await page.locator('.release-link-sources li').count(), id === 1 ? 1 : 0);
        }
        await submit('Save redirect draft');
        assert.equal(await button('Publish checked release').count(), 1);
        assert.equal(await page.locator('.release-check-error').count(), 0);
        assert.equal(await page.locator('#release-page-list li[data-page-change]').count(), 3);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    });
}
