import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide a local Bootstrap 5.3.3 stylesheet.');
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const appCss = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const origin = 'https://workspace.example.test';
const root = '/services/10';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, width) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./workspace-navigation-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let errors = ''; child.stderr.on('data', bytes => { errors += bytes; });
    const lifecycle = { probeStarted: false, probeFinished: false, entered: () => {} };
    let context;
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
        if (lifecycle.probeStarted) assert.ok(lifecycle.probeFinished, 'Late preview request must finish before fixture shutdown');
    });
    const ready = await lines.next(); const meta = JSON.parse(ready.value); assert.equal(meta.ready, true, errors);
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); const line = await lines.next(); assert.equal(line.done, false, errors); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    context = await browser.newContext({ viewport: { width, height: 950 } });
    const responses = [];
    await context.route('**/*', async route => {
        const req = route.request(); const url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: css });
        assert.equal(url.origin, origin, 'No external requests');
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: appCss });
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });

        assert.ok(/^\/services\/(10|11)(?:\/[a-z0-9/-]+)?$/.test(url.pathname));
        const probe = url.searchParams.get('fixture_teardown') === '1';
        if (probe) { lifecycle.probeStarted = true; lifecycle.entered(); await new Promise(resolve => setTimeout(resolve, 100)); }
        const result = await fixture({ method: req.method(), path: url.pathname + url.search,
            form: Object.fromEntries(new URLSearchParams(req.postData() || '')) });
        if (probe) lifecycle.probeFinished = true;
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
    return { page, context, fixture, responses, lifecycle, editor: root + "/builder/pages/" + meta.page };
}

async function keyboard(page, target) {
    for (let i = 0; i < 65 && !(await target.evaluate(el => el === document.activeElement)); i++) {
        const backwards = await target.evaluate(el => !!(el.compareDocumentPosition(document.activeElement) & Node.DOCUMENT_POSITION_FOLLOWING));
        await page.keyboard.press(backwards ? 'Shift+Tab' : 'Tab');
    }
    assert.ok(await target.evaluate(el => el === document.activeElement), 'Target reachable by Tab');
    assert.ok(await target.evaluate(el => {
        const css = getComputedStyle(el); return el.getBoundingClientRect().height >= 44
            && ((css.outlineStyle !== 'none' && parseFloat(css.outlineWidth) > 0) || css.boxShadow !== 'none');
    }), 'Large visible keyboard focus target');
    await page.keyboard.press('Enter');
}
async function fits(page) { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); }
async function menu(page) {
    const compact = page.locator('.site-navigation-compact');
    if (await compact.isVisible() && !(await compact.getAttribute('open') !== null)) {
        await keyboard(page, compact.locator('summary'));
    }
    return page.getByRole('navigation', { name: 'Website navigation', exact: true });
}
for (const width of [390, 1440]) {
    test(`design editor to content and Back preserves site and interrupted edits at ${width}px`, { timeout: 60000 }, async t => {
        const { page, fixture, editor, responses } = await environment(t, width);
        await page.goto(origin + editor);
        const savedState = responses[0].state;
        const nav = await menu(page);
        await nav.waitFor();
        const links = nav.getByRole('link', { name: 'Messages', exact: true }).filter({ visible: true });
        assert.equal(await links.getAttribute('href'), root + '/forms');
        assert.equal(await nav.locator('a[aria-current="location"]').filter({ visible: true }).innerText(), 'Edit website');
        await page.locator('[name="form_heading"]').fill('Keep my design edit');
        await page.locator('[name="form_heading"]').focus();
        const warning = page.waitForEvent('dialog').then(async dialog => {
            assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss();
        });
        await keyboard(page, links); await warning;
        assert.equal(new URL(page.url()).pathname, editor);
        assert.equal(await page.locator('[name="form_heading"]').inputValue(), 'Keep my design edit');
        // Accept leaving deliberately; Back restores the original tab's draft in Chromium.
        const leave = page.waitForEvent('dialog').then(dialog => dialog.accept());
        await Promise.all([page.waitForURL(origin + root + '/forms'), keyboard(page, links), leave]);
        await page.getByRole('heading', { name: 'Website messages', exact: true }).waitFor();
        const state = responses.at(-1).state;
        assert.deepEqual(state, savedState);
        assert.equal(state.jobs, 0); assert.deepEqual(state.published, ['.', '..']);
        await page.goBack();
        assert.equal(new URL(page.url()).pathname, editor);
        page.on('dialog', dialog => dialog.accept());
        // Browser history may reload intercepted pages; no storage persistence is promised.
        await page.locator('[name="form_heading"]').waitFor();
        for (let cycle = 0; cycle < 2; cycle++) {
            // Start from a saved editor so repeated navigation has no deliberate data loss.
            await page.reload();
            const current = await menu(page);
            await keyboard(page, current.getByRole('link', { name: 'Messages', exact: true }).filter({ visible: true }));
            await page.waitForURL(origin + root + '/forms');
            await menu(page);
            await keyboard(page, page.getByRole('link', { name: 'Edit website', exact: true }).filter({ visible: true }));
            await page.waitForURL(origin + root + '/builder');
            await page.goto(origin + editor);
        }
        await fits(page);
        if (process.env.WORKSPACE_SCREENSHOT_DIR) {
            await menu(page);
            await page.screenshot({ path: resolve(process.env.WORKSPACE_SCREENSHOT_DIR, `editor-${width}.png`), fullPage: false });
        }
        for (const path of [root + '/forms', editor, '/services/11/forms', editor.replace('/10/', '/11/')]) {
            for (const identity of [{ customer: 2 }, { roles: ['admin'] }, { signedOut: true }]) {
                const denied = await fixture({ path, ...identity });
                assert.ok(denied.status >= 300, `Tenant/role cannot open private workspace: ${path} ${JSON.stringify(identity)}`);
                assert.ok(!denied.body.includes('Keep my design edit'));
                assert.deepEqual(denied.state, state);
            }
        }
        for (const response of responses) assert.deepEqual(response.state, savedState);
    });
}

test('fixture teardown drains a late iframe preview request before PHP exits', { timeout: 30000 }, async t => {
    const { page, editor, lifecycle } = await environment(t, 390);
    await page.goto(origin + editor);
    let entered;
    const started = new Promise(resolve => { entered = resolve; });
    lifecycle.entered = entered;
    await page.evaluate(url => { document.querySelector('iframe').src = url; }, origin + editor + '/preview?fixture_teardown=1');
    await started;
    // End with an actual routed preview request still pending. Teardown must
    // drain the browser handler/RPC before closing the PHP process.
});
