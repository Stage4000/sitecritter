import { submitAtSaveDeadline } from './save-deadline-clock.mjs';
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createServer } from 'node:http';
import { createInterface } from 'node:readline';
import { readFileSync, existsSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL, fileURLToPath } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin = 'https://draft.example.test', path = '/services/10/builder/pages/2';
const publicRoot = fileURLToPath(new URL('../../public', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS); let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });
async function environment(t, { width = 390, theme = 'light', javascript = true, fetch = true, asset = true, blocks = true, deferEnhancement = false, clock = false, nativeRedirect = false, holdDecoration = false, intercept } = {}) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./builder-draft-save-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let stderr = ''; child.stderr.on('data', data => stderr += data); const completed = once(child, 'exit');
    const initial = JSON.parse((await lines.next()).value); assert.equal(initial.ready, true);
    let pending = Promise.resolve();
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); const line = await lines.next(); assert.equal(line.done, false, stderr); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    const context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled: javascript, colorScheme: theme });
    if (!fetch) await context.addInitScript(() => { window.fetch = undefined; });
    let documents = 0; const posts = [], responses = [], errors = [];
    const respond = async (method, url, form, accept, navigation) => {
        if (method === 'POST') posts.push(form);
        else if (navigation && url.pathname === path) ++documents;
        const r = await fixture({ method, path: url.pathname, query: Object.fromEntries(url.searchParams), form, headers: { HTTP_ACCEPT: accept || '' } });
        responses.push({ ...r, browserUrl: url.href, requestMethod: method });
        assert.deepEqual(r.state.published, initial.state.published, 'Draft saves never alter published file bytes');
        assert.equal(String(r.state.page.published_revision_id), String(initial.state.page.published_revision_id));
        assert.equal(r.state.page.is_published, initial.state.page.is_published);
        assert.equal(JSON.stringify(r.state.session).includes('Authored inline text'), false);
        return r;
    };
    let fixtureOrigin = origin;
    let loopback;
    if (nativeRedirect) {
        // Intercepted redirects may leave Playwright's route handler. Serve the
        // real redirect over a private loopback socket so both requests stay local.
        loopback = createServer(async (request, response) => {
            try {
                const url = new URL(request.url, fixtureOrigin);
                assert.equal(url.origin, fixtureOrigin);
                // Chromium can request its default icon without passing
                // through Playwright's asset route after a real redirect.
                if (url.pathname === '/favicon.ico' && request.method === 'GET') {
                    response.writeHead(204).end();
                    return;
                }
                assert.ok(url.pathname === path
                    || (url.pathname === path + '/preview' && request.method === 'GET')
                    || (url.pathname === path + '/revisions/restore' && request.method === 'POST'));
                assert.ok(['GET', 'POST'].includes(request.method));
                let encoded = '';
                for await (const chunk of request) encoded += chunk;
                const r = await respond(request.method, url, Object.fromEntries(new URLSearchParams(encoded)), request.headers.accept, true);
                response.writeHead(r.status, r.headers);
                response.end(r.body);
            } catch (error) {
                errors.push(String(request.method) + " " + String(request.url) + ": " + String(error.stack));
                response.writeHead(500).end('Builder fixture failed.');
            }
        });
        loopback.listen(0, '127.0.0.1');
        await once(loopback, 'listening');
        fixtureOrigin = 'http://127.0.0.1:' + loopback.address().port;
    }
    let releaseEnhancement; const enhancementGate = new Promise(resolve => releaseEnhancement = resolve);
    let releaseDecoration;
    let decorationStarted;
    const decorationRequested = new Promise(resolve => { decorationStarted = resolve; });
    const decorationGate = new Promise(resolve => { releaseDecoration = resolve; });
    t.after(() => { releaseEnhancement(); releaseDecoration(); });
    t.after(async () => {
        await context.close();
        if (loopback) {
            loopback.closeAllConnections();
            await new Promise(resolve => loopback.close(resolve));
        }
        await pending; child.stdin.end(); assert.equal((await completed)[0], 0, stderr); assert.deepEqual(errors, []);
    });
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
        if (url.origin !== fixtureOrigin) return route.abort(); // No external requests or provider effects.
        if (holdDecoration && url.pathname === '/assets/fixture-optional-decoration.svg') {
            decorationStarted();
            await decorationGate;
            return route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>' });
        }
        if (url.pathname === '/assets/builder-draft-save.js' && !asset) return route.abort();
        if (url.pathname === '/assets/builder-draft-save.js' && deferEnhancement) await enhancementGate;
        if (url.pathname === '/assets/block-studio.js' && !blocks) return route.abort();
        if (url.pathname.startsWith('/assets/')) {
            const file = resolve(publicRoot, '.' + url.pathname); assert.ok(file.startsWith(publicRoot + '/assets/') && existsSync(file), file);
            return route.fulfill({ contentType: file.endsWith('.js') ? 'text/javascript' : file.endsWith('.css') ? 'text/css' : file.endsWith('.svg') ? 'image/svg+xml' : 'image/webp', body: readFileSync(file) });
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        if (loopback) return route.continue();
        const form = Object.fromEntries(new URLSearchParams(req.postData() || ''));
        const r = await respond(req.method(), url, form, req.headers().accept, req.isNavigationRequest());
        if (req.method() === 'POST' && intercept) return intercept(route, r, form, posts.length);
        // Keep the synthetic refresh transport for response-order cases.
        if (r.headers.Location) return route.fulfill({ status: 200, headers: { refresh: '0; url=' + new URL(r.headers.Location, url).href }, body: '' });
        if (holdDecoration && req.isNavigationRequest() && url.pathname === path && req.method() === 'GET') {
            // A separately held decoration is not a prerequisite for editor readiness.
            return deliver(route, { ...r, body: r.body.replace('</body>',
                '<img alt="" src="/assets/fixture-optional-decoration.svg"></body>') });
        }
        return deliver(route, r);
    });
    const page = await context.newPage(); page.setDefaultTimeout(5000); page.on('pageerror', error => errors.push(error.message));
    if (clock) await page.clock.install();
    // Test the document and its actual controls, not incidental image/iframe completion.
    // The explicit delayed-script case still has to reach the native controls before DOMContentLoaded.
    await page.goto(fixtureOrigin + path, { waitUntil: deferEnhancement ? 'commit' : 'domcontentloaded' });
    await page.getByText('Search listing and page appearance',{exact:true}).click();
    return { page, context, fixture, posts, responses, releaseEnhancement, releaseDecoration, decorationRequested,
        documents: () => documents };
}
const deliver = (route, result) => route.fulfill({ status: result.status, headers: result.headers, body: result.body });
// Keep all reads for the response-order regression, but assert saves against their own receipts.
const lastSave = responses => responses.filter(response => response.requestMethod === 'POST').at(-1);
const save = page => page.locator('#builder-save-button').click();
const title = page => page.getByRole('textbox', { name: 'Title', exact: true });
const version = page => page.locator('#builder-editor-form [name=access_revision]');
const waitIdle = page => page.waitForFunction(() => document.querySelector('#builder-editor-form').getAttribute('aria-busy') === 'false');
const waitPaused = page => page.waitForFunction(() => document.querySelector('#builder-editor-form').dataset.draftPaused === 'true');
for (const kind of ['metadata', 'block order']) test(`Builder retains ${kind} edited before its inline asset finishes loading`, async t => {
    const { page, posts, releaseEnhancement } = await environment(t, { deferEnhancement: true, blocks: kind === 'block order' });
    if (kind === 'metadata') await title(page).fill('Typed before inline download');
    else await page.getByRole('button', { name: 'Move block 1 down', exact: true }).click();
    await page.waitForFunction(() => document.getElementById('builder-save-status').textContent === 'Unsaved changes');
    const retained = kind === 'metadata' ? await title(page).inputValue() : await page.locator('[data-stack-input]').inputValue();
    releaseEnhancement(); await page.waitForFunction(() => document.getElementById('builder-editor-form').dataset.inlineActive === 'true');
    assert.equal(await page.locator('#builder-save-status').textContent(), 'Unsaved changes');
    assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'true');
    const prompt = page.waitForEvent('dialog'); const leave = page.getByRole('link', { name: 'Back to builder', exact: true }).click();
    const dialog = await prompt; assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss(); await leave;
    assert.equal(kind === 'metadata' ? await title(page).inputValue() : await page.locator('[data-stack-input]').inputValue(), retained);
    assert.equal(posts.length, 0); await save(page); await waitIdle(page); assert.equal(posts.length, 1);
});
test('draft inline save works while an optional decoration is still loading', {timeout: 12000}, async t => {
    const {page, posts, responses, releaseDecoration, decorationRequested} = await environment(t,{holdDecoration:true});
    await decorationRequested;
    const decoration=page.locator('img[src="/assets/fixture-optional-decoration.svg"]');
    assert.equal(await decoration.evaluate(el=>el.complete),false);
    await title(page).fill('Written while the image was pending');
    await save(page);
    await waitIdle(page);
    assert.equal(posts.length,1);
    assert.equal(lastSave(responses).status,200);
    assert.equal(await decoration.evaluate(el=>el.complete),false);
    releaseDecoration();
    await page.waitForFunction(()=>document.querySelector('img[src="/assets/fixture-optional-decoration.svg"]').complete);
});

