import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide a local Bootstrap 5.3.3 stylesheet.');
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const appCss = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const origin = 'https://forum.example.test';
const root = '/services/10/forum';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, width, javaScriptEnabled = true, theme = 'light', textScale = null) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./forum-thread-workflow-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let errors = ''; child.stderr.on('data', bytes => { errors += bytes; });
    let context;
    const pageErrors = [];
    let pending = Promise.resolve();
    const completion = once(child, 'exit');
    t.after(async () => {
        if (context) {
            // Stop new page work, then drain existing handlers without hiding
            // errors. The PHP protocol must stay open until all requests finish.
            for (const openPage of context.pages()) await openPage.close();
            await context.unrouteAll({ behavior: 'wait' });
            await context.close();
        }
        await pending;
        child.stdin.end();
        const [code] = await completion;
        assert.equal(code, 0, errors);
        assert.equal(errors, '');
        assert.deepEqual(pageErrors, []);
    });
    const ready = await lines.next(); assert.equal(JSON.parse(ready.value).ready, true, errors);
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); const line = await lines.next(); assert.equal(line.done, false, errors); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    context = await browser.newContext({ javaScriptEnabled, viewport: { width, height: 950 }, colorScheme: theme });
    if (javaScriptEnabled) await context.addInitScript(theme => {
        try { localStorage.setItem('sitecritter:appearance', theme); } catch { /* Opaque initial popup document. */ }
    }, theme);
    context.on('page', candidate => candidate.on('pageerror', error => pageErrors.push(error.message)));
    const responses = [];
    await context.route('**/*', async route => {
        const req = route.request(); const url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: css });
        assert.equal(url.origin, origin, 'No external requests');
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: textScale === null ? appCss : appCss + '\nhtml {font-size:' + textScale * 100 + '%!important;}' });
        if (url.pathname === '/assets/forum-home.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/forum-home.css', import.meta.url)) });
        if (url.pathname === '/assets/scenes/sitecritter-forum-conversations-v1-1536.webp') return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        if (url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/forum-thread.js') return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/forum-thread.js', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/forum-reply.js') return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/forum-reply.js', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/forum-editor.js') return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/forum-editor.js', import.meta.url), 'utf8') });
        // Keep this suite's native category form/guard coverage; the inline suite exercises the enhancement.
        if (url.pathname === '/assets/forum-category-save.js') return route.fulfill({ status: 404, body: '' });
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });

        assert.ok(/^\/services\/(10|11)\/forum(?:\/[a-z0-9/-]+)?$/.test(url.pathname));
        const result = await fixture({ method: req.method(), path: url.pathname + url.search,
            form: Object.fromEntries(new URLSearchParams(req.postData() || '')) });
        responses.push(result);
        if (result.headers.Location) {
            assert.ok([302, 303].includes(result.status));
            const destination = new URL(result.headers.Location, url);
            assert.equal(destination.origin, origin);
            // Keep the real redirect result in responses; a fresh navigation
            // ensures the follow-up remains intercepted, as in Forms acceptance.
            return route.fulfill({ status: 200, contentType: 'text/html',
                headers: { refresh: `0; url=${destination.href}` }, body: '' });
        }
        return route.fulfill({ status: result.status, headers: { 'content-type': 'text/html', ...(result.headers.Location ? { location: result.headers.Location } : {}) }, body: result.body });
    });
    const page = await context.newPage(); page.setDefaultTimeout(5000);
    return { page, context, fixture, responses };
}

async function keyboard(page, target) {
    const budget = await page.locator('a[href],button,input,select,textarea,summary,[tabindex]').count() + 2;
    for (let i = 0; i < budget && !(await target.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
    assert.ok(await target.evaluate(el => el === document.activeElement), 'Target reachable by Tab');
    assert.ok(await target.evaluate(el => {
        const css = getComputedStyle(el); return el.getBoundingClientRect().height >= 44
            && ((css.outlineStyle !== 'none' && parseFloat(css.outlineWidth) > 0) || css.boxShadow !== 'none');
    }), 'Large visible keyboard focus target');
    await page.keyboard.press('Enter');
}
async function fits(page) { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); }

test('browse threads by category with the keyboard and no JavaScript', async t => {
    const { page, fixture, responses } = await environment(t, 320, false);
    const csrf = { _csrf: 'forum-browser-token' };
    assert.equal((await fixture({ method: 'POST', path: root + '/categories/1', form: {
        ...csrf, action: 'archive', revision: '1' } })).status, 303);
    await page.goto(origin + root + '/threads');
    const summary = page.locator('summary').filter({ hasText: 'Browse threads by category' });
    await keyboard(page, summary);
    const archived = page.getByRole('link', { name: 'Questions <guide> (archived)', exact: true });
    assert.equal(await archived.getAttribute('href'), root + '/threads?category=1');
    assert.equal(await archived.getAttribute('aria-current'), null);
    await fits(page);
    await keyboard(page, archived);
    await page.waitForURL(origin + root + '/threads?category=1');
    await page.getByRole('heading', { name: 'Questions <guide>', exact: true }).waitFor();
    assert.equal(await page.getByRole('link', { name: 'Start a thread', exact: true }).count(), 0);
    await keyboard(page, summary);
    assert.equal(await archived.getAttribute('aria-current'), 'page');
    assert.deepEqual(responses.at(-1).threads, []);
    await fits(page);
});
for (const width of [320, 768, 1280]) {
    test(`private thread cards, recovery and repeated keyboard navigation at ${width}px`, { timeout: 60000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        await page.goto(origin + root + '/threads?category=1');
        await page.getByRole('heading', { name: 'No threads yet' }).waitFor();
        await page.getByRole('link', { name: 'Start a thread', exact: true }).press('Enter');
        const title = '<script>window.forumInjected=true</script>' + 'LongTitle'.repeat(8);
        const body = 'Saved <img src=x onerror=alert(1)>\nSecond line';
        await page.getByLabel('Title', { exact: true }).fill(title);
        await page.getByLabel('Message', { exact: true }).fill(body);
        await keyboard(page, page.getByRole('button', { name: 'Save thread', exact: true }));
        await page.waitForURL(origin + root + '/threads/1');
        const created = responses.find(r => r.status === 303);
        assert.equal(created.threads.length, 1);
        await page.getByRole('heading', { name: 'Saved message', exact: true }).waitFor();
        assert.equal(await page.locator('.forum-description').innerText(), body);
        await page.getByRole('link', { name: 'Back to category threads' }).press('Enter');
        await page.waitForURL(origin + root + '/threads?category=1');
        assert.equal(await page.locator('.forum-thread h2 a').innerText(), title);
        assert.equal(await page.locator('.forum-thread script, .forum-thread img').count(), 0);
        await fits(page);
        await keyboard(page, page.locator('.forum-thread h2 a'));
        await page.waitForURL(origin + root + '/threads/1');
        // A replay of the original form remains a conflict, never another thread.
        const csrf = { _csrf: 'forum-browser-token' };
        const replay = await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            ...csrf, action: 'save', category_revision: '1', create_key: created.threads[0].create_key, title, body } });
        assert.equal(replay.status, 409); assert.equal(replay.threads.length, 1);
        // Competing save interrupts the old editor without discarding rejected text.
        const save = { ...csrf, action: 'save', thread_revision: '1', category_revision: '1', title: 'Saved elsewhere', body };
        assert.equal((await fixture({ method: 'POST', path: root + '/threads/1', form: save })).status, 303);
        await keyboard(page, page.locator('.forum-edit-panel > summary'));
        await page.getByLabel('Title', { exact: true }).fill('Keep my interrupted edit');
        await keyboard(page, page.getByRole('button', { name: 'Save thread', exact: true }));
        await page.getByRole('alert').waitFor();
        assert.equal(responses.at(-1).status, 409);
        assert.equal(await page.getByLabel('Title', { exact: true }).inputValue(), 'Keep my interrupted edit');
        assert.ok(await page.getByRole('button', { name: 'Save thread', exact: true }).isDisabled());
        const fresh = page.getByRole('link', { name: 'Open a fresh copy in a new tab' });
        assert.equal(await fresh.getAttribute('target'), '_blank');
        const [comparison] = await Promise.all([context.waitForEvent('page'), keyboard(page, fresh)]);
        await comparison.getByRole('heading', { name: 'Saved elsewhere', exact: true }).waitFor();
        assert.equal(await page.getByLabel('Title', { exact: true }).inputValue(), 'Keep my interrupted edit');
        await comparison.close();
        page.once('dialog', dialog => dialog.accept());
        await page.getByRole('link', { name: 'Back to category threads' }).press('Enter');
        await page.waitForURL(origin + root + '/threads?category=1');
        // Keyboard navigation into a saved card and back works repeatedly.
        for (let cycle = 0; cycle < 2; cycle++) {
            await keyboard(page, page.locator('.forum-thread h2 a'));
            await page.waitForURL(origin + root + '/threads/1');
            await page.getByRole('link', { name: 'Back to category threads' }).press('Enter');
            await page.waitForURL(origin + root + '/threads?category=1');
        }
        assert.equal((await fixture({ method: 'POST', path: root + '/threads/1', form: {
            ...save, action: 'lock', thread_revision: '2' } })).status, 303);
        assert.equal((await fixture({ method: 'POST', path: root + '/categories/1', form: {
            ...csrf, action: 'archive', revision: '1' } })).status, 303);
        await page.reload();
        await page.getByRole('link', { name: 'Start a thread', exact: true }).waitFor({ state: 'detached' });
        assert.match(await page.locator('.forum-thread').innerText(), /Locked.*Archived category/s);
        assert.equal(await page.locator('.forum-thread script, .forum-thread img').count(), 0);
        for (const accent of ['#ffffff', '#000000', '#ff00ff']) {
            await page.locator('.site-workspace').evaluate((el, value) => el.style.setProperty('--accent', value), accent);
            const colors = await page.locator('.forum-thread').evaluate(el => {
                const css = getComputedStyle(el); return [css.color, css.backgroundColor, css.borderInlineStartColor];
            });
            assert.deepEqual(colors.slice(0, 2), ['rgb(36, 33, 38)', 'rgb(255, 255, 255)']);
            assert.equal(colors[2], { '#ffffff': 'rgb(255, 255, 255)', '#000000': 'rgb(0, 0, 0)', '#ff00ff': 'rgb(255, 0, 255)' }[accent]);
            await fits(page);
        }
        await Promise.all([page.waitForNavigation(), keyboard(page, page.locator('.forum-thread__category a'))]);
        await page.waitForURL(origin + root + '/threads?category=1');
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `threads-${width}.png`), fullPage: true });
        // Actual route denial uses the same persistent SQLite fixture.
        const before = (await fixture({ path: root + '/threads' })).threads;
        assert.equal((await fixture({ path: '/services/11/forum/threads/1' })).status, 404);
        const denied = await fixture({ method: 'POST', actor: 'revoke', path: root + '/threads/1', form: { ...save, thread_revision: '3' } });
        assert.equal(denied.status, 403); assert.deepEqual(denied.threads, before);
        assert.equal(await page.evaluate(() => window.forumInjected), undefined);
    });
}

