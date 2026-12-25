import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import { registerForumReportSearchCases } from './forum-report-search-cases.mjs';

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

async function environment(t, width, javascript = true) {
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
    context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled: javascript });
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
registerForumReportSearchCases({test,assert,environment,keyboard,fits,origin,root});
test('Forum moderation navigation releases an exactly reverted fresh reason', async t => {
    const {page,fixture} = await environment(t,1280);
    const csrf = {_csrf:'forum-browser-token'};
    const repliesPath = root+'/threads/1/replies';
    const path = repliesPath+'/1/moderation';
    assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
        ...csrf,action:'save',category_revision:'1',create_key:'a'.repeat(32), title:'Private moderation',body:'Opening message'
    }})).status,303);
    assert.equal((await fixture({method:'POST',path:repliesPath,form:{...csrf,thread_revision:'1',category_revision:'1',
        create_key:'b'.repeat(32),body:'Protected follow-up'}})).status,303);
    const baseline = await fixture({path});
    await page.goto(origin+path);
    const reason = page.getByLabel('Decision reason',{exact:true});
    const status = page.locator('#forum-decision-status');
    const initialStatus = await status.innerText();
    await reason.click();
    await reason.fill('Temporary decision');
    assert.match(await status.innerText(), /unsaved reason/);
    await reason.fill('');
    const restoredStatus = await status.innerText();
    const dialogs = [];
    const accept = async dialog => {dialogs.push(dialog.type()); await dialog.accept();};
    page.on('dialog',accept);
    await Promise.all([page.waitForURL(origin+repliesPath),page.getByRole('link',{name:'Cancel and return to replies',exact:true}).click()]);
    page.off('dialog',accept);
    assert.deepEqual(dialogs,[]);
    assert.equal(restoredStatus,initialStatus);
    const after = await fixture({path});
    for (const key of ['categories','threads','replies','audits','versions','decisions','reports']) assert.deepEqual(after[key],baseline[key],key);
    await fits(page);
});

