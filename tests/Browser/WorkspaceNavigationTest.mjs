import './WorkspaceGuardTest.mjs';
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
const productCss = readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8');
const origin = 'https://workspace.example.test';
const root = '/services/10';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, width, { blocks = false, javaScriptEnabled = true } = {}) {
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
    context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled });
    const responses = [];
    await context.route('**/*', async route => {
        const req = route.request(); const url = new URL(req.url());
        // Inline enhancements have dedicated routed coverage; keep native navigation coverage here.
        if (['/assets/builder-font-catalog.js', '/assets/settings-save.js', '/assets/email-alert-save.js', '/assets/blog-layout-save.js', '/assets/builder-draft-save.js', '/assets/store-quote-estimate.js', '/assets/store-quote-reference.js'].includes(url.pathname)) return route.abort();
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: css });
        assert.equal(url.origin, origin, 'No external requests');
        if (['/assets/media-batch-upload.js', '/assets/media-photo-queue.js', '/assets/builder-canvas-media-source.js',
            '/assets/media-photo-queue.css', '/assets/builder-release-address.js', '/assets/builder-release-choices.js',
            '/assets/builder-design-picker.js', '/assets/design-comparison.js',
            '/assets/builder-page-copy.css', '/assets/builder-page-copy.js', '/assets/builder-page-address.js',
            '/assets/design-comparison.css', '/assets/builder-gallery-comparison.css', '/assets/store-product-card.css', '/assets/store-product-card.js'].includes(url.pathname)) {
            return route.fulfill({ contentType: url.pathname.endsWith('.js') ? 'text/javascript' : 'text/css',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        }
        if (/^\/assets\/(article-draft|article-text-limits|store-draft|store-product-media|paid-offer-draft|forum-editor|forum-thread|forum-reply|forum-reply-decision|forms-settings|forms-inbox-tools|forms-inbox-reader|media-picker|builder-starter-reset|statistics-filters)\.js$/.test(url.pathname)) return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url), 'utf8') });
        if (req.method() === 'GET' && ['/assets/builder-listing-editor.css', '/assets/builder-listing-editor.js',
            '/assets/builder-listings.css', '/assets/builder-listings.js', '/assets/builder-site-examples.css',
            '/assets/builder-import-check.js'].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (['/assets/builder-find.css', '/assets/builder-find.js', '/assets/builder-photos.css'].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (req.method() === 'GET' && ['/assets/builder-inside-pages.css', '/assets/builder-visitor-paths.css'].includes(url.pathname)) {
            return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (url.pathname === '/assets/member-downloads.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/member-downloads.css', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/paid-access-workspace.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/paid-access-workspace.css', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/media-library.css') return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/media-library.css',import.meta.url),'utf8')});
        if (url.pathname === '/assets/forum-home.css') return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/forum-home.css',import.meta.url),'utf8')});
        if (url.pathname === '/assets/scenes/sitecritter-forum-conversations-v1-1536.webp') return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname,import.meta.url))});
        if (/^\/assets\/scenes\/sitecritter-statistics-guide-v1-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname,import.meta.url))});
        if (/^\/assets\/scenes\/sitecritter-(?:builder|guide|workshop)-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        if (url.pathname === '/assets/first-homepage.css') {
            return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/first-homepage.css', import.meta.url)) });
        }
        if (['/assets/website-directory.css', '/assets/website-directory.js',
            '/assets/saved-page-preview.css', '/assets/saved-page-preview.js'].includes(url.pathname)) {
            return route.fulfill({contentType:url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: appCss });
        if (url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: productCss });
        if (req.method() === 'GET' && ['/assets/store-destinations.css', '/assets/store-destinations.js'].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (url.pathname === '/assets/store-quote-options.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/store-quote-options.css', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/store-draft-list.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/store-draft-list.css', import.meta.url), 'utf8') });
        if (blocks && /^\/assets\/builder-[a-z0-9-]+\.(?:js|css)$/.test(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.js') ? 'text/javascript' : 'text/css',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (['/assets/block-studio.js','/assets/block-studio.css'].includes(url.pathname)) {
            // Native forms keep the product's real layout CSS while the optional
            // editor enhancement stays unavailable outside its dedicated cases.
            if (!blocks && url.pathname.endsWith('.js')) return route.abort();
            return route.fulfill({ contentType:url.pathname.endsWith('.js')?'text/javascript':'text/css',
                body:readFileSync(new URL('../../public'+url.pathname,import.meta.url),'utf8') });
        }
        if (['/assets/scenes/sitecritter-builder-scene-v1-640.webp', '/assets/scenes/sitecritter-media-scene-v1-640.webp', '/assets/scenes/sitecritter-release-scene-v1-640.webp'].includes(url.pathname)) {
            return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        }
        if (url.pathname === '/assets/sitecritter-guide-mascot.webp' || /^\/assets\/builder-demos\/(?:[a-z-]+|block-layouts-[1-9]\d*)\.webp$/.test(url.pathname)) {
            return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });

        assert.ok(/^\/services\/(10|11|999)(?:\/[a-z0-9/-]+)?$/.test(url.pathname), url.pathname);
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

async function focusByKeyboard(page, target) {
    // Traverse at most one current tab cycle; long editors and grouped menus
    // must not fail solely because their real focus order exceeds a fixed 65 steps.
    const steps = await page.locator('a[href],button,input,select,textarea,summary,[tabindex]').evaluateAll(nodes =>
        nodes.filter(el => el.tabIndex >= 0 && !el.disabled && el.checkVisibility()).length + 1);
    for (let i = 0; i < steps && !(await target.evaluate(el => el === document.activeElement)); i++) {
        const backwards = await target.evaluate(el => !!(el.compareDocumentPosition(document.activeElement) & Node.DOCUMENT_POSITION_FOLLOWING));
        await page.keyboard.press(backwards ? 'Shift+Tab' : 'Tab');
    }
    assert.ok(await target.evaluate(el => el === document.activeElement), 'Target reachable by Tab within one current focus cycle');
    assert.ok(await target.evaluate(el => {
        const css = getComputedStyle(el); return el.getBoundingClientRect().height >= 44
            && ((css.outlineStyle !== 'none' && parseFloat(css.outlineWidth) > 0) || css.boxShadow !== 'none');
    }), 'Large visible keyboard focus target');
}
async function keyboard(page, target) {
    await focusByKeyboard(page, target);
    await page.keyboard.press('Enter');
}
async function openRedirectDraft(page) {
    const draft = page.locator('#redirect-draft-options');
    if (await draft.getAttribute('open') === null) {
        const toggle = draft.locator(':scope > summary');
        await keyboard(page, toggle);
        assert.notEqual(await draft.getAttribute('open'), null);
        assert.equal(await toggle.evaluate(el => el === document.activeElement), true);
    }
}
async function fits(page) { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); }
async function openPanelMenu(page) {
    const panelMenu = page.locator('[data-panel-menu]');
    if (await panelMenu.count() && !await panelMenu.evaluate(el => el.open)) await panelMenu.locator('summary').press('Enter');
}

async function menu(page) {
    const compact = page.locator('.site-navigation-compact');
    if (await compact.isVisible() && !(await compact.getAttribute('open') !== null)) {
        await keyboard(page, compact.locator('summary'));
    }
    return page.getByRole('navigation', { name: 'Website navigation', exact: true });
}
for (const path of ['/forms','/builder/releases','/store/products','/store/products/1/quote']) {
    test('Duplicated website navigation preserves keyboard context across responsive layouts in '+path, async t => {
        const {page,responses} = await environment(t,1440,{javaScriptEnabled:true});
        assert.equal((await page.goto(origin+root+path)).status(),200);
        if (path === '/builder/releases') {
            // The fixture has no operator-bound publishing destination. Check
            // the local module initialized without copying or sending the note.
            assert.equal(await page.locator('[data-copy-address-note]').evaluate(el => el.hidden), false);
        }
        const nav = page.getByRole('navigation',{name:'Website navigation',exact:true});
        const wide = nav.locator('.site-navigation-wide');
        const compact = nav.locator('.site-navigation-compact');
        const wideLink = wide.locator('a').first();
        const compactLink = compact.locator('a').first();
        const href = await wideLink.getAttribute('href');
        assert.equal(await compactLink.getAttribute('href'),href);
        await wideLink.focus();
        const before = responses.length;
        await page.setViewportSize({width:390,height:950});
        await compact.waitFor();
        await compactLink.and(page.locator(':focus')).waitFor({state:'visible'});
        assert.equal(await compact.evaluate(el=>el.open),true);
        assert.equal(await compactLink.getAttribute('href'),href);
        await fits(page);
        await page.setViewportSize({width:1440,height:950});
        await wideLink.and(page.locator(':focus')).waitFor({state:'visible'});
        assert.equal(await wideLink.getAttribute('href'),href);
        await page.setViewportSize({width:390,height:950});
        await compactLink.and(page.locator(':focus')).waitFor({state:'visible'});
        const summary = compact.locator('summary');
        await summary.press('Space');
        assert.equal(await compact.evaluate(el=>el.open),false);
        await page.setViewportSize({width:1440,height:950});
        await wide.locator('a[aria-current]').and(page.locator(':focus')).waitFor({state:'visible'});
        const heading = page.locator('h1').first();
        await heading.evaluate(el=>{el.tabIndex=-1;el.focus();});
        await page.setViewportSize({width:390,height:950});
        await compact.waitFor();
        assert.equal(await compact.evaluate(el=>el.open),false,'Explicitly closed menu stays closed');
        assert.equal(await heading.evaluate(el=>el===document.activeElement),true,'Unrelated focus must not move');
        assert.equal(responses.length,before,'Responsive navigation changes make no requests');
        await fits(page);
        await page.setViewportSize({width:1440,height:950});
        await wideLink.waitFor();
        await wideLink.focus();
        await page.setViewportSize({width:390,height:950});
        await compactLink.and(page.locator(':focus')).waitFor({state:'visible'});
        await Promise.all([page.waitForURL(origin+href),page.keyboard.press('Enter')]);
        assert.equal(new URL(page.url()).pathname,href);
    });
}

for (const [width, javaScriptEnabled] of [[768, false], [1200, true], [1280, false]]) {
    test(`Message and release tools keep the website switcher within reach at ${width}px`, async t => {
        const { page } = await environment(t, width, { javaScriptEnabled });
        for (const [path, tool] of [['/forms', 'messages'], ['/builder/releases', 'redirects']]) {
            assert.equal((await page.goto(origin + root + path)).status(), 200);
            const menu = page.getByRole('navigation', { name: 'Website navigation' });
            const toggle = menu.locator('summary');
            const link = menu.getByRole('link', { name: 'Switch website', exact: true });
            assert.equal(await toggle.isVisible(), width < 1280);
            if (width < 1280) {
                assert.ok((await menu.boundingBox()).height <= 80, 'a closed menu leaves the main action in view');
                await toggle.press('Enter');
            }
            assert.equal(await link.isVisible(), true);
            assert.equal(await link.getAttribute('href'), root + '/switch-website?tool=' + tool + '&from_tool=' + tool);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            if (width < 1280) {
                await toggle.press('Space');
                assert.equal(await link.isVisible(), false);
            }
        }
    });
}

for (const [width, javaScriptEnabled] of [[390, false], [1440, true]]) {
    test(`Cancelling a website switch returns to the original Messages tool at ${width}px`, async t => {
        const {page, responses} = await environment(t, width, {javaScriptEnabled});
        const source = origin + root + '/forms';
        assert.equal((await page.goto(source + '?q=original-search')).status(), 200);
        const nav = await menu(page);
        await nav.getByRole('link', {name: 'Switch website', exact: true}).press('Enter');
        await page.waitForURL(origin + root + '/switch-website?tool=messages&from_tool=messages');
        await page.getByLabel('Open in', {exact: true}).selectOption('builder');
        await page.getByRole('searchbox').fill('Second synthetic');
        await page.getByRole('button', {name: 'Search', exact: true}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('tool') === 'builder' && url.searchParams.get('q') === 'Second synthetic');
        await page.getByRole('link', {name: 'In Builder', exact: true}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('show') === 'builder');
        assert.equal(new URL(page.url()).searchParams.get('from_tool'), 'messages');
        const result = page.getByRole('article', {name: 'Second synthetic website'});
        assert.equal(await result.getByRole('link', {name: /Edit website/}).getAttribute('href'), '/services/11/builder');
        const back = page.getByRole('link', {name: 'Back to Messages', exact: true});
        assert.equal(await back.getAttribute('href'), root + '/forms');
        await fits(page);
        await back.press('Enter');
        await page.waitForURL(source);
        assert.equal(responses.at(-1).status, 200);
    });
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
        // Arm the dialog timeout only after traversing the editor's tab order.
        await focusByKeyboard(page, links);
        const warning = page.waitForEvent('dialog').then(async dialog => {
            assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss();
        });
        await Promise.all([page.keyboard.press('Enter'), warning]);
        assert.equal(new URL(page.url()).pathname, editor);
        assert.equal(await page.locator('[name="form_heading"]').inputValue(), 'Keep my design edit');
        // Accept leaving deliberately; Back restores the original tab's draft in Chromium.
        await focusByKeyboard(page, links);
        const leave = page.waitForEvent('dialog').then(dialog => dialog.accept());
        await Promise.all([page.waitForURL(origin + root + '/forms'), page.keyboard.press('Enter'), leave]);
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

test('Add block connects site content without submitting or losing the unsaved design', async t => {
    const { page, context, responses, fixture } = await environment(t, 390, { blocks: true });
    const owner = origin + root + '/builder/pages/create?design=studio#design';
    await page.goto(owner);
    const initial = responses[0].state;
    const editor = page.getByRole('dialog', { name: 'Visual editor' });
    const tray = editor.locator('.visual-library');
    const search = tray.getByRole('searchbox', { name: 'Search blocks' });
    await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    const draft = page.locator('[data-stack-input]');
    const before = await draft.inputValue();
    await editor.locator('[data-canvas-add]').press('Enter');
    await search.fill('Text');
    await search.press('ArrowDown');
    await page.keyboard.press('Enter');
    await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
    const edit = await draft.inputValue();
    assert.equal(JSON.parse(edit).length, JSON.parse(before).length + 1);
    assert.equal(await editor.locator('[data-canvas-save-state]').innerText(), 'Unsaved');
    await editor.locator('[data-canvas-add]').press('Enter');
    for (const [query, label, path, title] of [
        ['blog', 'Blog articles', '/articles', 'Articles'],
        ['forum', 'Forum', '/forum', 'Forum'],
        ['  Paid   Access ', 'Paid access', '/paid-access', 'Paid access'],
        ['store products', 'Store products', '/store/products', 'Products'],
        ['inbox', 'Form inbox', '/forms', 'Website messages'],
    ]) {
        const link = tray.getByRole('link', { name: new RegExp(label) });
        await search.fill(query);
        await search.press('Enter');
        assert.equal(context.pages().length, 1);
        assert.match(await link.innerText(), /Opens in a new tab/);
        assert.equal(await link.getAttribute('href'), root + path);
        await search.press('ArrowDown');
        assert.ok(await link.evaluate(el => el === document.activeElement));
        const opened = context.waitForEvent('page');
        await page.keyboard.press('Enter');
        const tool = await opened;
        await tool.getByRole('heading', { name: title, exact: true, level: 1 }).waitFor({timeout: 5000});
        assert.equal(tool.url(), origin + root + path);
        assert.equal(await tool.evaluate(() => window.opener), null);
        await tool.close();
        assert.ok(await tray.isVisible());
        assert.equal(await search.inputValue(), query);
        assert.equal(await draft.inputValue(), edit);
        assert.equal(page.url(), owner);
        for (const identity of [{ customer: 2 }, { roles: ['admin'] }, { signedOut: true }]) {
            const denied = await fixture({ path: root + path, ...identity });
            assert.ok([302, 403, 404].includes(denied.status));
            assert.ok(!denied.body.includes('aria-label="Website navigation"'));
            assert.deepEqual(denied.state, initial);
        }
    }
    for (const response of responses) assert.deepEqual(response.state, initial);
});

test('Builder publishes nothing when opening the public Store link helper in another tab',{timeout:30000},async t=>{
    const {page,editor,responses}=await environment(t,390);
    await page.goto(origin+editor);
    const state=responses[0].state;
    const draft=page.locator('[name="form_heading"]');
    await draft.fill('Keep this unsaved Builder edit');
    const link=page.getByRole('link',{name:'Get published Store link (new tab)',exact:true});
    assert.equal(await link.getAttribute('href'),root+'/store/publication?for=builder-link');
    const pending=page.waitForEvent('popup');
    await link.press('Enter');
    const popup=await pending;
    const shareUrl=origin+root+'/store/publication?for=builder-link';
    // A noopener popup can emit before its initial empty document navigates.
    await popup.waitForURL(shareUrl,{waitUntil:'domcontentloaded'});
    assert.equal(popup.url(),shareUrl);
    assert.equal(await popup.evaluate(()=>window.opener),null);
    assert.equal(page.url(),origin+editor);
    assert.equal(await draft.inputValue(),'Keep this unsaved Builder edit');
    assert.deepEqual(responses.at(-1).state,state);
    await popup.close();
    // The test ends without saving or discarding the open draft through app code.
});
test('fixture teardown drains a late iframe preview request before PHP exits', { timeout: 30000 }, async t => {
    const { page, editor, lifecycle } = await environment(t, 390);
    await page.goto(origin + editor);
    // The real editor lazy-loads its preview below the phone viewport. Bring it
    // into view so changing src actually starts the request this test must drain.
    await page.locator('iframe').scrollIntoViewIfNeeded();
    let entered;
    const started = new Promise(resolve => { entered = resolve; });
    lifecycle.entered = entered;
    await page.evaluate(url => { document.querySelector('iframe').src = url; }, origin + editor + '/preview?fixture_teardown=1');
    await started;
    // End with an actual routed preview request still pending. Teardown must
    // drain the browser handler/RPC before closing the PHP process.
});

for (const enabled of [false,true]) test('Shared website navigation keeps full-size labels readable at doubled text (JS '+enabled+')', async t=>{
    const {page,responses}=await environment(t,390,{javaScriptEnabled:enabled});
    const methods=[],failures=[];
    page.on('request',req=>methods.push(req.method()));
    const linksOf=branch=>branch.locator('a').evaluateAll(links=>links.map(el=>[
        el.textContent.trim(),el.getAttribute('href'),el.getAttribute('aria-current')
    ]));
    for(const path of ['/forms','/builder','/store/products']){
        await page.goto(origin+root+path);
        const nav=page.getByRole('navigation',{name:'Website navigation',exact:true});
        const wide=nav.locator('.site-navigation-wide');
        const compact=nav.locator('.site-navigation-compact');
        const expected=await linksOf(wide);
        assert.ok(expected.length>=12);
        assert.equal(expected.filter(link=>link[2]==='page').length,1);
        assert.ok(expected.every(link=>link[1]===root||link[1].startsWith(root+'/')||link[1].startsWith(root+'#')));
        for(const scale of [1,2])for(const width of [320,390,768,1200,1440]){
            await page.setViewportSize({width,height:950});
            await page.evaluate(scale=>document.documentElement.style.fontSize=scale*100+'%',scale);
            const isCompact=await compact.isVisible();
            if(isCompact&&await compact.getAttribute('open')===null)await compact.locator('summary').press('Enter');
            const branch=isCompact?compact.locator('.site-navigation-links'):wide;
            assert.deepEqual(await linksOf(branch),expected);
            const result=await branch.evaluate(el=>{
                const walker=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);
                let node,count=0;
                const broken=[];
                while(node=walker.nextNode()){
                    const parent=node.parentElement;
                    if(!parent.getClientRects().length||getComputedStyle(parent).visibility==='hidden')continue;
                    for(const word of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();
                        range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
                        const rects=[...range.getClientRects()];
                        if(!rects.length)continue;
                        count++;
                        if(new Set(rects.map(rect=>Math.round(rect.y))).size>1)broken.push(word[0]);
                    }
                }
                const style=getComputedStyle(el);
                const links=[...el.querySelectorAll('a')];
                return {count,broken,display:style.display,tracks:style.gridTemplateColumns.split(' ').filter(track=>parseFloat(track)>0).length,
                    font:parseFloat(getComputedStyle(links[0]).fontSize),scroll:document.documentElement.scrollWidth,
                    clipped:links.filter(link=>{const box=link.getBoundingClientRect();return box.left<-1||box.right>innerWidth+1;}).length};
            });
            const label=path+' '+width+'px at '+scale*100+'%';
            assert.ok(result.count>=20,label);
            if(result.broken.length)failures.push([label,result.broken]);
            assert.ok(result.scroll<=width,label);
            assert.equal(result.clipped,0,label);
            assert.equal(result.font,14.8*scale,label);
            if(scale===1&&width===390)assert.equal(result.tracks,2,label);
            if(scale===1&&width===1440)assert.equal(result.display,'flex',label);
            if(path==='/store/products'&&scale===1&&[768,1200].includes(width))assert.equal(result.tracks,4,label);
            if(!result.broken.length&&path==='/store/products'&&scale===2&&[768,1200].includes(width))assert.equal(result.tracks,2,label);
            if(!result.broken.length&&scale===2&&width===390)assert.equal(result.tracks,1,label);
            if(isCompact&&scale===2&&width===390){
                await compact.locator('summary').focus();
                await page.keyboard.press('Tab');
                assert.ok(await branch.locator('a').first().evaluate(el=>el===document.activeElement));
            }
        }
    }
    assert.deepEqual(failures,[]);
    assert.ok(methods.every(method=>method==='GET'));
    assert.deepEqual(responses[0].state,responses.at(-1).state);
});

const modules = [
    ['', 'Overview'], ['/builder', 'Edit website'], ['/media', 'Media'], ['/forms', 'Messages'],
    ['/forms/email-settings', 'Email alerts'], ['/statistics', 'Statistics'],
    ['/articles', 'Articles'], ['/forum', 'Forum'], ['/store/products', 'Products'],
    ['/paid-access', 'Paid access'], ['/builder/releases', 'Publish & redirects'],
];
for (const width of [390, 1440]) {
    test(`Statistics keeps one main landmark and working skip navigation at ${width}px`, { timeout: 60000 }, async t => {
        const { page } = await environment(t, width);
        for (const [path, status, region] of [
            [root + '/statistics', 200, 'statistics'],
            [root + '/statistics?timezone[]=invalid', 422, 'statistics'],
            ['/services/999/statistics', 404, 'statistics-error'],
        ]) {
            assert.equal((await page.goto(origin + path)).status(), status);
            assert.equal(await page.getByRole('main').count(), 1);
            assert.equal(await page.locator('#sitecritter-app-main #' + region).count(), 1);
            await page.keyboard.press('Tab');
            assert.equal(await page.getByRole('link', { name: 'Skip to main content', exact: true }).evaluate(el => el === document.activeElement), true);
            await page.keyboard.press('Enter');
            assert.equal(await page.locator('#sitecritter-app-main').evaluate(el => el === document.activeElement), true);
            await fits(page);
            if (process.env.WORKSPACE_SCREENSHOT_DIR) {
                await page.screenshot({ path: resolve(process.env.WORKSPACE_SCREENSHOT_DIR, `statistics-${status}-${width}.png`), fullPage: true });
            }
        }
    });
    test(`all implemented modules keep selected site and keyboard return paths at ${width}px`, { timeout: 120000 }, async t => {
        const { page, responses, fixture } = await environment(t, width);
        for (const site of [10, 11]) {
            const base = '/services/' + site;
            await page.goto(origin + base);
            const initial = responses.at(-1).state;
            for (const [path, label] of modules.slice(1)) {
                const nav = await menu(page);
                const link = nav.getByRole('link', { name: label, exact: true }).filter({ visible: true });
                assert.equal(await link.getAttribute('href'), base + path);
                await keyboard(page, link); await page.waitForURL(origin + base + path);
                assert.equal(responses.at(-1).status, 200, base + path);
                const current = await menu(page);
                assert.equal(await current.locator('a[aria-current="page"]').filter({ visible: true }).innerText(), label);
                for (const href of await current.locator('a').evaluateAll(links => links.map(link => link.getAttribute('href')))) {
                    assert.ok(href === base || href.startsWith(base + '#') || href.startsWith(base + '/'), href);
                }
                await fits(page);
                await keyboard(page, current.getByRole('link', { name: 'Overview', exact: true }).filter({ visible: true }));
                await page.waitForURL(origin + base);
                assert.deepEqual(responses.at(-1).state, initial);
            }
        }
        const before = responses.at(-1).state;
        for (const [path] of modules) {
            for (const identity of [{ customer: 2 }, { roles: ['admin'] }, { signedOut: true }]) {
                const denied = await fixture({ path: root + path, ...identity });
                assert.ok(denied.status >= 300, `${path}: ${JSON.stringify(identity)}`);
                assert.ok(!denied.body.includes('aria-label="Website navigation"'));
                assert.deepEqual(denied.state, before);
            }
        }
    });
    test(`module editors and secondary forms preserve canceled navigation and Back at ${width}px`, { timeout: 120000 }, async t => {
        const { page, responses } = await environment(t, width);
        const editors = [
            ['/articles/new', 'title', 'Keep my article'],
            ['/forum/categories/new', 'name', 'Keep my category'],
            ['/store/products/new', 'name', 'Keep my product'],
            ['/paid-access/new', 'name', 'Keep my offer'],
            ['/forms/email-settings', 'recipient', 'keep@example.test'],
            ['/store/products/1/quote', 'quantity', '3'],
            ['/paid-access/member-downloads', 'name', 'Keep my member'],
            ['/paid-access/private-pages', 'title', 'Keep my private page'],
            ['/builder/releases', 'redirects', '/old -> /contact'],
        ];
        for (const [path, name, value] of editors) {
            await page.goto(origin + root + path);
            if (path === '/builder/releases') {
                assert.equal(await page.locator('#redirect-draft-options').getAttribute('open'), null);
                await openRedirectDraft(page);
            }
            const control = page.locator(`[name="${name}"]`).first(); await control.fill(value);
            if (path === '/store/products/new') {
                assert.equal(await page.locator('[data-product-card]:visible [data-card-field="name"]').textContent(), value);
            }
            const snapshot = await page.locator('form').evaluateAll(forms => forms.map(form => [...form.elements].map(field => [field.name, field.value, field.checked])));
            const initial = responses.at(-1).state;
            for (let repeat = 0; repeat < 2; repeat++) {
                const nav = await menu(page);
                const warned = page.waitForEvent('dialog').then(dialog => { assert.equal(dialog.type(), 'beforeunload'); return dialog.dismiss(); });
                await keyboard(page, nav.getByRole('link', { name: 'Overview', exact: true }).filter({ visible: true })); await warned;
                assert.equal(new URL(page.url()).pathname, root + path);
                assert.deepEqual(await page.locator('form').evaluateAll(forms => forms.map(form => [...form.elements].map(field => [field.name, field.value, field.checked]))), snapshot);
            }
            if (path === '/paid-access/new') {
                const canceled = page.waitForEvent('dialog').then(dialog => dialog.dismiss());
                await keyboard(page, page.getByRole('link', { name: 'Cancel', exact: true })); await canceled;
                assert.equal(await control.inputValue(), value);
            }
            const leave = page.waitForEvent('dialog').then(dialog => dialog.accept());
            await Promise.all([page.waitForURL(origin + root), keyboard(page, (await menu(page)).getByRole('link', { name: 'Overview', exact: true }).filter({ visible: true })), leave]);
            assert.deepEqual(responses.at(-1).state, initial);
            await page.goBack();
            if (path === '/builder/releases') await openRedirectDraft(page);
            await control.waitFor();
            // Reloaded history entries need not persist an accepted discard. Restored entries must still warn if dirty.
            if (await control.inputValue() === value) {
                const warned = page.waitForEvent('dialog').then(dialog => dialog.dismiss());
                await keyboard(page, (await menu(page)).getByRole('link', { name: 'Messages', exact: true }).filter({ visible: true })); await warned;
                assert.equal(await control.inputValue(), value);
                const accepted = page.waitForEvent('dialog').then(dialog => dialog.accept());
                await Promise.all([page.waitForURL(origin + root), page.goto(origin + root), accepted]);
            }
            await fits(page);
        }
    });
}

for (const width of [390, 1440]) {
    test(`secondary validation recovery and repeated saved navigation at ${width}px`, { timeout: 60000 }, async t => {
        const { page, responses } = await environment(t, width);
        await page.goto(origin + root + '/builder/blog-layout');
        await page.locator('[name="layout"][value="feature"]').check();
        await page.locator('[name="show_details"]').uncheck();
        const canceled = page.waitForEvent('dialog').then(dialog => dialog.dismiss());
        await keyboard(page, (await menu(page)).getByRole('link', { name: 'Articles', exact: true }).filter({ visible: true })); await canceled;
        assert.ok(await page.locator('[name="layout"][value="feature"]').isChecked());
        assert.equal(await page.locator('[name="show_details"]').isChecked(), false);
        await page.getByRole('button', { name: 'Save layout', exact: true }).click();
        await page.waitForURL(origin + root + '/builder/blog-layout');
        await page.getByText(/Blog layout saved/).first().waitFor();
        await keyboard(page, (await menu(page)).getByRole('link', { name: 'Products', exact: true }).filter({ visible: true }));
        await page.waitForURL(origin + root + '/store/products');
        await page.goto(origin + root + '/store/products/1/quote');
        await page.locator('[name="quantity"]').fill('invalid');
        await page.getByRole('button', { name: 'Save quote', exact: true }).click();
        await page.locator('[role="alert"]').waitFor();
        assert.equal(responses.at(-1).status, 422);
        assert.equal(await page.locator('[name="quantity"]').inputValue(), 'invalid');
        const retained = page.waitForEvent('dialog').then(dialog => dialog.dismiss());
        await keyboard(page, (await menu(page)).getByRole('link', { name: 'Messages', exact: true }).filter({ visible: true })); await retained;
        assert.equal(await page.locator('[name="quantity"]').inputValue(), 'invalid');
        await page.locator('[name="quantity"]').fill('2');
        await page.getByRole('button', { name: 'Save quote', exact: true }).click();
        await page.waitForURL(/\/store\/quotes\/\d+$/);
        for (let cycle = 0; cycle < 2; cycle++) {
            await keyboard(page, (await menu(page)).getByRole('link', { name: 'Overview', exact: true }).filter({ visible: true }));
            await page.waitForURL(origin + root);
            await page.goBack(); await page.waitForURL(/\/store\/quotes\/\d+$/);
        }
        await keyboard(page, (await menu(page)).getByRole('link', { name: 'Statistics', exact: true }).filter({ visible: true }));
        await page.waitForURL(origin + root + '/statistics');
        await page.getByLabel('Reporting timezone').fill('Invalid/Timezone');
        await page.getByRole('button', { name: 'Apply dates', exact: true }).click();
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 422);
        await keyboard(page, (await menu(page)).getByRole('link', { name: 'Overview', exact: true }).filter({ visible: true }));
        await page.waitForURL(origin + root);
        assert.equal(responses.at(-1).state.jobs, 0);
        assert.deepEqual(responses.at(-1).state.published, ['.', '..']);
        await fits(page);
    });
}

test('a newer module navigation supersedes an interrupted routed request without stale site context', { timeout: 30000 }, async t => {
    const { page, lifecycle, responses } = await environment(t, 390);
    await page.goto(origin + root + '/articles');
    let entered;
    const started = new Promise(resolve => { entered = resolve; }); lifecycle.entered = entered;
    const previous = page.goto(origin + root + '/statistics?fixture_teardown=1').catch(error => {
        assert.match(error.message, /ERR_ABORTED|interrupted/);
    });
    await started;
    await page.goto(origin + root + '/forum'); await previous;
    assert.equal(new URL(page.url()).pathname, root + '/forum');
    assert.equal(await (await menu(page)).locator('a[aria-current="page"]').filter({ visible: true }).innerText(), 'Forum');
    assert.equal(responses.at(-1).state.jobs, 0);
    assert.deepEqual(responses.at(-1).state.published, ['.', '..']);
});

for (const width of [390,1440]) {
    test(`enhanced block save and module return retain the owned site at ${width}px`,{timeout:60000},async t=>{
        const {page,editor,responses}=await environment(t,width,{blocks:true});
        await page.goto(origin+editor);
        const studio=page.locator('#block-studio');await studio.waitFor({state:'visible'});
        const initial=responses[0].state;
        await studio.getByRole('button',{name:'Add block',exact:true}).click();
        await studio.getByRole('button',{name:/^Text\b/}).click();
        await studio.locator('[data-stack-list] > :last-child').getByLabel('Heading',{exact:true}).fill('Saved routed block');
        const posted=page.waitForResponse(r=>r.request().method()==='POST');
        await page.locator('#builder-save-button').click();await posted;
        await page.getByRole('status').filter({hasText:'Draft saved.'}).waitFor();
        await studio.waitFor({state:'visible'});
        assert.equal(await studio.locator('[data-stack-list] > :last-child').getByLabel('Heading',{exact:true}).inputValue(),'Saved routed block');
        const saved=responses.at(-1).state;
        assert.equal(saved.revisions,initial.revisions+1);assert.equal(saved.jobs,0);assert.deepEqual(saved.published,['.','..']);
        const navigation=await menu(page);
        await keyboard(page,navigation.getByRole('link',{name:'Messages',exact:true}).filter({visible:true}));
        await page.waitForURL(origin+root+'/forms');assert.deepEqual(responses.at(-1).state,saved);
        await page.goBack();await studio.waitFor({state:'visible'});
        assert.equal(new URL(page.url()).pathname,editor);
        assert.equal(await studio.locator('[data-stack-list] > :last-child').getByLabel('Heading',{exact:true}).inputValue(),'Saved routed block');
    });
}

for (const width of [390, 1440]) {
    test(`canceled sidebar navigation preserves the design draft at ${width}px`, {timeout:30000}, async t => {
        const {page,fixture,editor,responses}=await environment(t,width);
        await page.goto(origin+editor);
        const before=responses[0].state;
        await page.locator('[name="form_heading"]').fill('Keep my sidebar navigation edit');
        const panelMenu=page.locator('[data-panel-menu]');
        if(!await panelMenu.evaluate(el=>el.open))await panelMenu.locator('summary').press('Enter');
        const warning=new Promise(resolve=>page.once('dialog',async dialog=>{
            assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();resolve();
        }));
        await page.getByRole('navigation',{name:'Main navigation',exact:true}).getByRole('link',{name:'Dashboard',exact:true}).click();
        await warning;
        assert.equal(new URL(page.url()).pathname,editor);
        assert.equal(await page.locator('[name="form_heading"]').inputValue(),'Keep my sidebar navigation edit');
        assert.deepEqual((await fixture({method:'GET',path:editor})).state,before);
    });

    test(`panel appearance follows the device or an explicit saved choice at ${width}px`, async t => {
        const { page, editor } = await environment(t, width);
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.goto(origin + editor);
        const group = page.getByRole('radiogroup', {name: 'Appearance'});
        const choice = group.locator('input:checked');
        await openPanelMenu(page);
        await choice.waitFor();
        assert.equal(await choice.inputValue(), 'system');
        const theme = () => page.locator('html').getAttribute('data-bs-theme');
        assert.equal(await theme(), 'dark');
        const header = () => page.getByRole('navigation', { name: 'Main navigation', exact: true }).evaluate(el => getComputedStyle(el).backgroundColor);
        assert.equal(await header(), 'rgb(24, 23, 26)');
        assert.equal(await page.getByRole('navigation', { name: 'Customer management', exact: true }).evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(24, 23, 26)');
        const secondaryContrast = () => page.getByRole('link',{name:'Back to builder',exact:true}).evaluate(el => {
            const rgb = text => text.match(/[\d.]+/g).slice(0, 3).map(Number);
            const luminance = values => values.map(v => { const s = v / 255; return s <= .04045 ? s / 12.92 : ((s + .055) / 1.055) ** 2.4; }).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
            let parent = el;
            while (getComputedStyle(parent).backgroundColor === 'rgba(0, 0, 0, 0)' && parent.parentElement) parent = parent.parentElement;
            const ink = luminance(rgb(getComputedStyle(el).color)), paper = luminance(rgb(getComputedStyle(parent).backgroundColor));
            return (Math.max(ink, paper) + .05) / (Math.min(ink, paper) + .05);
        });
        assert.ok(await secondaryContrast() >= 4.5, 'Editor navigation remains readable on the dark panel');
        if (process.env.PANEL_APPEARANCE_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.PANEL_APPEARANCE_SCREENSHOT_DIR, `panel-dark-${width}.png`) });
        await choice.focus();
        assert.equal(await choice.evaluate(el => getComputedStyle(el.parentElement).outlineStyle), 'solid');
        await page.keyboard.press('ArrowLeft');
        assert.equal(await choice.inputValue(), 'light');
        assert.ok(await choice.evaluate(el => el === document.activeElement));
        assert.equal(await theme(), 'light');
        assert.equal(await header(), 'rgb(255, 255, 255)');
        assert.equal(await page.getByRole('navigation', { name: 'Customer management', exact: true }).evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 255, 255)');
        assert.ok(await secondaryContrast() >= 4.5, 'Editor navigation remains readable on the light panel');
        if (process.env.PANEL_APPEARANCE_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.PANEL_APPEARANCE_SCREENSHOT_DIR, `panel-light-${width}.png`) });
        await page.reload();
        assert.equal(await theme(), 'light');
        await openPanelMenu(page);
        await group.getByRole('radio', {name: 'Dark', exact: true}).check();
        await page.emulateMedia({ colorScheme: 'light' });
        assert.equal(await theme(), 'dark');
        assert.equal(await header(), 'rgb(24, 23, 26)');
        await group.getByRole('radio', {name: 'System', exact: true}).check();
        await page.waitForFunction(() => document.documentElement.dataset.bsTheme === 'light');
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.waitForFunction(() => document.documentElement.dataset.bsTheme === 'dark');
        await fits(page);
        // Another panel tab changing this browser preference keeps open tabs in sync.
        const other = await page.context().newPage();
        await other.goto(origin + editor);
        await openPanelMenu(other);
        await other.getByRole('radiogroup', {name: 'Appearance'}).getByRole('radio', {name: 'Light', exact: true}).check();
        await page.waitForFunction(() => document.documentElement.dataset.bsTheme === 'light');
        assert.equal(await choice.inputValue(), 'light');
        await other.close();
    });
}