for (const width of [390, 1280]) {
    test(`saved website accent is safe and consistent across private Forum lists at ${width}px`, { timeout: 60000 }, async t => {
        const { page, fixture, responses } = await environment(t, width);
        const created = await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            _csrf: 'forum-browser-token', action: 'save', category_revision: '1', create_key: 'b'.repeat(32),
            title: 'Theme discussion', body: 'Private saved message' } });
        assert.equal(created.status, 303);
        const savedThreads = created.threads;
        const palette = [
            ['{"accent":"#ffffff","smtp_password":"PRIVATE-THEME-DETAIL"}', 'rgb(255, 255, 255)'],
            ['{"accent":"#000000"}', 'rgb(0, 0, 0)'],
            ['{"accent":"#F0A"}', 'rgb(255, 0, 170)'],
            ['{"accent":"#fff; background:url(https://invalid.test)"}', 'rgb(13, 110, 253)'],
            ['{"accent":"</style><script>window.themeInjected=true</script>"}', 'rgb(13, 110, 253)'],
            ['{', 'rgb(13, 110, 253)'],
            [null, 'rgb(13, 110, 253)'],
        ];
        for (const [theme, expected] of palette) {
            await fixture({ path: root, theme });
            await page.goto(origin + root);
            for (const selector of ['.forum-category', '.forum-thread']) {
                if (selector === '.forum-thread') {
                    await keyboard(page, page.getByRole('link', { name: 'All threads', exact: true }));
                    await page.waitForURL(origin + root + '/threads');
                }
                const colors = await page.locator(selector).first().evaluate(el => {
                    const style = getComputedStyle(el); return [style.borderInlineStartColor, style.color, style.backgroundColor];
                });
                assert.deepEqual(colors, [expected, 'rgb(36, 33, 38)', 'rgb(255, 255, 255)']);
                assert.ok(!(await page.content()).includes('PRIVATE-THEME-DETAIL'));
                assert.equal(await page.evaluate(() => window.themeInjected), undefined);
                await fits(page);
            }
            assert.deepEqual(responses.at(-1).threads, savedThreads);
        }
        // A later valid save recovers without changing discussion data.
        await fixture({ path: root, theme: '{"accent":"#ff00ff"}' });
        await fixture({ path: '/services/11/forum', theme: '{"accent":"#000000"}', themeService: 11 });
        await page.goto(origin + '/services/11/forum');
        assert.equal(await page.locator('.forum-workspace').evaluate(el => el.style.getPropertyValue('--accent')), '#000000');
        await page.goto(origin + root);
        assert.equal(await page.locator('.forum-category').first().evaluate(el => getComputedStyle(el).borderInlineStartColor), 'rgb(255, 0, 255)');
        await keyboard(page, page.getByRole('link', { name: 'All threads', exact: true }));
        await page.waitForURL(origin + root + '/threads');
        await keyboard(page, page.locator('.forum-thread h2 a'));
        await page.waitForURL(origin + root + '/threads/1');
        await page.goBack();
        await page.locator('.forum-thread').waitFor();
        assert.deepEqual(responses.at(-1).threads, savedThreads);
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `saved-theme-${width}.png`), fullPage: true });
    });
}

for (const width of [390, 1280]) {
    test(`thread edits survive canceled navigation and action, then stale recovery at ${width}px`, { timeout: 60000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        const path = root + '/threads/1';
        const csrf = { _csrf: 'forum-browser-token' };
        assert.equal((await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            ...csrf, action: 'save', category_revision: '1', create_key: 'a'.repeat(32), title: 'Saved title', body: 'Saved message' } })).status, 303);
        await page.goto(origin + path);
        await keyboard(page, page.locator('.forum-edit-panel > summary'));
        const title = page.getByLabel('Title', { exact: true });
        await title.fill('Keep this unsaved title');
        await page.getByRole('status').filter({ hasText: 'You have unsaved thread changes.' }).waitFor();
        for (let cycle = 0; cycle < 2; cycle++) {
            const count = responses.length;
            const dialog = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'beforeunload'); await d.dismiss(); });
            await keyboard(page, page.getByRole('link', { name: 'Back to category threads', exact: true })); await dialog;
            assert.equal(await title.inputValue(), 'Keep this unsaved title');
            assert.equal(responses.length, count, 'Canceled departure sends no request');
        }
        const count = responses.length;
        const cancelAction = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'confirm'); assert.match(d.message(), /not be saved/); await d.dismiss(); });
        await keyboard(page, page.getByRole('button', { name: 'Lock thread', exact: true })); await cancelAction;
        assert.equal(responses.length, count, 'Cancel must happen before action POST');
        assert.equal(await title.inputValue(), 'Keep this unsaved title');
        assert.equal((await fixture({ method: 'POST', path, form: { ...csrf, action: 'save', thread_revision: '1', category_revision: '1', title: 'Saved elsewhere', body: 'Current saved message' } })).status, 303);
        await keyboard(page, page.getByRole('button', { name: 'Save thread', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
        assert.ok(await page.getByRole('button', { name: 'Save thread', exact: true }).isDisabled());
        const [fresh] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await fresh.getByRole('heading', { name: 'Saved elsewhere', exact: true }).waitFor();
        assert.equal(await title.inputValue(), 'Keep this unsaved title'); await fresh.close();
        const keep = page.waitForEvent('dialog').then(d => d.dismiss());
        await keyboard(page, page.getByRole('link', { name: 'Back to category threads', exact: true })); await keep;
        await fits(page);
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `thread-retained-${width}.png`), fullPage: true });
        const leave = page.waitForEvent('dialog').then(d => d.accept());
        await keyboard(page, page.getByRole('link', { name: 'Back to category threads', exact: true })); await leave;
        await page.waitForURL(origin + root + '/threads?category=1');
        await keyboard(page, page.locator('.forum-thread h2 a'));
        await page.waitForURL(origin + path);
        await keyboard(page, page.locator('.forum-edit-panel > summary'));
        await title.fill('Intentionally saved title');
        await keyboard(page, page.getByRole('button', { name: 'Save thread', exact: true }));
        await page.getByRole('heading', { name: 'Intentionally saved title', exact: true }).waitFor();
        await keyboard(page, page.locator('.forum-edit-panel > summary'));
        await title.fill('Do not save with lock');
        const allowAction = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'confirm'); await d.accept(); });
        await keyboard(page, page.getByRole('button', { name: 'Lock thread', exact: true })); await allowAction;
        await page.getByRole('button', { name: 'Unlock thread', exact: true }).waitFor();
        assert.equal(await title.inputValue(), 'Intentionally saved title');
        const before = (await fixture({ path })).threads;
        assert.equal(before[0].is_locked, 1);
        assert.equal((await fixture({ path: '/services/11/forum/threads/1' })).status, 404);
        const denied = await fixture({ method: 'POST', path, actor: 'revoke', form: { ...csrf, action: 'save', thread_revision: '4', category_revision: '1', title: 'Denied', body: 'Denied' } });
        assert.equal(denied.status, 403); assert.deepEqual(denied.threads, before);
    });
}

test('new thread saving remains usable without JavaScript', { timeout: 30000 }, async t => {
    const { page, responses } = await environment(t, 390, false);
    await page.goto(origin + root + '/categories/1/threads/new');
    await page.getByLabel('Title', { exact: true }).fill('Saved without JavaScript');
    await page.getByLabel('Message', { exact: true }).fill('Private plain text');
    await keyboard(page, page.getByRole('button', { name: 'Save thread', exact: true }));
    await page.getByRole('heading', { name: 'Saved without JavaScript', exact: true }).waitFor();
    assert.equal(responses.at(-1).threads.length, 1);
    await fits(page);
});

