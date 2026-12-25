import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { readFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { test, before, after } from 'node:test';
import { fileURLToPath, pathToFileURL } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin = 'https://forum.example.test', path = '/services/10/forum/categories/1';
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });
async function until(check) {
    const end = Date.now() + 7000;
    while (Date.now() < end) { if (await check()) return; await new Promise(r => setTimeout(r, 25)); }
    assert.fail('Condition did not become true');
}
async function environment(t, { width = 1200, theme = 'light', javascript = true, enhancement = true, textScale = 1 } = {}) {
    const child = spawn('php', [fileURLToPath(new URL('./forum-thread-workflow-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    const completion = once(child, 'exit'); let stderr = '', pending = Promise.resolve();
    child.stderr.on('data', b => stderr += b); assert.equal(JSON.parse((await lines.next()).value).ready, true, stderr);
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify({ path, method: 'GET', ...input }) + '\n'); const line = await lines.next(); assert.equal(line.done, false, stderr); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    const context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled: javascript, colorScheme: javascript ? (theme === 'dark' ? 'light' : 'dark') : theme });
    await context.addInitScript(theme => localStorage.setItem('sitecritter:appearance', theme), theme);
    const controls = { user: 1, signedOut: false, mode: 'normal', hold: null, posts: [], documents: 0, dialogs: [], acceptAction: false, failCategory: false };
    const pages = new Set();
    context.on('page', page => { pages.add(page); page.on('dialog', async dialog => { controls.dialogs.push(dialog.type()); if (dialog.type() === 'confirm' && controls.acceptAction) await dialog.accept(); else await dialog.dismiss(); }); });
    t.after(async () => { for (const page of pages) await page.close(); await context.unrouteAll({ behavior: 'wait' }); await context.close(); await pending; child.stdin.end(); const [code] = await completion; assert.equal(code, 0, stderr); assert.equal(stderr, ''); });
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
        assert.equal(url.origin, origin, 'No external request');
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        if (url.pathname === '/assets/forum-category-save.js' && !enhancement) return route.abort();
        if (url.pathname === '/assets/forum-home.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/forum-home.css', import.meta.url)) });
        if (url.pathname === '/assets/scenes/sitecritter-forum-conversations-v1-1536.webp') return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        if (/^\/assets\/(app\.css|panel-product\.css|forum-editor\.js|forum-category-save\.js)$/.test(url.pathname)) return route.fulfill({ contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url), 'utf8') + (url.pathname.endsWith('.css') ? '\nhtml {font-size:' + (textScale * 100) + '%;}' : '') });
        assert.ok(url.pathname === path || url.pathname === '/services/10/forum', url.pathname);
        if (req.isNavigationRequest()) controls.documents++;
        const isPost = req.method() === 'POST', mode = controls.mode;
        const form = Object.fromEntries(new URLSearchParams(req.postData() || ''));
        if (isPost && mode === 'validation') form.name = '';
        if (isPost && mode === 'expired') form._csrf = 'expired-token';
        const result = await fixture({ method: req.method(), path: url.pathname, form, user: controls.user, signedOut: controls.signedOut, failCategory: isPost && controls.failCategory,
            headers: { HTTP_ACCEPT: req.headers().accept || '' } });
        if (isPost) {
            controls.posts.push(result); if (controls.hold) await controls.hold;
            if (mode === 'lost') return route.abort();
            if (mode === 'malformed') return route.fulfill({ contentType: 'application/json', body: '{"ok":true}' });
            if (mode === 'html') return route.fulfill({ contentType: 'text/html', body: '<p>Sign in</p>' });
            if (['wrong-scope', 'wrong-values', 'wrong-revision', 'null-value'].includes(mode)) {
                const value = JSON.parse(result.body);
                if (mode === 'wrong-scope') value.snapshot.identity = '2:1:10:1';
                if (mode === 'wrong-values') value.snapshot.values.description = 'Different saved details';
                if (mode === 'wrong-revision') value.snapshot.revision = '3';
                if (mode === 'null-value') value.snapshot.values.name = null;
                result.body = JSON.stringify(value);
            }
        }
        if (result.headers.Location) return route.fulfill({ status: 200, contentType: 'text/html', headers: { refresh: '0; url=' + new URL(result.headers.Location, origin).href }, body: '' });
        return route.fulfill({ status: result.status, headers: { 'content-type': 'text/html', ...result.headers }, body: result.body });
    });
    const page = await context.newPage(); page.setDefaultTimeout(6000); await page.goto(origin + path);
    const name = page.getByLabel('Category name', { exact: true }), description = page.getByLabel('Description (optional)', { exact: true });
    const save = page.getByRole('button', { name: 'Save category', exact: true });
    if (javascript && enhancement) await page.waitForSelector('form[data-inline-active=true]');
    const saved = async (text = 'Category details are saved. Nothing is published.') => until(async () => await page.locator('#forum-editor-status').textContent() === text);
    return { page, context, controls, fixture, name, description, save, saved };
}
const dirty = 'You have unsaved category changes. Choose Save category when ready.';
async function paused(e) {
    await e.page.waitForSelector('[data-forum-editor][data-paused=true]');
    assert.equal(await e.save.isDisabled(), true); assert.equal(await e.page.locator('[data-category-recovery]').isVisible(), true);
    assert.equal(await e.page.getByRole('button', { name: 'Archive category', exact: true }).isDisabled(), true);
}
async function readable(page) {
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    const ratios = await page.evaluate(() => {
        const rgb = s => { const n = s.match(/[\d.]+/g).map(Number); return [n[0], n[1], n[2], n[3] ?? 1]; };
        const blend = (a, b) => a.slice(0, 3).map((n, i) => n * a[3] + b[i] * (1 - a[3]));
        const bg = el => { if (!el) return [255, 255, 255]; const c = rgb(getComputedStyle(el).backgroundColor); return c[3] === 1 ? c.slice(0, 3) : blend(c, bg(el.parentElement)); };
        const lum = c => { const n = c.map(x => x / 255).map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4); return n[0] * .2126 + n[1] * .7152 + n[2] * .0722; };
        return [...document.querySelectorAll('.forum-workspace input:not([type=hidden]),.forum-workspace textarea,.forum-workspace button,#forum-editor-status,[data-category-feedback]:not([hidden])')].map(el => { const b = bg(el), a = lum(b), c = lum(blend(rgb(getComputedStyle(el).color), b)); return { text: el.textContent, ratio: (Math.max(a, c) + .05) / (Math.min(a, c) + .05) }; });
    });
    for (const r of ratios) assert.ok(r.ratio >= 4.5, JSON.stringify(r));
}
for (const [width, theme] of [[360, 'light'], [1440, 'dark']]) test(`Forum category keyboard inline save and explicit archive at ${width}px ${theme}`, { timeout: 30000 }, async t => {
    const e = await environment(t, { width, theme }); const token = await e.page.evaluate(() => window.documentToken = crypto.randomUUID());
    assert.equal(await e.page.locator('[data-category-feedback]').isVisible(), false);
    await e.name.fill('  Meet the team  '); await e.description.fill('Opening details\nSecond line');
    assert.equal(e.controls.posts.length, 0); await e.description.press('Tab'); assert.equal(await e.save.evaluate(el => el === document.activeElement), true); await e.save.press('Enter'); await e.saved();
    assert.equal(await e.name.inputValue(), 'Meet the team'); assert.equal(await e.page.evaluate(() => window.documentToken), token); assert.equal(e.controls.documents, 1);
    assert.equal(await e.page.locator('[data-category-state] [name=revision]').inputValue(), '2'); await readable(e.page);
    if (process.env.FORUM_CATEGORY_SCREENSHOT_DIR) { mkdirSync(process.env.FORUM_CATEGORY_SCREENSHOT_DIR, { recursive: true }); await e.page.screenshot({ path: resolve(process.env.FORUM_CATEGORY_SCREENSHOT_DIR, `${width}-${theme}.png`), fullPage: true }); }
    await e.page.getByRole('button', { name: 'Archive category', exact: true }).click(); await e.page.waitForURL(origin + '/services/10/forum');
    assert.equal(e.controls.posts.at(-1).categories[0].is_archived, 1); assert.equal(e.controls.posts.at(-1).categories[0].revision, 3); assert.deepEqual(e.controls.dialogs, []);
});
test('Newer field edits survive a pending save and duplicate save/archive submits are suppressed', { timeout: 30000 }, async t => {
    const e = await environment(t); let release; e.controls.hold = new Promise(r => release = r);
    try {
        await e.name.fill('Saved name'); await e.description.fill('Saved description'); await e.save.click(); await until(() => e.controls.posts.length === 1);
        await e.name.fill('Newer name'); await e.page.locator('[data-forum-editor-fields]').evaluate(form => form.requestSubmit());
        await e.page.locator('[data-category-state]').evaluate(form => form.requestSubmit()); assert.equal(e.controls.posts.length, 1);
    } finally { release(); }
    await e.saved(dirty); assert.equal(await e.name.inputValue(), 'Newer name'); assert.equal(await e.description.inputValue(), 'Saved description');
    assert.equal(await e.name.evaluate(el => el === document.activeElement), true, 'Acknowledgement does not steal focus from newer typing');
    e.controls.hold = null; await e.save.click(); await e.saved(); assert.equal(e.controls.posts[1].categories[0].revision, 3);
});
test('A competing tab pauses stale category text and opens a fresh copy without an opener', { timeout: 30000 }, async t => {
    const e = await environment(t); await e.name.fill('Keep old-tab edit');
    await e.fixture({ method: 'POST', form: { _csrf: 'forum-browser-token', action: 'save', revision: '1', name: 'Saved elsewhere', description: 'Other details' } });
    await e.save.click(); await paused(e); assert.equal(e.controls.posts[0].status, 409); assert.equal(await e.name.inputValue(), 'Keep old-tab edit');
    assert.equal(await e.page.locator('[data-forum-editor-fields] [name=revision]').inputValue(), '1');
    const popup = e.page.waitForEvent('popup'); await e.page.locator('[data-category-recovery]').click(); const fresh = await popup;
    await fresh.waitForSelector('form[data-inline-active=true]'); assert.equal(await fresh.evaluate(() => window.opener), null); assert.equal(await fresh.getByLabel('Category name', { exact: true }).inputValue(), 'Saved elsewhere');
    await fresh.getByLabel('Category name', { exact: true }).fill('Keep old-tab edit'); await fresh.getByRole('button', { name: 'Save category', exact: true }).click();
    await until(async () => await fresh.locator('[data-forum-editor-fields] [name=revision]').inputValue() === '3'); assert.equal(await e.save.isDisabled(), true);
});
for (const mode of ['lost', 'malformed', 'wrong-scope', 'wrong-values', 'wrong-revision', 'null-value', 'html']) test(`Unconfirmed ${mode} category receipt keeps text and pauses old-tab retries`, { timeout: 30000 }, async t => {
    const e = await environment(t, { theme: 'dark' }); e.controls.mode = mode; await e.name.fill('Keep this name'); await e.save.click(); await paused(e);
    assert.equal(await e.name.inputValue(), 'Keep this name'); assert.equal(await e.page.locator('[data-forum-editor-fields] [name=revision]').inputValue(), '1');
    await e.page.locator('[data-forum-editor-fields]').evaluate(form => form.requestSubmit()); assert.equal(e.controls.posts.length, 1); await readable(e.page);
    assert.equal((await e.fixture({})).categories[0].revision, 2);
});
test('Validation feedback retains text and allows a corrected explicit category save', { timeout: 30000 }, async t => {
    const e = await environment(t); e.controls.mode = 'validation'; await e.name.fill('First try'); await e.save.click();
    await e.page.locator('[data-category-feedback]:not([hidden])').waitFor(); assert.equal(e.controls.posts[0].status, 422); assert.equal(await e.save.isEnabled(), true); assert.equal(e.controls.posts[0].categories[0].revision, 1);
    e.controls.mode = 'normal'; await e.name.fill('Corrected'); await e.save.click(); await e.saved(); assert.equal(e.controls.posts[1].categories[0].name, 'Corrected');
});
test('Storage failure returns no saved state and retains category typing', { timeout: 30000 }, async t => {
    const e = await environment(t); e.controls.failCategory = true; await e.name.fill('Keep on failure'); await e.save.click(); await paused(e);
    assert.equal(e.controls.posts[0].status, 503); assert.equal(e.controls.posts[0].categories[0].revision, 1); assert.equal(await e.name.inputValue(), 'Keep on failure');
});
for (const change of ['user', 'signedOut', 'expired']) test(`Changed ${change} pauses the category form before writing`, { timeout: 30000 }, async t => {
    const e = await environment(t); if (change === 'expired') e.controls.mode = 'expired'; else e.controls[change] = change === 'user' ? 2 : true;
    await e.name.fill('Retain text'); await e.save.click(); await paused(e); assert.equal(e.controls.posts[0].status, { user: 403, signedOut: 401, expired: 419 }[change]); assert.equal(e.controls.posts[0].categories[0].revision, 1);
});
test('A restored-page event retires the pending acknowledgement and preserves newer category text', { timeout: 30000 }, async t => {
    const e = await environment(t); let release; e.controls.hold = new Promise(r => release = r);
    try { await e.name.fill('Sent text'); await e.save.click(); await until(() => e.controls.posts.length === 1); await e.name.fill('Restored newer text'); await e.page.evaluate(() => dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }))); await paused(e); }
    finally { release(); }
    assert.equal(await e.name.inputValue(), 'Restored newer text'); assert.equal(await e.page.locator('[data-forum-editor-fields] [name=revision]').inputValue(), '1');
});
test('Unsaved category edits warn before navigation and explicit Archive can be canceled', { timeout: 30000 }, async t => {
    const e = await environment(t); await e.name.fill('Unsaved category'); await e.name.press('Tab');
    await e.page.getByRole('link', { name: 'Back to categories', exact: true }).click(); assert.ok(e.controls.dialogs.includes('beforeunload')); assert.equal(await e.name.inputValue(), 'Unsaved category');
    const archive = e.page.getByRole('button', { name: 'Archive category', exact: true }); await archive.click(); assert.ok(e.controls.dialogs.includes('confirm')); assert.equal(e.controls.posts.length, 0);
    e.controls.acceptAction = true; await archive.click(); await e.page.waitForURL(origin + '/services/10/forum'); assert.equal(e.controls.posts[0].categories[0].name, 'Questions <guide>'); assert.equal(e.controls.posts[0].categories[0].is_archived, 1);
});
for (const settings of [{ javascript: false }, { enhancement: false }]) test(`Native category save remains usable with ${JSON.stringify(settings)}`, { timeout: 30000 }, async t => {
    const e = await environment(t, { width: 390, ...settings }); await e.name.fill('Native category'); await e.save.click(); await e.page.waitForURL(origin + '/services/10/forum');
    assert.equal(e.controls.posts[0].status, 303); assert.equal(e.controls.posts[0].categories[0].name, 'Native category');
});
test('Category inline save keeps native text at 200% inside a 320px screen', { timeout: 30000 }, async t => {
    const e = await environment(t, { width: 320, theme: 'dark', textScale: 2 }); await e.name.fill('Larger type'); await e.description.press('Tab'); await e.save.press('Enter'); await e.saved(); await readable(e.page);
    assert.equal(await e.save.evaluate(el => el === document.activeElement && getComputedStyle(el).outlineStyle !== 'none'), true);
});