for (const width of [390, 1280]) {
    test(`owner hide/restore, stale and interrupted decisions at ${width}px`, { timeout: 90000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        const csrf = { _csrf: 'forum-browser-token' };
        const repliesPath = root + '/threads/1/replies';
        const path = repliesPath + '/1/moderation';
        await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
            ...csrf, action: 'save', category_revision: '1', create_key: 'a'.repeat(32), title: 'Private moderation', body: 'Opening message' } });
        const original = await fixture({ method: 'POST', path: repliesPath, form: { ...csrf,
            thread_revision: '1', category_revision: '1', create_key: 'b'.repeat(32), body: '<script>window.moderationInjected=true</script>\nProtected follow-up' } });
        assert.equal(original.status, 303);
        await page.goto(origin + repliesPath);
        await keyboard(page, page.getByRole('link', { name: 'Review reply visibility', exact: true }));
        await page.waitForURL(origin + path);
        await page.getByText('Visible', { exact: true }).waitFor();
        const reason = page.getByLabel('Decision reason', { exact: true });
        await reason.fill('   ');
        await keyboard(page, page.getByRole('button', { name: 'Hide reply', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 422);
        await reason.fill('<script>window.reasonInjected=true</script>\nRemove private details');
        const cancel = page.waitForEvent('dialog').then(async dialog => { assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss(); });
        await keyboard(page, page.getByRole('link', { name: 'Cancel and return to replies', exact: true })); await cancel;
        assert.match(await reason.inputValue(), /Remove private details/);
        await keyboard(page, page.getByRole('button', { name: 'Hide reply', exact: true }));
        await page.getByRole('status').filter({ hasText: 'Reply hidden. Its saved text and history were kept.' }).waitFor();
        await page.getByText('Hidden', { exact: true }).waitFor();
        assert.equal(await page.getByRole('list', { name: 'Decision history', exact: true }).locator('li').count(), 1);
        await keyboard(page, page.getByRole('link', { name: 'Back to private replies', exact: true }));
        await page.waitForURL(origin + repliesPath);
        assert.ok(!(await page.content()).includes('Protected follow-up'));
        await page.getByText(/Hidden reply. The saved text/).waitFor();
        await keyboard(page, page.getByRole('link', { name: 'Review reply visibility', exact: true }));
        await page.waitForURL(origin + path);
        assert.match(await page.locator('#moderation-saved-reply').locator('..').innerText(), /Protected follow-up/);
        await reason.fill('Keep my stale restore reason');
        const restore = { ...csrf, action: 'restore', revision: '1', thread_revision: '1', category_revision: '1', reason: 'Restored from another tab' };
        assert.equal((await fixture({ method: 'POST', path, form: restore })).status, 303);
        await keyboard(page, page.getByRole('button', { name: 'Restore reply', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
        assert.equal(await reason.inputValue(), 'Keep my stale restore reason');
        assert.equal(await page.getByRole('button', { name: 'Restore reply', exact: true }).count(), 0);
        const [fresh] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await fresh.getByText('Visible', { exact: true }).waitFor();
        assert.equal(await reason.inputValue(), 'Keep my stale restore reason'); await fresh.close();
        const replay = await fixture({ method: 'POST', path, form: { ...restore, action: 'hide', revision: '0' } });
        assert.equal(replay.status, 409); assert.equal(replay.decisions.length, 2);
        page.on('dialog', dialog => dialog.accept());
        await page.goto(origin + path);
        assert.equal((await fixture({ method: 'POST', path: root + '/threads/1', form: {
            ...csrf, action: 'lock', thread_revision: '1', category_revision: '1' } })).status, 303);
        await reason.fill('Reason from the old thread version');
        await keyboard(page, page.getByRole('button', { name: 'Hide reply', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
        assert.equal(await reason.inputValue(), 'Reason from the old thread version');
        assert.equal((await fixture({ method: 'POST', path: root + '/categories/1', form: { ...csrf, action: 'archive', revision: '1' } })).status, 303);
        await page.goto(origin + path);
        await fixture({ path, failDecision: true });
        await reason.fill('Keep my interrupted decision reason');
        await keyboard(page, page.getByRole('button', { name: 'Hide reply', exact: true }));
        await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 503);
        assert.equal(await reason.inputValue(), 'Keep my interrupted decision reason');
        assert.equal(await page.getByRole('button', { name: 'Hide reply', exact: true }).count(), 0);
        assert.ok(!(await page.content()).includes('fixture decision failure'));
        await fixture({ path, failDecision: false });
        const [recovery] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await recovery.getByLabel('Decision reason', { exact: true }).fill('Reviewed while locked and archived');
        await keyboard(recovery, recovery.getByRole('button', { name: 'Hide reply', exact: true }));
        await recovery.getByRole('status').filter({ hasText: 'Reply hidden. Its saved text and history were kept.' }).waitFor();
        assert.equal(await reason.inputValue(), 'Keep my interrupted decision reason'); await recovery.close();
        await page.goto(origin + path); await fits(page);
        assert.equal(await page.getByRole('list', { name: 'Decision history', exact: true }).locator('li').count(), 3);
        assert.equal(await page.evaluate(() => window.moderationInjected || window.reasonInjected), undefined);
        if (process.env.FORUM_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORUM_SCREENSHOT_DIR, `moderation-${width}.png`), fullPage: true });
        await keyboard(page, page.getByRole('link', { name: 'Back to private replies', exact: true }));
        await page.waitForURL(origin + repliesPath); assert.ok(!(await page.content()).includes('Protected follow-up'));
        await page.goBack(); await page.getByRole('heading', { name: 'Review reply visibility', exact: true }).waitFor();
        const before = responses.at(-1).decisions;
        assert.equal((await fixture({ path: path.replace('/10/', '/11/') })).status, 404);
        assert.equal((await fixture({ path, customer: 2 })).status, 404);
        assert.equal((await fixture({ path, roles: ['member'] })).status, 404);
        const denied = await fixture({ method: 'POST', path, actor: 'revoke', form: { ...restore, revision: '3', thread_revision: '2', category_revision: '2' } });
        assert.equal(denied.status, 403); assert.deepEqual(denied.decisions, before);
        assert.deepEqual(denied.replies, original.replies);
    });
}


test('owner report queue empty links preserve the selected filter by keyboard at 390px', async t => {
    const { page } = await environment(t, 390, false);
    const reports = origin + root + '/reports';
    await page.goto(reports + '?state=resolved&before=1');
    await page.getByRole('heading', { name: 'No older reports' }).waitFor();
    const newest = page.getByRole('link', { name: 'Newest reports', exact: true });
    assert.equal(await newest.count(), 1);
    await keyboard(page, newest);
    await page.waitForURL(reports + '?state=resolved');
    await page.getByRole('heading', { name: 'No resolved reports' }).waitFor();
    await keyboard(page, page.getByRole('link', { name: 'View open reports', exact: true }));
    await page.waitForURL(reports);
    await page.getByRole('heading', { name: 'No open reports' }).waitFor();
    await fits(page);
    await keyboard(page, page.getByRole('link', { name: 'Browse threads', exact: true }));
    await page.waitForURL(origin + root + '/threads');
});

test('reply visibility keeps the older private replies page through cancel and save without JavaScript', async t => {
    const { page, fixture, responses } = await environment(t, 390, false);
    const csrf = { _csrf: 'forum-browser-token' };
    const replies = root + '/threads/1/replies';
    assert.equal((await fixture({ method:'POST', path:root + '/categories/1/threads/new', form:{
        ...csrf, action:'save', category_revision:'1', create_key:'a'.repeat(32),
        title:'Reply paging', body:'Opening message'
    } })).status, 303);
    for (let i = 1; i <= 26; i++) {
        assert.equal((await fixture({ method:'POST', path:replies, form:{
            ...csrf, thread_revision:'1', category_revision:'1', create_key:i.toString(16).padStart(32, '0'),
            body:`Private reply number ${i}.`
        } })).status, 303);
    }
    await page.goto(origin + replies);
    const older = page.getByRole('link', { name:'Older replies', exact:true });
    assert.equal(await older.getAttribute('href'), replies + '?before=2');
    // Native links work without JS; begin focus on the older link after the long list.
    await older.focus();
    await keyboard(page, older);
    const olderUrl = origin + replies + '?before=2';
    await page.waitForURL(olderUrl);
    assert.equal(await page.getByText('Private reply number 1.', { exact:true }).count(), 1);
    assert.equal(await page.getByText('Private reply number 2.', { exact:true }).count(), 0);
    const review = page.getByRole('link', { name:'Review reply visibility', exact:true });
    const moderation = replies + '/1/moderation';
    const withReturn = moderation + '?reply_before=2';
    assert.equal(await review.getAttribute('href'), withReturn);
    await keyboard(page, review);
    await page.waitForURL(origin + withReturn);
    const back = page.getByRole('link', { name:'Back to private replies', exact:true });
    const cancel = page.getByRole('link', { name:'Cancel and return to replies', exact:true });
    assert.equal(await cancel.getAttribute('href'), replies + '?before=2');
    await keyboard(page, cancel);
    await page.waitForURL(olderUrl);
    await keyboard(page, review);
    await page.waitForURL(origin + withReturn);
    await page.getByLabel('Decision reason', { exact:true }).fill('Reviewed the older reply');
    await keyboard(page, page.getByRole('button', { name:'Hide reply', exact:true }));
    await page.getByText('Hidden', { exact:true }).waitFor();
    assert.ok(responses.some(r => r.status === 303 && r.headers.Location === withReturn));
    assert.equal(await back.getAttribute('href'), replies + '?before=2');
    await page.goto(origin + withReturn + '&before=2');
    const newestDecisions = page.getByRole('link', { name:'Newest decisions', exact:true });
    assert.equal(await newestDecisions.getAttribute('href'), withReturn);
    await keyboard(page, newestDecisions);
    await page.waitForURL(origin + withReturn);
    await keyboard(page, back);
    await page.waitForURL(olderUrl);
    await page.getByText(/Hidden reply. The saved text/).waitFor();
    for (const bad of ['reply_before%5B%5D=2', 'reply_before=1', 'reply_before=https%3A%2F%2Felsewhere.test']) {
        const invalid = await page.goto(origin + moderation + '?' + bad);
        assert.equal(invalid.status(), 200);
        assert.equal(await back.getAttribute('href'), replies);
    }
    assert.equal((await fixture({ path:withReturn, customer:2 })).status, 404);
    await fits(page);
});

for(const width of [320,1440])test(`owner report returns to the originating queue page even after changing status at ${width}px`, async t => {
    const { page, fixture } = await environment(t, width, false);
    await page.emulateMedia({colorScheme:width===320?'dark':'light'});
    const csrf = { _csrf: 'forum-browser-token' };
    const reports = origin + root + '/reports';
    const created = await fixture({ method: 'POST', path: root + '/categories/1/threads/new', form: {
        ...csrf, action: 'save', category_revision: '1', create_key: 'a'.repeat(32),
        title: 'Report cursor fixture', body: 'Opening message',
    } });
    assert.equal(created.status, 303);
    const flagged = await fixture({ method: 'POST', path: root + '/threads/1/report', form: {
        ...csrf, thread_revision: '1', category_revision: '1', create_key: 'c'.repeat(32), reason: 'Fixture issue',
    } });
    assert.equal(flagged.status, 303);
    await page.goto(reports + '?state=open&before=30');
    const help=page.locator('summary').filter({hasText:'What happens when I resolve a report?'});
    assert.equal(await help.evaluate(el=>el.parentElement.open),false);
    await help.press('Enter');
    assert.match(await help.locator('..').innerText(),/does not lock the thread or change what visitors can see/);
    const tools=page.getByRole('link',{name:'Back to website tools',exact:true});
    assert.equal(await tools.getAttribute('href'),'/services/10#site-content-hub-heading');
    assert.ok((await tools.boundingBox()).height>=44);
    await keyboard(page, page.getByRole('link', { name: 'Review report for Report cursor fixture' }));
    const detail = reports + '/1?queue_state=open&queue_before=30';
    await page.waitForURL(detail);
    const back = page.getByRole('link', { name: 'Back to owner reports' });
    assert.equal(await back.getAttribute('href'), root + '/reports?state=open&before=30');
    assert.ok((await back.boundingBox()).y<(await page.getByLabel('Reason for this decision').boundingBox()).y);
    await page.getByLabel('Reason for this decision').fill('Reviewed the issue');
    await page.getByRole('button', { name: 'Resolve report', exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Reopen report', exact: true }).waitFor();
    assert.equal(page.url(), detail);
    await back.press('Enter');
    await page.waitForURL(reports + '?state=open&before=30');
    await page.getByRole('heading', { name: 'No older reports' }).waitFor();
    await page.goto(reports + '?state=resolved&before=30');
    await keyboard(page, page.getByRole('link', { name: 'Review report for Report cursor fixture' }));
    await page.waitForURL(reports + '/1?queue_state=resolved&queue_before=30');
    assert.equal(await back.getAttribute('href'), root + '/reports?state=resolved&before=30');
    await page.goto(reports + '/1?queue_state=other&queue_before=https%3A%2F%2Finvalid.test');
    assert.equal(await back.getAttribute('href'), root + '/reports?state=resolved');
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    await fits(page);
});

test('reply moderation preserves visibility and older-page context with no JavaScript',{timeout:30000},async t=>{
    const {page,fixture,responses}=await environment(t,320,false);
    const token={_csrf:'forum-browser-token'};
    const replies=root+'/threads/1/replies';
    const visible=replies+'?before=3&visibility=visible';
    await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
        ...token,action:'save',category_revision:'1',create_key:'a'.repeat(32),title:'Reply queue',body:'Opening message'}});
    for(let i=1;i<=3;i++){
        const added=await fixture({method:'POST',path:replies,form:{...token,thread_revision:'1',
            category_revision:'1',create_key:String(i).repeat(32),body:'Saved reply '+i}});
        assert.equal(added.status,303);
    }
    const decide=replies+'/2/moderation?reply_before=3&visibility=visible';
    await page.goto(origin+visible);
    const selected=page.getByRole('listitem').filter({hasText:'Saved reply 2'}).getByRole('link',{name:'Review reply visibility'});
    assert.equal(await selected.getAttribute('href'),decide);
    await keyboard(page,selected);
    await page.getByText('Visible',{exact:true}).waitFor();
    const cancel=page.getByRole('link',{name:'Cancel and return to replies',exact:true});
    assert.equal(await cancel.getAttribute('href'),visible);
    await keyboard(page,cancel);
    await page.getByRole('heading',{name:'Saved replies'}).waitFor();
    assert.equal(page.url(),origin+visible);
    await keyboard(page,selected);
    await page.getByLabel('Decision reason',{exact:true}).fill('Review this privately');
    await keyboard(page,page.getByRole('button',{name:'Hide reply',exact:true}));
    await page.getByText(/no longer appears in the Visible replies list/).waitFor();
    assert.equal(responses.find(x=>x.headers.Location===decide)?.status,303);
    assert.equal(page.url(),origin+decide);
    await keyboard(page,page.getByRole('link',{name:'Back to private replies',exact:true}));
    await page.getByRole('heading',{name:'Saved replies'}).waitFor();
    assert.equal(page.url(),origin+visible);
    assert.equal(await page.getByText('Saved reply 2',{exact:true}).count(),0);
    await page.getByText('Saved reply 1',{exact:true}).waitFor();

    const hidden=replies+'?before=3&visibility=hidden';
    await page.goto(origin+hidden);
    await keyboard(page,page.getByRole('link',{name:'Review reply visibility',exact:true}));
    await page.getByLabel('Decision reason',{exact:true}).fill('Ready to show again');
    await keyboard(page,page.getByRole('button',{name:'Restore reply',exact:true}));
    await page.getByText(/no longer appears in the Hidden replies list/).waitFor();
    assert.equal(await page.getByRole('link',{name:'Back to private replies',exact:true}).getAttribute('href'),hidden);
    const all=page.getByRole('link',{name:'Open all replies',exact:true});
    await keyboard(page,all);
    await page.getByText('Saved reply 2',{exact:true}).waitFor();
    await fits(page);
    const untrusted=await fixture({path:replies+'/2/moderation?reply_before=3&visibility[]=not-valid'});
    assert.equal(untrusted.status,200);
    assert.match(untrusted.body,/href="\/services\/10\/forum\/threads\/1\/replies\?before=3"/);
    assert.equal((await fixture({path:decide.replace('/services/10','/services/11')})).status,404);
});

test('Review adjacent reports without leaving the filtered owner queue page', {timeout:30000}, async t => {
    const {page,fixture}=await environment(t,320,false);
    const base=root+'/reports';
    const token={_csrf:'forum-browser-token'};
    const created=await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
        ...token,action:'save',category_revision:'1',create_key:'9'.repeat(32),title:'Trail discussion',body:'The original discussion'}});
    assert.equal(created.status,303);
    for(const [index,reason] of ['Triage first','Other topic','Triage third','Triage fourth'].entries()){
        const saved=await fixture({method:'POST',path:root+'/threads/1/report',form:{
            ...token,thread_revision:'1',category_revision:'1',create_key:String(index+1).repeat(32),reason}});
        assert.equal(saved.status,303);
    }
    const earlier=await fixture({path:base});
    await page.goto(origin+base+'?state=open&before=4&q=Triage&category=1');
    await keyboard(page,page.getByRole('listitem').filter({hasText:'Triage third'}).getByRole('link',{name:'Review report for Trail discussion'}));
    const navigation=page.getByRole('navigation',{name:'Reports on this queue page'});
    await navigation.waitFor();
    assert.equal(await navigation.getByRole('link',{name:'Previous matching report'}).count(),0);
    const next=navigation.getByRole('link',{name:'Next matching report'});
    const nextHref=await next.getAttribute('href');
    assert.ok(nextHref.startsWith(base+'/1?'));
    const scope=new URL(nextHref,origin).searchParams;
    assert.deepEqual(Object.fromEntries(scope),{queue_state:'open',queue_before:'4',queue_q:'Triage',queue_category:'1'});
    await keyboard(page,next);
    await page.waitForURL(origin+nextHref);
    assert.equal(await navigation.getByRole('link',{name:'Next matching report'}).count(),0);
    assert.match(await navigation.getByRole('link',{name:'Previous matching report'}).getAttribute('href'),/\/reports\/3\?/);
    const unchanged=await fixture({path:base});
    for(const field of ['reports','reportDecisions','threads','audits'])assert.deepEqual(unchanged[field],earlier[field],field);
    await page.goto(origin+base+'/3?queue_state=open&queue_after=1&queue_q=Triage&queue_category=1&queue_sort=oldest');
    assert.match(await navigation.getByRole('link',{name:'Next matching report'}).getAttribute('href'),/\/reports\/4\?/);
    for(const query of ['', '?queue_state=resolved', '?queue_state=open&queue_q=%233', '?queue_state=open&queue_before%5B%5D=5']){
        await page.goto(origin+base+'/3'+query);
        assert.equal(await navigation.count(),0);
    }
    assert.equal((await fixture({path:base+'/3?queue_state=open',customer:2})).status,404);
    await fits(page);
});