for (const width of [390, 1280]) {
    test(`category and report edit protection with stale recovery at ${width}px`, { timeout: 90000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        const csrf = { _csrf: 'forum-browser-token' };
        const categoryPath = root + '/categories/1';
        async function cancelLeave(link) {
            const count = responses.length;
            const dialog = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'beforeunload'); await d.dismiss(); });
            await keyboard(page, link); await dialog;
            assert.equal(responses.length, count);
        }
        await page.goto(origin + categoryPath);
        const name = page.getByLabel('Category name', { exact: true });
        await name.fill('Keep category <edits>');
        for (let i = 0; i < 2; i++) await cancelLeave(page.getByRole('link', { name: 'Back to categories', exact: true }));
        const count = responses.length;
        const cancelArchive = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'confirm'); await d.dismiss(); });
        await keyboard(page, page.getByRole('button', { name: 'Archive category', exact: true })); await cancelArchive;
        assert.equal(responses.length, count); assert.equal(await name.inputValue(), 'Keep category <edits>');
        await keyboard(page, page.getByRole('button', { name: 'Save category', exact: true }));
        await page.waitForURL(origin + root);
        await page.goto(origin + categoryPath);
        await name.fill('Discard only after confirming');
        const allowArchive = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'confirm'); await d.accept(); });
        await keyboard(page, page.getByRole('button', { name: 'Archive category', exact: true })); await allowArchive;
        await page.waitForURL(origin + root);
        assert.equal(responses.at(-1).categories[0].name, 'Keep category <edits>');
        assert.equal(responses.at(-1).categories[0].is_archived, 1);
        await page.goto(origin + categoryPath);
        await keyboard(page, page.getByRole('button', { name: 'Restore category', exact: true }));
        await page.waitForURL(origin + root);
        await page.goto(origin + categoryPath);
        const current = responses.at(-1).categories[0];
        await name.fill('Retain stale category');
        assert.equal((await fixture({ method: 'POST', path: categoryPath, form: { ...csrf, action: 'save', revision: String(current.revision), name: 'Saved elsewhere', description: 'Current description' } })).status, 303);
        await keyboard(page, page.getByRole('button', { name: 'Save category', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
        assert.equal(await name.inputValue(), 'Retain stale category');
        assert.ok(await page.getByRole('button', { name: 'Save category', exact: true }).isDisabled());
        const [freshCategory] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        assert.equal(await freshCategory.getByLabel('Category name', { exact: true }).inputValue(), 'Saved elsewhere'); await freshCategory.close();
        await cancelLeave(page.getByRole('link', { name: 'Back to categories', exact: true }));
        await fits(page);
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `category-retained-${width}.png`), fullPage: true });
        const leave = page.waitForEvent('dialog').then(d => d.accept());
        await keyboard(page, page.getByRole('link', { name: 'Back to categories', exact: true })); await leave;
        await page.waitForURL(origin + root);
        const revision = responses.at(-1).categories[0].revision;
        await fixture({ method: 'POST', path: categoryPath + '/threads/new', form: { ...csrf, action: 'save', category_revision: String(revision), create_key: 'c'.repeat(32), title: 'Report workflow', body: 'Saved body' } });
        await page.goto(origin + root + '/threads/1/report');
        const reason = page.getByLabel('What should be reviewed?', { exact: true });
        await reason.fill('Review <script> safely');
        await cancelLeave(page.getByRole('link', { name: 'Back to thread', exact: true }));
        assert.equal(await reason.inputValue(), 'Review <script> safely');
        await keyboard(page, page.getByRole('button', { name: 'Save report', exact: true }));
        await page.waitForURL(origin + root + '/reports/1');
        const note = page.getByLabel('Reason for this decision', { exact: true });
        await note.fill('Retain my decision note');
        const decisionForm = { ...csrf, action: 'resolve', revision: '0', thread_revision: '1', category_revision: String(revision), reason: 'Decided in another tab' };
        assert.equal((await fixture({ method: 'POST', path: root + '/reports/1', form: decisionForm })).status, 303);
        await keyboard(page, page.getByRole('button', { name: 'Resolve report', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
        assert.equal(await page.getByLabel('Your note', { exact: true }).inputValue(), 'Retain my decision note');
        const savedDecisions = responses.at(-1).reportDecisions;
        const [freshReport] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await freshReport.getByRole('button', { name: 'Reopen report', exact: true }).waitFor(); await freshReport.close();
        await cancelLeave(page.getByRole('link', { name: 'Back to owner reports', exact: true }));
        await fits(page);
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `report-retained-${width}.png`), fullPage: true });
        const discard = page.waitForEvent('dialog').then(d => d.accept());
        await keyboard(page, page.getByRole('link', { name: 'Back to owner reports', exact: true })); await discard;
        await page.waitForURL(origin + root + '/reports?state=resolved');
        const foreign = await fixture({ path: '/services/11/forum/reports/1' }); assert.equal(foreign.status, 404);
        const denied = await fixture({ method: 'POST', path: root + '/reports/1', roles: ['member'], form: { ...decisionForm, action: 'reopen', revision: '1' } });
        assert.equal(denied.status, 404); assert.deepEqual(denied.reportDecisions, savedDecisions);
        const revoked = await fixture({ method: 'POST', path: categoryPath, actor: 'revoke', form: {
            ...csrf, action: 'save', revision: String(denied.categories[0].revision), name: 'Denied after revocation', description: 'Denied' } });
        assert.equal(revoked.status, 403); assert.deepEqual(revoked.categories, denied.categories);
        assert.deepEqual(revoked.reportDecisions, savedDecisions);

    });
}

test('category and report saving remain usable without JavaScript', { timeout: 30000 }, async t => {
    const { page, fixture } = await environment(t, 390, false);
    await page.goto(origin + root + '/categories/new');
    await page.getByLabel('Category name', { exact: true }).fill('No script category');
    await keyboard(page, page.getByRole('button', { name: 'Save category', exact: true }));
    await page.waitForURL(origin + root);
    await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: { _csrf: 'forum-browser-token', action: 'save', category_revision: '1', create_key: 'd'.repeat(32), title: 'No script report', body: 'Body' } });
    await page.goto(origin + root + '/threads/1/report');
    await page.getByLabel('What should be reviewed?', { exact: true }).fill('No script issue');
    await keyboard(page, page.getByRole('button', { name: 'Save report', exact: true }));
    await page.waitForURL(origin + root + '/reports/1');
    await page.getByLabel('Reason for this decision', { exact: true }).fill('Reviewed without scripts');
    await keyboard(page, page.getByRole('button', { name: 'Resolve report', exact: true }));
    await page.getByRole('button', { name: 'Reopen report', exact: true }).waitFor(); await fits(page);
});

for (const [width, javascript] of [[390, true], [1280, true], [390, false]]) {
    test(`private appearance sample preview at ${width}px javascript=${javascript}`, { timeout: 60000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width, javascript);
        const previewPath = root + '/appearance-preview';
        await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            _csrf: 'forum-browser-token', action: 'save', category_revision: '1', create_key: 'e'.repeat(32), title: 'PRIVATE-THREAD-TITLE', body: 'PRIVATE-OPENING-MESSAGE' } });
        const before = await fixture({ path: previewPath, theme: '{"accent":"#F0A","smtp_password":"PRIVATE-THEME-SETTING"}' });
        await page.goto(origin + root);
        await keyboard(page, page.locator('.site-module-tools > summary'));
        await keyboard(page, page.getByRole('link', { name: 'Preview appearance', exact: true }));
        await page.waitForURL(origin + previewPath);
        await page.getByRole('heading', { name: 'Forum appearance preview', exact: true }).waitFor();
        assert.ok(!(await page.content()).includes('PRIVATE-THREAD-TITLE'));
        assert.ok(!(await page.content()).includes('PRIVATE-OPENING-MESSAGE'));
        assert.ok(!(await page.content()).includes('Questions &lt;guide&gt;'));
        assert.ok(!(await page.content()).includes('PRIVATE-THEME-SETTING'));
        assert.equal(await page.locator('.forum-appearance-preview form, .forum-appearance-preview input, .forum-appearance-preview textarea').count(), 0);
        assert.equal(await page.getByRole('link', { name: 'Edit design in Builder (new tab)', exact: true }).getAttribute('href'), '/services/10/builder');
        assert.equal(await page.getByRole('link', { name: 'Edit design in Builder (new tab)', exact: true }).getAttribute('target'), '_blank');
        // Samples use the actual public rendering in isolated frames, not the removed inline mockup.
        const index = page.frameLocator('#sample-index iframe');
        const category = page.frameLocator('#sample-category iframe');
        const thread = page.frameLocator('#sample-thread iframe');
        for (const frame of [index, category, thread]) {
            await frame.locator('main').waitFor();
            const links = await frame.locator('main a[href]').evaluateAll(items => items.map(a => a.getAttribute('href')));
            assert.ok(links.length > 0, 'The public sample must provide real navigation');
            for (const href of links) assert.match(href, /^#sample-(?:index|category|thread)$/);
        }
        for (let cycle = 0; cycle < 2; cycle++) {
            await keyboard(page, index.getByRole('link', { name: 'Introductions', exact: true }));
            await page.waitForURL(origin + previewPath + '#sample-category');
            await keyboard(page, category.getByRole('link', { name: 'Welcome to the community', exact: true }));
            await page.waitForURL(origin + previewPath + '#sample-thread');
            await page.goBack(); await page.waitForURL(origin + previewPath + '#sample-category');
            await page.goForward(); await page.waitForURL(origin + previewPath + '#sample-thread');
            await keyboard(page, thread.getByRole('navigation', { name: 'Discussion navigation' }).getByRole('link', { name: 'Introductions', exact: true }));
            await page.waitForURL(origin + previewPath + '#sample-category');
        }
        for (const [theme, border] of [['{"accent":"#fff"}', 'rgb(255, 255, 255)'], ['{"accent":"#000"}', 'rgb(0, 0, 0)'], ['{"accent":"#fff; color:red"}', 'rgb(13, 110, 253)']]) {
            await fixture({ path: previewPath, theme });
            await page.goto(origin + previewPath);
            assert.equal(await index.locator('.reading-kicker').evaluate(el => getComputedStyle(el, '::before').backgroundColor), border);
            await fits(page);
        }
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `appearance-${width}-${javascript}.png`), fullPage: true });
        await keyboard(page, page.getByRole('link', { name: 'Close preview', exact: true }));
        await page.waitForURL(origin + root);
        await page.goBack(); await page.getByRole('heading', { name: 'Forum appearance preview', exact: true }).waitFor();
        await keyboard(page, page.getByRole('link', { name: 'Manage community', exact: true }));
        await page.waitForURL(origin + root);
        // Recheck actual selected-site/current-role scope, including a distinct site theme.
        const other = await fixture({ path: '/services/11/forum/appearance-preview', theme: '{"accent":"#abc"}', themeService: 11 });
        assert.equal(other.status, 200); assert.ok(other.body.includes('--accent:#abc'));
        assert.equal((await fixture({ path: previewPath, customer: 2 })).status, 404);
        assert.equal((await fixture({ path: previewPath, roles: ['member'] })).status, 404);
        const final = await fixture({ path: previewPath });
        for (const field of ['categories','threads','replies','decisions','reports','reportDecisions']) assert.deepEqual(final[field], before[field]);
        // A canceled load cannot write; the next authenticated request still previews safely.
        await page.route(origin + previewPath, route => route.abort('failed'), { times: 1 });
        const interrupted = await page.goto(origin + previewPath).then(() => null, error => error);
        assert.ok(interrupted, 'Interrupted preview navigation must reject');
        await page.waitForURL('chrome-error://chromewebdata/', { waitUntil: 'domcontentloaded' });
        await page.goto(origin + previewPath);
        await page.getByRole('heading', { name: 'Forum appearance preview', exact: true }).waitFor();
        assert.equal(responses.at(-1).status, 200); await fits(page);
    });
}