test('keep a visual block in the draft only, then restore it for publication by keyboard', async t => {
    const {page,posts,responses,fixture} = await environment(t,{width:320,theme:'dark'});
    const block = page.locator('.studio-card').nth(1);
    const draftText = 'Synthetic draft-only callout, kept for later';
    await block.locator('summary').first().press('Enter');
    await block.getByRole('textbox',{name:'Heading',exact:true}).fill(draftText);
    const hold = block.getByRole('button',{name:'Keep in draft only: block 2',exact:true});
    await hold.press('Enter');
    assert.equal(await block.getByText('Draft only · not published',{exact:true}).count(),1);
    assert.equal(JSON.parse(await page.locator('[data-stack-input]').inputValue())[1].draft_only,true);
    assert.equal(await page.locator('#builder-save-status').textContent(),'Unsaved changes');
    await save(page); await waitIdle(page);
    assert.equal(posts.length,1);
    const saved = JSON.parse(lastSave(responses).state.page.content_json);
    assert.equal(saved.sections[1].heading,draftText);
    assert.equal(saved.sections[1].draft_only,true);
    const preview = await fixture({method:'GET',path:path+'/preview',form:{},headers:{}});
    assert.equal(preview.status,200);
    assert.ok(!preview.body.includes(draftText));
    await block.getByRole('button',{name:'Include in next publish: block 2',exact:true}).press('Enter');
    assert.equal(JSON.parse(await page.locator('[data-stack-input]').inputValue())[1].draft_only,undefined);
    await save(page); await waitIdle(page);
    assert.equal(posts.length,2);
    const restored = await fixture({method:'GET',path:path+'/preview',form:{},headers:{}});
    assert.ok(restored.body.includes(draftText));
});
test('Builder legacy fields save inline when the separate block enhancement is unavailable', async t => {
    const { page, responses, documents } = await environment(t, { blocks: false });
    await page.getByRole('textbox', { name: 'Hero body', exact: true }).fill('Legacy inline content');
    await save(page); await waitIdle(page); assert.equal(documents(), 1);
    assert.equal(lastSave(responses).status, 200); assert.match(lastSave(responses).state.page.content_json, /Legacy inline content/);
});
for (const width of [390, 1440]) for (const theme of ['light', 'dark']) test(`Builder saves the current draft in place at ${width}px ${theme}`, async t => {
    const { page, posts, responses, documents } = await environment(t, { width, theme });
    await page.waitForFunction(() => document.querySelector('#builder-editor-form').dataset.inlineActive === 'true');
    const initialVersion = await version(page).inputValue();
    await title(page).fill('Saved inline title'); await page.getByRole('textbox', { name: 'Body text', exact: true }).first().fill('Authored inline text');
    const preview = page.locator('#section-preview');
    const review = preview.getByRole('link', { name: 'Review saved website' });
    assert.equal(await preview.locator('[data-preview-warning]').isVisible(), true);
    assert.equal(await review.isVisible(), false);
    await save(page); await waitIdle(page);
    assert.equal(documents(), 1); assert.equal(posts.length, 1); assert.equal(lastSave(responses).state.page.title, 'Saved inline title');
    assert.notEqual(await version(page).inputValue(), initialVersion);
    assert.match(lastSave(responses).state.page.content_json, /Authored inline text/);
    assert.equal(await page.locator('#builder-save-status').textContent(), 'Draft saved');
    assert.match(await page.locator('#builder-draft-feedback').textContent(), /public site has not changed/);
    assert.equal(await page.locator('[data-draft-quality-report]').isVisible(), false);
    assert.equal(await page.locator('[data-draft-loaded-guidance]').isVisible(), true);
    assert.equal(await page.locator('[data-draft-recovery]').isVisible(), false);
    assert.equal(lastSave(responses).state.events, 1); assert.equal(lastSave(responses).state.audits, 1);
    await page.getByRole('link', { name: 'Check saved preview' }).press('Enter');
    await preview.locator('iframe').scrollIntoViewIfNeeded();
    assert.equal(await preview.evaluate(el => el === document.activeElement), true);
    assert.equal(await preview.locator('iframe').getAttribute('src'), path + '/preview?embedded=1&reviewed_revision=' + await version(page).inputValue());
    await preview.frameLocator('iframe').getByText('Authored inline text').first().waitFor({ timeout: 5000 });
    assert.equal(await review.getAttribute('href'), '/services/10/builder/releases');
    assert.equal(await preview.locator('[data-preview-warning]').isVisible(), false);
    if (process.env.BUILDER_DRAFT_SCREENSHOTS) {
        mkdirSync(process.env.BUILDER_DRAFT_SCREENSHOTS, { recursive: true });
        await preview.screenshot({ path: resolve(process.env.BUILDER_DRAFT_SCREENSHOTS, `preview-${width}-${theme}.png`) });
    }
    if (process.env.BUILDER_DRAFT_SCREENSHOTS) { await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); }); mkdirSync(process.env.BUILDER_DRAFT_SCREENSHOTS, { recursive: true }); await page.screenshot({ path: resolve(process.env.BUILDER_DRAFT_SCREENSHOTS, `draft-${width}-${theme}.png`), fullPage: true }); }
});
test('Builder preserves newer typing and requires a second explicit save', async t => {
    let release; const gate = new Promise(resolve => release = resolve); t.after(() => release());
    const { page, posts, responses } = await environment(t, { intercept: async (route, r, form, count) => { if (count === 1) await gate; return deliver(route, r); } });
    await title(page).fill('First sent draft'); await save(page); await page.waitForFunction(() => document.querySelector('#builder-editor-form').getAttribute('aria-busy') === 'true');
    await title(page).fill('Newer typing'); await title(page).press('Control+s'); assert.equal(posts.length, 1); release(); await waitIdle(page);
    assert.equal(await title(page).inputValue(), 'Newer typing'); assert.equal(await title(page).evaluate(el => el === document.activeElement), true);
    assert.equal(lastSave(responses).state.page.title, 'First sent draft'); assert.match(await page.locator('#builder-draft-feedback').textContent(), /newer edits are still unsaved/);
    assert.equal(await page.locator('[data-preview-review]').isVisible(), false);
    assert.equal(await page.locator('[data-saved-preview-link]').isVisible(), false);
    await save(page); await waitIdle(page); assert.equal(posts.length, 2); assert.equal(lastSave(responses).state.page.title, 'Newer typing');
    assert.equal(await page.locator('[data-preview-review]').isVisible(), true);
    assert.equal(await page.locator('#section-preview iframe').getAttribute('src'), path + '/preview?embedded=1&reviewed_revision=' + await version(page).inputValue());
});
test('Builder acknowledges canonical metadata rather than leaving an unsaved-looking title and address', async t => {
    const { page, responses } = await environment(t);
    await title(page).fill('  Canonical title  ');
    await page.getByRole('textbox', { name: 'Page address', exact: true }).fill(' /My New Page// ');
    await page.getByRole('textbox', { name: 'SEO title', exact: true }).fill('');
    await page.getByRole('textbox', { name: 'SEO description', exact: true }).fill('  Canonical description  ');
    await save(page); await waitIdle(page);
    assert.equal(lastSave(responses).status, 200); assert.equal(await title(page).inputValue(), 'Canonical title');
    assert.equal(await page.getByRole('textbox', { name: 'Page address', exact: true }).inputValue(), '/my-new-page');
    assert.equal(await page.getByRole('textbox', { name: 'SEO title', exact: true }).inputValue(), 'Canonical title');
    assert.equal(await page.getByRole('textbox', { name: 'SEO description', exact: true }).inputValue(), 'Canonical description');
    assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'false');
});
test('Builder canonical acknowledgement never replaces newer metadata typing', async t => {
    let release; const gate = new Promise(resolve => release = resolve); t.after(() => release());
    const { page, posts } = await environment(t, { intercept: async (route, r, form, count) => { if (count === 1) await gate; return deliver(route, r); } });
    const slug = page.getByRole('textbox', { name: 'Page address', exact: true });
    await title(page).fill('  Earlier title  '); await slug.fill('/Earlier URL'); await save(page);
    await title(page).fill('  Newer title  '); await slug.fill('/Newer URL'); release(); await waitIdle(page);
    assert.equal(await title(page).inputValue(), '  Newer title  '); assert.equal(await slug.inputValue(), '/Newer URL');
    assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'true');
    await save(page); await waitIdle(page); assert.equal(posts.length, 2);
    assert.equal(await title(page).inputValue(), 'Newer title'); assert.equal(await slug.inputValue(), '/newer-url');
    assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'false');
});
test('Builder keeps newer block text and block order while an earlier save is pending', async t => {
    let release; const gate = new Promise(resolve => release = resolve); t.after(() => release());
    const { page, posts, responses } = await environment(t, { intercept: async (route, r, form, count) => { if (count === 1) await gate; return deliver(route, r); } });
    const body = page.getByRole('textbox', { name: 'Body text', exact: true }).first();
    await body.fill('Earlier block content'); await save(page);
    await body.fill('Newer block content'); await page.getByRole('button', { name: 'Move block 1 down', exact: true }).click();
    const newer = await page.locator('[data-stack-input]').inputValue(); assert.equal(posts.length, 1);
    release(); await waitIdle(page); assert.equal(await page.locator('[data-stack-input]').inputValue(), newer);
    assert.match(await page.locator('#builder-draft-feedback').textContent(), /newer edits are still unsaved/);
    await save(page); await waitIdle(page); assert.equal(posts.length, 2); assert.match(lastSave(responses).state.page.content_json, /Newer block content/);
});
test('Builder preserves oversized text so it can be shortened and explicitly saved', async t => {
    const { page, responses } = await environment(t); const old = await version(page).inputValue();
    const description = page.getByRole('textbox', { name: 'SEO description', exact: true });
    await description.fill('x'.repeat(262145)); await save(page); await waitIdle(page);
    assert.equal(lastSave(responses).status, 413); assert.equal((await description.inputValue()).length, 262145);
    const notice = page.locator('#builder-draft-feedback');
    assert.match(await notice.textContent(), /256 KiB editor limit\. Your text remains here\. Shorten it before saving/);
    assert.equal(await notice.getByRole('button').count(), 0);
    assert.equal(await version(page).inputValue(), old); assert.equal(await page.locator('#builder-editor-form').getAttribute('data-draft-paused'), 'false');
    await description.fill('Shortened description'); await save(page); await waitIdle(page); assert.equal(lastSave(responses).status, 200);
});
test('Builder respects an earlier form handler that prevents submission', async t => {
    const { page, posts } = await environment(t); await title(page).fill('Retained by another handler');
    await page.locator('#builder-editor-form').evaluate(form => form.addEventListener('submit', event => event.preventDefault(), { capture: true }));
    await save(page); assert.equal(posts.length, 0); assert.equal(await page.locator('#builder-editor-form').getAttribute('aria-busy'), 'false');
});
test('Builder warns before leaving unsaved edits and clears the warning after a verified save', async t => {
    const { page, posts } = await environment(t); await title(page).fill('Keep before leaving');
    const prompt = page.waitForEvent('dialog'); const navigation = page.getByRole('link', { name: 'Back to builder', exact: true }).click();
    const dialog = await prompt; assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss(); await navigation;
    assert.equal(await title(page).inputValue(), 'Keep before leaving'); assert.equal(posts.length, 0);
    await save(page); await waitIdle(page); let unexpected = 0;
    page.on('dialog', async next => { ++unexpected; await next.dismiss(); });
    await page.getByRole('link', { name: 'Back to builder', exact: true }).click(); await page.waitForURL(origin + '/services/10/builder'); assert.equal(unexpected, 0);
});
test('Builder expired CSRF pauses the editor without adopting a revision', async t => {
    const { page, posts, responses } = await environment(t); const old = await version(page).inputValue();
    await page.locator('#builder-editor-form [name=_csrf]').evaluate(input => input.value = 'expired');
    await title(page).fill('Keep expired-session text'); await save(page); await waitPaused(page);
    assert.equal(lastSave(responses).status, 419); assert.equal(await version(page).inputValue(), old); assert.equal(posts.length, 1);
    assert.match(await page.locator('[data-draft-message]').innerText(), /Your session changed/);
    assert.equal(await page.locator('[data-draft-sign-in]').isVisible(), false);
    assert.equal(await page.locator('[data-draft-recovery]').getAttribute('href'), path);
    assert.equal(await title(page).inputValue(), 'Keep expired-session text');
});
test('Builder aborts an unconfirmed save after its actual timeout and never replays it', { timeout: 20000 }, async t => {
    let release, reached;
    const gate = new Promise(resolve => release = resolve);
    const entered = new Promise(resolve => reached = resolve);
    t.after(() => release());
    const { page, posts } = await environment(t, { clock: true, intercept: async (route, r) => { reached(); await gate; try { await deliver(route, r); } catch {} } });
    const old = await version(page).inputValue(); await title(page).fill('Keep timed-out draft');
    await submitAtSaveDeadline(page, page.locator('#builder-save-button'), entered, '#builder-editor-form[data-draft-paused="true"]');
    assert.equal(await version(page).inputValue(), old); assert.equal(await title(page).inputValue(), 'Keep timed-out draft'); assert.equal(posts.length, 1); release();
});
test('Builder search preference saves by keyboard at 320px without JavaScript', async t => {
    const { page, posts, responses } = await environment(t, { width: 320, javascript: false, nativeRedirect: true });
    const choice = page.getByRole('checkbox', { name: 'Ask search engines not to list this page' });
    const previous = await version(page).inputValue();
    assert.equal(await choice.isChecked(), false);
    assert.match(await page.locator('#builder-page-search-help').textContent(), /does not make it private/);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const searchHelp = page.locator('#builder-page-search-help');
    assert.equal(await searchHelp.evaluate(node => node.parentElement.querySelector('.form-check')?.parentElement === node.parentElement), true);
    assert.ok(await searchHelp.evaluate(node => {
        const help = node.getBoundingClientRect(), group = node.parentElement.getBoundingClientRect();
        return help.width >= group.width - 1 && node.scrollWidth <= node.clientWidth + 1 && help.right <= group.right + 1;
    }), 'Search help must wrap across the available width without crowding the checkbox at 200%.');

    await choice.press('Space');
    assert.equal(await choice.isChecked(), true);
    const redirected = page.waitForResponse(response => {
        const request = response.request();
        return request.isNavigationRequest() && request.method() === 'GET'
            && new URL(response.url()).pathname === path && request.redirectedFrom()?.method() === 'POST';
    });
    const loaded = page.waitForEvent('domcontentloaded');
    const [response] = await Promise.all([redirected, loaded, page.locator('#builder-save-button').press('Enter')]);
    assert.equal(response.status(), 200);
    assert.ok([302, 303].includes(lastSave(responses).status));
    assert.notEqual(await version(page).inputValue(), previous);
    const searchDetails = page.getByText('Search listing and page appearance', { exact: true });
    if (!(await searchDetails.locator('..').getAttribute('open'))) await searchDetails.press('Enter');
    assert.equal(await choice.isChecked(), true);
    assert.equal(posts.at(-1).exclude_from_search, '1');
});
test('Builder validation preserves values and the slug help while allowing correction', async t => {
    const { page, responses, posts } = await environment(t); const revision = await version(page).inputValue();
    await title(page).fill('Retained invalid draft'); await page.getByRole('textbox', { name: 'Page address', exact: true }).fill('/'); await save(page); await waitIdle(page);
    assert.equal(lastSave(responses).status, 422); assert.equal(await version(page).inputValue(), revision);
    assert.equal(await title(page).inputValue(), 'Retained invalid draft');
    const slug = page.getByRole('textbox', { name: 'Page address', exact: true }); assert.equal(await slug.getAttribute('aria-invalid'), 'true');
    assert.match(await slug.getAttribute('aria-describedby'), /builder-page-slug-help.*builder-inline-error-slug/);
    await slug.fill('/corrected-inline'); await save(page); await waitIdle(page);
    assert.equal(posts.length, 2); assert.equal(await slug.getAttribute('aria-invalid'), null); assert.equal(await slug.getAttribute('aria-describedby'), 'builder-page-slug-help');
});
test('Builder field correction opens collapsed settings and focuses the actual editable control', async t => {
    const { page, responses, posts } = await environment(t, { width: 320, theme: 'dark' });
    const revision = await version(page).inputValue();
    const disclosure = page.getByText('Search listing and page appearance', { exact: true });
    await disclosure.press('Enter');
    assert.equal(await disclosure.locator('..').getAttribute('open'), null);
    await title(page).fill('Draft stays here while correcting settings');
    await page.locator('#builder-editor-form input[type=hidden][name=exclude_from_search]').evaluate(input => input.value = 'unavailable');
    await page.locator('#builder-save-button').press('Enter'); await waitIdle(page);
    assert.equal(lastSave(responses).status, 422);
    assert.equal(String(lastSave(responses).state.page.current_revision_id), revision);
    assert.equal(await version(page).inputValue(), revision);
    const action = page.getByRole('button', { name: 'Go to Ask search engines not to list this page', exact: true });
    for (let i = 0; i < 10 && !(await action.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
    assert.equal(await action.evaluate(el => el === document.activeElement), true);
    assert.ok((await action.boundingBox()).height >= 44);
    await page.keyboard.press('Enter');
    const checkbox = page.getByRole('checkbox', { name: 'Ask search engines not to list this page' });
    assert.equal(await checkbox.evaluate(el => el === document.activeElement), true);
    assert.equal(await checkbox.getAttribute('aria-invalid'), 'true');
    assert.match(await checkbox.getAttribute('aria-describedby'), /builder-page-search-help.*builder-inline-error-exclude_from_search/);
    assert.equal(await title(page).inputValue(), 'Draft stays here while correcting settings');
    assert.equal(posts.length, 1);
    await page.keyboard.press('Space');
    await page.locator('#builder-save-button').press('Enter'); await waitIdle(page);
    assert.equal(posts.length, 2);
    assert.equal(lastSave(responses).status, 200);
    assert.notEqual(await version(page).inputValue(), revision);
    assert.equal(await checkbox.getAttribute('aria-invalid'), null);
    assert.equal(await checkbox.getAttribute('aria-describedby'), 'builder-page-search-help');
    assert.equal(await action.count(), 0);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
});
const reviewButton = page => page.getByRole('button', {name: 'Review changes', exact: true});
const changes = page => page.getByRole('dialog', {name: 'Changes in this tab'});
for (const action of ['remove', 'duplicate']) {
    test('Builder change review identifies one ' + action + ' without calling later blocks edits', async t => {
        const {page, posts, responses} = await environment(t, {width: 390, theme:'dark'});
        const blocks = page.locator('.studio-card');
        assert.equal(await blocks.count(), 5);
        const block = blocks.nth(1);
        if (!await block.evaluate(el => el.open)) await block.locator('summary').first().press('Enter');
        const body = await block.getByRole('textbox', {name:'Body text', exact:true}).inputValue();
        await block.locator('[data-block-action=' + action + ']').press('Enter');
        const removed = action === 'remove';
        assert.equal(await blocks.count(), removed ? 4 : 6);
        const activity = responses.length;
        await reviewButton(page).press('Enter');
        const panel = changes(page);
        const rows = panel.getByRole('listitem');
        assert.equal(await rows.count(), 2);
        assert.match(await rows.first().innerText(), removed ? /5 before, 4 now/ : /5 before, 6 now/);
        assert.equal(await rows.first().getByRole('button').count(), 0, 'a count has no edit target');
        const changed = rows.last();
        assert.match(await changed.innerText(), removed ? /Removed block 2/ : /Added block/);
        assert.doesNotMatch(await panel.innerText(), /Highlights|Contact form|Gallery|Different block in this position/);
        assert.equal(await changed.locator('textarea').count(), 0);
        await changed.locator('summary').press('Enter');
        const box = changed.getByRole('textbox', {name:removed ? 'Body text · Before' : 'Body text · In this tab', exact:true});
        assert.equal(await box.inputValue(), body);
        assert.ok(await box.evaluate(el => el.readOnly && !el.form));
        if (removed) {
            assert.equal(await changed.getByRole('button', {name:/Go to edit/}).count(), 0);
            await page.keyboard.press('Escape');
            await panel.waitFor({state:'detached'});
        } else {
            await panel.getByRole('button', {name:/Go to edit 3\. Text/}).press('Enter');
            assert.ok(await blocks.nth(2).evaluate(node => node.open && node.querySelector('summary') === document.activeElement));
        }
        assert.equal(responses.length, activity);
        assert.equal(posts.length, 0);
    });
}

for (const [width, availability] of [[320,'denied'], [390,'absent'], [1440,'allowed']]) {
    test('Builder change review recovers exact text in a paused tab with clipboard ' + availability, async t => {
        const {page, fixture, posts, responses} = await environment(t, {width, theme:width === 390 ? 'dark' : 'light'});
        await page.evaluate(mode => {
            window.copiedWords = [];
            Object.defineProperty(navigator, 'clipboard', {configurable:true, value:mode === 'absent' ? undefined : {
                writeText: async value => {
                    if (mode === 'denied') throw new Error('Clipboard unavailable');
                    window.copiedWords.push(value);
                }
            }});
        }, availability);
        const initial = await version(page).inputValue();
        const block = page.locator('.studio-card').nth(1);
        if (!await block.evaluate(el => el.open)) await block.locator('summary').first().press('Enter');
        const body = block.getByRole('textbox', {name:'Body text', exact:true});
        const before = await body.inputValue();
        const latest = 'From the studio <b>café</b> & tea.\n' + 'Monday'.repeat(44) + ' — 明日';
        await body.fill(latest);
        await fixture({control:'peer'});
        await save(page);
        await waitPaused(page);
        assert.equal(lastSave(responses).status, 409);
        const activity = responses.length;
        const panel = changes(page);
        await reviewButton(page).press('Enter');
        await panel.locator('summary').press('Enter');
        const old = panel.getByRole('textbox', {name:'Body text · Before', exact:true});
        const current = panel.getByRole('textbox', {name:'Body text · In this tab', exact:true});
        assert.equal(await old.inputValue(), before);
        assert.equal(await current.inputValue(), latest);
        assert.equal(await panel.locator('b, script, input, img').count(), 0);
        assert.doesNotMatch(await panel.innerText(), /_csrf|access_revision|block_stack_json|draft_request_id/);
        assert.deepEqual(await page.evaluate(() => window.copiedWords), []);
        const transfer = panel.getByRole('button', {name:/^(Copy|Select) text · Body text · In this tab$/});
        await transfer.press('Enter');
        if (availability === 'allowed') {
            await panel.getByText('Copied', {exact:true}).waitFor();
            assert.deepEqual(await page.evaluate(() => window.copiedWords), [latest]);
        } else {
            await panel.getByText('Text selected.', {exact:false}).waitFor();
            assert.ok(await current.evaluate(el => document.activeElement === el && el.selectionStart === 0 && el.selectionEnd === el.value.length));
            assert.deepEqual(await page.evaluate(() => window.copiedWords), []);
        }
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.ok(await panel.evaluate(el => [document.documentElement, el, ...el.querySelectorAll('button, a, li, label, summary, textarea')].every(item => item.scrollWidth <= item.clientWidth + 1)));
        await panel.locator('summary').press('Enter');
        await current.waitFor({state:'detached'});
        await page.keyboard.press('Escape');
        await panel.waitFor({state:'detached'});
        assert.equal(await version(page).inputValue(), initial);
        assert.equal(await body.inputValue(), latest);
        assert.equal(await page.locator('#builder-save-button').isDisabled(), true);
        assert.equal(posts.length, 1);
        assert.equal(responses.length, activity);
    });
}
for (const [width, theme] of [[320, 'light'], [390, 'dark'], [768, 'dark'], [1440, 'light']]) {
    test('Builder change review locates retained edits after a conflict at ' + width + 'px', async t => {
        const {page, fixture, posts, responses} = await environment(t, {width, theme});
        const revision = await version(page).inputValue();
        const block = page.locator('.studio-card').nth(1);
        if (!await block.evaluate(el => el.open)) await block.locator('summary').first().press('Enter');
        await block.getByRole('textbox', {name: 'Heading', exact: true}).fill('Your visit');
        await title(page).fill('Plan a check-in');
        await fixture({control: 'peer'});
        await save(page);
        await waitPaused(page);
        assert.equal(lastSave(responses).status, 409);
        const activity = responses.length;
        const panel = changes(page);
        await reviewButton(page).press('Enter');
        await panel.waitFor();
        assert.match(await panel.innerText(), /Saving is paused/);
        assert.equal(await panel.getByRole('listitem').count(), 2, 'untouched legacy gallery is not an edit');
        assert.deepEqual(await panel.locator('bdi').allTextContents(), ['Plan a check-in', 'Your visit']);
        const saved = panel.getByRole('link', {name: 'Open saved page in a new tab to compare'});
        assert.equal(await saved.getAttribute('href'), path);
        assert.equal(await saved.getAttribute('rel'), 'noopener noreferrer');
        if (process.env.BUILDER_DRAFT_SCREENSHOTS) {
            mkdirSync(process.env.BUILDER_DRAFT_SCREENSHOTS, {recursive: true});
            await page.screenshot({path: resolve(process.env.BUILDER_DRAFT_SCREENSHOTS, 'review-' + width + '-' + theme + '.png')});
        }
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.equal(await panel.evaluate(el => document.documentElement.scrollWidth <= innerWidth
            && [el, ...el.querySelectorAll('button, a, li, strong, bdi')].every(item => item.scrollWidth <= item.clientWidth + 1)), true);
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.equal(await reviewButton(page).evaluate(el => document.activeElement === el), true);
        await reviewButton(page).press('Space');
        await panel.getByRole('button', {name: 'Go to edit Page title'}).press('Enter');
        assert.equal(await title(page).evaluate(el => document.activeElement === el), true);
        await page.evaluate(() => document.documentElement.style.fontSize = '100%');
        await title(page).fill('Plan a visit');
        await reviewButton(page).press('Enter');
        assert.equal(await panel.locator('bdi').first().textContent(), 'Plan a visit');
        await panel.getByRole('button', {name: /Go to edit 2\. Text/}).press('Enter');
        assert.equal(await block.evaluate(node => node.open && node.querySelector('summary') === document.activeElement), true);
        assert.equal(await page.locator('#builder-save-button').isDisabled(), true);
        assert.equal(await version(page).inputValue(), revision);
        assert.equal(posts.length, 1);
        assert.equal(responses.length, activity, 'review, dismissal and focusing edits are local');
    });
}

test('Builder change review compares the last confirmed copy and keeps later edits and undo local', async t => {
    const {page, posts, responses} = await environment(t, {width:768});
    const points = page.locator('.studio-card').nth(2);
    if (!await points.evaluate(el => el.open)) await points.locator('summary').first().press('Enter');
    const list = points.getByRole('textbox', {name:/Bullet points/});
    const committed = 'First consultation\nOne-week turnaround';
    await list.fill(committed);
    await title(page).fill('Opening hours');
    await save(page);
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 200);
    const receipt = await version(page).inputValue();
    const updated = 'First consultation\nTwo-week turnaround';
    await list.fill(updated);
    await title(page).fill('Our hours this month');
    const activity = responses.length;
    await reviewButton(page).press('Enter');
    const panel = changes(page);
    await panel.getByLabel('Review text for Page title').press('Enter');
    assert.equal(await panel.getByRole('textbox', {name:'Page title · Before'}).inputValue(), 'Opening hours');
    assert.equal(await panel.getByRole('textbox', {name:'Page title · In this tab'}).inputValue(), 'Our hours this month');
    await panel.getByLabel('Review text for 3. Highlights').press('Space');
    assert.equal(await panel.getByRole('textbox', {name:'Highlights · Before'}).inputValue(), committed);
    assert.equal(await panel.getByRole('textbox', {name:'Highlights · In this tab'}).inputValue(), updated);
    await panel.getByRole('button', {name:'Go to edit 3. Highlights'}).press('Enter');
    assert.ok(await points.evaluate(el => el.open && el.querySelector('summary') === document.activeElement));
    assert.equal(await list.inputValue(), updated);
    await page.getByRole('button', {name:'Undo block change', exact:true}).press('Enter');
    await reviewButton(page).press('Enter');
    assert.equal(await panel.locator('li').count(), 1);
    assert.equal(await panel.getByLabel('Review text for 3. Highlights').count(), 0);
    await page.keyboard.press('Escape');
    assert.equal(await list.inputValue(), committed);
    assert.equal(await title(page).inputValue(), 'Our hours this month');
    assert.equal(await version(page).inputValue(), receipt);
    assert.equal(posts.length, 1);
    assert.equal(responses.length, activity);
});

test('Builder change review resets its comparison at the last confirmed save', async t => {
    const {page, posts} = await environment(t);
    await title(page).fill('First version');
    await save(page);
    await waitIdle(page);
    assert.equal(await reviewButton(page).isVisible(), false);
    await page.getByRole('button', {name: 'Move block 1 down', exact: true}).press('Enter');
    const panel = changes(page);
    await reviewButton(page).press('Enter');
    assert.match(await panel.innerText(), /last save confirmed/);
    assert.equal(await panel.getByRole('listitem').count(), 2);
    assert.equal(await panel.getByText('Different block in this position').count(), 2);
    assert.equal(await panel.getByRole('link').count(), 0);
    assert.doesNotMatch(await panel.innerText(), /First version|_csrf|access_revision|block_stack_json/);
    await panel.getByRole('button', {name: 'Close'}).press('Space');
    await panel.waitFor({state: 'detached'});
    await title(page).fill('<img src=x onerror=alert(1)>');
    await reviewButton(page).press('Enter');
    assert.match(await panel.innerText(), /<img src=x/);
    assert.equal(await panel.locator('img, script, form, input').count(), 0);
    assert.equal(posts.length, 1);
});


for (const [width, theme, permission] of [[320, 'light', 'denied'], [390, 'dark', 'absent'], [768, 'dark', 'granted'], [1440, 'light', 'granted']]) {
    test('Builder writing recovery keeps only current passages after a conflict at ' + width + 'px', async t => {
        const {page, fixture, posts, responses} = await environment(t, {width, theme});
        await page.evaluate(mode => {
            window.written = [];
            Object.defineProperty(navigator, 'clipboard', {configurable:true, value:mode === 'absent' ? undefined : {
                writeText: async text => {
                    if (mode === 'denied') throw new Error('Permission denied');
                    window.written.push(text);
                }
            }});
        }, permission);
        const original = await version(page).inputValue();
        const heading = 'Hours and location';
        const words = 'Sunday, 9 am\n' + '明日'.repeat(40) + ' <b>Café</b> & tea';
        await title(page).fill('Plan a visit');
        await page.getByRole('textbox', {name:'Page address', exact:true}).fill('/private-address');
        const block = page.locator('.studio-card').nth(1);
        if (!await block.evaluate(el => el.open)) await block.locator('summary').first().press('Enter');
        await block.getByRole('textbox', {name:'Heading', exact:true}).fill(heading);
        const body = block.getByRole('textbox', {name:'Body text', exact:true});
        await body.fill('Earlier text that must stay out');
        await fixture({control:'peer'});
        await save(page);
        await waitPaused(page);
        assert.equal(lastSave(responses).status, 409);
        const activity = responses.length;
        await body.fill(words);
        const dialog = changes(page);
        await reviewButton(page).press('Enter');
        const keep = dialog.getByRole('button', {name:'Keep my writing'});
        assert.equal(await keep.getAttribute('aria-expanded'), 'false');
        assert.equal(await dialog.locator('textarea, [download]').count(), 0);
        await keep.press('Enter');
        assert.equal(await keep.getAttribute('aria-expanded'), 'true');
        const note = dialog.getByRole('textbox', {name:'Changed writing'});
        const expected = 'Page title\nPlan a visit\n\n2. Text · Heading\n' + heading + '\n\n2. Text · Body text\n' + words;
        assert.equal(await note.inputValue(), expected);
        assert.equal(await note.isEditable(), false);
        assert.deepEqual(await page.evaluate(() => window.written), []);
        assert.equal(await dialog.locator('b, script, input, img').count(), 0);
        if (process.env.BUILDER_DRAFT_SCREENSHOTS) {
            mkdirSync(process.env.BUILDER_DRAFT_SCREENSHOTS, {recursive:true});
            await page.screenshot({path:resolve(process.env.BUILDER_DRAFT_SCREENSHOTS, 'writing-' + width + '-' + theme + '.png')});
        }
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.ok(await dialog.evaluate(el => [document.documentElement, el, ...el.querySelectorAll('button, a, textarea, li')]
            .every(node => node.scrollWidth <= node.clientWidth + 1)));
        const transfer = dialog.getByRole('button', {name:permission === 'absent' ? 'Select all' : 'Copy all', exact:true});
        await transfer.press('Enter');
        if (permission === 'granted') {
            await dialog.getByText('Copied', {exact:true}).waitFor();
            assert.deepEqual(await page.evaluate(() => window.written), [expected]);
        } else {
            await dialog.getByText('Text selected.', {exact:false}).waitFor();
            assert.ok(await note.evaluate(node => document.activeElement === node && node.selectionStart === 0 && node.selectionEnd === node.value.length));
            assert.deepEqual(await page.evaluate(() => window.written), []);
        }
        const link = dialog.getByRole('link', {name:'Download .txt'});
        assert.match(await link.getAttribute('href'), /^blob:/);
        const [download] = await Promise.all([page.waitForEvent('download'), link.press('Enter')]);
        assert.equal(download.suggestedFilename(), 'page-writing.txt');
        assert.equal(readFileSync(await download.path(), 'utf8'), expected);
        await keep.press('Space');
        assert.equal(await dialog.locator('textarea, [download]').count(), 0);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state:'detached'});
        assert.ok(await reviewButton(page).evaluate(node => document.activeElement === node));
        assert.equal(await body.inputValue(), words);
        assert.equal(await version(page).inputValue(), original);
        assert.ok(await page.locator('#builder-save-button').isDisabled());
        assert.equal(posts.length, 1);
        assert.equal(responses.length, activity);
    });
}