for (const outcome of ['saved','validation','conflict','lost','lost while editing']) test(`Forum category keyboard focus stays useful during held ${outcome} save`, {timeout:30000}, async t => {
    const e = await environment(t, {width:320, theme:'dark'});
    await e.name.fill('Updated category');
    if (outcome === 'validation') e.controls.mode='validation';
    if (outcome === 'conflict') await e.fixture({method:'POST',form:{_csrf:'forum-browser-token',action:'save',revision:'1',name:'Saved elsewhere',description:'Other details'}});
    if (outcome.startsWith('lost')) e.controls.mode='lost';
    let release;
    e.controls.hold = new Promise(resolve => release=resolve);
    const archive=e.page.getByRole('button',{name:'Archive category',exact:true});
    try {
        await e.save.focus();
        await e.page.keyboard.press('Enter');
        await until(()=>e.controls.posts.length===1);
        assert.equal(await e.save.evaluate(button=>document.activeElement===button),true,'Pending Save retains keyboard focus.');
        assert.equal(await e.save.getAttribute('aria-disabled'),'true');
        assert.equal(await e.save.isDisabled(),true);
        assert.equal(await archive.isDisabled(),true);
        assert.match(await e.page.locator('#forum-editor-status').innerText(),/Saving category/);
        assert.notEqual(await e.save.evaluate(button=>getComputedStyle(button).outlineWidth),'0px');
        await e.page.keyboard.press('Enter');
        await e.page.locator('[data-forum-editor-fields]').evaluate(form=>form.requestSubmit());
        await e.page.locator('[data-category-state]').evaluate(form=>form.requestSubmit());
        assert.equal(e.controls.posts.length,1);
        if(outcome==='lost while editing') await e.name.fill('Newer category');
    } finally {release();}
    if(outcome==='saved'){
        await e.saved();
        assert.equal(await e.save.evaluate(button=>document.activeElement===button),true);
        assert.equal(await archive.isEnabled(),true);
        assert.equal(await e.page.locator('[data-category-state] [name=revision]').inputValue(),'2');
    } else if(outcome==='validation'){
        await e.page.locator('[data-category-feedback]:not([hidden])').waitFor();
        assert.equal(await e.save.evaluate(button=>document.activeElement===button),true);
        assert.equal(await archive.isEnabled(),true);
    } else {
        await paused(e);
        const recovery=e.page.locator('[data-category-recovery]');
        assert.equal(await (outcome==='lost while editing'?e.name:recovery).evaluate(control=>document.activeElement===control),true);
        if(outcome==='lost while editing') assert.equal(await e.name.inputValue(),'Newer category');
    }
    assert.equal(e.controls.posts.length,1);
    assert.equal(await e.save.getAttribute('aria-disabled'),null);
});