test('a changed reported thread links only to its verified saved opening',async t=>{
    const {page,context,fixture}=await environment(t,320,false);
    const form={_csrf:'forum-browser-token'};
    const thread=root+'/threads/1', report=root+'/reports/1';
    assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
        ...form,action:'save',category_revision:'1',create_key:'1'.repeat(32),title:'Original opening title',body:'Original reported opening text',
    }})).status,303);
    assert.equal((await fixture({method:'POST',path:thread+'/report',form:{
        ...form,thread_revision:'1',category_revision:'1',create_key:'2'.repeat(32),reason:'Owner report reason',
    }})).status,303);
    assert.equal((await fixture({method:'POST',path:thread,form:{
        ...form,action:'save',thread_revision:'1',category_revision:'1',title:'Current thread title',body:'Edited opening text',
    }})).status,303);
    const before=await fixture({path:report});
    await page.goto(origin+report);
    const opening=page.getByRole('link',{name:'Read saved opening from reported version (new tab)',exact:true});
    assert.equal(await opening.count(),1);
    const href=thread+'?view=versions&version=1';
    assert.equal(await opening.getAttribute('href'),href);
    const [history]=await Promise.all([context.waitForEvent('page'),keyboard(page,opening)]);
    await history.getByRole('heading',{name:'Saved opening message · version 1',exact:true}).waitFor();
    await history.locator('[data-saved-opening-body]').getByText('Original reported opening text',{exact:true}).waitFor();
    assert.equal(await history.locator('[data-saved-opening-body]').getByText('Edited opening text',{exact:true}).count(),0);
    assert.equal(await history.evaluate(()=>window.opener),null);
    assert.equal((await fixture({path:href,customer:2})).status,404);
    const readOnly=await fixture({path:report});
    for(const key of ['threads','versions','reports','reportDecisions','replies','audits']){
        assert.deepEqual(readOnly[key],before[key]);
    }
    const corrupt=await fixture({path:report,corruptReportedOpeningVersion:true});
    assert.equal(corrupt.status,200);
    await page.reload();
    assert.equal(await opening.count(),0);
    assert.match(await page.locator('main').innerText(),/No verified saved opening is available for the reported version/);
    await fits(page);
});