test('Builder writing recovery leaves settings and cleared words in the individual comparison', async t => {
    const {page, posts, responses} = await environment(t);
    const block = page.locator('.studio-card').nth(1);
    if (!await block.evaluate(el => el.open)) await block.locator('summary').first().press('Enter');
    const heading = block.getByRole('textbox', {name:'Heading', exact:true});
    await heading.fill('Saved in this tab');
    await save(page);
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 200);
    await heading.fill('');
    await page.getByRole('textbox', {name:'Page address', exact:true}).fill('/private-address');
    const dialog = changes(page);
    await reviewButton(page).press('Enter');
    await dialog.waitFor();
    assert.equal(await dialog.getByRole('button', {name:'Keep my writing'}).count(), 0);
    await dialog.locator('summary[aria-label^="Review text for 2. Text"]').press('Enter');
    assert.equal(await dialog.getByRole('textbox', {name:'Heading · Before'}).inputValue(), 'Saved in this tab');
    await page.keyboard.press('Escape');
    await title(page).fill('Open house');
    await block.getByRole('textbox', {name:'Body text', exact:true}).fill('This Saturday');
    await reviewButton(page).press('Enter');
    await dialog.getByRole('button', {name:'Keep my writing'}).press('Enter');
    assert.equal(await dialog.getByRole('textbox', {name:'Changed writing'}).inputValue(),
        'Page title\nOpen house\n\n2. Text · Body text\nThis Saturday');
    assert.equal(posts.length, 1);
});