test('start the first private discussion from All threads without opening the category picker', async t => {
    const { page, responses } = await environment(t, 320, false);
    await page.goto(origin + root + '/threads');
    await page.getByRole('heading', { name: 'No threads yet', exact: true }).waitFor();
    const direct = page.getByRole('link', { name: 'Start in Questions <guide>', exact: true });
    assert.equal(await direct.getAttribute('href'), root + '/categories/1/threads/new');
    await fits(page);
    await keyboard(page, direct);
    await page.waitForURL(origin + root + '/categories/1/threads/new');
    await page.getByRole('heading', { name: 'Start a thread', exact: true }).waitFor();
    assert.deepEqual(responses.at(-1).threads, []);
});

test('find private thread titles by category using only the keyboard on a phone', async t => {
    const { page, fixture } = await environment(t, 390, false);
    const create = root + '/categories/1/threads/new';
    const form = await fixture({ path: create });
    const key = form.body.match(/name="create_key" value="([a-f0-9]{32})"/)?.[1];
    assert.ok(key);
    const saved = await fixture({ method: 'POST', path: create, form: {
        _csrf: 'forum-browser-token', action: 'save', category_revision: '1', create_key: key,
        title: 'Searchable title', body: 'Private body'
    } });
    assert.equal(saved.status, 303);
    await page.goto(origin + root + '/threads?category=1');
    await keyboard(page, page.locator('.forum-filter-panel > summary'));
    const search = page.getByRole('searchbox', { name: 'Search thread titles' });
    for (let i = 0; i < 45 && !(await search.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
    assert.ok(await search.evaluate(el => el === document.activeElement));
    await page.keyboard.type('SEARCHABLE');
    await page.keyboard.press('Enter');
    await page.waitForURL(origin + root + '/threads?category=1&lock=&q=SEARCHABLE');
    await page.getByRole('link', { name: 'Searchable title', exact: false }).waitFor();
    await fits(page);
    await keyboard(page, page.locator('.forum-filter-panel > summary'));
    await keyboard(page, page.getByRole('link', { name: 'Clear search', exact: true }));
    await page.waitForURL(origin + root + '/threads?category=1');
});

test('a private thread returns to its previous results while category links reset the cursor without JavaScript', async t => {
    const { page, fixture } = await environment(t, 390, false);
    const create = root + '/categories/1/threads/new';
    const form = await fixture({ path: create });
    const key = form.body.match(/name="create_key" value="([a-f0-9]{32})"/)?.[1];
    assert.ok(key);
    const saved = await fixture({ method: 'POST', path: create, form: {
        _csrf: 'forum-browser-token', action: 'save', category_revision: '1', create_key: key,
        title: 'Offer 50% & more', body: 'Private body'
    } });
    assert.equal(saved.status, 303);
    assert.equal((await fixture({ method: 'POST', path: root + '/categories/new', form: {
        _csrf: 'forum-browser-token', action: 'save', name: 'Second topic', description: 'Synthetic'
    } })).status, 303);
    assert.equal((await fixture({ method: 'POST', path: root + '/categories/2/threads/new', form: {
        _csrf: 'forum-browser-token', action: 'save', category_revision: '1', create_key: 'f'.repeat(32),
        title: 'Another 50% & discussion', body: 'Private body'
    } })).status, 303);
    await page.goto(origin + root + '/threads?q=50%25%20%26&before=99');
    assert.equal(await page.getByRole('link', { name: 'Another 50% & discussion', exact: true }).count(), 1);
    const result = page.getByRole('link', {name:'Offer 50% & more', exact:true});
    await keyboard(page, result);
    await page.waitForURL(url => url.pathname === root + '/threads/1');
    assert.equal(new URL(page.url()).searchParams.get('from'), 'all');
    const back = page.getByRole('link', {name:'Back to thread results', exact:true});
    assert.equal(await back.getAttribute('href'), root + '/threads?q=50%25%20%26&before=99');
    await keyboard(page, back);
    await page.waitForURL(origin + root + '/threads?q=50%25%20%26&before=99');
    assert.equal(await page.getByRole('link', {name:'Another 50% & discussion', exact:true}).count(), 1);
    const category = page.locator('.forum-thread__category').getByRole('link', { name: 'Questions <guide>', exact: true });
    assert.equal(await category.getAttribute('href'), root + '/threads?category=1&q=50%25%20%26');
    for (let i = 0; i < 45 && !(await category.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
    assert.ok(await category.evaluate(el => el === document.activeElement && el.matches(':focus-visible')));
    await page.keyboard.press('Enter');
    await page.waitForURL(origin + root + '/threads?category=1&q=50%25%20%26');
    await keyboard(page, page.locator('.forum-filter-panel > summary'));
    assert.equal(await page.getByRole('searchbox', { name: 'Search thread titles' }).inputValue(), '50% &');
    assert.equal(await page.getByRole('link', { name: 'Offer 50% & more', exact: true }).count(), 1);
    assert.equal(await page.getByRole('link', { name: 'Another 50% & discussion', exact: true }).count(), 0);
    await keyboard(page, result);
    await page.waitForURL(url => url.pathname === root + '/threads/1');
    assert.equal(await back.getAttribute('href'), root + '/threads?category=1&q=50%25%20%26');
    await keyboard(page, back);
    await page.waitForURL(origin + root + '/threads?category=1&q=50%25%20%26');
    await fits(page);
    await page.goto(origin + root + '/threads/1?from=category&q[]=ignored&before=99');
    assert.equal(await page.getByRole('link', {name:'Back to category threads', exact:true}).getAttribute('href'), root + '/threads?category=1');
    const snapshot = await fixture({path:root + '/threads/1'});
    assert.equal((await fixture({path:root + '/threads/1?from=all&q=50%25%20%26', customer:2})).status, 404);
    assert.deepEqual((await fixture({path:root + '/threads/1'})).threads, snapshot.threads);
});

test('invalid Forum search explains recovery without showing unfiltered private threads or pagination', async t => {
    const { page, fixture, responses } = await environment(t, 390, false);
    const search = page.getByRole('searchbox', { name: 'Search thread titles' });
    const clear = page.getByRole('link', { name: 'Clear search', exact: true });
    const invalid = await page.goto(origin + root + '/threads?q%5B%5D=wrong&before=99');
    assert.equal(invalid.status(), 422);
    assert.equal(await search.getAttribute('aria-invalid'), 'true');
    assert.match(await page.getByRole('alert').textContent(), /search could not be run/i);
    assert.equal(await page.getByRole('heading', { name: 'No threads yet', exact: true }).count(), 0);
    assert.equal(await page.getByRole('link', { name: 'Manage categories', exact: true }).count(), 0);
    assert.equal(await clear.getAttribute('href'), root + '/threads');
    await fits(page);
    await keyboard(page, clear);
    await page.waitForURL(origin + root + '/threads');
    await page.getByRole('heading', { name: 'No threads yet', exact: true }).waitFor();
    assert.equal(responses.at(-1).status, 200);

    const create = root + '/categories/1/threads/new';
    const form = await fixture({ path: create });
    const key = form.body.match(/name="create_key" value="([a-f0-9]{32})"/)?.[1];
    assert.ok(key);
    assert.equal((await fixture({ method: 'POST', path: create, form: {
        _csrf: 'forum-browser-token', action: 'save', category_revision: '1',
        create_key: key, title: 'Existing private discussion', body: 'Synthetic message'
    } })).status, 303);
    const rejected = await page.goto(origin + root + '/threads?category=1&q=' + 'x'.repeat(121) + '&before=99');
    assert.equal(rejected.status(), 422);
    await page.getByRole('alert').waitFor();
    assert.equal(await page.getByText('Existing private discussion', { exact: true }).count(), 0);
    assert.equal(await page.getByRole('navigation', { name: 'Thread pages' }).count(), 0);
    assert.equal(await clear.getAttribute('href'), root + '/threads?category=1');
    await keyboard(page, clear);
    await page.waitForURL(origin + root + '/threads?category=1');
    await page.getByRole('link', { name: 'Existing private discussion', exact: true }).waitFor();
    await keyboard(page, page.locator('.forum-filter-panel > summary'));
    assert.equal(await search.getAttribute('aria-invalid'), null);
    assert.equal(responses.at(-1).status, 200);
    await fits(page);
});

for(const [width,javaScriptEnabled] of [[320,false],[390,false],[1280,true]]) {
    test(`triage private Forum lock states across search category paging and return at ${width}px, JS ${javaScriptEnabled}`,{timeout:45000},async t=>{
        const {page,fixture,responses}=await environment(t,width,javaScriptEnabled);
        const csrf={_csrf:'forum-browser-token'};
        for(let id=1;id<=56;id++){
            assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{...csrf,action:'save',category_revision:'1',
                title:'Triage topic '+id,body:'Private discussion '+id,create_key:id.toString(16).padStart(32,'0')}})).status,303);
            if(id%2===1)assert.equal((await fixture({method:'POST',path:root+'/threads/'+id,form:{...csrf,action:'lock',category_revision:'1',thread_revision:'1'}})).status,303);
        }
        const before=responses.length===0?(await fixture({path:root+'/threads'})):responses.at(-1);
        await page.goto(origin+root+'/threads');
        await keyboard(page, page.locator('.forum-filter-panel > summary'));
        await page.getByLabel('Thread lock status',{exact:true}).selectOption('locked');
        await page.getByRole('searchbox',{name:'Search thread titles',exact:true}).fill('Triage topic');
        await Promise.all([page.waitForURL(url=>url.searchParams.get('lock')==='locked'&&url.searchParams.get('q')==='Triage topic'),keyboard(page,page.getByRole('button',{name:'Search',exact:true}))]);
        assert.equal(await page.locator('[data-forum-component="thread-v1"]').count(),25);
        assert.match(await page.getByRole('group',{name:'Applied thread filters'}).innerText(),/Title contains “Triage topic”.*Locked threads/s);
        assert.equal(await page.getByRole('link',{name:'Clear thread filters'}).getAttribute('href'),root+'/threads');
        assert.equal(await page.locator('.forum-filter-count').innerText(),'25 threads on this page');
        if(process.env.FORUM_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.FORUM_SCREENSHOT_DIR,`thread-filters-${width}.png`)});
        assert.equal(await page.getByRole('link',{name:'Triage topic 56',exact:true}).count(),0);await fits(page);
        await page.keyboard.press('Shift+Tab');
        await Promise.all([page.waitForURL(url=>url.searchParams.has('before')),keyboard(page,page.getByRole('link',{name:'Older threads',exact:true}))]);
        const older=page.url();assert.equal(await page.locator('[data-forum-component="thread-v1"]').count(),3);
        await keyboard(page,page.getByRole('link',{name:'Triage topic 1',exact:true}));
        await page.getByRole('heading',{name:'Saved message',exact:true}).waitFor();
        assert.equal(await page.locator('.forum-edit-panel').getAttribute('open'), null);
        const back=page.getByRole('link',{name:'Back to thread results',exact:true});
        const returnUrl=new URL(await back.getAttribute('href'),origin);
        assert.equal(returnUrl.pathname,new URL(older).pathname);
        assert.deepEqual([...returnUrl.searchParams].sort(),[...new URL(older).searchParams].sort());
        await Promise.all([page.waitForURL(url=>url.pathname===returnUrl.pathname&&JSON.stringify([...url.searchParams].sort())===JSON.stringify([...returnUrl.searchParams].sort())),keyboard(page,back)]);
        const directory=page.locator('details').filter({has:page.locator('summary').filter({hasText:'Browse threads by category'})});
        await keyboard(page,directory.locator('summary'));
        await Promise.all([page.waitForURL(url=>url.searchParams.get('category')==='1'&&!url.searchParams.has('before')),keyboard(page,directory.getByRole('link',{name:'Questions <guide>',exact:true}))]);
        assert.equal(new URL(page.url()).searchParams.get('lock'),'locked');
        assert.equal(new URL(page.url()).searchParams.get('q'),'Triage topic');
        await keyboard(page,page.locator('.forum-filter-panel > summary'));
        await Promise.all([page.waitForURL(url=>!url.searchParams.has('lock')),keyboard(page,page.getByRole('link',{name:'Clear lock filter',exact:true}))]);
        assert.equal(new URL(page.url()).searchParams.get('category'),'1');
        await keyboard(page,page.locator('.forum-filter-panel > summary'));
        assert.equal(await page.getByRole('searchbox',{name:'Search thread titles',exact:true}).inputValue(),'Triage topic');
        await page.goto(origin+root+'/threads?category=1&q=Triage%20topic&lock%5B%5D=locked&before=bad');
        assert.equal(responses.at(-1).status,422);assert.equal(await page.locator('[data-forum-component="thread-v1"]').count(),0);
        await page.getByText('No thread results are shown until the filter is corrected.',{exact:false}).waitFor();await fits(page);
        assert.match(await page.getByRole('group',{name:'Applied thread filters'}).innerText(),/Correct a filter to see results/);
        assert.equal(await page.getByRole('link',{name:'Clear thread filters'}).getAttribute('href'),root+'/threads?category=1');
        await Promise.all([page.waitForURL(url=>!url.searchParams.has('lock[]')),keyboard(page,page.getByRole('link',{name:'Clear lock filter',exact:true}))]);
        for(const field of ['threads','categories','replies','reports','decisions','reportDecisions'])assert.deepEqual(responses.at(-1)[field],before[field]);
        await fits(page);
    });
}