for(const [width,js] of [[320,false],[1440,true]]) test(`reply moderation identifies the exact saved discussion and reply even when text matches at ${width}px`, {timeout:30000}, async t=>{
    const {page,fixture,responses}=await environment(t,width,js);
    const csrf={_csrf:'forum-browser-token'};
    const title='Repeated <private> discussion';
    for(let i=1;i<=2;i++){
        assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
            ...csrf,action:'save',category_revision:'1',create_key:String(i).repeat(32),title,body:'Opening message '+i
        }})).status,303);
        assert.equal((await fixture({method:'POST',path:root+'/threads/'+i+'/replies',form:{
            ...csrf,thread_revision:'1',category_revision:'1',create_key:String(i+2).repeat(32),body:'Identical saved reply'
        }})).status,303);
    }
    const other=root+'/threads/1/replies',selected=root+'/threads/2/replies',path=selected+'/2/moderation';
    const prior=await fixture({path});
    await page.goto(origin+selected);
    await keyboard(page,page.getByRole('link',{name:'Review reply visibility',exact:true}));
    await page.waitForURL(origin+path);
    const record=page.getByRole('region',{name:'Saved reply for review',exact:true});
    assert.deepEqual(await record.locator('dt').allTextContents(),['Thread','Category','Reply reference','Recorded time']);
    assert.deepEqual(await record.locator('dd').allInnerTexts(),[
        title+' · Thread #2','Questions <guide> · Category #1','Reply #2',prior.replies[1].created_at
    ]);
    assert.equal(await record.locator('private,guide').count(),0);
    assert.match(await record.innerText(),/Identical saved reply/);
    if(js) await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
    assert.deepEqual(responses.at(-1).decisions,prior.decisions);
    await page.getByLabel('Decision reason',{exact:true}).fill('Hide only this exact reply');
    await keyboard(page,page.getByRole('button',{name:'Hide reply',exact:true}));
    await page.getByText('Hidden',{exact:true}).waitFor();
    assert.deepEqual(responses.at(-1).decisions.map(row=>Number(row.reply_id)),[2]);
    assert.match(await page.getByRole('list',{name:'Decision history',exact:true}).innerText(),/Decision version 1/);
    await page.goto(origin+other);
    await page.getByText('Identical saved reply',{exact:true}).waitFor();
    assert.equal(await page.getByText(/Hidden reply. The saved text/).count(),0);
    assert.equal((await fixture({path,customer:2})).status,404);
});