test('Builder stale revision pauses without adopting the peer revision or replaying', async t => {
    const { page, fixture, posts, responses } = await environment(t); const old = await version(page).inputValue();
    const peer = await fixture({ control: 'peer' }); await title(page).fill('Keep my stale draft'); await save(page); await waitPaused(page);
    assert.equal(lastSave(responses).status, 409); assert.equal(await version(page).inputValue(), old);
    assert.equal(await page.locator('[data-preview-review]').isVisible(), false);
    assert.equal(await page.locator('[data-saved-preview-link]').isVisible(), false);
    assert.equal(await page.locator('#section-preview iframe').getAttribute('src'), path + '/preview?embedded=1');
    assert.equal(lastSave(responses).state.page.title, 'Peer saved title'); assert.notEqual(String(peer.state.page.current_revision_id), old);
    await title(page).press('Control+s'); assert.equal(posts.length, 1); assert.equal(await title(page).inputValue(), 'Keep my stale draft');
});
test('Builder opens an exact saved-history preview by keyboard without altering the editor', async t => {
    const { page, fixture, posts, responses } = await environment(t, { width: 320, javascript: false });
    const priorRevision = await version(page).inputValue();
    await fixture({ control: 'peer' });
    await page.reload();
    const currentRevision = await version(page).inputValue();
    assert.notEqual(currentRevision, priorRevision);
    const choice = page.getByRole('link', { name: 'Preview revision 1 in a new tab', exact: true });
    const opened = page.waitForEvent('popup');
    await choice.press('Enter');
    const history = await opened;
    await history.getByText('Private preview of revision 1', { exact: true }).waitFor();
    assert.equal(new URL(history.url()).searchParams.get('history_revision'), priorRevision);
    assert.equal(await history.getByRole('link', { name: 'Back to revision history' }).count(), 1);
    const response = responses.find(r => r.browserUrl.includes('history_revision='));
    assert.equal(response.headers['Cache-Control'], 'private, no-store');
    assert.match(response.headers['Content-Security-Policy'], /form-action 'none'/);
    assert.equal(await version(page).inputValue(), currentRevision);
    assert.equal(posts.length, 0);
    await history.close();
});
test('Builder restores a historical design through the real no-JS keyboard form at 320px', async t => {
    const { page, fixture, posts, responses } = await environment(t, { width: 320, javascript: false, nativeRedirect: true });
    const opened = responses.find(r => r.requestMethod === 'GET' && r.state.page.title === 'Contact');
    const baselineContent = JSON.parse(opened.state.page.content_json);
    const originalRevision = String(opened.state.page.current_revision_id);
    const changed = await fixture({ control: 'peer' });
    const expectedRevision = String(changed.state.page.current_revision_id);
    await page.reload();
    assert.equal(await title(page).inputValue(), 'Peer saved title');
    const restore = page.getByRole('button', { name: 'Restore revision 1 as draft', exact: true });
    const redirected = page.waitForResponse(response => {
        const request = response.request();
        const post = request.redirectedFrom();
        return request.isNavigationRequest() && request.method() === 'GET'
            && new URL(response.url()).pathname === path && post?.method() === 'POST'
            && new URL(post.url()).pathname === path + '/revisions/restore';
    });
    const loaded = page.waitForEvent('domcontentloaded');
    const [result] = await Promise.all([redirected, loaded, restore.press('Enter')]);
    assert.equal(result.status(), 200);
    assert.match(page.url(), /#builder-revision-history$/);
    assert.equal(posts.length, 1);
    assert.equal(posts[0].source_revision, originalRevision);
    assert.equal(posts[0].expected_revision, expectedRevision);
    assert.equal(posts[0].title, undefined, 'Only the restore form is submitted');
    const receipt = lastSave(responses);
    assert.ok([302, 303].includes(receipt.status));
    assert.match(receipt.headers.Location, /#builder-revision-history$/);
    assert.equal(receipt.state.page.title, 'Peer saved title');
    assert.equal(receipt.state.revisions, changed.state.revisions + 1);
    assert.deepEqual(JSON.parse(receipt.state.page.content_json).sections, baselineContent.sections);
    assert.notEqual(String(receipt.state.page.current_revision_id), originalRevision);
    assert.equal(await version(page).inputValue(), String(receipt.state.page.current_revision_id));
});
test('Builder late failure keeps edits and permits comparison in a separate fresh tab', async t => {
    const { page, fixture, posts } = await environment(t); const old = await version(page).inputValue();
    await fixture({ control: 'fail-audit' }); await title(page).fill('Keep unconfirmed typing'); await save(page); await waitPaused(page);
    assert.equal(await version(page).inputValue(), old); assert.equal(posts.length, 1); assert.equal(await title(page).inputValue(), 'Keep unconfirmed typing');
    assert.equal(await page.locator('body').textContent().then(text => text.includes('PRIVATE-DB-DETAIL')), false);
    await fixture({ control: 'audit-restored' });
    const popupEvent = page.waitForEvent('popup'); await page.locator('[data-draft-recovery]').click(); const fresh = await popupEvent; await fresh.waitForLoadState();
    assert.equal(await fresh.locator('#builder-editor-form').getAttribute('data-draft-paused'), 'false');
    await title(fresh).fill('Compared and reapplied'); await save(fresh); await waitIdle(fresh);
    assert.equal(posts.length, 2); assert.equal(await version(page).inputValue(), old); assert.equal(await title(page).inputValue(), 'Keep unconfirmed typing');
});
for (const control of ['signed-out', 'admin', 'other-customer', 'plan-revoked', 'scope-moved']) test(`Builder stops after ${control} without losing local typing`, async t => {
    let editorPage, rejectedRevision;
    const { page, fixture, posts, responses } = await environment(t, { intercept: async (route, result) => {
        rejectedRevision = String(result.state.page.current_revision_id);
        if (control === 'other-customer') {
            // The lazy preview may finish while the save response is still in flight.
            // Force that ordering using the actual fixture's harmless preview GET.
            const probeUrl = origin + path + '/preview?test=response-order';
            const probe = await editorPage.evaluate(async url => {
                const response = await fetch(url);
                return {status:response.status,redirected:response.redirected,cache:response.headers.get('cache-control'),body:await response.text()};
            }, probeUrl);
            assert.deepEqual(probe, {status:404,redirected:false,cache:'private, no-store',
                body:'The saved page preview is unavailable. Return to Builder and choose a saved page.'},
                'The background preview fails privately without redirecting independently of the rejected save');
            assert.equal(responses.find(response => response.browserUrl === probeUrl)?.status, 404);
        }
        return deliver(route, result);
    } });
    editorPage = page;
    const old = await version(page).inputValue();
    await fixture({ control }); await title(page).fill('Retained after access change');
    const [rejected] = await Promise.all([
        page.waitForResponse(response => response.url() === origin + path && response.request().method() === 'POST'),
        save(page),
    ]);
    await waitPaused(page);
    assert.ok([401, 403, 404].includes(rejected.status()), 'The exact inline save POST must be denied');
    assert.equal((await rejected.json()).ok, false);
    assert.equal(rejectedRevision, old);
    assert.equal(await version(page).inputValue(), old);
    assert.equal(await title(page).inputValue(), 'Retained after access change'); assert.equal(posts.length, 1);
    assert.equal(await page.locator('[data-draft-sign-in]').isVisible(), control === 'signed-out');
});
test('Builder separates sign-in from comparing a saved copy without sending the edits again', async t => {
    const {page, posts, fixture} = await environment(t, {width: 320});
    const revision = await version(page).inputValue();
    await title(page).fill('Unsent owner changes');
    await fixture({control: 'signed-out'});
    await page.locator('#builder-save-button').press('Enter');
    await waitPaused(page);
    const feedback = page.locator('#builder-draft-feedback');
    const signIn = feedback.getByRole('link', {name: 'Sign in (new tab)'});
    await signIn.and(page.locator(':focus')).waitFor();
    assert.match(await feedback.innerText(), /return to this tab/);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    assert.ok(await feedback.evaluate(el => {
        el.scrollIntoView({block: 'center'});
        const bar = document.querySelector('.builder-action-bar').getBoundingClientRect();
        const box = el.getBoundingClientRect();
        return bar.bottom <= box.top && el.scrollWidth <= el.clientWidth;
    }), 'The wrapped toolbar must not cover the recovery instructions');
    await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
    assert.equal(await signIn.getAttribute('href'), '/login');
    await page.keyboard.press('Tab');
    const compare = feedback.getByRole('link', {name: 'Open saved page in a new tab to compare'});
    await compare.and(page.locator(':focus')).waitFor();
    assert.equal(await compare.getAttribute('href'), path);
    for (const link of [signIn, compare]) {
        assert.equal(await link.getAttribute('target'), '_blank');
        assert.equal(await link.getAttribute('rel'), 'noopener noreferrer');
        assert.ok((await link.boundingBox()).height >= 44);
    }
    await reviewButton(page).press('Enter');
    assert.deepEqual(await changes(page).getByRole('link').evaluateAll(links => links.map(a => a.getAttribute('href'))), ['/login', path]);
    await page.keyboard.press('Escape');
    assert.ok(await page.locator('#builder-save-button').isDisabled());
    assert.equal(await title(page).inputValue(), 'Unsent owner changes');
    assert.equal(await version(page).inputValue(), revision);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    assert.equal(posts.length, 1);
});
test('Builder keeps a mismatched login rejection unconfirmed even when its status is 401', async t => {
    const {page, posts} = await environment(t, {intercept: route => route.fulfill({
        status: 401, contentType: 'application/json', body: JSON.stringify({ok: false, request_id: 'wrong'}),
    })});
    await title(page).fill('Possibly saved elsewhere');
    await save(page);
    await waitPaused(page);
    assert.match(await page.locator('[data-draft-message]').innerText(), /could not be confirmed/);
    assert.equal(await page.locator('[data-draft-sign-in]').isVisible(), false);
    assert.equal(await page.locator('[data-draft-recovery]').getAttribute('href'), path);
    assert.equal(posts.length, 1);
});
for (const field of ['request_id', 'service_id', 'page_id', 'previous_revision', 'revision']) test(`Builder rejects an unbound ${field} acknowledgement`, async t => {
    const { page, posts } = await environment(t, { intercept: async (route, r) => {
        const body = JSON.parse(r.body); if (field === 'request_id') body.request_id = 'wrong'; else body.receipt[field] = '0';
        return route.fulfill({ status: r.status, headers: r.headers, body: JSON.stringify(body) });
    } });
    const old = await version(page).inputValue(); await title(page).fill('Unconfirmed response draft'); await save(page); await waitPaused(page);
    assert.equal(await version(page).inputValue(), old); assert.equal(await title(page).inputValue(), 'Unconfirmed response draft');
    await title(page).press('Control+s'); assert.equal(posts.length, 1);
});
for (const reply of ['html', 'invalid-json', 'network']) test(`Builder pauses after a ${reply} response without retrying a possibly committed save`, async t => {
    const { page, posts, responses } = await environment(t, { intercept: (route, r) => reply === 'network' ? route.abort() : route.fulfill({ status: 200,
        contentType: reply === 'html' ? 'text/html' : 'application/json', body: reply === 'html' ? '<p>Unverified</p>' : '{broken' }) });
    const old = await version(page).inputValue(); await title(page).fill('Possibly committed'); await save(page); await waitPaused(page);
    assert.equal(lastSave(responses).state.page.title, 'Possibly committed'); assert.equal(await version(page).inputValue(), old); assert.equal(posts.length, 1);
});
test('Builder history restoration ignores a late acknowledgement and keeps the restored draft paused', async t => {
    let release; const gate = new Promise(resolve => release = resolve); t.after(() => release());
    const { page, posts } = await environment(t, { intercept: async (route, r) => { await gate; try { await deliver(route, r); } catch {} } });
    const old = await version(page).inputValue(); await title(page).fill('Earlier request'); await save(page);
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
    await title(page).fill('Restored later typing'); release(); await waitPaused(page);
    assert.equal(await version(page).inputValue(), old); assert.equal(await title(page).inputValue(), 'Restored later typing');
    await title(page).press('Control+s'); assert.equal(posts.length, 1);
});
for (const options of [{ javascript: false }, { fetch: false }, { asset: false }]) test(`Builder native save remains available with ${JSON.stringify(options)}`, async t => {
    const { page, posts, responses, documents } = await environment(t, options);
    await title(page).fill('Native saved draft'); await save(page);
    await page.locator('#builder-editor-form[data-unsaved="false"] [name="title"][value="Native saved draft"]').waitFor();
    assert.equal(posts.length, 1); assert.ok(documents() >= 2); assert.equal(responses.find(r => r.status === 302)?.headers.Location, path);
});

test('Saved draft preview remains reachable by keyboard without JavaScript and does not offer dead device controls', async t => {
    const { page, posts } = await environment(t, { javascript: false });
    const preview = page.getByRole('region', { name: 'Responsive preview', exact: true });
    assert.equal(await preview.getByRole('group', { name: 'Preview viewport' }).isVisible(), false);
    assert.equal(await page.getByRole('button', { name: 'Refresh preview' }).isVisible(), false);
    assert.equal(await preview.getByText('Switch device sizes', { exact: false }).isVisible(), false);
    assert.equal(await preview.locator('iframe[title="Page preview"]').count(), 1);
    const link = preview.getByRole('link', { name: 'Open saved draft preview (new tab)', exact: true });
    assert.equal(await link.getAttribute('href'), path + '/preview');
    await link.focus();
    const [popup] = await Promise.all([page.waitForEvent('popup'), page.keyboard.press('Enter')]);
    await popup.waitForURL(origin + path + '/preview');
    assert.equal(posts.length, 0);
});
test('Desktop preview fits the panel without changing the page breakpoint and supports keyboard zoom', async t => {
    const { page, posts } = await environment(t);
    const preview = page.locator('#section-preview');
    const desktop = preview.getByRole('button', { name: 'Desktop' });
    await desktop.press('Enter');
    const expected = Number(await desktop.getAttribute('data-preview-width'));
    const shell = preview.locator('.builder-preview-shell');
    // ResizeObserver delivery errors are window events even in engines
    // that don't forward them to Playwright's pageerror channel.
    await page.evaluate(() => {
        window.previewErrors = [];
        window.addEventListener('error', event => window.previewErrors.push(event.message));
    });
    const overflow = () => shell.evaluate(el => el.scrollWidth - el.clientWidth);
    for (const width of [320, 768, 1440]) {
        await page.setViewportSize({ width, height: 950 });
        await shell.scrollIntoViewIfNeeded();
        await page.waitForFunction(() => {
            const panel = document.querySelector('.builder-preview-shell');
            return Math.abs(panel.clientWidth - panel.firstElementChild.offsetWidth) <= 1;
        }, null, { timeout: 3000 });
        assert.equal(await overflow(), 0);
        assert.equal(await preview.locator('iframe').evaluate(frame => frame.contentWindow.innerWidth), expected);
        await preview.getByRole('button', { name: 'Actual size' }).press('Enter');
        assert.ok(await overflow() > 0);
        await preview.getByRole('button', { name: 'Fit to panel' }).press('Enter');
        assert.equal(await overflow(), 0);
    }
    assert.deepEqual(await page.evaluate(() => window.previewErrors), []);
    assert.equal(posts.length, 0);
});
test('The wired saved preview exposes device switches and refresh without submitting the editor form', async t => {
    const { page, posts } = await environment(t);
    const preview = page.getByRole('region', { name: 'Responsive preview', exact: true });
    const devices = preview.getByRole('group', { name: 'Preview viewport' });
    await devices.getByRole('button', { name: 'Mobile' }).press('Enter');
    assert.equal(await devices.getByRole('button', { name: 'Mobile' }).getAttribute('aria-pressed'), 'true');
    const previewFrame = preview.locator('iframe[title="Page preview"]');
    const height = await previewFrame.evaluate(el => el.style.height);
    const [refreshed] = await Promise.all([
        page.waitForResponse(response => response.url() === origin + path + '/preview?embedded=1' && response.request().method() === 'GET'),
        page.getByRole('button', { name: 'Refresh preview' }).press('Enter'),
    ]);
    assert.equal(refreshed.status(), 200);
    assert.match(refreshed.headers()['content-security-policy'], /img-src 'self' data:;/);
    assert.equal(await previewFrame.evaluate(el => el.style.height), height);
    await devices.getByRole('button', { name: 'Desktop' }).press('Enter');
    assert.notEqual(await previewFrame.evaluate(el => el.style.height), height);
    assert.equal(posts.length, 0);
});

test('Builder native menu visibility can be hidden and restored with the keyboard at 320px without JavaScript', async t => {
    const { page, posts } = await environment(t, { width: 320, javascript: false });
    const choice = page.getByRole('checkbox', { name: 'Hide this page from the site menu' });
    const initial = await version(page).inputValue();
    await title(page).fill('Manual edits before saving');
    assert.equal(await page.locator('#builder-save-status').innerText(), 'Save before leaving');
    assert.equal(await page.locator('#builder-save-shortcut').isVisible(), false);
    assert.equal(posts.length, 0);
    assert.equal(await choice.isChecked(), false);
    assert.match(await page.locator('#' + await choice.getAttribute('aria-describedby')).textContent(), /still open the page by its address/);

    await choice.press('Space');
    assert.equal(await choice.isChecked(), true);
    await page.locator('#builder-save-button').press('Enter');
    await page.waitForFunction(old => document.querySelector('[name=access_revision]')?.value !== old, initial);
    assert.equal(await choice.isChecked(), true);
    assert.equal(posts.at(-1).hide_from_navigation, '1');

    const hiddenRevision = await version(page).inputValue();
    await choice.press('Space');
    assert.equal(await choice.isChecked(), false);
    await page.locator('#builder-save-button').press('Enter');
    await page.waitForFunction(old => document.querySelector('[name=access_revision]')?.value !== old, hiddenRevision);
    assert.equal(await choice.isChecked(), false);
    assert.equal(posts.at(-1).hide_from_navigation, '0');
});

async function addRecoveryBlock(page, type, name) {
    await page.getByRole('button', {name:'Add block', exact:true}).press('Enter');
    await page.locator('[data-insert="' + type + '"]').filter({has:page.getByText(name, {exact:true})}).press('Enter');
    return page.locator('.studio-card').last();
}

test('Builder writing correction reaches the rejected FAQ, accepts the exact limit and preserves the public copy', async t => {
    const {page, posts, responses} = await environment(t, {width:390, theme:'dark'});
    const original = await version(page).inputValue();
    const block = await addRecoveryBlock(page, 'faq', 'Frequently asked questions');
    const question = block.getByRole('textbox', {name:'Question 1', exact:true});
    await question.fill('あ'.repeat(81));
    await block.getByRole('textbox', {name:'Answer 1', exact:true}).fill('日曜日です。');
    assert.equal(await question.inputValue(), 'あ'.repeat(81));
    await save(page);
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 422);
    assert.equal(await version(page).inputValue(), original);
    const feedback = page.locator('[data-draft-errors]');
    assert.match(await feedback.innerText(), /Question 1 in block 6.*243 of 240 bytes/);
    assert.doesNotMatch(await feedback.innerText(), /あ/);
    const action = feedback.getByRole('button', {name:'Go to block 6 · FAQ 1 · Question'});
    await block.locator('summary').first().press('Enter');
    await action.press('Enter');
    assert.ok(await question.evaluate(el => el === document.activeElement && el.selectionStart === el.selectionEnd));
    assert.equal(await question.getAttribute('aria-invalid'), 'true');
    await page.keyboard.press('Backspace');
    assert.equal(await question.inputValue(), 'あ'.repeat(80));
    assert.equal(await question.getAttribute('aria-invalid'), 'false');
    await page.getByText('This length fits. 240 of 240 bytes.', {exact:true}).waitFor();
    await page.locator('#builder-save-button').press('Enter');
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 200);
    assert.notEqual(await version(page).inputValue(), original);
    assert.equal(await question.getAttribute('aria-invalid'), null);
    assert.equal(await question.getAttribute('aria-describedby'), null);
    assert.equal(await action.count(), 0);
    assert.equal(posts.length, 2);
    await page.reload();
    assert.equal(JSON.parse(await page.locator('[data-stack-input]').inputValue()).at(-1).entries[0].question, 'あ'.repeat(80));
});