for (const [width, javascript, theme] of [[390, false, 'light'], [1440, true, 'dark']]) {
    test(`Forum workspace keeps reading, filters and moderation connected at ${width}px ${theme} JS ${javascript}`, { timeout: 60000 }, async t => {
        const { page, fixture, responses } = await environment(t, width, javascript, theme);
        const csrf = { _csrf: 'forum-browser-token' };
        const seed = await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            ...csrf, action: 'save', category_revision: '1', create_key: 'e'.repeat(32),
            title: 'A private workspace discussion', body: 'Read this saved opening message before editing the discussion.'
        } });
        assert.equal(seed.status, 303);
        const original = seed.threads;
        await page.goto(origin + root + '/threads');
        const tabs = page.getByRole('navigation', { name: 'Forum workspace', exact: true });
        assert.deepEqual(await tabs.getByRole('link').allTextContents(), ['Categories', 'All threads', 'Owner reports']);
        assert.equal(await tabs.getByRole('link', { name: 'All threads', exact: true }).getAttribute('aria-current'), 'page');
        assert.match(await page.locator('.site-module-eyebrow').textContent(), /Forum.*Design shop/);
        assert.equal(await page.locator('.forum-filter-panel').getAttribute('open'), null);
        assert.ok(await page.locator('.forum-thread').first().evaluate(el => el.getBoundingClientRect().top + scrollY < 800), 'Saved discussions appear before long optional controls.');
        if (width === 390) assert.ok(await page.locator('.site-module-header').evaluate(el => el.firstElementChild.getBoundingClientRect().width >= el.getBoundingClientRect().width - 1), 'Mobile site context spans the available width.');
        await keyboard(page, page.locator('.forum-filter-panel > summary'));
        await page.getByRole('searchbox', { name: 'Search thread titles', exact: true }).fill('workspace');
        await keyboard(page, page.getByRole('button', { name: 'Search', exact: true }));
        await page.waitForURL(url => url.searchParams.get('q') === 'workspace');
        assert.equal(await page.locator('.forum-filter-panel').getAttribute('open'), null);
        assert.match(await page.getByRole('group', { name: 'Applied thread filters' }).innerText(), /Title contains “workspace”/);
        await keyboard(page, page.getByRole('link', { name: 'A private workspace discussion', exact: true }));
        await page.getByRole('heading', { name: 'Saved message', exact: true }).waitFor();
        assert.equal(await page.locator('.forum-edit-panel').getAttribute('open'), null);
        assert.equal(await page.getByRole('button', { name: 'Save thread', exact: true }).isVisible(), false);
        assert.ok(await page.locator('#forum-saved-thread').evaluate(el => el.getBoundingClientRect().top + scrollY < 850), 'Reading the saved message has priority over the editor.');
        const back = page.getByRole('link', { name: 'Back to thread results', exact: true });
        assert.equal(new URL(await back.getAttribute('href'), origin).searchParams.get('q'), 'workspace');
        if (process.env.FORUM_WORKSPACE_SCREENSHOTS) {
            mkdirSync(process.env.FORUM_WORKSPACE_SCREENSHOTS, { recursive: true });
            await page.screenshot({ path: resolve(process.env.FORUM_WORKSPACE_SCREENSHOTS, `reading-${width}-${theme}.png`), fullPage: true });
        }
        await keyboard(page, page.getByRole('link', { name: 'Private replies', exact: true }));
        await page.waitForURL(origin + root + '/threads/1/replies');
        assert.equal(await page.locator('.forum-opening-message').getAttribute('open'), null);
        await page.getByRole('heading', { name: 'Saved replies', exact: true }).waitFor();
        await keyboard(page, page.getByRole('link', { name: 'Add reply', exact: true }));
        await page.getByLabel('Reply', { exact: true }).fill('A saved private answer.');
        await keyboard(page, page.getByRole('button', { name: 'Save reply', exact: true }));
        const savedAnswer = page.getByRole('list', { name: 'Saved replies', exact: true }).getByText('A saved private answer.', { exact: true });
        await savedAnswer.waitFor();
        assert.ok(await savedAnswer.evaluate(el => el.getBoundingClientRect().top + scrollY < 950), 'Compact visibility tabs prioritize the saved reply.');
        assert.equal(responses.at(-1).replies.length, 1);
        await keyboard(page, tabs.getByRole('link', { name: 'Owner reports', exact: true }));
        await page.getByRole('heading', { name: 'Owner reports', exact: true }).waitFor();
        assert.equal(await tabs.getByRole('link', { name: 'Owner reports', exact: true }).getAttribute('aria-current'), 'page');
        await page.getByRole('heading', { name: 'No open reports', exact: true }).waitFor();
        assert.deepEqual(responses.at(-1).threads, original);
        assert.deepEqual(responses.at(-1).reports, []);
        await fits(page);
        if (javascript) {
            await page.goto(origin + root + '/threads/1');
            await keyboard(page, page.locator('.forum-edit-panel > summary'));
            const title = page.getByLabel('Title', { exact: true });
            await title.fill('Keep my draft when changing Forum tabs');
            await keyboard(page, page.locator('.forum-edit-panel > summary'));
            const count = responses.length;
            const canceled = page.waitForEvent('dialog').then(async dialog => { assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss(); });
            await keyboard(page, tabs.getByRole('link', { name: 'Owner reports', exact: true })); await canceled;
            assert.equal(new URL(page.url()).pathname, root + '/threads/1');
            assert.equal(await title.inputValue(), 'Keep my draft when changing Forum tabs');
            assert.equal(responses.length, count, 'Canceled Forum navigation neither loses the editor nor sends a mutation.');
        }
        for (const input of [{ customer: 2 }, { roles: ['support'] }, { signedOut: true }]) {
            const denied = await fixture({ path: root + '/threads/1', ...input });
            assert.ok([302, 403, 404].includes(denied.status));
            assert.ok(!denied.body.includes('A private workspace discussion'));
            assert.ok(!denied.body.includes('aria-label="Forum workspace"'));
        }
    });
}

