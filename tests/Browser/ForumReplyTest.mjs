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
const origin = 'https://forum.example.test';
const root = '/services/10/forum';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, width, javaScriptEnabled = true) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./forum-thread-workflow-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let errors = ''; child.stderr.on('data', bytes => { errors += bytes; });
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
    });
    const ready = await lines.next(); assert.equal(JSON.parse(ready.value).ready, true, errors);
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); const line = await lines.next(); assert.equal(line.done, false, errors); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    context = await browser.newContext({ javaScriptEnabled, viewport: { width, height: 950 } });
    const responses = [];
    await context.route('**/*', async route => {
        const req = route.request(); const url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: css });
        assert.equal(url.origin, origin, 'No external requests');
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: appCss });
        if (url.pathname === '/assets/forum-home.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/forum-home.css', import.meta.url)) });
        if (url.pathname === '/assets/scenes/sitecritter-forum-conversations-v1-1536.webp') return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        if (url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/forum-reply.js') return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/forum-reply.js', import.meta.url), 'utf8') });
        if (url.pathname === '/assets/forum-thread.js') return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/forum-thread.js', import.meta.url), 'utf8') });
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
test('Forum reply navigation releases only an exactly reverted fresh draft', async t => {
    const {page, fixture} = await environment(t, 320);
    const path = root + '/threads/1/replies';
    const csrf = {_csrf: 'forum-browser-token'};
    assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
        ...csrf,action:'save',category_revision:'1',create_key:'d'.repeat(32),title:'Owner discussion',body:'Opening message'
    }})).status,303);
    const baseline = await fixture({path});
    await page.goto(origin + path);
    const input = page.getByLabel('Reply',{exact:true});
    const status = page.locator('#forum-reply-status');
    const clearStatus = await status.innerText();
    await input.click();
    await input.fill('Temporary private draft');
    assert.match(await status.innerText(), /unsaved reply/);
    await input.fill('');
    const restoredStatus = await status.innerText();
    const dialogs = [];
    const accept = async dialog => {dialogs.push(dialog.type()); await dialog.accept();};
    page.on('dialog', accept);
    await Promise.all([page.waitForURL(origin+root+'/threads/1'),page.getByRole('link',{name:'Back to thread',exact:true}).click()]);
    page.off('dialog', accept);
    assert.deepEqual(dialogs, [], 'An exact undo must not ask to discard nonexistent edits');
    assert.equal(restoredStatus, clearStatus);
    await page.goto(origin + path);
    await input.fill('   ');
    await page.getByRole('button',{name:'Save reply',exact:true}).press('Enter');
    await page.getByRole('alert').waitFor();
    const retained = await input.inputValue();
    assert.equal(retained,'   ');
    const retainedStatus = await status.innerText();
    assert.match(retainedStatus,/not confirmed saved/);
    await input.fill('Temporary correction');
    await input.fill(retained);
    assert.equal(await status.innerText(),retainedStatus);
    const warning = page.waitForEvent('dialog').then(async dialog => {
        assert.equal(dialog.type(),'beforeunload'); await dialog.dismiss();
    });
    await page.getByRole('link',{name:'Back to thread',exact:true}).click();
    await warning;
    assert.equal(await input.inputValue(),retained);
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
    const after = await fixture({path});
    for (const key of ['categories','threads','replies','audits','versions','decisions','reports']) assert.deepEqual(after[key],baseline[key],key);
});

test('phone owners see the exact reason replies are paused without JavaScript or writes', { timeout: 45000 }, async t => {
    const { page, fixture, responses } = await environment(t, 320, false);
    const thread = root + '/threads/1';
    const path = thread + '/replies';
    const csrf = { _csrf: 'forum-browser-token' };
    const post = (path, form) => fixture({method:'POST',path,form:{...csrf,...form}});
    assert.equal((await post(root + '/categories/1/threads/new', {
        action:'save',category_revision:'1',create_key:'d'.repeat(32),title:'Owner discussion',body:'Opening message',
    })).status, 303);
    assert.equal((await post(path,{
        body:'Keep this saved private reply',create_key:'e'.repeat(32),thread_revision:'1',category_revision:'1',
    })).status, 303);
    const guidance = page.locator('[data-reply-pause-guidance]');
    const saved = page.getByRole('list',{name:'Saved replies',exact:true});
    const save = page.getByRole('button',{name:'Save reply',exact:true});
    const destination = path + '?visibility=visible';
    const verify = async (reason, nextStep) => {
        const baseline = await fixture({path:destination});
        assert.equal((await page.goto(origin + destination)).status(), 200);
        assert.equal(new URL(page.url()).searchParams.get('visibility'),'visible');
        assert.match(await saved.innerText(),/Keep this saved private reply/);
        if (reason) {
            assert.equal(await save.count(),0);
            assert.match(await guidance.innerText(),reason);
            assert.match(await guidance.innerText(),nextStep);
            assert.equal(await guidance.locator('a,button,form').count(),0);
        } else {
            assert.equal(await guidance.count(),0);
            assert.equal(await save.isEnabled(),true);
        }
        await fits(page);
        const observed = responses.at(-1);
        for (const key of ['categories','threads','replies','audits','versions','decisions','reports']) {
            assert.deepEqual(observed[key],baseline[key],key);
        }
    };
    await verify(null);
    assert.equal((await post(thread,{action:'lock',thread_revision:'1',category_revision:'1'})).status,303);
    await verify(/because this thread is locked\./,/Go back to the thread to unlock it/);
    assert.equal((await post(root + '/categories/1',{action:'archive',revision:'1'})).status,303);
    await verify(/this thread is locked and its category is archived/,/first\. Then unlock the thread/);
    assert.equal((await post(root + '/categories/1',{action:'restore',revision:'2'})).status,303);
    assert.equal((await post(thread,{action:'unlock',thread_revision:'2',category_revision:'3'})).status,303);
    assert.equal((await post(root + '/categories/1',{action:'archive',revision:'3'})).status,303);
    await verify(/because this category is archived\./,/Move the thread to an active category or restore its category/);
});