test('Builder writing correction follows a repeated package feature through a collapsed card and a blank line', async t => {
    const {page, posts, responses} = await environment(t, {width:320});
    const block = await addRecoveryBlock(page, 'pricing', 'Pricing cards');
    await block.getByRole('button', {name:'Add package', exact:true}).press('Enter');
    const second = block.getByRole('textbox', {name:/Package 2 features/});
    const line = '秋'.repeat(134);
    await second.fill('Monthly care\n\n' + line + '\nConsultation');
    await block.locator('summary').first().press('Enter');
    await save(page);
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 422);
    const feedback = page.locator('[data-draft-errors]');
    assert.match(await feedback.innerText(), /Package 2 feature 2 in block 6.*402 of 400 bytes/);
    await page.evaluate(() => document.documentElement.style.fontSize = '200%');
    const action = feedback.getByRole('button', {name:'Go to block 6 · Package 2 · Feature 2'});
    await action.waitFor();
    assert.ok(await action.evaluate(el => el.scrollWidth <= el.clientWidth + 1 && document.documentElement.scrollWidth <= innerWidth));
    await action.press('Enter');
    assert.ok(await second.evaluate(el => el === document.activeElement && el.selectionStart === el.selectionEnd));
    assert.equal(await second.evaluate(el => el.selectionStart), 'Monthly care\n\n'.length + line.length);
    await page.keyboard.press('Backspace');
    assert.equal(await second.inputValue(), 'Monthly care\n\n' + '秋'.repeat(133) + '\nConsultation');
    await save(page);
    await waitIdle(page);
    assert.equal(posts.length, 2);
    assert.equal(lastSave(responses).status, 200);
    assert.deepEqual(JSON.parse(posts.at(-1).block_stack_json).at(-1).plans[1].features, ['Monthly care', '秋'.repeat(133), 'Consultation']);
});