for (const mode of [{ width: 390, js: false, theme: 'light', zoom: true }, { width: 1280, js: true, theme: 'dark', zoom: true }]) {
    test(`opening-message versions preserve content through an explicit keyboard restore at ${mode.width}px ${mode.theme}`, { timeout: 60000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, mode.width, mode.js, mode.theme);
        const csrf = { _csrf: 'forum-browser-token' }; const path = root + '/threads/1';
        const original = 'Earlier <opening> & evidence'; const body = 'Original <script>private()</script>\nA second authored line';
        const create = await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            ...csrf, action: 'save', category_revision: '1', create_key: '9'.repeat(32), title: original, body } });
        assert.equal(create.status, 303);
        assert.equal((await fixture({ method: 'POST', path, form: { ...csrf, action: 'save', thread_revision: '1', category_revision: '1', title: 'Current opening', body: 'Current message' } })).status, 303);
        const protectedState = await fixture({ method: 'GET', path });
        await page.goto(origin + path);
        await keyboard(page, page.locator('.forum-edit-panel > summary'));
        await page.getByLabel('Title', { exact: true }).fill('Unsent draft stays here');
        await page.getByLabel('Message', { exact: true }).fill('Unsent message stays here');
        const versions = page.getByRole('link', { name: 'Saved opening-message versions (new tab)', exact: true });
        const popup = context.waitForEvent('page'); await keyboard(page, versions); const history = await popup; history.setDefaultTimeout(5000);
        await history.waitForURL(origin + path + '?view=versions');
        if (mode.zoom) await history.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await history.getByRole('heading', { name: 'Saved opening-message versions', exact: true }).waitFor();
        await fits(history);
        await keyboard(history, history.getByRole('link', { name: 'Review version 1', exact: true }));
        await history.locator('[data-saved-opening-body]').waitFor();
        assert.equal(await history.locator('[data-saved-opening-title]').innerText(), original);
        assert.equal(await history.locator('[data-saved-opening-body]').innerText(), body);
        assert.equal(await history.locator('[data-saved-opening-body] script, [data-saved-opening-body] img').count(), 0);
        if (mode.zoom) await history.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        const compare = history.locator('#forum-thread-version summary').filter({hasText:'Compare with current opening'}); await keyboard(history, compare);
        assert.equal(await history.locator('[data-current-opening-body]').innerText(), 'Current message');
        await keyboard(history, history.getByRole('button', { name: 'Review restoring this opening', exact: true }));
        await history.getByRole('heading', { name: 'Review restoring this opening', exact: true }).waitFor();
        if (mode.zoom) await history.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        const review = responses.at(-1); assert.equal(review.status, 200); assert.deepEqual(review.versions, protectedState.versions);
        assert.match(await history.locator('#opening-restore-effect').locator('..').innerText(), /Replies, reply visibility decisions and reports are kept/);
        await fits(history);
        if (process.env.FORUM_SCREENSHOT_DIR) { mkdirSync(process.env.FORUM_SCREENSHOT_DIR, { recursive: true }); await history.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `opening-review-${mode.width}-${mode.theme}.png`), fullPage: true }); }
        const confirm = history.getByRole('checkbox', { name: /I have reviewed both openings/ });
        const budget = await history.locator('a[href],button,input,summary').count() + 2;
        for (let i = 0; i < budget && !(await confirm.evaluate(el => el === document.activeElement)); i++) await history.keyboard.press('Tab');
        assert.ok(await confirm.evaluate(el => el === document.activeElement)); await history.keyboard.press('Space');
        await keyboard(history, history.getByRole('button', { name: 'Restore title and message', exact: true }));
        await history.waitForURL(origin + path + '?view=versions&version=3');
        await history.getByRole('heading', { name: 'Saved opening message · version 3', exact: true }).waitFor();
        const saved = responses.at(-1); assert.equal(saved.threads[0].title, original); assert.equal(saved.threads[0].body_text, body);
        assert.equal(saved.threads[0].revision, 3); assert.equal(saved.versions[2].source_revision, 1);
        assert.deepEqual(saved.versions.slice(0, 2), protectedState.versions);
        for (const key of ['reports', 'reportDecisions', 'replies', 'decisions']) assert.deepEqual(saved[key], protectedState[key]);
        assert.equal(await page.getByLabel('Title', { exact: true }).inputValue(), 'Unsent draft stays here');
        assert.equal(await page.getByLabel('Message', { exact: true }).inputValue(), 'Unsent message stays here');
        if (mode.zoom) await history.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await fits(history);
    });
}

test('stale and failed opening restores keep the inspected copy and never repeat an uncertain action', { timeout: 60000 }, async t => {
    const { page, fixture, responses } = await environment(t, 320, false);
    const csrf = { _csrf: 'forum-browser-token' }; const path = root + '/threads/1';
    assert.equal((await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: { ...csrf, action: 'save', category_revision: '1', create_key: '8'.repeat(32), title: 'Earlier title', body: 'Earlier message to keep visible' } })).status, 303);
    assert.equal((await fixture({ method: 'POST', path, form: { ...csrf, action: 'save', thread_revision: '1', category_revision: '1', title: 'Second title', body: 'Second message' } })).status, 303);
    const startReview = async () => {
        await page.goto(origin + path + '?view=versions&version=1');
        await keyboard(page, page.getByRole('button', { name: 'Review restoring this opening', exact: true }));
        await page.getByRole('heading', { name: 'Review restoring this opening', exact: true }).waitFor();
        await page.getByRole('checkbox', { name: /I have reviewed both openings/ }).check();
    };
    await startReview();
    const changed = await fixture({ method: 'POST', path, form: { ...csrf, action: 'save', thread_revision: '2', category_revision: '1', title: 'Peer saved title', body: 'Peer saved message' } });
    await keyboard(page, page.getByRole('button', { name: 'Restore title and message', exact: true }));
    await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
    assert.equal(await page.locator('[data-saved-opening-body]').innerText(), 'Earlier message to keep visible');
    assert.equal(await page.getByRole('button', { name: 'Restore title and message', exact: true }).count(), 0);
    assert.deepEqual(responses.at(-1).versions, changed.versions); await fits(page);
    await startReview(); const before = await fixture({ method: 'GET', path, failVersion: true });
    await keyboard(page, page.getByRole('button', { name: 'Restore title and message', exact: true }));
    await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 503);
    assert.match(await page.getByRole('alert').innerText(), /Do not assume the change failed/);
    assert.deepEqual(responses.at(-1).threads, before.threads); assert.deepEqual(responses.at(-1).versions, before.versions);
    assert.deepEqual(responses.at(-1).audits, before.audits);
    assert.equal(await page.getByRole('button', { name: 'Restore title and message', exact: true }).count(), 0);
    const posts = responses.filter(r => r.status === 503).length;
    await page.getByRole('link', { name: 'Check latest saved versions (new tab)', exact: true }).waitFor();
    assert.equal(responses.filter(r => r.status === 503).length, posts); await fits(page);
});