for (const width of [390, 1280]) {
    test(`private owner replies, stale and interrupted recovery at ${width}px`, { timeout: 90000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        const path = root + '/threads/1/replies';
        const csrf = { _csrf: 'forum-browser-token' };
        const seed = await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            ...csrf, action: 'save', category_revision: '1', create_key: 'd'.repeat(32), title: 'Owner discussion', body: 'Opening message' } });
        assert.equal(seed.status, 303);
        await page.goto(origin + root + '/threads/1');
        await keyboard(page, page.getByRole('link', { name: 'Private replies', exact: true }));
        await page.waitForURL(origin + path);
        await page.getByText('No replies yet.', { exact: true }).waitFor();
        const body = '<script>window.replyInjected=true</script>\nPrivate follow-up ' + 'Unbroken'.repeat(150);
        const input = page.getByLabel('Reply', { exact: true });
        await input.fill(body);
        const requestCount = responses.length;
        const previewButton = page.getByRole('button', { name: 'Preview reply', exact: true });
        const preview = page.getByRole('region', { name: 'Reply preview', exact: true });
        for (let cycle = 0; cycle < 2; cycle++) {
            await keyboard(page, previewButton);
            await preview.waitFor();
            assert.equal(await preview.locator('[data-reply-preview-text]').innerText(), body);
            assert.equal(await preview.locator('script').count(), 0);
            assert.equal(await page.evaluate(() => document.activeElement.id), 'forum-reply-preview-heading');
            assert.equal(await previewButton.getAttribute('aria-expanded'), 'true');
            await fits(page);
            if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `reply-preview-${width}.png`), fullPage: true });
            await keyboard(page, page.getByRole('button', { name: 'Return to reply', exact: true }));
            assert.equal(await input.evaluate(el => el === document.activeElement), true);
            assert.equal(await previewButton.getAttribute('aria-expanded'), 'false');
            assert.equal(await input.inputValue(), body);
        }
        await keyboard(page, previewButton);
        await input.fill(body + ' changed');
        assert.equal(await preview.isVisible(), false, 'Edits invalidate old preview');
        await input.fill(body);
        assert.equal(responses.length, requestCount, 'Preview must make no request or write');
        assert.equal(await page.evaluate(() => window.replyInjected), undefined);

        const cancel = page.waitForEvent('dialog').then(async dialog => { assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss(); });
        await keyboard(page, page.getByRole('link', { name: 'Back to thread', exact: true })); await cancel;
        assert.equal(await input.inputValue(), body);
        await keyboard(page, page.getByRole('button', { name: 'Save reply', exact: true }));
        const saved = page.getByRole('list', { name: 'Saved replies', exact: true });
        await saved.locator('li').waitFor();
        await page.getByRole('status').filter({ hasText: 'Private reply saved. Nothing was published.' }).waitFor();
        assert.equal(await saved.locator('.forum-description').innerText(), body);
        assert.equal(await saved.locator('script').count(), 0);
        const first = responses.find(r => r.status === 303 && r.replies.length === 1).replies[0];
        const replay = await fixture({ method: 'POST', path, form: { ...csrf, body, create_key: first.create_key, thread_revision: '1', category_revision: '1' } });
        assert.equal(replay.status, 409); assert.equal(replay.replies.length, 1);
        await input.fill('   ');
        await keyboard(page, page.getByRole('button', { name: 'Save reply', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 422);
        assert.equal(await input.inputValue(), '   ');
        await input.fill('Second private reply');
        await keyboard(page, page.getByRole('button', { name: 'Save reply', exact: true }));
        await page.waitForFunction(() => document.querySelectorAll('ol[aria-label="Saved replies"] li').length === 2);
        assert.equal((await fixture({ method: 'POST', path: root + '/threads/1', form: {
            ...csrf, action: 'lock', thread_revision: '1', category_revision: '1' } })).status, 303);
        await input.fill('Keep the stale reply');
        await keyboard(page, page.getByRole('button', { name: 'Save reply', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
        assert.equal(await input.inputValue(), 'Keep the stale reply');
        assert.equal(await page.getByRole('button', { name: 'Save reply', exact: true }).count(), 0);
        const [fresh] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await fresh.getByText('New replies are paused because this thread is locked.', {exact:true}).waitFor();
        assert.equal(await fresh.getByRole('list', { name: 'Saved replies', exact: true }).locator('li').count(), 2);
        assert.equal(await input.inputValue(), 'Keep the stale reply'); await fresh.close();
        page.on('dialog', dialog => dialog.accept());
        await keyboard(page, page.getByRole('link', { name: 'Back to thread', exact: true }));
        await page.waitForURL(origin + root + '/threads/1');
        await page.goBack(); await page.getByRole('heading', { name: 'Private replies', exact: true }).waitFor();
        assert.equal((await fixture({ method: 'POST', path: root + '/threads/1', form: {
            ...csrf, action: 'unlock', thread_revision: '2', category_revision: '1' } })).status, 303);
        assert.equal((await fixture({ method: 'POST', path: root + '/categories/1', form: {
            ...csrf, action: 'archive', revision: '1' } })).status, 303);
        await page.goto(origin + path); await page.getByText('New replies are paused because this category is archived.', {exact:true}).waitFor();
        assert.equal(await page.getByRole('button', { name: 'Save reply', exact: true }).count(), 0);
        assert.equal((await fixture({ method: 'POST', path: root + '/categories/1', form: {
            ...csrf, action: 'restore', revision: '2' } })).status, 303);
        await page.goto(origin + path);
        await fixture({ path, failReply: true });
        await input.fill('Keep my interrupted reply');
        await keyboard(page, page.getByRole('button', { name: 'Save reply', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 503);
        assert.equal(await input.inputValue(), 'Keep my interrupted reply');
        const failedCount = responses.length;
        await keyboard(page, previewButton);
        assert.equal(await preview.locator('[data-reply-preview-text]').innerText(), 'Keep my interrupted reply');
        assert.equal(await page.getByRole('button', { name: 'Save reply', exact: true }).count(), 0, 'Preview cannot resume a paused write');
        assert.equal(responses.length, failedCount);
        await keyboard(page, page.getByRole('button', { name: 'Return to reply', exact: true }));

        assert.equal(await page.getByRole('button', { name: 'Save reply', exact: true }).count(), 0);
        assert.ok(!(await page.content()).includes('fixture storage failure'));
        await fixture({ path, failReply: false });
        const [recovery] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await recovery.getByLabel('Reply', { exact: true }).fill('Recovered private reply');
        await keyboard(recovery, recovery.getByRole('button', { name: 'Save reply', exact: true }));
        await recovery.waitForFunction(() => document.querySelectorAll('ol[aria-label="Saved replies"] li').length === 3);
        assert.equal(await input.inputValue(), 'Keep my interrupted reply'); await recovery.close();
        await page.goto(origin + path); await fits(page);
        const before = responses.at(-1).replies;
        assert.equal((await fixture({ path: '/services/11/forum/threads/1/replies' })).status, 404);
        assert.equal((await fixture({ path, customer: 2 })).status, 404);
        assert.equal((await fixture({ path, roles: ['member'] })).status, 404);
        const denied = await fixture({ method: 'POST', path, actor: 'revoke', form: {
            ...csrf, body: 'Revoked reply', create_key: 'e'.repeat(32), thread_revision: '3', category_revision: '3' } });
        assert.equal(denied.status, 403); assert.deepEqual(denied.replies, before);
        assert.equal(await page.evaluate(() => window.replyInjected), undefined);
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `replies-${width}.png`), fullPage: true });
    });
}

test('reply save remains usable without JavaScript or a preview', { timeout: 30000 }, async t => {
    const { page, fixture, responses } = await environment(t, 390, false);
    const csrf = { _csrf: 'forum-browser-token' };
    assert.equal((await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
        ...csrf, action: 'save', category_revision: '1', create_key: 'f'.repeat(32), title: 'No script', body: 'Opening' } })).status, 303);
    await page.goto(origin + root + '/threads/1/replies');
    assert.equal(await page.getByRole('button', { name: 'Preview reply', exact: true }).count(), 0);
    await page.getByLabel('Reply', { exact: true }).fill('Saved without scripts');
    await keyboard(page, page.getByRole('button', { name: 'Save reply', exact: true }));
    await page.getByRole('status').filter({ hasText: 'Private reply saved. Nothing was published.' }).waitFor();
    assert.equal(responses.at(-1).replies.length, 1);
    await fits(page);
});