test('Builder writing correction never redirects newer edits while a rejection is in flight', async t => {
    let release, started;
    const gate = new Promise(resolve => { release = resolve; });
    const rejected = new Promise(resolve => { started = resolve; });
    const {page, posts, responses} = await environment(t, {intercept: async (route, r, form, count) => {
        if (count === 1) { started(); await gate; }
        return deliver(route, r);
    }});
    t.after(() => release());
    const block = await addRecoveryBlock(page, 'faq', 'Frequently asked questions');
    const question = block.getByRole('textbox', {name:'Question 1', exact:true});
    await question.fill('秋'.repeat(81));
    await save(page);
    await rejected;
    await question.fill('When is the next open house?');
    release();
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 422);
    assert.ok(await question.evaluate(el => document.activeElement === el));
    assert.equal(await page.locator('[data-draft-errors] button').count(), 0);
    assert.match(await page.locator('[data-draft-message]').innerText(), /messages refer to the submitted version/);
    assert.equal(await question.inputValue(), 'When is the next open house?');
    await save(page);
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 200);
    assert.equal(posts.length, 2);
});

test('Builder writing correction retains an overlong question and its location after native submission', async t => {
    const {page, posts, responses} = await environment(t, {asset:false, width:320});
    const before = await version(page).inputValue();
    const block = await addRecoveryBlock(page, 'faq', 'Frequently asked questions');
    await block.getByRole('textbox', {name:'Question 1', exact:true}).fill('あ'.repeat(81));
    await block.getByRole('textbox', {name:'Answer 1', exact:true}).fill('午後です。');
    await page.locator('#builder-save-button').press('Enter');
    const alert = page.locator('#builder-draft-errors');
    await alert.waitFor();
    assert.match(await alert.innerText(), /Question 1 in block 6.*243 of 240 bytes/);
    assert.equal(posts.length, 1);
    assert.equal(lastSave(responses).status, 422);
    assert.equal(await version(page).inputValue(), before);
    const item = JSON.parse(await page.locator('[data-stack-input]').inputValue()).at(-1);
    assert.deepEqual(item.entries[0], {question:'あ'.repeat(81), answer:'午後です。'});
});