test('private Forum follow-up works by keyboard without changing locks or losing filters',{timeout:30000},async t=>{
    const {page,context,fixture,responses}=await environment(t,390,false);
    await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
        _csrf:'forum-browser-token',action:'save',category_revision:'1',create_key:'e'.repeat(32),title:'Check this customer question',body:'Still private.'
    }});
    await page.goto(origin+root+'/threads?category=1&lock=unlocked&follow_up=needs&q=Check');
    const applied=page.getByRole('group',{name:'Applied thread filters'});
    assert.match(await applied.innerText(),/Title contains “Check”.*Unlocked threads.*Needs follow-up/s);
    assert.equal(await applied.getByRole('link',{name:'Clear thread filters'}).getAttribute('href'),root+'/threads?category=1');
    assert.equal(await page.locator('.forum-filter-count').innerText(),'1 thread on this page');
    await page.getByRole('link',{name:'Check this customer question',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Thread follow-up',exact:true}).waitFor();
    const stale=await context.newPage();await stale.goto(page.url());
    await page.getByRole('button',{name:'Mark follow-up done',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Mark as needing follow-up',exact:true}).waitFor();
    await stale.getByRole('button',{name:'Mark follow-up done',exact:true}).press('Enter');
    await stale.getByRole('alert').getByText(/follow-up state changed/).waitFor();
    await stale.close();
    assert.equal(await page.getByRole('button',{name:'Lock thread',exact:true}).count(),1);
    const back=page.getByRole('link',{name:'Back to thread results',exact:true});
    const results=new URL(await back.getAttribute('href'),origin);
    assert.equal(results.searchParams.get('q'),'Check');
    assert.equal(results.searchParams.get('lock'),'unlocked');
    assert.equal(results.searchParams.get('follow_up'),'needs');
    await back.press('Enter');
    await page.getByRole('heading',{name:'No matching threads',exact:true}).waitFor();
    await page.getByRole('navigation',{name:'Thread follow-up',exact:true}).getByRole('link',{name:'Follow-up done',exact:true}).press('Enter');
    await page.getByRole('link',{name:'Check this customer question',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Mark as needing follow-up',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Mark follow-up done',exact:true}).waitFor();
    assert.ok(responses.some(r=>r.status===409));
    await page.getByRole('link',{name:'Back to thread results',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'No matching threads',exact:true}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Clear thread filters',exact:true}));
    await page.waitForURL(origin+root+'/threads?category=1');
    assert.equal(await page.getByRole('group',{name:'Applied thread filters'}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Check this customer question',exact:true}).count(),1);
    await fits(page);
});

test('canceling a Forum follow-up action keeps the unsaved opening draft',{timeout:30000},async t=>{
    const {page,fixture,responses}=await environment(t,390,true);
    await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
        _csrf:'forum-browser-token',action:'save',category_revision:'1',create_key:'f'.repeat(32),title:'Original opening',body:'Original saved message'
    }});
    await page.goto(origin+root+'/threads/1');
    await page.getByText('Edit thread',{exact:true}).filter({visible:true}).first().press('Enter');
    const title=page.getByRole('textbox',{name:'Title',exact:true});
    await title.fill('Keep this unsaved opening');
    const count=responses.length;
    const dismissed=page.waitForEvent('dialog').then(async dialog=>{
        assert.match(dialog.message(),/unsaved thread edits will not be saved/);await dialog.dismiss();
    });
    const finish=page.getByRole('button',{name:'Mark follow-up done',exact:true});
    await finish.press('Enter');await dismissed;
    assert.equal(await title.inputValue(),'Keep this unsaved opening');
    assert.equal(responses.length,count);
    assert.equal(await finish.isVisible(),true);
    await fits(page);
    // Discard only the synthetic draft on test teardown.
    page.on('dialog',dialog=>dialog.accept());
});
test('an unconfirmed new report preserves the reason and offers a read-only owner queue check', { timeout: 30000 }, async t => {
    const { page, context, fixture, responses } = await environment(t, 320, false);
    const thread = root + '/threads/1', path = thread + '/report', queue = root + '/reports';
    const csrf = { _csrf: 'forum-browser-token' };
    await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
        ...csrf, action: 'save', category_revision: '1', create_key: 'd'.repeat(32), title: 'Report recovery', body: 'Saved thread opening',
    } });
    const armed = await fixture({ path, failReport: true });
    const unsafe = await fixture({ path: queue, customer: 2 });
    assert.equal(unsafe.status, 404);
    let browserPosts = 0;
    context.on('request', request => { if (request.method() === 'POST') browserPosts++; });
    await page.goto(origin + path);
    const reason = page.getByLabel('What should be reviewed?', { exact: true });
    const entered = 'Keep this report reason while I check the queue';
    await reason.fill(entered);
    const save = page.getByRole('button', { name: 'Save report', exact: true });
    await keyboard(page, save);
    const alert = page.getByRole('alert');
    const recovery = alert.getByRole('link', { name: 'Check owner reports in a new tab', exact: true });
    await recovery.waitFor();
    assert.equal(responses.at(-1).status, 503);
    assert.match(await alert.innerText(), /could not confirm/);
    assert.equal(await alert.getByRole('link', { name: 'Open a fresh copy in a new tab', exact: true }).count(), 0);
    assert.equal(await recovery.getAttribute('href'), queue);
    assert.equal(await recovery.getAttribute('rel'), 'noopener');
    assert.equal(await save.isDisabled(), true);
    assert.equal(await reason.inputValue(), entered);
    await fits(page);
    const [ownerQueue] = await Promise.all([context.waitForEvent('page'), keyboard(page, recovery)]);
    await ownerQueue.getByRole('heading', { name: 'Owner reports', exact: true }).waitFor();
    assert.equal(new URL(ownerQueue.url()).pathname, queue);
    assert.equal(await ownerQueue.getByText(entered, { exact: true }).count(), 0);
    assert.equal(browserPosts, 1);
    assert.equal(await reason.inputValue(), entered);
    const afterCheck = responses.at(-1);
    for (const key of ['reports', 'reportDecisions', 'audits', 'threads']) {
        assert.deepEqual(afterCheck[key], armed[key], key + ' unchanged by failed report and queue navigation');
    }
});

for(const [width,js,theme] of [[320,false,'light'],[1440,true,'dark']]) test(`find a saved destination across category pages, then explicitly move the same thread at ${width}px ${theme} JS ${js}`, {timeout:60000}, async t=>{
    const {page,fixture,responses}=await environment(t,width,js,theme);
    const csrf={_csrf:'forum-browser-token'};
    const create=root+'/categories/1/threads/new';
    assert.equal((await fixture({method:'POST',path:create,form:{...csrf,action:'save',category_revision:'1',
        create_key:'c'.repeat(32),title:'Keep this discussion',body:'Original message'}})).status,303);
    const thread=root+'/threads/1',move=thread+'/move';
    assert.equal((await fixture({method:'POST',path:thread,form:{...csrf,action:'lock',thread_revision:'1',category_revision:'1'}})).status,303);
    const add=async(name,description='Synthetic destination')=>assert.equal((await fixture({method:'POST',path:root+'/categories/new',form:{...csrf,action:'save',name,description}})).status,303);
    await add('Oldest %_ destination','Saved <destination> description');
    await add('Archived %_ destination');
    assert.equal((await fixture({method:'POST',path:root+'/categories/3',form:{...csrf,action:'archive',revision:'1'}})).status,303);
    for(let i=0;i<25;i++) await add('Other %_ category '+i);
    await add('Unrelated wildcard decoy');
    const snapshot=await fixture({path:thread});
    await page.goto(origin+thread);
    await keyboard(page,page.getByRole('link',{name:'Move to another category',exact:true}));
    await page.waitForURL(origin+move);
    assert.equal(await page.getByRole('button',{name:'Move here: Oldest %_ destination',exact:true}).count(),0);
    const search=page.getByRole('searchbox',{name:'Category name'});
    await search.fill('%_');await search.press('Enter');
    await page.waitForURL(url=>url.pathname===move && url.searchParams.get('q')==='%_');
    assert.equal(await page.getByRole('button',{name:'Move here: Unrelated wildcard decoy',exact:true}).count(),0);
    const older=page.getByRole('link',{name:'Older categories',exact:true});
    assert.equal(new URL(await older.getAttribute('href'),origin).searchParams.get('q'),'%_');
    await keyboard(page,older);
    await page.waitForURL(url=>url.pathname===move && url.searchParams.has('before'));
    assert.equal(await search.inputValue(),'%_');
    assert.equal(await page.getByRole('button',{name:'Move here: Archived %_ destination',exact:true}).count(),0);
    assert.equal(await page.getByRole('button',{name:'Move here: Questions <guide>',exact:true}).count(),0);
    assert.ok((await page.locator('main').innerText()).includes('Saved <destination> description'));
    assert.equal(await page.locator('main destination').count(),0);
    assert.deepEqual(responses.at(-1).threads,snapshot.threads);
    assert.deepEqual(responses.at(-1).audits,snapshot.audits);
    if(theme==='dark') await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
    await page.goto(origin+move+'?q%5B%5D=broken');
    await page.getByRole('alert').waitFor();
    assert.equal(responses.at(-1).status,422);
    assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Older categories',exact:true}).count(),0);
    const invalidMove=await fixture({method:'POST',path:move+'?q%5B%5D=broken',form:{...csrf,action:'move',
        thread_revision:'2',category_revision:'1',target_category:'2',target_revision:'1'}});
    assert.equal(invalidMove.status,422);
    assert.deepEqual(invalidMove.threads,snapshot.threads);
    await page.goto(origin+move+'?q=No-such-category');
    assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),0);
    assert.match(await page.locator('main').innerText(),/No active destinations on this page/);
    await page.goto(origin+move+'?q=%25_&before=4');
    assert.equal((await fixture({method:'POST',path:root+'/categories/2',form:{...csrf,action:'save',revision:'1',
        name:'Oldest %_ destination',description:'Updated destination description'}})).status,303);
    await keyboard(page,page.getByRole('button',{name:'Move here: Oldest %_ destination',exact:true}));
    await page.getByRole('alert').waitFor();
    assert.equal(responses.at(-1).status,409);
    assert.deepEqual(responses.at(-1).threads,snapshot.threads);
    assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),0);
    const review=page.getByRole('link',{name:'Review current categories',exact:true});
    assert.equal(new URL(await review.getAttribute('href'),origin).searchParams.get('q'),'%_');
    await keyboard(page,review);
    await page.waitForURL(url=>url.pathname===move && !url.searchParams.has('before'));
    await keyboard(page,page.getByRole('link',{name:'Older categories',exact:true}));
    await page.waitForURL(url=>url.pathname===move && url.searchParams.has('before'));
    await keyboard(page,page.getByRole('button',{name:'Move here: Oldest %_ destination',exact:true}));
    await page.waitForURL(origin+thread);
    const saved=responses.at(-1).threads[0];
    assert.equal(saved.category_id,2);
    assert.equal(saved.title,snapshot.threads[0].title);
    assert.equal(saved.body,snapshot.threads[0].body);
    assert.equal(saved.is_locked,snapshot.threads[0].is_locked);
    assert.equal(responses.filter(r=>r.status===303).length,1);
    assert.equal((await fixture({path:move+'?q=%25_',customer:2})).status,404);
});