test('appearance remains usable when browser storage is blocked', async t => {
    const { page, editor } = await environment(t, 390);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.addInitScript(() => {
        for (const method of ['getItem', 'setItem']) Storage.prototype[method] = () => { throw new DOMException('Fixture blocked storage', 'SecurityError'); };
    });
    await page.goto(origin + editor);
    await openPanelMenu(page);
    await page.getByRole('radiogroup', {name: 'Appearance'}).getByRole('radio', {name: 'Dark', exact: true}).check();
    assert.equal(await page.locator('html').getAttribute('data-bs-theme'), 'dark');
    assert.deepEqual(errors, []);
});

test('without JavaScript the appearance control stays hidden and CSS follows the device', async t => {
    const { page, editor } = await environment(t, 390, { javaScriptEnabled: false });
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto(origin + editor);
    assert.equal(await page.getByLabel('Appearance', { exact: true }).isVisible(), false);
    assert.equal(await page.locator('html').getAttribute('data-bs-theme'), null);
    assert.equal(await page.getByRole('navigation', { name: 'Main navigation', exact: true }).evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(24, 23, 26)');
    const guide = page.locator('[data-contact-preview-guide]');
    const summary = guide.locator('summary');
    await summary.focus();
    await page.keyboard.press('Enter');
    const mascot = guide.locator('img');
    await mascot.evaluate(el => el.scrollIntoView({behavior: 'instant', block: 'center'}));
    await page.waitForFunction(() => document.querySelector('[data-contact-preview-guide] img')?.naturalWidth === 138);
    assert.equal(await mascot.getAttribute('alt'), '');
});

test('explicit appearance overrides the device across the site panels and article controls', { timeout: 60000 }, async t => {
    const { page } = await environment(t, 390);
    const panels = [
        [root, '.site-health', 'rgb(36, 34, 39)', 'rgb(255, 255, 255)'],
        [root, '.site-backup-panel', 'rgb(36, 34, 39)', 'rgb(255, 255, 255)'],
        [root + '/media', '.media-workspace', 'rgb(36, 34, 39)', 'rgb(255, 255, 255)'],
        [root + '/statistics', '.stats', 'rgb(27, 24, 28)', 'rgb(251, 249, 250)'],
        ['/services/999/statistics', '#statistics-error .card', 'rgb(36, 34, 39)', 'rgb(255, 255, 255)'],
        [root + '/forms', '.site-messages .site-link[aria-current]', 'rgb(53, 36, 42)', 'rgb(255, 240, 241)'],
        [root + '/articles/new', '.article-form input:not([type="hidden"])', 'rgb(36, 34, 39)', 'rgb(255, 255, 255)'],
    ];
    for (const [path, selector, dark, light] of panels) {
        await page.emulateMedia({ colorScheme: 'light' });
        await page.goto(origin + path);
        await openPanelMenu(page);
        await page.getByRole('radiogroup', {name: 'Appearance'}).getByRole('radio', {name: 'Dark', exact: true}).check();
        const surface = page.locator(selector).first();
        assert.equal(await surface.evaluate(el => getComputedStyle(el).backgroundColor), dark, path + ' uses explicit dark');
        if (path.endsWith('/articles/new')) assert.equal(await surface.evaluate(el => getComputedStyle(el).color), 'rgb(246, 243, 245)');
        const captureName = path.split('/').filter(Boolean).join('-') + (selector.includes('backup') ? '-backups' : '');
        if (process.env.PANEL_COMPONENT_SCREENSHOT_DIR) await surface.screenshot({ path: resolve(process.env.PANEL_COMPONENT_SCREENSHOT_DIR, captureName + '-dark.png') });
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.getByRole('radiogroup', {name: 'Appearance'}).getByRole('radio', {name: 'Light', exact: true}).check();
        assert.equal(await surface.evaluate(el => getComputedStyle(el).backgroundColor), light, path + ' uses explicit light');
        if (path.endsWith('/articles/new')) assert.equal(await surface.evaluate(el => getComputedStyle(el).color), 'rgb(36, 33, 38)');
        if (process.env.PANEL_COMPONENT_SCREENSHOT_DIR) await surface.screenshot({ path: resolve(process.env.PANEL_COMPONENT_SCREENSHOT_DIR, captureName + '-light.png') });
        await fits(page);
    }
});

for (const width of [390, 1024, 1440]) {
    test(`tool finder preserves the website and unsaved editor changes at ${width}px`, {timeout:45000}, async t => {
        const {page, editor, responses} = await environment(t,width);
        await page.goto(origin + editor);
        const state = responses[0].state;
        const nav = page.getByRole('navigation',{name:'Website navigation'});
        const toggle = nav.locator('summary');
        assert.equal(await toggle.isVisible(),width < 1280);
        if (width < 1280) {
            assert.ok((await nav.boundingBox()).height <= 80,'closed website menu leaves space for the editor');
            await toggle.press('Enter');
            assert.equal(await nav.getByRole('link',{name:'Edit website'}).isVisible(),true);
            await toggle.press('Space');
        }
        const edit = page.locator('[name="form_heading"]');
        await edit.fill('Draft note');
        await edit.press('Control+k');
        assert.equal(await page.getByRole('dialog').count(),0,'text editing shortcut stays in the field');
        const trigger=page.getByRole('button',{name:'Find a tool',exact:true});
        await trigger.press('Control+k');
        const dialog=page.getByRole('dialog',{name:'Find a tool'});
        const input=dialog.getByRole('searchbox');
        await input.fill('builder');
        assert.equal(await dialog.getByRole('link',{name:'Edit website'}).getAttribute('href'),root+'/builder');
        for (const term of ['redirects', 'publish review', 'rollback']) {
            await input.fill(term);
            const review = dialog.getByRole('link', {name: 'Publish & redirects'});
            assert.equal(await review.getAttribute('href'), root + '/builder/releases');
        }
        await input.fill('messages');
        assert.equal(await dialog.getByRole('link').getAttribute('href'),root+'/forms');
        const leave=page.waitForEvent('dialog').then(async warning=>{
            assert.equal(warning.type(),'beforeunload');
            await warning.dismiss();
        });
        await Promise.all([leave,input.press('Enter')]);
        assert.equal(page.url(),origin+editor);
        assert.equal(await edit.inputValue(),'Draft note');
        const confirm=page.waitForEvent('dialog').then(warning=>warning.accept());
        await trigger.click();
        await input.fill('messages');
        await input.press('ArrowDown');
        await Promise.all([confirm,page.waitForURL(origin+root+'/forms'),page.keyboard.press('Enter')]);
        await page.getByRole('heading',{name:'Website messages',exact:true}).waitFor();
        for(const response of responses) assert.deepEqual(response.state,state);
        await fits(page);
    });
}