test('Builder writing recovery keeps a delayed clipboard denial from stealing focus after dismissal', async t => {
    const {page, posts} = await environment(t);
    await page.evaluate(() => {
        Object.defineProperty(navigator, 'clipboard', {configurable:true, value:{
            writeText: () => new Promise((resolve, reject) => { window.denyCopy = reject; }),
        }});
    });
    await title(page).fill('Studio hours');
    await page.getByRole('textbox', {name:'SEO title', exact:true}).fill('Drop in');
    await reviewButton(page).press('Enter');
    const panel = changes(page);
    const keep = panel.getByRole('button', {name:'Keep my writing'});
    await keep.press('Enter');
    await panel.getByRole('button', {name:'Copy all', exact:true}).press('Enter');
    await keep.press('Enter');
    await page.evaluate(() => window.denyCopy(new Error('Permission denied')));
    assert.ok(await keep.evaluate(el => document.activeElement === el));
    assert.equal(await panel.locator('textarea, [download]').count(), 0);
    await page.keyboard.press('Escape');
    assert.equal(posts.length, 0);
});

async function rescueField(page, index, name) {
    const block = page.locator('.studio-card').nth(index);
    if (!await block.evaluate(element => element.open)) await block.locator('summary').first().press('Enter');
    return block.getByRole('textbox', {name, exact:true});
}

async function openFresh(page) {
    const pending = page.context().waitForEvent('page', {timeout:7000});
    await page.getByRole('button', {name:'Recover writing in a new tab'}).press('Enter');
    const fresh = await pending;
    fresh.setDefaultTimeout(7000);
    const dialog = fresh.getByRole('dialog', {name:'Review unsaved writing'});
    await dialog.waitFor();
    assert.equal(fresh.url(), origin + path);
    assert.equal(await fresh.evaluate(() => window.opener), null);
    return {fresh, dialog};
}

for (const [width, theme] of [[320, 'light'], [1440, 'dark']]) {
    test('Builder rescues selected passages after two tabs edit the same block at ' + width + 'px', async t => {
        const {page, context, posts, responses, fixture} = await environment(t, {width, theme});
        const original = await version(page).inputValue();
        const peer = await context.newPage();
        await peer.goto(origin + path, {waitUntil:'domcontentloaded'});
        const heading = 'Our winter studio hours';
        await (await rescueField(peer, 1, 'Heading')).fill(heading);
        await title(peer).fill('Studio visits');
        await save(peer);
        await waitIdle(peer);
        const saved = await version(peer).inputValue();
        assert.notEqual(saved, original);
        assert.equal(lastSave(responses).status, 200);

        await title(page).fill('Private working title');
        await (await rescueField(page, 0, 'Heading')).fill('See what’s on this month');
        await (await rescueField(page, 1, 'Heading')).fill('Visit the studio');
        const passage = 'Drop in Saturday, 10–4. Bring your sketchbook.';
        await (await rescueField(page, 1, 'Body text')).fill(passage);
        await save(page);
        await waitPaused(page);
        assert.equal(lastSave(responses).status, 409);
        assert.equal(await version(page).inputValue(), original);
        const checkpoint = lastSave(responses).state;
        const {fresh, dialog} = await openFresh(page);
        const body = dialog.getByRole('checkbox', {name:'Use unsaved 2. Text · Body text'});
        const hero = dialog.getByRole('checkbox', {name:'Use unsaved 1. Hero · Heading'});
        await body.waitFor();
        const use = dialog.getByRole('button', {name:'Use selected writing'});
        assert.ok(await use.isDisabled());
        assert.equal(await dialog.getByRole('checkbox').count(), 2);
        assert.ok(!await hero.isChecked());
        const held = dialog.locator('li').filter({hasText:'Changed in both tabs'});
        assert.equal(await held.getByRole('checkbox').count(), 0);
        assert.equal(await held.locator('[data-writing-saved]').textContent(), heading);
        assert.equal(await held.locator('[data-writing-local]').textContent(), 'Visit the studio');
        assert.doesNotMatch(await dialog.innerText(), /Private working title|synthetic-browser-token|access_revision/);
        assert.equal(await dialog.locator('[data-writing-title]').textContent(), 'Studio visits');
        assert.equal(await title(fresh).inputValue(), 'Studio visits');
        const stack = fresh.locator('[data-stack-input]');
        const prior = await stack.inputValue();
        assert.equal(await version(fresh).inputValue(), saved);
        await body.press('Space');
        assert.ok(await use.isEnabled());
        assert.match(await dialog.getByRole('status').textContent(), /1 of 2 selected/);
        await fresh.waitForFunction(() => !!document.querySelector('.writing-rescue link').sheet);
        if (process.env.BUILDER_DRAFT_SCREENSHOTS) {
            mkdirSync(process.env.BUILDER_DRAFT_SCREENSHOTS, {recursive:true});
            await dialog.evaluate(element => { element.scrollTop = 0; });
            await fresh.screenshot({path:resolve(process.env.BUILDER_DRAFT_SCREENSHOTS, 'rescue-' + width + '-' + theme + '.png')});
        }
        await fresh.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.ok(await dialog.evaluate(el => [document.documentElement, el, ...el.querySelectorAll('button, section, li, p')]
            .every(node => node.scrollWidth <= node.clientWidth + 1)), 'Long writing reflows at twice the default text size');
        assert.equal(await stack.inputValue(), prior);
        assert.equal(posts.length, 2);
        await use.press('Enter');
        await dialog.waitFor({state:'detached'});
        await fresh.locator('.studio-card').nth(1).locator('summary:focus').waitFor();
        const expected = JSON.parse(prior);
        expected[1].body = passage;
        assert.deepEqual(JSON.parse(await stack.inputValue()), expected);
        assert.equal(expected[1].heading, heading);
        assert.equal(await fresh.locator('#builder-save-status').textContent(), 'Unsaved changes');
        await fresh.locator('[data-history-undo]').press('Enter');
        assert.equal(await stack.inputValue(), prior);
        await fresh.locator('[data-history-redo]').press('Enter');
        assert.deepEqual(JSON.parse(await stack.inputValue()), expected);
        assert.equal(posts.length, 2, 'Comparison, selection, undo and redo never submit');
        await save(fresh);
        await waitIdle(fresh);
        assert.equal(posts.length, 3);
        assert.equal(posts.at(-1).access_revision, saved);
        const receipt = lastSave(responses);
        assert.equal(receipt.status, 200);
        assert.equal(receipt.state.revisions, checkpoint.revisions + 1);
        assert.equal(receipt.state.page.title, 'Studio visits');
        assert.equal(JSON.parse(receipt.state.page.content_json).sections[1].body, passage);
        const preview = await fixture({method:'GET', path:path+'/preview', form:{}, headers:{}});
        assert.ok(preview.body.includes(passage) && preview.body.includes(heading));
        assert.ok(!preview.body.includes('Visit the studio'));
        assert.deepEqual(preview.state.published, checkpoint.published);
        assert.equal(await version(page).inputValue(), original);
        assert.ok(await page.locator('#builder-save-button').isDisabled());
        assert.ok(responses.every(response => !response.browserUrl.includes('rescue-') && !response.browserUrl.includes('sketchbook')));
    });
}