for(const theme of ['light','dark'])test('Native opening history and restore review keep exact saved text readable at enlarged type '+theme,async t=>{
 const {page,fixture,responses}=await environment(t,320,false,theme);
 const csrf={_csrf:'forum-browser-token'},path=root+'/threads/1';
 const title='Professional workshop opening',body='Original <script>private()</script>\nA second authored line with configuration and publication details';
 const currentTitle='Replacement workshop message',currentBody='Current message with important information';
 assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{...csrf,action:'save',category_revision:'1',create_key:'9'.repeat(32),title,body}})).status,303);
 assert.equal((await fixture({method:'POST',path,form:{...csrf,action:'save',thread_revision:'1',category_revision:'1',title:currentTitle,body:currentBody}})).status,303);
 const before=await fixture({method:'GET',path}),posts=[];
 page.on('request',req=>{if(req.method()==='POST')posts.push(Object.fromEntries(new URLSearchParams(req.postData()||'')));});
 const problems=[];
 const inspect=async stage=>{
  for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[320,100],[390,100],[1440,100]]){
   await page.setViewportSize({width,height:950});await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await page.locator('.forum-workspace').evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent?.getClientRects().length||parent.closest('[hidden],script,style,option,nav,code'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
      const edge=(parent.closest('.card,details,.alert,button,a')||root).getBoundingClientRect();
      if(rects.some(r=>r.left<edge.left-1||r.right>edge.right+1))outside.push(m[0]);
     }
    }
    for(const control of root.querySelectorAll('.card :is(a,button,input:not([type=hidden])), details summary')){
     if(!control.getClientRects().length)continue;
     const r=control.getBoundingClientRect(),edge=control.closest('.card,details').getBoundingClientRect();
     if(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1)outside.push(control.tagName);
    }
    const card=root.querySelector('.card.card-body'),heading=card.querySelector('h2.h5.text-break,h3.h5.text-break'),details=root.querySelector('#forum-thread-version > details');
    return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,
      titleSize:parseFloat(getComputedStyle(heading).fontSize),padding:parseFloat(getComputedStyle(card).paddingInlineStart),
      cardMargin:parseFloat(getComputedStyle(card).marginInlineStart),detailsPadding:details&&parseFloat(getComputedStyle(details).paddingInlineStart),
      detailsMargin:details&&parseFloat(getComputedStyle(details).marginInlineStart)};
   });
   if(report.words.length||report.outside.length||report.overflow>1)problems.push({stage,width,scale,...report});
   assert.equal(report.titleSize,scale===200?40:20);
   if(scale===100){
    assert.ok(Math.abs(report.padding-(width<768?17.6:22.4))<.1);assert.equal(report.cardMargin,0);
    if(stage!=='history'){assert.equal(report.detailsPadding,16);assert.equal(report.detailsMargin,0);}
   }
  }
 };
 await page.goto(origin+path+'?view=versions');
 await page.getByRole('heading',{name:'Saved opening-message versions',exact:true}).waitFor();
 assert.deepEqual(await page.locator('ol[aria-label="Saved opening-message versions"] h2').allTextContents(),[currentTitle,title]);
 await inspect('history');assert.equal(posts.length,0);
 await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await keyboard(page,page.getByRole('link',{name:'Review version 1',exact:true}));
 await page.locator('[data-saved-opening-body]').waitFor();
 assert.equal(await page.locator('[data-saved-opening-title]').innerText(),title);
 assert.equal(await page.locator('[data-saved-opening-body]').innerText(),body);
 assert.equal(await page.locator('[data-saved-opening-body] script,[data-saved-opening-body] img').count(),0);
 await keyboard(page,page.locator('#forum-thread-version summary').filter({hasText:'Compare with current opening'}));
 assert.equal(await page.locator('[data-current-opening-title]').innerText(),currentTitle);
 assert.equal(await page.locator('[data-current-opening-body]').innerText(),currentBody);
 await inspect('saved');assert.equal(posts.length,0);
 await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await keyboard(page,page.getByRole('button',{name:'Review restoring this opening',exact:true}));
 await page.getByRole('heading',{name:'Review restoring this opening',exact:true}).waitFor();
 assert.equal(posts.length,1);assert.equal(posts[0].action,'review-version');assert.equal(responses.at(-1).status,200);
 const hiddenFields=()=>page.locator('#forum-thread-version form input[type=hidden]').evaluateAll(fields=>Object.fromEntries(fields.map(el=>[el.name,el.value])));
 const approval=await hiddenFields();
 assert.equal(approval.source_revision,'1');assert.equal(approval.thread_revision,'2');assert.equal(approval.category_revision,'1');
 assert.equal(approval.action,'restore-version');assert.ok(approval.fingerprint);
 assert.match(await page.locator('#opening-restore-effect').locator('..').innerText(),/Replies, reply visibility decisions and reports are kept/);
 await inspect('review');assert.deepEqual(await hiddenFields(),approval);
 await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 const consent=page.getByRole('checkbox',{name:/I have reviewed both openings/});
 assert.equal(await consent.isChecked(),false);
 await keyboard(page,page.getByRole('button',{name:'Restore title and message',exact:true}));
 assert.equal(await consent.evaluate(el=>el===document.activeElement&&!el.validity.valid),true);
 assert.deepEqual(await hiddenFields(),approval);assert.equal(posts.length,1);
 const after=await fixture({method:'GET',path});for(const key of ['threads','versions','reports','reportDecisions','replies','decisions','audits'])assert.deepEqual(after[key],before[key]);
 for(const input of [{customer:2},{roles:['support']},{signedOut:true}]){
  const denied=await fixture({path:path+'?view=versions&version=1',...input});
  assert.ok([302,403,404].includes(denied.status));assert.doesNotMatch(denied.body,/Professional workshop opening|Replacement workshop message/);
 }
 assert.deepEqual(problems,[]);
});

for (const theme of ['light', 'dark']) test('Native move destination search keeps full words and status visible at enlarged text ' + theme, {timeout:60000}, async t => {
    for (const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]) {
        const {page,fixture,responses}=await environment(t,width,false,theme,scale);
        const csrf={_csrf:'forum-browser-token'};
        const thread=root+'/threads/1',move=thread+'/move';
        assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
            ...csrf,action:'save',category_revision:'1',create_key:'c'.repeat(32),title:'Keep this discussion',body:'Original message'}})).status,303);
        assert.equal((await fixture({method:'POST',path:thread,form:{...csrf,action:'lock',thread_revision:'1',category_revision:'1'}})).status,303);
        for (const [name,description] of [['Professional discussion','Synthetic destination with a comprehensive description.'],['Archived destination','Saved archived category description.']]) {
            assert.equal((await fixture({method:'POST',path:root+'/categories/new',form:{...csrf,action:'save',name,description}})).status,303);
        }
        assert.equal((await fixture({method:'POST',path:root+'/categories/3',form:{...csrf,action:'archive',revision:'1'}})).status,303);
        const baseline=await fixture({path:thread});
        const inspect=async stage=>{
            const issues=await page.locator('.forum-workspace').evaluate(root=>{
                const issues=[];
                const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
                let node;
                while((node=walker.nextNode())){
                    const el=node.parentElement;
                    if(!el?.getClientRects().length||el.closest('[hidden],script,style,option,.visually-hidden,nav'))continue;
                    const edge=(el.closest('.card,.alert,button,a')||root).getBoundingClientRect();
                    for(const word of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();
                        range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
                        const rects=[...range.getClientRects()].filter(rect=>rect.width&&rect.height);
                        if(new Set(rects.map(rect=>Math.round(rect.y))).size>1||rects.some(rect=>rect.left<edge.left-1||rect.right>edge.right+1))
                            issues.push(word[0]);
                    }
                }
                for(const el of root.querySelectorAll('input:not([type=hidden]),button,.badge')){
                    const rect=el.getBoundingClientRect(),edge=(el.closest('.card,.alert')||root).getBoundingClientRect();
                    if(rect.width&&(rect.left<edge.left-1||rect.right>edge.right+1||rect.right>innerWidth+1))
                        issues.push(el.textContent.trim()||el.id);
                }
                if(document.documentElement.scrollWidth>innerWidth)issues.push('document overflow');
                return issues;
            });
            assert.deepEqual(issues,[],width+'px / '+scale+' / '+stage);
            assert.deepEqual(responses.at(-1).threads,baseline.threads);
            assert.deepEqual(responses.at(-1).audits,baseline.audits);
        };
        await page.goto(origin+move);
        assert.ok(await page.getByText('Current category',{exact:true}).isVisible());
        assert.ok(await page.getByText('Archived',{exact:true}).isVisible());
        const destination=page.getByRole('button',{name:'Move here: Professional discussion',exact:true});
        assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),1);
        assert.equal(await destination.locator('..').locator('[name=thread_revision]').inputValue(),'2');
        assert.equal(await destination.locator('..').locator('[name=category_revision]').inputValue(),'1');
        assert.equal(await destination.locator('..').locator('[name=target_category]').inputValue(),'2');
        assert.equal(await destination.locator('..').locator('[name=target_revision]').inputValue(),'1');
        await inspect('all');
        const search=page.getByRole('searchbox',{name:'Category name'});
        await search.fill('Professional');
        await Promise.all([page.waitForURL(url=>url.pathname===move&&url.searchParams.get('q')==='Professional'),search.press('Enter')]);
        assert.equal(await destination.count(),1);
        assert.equal(await page.getByText('Current category',{exact:true}).count(),0);
        assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),1);
        assert.equal(await page.getByText('Synthetic destination with a comprehensive description.',{exact:true}).count(),1);
        await inspect('search');
        const clear=page.getByRole('link',{name:'Clear search'});
        await clear.focus();
        assert.ok(await clear.evaluate(el=>el===document.activeElement));
        await Promise.all([page.waitForURL(origin+move),clear.press('Enter')]);
        assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),1);
        await page.goto(origin+move+'?q=No-such-category');
        assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),0);
        assert.match(await page.locator('main').innerText(),/No active destinations on this page/);
        await inspect('empty');
        await page.goto(origin+move+'?q%5B%5D=broken');
        assert.equal(responses.at(-1).status,422);
        assert.equal(await search.getAttribute('aria-invalid'),'true');
        assert.equal(await page.getByRole('button',{name:/Move here:/}).count(),0);
        assert.match(await page.getByRole('alert').innerText(),/No destination was selected or moved./);
        await inspect('invalid');
        assert.equal((await fixture({path:move,customer:2})).status,404);
        assert.equal(responses.filter(r=>r.status===303).length,0);
    }
});