test('Builder rescue leaves the saved editor unchanged on dismissal and detects a later competing save', async t => {
    const {page, context, responses, posts} = await environment(t, {width:768, theme:'light'});
    const faq = await addRecoveryBlock(page, 'faq', 'Frequently asked questions');
    await faq.getByRole('textbox', {name:'Question 1', exact:true}).fill('Where is the entrance?');
    const answer = faq.getByRole('textbox', {name:'Answer 1', exact:true});
    await answer.fill('Use the side entrance');
    await save(page);
    await waitIdle(page);
    assert.equal(lastSave(responses).status, 200);
    const peer = await context.newPage();
    await peer.goto(origin + path, {waitUntil:'domcontentloaded'});
    await title(peer).fill('Plan a visit');
    await save(peer);
    await waitIdle(peer);
    assert.equal(lastSave(responses).status, 200);
    await answer.fill('Use the <strong>garden</strong> door. 駐車場はこちら。');
    await (await rescueField(page, 0, 'Heading')).fill('Plan a visit to the garden');
    await save(page);
    await waitPaused(page);
    assert.equal(lastSave(responses).status, 409);
    const first = await openFresh(page);
    const choice = 'Use unsaved 6. FAQ · FAQ 1 · Answer';
    await first.dialog.getByRole('checkbox', {name:choice}).press('Space');
    assert.equal(await first.dialog.locator('[data-writing-local] strong').count(), 0);
    const prior = await first.fresh.locator('[data-stack-input]').inputValue();
    await first.fresh.keyboard.press('Escape');
    await first.dialog.waitFor({state:'detached'});
    assert.equal(await first.fresh.locator('[data-stack-input]').inputValue(), prior);
    assert.ok(await first.fresh.locator('[data-history-undo]').isDisabled());
    await (await rescueField(page, 5, 'Answer 1')).fill('Use the courtyard gate after 4.');
    const {fresh, dialog} = await openFresh(page);
    await dialog.getByRole('checkbox', {name:choice}).press('Space');
    await dialog.getByRole('checkbox', {name:/Hero/}).press('Space');
    await dialog.getByRole('button', {name:'Use selected writing'}).press('Enter');
    await dialog.waitFor({state:'detached'});
    assert.equal(posts.length, 3);
    const proposed = await fresh.locator('[data-stack-input]').inputValue();
    assert.equal(JSON.parse(proposed)[5].entries[0].answer, 'Use the courtyard gate after 4.');
    assert.equal(JSON.parse(proposed)[0].heading, 'Plan a visit to the garden');
    await fresh.locator('[data-history-undo]').press('Enter');
    assert.equal(await fresh.locator('[data-stack-input]').inputValue(), prior, 'One undo for both changes');
    await fresh.locator('[data-history-redo]').press('Enter');
    assert.equal(await fresh.locator('[data-stack-input]').inputValue(), proposed);
    await title(peer).fill('Updated opening hours');
    await save(peer);
    await waitIdle(peer);
    const latest = lastSave(responses).state;
    await save(fresh);
    await waitPaused(fresh);
    assert.equal(lastSave(responses).status, 409);
    assert.deepEqual(lastSave(responses).state.page, latest.page);
    assert.equal(lastSave(responses).state.revisions, latest.revisions);
    assert.equal(await fresh.locator('[data-stack-input]').inputValue(), proposed);
    assert.equal(posts.length, 5);
});

test('Builder rescue does not share writing after the owner session changes', async t => {
    const {page, context, fixture, posts} = await environment(t);
    await (await rescueField(page, 1, 'Heading')).fill('Private words from the previous session');
    const peer = await context.newPage();
    await peer.goto(origin + path, {waitUntil:'domcontentloaded'});
    await (await rescueField(peer, 1, 'Body text')).fill('Body saved by peer');
    await save(peer);
    await waitIdle(peer);
    await save(page);
    await waitPaused(page);
    await fixture({control:'new-session'});
    const {fresh, dialog} = await openFresh(page);
    await dialog.getByRole('status').filter({hasText:/Could not compare tabs/}).waitFor({timeout:15000});
    assert.equal(await dialog.getByRole('checkbox').count(), 0);
    assert.doesNotMatch(await fresh.locator('body').innerText(), /Private words from the previous session/);
    assert.equal(await fresh.locator('#builder-editor-form').getAttribute('data-unsaved'), 'false');
    assert.equal(posts.length, 2);
});

test('Builder rescue keeps manual recovery when the saved page now uses legacy fields', async t => {
    const {page, fixture, context, posts} = await environment(t, {width:320, theme:'dark'});
    await (await rescueField(page, 1, 'Heading')).fill('Retain these words locally');
    await fixture({control:'peer'});
    await save(page);
    await waitPaused(page);
    const pending = context.waitForEvent('page');
    await page.getByRole('button', {name:'Recover writing in a new tab'}).press('Enter');
    const fresh = await pending;
    const warning = fresh.getByText(/Could not compare tabs/);
    await warning.waitFor();
    assert.ok(await warning.evaluate(el => el.matches(':focus') && el.clientWidth >= 100));
    assert.equal(await fresh.locator('[data-stack-mode]').inputValue(), '');
    assert.doesNotMatch(await fresh.locator('body').innerText(), /Retain these words locally/);
    await reviewButton(page).press('Enter');
    await changes(page).getByRole('button', {name:'Keep my writing'}).press('Enter');
    assert.match(await changes(page).getByRole('textbox', {name:'Changed writing'}).inputValue(), /Retain these words locally/);
    assert.equal(posts.length, 1);
});

test('Builder rescue limits matches to unique editable words and validates repeated groups', async t => {
    const {page, posts} = await environment(t);
    const proof = await page.evaluate(async () => {
        const {collectWriting, compareWriting, proposeWriting} = await import('/assets/builder-writing-review.js?v=1');
        const page = [
            {type:'content', heading:'Original', body:'Linked copy', body_marks:[{href:'/old'}], image_alt:'Outside'},
            {type:'faq', entries:[{question:'Where?', answer:'Same'}, {question:'When?', answer:'Same'}]},
            {type:'hero', draft_only:true, heading:'Private'},
            {type:'hero', button:{url:'/old', label:'Old label'}},
            {type:'form', enabled:false, message_hint:'Filtered'},
            {type:'form', enabled:true, choice:{options:['Coffee', 'Tea']}},
        ];
        const local = structuredClone(page);
        Object.assign(local[0], {heading:'Current', body:'Keep link', image_alt:'New description'});
        local[1].entries[1].answer = 'Ambiguous';
        local[2].heading = 'Hidden draft';
        local[3].button = {url:'/private', label:'Linked'};
        local[4].message_hint = 'Not enabled';
        local[5].choice.options[1] = 'COFFEE';
        const packet = collectWriting(page, local);
        const copy = structuredClone(page);
        const rows = compareWriting(copy, packet);
        const limit = compareWriting(copy, collectWriting(page, [{...page[0], heading:'漢'.repeat(101)}, ...page.slice(1)]));
        packet.passages.push({key:JSON.stringify([3,'hero','button','url']), value:'/private', previous:'/old'});
        return {
            values:rows.map(row => row.value), issue:proposeWriting(copy, rows).problem,
            updated:proposeWriting(copy, [rows[0]]).next[0], unchanged:copy[0].heading,
            order:compareWriting(copy.slice().reverse(), packet).length,
            entries:compareWriting(copy, packet).length, limit:limit[0].reason,
            scope:collectWriting(page, local.slice(1)),
        };
    });
    assert.deepEqual(proof.values, ['Current', 'COFFEE']);
    assert.match(proof.issue, /different name/);
    assert.equal(proof.updated.heading, 'Current');
    assert.equal(proof.updated.body, 'Linked copy');
    assert.equal(proof.updated.body_marks[0].href, '/old');
    assert.equal(proof.unchanged, 'Original');
    assert.equal(proof.entries, 2);
    assert.equal(proof.order, 0);
    assert.equal(proof.scope, null);
    assert.ok(proof.limit);
    assert.equal(posts.length, 0);
});
