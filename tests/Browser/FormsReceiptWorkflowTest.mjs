import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { readFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { after, before, test } from 'node:test';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { registerReaderCases } from './forms-reader-cases.mjs';
import { registerReviewQueueCases } from './forms-review-queue-cases.mjs';
import { registerMessageDetailCases } from './forms-message-detail-cases.mjs';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Set FORMS_BOOTSTRAP_CSS to a local copy of Bootstrap 5.3.3.');
const bootstrapCss = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
assert.match(bootstrapCss.slice(0, 250), /Bootstrap[ \t]+v5\.3\.3\b/);
const appCss = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const fixturePath = fileURLToPath(new URL('./forms-receipt-fixture.php', import.meta.url));
const siteOrigin = 'https://site.example.test';
const platformOrigin = 'https://platform.example.test';
const contact = siteOrigin + '/contact';
const inbox = platformOrigin + '/services/10/forms';
let browser;

before(async () => {
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' });
});
after(async () => { await browser?.close(); });

function startFixture(t, unbound = false) {
    const php = spawn(process.env.PHP_BINARY || 'php', ['-d', 'display_errors=stderr', fixturePath, ...(unbound ? ['--unbound-sender'] : [])]);
    const messages = createInterface({ input: php.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let stderr = '';
    let pending = Promise.resolve();
    const completion = once(php, 'exit');
    php.stderr.setEncoding('utf8').on('data', data => { stderr += data; });
    t.after(async () => {
        php.stdin.end();
        const [code] = await completion;
        assert.equal(code, 0, stderr);
    });
    return input => {
        const result = pending.then(async () => {
            php.stdin.write(JSON.stringify(input) + '\n');
            const line = await messages.next();
            assert.equal(line.done, false, stderr);
            return JSON.parse(line.value);
        });
        pending = result.catch(() => {});
        return result;
    };
}

async function environment(t, { width, javascript, colorScheme, unbound }) {
    const context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled: javascript, ...(colorScheme ? {colorScheme} : {}) });
    context.setDefaultTimeout(8000);
    t.after(() => context.close());
    const fixture = startFixture(t, unbound);
    // Wait for disposable fixture initialization before browser navigation deadlines.
    await fixture({ method: 'GET', path: '/contact', customer: null });
    const submissions = [];
    const redirects = [];
    const unexpected = [];
    const controls = { customer: 1, failAudit: false, enlargeText: false };
    await context.route('**/*', async route => {
        const request = route.request();
        if (request.url() === platformOrigin + '/assets/builder-form-attempt.js' && request.method() === 'GET') {
            await route.fulfill({ contentType: 'application/javascript',
                body: readFileSync(new URL('../../public/assets/builder-form-attempt.js', import.meta.url)) });
            return;
        }

        const url = new URL(request.url());
        if (url.origin === platformOrigin && url.pathname === '/assets/builder-gallery-comparison.css' && request.method() === 'GET') {
            return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/builder-gallery-comparison.css', import.meta.url)) });
        }
        if (url.origin === platformOrigin && /^\/assets\/scenes\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname) && request.method() === 'GET') {
            return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        }
        if (url.origin === platformOrigin && url.pathname === '/assets/sitecritter-guide-mascot.webp' && request.method() === 'GET') {
            return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public/assets/sitecritter-guide-mascot.webp', import.meta.url)) });
        }
        if (url.origin === platformOrigin && request.method() === 'GET' && ['/assets/builder-listing-editor.css', '/assets/builder-listing-editor.js', '/assets/builder-listings.css', '/assets/builder-listings.js'].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (url.origin === platformOrigin && request.method() === 'GET' && ['/assets/builder-find.css', '/assets/builder-find.js', '/assets/builder-photos.css'].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        // Firefox loads these editor styles and thumbnail candidates even
        // when scripting is disabled. Serve the real local files.
        if (url.origin === platformOrigin && request.method() === 'GET' && [
            '/assets/builder-inside-pages.css', '/assets/builder-layout-comparison.css', '/assets/media-photo-queue.css',
            '/assets/builder-canvas-store.css', '/assets/builder-canvas-inspect.css', '/assets/builder-canvas-footer.css',
            '/assets/builder-canvas-history-text.css', '/assets/builder-canvas-framing.css', '/assets/builder-canvas-web-photo.css',
            '/assets/builder-writing-rescue.css',
        ].includes(url.pathname)) {
            return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (url.origin === platformOrigin && request.method() === 'GET' && [
            '/assets/builder-demos/stay-hero-thumb.webp', '/assets/builder-demos/studio-hero-thumb.webp',
            '/assets/builder-demos/table-detail-thumb.webp', '/assets/scenes/sitecritter-guide-red-v2-512.webp',
            '/assets/builder-demos/cover-gardens-detail.webp', '/assets/builder-demos/cover-gardens-hero.webp',
            '/assets/builder-demos/cover-courtyard-hero.webp', '/assets/builder-demos/cover-courtyard-detail.webp',
            '/assets/builder-demos/cover-flowers-detail.webp',
            '/assets/builder-demos/cover-bakery-hero.webp',
            '/assets/builder-demos/cover-pilates-detail.webp',
            '/assets/builder-demos/cover-stoneware-hero.webp',
        ].includes(url.pathname)) {
            return route.fulfill({contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (url.origin === platformOrigin && url.pathname === '/assets/email-alert-save.js') return route.abort();
        if (url.origin === platformOrigin && url.pathname === '/assets/builder-font-catalog.js') return route.abort();
        if (url.origin === platformOrigin && url.pathname === '/assets/media-picker.js') return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/media-picker.js',import.meta.url),'utf8')});
        if (url.origin === platformOrigin && url.pathname === '/assets/settings-save.js') return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/settings-save.js',import.meta.url),'utf8')});
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({ contentType: 'text/css', body: bootstrapCss });
        }
        if (url.origin === platformOrigin && url.pathname === '/assets/panel-product.css') return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/panel-product.css',import.meta.url))});
        if (url.origin === platformOrigin && ['/assets/builder-page-copy.css', '/assets/builder-page-copy.js', '/assets/builder-page-address.js'].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (url.origin === platformOrigin && url.pathname === '/assets/app.css') {
            const css = controls.enlargeText ? appCss + '\nhtml { font-size: 200%; }' : appCss;
            return route.fulfill({ contentType: 'text/css', body: css });
        }
        if (url.origin === platformOrigin && ['/assets/block-studio.js', '/assets/block-studio.css', '/assets/builder-starter-reset.js'].includes(url.pathname)) {
            // These cases exercise native forms with the optional block editor unavailable.
            return route.abort();
        }
        if ((url.origin === platformOrigin || url.origin === siteOrigin) && url.pathname === '/favicon.ico') {
            return route.fulfill({ status: 204 });
        }
        if (url.origin === platformOrigin && url.pathname === '/assets/forms-settings.js') return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/forms-settings.js', import.meta.url), 'utf8') });
        if (url.origin === platformOrigin && /^\/assets\/forms-inbox-(?:tools|reader)\.js$/.test(url.pathname)) return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url), 'utf8') });
        const settingsSave = url.origin === platformOrigin && url.pathname === '/services/10/forms/email-settings' && request.method() === 'POST';
        const submitting = url.origin === platformOrigin && /^\/forms\/submit\/20\/\d+$/.test(url.pathname) && request.method() === 'POST';
        const saving = url.origin === platformOrigin && /^\/services\/10\/builder\/pages\/\d+$/.test(url.pathname) && request.method() === 'POST';
        const exporting = url.origin === platformOrigin && url.pathname === '/services/10/forms/export' && request.method() === 'POST';
        const inboxChange = url.origin === platformOrigin && /^\/services\/10\/forms\/(?:(?:\d+\/)?inbox-status|\d+\/review-status)$/.test(url.pathname) && request.method() === 'POST';
        const visiting = request.method() === 'GET' && ((url.origin === siteOrigin && url.pathname === '/contact')
            || (url.origin === platformOrigin && /^\/services\/10(?:\/builder(?:\/pages\/\d+(?:\/preview)?)?|\/forms(?:\/(?:\d+(?:\/download)?|email-settings|retention-preview))?)?$/.test(url.pathname)));
        if (!submitting && !visiting && !saving && !inboxChange && !settingsSave && !exporting) {
            unexpected.push(url.href);
            return route.abort();
        }
        const submitted = new URLSearchParams(request.postData() || '');
        const form = Object.fromEntries(submitted);
        if (submitted.has('selection[]')) {
            form.selection = submitted.getAll('selection[]');
            delete form['selection[]'];
        }
        const result = await fixture({
            method: request.method(), path: url.pathname, customer: visiting || saving || inboxChange || settingsSave || exporting ? controls.customer : null,
            queryString: url.search.slice(1),
            server: {HTTP_ACCEPT: request.headers().accept, HTTP_X_SITECRITTER_REVISION: request.headers()['x-sitecritter-revision']},
            form,
            failAudit: (submitting || settingsSave || inboxChange) && controls.failAudit,
            showTestRetryEligibility: visiting && controls.showTestRetryEligibility === true,
        });
        if (submitting) submissions.push({ status: result.status, state: result.state });
        if (result.location && (saving || inboxChange || settingsSave)) {
            const destination = new URL(result.location, url);
            assert.equal(destination.origin, platformOrigin);
            redirects.push({ status: result.status, path: destination.pathname + destination.search });
            // Start a fresh navigation so Playwright intercepts the next hop instead of sending it to the network.
            return route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8',
                headers: { refresh: `0; url=${destination.href}`, 'cache-control': 'no-store' }, body: '' });
        }
        if (result.headers['Content-Type']?.startsWith('application/vnd.sitecritter.inbox-reader+json')) {
            return route.fulfill({status:result.status, headers:result.headers, body:result.body});
        }
        if ((url.pathname.endsWith('/download') || exporting) && result.status === 200) {
            return route.fulfill({ status:result.status, headers:result.headers, body:result.body });
        }
        const headers = result.location ? { location: result.location } : {};
        for (const name of ['Cache-Control','Referrer-Policy','X-Robots-Tag','X-Content-Type-Options']) {
            if (result.headers[name] !== undefined) headers[name] = result.headers[name];
        }
        return route.fulfill({ status: result.status, contentType: 'text/html; charset=utf-8', body: result.body, headers });
    });
    const page = await context.newPage();
    return { page, context, fixture, submissions, redirects, unexpected, controls };
}


for (const [width, javascript] of [[320,false], [390,true], [768,false], [1440,true]]) {
    test('Owner alert handoff shows saved settings separately from delivery at ' + width, async t => {
        const {page, context, fixture, controls, submissions, unexpected} = await environment(t, {
            width, javascript, colorScheme: width === 320 || width === 1440 ? 'dark' : 'light',
        });
        controls.enlargeText = width === 320;
        if (!javascript) {
            await page.goto(contact);
            const id = new URL(await page.locator('#contact form').getAttribute('action')).pathname.split('/').at(-1);
            const editor = await context.newPage();
            await editor.goto(platformOrigin + '/services/10/builder/pages/' + id + '#section-form');
            const note = editor.locator('#form_success_message');
            await note.fill('Your inquiry is in our inbox');
            const link = editor.getByRole('link', {name:'Review email alerts in a new tab', exact:true});
            const [tab] = await Promise.all([context.waitForEvent('page'), link.press('Enter')]);
            await tab.waitForURL(inbox + '/email-settings');
            await tab.getByRole('heading', {name:'Email alerts', exact:true}).waitFor();
            assert.ok(await tab.evaluate(() => !window.opener && !document.referrer));
            await tab.close();
            assert.equal(await note.inputValue(), 'Your inquiry is in our inbox');
            await editor.close();
        }
        await page.goto(inbox);
        const preference = page.getByRole('link', {name:'Email alerts off · Review settings', exact:true});
        await preference.press('Enter');
        await page.waitForURL(inbox + '/email-settings');
        await page.locator('#alert-recipient').fill('sample-recipient@example.test');
        await page.locator('#alert-enabled').check();
        await page.getByRole('button', {name:'Save email settings', exact:true}).press('Enter');
        await page.getByRole('status').filter({hasText:'Email alert settings saved.'}).waitFor();
        assert.ok(await page.locator('[data-sending-inactive]').isVisible());
        await page.getByRole('link', {name:'Back to messages', exact:true}).press('Enter');
        await page.waitForURL(inbox);
        const paused = page.getByRole('link', {name:'Email alerts paused · Review settings', exact:true});
        await paused.focus();
        assert.ok(await paused.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44));
        assert.doesNotMatch(await page.content(), /sample-recipient@example\.test/);
        await checkWidth(page);
        const dir = process.env.FORMS_RECEIPT_SCREENSHOTS;
        if (dir) {
            mkdirSync(dir, {recursive:true});
            await page.screenshot({path:resolve(dir, 'inbox-alerts-' + width + '.png')});
        }
        const request = {method:'GET', path:'/services/10/forms', customer:1};
        const support = await fixture({...request, supportSession:true});
        assert.equal(support.status, 200);
        assert.doesNotMatch(support.body, /Email alerts paused|sample-recipient@example\.test/);
        const foreign = await fixture({...request, customer:2});
        assert.equal(foreign.status, 404);
        assert.doesNotMatch(foreign.body, /Email alerts paused|sample-recipient@example\.test/);
        const denied = await fixture({...request, customer:2, path:request.path + '/email-settings'});
        assert.equal(denied.status, 404);
        assert.doesNotMatch(denied.body, /sample-recipient@example\.test/);
        assert.deepEqual(submissions, []);
        assert.deepEqual(unexpected, []);
    });
}

test('Forms inbox tools open as a keyboard dialog and restore focus on close', async t => {
    const { page, fixture, unexpected } = await environment(t, { width: 320, javascript: true });
    await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, seedInbox: true });
    await page.goto(inbox);
    const trigger = page.locator('.site-module-tools > summary');
    await trigger.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Message tools' });
    await dialog.waitFor();
    assert.equal(await page.locator('.site-module-tools').evaluate(el => el.open), false);
    assert.equal(await dialog.getByRole('link', { name: 'Email alert settings' }).count(), 1);
    assert.match(await dialog.getByText('The file includes private contact details', { exact: false }).innerText(), /100 messages/);
    await checkWidth(page);
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true);
    await trigger.press('Enter');
    await dialog.getByRole('button', { name: 'Close' }).press('Enter');
    await dialog.waitFor({ state: 'hidden' });
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true);
    await trigger.press('Enter');
    await dialog.getByRole('link', { name: 'Email alert settings' }).press('Enter');
    await page.waitForURL(inbox + '/email-settings');
    assert.deepEqual(unexpected, []);
});

for (const width of [320, 1440]) test('Forms inbox tools close preserves newer focus at ' + width + 'px', async t => {
    const {page,fixture,unexpected,submissions,redirects}=await environment(t,{width,javascript:true});
    const initial=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true});
    const methods=[];
    page.on('request',request=>methods.push(request.method()));
    await page.goto(inbox);
    const trigger=page.locator('.site-module-tools > summary');
    const dialog=page.getByRole('dialog',{name:'Message tools'});
    const target=page.locator('#message-folders a').first();
    for (const moved of [false,true]) {
        await trigger.press('Enter');
        await dialog.waitFor();
        // Native close runs synchronously while its close event is queued.
        // Exercise the exact event ordering with another real page control.
        await dialog.evaluate((el,moved) => {
            const trigger=document.querySelector('.site-module-tools > summary');
            const target=document.querySelector('#message-folders a');
            const state=window.fixtureToolsFocus={};
            el.querySelector('.site-message-tools-dialog-header button').addEventListener('click',()=>{
                state.closed=!el.open;
                state.nativeRestored=document.activeElement===trigger;
                if (moved) target.focus();
                else trigger.blur();
                state.focusBeforeEvent=document.activeElement===(moved?target:document.body);
            },{once:true});
            el.addEventListener('close',()=>{
                state.focusAfterEvent=document.activeElement===(moved?target:trigger);
            },{once:true});
        },moved);
        await dialog.getByRole('button',{name:'Close'}).press('Enter');
        await page.waitForFunction(()=>Object.hasOwn(window.fixtureToolsFocus,'focusAfterEvent'));
        assert.deepEqual(await page.evaluate(()=>window.fixtureToolsFocus),
            {closed:true,nativeRestored:true,focusBeforeEvent:true,focusAfterEvent:true});
        assert.ok(await (moved?target:trigger).evaluate(el=>el===document.activeElement));
        assert.ok(await dialog.isHidden());
    }
    assert.equal(page.url(),inbox);
    assert.ok(methods.every(method=>method==='GET'));
    assert.deepEqual(unexpected,[]);
    assert.deepEqual(submissions,[]);
    assert.deepEqual(redirects,[]);
    assert.deepEqual((await fixture({method:'GET',path:'/services/10/forms',customer:1})).state,initial.state);
    await checkWidth(page);
});

test('an owner previews older inbox and archived message counts without any action', {timeout:30000},async t=>{
    const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
    const seeded=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedInboxDates:true,seedAlertAttention:true});
    await page.goto(inbox);
    await page.locator('summary[aria-label="Message tools"]').press('Enter');
    await page.getByRole('link',{name:'Preview older messages',exact:true}).press('Enter');
    await page.waitForURL(inbox+'/retention-preview');
    const shortcuts=page.getByRole('navigation',{name:'Quick cutoff dates'});
    assert.deepEqual(await shortcuts.getByRole('link').allTextContents().then(values=>values.map(value=>value.trim())),
        ['30 days ago','90 days ago','365 days ago']);
    const quick=shortcuts.getByRole('link',{name:'30 days ago',exact:true});
    const quickHref=await quick.getAttribute('href');
    const quickUrl=new URL(quickHref,inbox);
    const quickDate=quickUrl.searchParams.get('before');
    assert.match(quickDate,/^\d{4}-\d{2}-\d{2}$/);
    await Promise.all([page.waitForURL(quickUrl.href),quick.press('Enter')]);
    await page.getByRole('region',{name:'Saved messages before '+quickDate}).waitFor();
    assert.equal(await quick.getAttribute('aria-current'),'true');
    const date=page.getByLabel('Count messages received before',{exact:true});
    assert.equal(await date.inputValue(),quickDate);
    await checkWidth(page);
    await date.fill('2026-12-06');
    const next=page.waitForResponse(r=>r.url()===inbox+'/retention-preview?before=2026-12-06');
    await page.getByRole('button',{name:'Preview message counts',exact:true}).press('Enter');
    const response=await next;
    assert.equal(response.status(),200);
    assert.equal(response.headers()['cache-control'],'private, no-store');
    const counts=page.getByRole('region',{name:'Saved messages before 2026-12-06'});
    assert.deepEqual(await counts.locator('dd').allTextContents(),['27','26','1','1','26','26','0']);
    const folders=counts.getByRole('region',{name:'Where older messages are saved'});
    const alerts=counts.getByRole('region',{name:'Email alert status'});
    assert.equal(await folders.isVisible(),true);
    assert.equal(await alerts.isVisible(),true);
    assert.deepEqual(await folders.locator('dd').allTextContents(),['26','1']);
    assert.deepEqual(await alerts.locator('dd').allTextContents(),['1','26','26','0']);
    assert.match(await counts.innerText(),/Two views of the same older messages/);
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await checkWidth(page);
    await page.evaluate(()=>document.documentElement.style.fontSize='');

    assert.match(await counts.innerText(), /Alerts to review in the inbox\s+26\s+Alerts to review in the archive\s+0/);
    assert.match(await counts.innerText(), /show all older messages in each folder, not just alerts to review/);
    const inboxLink=counts.getByRole('link',{name:'View older inbox messages',exact:true});
    const archiveLink=counts.getByRole('link',{name:'View older archived messages',exact:true});
    assert.equal(await inboxLink.getAttribute('href'),'/services/10/forms?received_through=2026-12-05');
    assert.equal(await archiveLink.getAttribute('href'),'/services/10/forms?view=archived&received_through=2026-12-05');
    assert.ok((await archiveLink.boundingBox()).height>=44);
    assert.doesNotMatch(await counts.innerText(),/Sample visitor|sample-visitor|555-0100|LongMessageWord/);
    assert.match(await page.locator('main').innerText(),/Nothing is deleted/);
    const later=await fixture({method:'GET',path:'/services/10/forms/retention-preview',customer:1,queryString:'before=2026-12-06'});
    assert.deepEqual(later.state,seeded.state);
    const supportList=await fixture({method:'GET',path:'/services/10/forms',customer:1,supportSession:true});
    assert.equal(supportList.status,200);
    assert.match(supportList.body,/Website messages/);
    assert.doesNotMatch(supportList.body,/Preview older messages|\/forms\/retention-preview/);
    for(const [authority,status] of [[{customer:2},404],[{customer:1,supportSession:true},404],
        [{customer:null},302],[{customer:1,administrator:true},302]]) {
        const denied=await fixture({method:'GET',path:'/services/10/forms/retention-preview',queryString:'before=2026-12-06',...authority});
        assert.equal(denied.status,status);
        assert.doesNotMatch(denied.body,/Saved messages before/);
    }
    const invalid=await fixture({method:'GET',path:'/services/10/forms/retention-preview',customer:1,queryString:'before=2099-12-06'});
    assert.equal(invalid.status,422);
    assert.match(invalid.body,/Choose a valid cutoff date/);
    assert.doesNotMatch(invalid.body,/Saved messages before/);
    await checkWidth(page);
    await Promise.all([page.waitForURL(inbox+'?view=archived&received_through=2026-12-05'),archiveLink.press('Enter')]);
    assert.equal(await page.locator('input[name=received_through]').first().inputValue(),'2026-12-05');
    assert.match(await page.locator('main').innerText(),/Archived sample visitor/);
    assert.doesNotMatch(await page.locator('main').innerText(),/Sample visitor 26/);
    await page.locator('summary[aria-label="Message tools"]').press('Enter');
    const returnLink=page.getByRole('link',{name:'Preview older messages',exact:true});
    assert.equal(await returnLink.getAttribute('href'),'/services/10/forms/retention-preview?before=2026-12-06');
    await Promise.all([page.waitForURL(inbox+'/retention-preview?before=2026-12-06'),returnLink.press('Enter')]);
    await counts.waitFor();
    assert.deepEqual(await counts.locator('dd').allTextContents(),['27','26','1','1','26','26','0']);

    await page.goto(inbox+'?received_from=2026-12-02&received_through=2026-12-05');
    await page.locator('summary[aria-label="Message tools"]').press('Enter');
    assert.equal(await returnLink.getAttribute('href'),'/services/10/forms/retention-preview');
    assert.deepEqual(unexpected,[]);
});

async function submit(page, name, message) {
    await page.getByRole('textbox', { name: 'Name', exact: true }).fill(name);
    await page.getByRole('textbox', { name: 'Email', exact: true }).fill('sample-visitor@example.test');
    await page.getByRole('textbox', { name: 'Message', exact: true }).fill(message);
    const response = page.waitForResponse(result => result.request().method() === 'POST' && result.url().startsWith(platformOrigin + '/forms/submit/'));
    await page.getByRole('button', { name: 'Send message', exact: true }).press('Enter');
    const receipt = await response;
    // WebKit can expose the POST headers while the old document is still
    // active. Measure the actual receipt, including validation and error pages.
    await page.waitForURL(receipt.url(), {waitUntil:'domcontentloaded'});
    await page.locator('main .receipt-head h1').waitFor();
    return receipt.status();
}

test('Visitor return from a saved receipt keeps one inquiry until the visitor edits the message', {timeout:30000}, async t => {
    const {page, submissions, unexpected} = await environment(t, {width:390, javascript:true});
    const words = 'Could you reserve two places?\nWe can arrive at 14:30.';
    const message = page.locator('textarea[name=message]');
    const send = page.getByRole('button', {name:'Send message', exact:true});
    const attempts = [];
    page.on('request', request => {
        if (request.method() === 'POST') attempts.push(new URLSearchParams(request.postData()).get('form_attempt'));
    });
    async function back() {
        await page.getByRole('button', {name:'Return to the previous page'}).press('Enter');
        await page.waitForURL(contact);
        await message.waitFor();
        assert.equal(await message.inputValue(), words);
        assert.equal(page.url(), contact);
        const info = await page.evaluate(() => ({
            // Verify the shape only. Do not log any attempt values.
            keys: Object.keys(history.state || {}),
            random: Object.values(history.state || {}).every(value => /^[a-f0-9]{32}$/.test(value)),
            stored: localStorage.length + sessionStorage.length,
        }));
        assert.equal(info.keys.length, 1);
        assert.match(info.keys[0], /^sitecritter:inquiry:20\/\d+$/);
        assert.equal(info.random, true);
        assert.equal(info.stored, 0);
    }
    await page.goto(contact);
    assert.equal(await submit(page, 'Synthetic visitor', words), 200);
    await back();
    assert.equal(attempts.length, 1);
    await send.press('Enter');
    await page.getByRole('heading', {name:'Message received'}).waitFor();
    assert.equal(attempts.length, 2);
    assert.ok(attempts[0] && attempts[0] === attempts[1]);
    assert.deepEqual(submissions[1], submissions[0]);
    assert.deepEqual(submissions[1].state, {messages:1, events:1, audits:1, alerts:['disabled'], jobs:0});
    await back();
    await message.fill('Please change that to three places.');
    assert.equal(await page.evaluate(() => history.state), null);
    await send.press('Enter');
    await page.getByRole('heading', {name:'Message received'}).waitFor();
    assert.equal(attempts.length, 3);
    assert.ok(attempts[2] && attempts[2] !== attempts[1]);
    assert.deepEqual(submissions[2].state, {messages:2, events:2, audits:2, alerts:['disabled','disabled'], jobs:0});
    assert.deepEqual(unexpected, []);
});

for (const [width, javascript, field] of [[320, true, 'name'], [390, false, 'name'], [1440, true, 'message']]) {
    test('Visitor return identifies the missing ' + field + ' and saves one correction at ' + width, {timeout:30000}, async t => {
        const {page, submissions, unexpected} = await environment(t, {width, javascript, colorScheme:width === 320 ? 'dark' : 'light'});
        const validName = 'Test visitor';
        const validText = "Group visit on Friday\nAny room for two? " + '界'.repeat(1000);
        const name = field === 'name' ? '   ' : validName;
        const text = field === 'message' ? '  ' : validText;
        await page.goto(contact);
        assert.equal(await submit(page, name, text), 422);
        const list = page.getByRole('region', {name:'What to fix'});
        await list.waitFor();
        assert.deepEqual(await list.locator('li strong').allTextContents(), [field === 'name' ? 'Name' : 'Message']);
        assert.doesNotMatch(await page.locator('main').innerText(), /Group visit|Test visitor|example\.test/);
        assert.deepEqual(submissions[0].state, {messages:0, events:0, audits:0, alerts:[], jobs:0});
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await checkWidth(page);
        const dir = process.env.FORMS_RECEIPT_SCREENSHOTS;
        if (dir) {
            mkdirSync(dir, {recursive:true});
            await page.screenshot({path:resolve(dir, 'receipt-help-' + width + '.png'), fullPage:true});
        }
        if (javascript) await page.getByRole('button', {name:'Return to the previous page'}).press('Enter');
        else await page.goBack();
        await page.waitForURL(contact);
        const target = page.locator('[name="' + field + '"]');
        await target.waitFor();
        if (javascript) {
            await page.locator('[aria-invalid="true"]:focus').waitFor();
            assert.ok(await target.evaluate(el => el === document.activeElement && el.selectionStart === 0 &&
                el.selectionEnd === el.value.length && document.getElementById(el.getAttribute('aria-describedby').split(' ').at(-1))?.textContent.includes('blank')));
            assert.equal(await page.getByRole('textbox', {name:field === 'name' ? 'Name' : 'Message', exact:true}).count(), 1);
        }
        assert.equal(await page.locator('[name=name]').inputValue(), name);
        assert.equal(await page.locator('[name=email]').inputValue(), 'sample-visitor@example.test');
        assert.equal(await page.locator('[name=message]').inputValue(), text);
        await checkWidth(page);
        if (dir) await page.screenshot({path:resolve(dir, 'return-' + width + '.png')});
        await target.fill(field === 'name' ? validName : validText);
        assert.equal(await page.locator('[aria-invalid=true]').count(), 0);
        await page.getByRole('button', {name:'Send message',exact:true}).press('Enter');
        await page.getByRole('heading', {name:'Message received'}).waitFor();
        assert.equal(submissions.length, 2);
        assert.deepEqual(submissions[1].state, {messages:1,events:1,audits:1,alerts:['disabled'],jobs:0});
        assert.deepEqual(unexpected, []);
    });
}

for (const javascript of [true, false]) {
    test('Visitor address check keeps the message in place before publication intake, scripts=' + javascript, async t => {
        const {page, submissions, unexpected} = await environment(t, {width:320, javascript});
        await page.goto(contact);
        const email = page.getByRole('textbox', {name:'Email', exact:true});
        const text = 'Can we meet on Saturday?';
        await page.locator('[name=name]').fill('Sample visitor');
        await page.locator('[name=message]').fill(text);
        const send = () => page.getByRole('button', {name:'Send message', exact:true}).press('Enter');
        for (const invalid of ['visitor@singlelabel', 'visitor..team@example.test', 'x'.repeat(65) + '@example.test']) {
            await email.fill(invalid);
            await send();
            assert.ok(await email.evaluate(el => el.matches(':focus') && el.validity.patternMismatch));
            assert.equal(await page.locator('[name=message]').inputValue(), text);
            assert.deepEqual(submissions, []);
            assert.equal(page.url(), contact);
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await checkWidth(page);
        const sendSize = await page.getByRole('button', {name:'Send message', exact:true})
            .evaluate(button => parseFloat(getComputedStyle(button).fontSize));
        assert.ok(sendSize >= 30, 'Send should scale with the rest of the form');
        const usable = await page.locator('[name=message]').evaluate(field => {
            const style = getComputedStyle(field);
            return field.clientWidth - parseFloat(style.paddingInlineStart) - parseFloat(style.paddingInlineEnd);
        });
        assert.ok(usable >= 200, 'Leave room to type at 320px with enlarged text, got ' + usable);
        const help = page.locator('#contact-email-help');
        assert.match(await help.textContent(), /full address/);
        assert.ok(await help.isVisible());
        const dir = process.env.FORMS_RECEIPT_SCREENSHOTS;
        if (dir) {
            mkdirSync(dir, {recursive:true});
            await page.screenshot({path:resolve(dir, 'email-correction-' + javascript + '.png'),fullPage:true});
        }
        for (const address of ['x'.repeat(64) + '@example.test', 'a.b+orders@shop.example.test', "o'connor+team@mail.example.test"]) {
            await email.fill(address);
            assert.ok(await email.evaluate(el => el.validity.valid));
        }
        assert.ok(await help.isHidden());
        await send();
        await page.getByRole('heading', {name:'Message received'}).waitFor();
        assert.deepEqual(submissions, [{status:200, state:{messages:1, events:1, audits:1, alerts:['disabled'], jobs:0}}]);
        assert.deepEqual(unexpected, []);
    });
}

test('Visitor return leaves other history state alone and a denied history write cannot interrupt intake', async t => {
    const {page, submissions, unexpected} = await environment(t, {width:768, javascript:true});
    const failures = [];
    page.on('pageerror', error => failures.push(error.message));
    await page.goto(contact);
    await page.evaluate(() => history.replaceState({section:'Opening hours'}, ''));
    assert.equal(await submit(page, 'Sample visitor', 'When does the class start?'), 200);
    await page.getByRole('button', {name:'Return to the previous page'}).press('Enter');
    await page.waitForURL(contact);
    assert.deepEqual(await page.evaluate(() => history.state), {section:'Opening hours'});
    await page.evaluate(() => {
        history.replaceState(null, '');
        history.replaceState = () => { throw new DOMException('Unavailable', 'SecurityError'); };
    });
    assert.equal(await submit(page, 'Sample visitor', 'Can I bring a guest?'), 200);
    await page.getByRole('heading', {name:'Message received'}).waitFor();
    assert.deepEqual(submissions.map(item => item.state.messages), [1, 2]);
    assert.deepEqual(failures, []);
    assert.deepEqual(unexpected, []);
});

async function openMessageNavigation(page) {
    const menu = page.getByRole('navigation', {name:'Website navigation', exact:true}).locator('.site-navigation-compact');
    if (await menu.isVisible() && !await menu.evaluate(el=>el.open)) await menu.locator('summary').press('Enter');
}

registerReaderCases({test, environment, startFixture, checkWidth, inbox});
registerReviewQueueCases({test, environment, startFixture, checkWidth, checkMessageReturn, inbox, platformOrigin});
registerMessageDetailCases({test, environment, inbox, platformOrigin, contact, submit, openMessageNavigation});

async function checkWidth(page) {
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
}

async function checkMessageReturn(page, id) {
    const anchor = '#website-message-' + id;
    await page.waitForURL(url => url.pathname === '/services/10/forms' && url.hash === anchor);
    const row = page.locator(anchor);
    await row.waitFor();
    assert.ok(await row.evaluate(link => {
        const rect = link.getBoundingClientRect();
        const style = getComputedStyle(link);
        return link === document.activeElement && link.matches(':target') && rect.top >= 0 && rect.top < innerHeight
            && style.outlineStyle === 'solid' && parseFloat(style.outlineOffset) < 0;
    }), 'The returned row is on screen with keyboard focus visible inside the clipped list.');
}

for (const [width, javascript, colorScheme] of [[320, false, 'dark'], [1440, true, 'light']]) {
    test(`reading across filtered inbox pages keeps the matching row and organize mode at ${width}px`, {timeout:30000}, async t => {
        const { page, fixture, unexpected, controls } = await environment(t, { width, javascript });
        await page.emulateMedia({ colorScheme });
        const initial = await fixture({ method:'GET', path:'/services/10/forms', customer:1, seedInbox:true,
            seedExportRows:60, seedInboxDates:true, seedOneReviewed:true, seedAlertAttention:true,
            seedInboxNames:Object.fromEntries(Array.from({length:30}, (_, i) => [2*i+1, 'Matched visitor ' + (2*i+1)])) });
        await page.goto(inbox + '/57');
        const pageLink = page.getByRole('link', { name:'Messages from this page in this folder', exact:true });
        const source = new URL(await pageLink.getAttribute('href'), platformOrigin).searchParams.get('source_page');
        const filter = { q:'Matched', source_page:source, received_from:'2026-12-04', received_through:'2026-12-06',
            review:'needs', organize:'1' };
        await page.goto(inbox + '?' + new URLSearchParams({ before:'58', ...filter }));
        assert.equal(await page.locator('.message-card').count(), 25);
        const jump = page.getByRole('link', {name:'Jump to results', exact:true});
        assert.ok((await jump.boundingBox()).height >= 44);
        await jump.press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'messages-list-heading');
        const edge = page.locator('#website-message-7');
        await edge.press('Enter');
        const status = page.locator('#message-results-context');
        assert.match(await status.innerText(), /Message 25 on this page/);
        assert.match(await status.innerText(), /Inbox · Needs review · Search results · One website page · From 2026-12-04 · Through 2026-12-06/);
        const next = page.getByRole('link', { name:'Next older matching message', exact:true });
        const previous = page.getByRole('link', { name:'Previous newer matching message', exact:true });
        const readNext = page.getByRole('link', { name:'Read next message', exact:true });
        const back = page.getByRole('link', { name:'Back to messages', exact:true });
        assert.equal(await next.getAttribute('href'), await readNext.getAttribute('href'));
        assert.ok((await next.boundingBox()).y < (await page.locator('.message-body').boundingBox()).y);
        for (const link of [previous, next, readNext]) assert.ok((await link.boundingBox()).height >= 44);
        await readNext.press('Enter');
        await page.getByRole('heading', { name:'Message from Matched visitor 5', exact:true }).waitFor();
        assert.equal(new URL(page.url()).searchParams.get('before'), '58', 'Keep the original upper bound for reading.');
        assert.doesNotMatch(await status.innerText(), /on this page|Matched visitor|555-0100|example\.test/);
        await previous.press('Enter');
        await page.getByRole('heading', { name:'Message from Matched visitor 7', exact:true }).waitFor();
        await back.press('Enter');
        await checkMessageReturn(page, 7);
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), { before:'58', ...filter });
        await edge.press('Enter');
        await next.press('Enter');
        await page.getByRole('heading', { name:'Message from Matched visitor 5', exact:true }).waitFor();
        await back.press('Enter');
        await checkMessageReturn(page, 5);
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), { before:'7', ...filter });
        assert.deepEqual(await page.locator('.message-card').evaluateAll(rows => rows.map(row => row.id)),
            ['website-message-5', 'website-message-3', 'website-message-1']);
        assert.equal(await page.locator('input[name="selection[]"]:checked').count(), 0);
        assert.equal(await page.locator('input[name="selection[]"]').count(), 3);
        await page.locator('#website-message-1').press('Enter');
        await page.getByText('Last message in these results', {exact:true}).waitFor();
        assert.equal(await next.count(), 0);
        await page.getByRole('link', { name:'Return to results', exact:true }).press('Enter');
        await checkMessageReturn(page, 1);
        await page.getByRole('link', {name:'Back to filters', exact:true}).press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'message-folders');
        await checkWidth(page);
        if (width === 320) {
            controls.enlargeText = true;
            await page.locator('#website-message-3').press('Enter');
            await page.getByRole('heading', {name:'Message from Matched visitor 3'}).waitFor();
            await checkWidth(page);
            await back.press('Enter');
            await checkMessageReturn(page, 3);
            await checkWidth(page);
        }
        const final = await fixture({ method:'GET', path:'/services/10/forms', customer:1 });
        assert.deepEqual(final.state, initial.state);
        assert.deepEqual(unexpected, []);
    });
}

test('a phone owner resumes an unfiltered page and recovers an empty older search after archiving', {timeout:30000}, async t => {
    const { page, fixture, unexpected } = await environment(t, { width:390, javascript:false });
    const seeded = await fixture({method:'GET', path:'/services/10/forms', customer:1, seedInbox:true, seedAlertAttention:true});
    await page.goto(inbox);
    await page.locator('#website-message-3').press('Enter');
    await page.getByRole('link', {name:'Next older matching message', exact:true}).press('Enter');
    const back = page.getByRole('link', {name:'Back to messages', exact:true});
    await back.press('Enter');
    await checkMessageReturn(page, 2);
    assert.equal(new URL(page.url()).search, '?before=3');

    await page.goto(inbox + '?before=2&q=visitor&review=needs&organize=1');
    await page.locator('#website-message-1').press('Enter');
    await page.getByText('Only message on this page', {exact:true}).waitFor();
    await page.getByRole('button', {name:'Archive message', exact:true}).press('Enter');
    await page.getByText('This message is outside these results', {exact:true}).waitFor();
    assert.equal(new URL(await back.getAttribute('href'), platformOrigin).hash, '');
    await back.press('Enter');
    const empty = page.getByRole('region', {name:'No older matching messages', exact:true});
    await page.getByRole('link', {name:'Jump to results', exact:true}).press('Enter');
    assert.equal(await page.evaluate(() => document.activeElement.id), 'messages-empty-heading');
    await empty.getByRole('link', {name:'Newest matching messages', exact:true}).press('Enter');
    await page.locator('#website-message-27').waitFor();
    assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), {q:'visitor', review:'needs', organize:'1'});
    assert.equal(await page.getByRole('form',{name:'Organize selected messages'}).count(), 1);
    assert.equal(await page.getByRole('link', {name:'Archive (2)', exact:true}).count(), 1);
    await checkWidth(page);
    const final = await fixture({method:'GET', path:'/services/10/forms', customer:1});
    assert.deepEqual(final.state, seeded.state, 'Archiving keeps all receipts and leaves alert delivery alone.');
    assert.deepEqual(unexpected, []);
});

test('a phone owner reads the next matching website message without losing the filtered queue',{timeout:30000},async t=>{
    const {page,fixture,controls,unexpected}=await environment(t,{width:320,javascript:false});
    const initial=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedInboxDates:true,
        seedAlertAttention:true,seedOneReviewed:true,seedInboxNames:{27:'Queue visitor 27',26:'Queue visitor 26',24:'Queue visitor 24',23:'Queue visitor 23'}});
    const open=await page.goto(inbox+'/26?before=27&q=Queue&review=needs&received_from=2026-12-04&received_through=2026-12-06');
    assert.equal(open.status(),200);
    await page.getByRole('heading',{name:'Message from Queue visitor 26',exact:true}).waitFor();
    const next=page.getByRole('link',{name:'Next older matching message',exact:true});
    const newer=page.getByRole('link',{name:'Previous newer matching message',exact:true});
    assert.equal(await newer.count(),0,'The original page cursor excludes the newer message with ID 27');
    const target=new URL(await next.getAttribute('href'),platformOrigin);
    assert.equal(target.pathname,'/services/10/forms/24','The next result skips unmatched messages');
    assert.equal(target.searchParams.get('before'),'27');
    assert.equal(target.searchParams.get('q'),'Queue');
    assert.equal(target.searchParams.get('review'),'needs');
    assert.equal(target.searchParams.get('received_from'),'2026-12-04');
    assert.equal(target.searchParams.get('received_through'),'2026-12-06');
    assert.ok((await next.boundingBox()).height>=44);
    await next.press('Enter');
    await page.getByRole('heading',{name:'Message from Queue visitor 24',exact:true}).waitFor();
    await next.press('Enter');
    await page.getByRole('heading',{name:'Message from Queue visitor 23',exact:true}).waitFor();
    assert.equal(await next.count(),0,'The filtered queue ends without a dead link');
    const back=new URL(await newer.getAttribute('href'),platformOrigin);
    assert.equal(back.pathname,'/services/10/forms/24');
    assert.equal(back.searchParams.toString(),target.searchParams.toString());
    assert.ok((await newer.boundingBox()).height>=44);
    await newer.press('Enter');
    await page.getByRole('heading',{name:'Message from Queue visitor 24',exact:true}).waitFor();
    await newer.press('Enter');
    await page.getByRole('heading',{name:'Message from Queue visitor 26',exact:true}).waitFor();
    assert.equal(await newer.count(),0);
    await checkWidth(page);
    await page.getByRole('link',{name:'Back to messages',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Website messages',exact:true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'),'Queue');
    for(const suffix of ['?view=archived','?alerts=attention','?review=reviewed','?received_from=2026-12-07','?q[]=bad']) {
        const response=await page.goto(inbox+'/26'+suffix);
        assert.equal(response.status(),suffix.includes('q[]')?422:200);
        assert.equal(await next.count(),0,'No older message matches '+suffix);
        const returnLink=page.getByRole('link',{name:/^Back to (messages|archive)$/});
        assert.equal(new URL(await returnLink.getAttribute('href'),platformOrigin).hash,'','No stale row target for '+suffix);
    }
    controls.customer=2;
    assert.equal((await page.goto(target.href)).status(),404);
    assert.equal(await next.count(),0);
    assert.equal(await newer.count(),0);
    const after=await fixture({method:'GET',path:'/services/10/forms',customer:1});
    assert.deepEqual(after.state,initial.state,'Reading the queue does not review, archive or send');
    assert.deepEqual(unexpected,[]);
});

test('an owner finds the inbox from Overview and keeps the older page after reading a message', { timeout: 30000 }, async t => {
    const { page: owner, fixture, controls, unexpected } = await environment(t, { width: 390, javascript: false });
    const overview = platformOrigin + '/services/10';
    const empty = await owner.goto(overview);
    assert.equal(empty.status(), 200);
    await openMessageNavigation(owner);
    const entry = owner.getByRole('navigation',{name:'Website navigation',exact:true}).getByRole('link', { name: 'Messages', exact: true }).filter({visible:true});
    assert.ok(await entry.evaluate(link => link.getBoundingClientRect().height >= 44));
    await openMessageNavigation(owner);
    await entry.press('Enter');
    await owner.getByRole('heading', { name: 'No messages yet' }).waitFor();
    await owner.locator('.site-module-tools > summary').press('Enter');
    const formEditor = owner.getByRole('link', { name: 'Edit website forms in Builder', exact: true });
    if (!await owner.locator('.site-module-tools').evaluate(el=>el.open)) await owner.locator('.site-module-tools > summary').press('Enter');
    assert.equal(await formEditor.getAttribute('href'), '/services/10/builder');
    assert.ok(await formEditor.evaluate(link => link.getBoundingClientRect().height >= 44));
    const inboxHelp=owner.locator('.site-module-help');
    await inboxHelp.locator('summary').press('Enter');
    assert.match(await owner.getByText('Contact form messages are saved here', { exact: false }).innerText(), /email alert is delayed, turned off, or not sent/);
    await inboxHelp.locator('summary').press('Enter');
    await owner.goto(inbox + '?alerts=attention');
    await owner.getByRole('heading', { name: 'No failed or unconfirmed alerts in this folder' }).waitFor();
    assert.equal(await owner.getByText('Other saved messages are still available.', { exact: true }).count(), 0);
    await owner.getByRole('link', { name: 'Show all messages in this folder', exact: true }).press('Enter');
    await owner.waitForURL(inbox);
    await owner.getByRole('heading', { name: 'No messages yet' }).waitFor();
    await owner.goto(inbox + '?view=archived');
    await owner.getByRole('heading', { name: 'No archived messages' }).waitFor();
    await owner.getByRole('link', { name: 'Return to inbox', exact: true }).press('Enter');
    await owner.waitForURL(inbox);
    await owner.goto(inbox + '?view=archived&before=1');
    await owner.getByRole('heading', { name: 'No older messages' }).waitFor();
    await owner.getByRole('link', { name: 'Newest messages', exact: true }).press('Enter');
    await owner.waitForURL(inbox + '?view=archived');
    await owner.getByRole('link', { name: 'Return to inbox', exact: true }).press('Enter');
    await owner.waitForURL(inbox);
    await checkWidth(owner);
    await owner.getByRole('link', { name: 'Website overview', exact: true }).press('Enter');
    await owner.waitForURL(overview);

    await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, seedInbox: true });
    await owner.reload();
    await owner.getByRole('link', { name: /Sample visitor 27/ }).waitFor();
    assert.equal(await owner.getByText('Archived sample visitor', { exact: true }).count(), 0);
    assert.equal(await owner.getByText('sample-visitor@example.test', { exact: true }).count(), 0);
    await owner.goto(overview + '/builder');
    const builderTools = owner.locator('.builder-tools-panel');
    const builderToolsToggle = builderTools.locator(':scope > summary');
    assert.equal(await builderTools.getAttribute('open'), null);
    await builderToolsToggle.press('Enter');
    assert.notEqual(await builderTools.getAttribute('open'), null);
    assert.equal(await builderToolsToggle.evaluate(el => el === document.activeElement), true);
    await owner.getByRole('link', { name: /Sample visitor 27/ }).waitFor();
    assert.equal(await owner.getByText('Archived sample visitor', { exact: true }).count(), 0);
    await owner.goto(overview);
    await openMessageNavigation(owner);
    await entry.press('Enter');
    await owner.waitForURL(inbox);
    if (!await owner.locator('.site-module-tools').evaluate(el=>el.open)) await owner.locator('.site-module-tools > summary').press('Enter');
    assert.equal(await formEditor.getAttribute('href'), '/services/10/builder');
    assert.ok(await formEditor.evaluate(link => link.getBoundingClientRect().height >= 44));
    const older = owner.getByRole('link', { name: 'Older messages', exact: true });
    const olderPath = await older.getAttribute('href');
    const pagingShortcuts = owner.getByRole('navigation', { name: 'Message page shortcuts', exact: true });
    const browseOlder = pagingShortcuts.getByRole('link', { name: 'Browse older messages', exact: true });
    assert.equal(await browseOlder.getAttribute('href'), olderPath, 'Both controls use the same cursor');
    for (let index = 0; index < 25 && !(await browseOlder.evaluate(link => link === document.activeElement)); index++) {
        await owner.keyboard.press('Tab');
    }
    assert.ok(await browseOlder.evaluate(link => {
        const rect = link.getBoundingClientRect();
        const firstRow = document.querySelector('.message-card');
        return link === document.activeElement && rect.top >= 0 && rect.top < innerHeight && rect.height >= 44
            && getComputedStyle(link).outlineStyle === 'solid'
            && firstRow && Boolean(link.compareDocumentPosition(firstRow) & Node.DOCUMENT_POSITION_FOLLOWING);
    }), 'Older messages shortcut has visible keyboard focus before the first message card');
    await owner.keyboard.press('Enter');
    await owner.waitForURL(platformOrigin + olderPath);
    assert.equal(await pagingShortcuts.getByRole('link', { name: 'Back to newest messages', exact: true }).getAttribute('href'),
        '/services/10/forms');
    const messages = owner.getByRole('list', { name: 'Older messages', exact: true });
    assert.ok(await messages.getByRole('listitem').count() > 0);
    const row = messages.getByRole('link', { name: /Sample visitor 1\b.*Read message/s });
    assert.match(await row.innerText(), /Email alert:/);
    await row.press('Enter');
    await owner.getByRole('heading', { name: 'Message from Sample visitor 1' }).waitFor();
    assert.match(await owner.locator('.message-body').innerText(), /^First message line\nLongMessageWord/);
    assert.equal(await owner.getByText('555-0100', { exact: true }).count(), 1);
    assert.equal(await owner.getByText('sample-visitor@example.test', { exact: true }).count(), 1);
    assert.equal(await owner.getByRole('link', { name: 'Reply by email', exact: true }).getAttribute('href'), 'mailto:sample-visitor%40example.test');
    await checkWidth(owner);

    await owner.setViewportSize({ width: 1440, height: 950 });
    controls.enlargeText = true;
    await owner.reload();
    assert.equal(await owner.locator('.site-workspace').evaluate(element => getComputedStyle(element).fontSize), '32px');
    await checkWidth(owner);
    const back = owner.getByRole('link', { name: 'Back to messages', exact: true });
    for (let index = 0; index < 25 && !(await back.evaluate(link => link === document.activeElement)); index++) {
        await owner.keyboard.press('Tab');
    }
    assert.ok(await back.evaluate(link => link === document.activeElement && link.getBoundingClientRect().height >= 44
        && getComputedStyle(link).outlineStyle === 'solid'));
    await owner.keyboard.press('Enter');
    await owner.waitForURL(platformOrigin + olderPath + '#website-message-1');
    assert.ok(await row.evaluate(link => link === document.activeElement), 'Returned row resumes keyboard focus');
    await owner.getByRole('link', { name: 'Newest messages', exact: true }).press('Enter');
    await owner.waitForURL(inbox);
    await owner.getByRole('link', { name: /^Archive \(\d+\)$/ }).press('Enter');
    await owner.getByRole('link', { name: /Archived sample visitor/ }).waitFor();

    await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, builderEnrolled: false });
    await owner.goto(overview);
    await openMessageNavigation(owner);
    await entry.press('Enter');
    await owner.waitForURL(inbox);
    assert.equal(await owner.getByRole('link', { name: 'Edit website', exact: true }).count(), 0);
    assert.equal(await formEditor.count(), 0, 'A custom website has no Builder forms shortcut');
    controls.customer = 2;
    assert.equal((await owner.goto(inbox + '/1')).status(), 404);
    assert.equal(await owner.getByRole('link', { name: 'Back to my websites' }).getAttribute('href'), '/dashboard');
    assert.equal(await owner.getByText('sample-visitor@example.test', { exact: true }).count(), 0);
    assert.deepEqual(unexpected, []);
});

test('an owner can filter saved messages with failed or unconfirmed alerts without JavaScript', { timeout: 30000 }, async t => {
    const { page, fixture, unexpected } = await environment(t, { width: 390, javascript: false });
    await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, seedInbox: true, seedAlertAttention: true });
    await page.goto(inbox);
    const attention = page.getByRole('link', { name: 'Failed or unconfirmed alerts', exact: true });
    assert.equal(await attention.locator('[aria-hidden=true]').innerText(), '(1)');
    assert.equal(await attention.getAttribute('aria-describedby'), 'message-alert-attention-total');
    assert.equal(await page.locator('#message-alert-attention-total').textContent(), '1 message in this entire folder.');
    await attention.press('Enter');
    await page.waitForURL(inbox + '?alerts=attention');
    await page.getByRole('link', { name: /Sample visitor 27/ }).press('Enter');
    await page.waitForURL(inbox + '/27?alerts=attention');
    await page.getByRole('link', { name: 'Back to messages', exact: true }).press('Enter');
    await page.waitForURL(inbox + '?alerts=attention#website-message-27');
    const returnedCard = page.getByRole('link', { name: /Sample visitor 27/ });
    assert.ok(await returnedCard.evaluate(link => {
        const rect = link.getBoundingClientRect();
        return link === document.activeElement && rect.top >= 0 && rect.top < innerHeight
            && getComputedStyle(link).outlineStyle === 'solid';
    }), 'Matching message has visible keyboard focus on a phone without JavaScript');
    assert.equal(await page.getByText('Sample visitor 26', { exact: true }).count(), 0);
    assert.equal((await page.goto(inbox + '/26?alerts=attention')).status(), 200);
    assert.equal(await page.getByRole('link', { name: 'Back to messages', exact: true }).getAttribute('href'),
        '/services/10/forms?alerts=attention', 'Message excluded by the restored filter has no row fragment');
    await page.getByRole('link', { name: 'Back to messages', exact: true }).press('Enter');
    await page.waitForURL(inbox + '?alerts=attention');
    await page.getByRole('link', { name: /^Archive \(\d+\)$/ }).press('Enter');
    await page.waitForURL(inbox + '?view=archived&alerts=attention');
    await page.getByRole('link', { name: /Archived sample visitor/ }).waitFor();
    assert.equal(await attention.locator('[aria-hidden=true]').innerText(), '(1)');
    const shortcuts = page.getByRole('navigation', { name: 'Message page shortcuts', exact: true });
    assert.equal(await shortcuts.count(), 0, 'A single page has no paging controls');
    await page.goto(inbox + '?view=archived&before=29&alerts=attention');
    await page.getByRole('link', { name: /Archived sample visitor/ }).waitFor();
    const newest = shortcuts.getByRole('link', { name: 'Back to newest messages', exact: true });
    assert.equal(await newest.getAttribute('href'), '/services/10/forms?view=archived&alerts=attention');
    await newest.press('Enter');
    await page.waitForURL(inbox + '?view=archived&alerts=attention');
    await page.getByRole('link', { name: 'All messages', exact: true }).press('Enter');
    await page.waitForURL(inbox + '?view=archived');
    assert.deepEqual(unexpected, []);
});

test('a phone owner broadens alert status from an empty Forms search without losing the search', { timeout: 30000 }, async t => {
    const {page,fixture,unexpected}=await environment(t,{width:390,javascript:false});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedAlertAttention:true});
    await page.goto(inbox+'?q=Sample+visitor+26&alerts=attention');
    const empty=page.getByRole('region',{name:'No matching messages',exact:true});
    await empty.waitFor();
    const include=empty.getByRole('link',{name:'Include any email alert status',exact:true});
    const target=new URL(await include.getAttribute('href'),platformOrigin);
    assert.equal(target.pathname,'/services/10/forms');
    assert.deepEqual(Object.fromEntries(target.searchParams),{q:'Sample visitor 26'});
    await include.focus();
    assert.equal(await include.evaluate(link=>document.activeElement===link),true);
    await Promise.all([page.waitForURL(target.href),page.keyboard.press('Enter')]);
    await page.getByRole('link',{name:/Sample visitor 26/}).waitFor();
    assert.equal(await page.getByRole('searchbox',{name:'Search sender or message',exact:true}).inputValue(),'Sample visitor 26');
    assert.equal(await page.getByRole('link',{name:/Sample visitor 27/}).count(),0);
    assert.deepEqual(unexpected,[]);
});

test('failed email alerts explain the saved message and link to settings without sending on a phone', { timeout: 30000 }, async t => {
    const { page, fixture, controls, redirects, unexpected } = await environment(t, { width: 390, javascript: false });
    const seeded = await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, siteAlerts: true,
        seedInbox: true, seedAlertAttention: true, seedReadOnlyRetryCases: true });
    assert.equal(seeded.state.jobs, 0);
    controls.showTestRetryEligibility = true;
    const suffix = '?view=archived&before=29&alerts=attention';
    await page.goto(inbox + '/28' + suffix);
    await page.getByText('Email alert wasn’t sent', { exact: true }).waitFor();
    await page.getByText(/The visitor’s message is still saved here/).waitFor();
    const retry = page.getByRole('button', { name: 'Try this email alert', exact: true });
    assert.equal(await retry.evaluate(el => el.form.getAttribute('action')), '/services/10/forms/28/retry-email' + suffix);
    const back = page.getByRole('link', { name: 'Back to archive', exact: true });
    assert.equal(await back.getAttribute('href'), '/services/10/forms' + suffix + '#website-message-28');
    const settings = page.getByRole('link', { name: 'Review email alert settings', exact: true });
    for (let i = 0; i < 30 && !(await settings.evaluate(el => el === document.activeElement)); ++i) await page.keyboard.press('Tab');
    assert.ok(await settings.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44
        && getComputedStyle(el).outlineStyle === 'solid'));
    await page.keyboard.press('Enter');
    await page.getByRole('heading', { name: 'Email alerts', exact: true }).waitFor();
    const settingUrl = new URL(page.url());
    assert.equal(settingUrl.search, '?from_message=28', 'Settings navigation should carry only the exact source message');
    await checkWidth(page);
    await page.getByRole('link', { name: 'Back to this message', exact: true }).press('Enter');
    await page.waitForURL(inbox + '/28');
    await page.getByText('Email alert wasn’t sent', { exact: true }).waitFor();

    await page.goto(inbox + '/26?alerts=attention');
    await page.getByText('Email alert wasn’t sent', { exact: true }).waitFor();
    await page.getByText(/This alert has reached its retry limit/).waitFor();
    assert.equal(await retry.count(), 0);
    assert.equal(await settings.getAttribute('href'), '/services/10/forms/email-settings?from_message=26');
    const cappedSupport = await fixture({method:'GET',path:'/services/10/forms/26',customer:1,supportSession:true});
    assert.equal(cappedSupport.status,200);
    assert.doesNotMatch(cappedSupport.body,/reached its retry limit/);
    await page.goto(inbox+'/24');
    await page.getByText(/This alert no longer matches the current email settings/).waitFor();
    assert.equal(await retry.count(),0);
    controls.showTestRetryEligibility=false;
    await page.goto(inbox+'/28');
    await page.getByText(/Email alerts are paused right now/).waitFor();
    assert.equal(await retry.count(),0);
    controls.showTestRetryEligibility=true;
    const privateOwner = await fixture({ method:'GET', path:'/services/10/forms/27', customer:1 });
    assert.match(privateOwner.headers['Cache-Control'], /\bno-store\b/);
    assert.equal(privateOwner.headers['Referrer-Policy'], 'no-referrer');
    await page.goto(inbox + '/27?alerts=attention');
    await page.getByText('Email outcome unknown; do not resend automatically', { exact: true }).waitFor();
    const savedAddress = page.getByText('Address recorded for this alert: fixture@example.test', { exact: true });
    await savedAddress.waitFor();
    assert.equal(await page.getByText('sample-recipient@example.test', { exact: true }).count(), 0,
        'The currently configured recipient does not replace the original address');
    await page.getByText(/doesn’t confirm the alert was sent or delivered/).waitFor();
    await checkWidth(page);
    const support = await fixture({ method:'GET', path:'/services/10/forms/27', customer:1, supportSession:true });
    assert.equal(support.status, 200);
    assert.match(support.body, /Email outcome unknown/);
    assert.doesNotMatch(support.body, /Address recorded for this alert|fixture@example[.]test/);
    const withoutAlert = await fixture({ method:'GET', path:'/services/10/forms/25', customer:1 });
    assert.doesNotMatch(withoutAlert.body, /Address recorded for this alert/);
    assert.equal(await retry.count(), 0);
    assert.equal(await settings.count(), 0);
    await page.getByText(/Automatic retry is off to avoid duplicates/).waitFor();
    controls.customer = 2;
    assert.equal((await page.goto(inbox + '/28' + suffix)).status(), 404);
    assert.equal(await settings.count(), 0);
    assert.equal(await savedAddress.count(), 0);
    const final = await fixture({ method: 'GET', path: '/services/10/forms', customer: 1 });
    assert.doesNotMatch(final.body, /Address recorded for this alert|fixture@example[.]test/);
    assert.deepEqual(final.state, seeded.state);
    assert.deepEqual(final.settings, seeded.settings);
    assert.deepEqual(redirects, []);
    assert.deepEqual(unexpected, []);
});

test('native email settings saves keep only a verified same-site message return link', {timeout:30000}, async t=>{
    const {page,fixture,redirects,unexpected}=await environment(t,{width:320,javascript:false});
    const initial=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true});
    await page.goto(inbox+'/email-settings?from_message=999999');
    assert.equal(await page.getByRole('link',{name:'Back to messages',exact:true}).getAttribute('href'),'/services/10/forms');
    assert.equal(await page.locator('.email-settings-form').getAttribute('action'),'/services/10/forms/email-settings');
    await page.goto(inbox+'/email-settings?from_message=28');
    const back=page.getByRole('link',{name:'Back to this message',exact:true});
    assert.equal(await back.getAttribute('href'),'/services/10/forms/28');
    assert.equal(await page.locator('.email-settings-form').getAttribute('action'),'/services/10/forms/email-settings?from_message=28');
    await page.getByRole('textbox',{name:'Where should email alerts go?'}).fill('only-fixture@example.test');
    await Promise.all([
        page.waitForResponse(response=>response.request().method()==='POST'&&response.url().includes('/forms/email-settings')),
        page.waitForResponse(response=>response.request().method()==='GET'&&response.url()===inbox+'/email-settings?from_message=28'),
        page.getByRole('button',{name:'Save email settings',exact:true}).press('Enter'),
    ]);
    assert.deepEqual(redirects.at(-1),{status:302,path:'/services/10/forms/email-settings?from_message=28'});
    await page.getByRole('heading',{name:'Email alerts',exact:true}).waitFor();
    assert.equal(await page.getByRole('textbox',{name:'Where should email alerts go?'}).inputValue(),'only-fixture@example.test');
    assert.equal(new URL(page.url()).search,'?from_message=28');
    await back.press('Enter');
    await page.waitForURL(inbox+'/28');
    const after=await fixture({method:'GET',path:'/services/10/forms',customer:1});
    assert.equal(after.state.jobs,initial.state.jobs);
    assert.deepEqual(unexpected,[]);
});

test('an owner can archive and restore a saved message by keyboard on a phone without JavaScript', { timeout: 30000 }, async t => {
    const { page, context, fixture, redirects, unexpected } = await environment(t, { width: 390, javascript: false });
    await page.goto(contact);
    assert.equal(await submit(page, 'Archive sample visitor', 'Keep this message available after triage.'), 200);
    const owner = await context.newPage();
    await owner.goto(inbox);
    await owner.getByRole('link', { name: /Archive sample visitor/ }).press('Enter');
    const messageUrl = owner.url();
    const expired = await fixture({ method: 'POST', path: new URL(messageUrl).pathname + '/inbox-status', customer: 1,
        form: { _csrf: 'expired', action: 'archive', revision: '0' } });
    assert.equal(expired.location, new URL(messageUrl).pathname);
    await owner.getByRole('button', { name: 'Archive message', exact: true }).press('Enter');
    await owner.getByText('This message is saved in your archive.', { exact: true }).waitFor();
    assert.equal(await owner.getByRole('link', { name: 'Back to messages', exact: true }).getAttribute('href'),
        '/services/10/forms', 'A message moved out of this folder has no row fragment');
    await checkWidth(owner);
    await owner.getByRole('link', { name: 'Back to messages', exact: true }).press('Enter');
    await owner.getByRole('heading', { name: 'Your inbox is clear' }).waitFor();
    assert.equal(await owner.getByRole('link', {name:'View archived messages'}).getAttribute('href'), '/services/10/forms?view=archived');
    assert.equal(await owner.locator('.site-inbox-welcome').count(), 0);
    await owner.getByRole('link', { name: /^Archive \(\d+\)$/ }).press('Enter');
    await owner.getByRole('heading', { name: 'Archived messages' }).waitFor();
    await owner.getByRole('link', { name: /Archive sample visitor/ }).press('Enter');
    await owner.getByText('Keep this message available after triage.', { exact: true }).waitFor();
    const retry = await fixture({ method: 'POST', path: new URL(messageUrl).pathname + '/retry-email', customer: 1,
        query: { view: 'archived', before: '25' }, form: { _csrf: 'expired' } });
    assert.equal(retry.location, new URL(messageUrl).pathname + '?view=archived&before=25');
    const denied = await fixture({ method: 'POST', path: new URL(messageUrl).pathname + '/inbox-status', customer: 2,
        form: { _csrf: 'fixture-forms-token', action: 'restore', revision: '1' } });
    assert.equal(denied.status, 404);
    await owner.getByRole('button', { name: 'Restore to inbox', exact: true }).press('Enter');
    await owner.getByText('This message is saved in your inbox.', { exact: true }).waitFor();
    const backToArchive = owner.getByRole('link', { name: 'Back to archive', exact: true });
    assert.equal(await backToArchive.getAttribute('href'), '/services/10/forms?view=archived');
    await backToArchive.press('Enter');
    await owner.getByRole('heading', { name: 'No archived messages' }).waitFor();
    await owner.getByRole('link', { name: /^Inbox \(\d+\)$/ }).press('Enter');
    await owner.getByRole('link', { name: /Archive sample visitor/ }).waitFor();
    assert.deepEqual(redirects, [
        { status: 302, path: '/services/10/forms/1' },
        { status: 302, path: '/services/10/forms/1?view=archived' },
    ]);
    assert.deepEqual(denied.state, { messages: 1, events: 1, audits: 1, alerts: ['disabled'], jobs: 0 });
    assert.deepEqual(unexpected, []);
});

test('chosen inbox rows archive and restore together by keyboard with no JavaScript', { timeout: 30000 }, async t => {
    const { page, fixture, redirects, unexpected } = await environment(t, { width: 390, javascript: false });
    await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, seedInbox: true, seedAlertAttention: true });
    await page.goto(inbox + '?q=Sample+visitor');
    assert.equal(await page.getByRole('checkbox').count(), 0);
    const searchShare = await page.locator('#message-search').evaluate(input => input.getBoundingClientRect().width / input.parentElement.getBoundingClientRect().width);
    assert.ok(searchShare > .9, 'the phone search field has a full row for a useful query');
    await page.getByRole('link', { name: 'Organize messages', exact: true }).press('Enter');
    await page.getByRole('link', { name: 'Done organizing', exact: true }).waitFor();
    assert.equal(await page.getByRole('checkbox', { name: /Select all .* on this page/ }).count(), 0,
        'The optional page-selection control stays hidden without JavaScript.');
    const ids = [
        'Select message 27 from Sample visitor 27',
        'Select message 26 from Sample visitor 26',
    ];
    for (const name of ids) {
        const field = page.getByRole('checkbox', { name, exact: true });
        await field.press('Space');
        assert.equal(await field.isChecked(), true);
    }
    await checkWidth(page);
    const foreign = await fixture({ method: 'POST', path: '/services/10/forms/inbox-status', customer: 2,
        form: {_csrf:'fixture-forms-token', action:'archive', selection:['26:0','27:0']} });
    assert.equal(foreign.status, 404);
    const expired = await fixture({ method: 'POST', path: '/services/10/forms/inbox-status', customer: 1,
        form: {_csrf:'expired', action:'archive', selection:['26:0','27:0']} });
    assert.equal(expired.status, 302);
    const expiredLanding = await fixture({ method:'GET', path:'/services/10/forms', customer:1 });
    assert.match(expiredLanding.body, /Select your messages again/);
    await page.getByRole('button', { name: 'Archive selected messages', exact: true }).press('Enter');
    await page.waitForURL(url => url.pathname === '/services/10/forms' && url.searchParams.get('organize') === '1');
    await page.getByText('Success: Moved 2 to the archive.', { exact: true }).waitFor();
    assert.equal(await page.locator('#website-message-26, #website-message-27').count(), 0);
    await page.locator('#website-message-25').waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'), 'Sample visitor');
    await page.getByRole('link', { name: /^Archive \(3\)$/ }).press('Enter');
    for (const name of ids) await page.getByRole('checkbox', { name, exact: true }).press('Space');
    await page.getByRole('button', { name: 'Restore selected to inbox', exact: true }).press('Enter');
    await page.getByText('Success: Restored 2 to the inbox.', { exact: true }).waitFor();
    assert.equal(await page.locator('#website-message-26, #website-message-27').count(), 0);
    await page.locator('#website-message-28').waitFor();
    assert.deepEqual(redirects, [
        {status:302,path:'/services/10/forms?q=Sample+visitor&organize=1'},
        {status:302,path:'/services/10/forms?view=archived&q=Sample+visitor&organize=1'},
    ]);
    const result = await fixture({ method:'GET', path:'/services/10/forms', customer:1 });
    assert.deepEqual(result.state, {messages:28,events:0,audits:0,alerts:['unknown','failed_preflight'],jobs:0});
    assert.deepEqual(unexpected, []);
});

for (const [width, appearance] of [[320, 'dark'], [1200, 'light']]) {
    test(`organize mode selects only the visible message page at ${width}px ${appearance}`, { timeout: 30000 }, async t => {
        const { page, fixture, controls, unexpected } = await environment(t, { width, javascript: true });
        await page.emulateMedia({ colorScheme: appearance });
        if (width === 320) controls.enlargeText = true;
        const seeded = await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, seedInbox: true });
        await page.goto(inbox + '?q=Sample+visitor&organize=1');
        const rows = page.locator('input[name="selection[]"]');
        assert.equal(await rows.count(), 25);
        const selectPage = page.getByRole('checkbox', { name: 'Select all 25 on this page', exact: true });
        await selectPage.waitFor();
        const count = page.locator('#message-selection-count');
        const archive = page.getByRole('button', { name: 'Archive selected messages', exact: true });
        assert.equal(await count.innerText(), '0 of 25 selected on this page.');
        assert.equal(await archive.isDisabled(), true);
        await selectPage.press('Space');
        assert.equal(await rows.evaluateAll(items => items.filter(item => item.checked).length), 25);
        assert.equal(await count.innerText(), '25 of 25 selected on this page.');
        assert.equal(await archive.isDisabled(), false);
        await rows.first().press('Space');
        assert.equal(await selectPage.evaluate(input => input.indeterminate), true);
        assert.equal(await count.innerText(), '24 of 25 selected on this page.');
        await selectPage.press('Space');
        assert.equal(await rows.evaluateAll(items => items.filter(item => item.checked).length), 25);
        await selectPage.press('Space');
        assert.equal(await rows.evaluateAll(items => items.filter(item => item.checked).length), 0);
        assert.equal(await archive.isDisabled(), true);
        await rows.nth(0).press('Space');
        await rows.nth(1).press('Space');
        assert.equal(await count.innerText(), '2 of 25 selected on this page.');
        assert.deepEqual((await fixture({ method: 'GET', path: '/services/10/forms', customer: 1 })).state, seeded.state,
            'Selecting rows never changes saved messages.');
        const applying = width === 1200 ? 25 : 2;
        if (applying === 25) await selectPage.press('Space');
        assert.equal(await count.innerText(), `${applying} of 25 selected on this page.`);
        await checkWidth(page);
        if (process.env.FORMS_POLISH_SCREENSHOTS) {
            mkdirSync(process.env.FORMS_POLISH_SCREENSHOTS, { recursive: true });
            await selectPage.scrollIntoViewIfNeeded();
            await page.screenshot({ path: resolve(process.env.FORMS_POLISH_SCREENSHOTS, `batch-selection-${width}-${appearance}.png`) });
        }
        await page.getByRole('link', { name: 'Go to actions', exact: true }).press('Enter');
        assert.equal(new URL(page.url()).hash, '#message-batch-actions');
        assert.equal(await page.locator('#message-batch-actions').evaluate(element => element === document.activeElement), true);
        await archive.press('Enter');
        await page.getByText(`Success: Moved ${applying} to the archive.`, { exact: true }).waitFor();
        assert.equal(await page.locator('#website-message-26, #website-message-27').count(), 0);
        if (applying === 2) await page.locator('#website-message-25').waitFor();
        else assert.equal(await page.locator('.site-inbox-list .message-card').count(), 2);
        assert.equal(await page.getByRole('button', { name: 'Archive selected messages', exact: true }).isDisabled(), true);
        assert.deepEqual(unexpected, []);
    });
}

test('organize mode marks several saved messages reviewed without moving them or needing JavaScript', { timeout: 30000 }, async t => {
    const { page, fixture, unexpected } = await environment(t, { width: 390, javascript: false });
    await fixture({ method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedAlertAttention:true });
    await page.goto(inbox+'?q=Sample+visitor');
    await page.getByRole('link',{name:'Organize messages',exact:true}).press('Enter');
    const names=['Select message 27 from Sample visitor 27','Select message 26 from Sample visitor 26'];
    for (const name of names) await page.getByRole('checkbox',{name,exact:true}).press('Space');
    await page.getByRole('button',{name:'Mark selected as reviewed',exact:true}).press('Enter');
    await page.getByText('Success: Marked 2 selected messages as reviewed.',{exact:true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'),'Sample visitor');
    assert.equal(new URL(page.url()).searchParams.get('view'),null);
    for (const id of [26,27]) assert.equal(await page.locator('#website-message-'+id+' .site-inbox-review').innerText(),'Reviewed');
    await checkWidth(page);
    for (const name of names) await page.getByRole('checkbox',{name,exact:true}).press('Space');
    await page.getByRole('button',{name:'Mark selected as needing review',exact:true}).press('Enter');
    await page.getByText('Success: Marked 2 selected messages as needing review.',{exact:true}).waitFor();
    for (const id of [26,27]) assert.equal(await page.locator('#website-message-'+id+' .site-inbox-review').innerText(),'Needs review');
    const result=await fixture({method:'GET',path:'/services/10/forms',customer:1});
    assert.deepEqual(result.state,{messages:28,events:0,audits:0,alerts:['unknown','failed_preflight'],jobs:0});
    assert.deepEqual(unexpected,[]);
});

for (const javascript of [false, true]) {
    test('Published form accepts a full multiline message at the displayed limit, scripts ' + javascript, async t => {
        const {page, context, submissions, unexpected} = await environment(t, {width:320, javascript});
        await page.goto(contact);
        const control = page.getByRole('textbox', {name:'Message', exact:true});
        const limit = Number(await control.getAttribute('maxlength'));
        assert.equal(limit, 5000);
        const message = 'é'.repeat(2498) + '\n' + '文'.repeat(1250) + '\n' + '文'.repeat(1250);
        assert.equal(message.length, limit);
        const sent = page.waitForRequest(request => request.method() === 'POST' && request.url().startsWith(platformOrigin + '/forms/submit/'));
        const result = await submit(page, 'Weekend visitor', message);
        const fields = new URLSearchParams((await sent).postData());
        assert.equal(fields.get('message'), message.replaceAll('\n', '\r\n'));
        assert.equal(result, 200);
        assert.equal(submissions.length, 1);
        assert.deepEqual(submissions[0].state, {messages:1, events:1, audits:1, alerts:['disabled'], jobs:0});
        await page.getByText('Saved response', {exact:true}).waitFor();
        const owner = await context.newPage();
        await owner.goto(inbox);
        await owner.getByRole('link', {name:/Weekend visitor.*Read message/}).press('Enter');
        await owner.waitForURL(inbox + '/1');
        assert.equal(await owner.locator('.message-body').textContent(), message);
        await checkWidth(owner);
        assert.deepEqual(unexpected, []);
    });
}

test('desktop keyboard journey saves once, explains validation or uncertainty, and displays the stored message', { timeout: 30000 }, async t => {
    const { page, context, fixture, submissions, controls, unexpected } = await environment(t, { width: 1440, javascript: true });
    const owner = await context.newPage();
    assert.equal((await owner.goto(platformOrigin + '/services/10/builder')).status(), 200);
    await owner.getByRole('link', { name: 'Messages', exact: true }).press('Enter');
    await owner.waitForURL(inbox);
    assert.equal(await owner.getByRole('heading', { name: 'No messages yet' }).count(), 1);
    await page.goto(contact);
    assert.equal(await submit(page, '   ', 'Valid sample message with a missing name.'), 422);
    assert.match(await page.locator('h1').innerText(), /Please check your message/);
    await page.getByText('Needs correction', { exact: true }).waitFor();
    assert.deepEqual(submissions[0].state, { messages: 0, events: 0, audits: 0, alerts: [], jobs: 0 });
    const back = page.getByRole('button', { name: 'Return to the previous page' });
    await page.keyboard.press('Tab');
    assert.equal(await back.evaluate(button => button === document.activeElement), true);
    assert.equal(await back.evaluate(button => button.getBoundingClientRect().height >= 44 && getComputedStyle(button).outlineStyle !== 'none'), true);
    await Promise.all([page.waitForURL(contact), page.keyboard.press('Enter')]);

    const message = 'First sample line\nSecond line <b>shown as text</b>';
    assert.equal(await submit(page, 'Sample sender', message), 200);
    assert.match(await page.locator('h1').innerText(), /Message received/);
    await page.getByText('Saved response', { exact: true }).waitFor();
    assert.match(await page.locator('main').innerText(), /saved for the website owner/);
    assert.match(await page.locator('main').innerText(), /does not confirm an email notification/);
    assert.deepEqual(submissions[1].state, { messages: 1, events: 1, audits: 1, alerts: ['disabled'], jobs: 0 });
    await checkWidth(page);
    const originalViewport = page.viewportSize();
    for (const width of [320, 768, 1200]) {
        await page.setViewportSize({ width, height: 950 });
        await checkWidth(page);
        assert.ok(await page.locator('main').evaluate(el => {
            const rect = el.getBoundingClientRect();
            return rect.left >= 0 && rect.right <= innerWidth;
        }), `Receipt remains within ${width}px viewport`);
    }
    await page.emulateMedia({ colorScheme: 'dark' });
    assert.equal(await page.locator('main').evaluate(el => getComputedStyle(el).color), 'rgb(241, 247, 248)');
    if (process.env.FORMS_RECEIPT_SCREENSHOTS) {
        mkdirSync(process.env.FORMS_RECEIPT_SCREENSHOTS, { recursive: true });
        await page.screenshot({ path: resolve(process.env.FORMS_RECEIPT_SCREENSHOTS, 'receipt-saved-1200-dark.png'), fullPage: true });
    }
    await page.emulateMedia({ colorScheme: 'light' });
    await page.setViewportSize({ width: 320, height: 950 });
    if (process.env.FORMS_RECEIPT_SCREENSHOTS) await page.screenshot({ path: resolve(process.env.FORMS_RECEIPT_SCREENSHOTS, 'receipt-saved-320-light.png'), fullPage: true });
    await page.setViewportSize(originalViewport);
    await Promise.all([page.waitForURL(contact), back.press('Enter')]);

    controls.failAudit = true;
    assert.equal(await submit(page, 'Another sample sender', 'Message that must roll back.'), 503);
    assert.match(await page.locator('h1').innerText(), /could not confirm/);
    await page.getByText('Unconfirmed', { exact: true }).waitFor();
    const uncertainty = await page.locator('main').innerText();
    assert.match(uncertainty, /may have been saved.*before sending it again/s);
    assert.doesNotMatch(uncertainty, /fixture-audit-fault|Message that must roll back/);
    assert.deepEqual(submissions[2].state, submissions[1].state);
    assert.equal(submissions.length, 3);

    await owner.goto(platformOrigin + '/services/10');
    await owner.getByRole('link', { name: 'Messages', exact: true }).press('Enter');
    await owner.waitForURL(inbox);
    await owner.getByRole('link', { name: /Sample sender.*Read message/s }).press('Enter');
    await owner.waitForURL(inbox + '/1');
    assert.equal(await owner.locator('.message-body').innerText(), message);
    assert.equal(await owner.locator('.message-body b').count(), 0);
    assert.equal(await owner.getByRole('link', { name: 'Reply by email', exact: true }).getAttribute('href'), 'mailto:sample-visitor%40example.test');
    assert.match(await owner.locator('main').innerText(), /This does not send an email automatically/);
    assert.equal(await owner.locator('.site-message-delivery').evaluate(el=>el.open),false);
    await owner.locator('.site-message-delivery > summary').press('Enter');
    assert.match(await owner.locator('main').innerText(), /Email notifications were off/);
    await owner.getByText('No alert was sent for this message because email alerts were off when it arrived. This message is still saved here.', { exact: true }).waitFor();
    const setup = owner.getByRole('link', { name: 'Set up email alerts for future messages', exact: true });
    assert.equal(await setup.getAttribute('href'), '/services/10/forms/email-settings?from_message=1');
    assert.equal(await owner.getByRole('button', { name: 'Try this email alert', exact: true }).count(), 0);
    await setup.press('Enter');
    await owner.waitForURL(inbox + '/email-settings?from_message=1');
    await owner.getByRole('heading', { name: 'Email alerts', exact: true }).waitFor();
    await owner.getByRole('link', { name: 'Back to this message', exact: true }).press('Enter');
    await owner.waitForURL(inbox + '/1');
    await owner.getByRole('link', { name: 'Back to messages', exact: true }).press('Enter');
    await owner.waitForURL(inbox + '#website-message-1');
    assert.equal(await owner.getByText('Another sample sender').count(), 0);
    controls.customer = 2;
    assert.equal((await owner.goto(inbox + '/1')).status(), 404);
    assert.equal(await owner.locator('h1').innerText(), 'Messages unavailable');
    assert.equal(await owner.getByText('Sample sender').count(), 0);
    const visitor = await fixture({ method: 'GET', path: '/services/10/forms/1' });
    assert.equal(visitor.status, 302);
    assert.equal(visitor.location, '/login');
    const admin = await fixture({ method: 'GET', path: '/services/10/forms/1', customer: 1, administrator: true });
    assert.equal(admin.status, 302);
    assert.equal(admin.location, '/admin');
    assert.deepEqual(unexpected, []);
});

test('phone-sized no-JavaScript journey submits a message and distinguishes a held email alert', { timeout: 30000 }, async t => {
    const { page, context, fixture, submissions, unexpected } = await environment(t, { width: 390, javascript: false });
    const prepared = await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, siteAlerts: true });
    assert.match(prepared.body, /No messages yet/);
    await page.goto(contact);
    await checkWidth(page);
    const message = 'A sample mobile message\n' + 'longword'.repeat(50);
    assert.equal(await submit(page, 'Phone sample sender', message), 200);
    assert.equal(await page.getByRole('button', { name: 'Return to the previous page' }).isEnabled(), false);
    assert.match(await page.locator('main').innerText(), /Use your browser’s Back button/);
    await checkWidth(page);
    await Promise.all([page.waitForURL(contact), page.goBack()]);
    assert.deepEqual(submissions, [{ status: 200, state: { messages: 1, events: 1, audits: 1, alerts: ['held'], jobs: 0 } }]);

    const owner = await context.newPage();
    await owner.goto(inbox);
    const mainNavigation = owner.getByRole('navigation', { name: 'Main navigation' });
    await owner.emulateMedia({ colorScheme: 'dark' });
    const panelMenu = mainNavigation.locator('[data-panel-menu]');
    assert.equal(await panelMenu.evaluate(menu => menu.open), false);
    await panelMenu.locator('summary').press('Enter');
    const menuItems = await mainNavigation.getByRole('link').evaluateAll(links => links
        .filter(link => ['Dashboard', 'Plans', 'Account'].includes(link.textContent.trim()))
        .map(link => ({ top: link.getBoundingClientRect().top, height: link.getBoundingClientRect().height })));
    assert.equal(menuItems.length, 3);
    assert.equal(new Set(menuItems.map(item => item.top)).size, 1);
    assert.ok(menuItems.every(item => item.height >= 44));
    await panelMenu.locator('summary').press('Enter');
    assert.equal(await panelMenu.evaluate(menu => menu.open), false);
    const messages = owner.getByRole('list', { name: 'Newest messages', exact: true });
    assert.equal(await messages.getByRole('listitem').count(), 1);
    const row = messages.getByRole('link', { name: /Phone sample sender.*Read message/s });
    assert.match(await row.innerText(), /Email alert: Saved; email sending is paused/);
    await row.focus();
    assert.deepEqual(await row.evaluate(el => {
        const [card, label, surface, current] = [el, el.querySelector('span'), el.closest('.site-messages'), document.querySelector('[aria-label="Message folders"] [aria-current]')].map(e => getComputedStyle(e));
        return [card.color,card.backgroundColor,label.color,surface.backgroundColor,current.backgroundColor,card.outlineColor];
    }), ['rgb(255, 155, 168)','rgb(36, 34, 39)','rgb(198, 190, 200)','rgba(0, 0, 0, 0)','rgba(0, 0, 0, 0)','rgb(255, 155, 168)']);
    assert.deepEqual(await owner.locator('[aria-label="Message folders"] [aria-current]').evaluate(el=>[getComputedStyle(el).borderBottomColor,getComputedStyle(el).borderBottomWidth,getComputedStyle(el).fontWeight]),['rgb(255, 155, 168)','2px','700']);
    const siteMenu=owner.getByRole('navigation',{name:'Website navigation'}).locator('summary');
    await siteMenu.focus();
    assert.equal(await siteMenu.evaluate(el=>getComputedStyle(el).outlineColor),'rgb(255, 155, 168)');
    await siteMenu.press('Enter');
    const siteLink=owner.getByRole('navigation',{name:'Website navigation'}).getByRole('link',{name:'Overview',exact:true}).filter({visible:true});
    await siteLink.focus();
    assert.equal(await siteLink.evaluate(el=>getComputedStyle(el).outlineColor),'rgb(255, 155, 168)');
    await row.press('Enter');
    await owner.waitForURL(inbox + '/1');
    assert.equal(await owner.locator('.message-body').innerText(), message);
    assert.match(await owner.locator('main').innerText(), /Saved; email sending is paused/);
    await owner.getByText('This alert was held while sending was paused. You can read the saved message and reply directly if the visitor needs an answer now.', { exact: true }).waitFor();
    assert.equal(await owner.getByRole('link', { name: 'Set up email alerts for future messages', exact: true }).count(), 0);
    assert.deepEqual(await owner.locator('.message-body').evaluate(el => [getComputedStyle(el).color,getComputedStyle(el).backgroundColor,getComputedStyle(el.closest('.site-message-reader')).backgroundColor]), ['rgb(246, 243, 245)','rgba(0, 0, 0, 0)','rgb(36, 34, 39)']);
    await owner.emulateMedia({ colorScheme: 'light' });
    assert.deepEqual(await owner.locator('.message-body').evaluate(el => [getComputedStyle(el).color,getComputedStyle(el).backgroundColor,getComputedStyle(el.closest('.site-message-reader')).backgroundColor]), ['rgb(36, 33, 38)','rgba(0, 0, 0, 0)','rgb(255, 255, 255)']);
    assert.equal(await owner.getByRole('button', { name: 'Try this email alert' }).count(), 0);
    await checkWidth(owner);
    if (process.env.FORMS_TEST_SCREENSHOT) {
        await owner.screenshot({ path: process.env.FORMS_TEST_SCREENSHOT, fullPage: true });
    }
    assert.deepEqual(unexpected, []);
});

test('builder saves form choices and preview stays non-submitting even for a live page', { timeout: 30000 }, async t => {
    const { page, context, fixture, submissions, redirects, unexpected } = await environment(t, { width: 900, javascript: false });
    await page.goto(contact);
    const action = await page.locator('#contact form').getAttribute('action');
    const pageId = new URL(action).pathname.split('/').at(-1);
    const editor = platformOrigin + '/services/10/builder/pages/' + pageId;
    await page.goto(editor);
    const beforeRevision = await page.locator('#builder-editor-form input[name="access_revision"]').inputValue();
    await page.getByLabel('Layout', { exact: true }).selectOption('stacked');
    await page.getByLabel('Phone field', { exact: true }).selectOption('hidden');
    const appearance = page.locator('.builder-secondary');
    const appearanceToggle = appearance.locator(':scope > summary');
    assert.equal(await appearanceToggle.innerText(), 'Search listing and page appearance');
    assert.equal(await appearance.getAttribute('open'), null);
    await appearanceToggle.press('Enter');
    assert.notEqual(await appearance.getAttribute('open'), null);
    assert.equal(await appearanceToggle.evaluate(el => el === document.activeElement), true);
    await page.locator('[name="accent_color"]').fill('#fff4cc');
    const saveDraft = page.locator('#section-form').getByRole('button', { name: 'Save draft', exact: true });
    const [submitted] = await Promise.all([
        page.waitForRequest(request => request.url() === editor && request.method() === 'POST'),
        page.waitForResponse(response => response.url() === editor && response.request().method() === 'GET' && response.ok()),
        saveDraft.press('Enter'),
    ]);
    const fields = new URLSearchParams(submitted.postData() || '');
    assert.equal(fields.get('form_layout'), 'stacked');
    assert.equal(fields.get('form_phone'), 'hidden');
    assert.deepEqual(redirects, [{ status: 302, path: new URL(editor).pathname }]);
    // Confirm persisted server state in a fresh tab: the existing tab can
    // still be replacing its same-URL refresh document, even after the GET response.
    const savedEditor = await context.newPage();
    assert.equal((await savedEditor.goto(editor, { waitUntil: 'load' })).status(), 200);
    const persistedRevision = await savedEditor.locator('#builder-editor-form input[name="access_revision"]').inputValue();
    assert.ok(Number(persistedRevision) > Number(beforeRevision));
    assert.equal(await savedEditor.getByLabel('Layout', { exact: true }).inputValue(), 'stacked');
    assert.equal(await savedEditor.getByLabel('Phone field', { exact: true }).inputValue(), 'hidden');

    await savedEditor.setViewportSize({ width: 320, height: 850 });
    assert.equal((await savedEditor.goto(editor + '/preview')).status(), 200);
    await checkWidth(savedEditor);
    assert.equal(await savedEditor.locator('#contact form').count(), 0);
    assert.equal(await savedEditor.locator('#contact .contact-shell--stacked').count(), 1);
    assert.equal(await savedEditor.locator('#contact input[name="phone"]').count(), 0);
    assert.match(await savedEditor.locator('#contact').innerText(), /Sending is off in preview/);
    const send = savedEditor.getByRole('button', { name: 'Send message', exact: true });
    assert.equal(await send.isEnabled(), false);
    assert.equal(await send.evaluate(button => getComputedStyle(button).color), 'rgb(0, 0, 0)');
    await savedEditor.getByRole('textbox', { name: 'Name', exact: true }).fill('Sample preview name');
    await savedEditor.getByRole('textbox', { name: 'Name', exact: true }).press('Enter');
    assert.equal((await fixture({ method: 'GET', path: '/contact' })).state.messages, 0);
    assert.deepEqual(submissions, []);

    await savedEditor.goto(contact);
    assert.equal(await savedEditor.locator('#contact input[name="phone"]').count(), 1);
    assert.equal(await savedEditor.getByRole('button', { name: 'Send message', exact: true }).isEnabled(), true);
    assert.deepEqual(unexpected, []);
});

for (const width of [390, 1440]) {
    test(`email settings preserve edits through validation conflict and interruption at ${width}px`, { timeout: 60000 }, async t => {
        const { page, context, fixture, controls, unexpected } = await environment(t, { width, javascript: true });
        const path = '/services/10/forms/email-settings';
        const csrf = { _csrf: 'fixture-forms-token', settings_identity: '1:1:10:20' };
        const receiptState = (await fixture({ method: 'GET', path, customer: 1, seedInbox: true })).state;
        await page.goto(platformOrigin + path);
        const recipient = page.getByRole('textbox', { name: 'Where should email alerts go?', exact: true });
        const requested = page.getByRole('checkbox', { name: 'Request email alerts for new messages', exact: true });
        const save = page.getByRole('button', { name: 'Save email settings', exact: true });
        async function keyboard(target) {
            for (let i = 0; i < 35 && !(await target.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
            assert.ok(await target.evaluate(el => el === document.activeElement));
            assert.ok(await target.evaluate(el => el.getBoundingClientRect().height >= 44 && getComputedStyle(el).outlineStyle !== 'none'));
            await page.keyboard.press('Enter');
        }
        async function postSave(expected) {
            const response = page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith(path));
            await keyboard(save); assert.equal((await response).status(), expected);
        }
        async function cancelLeave() {
            const dialog = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'beforeunload'); await d.dismiss(); });
            await keyboard(page.getByRole('link', { name: 'Back to messages', exact: true })); await dialog;
        }
        await requested.check(); await cancelLeave(); assert.equal(await requested.isChecked(), true);
        await recipient.fill('owner@example.test'); await cancelLeave();
        await postSave(200); // Verified303/302 is intercepted as a fresh local GET.
        await page.getByRole('status').filter({ hasText: 'Email alert settings saved.' }).waitFor();
        // Bypass native validation only to exercise the server's malformed-request recovery.
        await page.locator('.email-settings-form').evaluate(form => { form.noValidate = true; });
        await recipient.fill('bad-address'); await postSave(422);
        assert.equal(await recipient.inputValue(), 'bad-address'); assert.equal(await save.isEnabled(), true);
        await recipient.fill('valid@example.test'); await postSave(200);
        await page.getByRole('status').filter({ hasText: 'Email alert settings saved.' }).waitFor();
        await recipient.fill('Keep-this-tab@example.test');
        const before = await fixture({ method: 'POST', path, customer: 1, form: { ...csrf, revision: '2', recipient: 'Saved-elsewhere@example.test', enabled: '1' } });
        assert.equal(before.status, 302); assert.deepEqual(before.state, receiptState);
        await fixture({ method: 'GET', path, customer: 1 }); // Complete the competing tab's redirect and consume its confirmation.
        await postSave(409); await page.getByRole('alert').waitFor();
        assert.equal(await page.getByRole('status').filter({ hasText: 'Email alert settings saved.' }).count(), 0);
        assert.equal(await recipient.inputValue(), 'Keep-this-tab@example.test'); assert.ok(await save.isDisabled());
        const [fresh] = await Promise.all([context.waitForEvent('page'), keyboard(page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await fresh.waitForLoadState('domcontentloaded');
        assert.equal(await fresh.locator('#alert-recipient').inputValue(), 'Saved-elsewhere@example.test'); await fresh.close();
        await cancelLeave(); await checkWidth(page);
        if (process.env.FORMS_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.FORMS_SCREENSHOT_DIR, `email-settings-conflict-${width}.png`), fullPage: true });
        const discard = page.waitForEvent('dialog').then(d => d.accept());
        await keyboard(page.getByRole('link', { name: 'Back to messages', exact: true })); await discard;
        await page.waitForURL(inbox);
        await page.goto(platformOrigin + path);
        controls.failAudit = true;
        await recipient.fill('Keep-after-interruption@example.test'); await postSave(503);
        assert.equal(await recipient.inputValue(), 'Keep-after-interruption@example.test'); assert.ok(await save.isDisabled());
        assert.ok(!(await page.content()).includes('fixture-audit-fault'));
        controls.failAudit = false;
        const [recovery] = await Promise.all([context.waitForEvent('page'), keyboard(page.getByRole('link', { name: 'Open a fresh copy in a new tab' }))]);
        await recovery.waitForLoadState('domcontentloaded');
        assert.equal(await recovery.locator('#alert-recipient').inputValue(), 'Saved-elsewhere@example.test');
        await recovery.locator('#alert-recipient').fill('Recovered@example.test');
        await recovery.getByRole('button', { name: 'Save email settings', exact: true }).press('Enter');
        await recovery.getByRole('status').filter({ hasText: 'Email alert settings saved.' }).waitFor(); await recovery.close();
        assert.equal(await recipient.inputValue(), 'Keep-after-interruption@example.test');
        const final = await fixture({ method: 'GET', path, customer: 1 });
        assert.deepEqual(final.state, receiptState); assert.equal(final.settings[0].recipient, 'Recovered@example.test');
        assert.equal(final.settings[0].revision, 4);
        const foreign = await fixture({ method: 'GET', path, customer: 2 }); assert.equal(foreign.status, 404); assert.deepEqual(foreign.state, receiptState);
        const admin = await fixture({ method: 'GET', path, customer: 1, administrator: true }); assert.equal(admin.location, '/admin');
        assert.deepEqual(unexpected, []);
    });
}

for (const [width, javascript] of [[320, false], [1200, true]]) {
    test(`unbound sender holds alerts and keeps the saved message readable at ${width}px`, async t => {
        const {page, fixture, context, unexpected} = await environment(t, {width, javascript, unbound: true});
        const path = '/services/10/forms/email-settings';
        await page.goto(platformOrigin + path);
        const paused = page.locator('[data-sending-inactive]');
        assert.equal(await paused.isVisible(), true);
        await page.locator('#alert-recipient').fill('owner@example.test');
        await page.locator('#alert-enabled').check();
        await page.getByRole('button', {name:'Save email settings', exact:true}).press('Enter');
        await page.getByRole('status').filter({hasText:'Email alert settings saved.'}).waitFor();
        assert.equal(await paused.isVisible(), true);
        await checkWidth(page);
        const visitor = await context.newPage();
        await visitor.goto(contact);
        assert.equal(await submit(visitor, 'Studio visitor', 'A private message for the owner.'), 200);
        const saved = await fixture({method:'GET', path, customer:1});
        assert.equal(saved.state.messages, 1);
        assert.deepEqual(saved.state.alerts, ['held']);
        assert.equal(saved.state.jobs, 0);
        assert.equal(saved.settings[0].recipient, 'owner@example.test');
        await page.goto(inbox);
        await page.getByRole('link', {name:/Studio visitor/}).press('Enter');
        await page.getByText('A private message for the owner.', {exact:true}).first().waitFor();
        await page.getByText('Saved; email sending is paused', {exact:true}).first().waitFor();
        assert.equal(await page.getByRole('button', {name:'Try this email alert'}).count(), 0);
        await checkWidth(page);
        assert.deepEqual(unexpected, []);
    });
}

test('email settings save without JavaScript while sending stays off', { timeout: 30000 }, async t => {
    const { page, fixture, unexpected } = await environment(t, { width: 390, javascript: false });
    const path = '/services/10/forms/email-settings';
    await fixture({ method: 'GET', path, customer: 1 });
    await page.goto(platformOrigin + path);
    await page.locator('#alert-recipient').fill('no-script@example.test');
    await page.locator('#alert-enabled').check();
    await page.getByRole('button', { name: 'Save email settings', exact: true }).press('Enter');
    await page.getByRole('status').filter({ hasText: 'Email alert settings saved.' }).waitFor();
    const final = await fixture({ method: 'GET', path, customer: 1 });
    assert.equal(final.settings[0].recipient, 'no-script@example.test'); assert.equal(final.state.jobs, 0);
    assert.deepEqual(final.state.alerts, []); await checkWidth(page); assert.deepEqual(unexpected, []);
});

for (const [width,javascript] of [[390,false],[1280,true]]) test('Inbox search preserves folder alert and return context at '+width+'px', {timeout:40000}, async t=>{
    const {page,fixture,controls,unexpected}=await environment(t,{width,javascript});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedAlertAttention:true});
    await page.goto(inbox+'?alerts=attention&q=visitor');
    const search=page.getByRole('searchbox',{name:'Search sender or message',exact:true});
    assert.equal(await search.inputValue(),'visitor');
    await search.fill('visitor');
    await page.getByRole('button',{name:'Search messages',exact:true}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('q')==='visitor'&&url.searchParams.get('alerts')==='attention');
    await page.getByRole('navigation',{name:'Message folders',exact:true}).getByRole('link',{name:/^Archive \(\d+\)$/}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('view')==='archived');
    assert.equal(await search.inputValue(),'visitor');
    await page.getByRole('link',{name:/Archived sample visitor/}).press('Enter');
    const back=page.getByRole('link',{name:'Back to archive',exact:true});
    assert.match(await back.getAttribute('href'),/view=archived.*alerts=attention.*q=visitor/);
    const restore=page.getByRole('button',{name:'Restore to inbox',exact:true});
    assert.match(await restore.evaluate(el=>el.form.getAttribute('action')),/q=visitor/);
    await restore.press('Enter');
    await page.getByRole('button',{name:'Archive message',exact:true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'),'visitor');
    await back.press('Enter');
    await page.getByRole('heading',{name:'No matching messages',exact:true}).waitFor();
    const clear=page.getByRole('link',{name:'Clear search',exact:true});
    assert.match(await clear.getAttribute('href'),/view=archived.*alerts=attention/);
    assert.ok(!(await clear.getAttribute('href')).includes('q='));
    await clear.press('Enter');
    await page.getByRole('navigation',{name:'Message folders',exact:true}).getByRole('link',{name:/^Inbox \(\d+\)$/}).press('Enter');
    await page.getByRole('link',{name:'All messages',exact:true}).press('Enter');
    await search.fill('visitor');await page.getByRole('button',{name:'Search messages',exact:true}).press('Enter');
    await page.getByRole('link',{name:'Older messages',exact:true}).press('Enter');
    assert.equal(new URL(page.url()).searchParams.get('q'),'visitor');
    const cursor=new URL(page.url()).searchParams.get('before');
    assert.ok(cursor);
    await page.locator('.message-card').first().press('Enter');
    const returnTo=page.getByRole('link',{name:'Back to messages',exact:true});
    assert.match(await returnTo.getAttribute('href'),new RegExp('before='+cursor+'.*q=visitor'));
    await returnTo.press('Enter');
    assert.equal(await search.inputValue(),'visitor');
    await checkWidth(page);
    const invalid=await page.goto(inbox+'?q[]=bad');
    assert.equal(invalid.status(),422);
    await page.getByRole('alert').filter({hasText:'Use up to 120 characters'}).waitFor();
    assert.equal(await search.inputValue(),'');
    await search.fill('0');await page.getByRole('button',{name:'Search messages',exact:true}).press('Enter');
    await page.locator('.message-card').first().press('Enter');
    await page.getByRole('button',{name:'Archive message',exact:true}).press('Enter');
    // The old detail URL already has q=0. Wait for the archive redirect to
    // land before changing the synthetic customer or starting another GET.
    await page.getByRole('button',{name:'Restore to inbox',exact:true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'),'0');
    controls.customer=2;
    const foreignInbox=await page.goto(inbox+'?q=visitor');
    assert.ok(foreignInbox,'The cross-customer inbox GET returned a response');
    assert.equal(foreignInbox.status(),404);
    assert.deepEqual(unexpected,[]);
});

test('complete phone search ignores punctuation and keeps archive and ownership scope', {timeout:30000}, async t=>{
    const {page,fixture,controls,unexpected}=await environment(t,{width:320,javascript:false});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,
        seedInboxPhones:{27:'(503) 555-0183',28:'503.555.0183',26:'503-555-0184'}});
    await page.goto(inbox);
    const search=page.getByRole('searchbox',{name:'Search sender or message',exact:true});
    assert.equal(await search.getAttribute('placeholder'),'Name, email, phone, or message');
    assert.equal(await search.getAttribute('aria-describedby'),'message-search-help');
    assert.match(await page.locator('#message-search-help').textContent(),/complete phone numbers/);
    await search.fill('503 555 0183');
    await page.getByRole('button',{name:'Search messages',exact:true}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('q')==='503 555 0183');
    assert.equal(await page.locator('.message-card').count(),1);
    await page.getByRole('link',{name:/Sample visitor 27/}).press('Enter');
    const back=page.getByRole('link',{name:'Back to messages',exact:true});
    assert.equal(new URL(await back.getAttribute('href'),platformOrigin).searchParams.get('q'),'503 555 0183');
    await back.press('Enter');
    await checkMessageReturn(page, 27);
    await page.getByRole('navigation',{name:'Message folders',exact:true}).getByRole('link',{name:/^Archive \(\d+\)$/}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('view')==='archived');
    assert.equal(await search.inputValue(),'503 555 0183');
    assert.equal(await page.getByRole('link',{name:/Archived sample visitor/}).count(),1);
    await checkWidth(page);
    controls.customer=2;
    const denied=await page.goto(inbox+'?q=5035550183');
    assert.equal(denied.status(),404);
    assert.deepEqual(unexpected,[]);
});

for(const [width,javascript] of [[390,false],[1280,true]])test('message source-page browsing retains saved inbox context at '+width+'px',{timeout:30000},async t=>{
    const {page,fixture,controls,unexpected}=await environment(t,{width,javascript});
    const seeded=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedAlertAttention:true});
    await page.goto(inbox+'/27?alerts=attention&q=visitor');
    const samePage=page.getByRole('link',{name:'Messages from this page in this folder',exact:true});
    const target=new URL(await samePage.getAttribute('href'),platformOrigin);
    const source=target.searchParams.get('source_page');
    assert.ok(Number(source)>0);
    assert.equal(target.searchParams.get('q'),'visitor');
    assert.equal(target.searchParams.get('alerts'),'attention');
    assert.equal(target.searchParams.has('before'),false);
    await page.keyboard.press('Tab');await samePage.focus();
    assert.ok((await samePage.boundingBox()).height>=44);
    assert.equal(await samePage.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
    await samePage.press('Enter');await page.waitForURL(target.href);
    await page.getByText('Only messages recorded from the selected website page are shown.',{exact:true}).waitFor();
    const search=page.getByRole('searchbox',{name:'Search sender or message',exact:true});
    await search.fill('visitor');await page.getByRole('button',{name:'Search messages',exact:true}).press('Enter');
    assert.equal(new URL(page.url()).searchParams.get('source_page'),source);
    await page.getByRole('navigation',{name:'Message folders',exact:true}).getByRole('link',{name:/^Archive \(\d+\)$/}).press('Enter');
    await page.getByRole('link',{name:/Archived sample visitor/}).press('Enter');
    await page.getByRole('button',{name:'Restore to inbox',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Archive message',exact:true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('source_page'),source);
    await page.getByRole('link',{name:'Back to archive',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'No matching messages',exact:true}).waitFor();
    const allPages=page.getByRole('link',{name:'Show messages from all pages',exact:true});
    const clear=new URL(await allPages.getAttribute('href'),platformOrigin);
    assert.equal(clear.searchParams.has('source_page'),false);
    assert.equal(clear.searchParams.get('view'),'archived');
    assert.equal(clear.searchParams.get('q'),'visitor');
    await allPages.press('Enter');await page.waitForURL(clear.href);await checkWidth(page);
    assert.equal((await page.goto(inbox+'?source_page[]=oops')).status(),404);
    controls.customer=2;
    assert.equal((await page.goto(target.href)).status(),404);
    assert.deepEqual(unexpected,[]);
    const final=await fixture({method:'GET',path:'/services/10/forms',customer:1});
    assert.equal(final.state.jobs,seeded.state.jobs);
});

for (const [width, javascript, theme] of [[390, false, 'light'], [1440, true, 'dark']]) test(`inbox hierarchy keeps messages and explicit actions ahead of delivery details at ${width}px`, {timeout:30000}, async t => {
    const {page,fixture,unexpected}=await environment(t,{width,javascript});
    await page.emulateMedia({colorScheme:theme});
    const seeded=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedAlertAttention:true});
    await page.goto(inbox+'?alerts=attention');
    const menu=page.getByRole('navigation',{name:'Main navigation',exact:true}).locator('[data-panel-menu]');
    if(width<1024 && await menu.evaluate(el=>el.open)) await menu.locator('summary').press('Enter');
    assert.equal(await page.getByRole('form',{name:'Search website messages',exact:true}).count(),1);
    assert.ok((await page.locator('.site-inbox-toolbar').boundingBox()).height<480,'Folders, filters and search remain one compact toolbar');
    assert.equal(await page.locator('.site-module-help').evaluate(el=>el.open),false,'Reference help does not push saved messages down');
    const rows=page.getByRole('list',{name:'Newest messages',exact:true});
    assert.ok(await rows.getByRole('listitem').count()>0);
    const first=rows.getByRole('link').first();
    assert.ok((await first.boundingBox()).height>=44);
    if(width===390)assert.ok((await first.boundingBox()).y<900,'A saved message is visible in the first phone reading position');
    const firstPath=await first.getAttribute('href');
    if(process.env.FORMS_POLISH_SCREENSHOTS){mkdirSync(process.env.FORMS_POLISH_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.FORMS_POLISH_SCREENSHOTS,`inbox-${width}-${theme}.png`)});}
    await first.press('Enter');await page.waitForURL(platformOrigin+firstPath);
    const reader=page.locator('.site-message-reader'),delivery=page.locator('.site-message-delivery');
    assert.ok((await reader.boundingBox()).y<(await delivery.boundingBox()).y,'The actual message, contacts and reply/archive actions lead the page');
    assert.equal(await reader.locator('.message-body').count(),1);
    assert.equal(await reader.getByRole('link',{name:'Reply by email',exact:true}).count(),1);
    assert.equal(await reader.getByRole('button',{name:'Archive message',exact:true}).count(),1);
    assert.equal(await delivery.evaluate(el=>el.open),true,'An unconfirmed or failed alert exposes its safety guidance');
    assert.equal(await delivery.getByRole('button',{name:'Try this email alert',exact:true}).count(),0,'Viewing an unknown outcome never offers resend');
    await checkWidth(page);
    if(process.env.FORMS_POLISH_SCREENSHOTS)await page.screenshot({path:resolve(process.env.FORMS_POLISH_SCREENSHOTS,`message-${width}-${theme}.png`),fullPage:true});
    const after=await fixture({method:'GET',path:'/services/10/forms',customer:1});
    assert.deepEqual(after.state,seeded.state,'Reading and revealing delivery guidance does not write or send');
    assert.deepEqual(unexpected,[]);
});

test('dashboard opens the real form inbox, and filter recovery preserves archive and alert scope', {timeout:30000}, async t=>{
    const {page,fixture,unexpected,controls}=await environment(t,{width:320,javascript:false});
    await page.emulateMedia({colorScheme:'dark'});
    const website=platformOrigin+'/services/10';
    const seeded=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedAlertAttention:true});
    await page.goto(website);
    const hub=page.getByRole('region',{name:'Manage website content'});
    await hub.getByRole('link',{name:'Form inbox',exact:true}).press('Enter');
    await page.waitForURL(inbox);
    await page.getByRole('heading',{name:'Website messages',exact:true}).waitFor();
    await page.goto(inbox+'?view=archived&alerts=attention&q=not-in-this-fixture');
    const empty=page.getByRole('region',{name:'No matching messages',exact:true});
    const clear=empty.getByRole('link',{name:'Clear message search',exact:true});
    await clear.press('Enter');
    await page.waitForURL(inbox+'?view=archived&alerts=attention');
    assert.equal(await page.getByRole('searchbox',{name:'Search sender or message',exact:true}).inputValue(),'');
    await page.getByRole('link',{name:'Back to website tools',exact:true}).press('Enter');
    await page.waitForURL(website+'#site-content-hub-heading');
    assert.equal(await page.locator(':focus').getAttribute('id'),'site-content-hub-heading');
    controls.enlargeText=true;
    await page.reload();await checkWidth(page);
    assert.deepEqual(unexpected,[]);
    const final=await fixture({method:'GET',path:'/services/10/forms',customer:1});
    assert.equal(final.state.jobs,seeded.state.jobs);
});

test('Forms received-date filter narrows saved results and survives the keyboard-only archive round trip', async t => {
    const { page, fixture, redirects, unexpected } = await environment(t, { width: 390, javascript: false });
    await fixture({ method: 'GET', path: '/services/10/forms', customer: 1, seedInbox: true,
        seedInboxDates: true, seedAlertAttention: true });
    await page.goto(inbox + '?q=visitor&alerts=attention');
    await page.getByText('Filter by received date', { exact: true }).press('Enter');
    await page.getByLabel('Received from', { exact: true }).fill('2026-12-05');
    await page.getByLabel('Received through', { exact: true }).fill('2026-12-05');
    await page.getByRole('button', { name: 'Apply date filter' }).press('Enter');
    await page.waitForURL(url => url.searchParams.get('received_through') === '2026-12-05');
    assert.equal(await page.locator('.message-card').count(), 1);
    await page.locator('#website-message-27').press('Enter');
    await page.getByRole('button', { name: 'Archive message' }).press('Enter');
    await page.getByText('This message is saved in your archive.', { exact:true }).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'), 'visitor');
    assert.equal(new URL(page.url()).searchParams.get('received_from'), '2026-12-05');
    assert.equal(new URL(page.url()).searchParams.get('received_through'), '2026-12-05');
    await page.getByRole('link', { name:'Back to messages', exact:true }).press('Enter');
    await page.getByRole('heading', { name:'No matching messages', exact:true }).waitFor();
    await page.getByRole('link', { name: /Archive \(/ }).press('Enter');
    await page.waitForURL(url => url.searchParams.get('view') === 'archived');
    assert.equal(await page.locator('.message-card').count(), 2);
    const clear = page.getByRole('link', { name:'Clear date filter', exact:true });
    const target = new URL(await clear.getAttribute('href'), platformOrigin);
    assert.equal(target.searchParams.has('received_from'), false);
    assert.equal(target.searchParams.get('view'), 'archived');
    assert.equal(target.searchParams.get('alerts'), 'attention');
    assert.equal(target.searchParams.get('q'), 'visitor');
    const invalid = await page.goto(inbox + '?received_from=2026-12-06&received_through=2026-12-05');
    assert.equal(invalid.status(), 422);
    assert.match(await page.getByRole('alert').innerText(), /Showing this folder without a date filter/);
    const foreign = await fixture({ method:'GET', path:'/services/10/forms', query:{received_through:'2026-12-05'}, customer:2 });
    assert.equal(foreign.status, 404);
    assert.deepEqual(redirects, [{ status:302, path:'/services/10/forms/27?alerts=attention&q=visitor&received_from=2026-12-05&received_through=2026-12-05' }]);
    assert.deepEqual(unexpected, []);
});

test('Forms customer downloads one plain-text message by keyboard without exposing delivery or contact fields', async t => {
    const {page,fixture,unexpected} = await environment(t,{width:390,javascript:false});
    const seed=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedAlertAttention:true});
    await page.goto(inbox+'?view=archived&alerts=attention&q=visitor');
    await page.locator('#website-message-28').press('Enter');
    const link=page.getByRole('link',{name:'Download message text (.txt)',exact:true});
    const current=page.url();
    const downloaded=page.waitForEvent('download');
    await link.press('Enter');
    const file=await downloaded;
    assert.equal(file.suggestedFilename(),'website-message-28.txt');
    assert.equal(page.url(),current);
    const saved=readFileSync(await file.path(),'utf8');
    assert.match(saved,/^Website form message\nPage: Contact\nReceived \(as saved\): \d{4}-\d{2}-\d{2} .+\nFrom: Archived sample visitor\n\nFirst message line\n/);
    assert.doesNotMatch(saved,/sample-visitor@example\.test|fixture@example\.test|555-0100|failed_preflight|<html/i);
    assert.match(await page.getByRole('link',{name:'Back to archive',exact:true}).getAttribute('href'),/view=archived&alerts=attention&q=visitor/);
    const path='/services/10/forms/28/download';
    const own=await fixture({method:'GET',path,customer:1});
    assert.equal(own.status,200);
    assert.equal(own.headers['Content-Type'],'text/plain; charset=UTF-8');
    assert.equal(own.headers['Cache-Control'],'private, no-store');
    assert.equal(own.headers['X-Content-Type-Options'],'nosniff');
    assert.equal(own.body,saved);
    for (const request of [
        {customer:2,path,status:404},
        {customer:1,path:'/services/10/forms/999/download',status:404},
        {customer:null,path,status:302,location:'/login'},
        {customer:1,administrator:true,path,status:302,location:'/admin'},
    ]) {
        const result=await fixture({method:'GET',...request});
        assert.equal(result.status,request.status);
        assert.equal(result.location,request.location??null);
        assert.equal(result.headers['Content-Disposition'],undefined);
        assert.doesNotMatch(result.body,/Archived sample visitor|First message line/);
    }
    assert.deepEqual(own.state,seed.state);
    assert.deepEqual(unexpected,[]);
});

test('saved Forms phone numbers offer a native call link without JavaScript or dial modifiers', async t => {
    const {page,fixture,controls,unexpected} = await environment(t,{width:390,javascript:false});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedInboxPhones:{
        27:'+1 (503) 555-0142', 26:'503-555-0142;ext=9', 25:'*#06#', 24:'',
    }});
    await page.goto(inbox);
    await page.locator('#website-message-27').press('Enter');
    const call = page.getByRole('link',{name:'Call +1 (503) 555-0142',exact:true});
    assert.equal(await call.getAttribute('href'),'tel:+15035550142');
    await call.focus();
    assert.equal(await call.evaluate(link=>document.activeElement===link),true);
    await checkWidth(page);
    for (const [id,display] of [[26,'503-555-0142;ext=9'],[25,'*#06#'],[24,'Not provided'],[23,'555-0100']]) {
        await page.goto(inbox+'/'+id);
        assert.equal(await page.locator('a[href^="tel:"]').count(),0);
        assert.equal(await page.locator('.site-message-meta').getByText(display,{exact:true}).count(),1);
    }
    controls.customer=2;
    assert.equal((await page.goto(inbox+'/27')).status(),404);
    assert.equal(await page.locator('a[href^="tel:"]').count(),0);
    assert.deepEqual(unexpected,[]);
});

test('a phone owner downloads only matching saved messages without JavaScript', { timeout: 30000 }, async t => {
    const { page, fixture, unexpected } = await environment(t, { width: 320, javascript: false });
    await fixture({method:'GET', path:'/services/10/forms', customer:1, seedInbox:true, seedInboxDates:true, seedAlertAttention:true,
        seedInboxNames:{27:'  =Sample Visitor, "quoted"'}});
    const link = inbox + '?alerts=attention&received_from=2026-12-05&received_through=2026-12-05&review=needs';
    assert.equal((await page.goto(link)).status(), 200);
    await page.locator('.site-module-tools > summary').press('Enter');
    const button = page.getByRole('button', {name:'Download matching messages (CSV)'});
    await button.waitFor();
    assert.match(await page.getByText('The file includes private contact details', {exact:false}).innerText(), /100 messages/);
    await checkWidth(page);
    assert.equal(await button.locator('xpath=..').locator('input[name=review]').inputValue(), 'needs');
    const download = page.waitForEvent('download');
    await button.press('Enter');
    const result = await download;
    assert.equal(result.suggestedFilename(), 'website-messages-10.csv');
    const file = readFileSync(await result.path(), 'utf8');
    assert.match(file, /^"Message ID","Received \(as saved\)",Page,Name,Email,Phone,Message\r\n27,/);
    assert.ok(file.includes('\'  =Sample Visitor, ""quoted""'));
    assert.ok(file.includes('sample-visitor@example.test'));
    assert.doesNotMatch(file, /fixture@example\.test|Archived sample visitor|Sample visitor 26|config_revision|recipient/);
    assert.deepEqual(unexpected, []);
});

test('a phone owner returns from a failed Forms CSV to the same older results page', { timeout: 30000 }, async t => {
    const { page, fixture, unexpected } = await environment(t, { width: 320, javascript: false });
    const initial = await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedExportRows:105});
    assert.equal((await page.goto(inbox + '?q=Sample+visitor')).status(), 200);
    await page.getByRole('link', {name:'Older messages',exact:true}).press('Enter');
    await page.waitForURL(url => url.searchParams.has('before'));
    const previous = new URL(page.url());
    const previousHeading = page.getByRole('heading', {name:'Older messages',exact:true});
    await previousHeading.waitFor();
    const results = await page.getByRole('list', {name:'Older messages',exact:true}).getByRole('listitem').allTextContents();
    await page.locator('.site-module-tools > summary').press('Enter');
    const exportButton = page.getByRole('button', {name:'Download matching messages (CSV)'});
    assert.equal(await exportButton.locator('xpath=..').locator('input[name=return_before]').inputValue(),
        previous.searchParams.get('before'));
    const [failed] = await Promise.all([
        page.waitForResponse(response => new URL(response.url()).pathname === '/services/10/forms/export'),
        exportButton.press('Enter'),
    ]);
    assert.equal(failed.status(), 422);
    assert.equal(failed.headers()['content-disposition'], undefined);
    const back = page.getByRole('link', {name:'Return to Website messages'});
    const destination = new URL(await back.getAttribute('href'), previous);
    assert.equal(destination.pathname, previous.pathname);
    assert.deepEqual(Object.fromEntries(destination.searchParams), Object.fromEntries(previous.searchParams));
    await back.press('Enter');
    await previousHeading.waitFor();
    assert.deepEqual(await page.getByRole('list', {name:'Older messages',exact:true}).getByRole('listitem').allTextContents(), results);
    await checkWidth(page);
    assert.deepEqual((await fixture({method:'GET',path:'/services/10/forms',customer:1})).state, initial.state);
    assert.deepEqual(unexpected, []);
});

test('Forms export rejects invalid requests and an oversized selection without changing state', { timeout: 30000 }, async t => {
    const fixture = startFixture(t);
    const path = '/services/10/forms/export';
    const form = {_csrf:'fixture-forms-token',view:'',alerts:'',q:'',source_page:'',received_from:'',received_through:''};
    const initial = await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedExportRows:105,seedOneReviewed:true});
    const post = (customer, options={}) => fixture({method:'POST',path,customer,form,...options});
    const tooMany = await post(1);
    assert.equal(tooMany.status, 422);
    assert.match(tooMany.body, /No messages were downloaded/);
    const malformed = await post(1,{form:{...form,received_from:'not-a-date'}});
    assert.equal(malformed.status, 422);
    const foreign = await post(2);
    assert.equal(foreign.status, 404);
    assert.doesNotMatch(foreign.body, /sample-visitor@example\.test/);
    const missingBodyToken = await post(1,{form:{...form,_csrf:'',return_before:'33'},query:{_csrf:'fixture-forms-token'}});
    assert.equal(missingBodyToken.status, 403);
    assert.doesNotMatch(missingBodyToken.body, /[?&]before=/);
    assert.equal((await post(1,{administrator:true})).location, '/admin');
    const empty = await post(1,{form:{...form,q:'No such saved sample'}});
    assert.equal(empty.status, 422);
    assert.match(empty.body, /no saved messages matching those filters now/);
    assert.match(empty.body, /href="\/services\/10\/forms\?q=No\+such\+saved\+sample"/);
    const malformedReview = await post(1,{form:{...form,review:'typo'}});
    assert.equal(malformedReview.status, 422);
    assert.equal(malformedReview.headers['Content-Disposition'], undefined);
    const reviewed = await post(1,{form:{...form,review:'reviewed'}});
    assert.equal(reviewed.status, 200);
    assert.match(reviewed.body, /^27,/m);
    assert.doesNotMatch(reviewed.body, /^26,/m);
    const noNeedsMatch = await post(1,{form:{...form,q:'Sample visitor 27',review:'needs'}});
    assert.equal(noNeedsMatch.status, 422);
    assert.match(noNeedsMatch.body, /review=needs/);
    const narrowed = await post(1,{form:{...form,view:'archived'}});
    assert.equal(narrowed.status, 200);
    assert.match(narrowed.headers['Cache-Control'], /private, no-store/);
    assert.match(narrowed.body, /Archived sample visitor/);
    assert.doesNotMatch(narrowed.body, /Sample visitor 27/);
    // The cursor is not a CSV filter: the same row above that boundary is still exported.
    const narrowedWithCursor = await post(1,{form:{...form,view:'archived',return_before:'25'}});
    assert.equal(narrowedWithCursor.status, 200);
    assert.equal(narrowedWithCursor.body, narrowed.body);
    assert.deepEqual(narrowedWithCursor.state,initial.state);
    for (const return_before of ['0', '1e2', '999999999999999999999999', ['45']]) {
        const fallback = await post(1,{form:{...form,q:'No such saved sample',return_before}});
        assert.equal(fallback.status, 422);
        assert.doesNotMatch(fallback.body, /[?&]before=/);
        assert.match(fallback.body, /q=No\+such\+saved\+sample/);
        assert.deepEqual(fallback.state,initial.state);
    }
    for (const reply of [tooMany, malformed, foreign, missingBodyToken, empty, malformedReview, noNeedsMatch, narrowed]) {
        assert.deepEqual(reply.state, initial.state);
        if (reply !== narrowed) assert.equal(reply.headers['Content-Disposition'], undefined);
    }
});

test('a Forms owner reviews a message and resets it without archiving, sending or losing filter context',{timeout:30000},async t=>{
    const {page,fixture,context}=await environment(t,{width:390,javascript:false});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true});
    const reviewWrites=[];
    await context.route(url=>url.origin===platformOrigin&&url.pathname.startsWith('/services/10/forms/')&&url.pathname.endsWith('/review-status'),async route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(request.method(),'POST');
        const result=await fixture({method:'POST',path:url.pathname,customer:1,queryString:url.search.slice(1),
            form:Object.fromEntries(new URLSearchParams(request.postData()||''))});
        assert.equal(result.status,302);
        reviewWrites.push(result.state);
        const destination=new URL(result.location,url);
        assert.equal(destination.origin,platformOrigin);
        return route.fulfill({status:200,contentType:'text/html; charset=utf-8',
            headers:{refresh:'0; url='+destination.href,'cache-control':'no-store'},body:''});
    });
    await page.goto(inbox+'?q=Sample+visitor');
    const reviewFilter=page.getByRole('navigation',{name:'Review status filter',exact:true});
    const needs=reviewFilter.getByRole('link',{name:'Needs review',exact:true});
    assert.equal(await needs.getAttribute('aria-describedby'),'message-review-needs-total');
    assert.match(await page.locator('#message-review-needs-total').textContent(),/before search, page, or date filters/);
    assert.match(await page.locator('#message-review-scope').textContent(),/entire folder/);
    await needs.press('Enter');
    await page.waitForURL(u=>u.searchParams.get('review')==='needs');
    await page.getByRole('link',{name:/Sample visitor 27/}).press('Enter');
    await page.getByRole('heading',{name:'Message from Sample visitor 27',exact:true}).waitFor();
    assert.equal(reviewWrites.length,0);
    const stale=await context.newPage();
    await stale.goto(page.url());
    await page.getByRole('button',{name:'Mark as reviewed',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Mark as needing review',exact:true}).waitFor();
    await stale.getByRole('button',{name:'Mark as reviewed',exact:true}).press('Enter');
    await stale.getByText(/This message changed in another tab/).waitFor();
    await stale.close();
    const back=page.getByRole('link',{name:'Back to messages',exact:true});
    const target=new URL(await back.getAttribute('href'),platformOrigin);
    assert.equal(target.searchParams.get('review'),'needs');
    assert.equal(target.searchParams.get('q'),'Sample visitor');
    assert.equal(target.hash,'');
    await back.press('Enter');
    await page.getByRole('heading',{name:'Website messages',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:/Sample visitor 27/}).count(),0);
    await page.getByRole('navigation',{name:'Review status filter',exact:true}).getByRole('link',{name:'Reviewed',exact:true}).press('Enter');
    await page.getByRole('link',{name:/Sample visitor 27/}).press('Enter');
    await page.getByRole('button',{name:'Mark as needing review',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Mark as reviewed',exact:true}).waitFor();
    assert.equal(reviewWrites.length,3);
    assert.deepEqual(reviewWrites[0],reviewWrites[1]);
    assert.deepEqual(reviewWrites[0],reviewWrites[2]);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('a saved Forms message with no alert record does not imply it was never sent', async t => {
    const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
    const base={method:'GET',path:'/services/10/forms',customer:1};
    await fixture({...base,siteAlerts:true,seedInbox:true,seedAlertAttention:true});
    await page.goto(inbox);
    await page.getByRole('link',{name:/Sample visitor 26/}).press('Enter');
    await page.waitForURL(inbox+'/26');
    const status=page.locator('.site-message-delivery');
    await status.locator('summary').press('Enter');
    await status.getByText('No email status recorded',{exact:true}).waitFor();
    await status.getByText(/The visitor’s message is saved here. There’s no saved record that tells us whether an email alert was sent/).waitFor({timeout:4000});
    await status.getByText(/If you expected an alert, check the receiving inbox. You can still reply to the visitor directly/).waitFor();
    assert.equal(await status.getByText(/sample-recipient@example[.]test/).count(),0);
    assert.equal(await status.getByRole('button',{name:'Try this email alert'}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Reply by email',exact:true}).count(),1);
    await page.getByRole('link',{name:'Back to messages',exact:true}).press('Enter');
    await page.waitForURL(inbox+'#website-message-26');
    assert.equal(await page.getByRole('link',{name:'Failed or unconfirmed alerts',exact:true}).locator('[aria-hidden=true]').innerText(),'(1)');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(unexpected,[]);
});

test('a long-unconfirmed Forms alert appears for review without a resend at 320px', async t => {
    const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
    const input={method:'GET',path:'/services/10/forms',customer:1};
    await fixture({...input,seedInbox:true,seedInterruptedAlert:true});
    await page.goto(inbox);
    const attention=page.getByRole('link',{name:'Failed or unconfirmed alerts',exact:true});
    assert.equal(await attention.locator('[aria-hidden=true]').innerText(),'(1)');
    await attention.press('Enter');
    await page.waitForURL(inbox+'?alerts=attention');
    assert.equal(await page.getByRole('link',{name:/Sample visitor 26/}).count(),0);
    await page.getByRole('link',{name:/Sample visitor 27/}).press('Enter');
    await page.waitForURL(inbox+'/27?alerts=attention');
    await page.getByText(/started at least 15 minutes ago/).waitFor();
    assert.equal(await page.getByRole('button',{name:'Try this email alert'}).count(),0);
    await page.getByRole('link',{name:'Back to messages',exact:true}).press('Enter');
    await page.waitForURL(inbox+'?alerts=attention#website-message-27');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(unexpected,[]);
});

test('a stopped queued Forms alert opens the saved visitor message without a resend at 320px', async t => {
    const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedStoppedAlert:true});
    await page.goto(inbox);
    const attention=page.getByRole('link',{name:'Failed or unconfirmed alerts',exact:true});
    assert.equal(await attention.locator('[aria-hidden=true]').innerText(),'(1)');
    await attention.press('Enter');
    await page.waitForURL(inbox+'?alerts=attention');
    await page.getByRole('link',{name:/Sample visitor 27/}).press('Enter');
    await page.waitForURL(inbox+'/27?alerts=attention');
    await page.getByText(/The task for this alert stopped/).waitFor();
    assert.equal(await page.getByRole('button',{name:'Try this email alert'}).count(),0);
    assert.doesNotMatch(await page.locator('body').innerText(), /fixture-private-stopped-alert/);
    await page.getByRole('link',{name:'Back to messages',exact:true}).press('Enter');
    await page.waitForURL(inbox+'?alerts=attention#website-message-27');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(unexpected,[]);
});

test('a delayed unstarted Forms alert opens the saved visitor message without a resend at 320px', async t => {
    const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedDelayedAlert:true});
    await page.goto(inbox);
    const attention=page.getByRole('link',{name:'Failed or unconfirmed alerts',exact:true});
    assert.equal(await attention.locator('[aria-hidden=true]').innerText(),'(1)');
    await attention.press('Enter');
    await page.waitForURL(inbox+'?alerts=attention');
    await page.getByRole('link',{name:/Sample visitor 27/}).press('Enter');
    await page.waitForURL(inbox+'/27?alerts=attention');
    await page.getByText(/Sending has not started in the saved record/).waitFor();
    assert.equal(await page.getByRole('button',{name:'Try this email alert'}).count(),0);
    assert.doesNotMatch(await page.locator('body').innerText(), /fixture-private-delayed-alert/);
    await page.getByRole('link',{name:'Back to messages',exact:true}).press('Enter');
    await page.waitForURL(inbox+'?alerts=attention#website-message-27');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(unexpected,[]);
});

test('an overdue unclaimed Forms alert opens the saved visitor message without a resend at 320px', async t => {
    const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
    await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedWaitingAlert:true});
    await page.goto(inbox);
    const attention=page.getByRole('link',{name:'Failed or unconfirmed alerts',exact:true});
    assert.equal(await attention.locator('[aria-hidden=true]').innerText(),'(1)');
    await attention.press('Enter');
    await page.waitForURL(inbox+'?alerts=attention');
    await page.getByRole('link',{name:/Sample visitor 27/}).press('Enter');
    await page.waitForURL(inbox+'/27?alerts=attention');
    await page.getByText(/This alert has been ready to send for at least 15 minutes/).waitFor();
    assert.equal(await page.getByRole('button',{name:'Try this email alert'}).count(),0);
    assert.doesNotMatch(await page.locator('body').innerText(), /2000-01-01/);
    await page.getByRole('link',{name:'Back to messages',exact:true}).press('Enter');
    await page.waitForURL(inbox+'?alerts=attention#website-message-27');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(unexpected,[]);
});

test('the native owner Forms list keeps messages and filtered search URLs private', async t => {
    const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
    const initial=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedOneReviewed:true});
    const privateHtml = async (suffix,status=200) => {
        const response=await page.goto(inbox+suffix);
        assert.equal(response.status(),status);
        const cache=await response.headerValue('cache-control');
        for (const directive of ['private','no-store','max-age=0']) assert.ok(cache?.split(',').map(value=>value.trim()).includes(directive));
        assert.equal(await response.headerValue('referrer-policy'),'no-referrer');
    };
    await privateHtml('');
    await page.getByRole('heading',{name:'Website messages',exact:true}).waitFor();
    await privateHtml('?review=reviewed&q=Sample+visitor');
    assert.equal(await page.getByText('Sample visitor 27',{exact:true}).isVisible(),true);
    assert.equal(await page.getByText('Sample visitor 26',{exact:true}).count(),0);
    await privateHtml('?view=archived&alerts=attention&review=reviewed&q=not-present-in-fixture');
    const clear=page.getByRole('link',{name:'Clear review filter',exact:true});
    const clearUrl=new URL(await clear.getAttribute('href'),platformOrigin);
    assert.deepEqual(Object.fromEntries(clearUrl.searchParams),{view:'archived',alerts:'attention',q:'not-present-in-fixture'});
    await clear.press('Enter');
    await page.waitForURL(clearUrl.href);
    await privateHtml('?review=invalid',422);
    assert.equal(await page.getByText(/Choose a valid review filter/).isVisible(),true);
    await privateHtml('/27?review=reviewed');
    const csv=await fixture({method:'POST',path:'/services/10/forms/export',customer:1,form:{_csrf:'fixture-forms-token',view:'',alerts:'',q:'',source_page:'',received_from:'',received_through:'',review:'reviewed'}});
    assert.equal(csv.status,200);
    assert.equal(csv.headers['Referrer-Policy'],'no-referrer');
    assert.match(csv.headers['Cache-Control'],/\bno-store\b/);
    assert.deepEqual(csv.state,initial.state,'List/detail reads and existing export do not write or enqueue any email.');
    assert.deepEqual(unexpected,[]);
});

test('one keyboard action clears all inbox filters and the page cursor without leaving the archive', {timeout:30000}, async t => {
    const { page, fixture, unexpected } = await environment(t, { width: 320, javascript: false });
    const seeded = await fixture({ method:'GET', path:'/services/10/forms', customer:1,
        seedInbox:true, seedInboxDates:true, seedAlertAttention:true });
    await page.goto(inbox + '?view=archived&alerts=attention&review=reviewed&q=NoMatch&source_page=999&received_from=2026-12-05&received_through=2026-12-05&before=27&organize=1');
    const empty = page.getByRole('region', {name:'No older matching messages', exact:true});
    const reset = empty.getByRole('link', {name:'Clear all filters', exact:true});
    assert.ok((await reset.boundingBox()).height >= 44);
    await reset.press('Enter');
    await page.waitForURL(inbox + '?view=archived&organize=1');
    const archive = page.getByRole('list', {name:'Archived messages', exact:true});
    assert.equal(await archive.locator('.message-card').count(), 1);
    assert.match(await archive.innerText(), /Archived sample visitor/);
    assert.equal(await page.getByRole('link', {name:'Clear all filters', exact:true}).count(), 0);
    assert.equal(await page.getByRole('form', {name:'Organize selected messages'}).count(), 1);

    await page.goto(inbox + '?view=archived&review=needs&q=Archived');
    const toolbarReset = page.getByRole('link', {name:'Clear all filters', exact:true});
    assert.equal(await toolbarReset.count(), 1);
    await toolbarReset.press('Enter');
    await page.waitForURL(inbox + '?view=archived');
    await checkWidth(page);
    const final = await fixture({method:'GET', path:'/services/10/forms', customer:1});
    assert.deepEqual(final.state, seeded.state);
    assert.deepEqual(unexpected, []);
});


test('public Forms never accepts contact details from a URL and receipts are not cached', {timeout:30000}, async t => {
    const {page, fixture, submissions, unexpected} = await environment(t, {width:390,javascript:true});
    await page.goto(contact);
    const form = page.locator('form').filter({has:page.getByRole('button',{name:'Send message',exact:true})});
    const action = new URL(await form.getAttribute('action'), platformOrigin);
    const query = new URLSearchParams({name:'Fixture URL Name',email:'url-only@example.test',phone:'555-0198',message:'Fixture URL message',contact_extra:'query-not-body'});
    const rejected = await fixture({method:'POST',path:action.pathname,queryString:String(query),form:{}});
    assert.equal(rejected.status,422);
    assert.equal(rejected.state.messages,0);
    assert.doesNotMatch(rejected.body,/Fixture URL|url-only|555-0198/);
    for (const [key,value] of [['Cache-Control','private, no-store'],['Referrer-Policy','no-referrer'],['X-Robots-Tag','noindex, nofollow']]) assert.equal(rejected.headers[key],value);
    await form.evaluate((node,url)=>{node.action=url;node.querySelector('[name="contact_extra"]').disabled=true;},action.href+'?'+String(query));
    const reply = page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===action.pathname);
    assert.equal(await submit(page,'Browser sender','Browser body message'),200);
    const received=await reply;
    assert.equal(received.headers()['cache-control'],'private, no-store');
    assert.equal(received.headers()['referrer-policy'],'no-referrer');
    assert.equal(received.headers()['x-robots-tag'],'noindex, nofollow');
    assert.equal(submissions[0].state.messages,1);
    const owner = await fixture({method:'GET',path:'/services/10/forms/1',customer:1});
    assert.match(owner.body,/Browser body message/);
    assert.doesNotMatch(owner.body,/Fixture URL|url-only|555-0198/);
    assert.deepEqual(unexpected,[]);
});

test('Retention preview groups the same total into two readable columns and shows explicit zeros',{timeout:30000},async t=>{
    const {page,fixture,unexpected}=await environment(t,{width:1440,javascript:false});
    const seeded=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedInboxDates:true,seedAlertAttention:true});
    await page.emulateMedia({colorScheme:'dark'});
    await page.goto(inbox+'/retention-preview?before=2026-12-06');
    const counts=page.getByRole('region',{name:'Saved messages before 2026-12-06'});
    const folders=counts.getByRole('region',{name:'Where older messages are saved'});
    const alerts=counts.getByRole('region',{name:'Email alert status'});
    const [first,second]=await Promise.all([folders.boundingBox(),alerts.boundingBox()]);
    assert.ok(first.x<second.x&&Math.abs(first.y-second.y)<=1&&Math.abs(first.width-second.width)<=2);
    const contrast=await counts.evaluate(root=>{
        const rgb=s=>{const n=s.match(/[\d.]+/g).map(Number);return [n[0],n[1],n[2],n[3]??1];};
        const blend=(a,b)=>a.slice(0,3).map((n,i)=>n*a[3]+b[i]*(1-a[3]));
        const bg=el=>{if(!el)return [255,255,255];const c=rgb(getComputedStyle(el).backgroundColor);return c[3]===1?c.slice(0,3):blend(c,bg(el.parentElement));};
        const luminance=c=>{const a=c.map(x=>x/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return a[0]*.2126+a[1]*.7152+a[2]*.0722;};
        return [...root.querySelectorAll('h2,h3,h4,dt,dd,p')].map(el=>{const b=bg(el),x=luminance(b),y=luminance(blend(rgb(getComputedStyle(el).color),b));return {text:el.textContent,ratio:(Math.max(x,y)+.05)/(Math.min(x,y)+.05)};});
    });
    for(const value of contrast)assert.ok(value.ratio>=4.5,JSON.stringify(value));
    await checkWidth(page);
    await page.goto(inbox+'/retention-preview?before=2026-11-01');
    const empty=page.getByRole('region',{name:'Saved messages before 2026-11-01'});
    assert.deepEqual(await empty.locator('dd').allTextContents(),['0','0','0','0','0','0','0']);
    assert.equal(await empty.getByRole('link',{name:/View older/}).count(),0);
    assert.deepEqual((await fixture({method:'GET',path:'/services/10/forms/retention-preview',customer:1,queryString:'before=2026-11-01'})).state,seeded.state);
    assert.deepEqual(unexpected,[]);
});

for(const [width,scale,theme,javascript] of [[320,'200%','dark',false],[390,'200%','light',true],[320,'100%','light',false],[390,'100%','dark',true],[1200,'100%','dark',true]])test('Public form receipt keeps status headings legible at '+width+'px '+scale,{timeout:30000},async t=>{
 const {page,submissions,controls,unexpected}=await environment(t,{width,javascript});
 await page.emulateMedia({colorScheme:theme});
 const states=[
  {name:'   ',message:'A disposable test message missing its name.',code:422,title:'Please check your message',label:'Needs correction',count:0},
  {name:'Synthetic sender',message:'A disposable saved test message.',code:200,title:'Message received',label:'Saved response',count:1},
  {name:'Synthetic second sender',message:'A disposable rollback test message.',code:503,title:null,label:'Unconfirmed',count:1}
 ];
 for(const expected of states){
  await page.goto(contact);
  controls.failAudit=expected.code===503;
  assert.equal(await submit(page,expected.name,expected.message),expected.code);
  await page.evaluate(scale=>document.documentElement.style.fontSize=scale,scale);
  // The receipt uses only system fonts. With scripting disabled in Firefox
  // the page's FontFaceSet promise can stay pending even after layout.
  await page.locator('main h1').waitFor();
  assert.equal(await page.evaluate(() => document.fonts.status), 'loaded');
  const heading=page.locator('main h1'),label=page.locator('.eyebrow');
  if(expected.title)assert.equal(await heading.textContent(),expected.title);
  else assert.match(await heading.textContent(),/could not confirm/i);
  assert.equal(await label.textContent(),expected.label);
  assert.equal(submissions.at(-1).state.messages,expected.count);
  assert.equal(submissions.at(-1).state.events,expected.count);
  assert.equal(submissions.at(-1).state.audits,expected.count);
  if(expected.code===200)assert.match(await page.locator('main').innerText(),/does not confirm an email notification/);
  if(expected.code===503)assert.match(await page.locator('main').innerText(),/may have been saved.*before sending it again/s);
  const measured=await heading.evaluate(el=>{
   const node=el.firstChild,words=[...node.textContent.matchAll(/\S+/g)];
   const card=el.closest('main').getBoundingClientRect(),symbol=el.closest('.receipt-head').querySelector('.receipt-symbol').getBoundingClientRect(),head=el.parentElement.getBoundingClientRect();
   return {font:getComputedStyle(el).fontSize,headingWidth:el.clientWidth,cardLeft:card.left,cardRight:card.right,symbolRight:symbol.right,symbolBottom:symbol.bottom,headLeft:head.left,headTop:head.top,words:words.map(word=>{
    const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
    return {word:word[0],rects:Array.from(range.getClientRects()).map(r=>({left:r.left,right:r.right,top:r.top,width:r.width}))};
   })};
  });
  if(scale==='200%'){
   assert.equal(measured.font,'56px','enlarged heading font is not reduced');
   assert.equal(await page.locator('body').evaluate(el => getComputedStyle(el).fontSize), '36px');
   assert.ok(measured.headTop>=measured.symbolBottom,'icon stacks above the enlarged heading');
  }else{
   // WebKit serializes the same single-precision size as 43.200001px.
   assert.match(measured.font, /^\d+(?:\.\d+)?px$/);
   assert.equal(Math.fround(parseFloat(measured.font)), Math.fround(width === 1200 ? 43.2 : 28));
   assert.ok(measured.headLeft>=measured.symbolRight,'normal-size heading remains alongside the icon');
  }
  for(const word of measured.words){
   assert.equal(word.rects.length,1,'Do not fragment ordinary heading words: '+JSON.stringify(measured));
   for(const rect of word.rects)assert.ok(rect.width>0&&rect.left>=measured.cardLeft&&rect.right<=measured.cardRight,'Heading is contained: '+JSON.stringify(measured));
  }
  await checkWidth(page);
  const back=page.getByRole('button',{name:'Return to the previous page'});
  assert.equal(await back.isEnabled(),javascript);
  assert.ok(await back.evaluate(el=>{const box=el.getBoundingClientRect(),card=el.closest('main').getBoundingClientRect();return box.height>=44&&box.left>=card.left&&box.right<=card.right;}));
  assert.doesNotMatch(await page.locator('main').innerText(),/Synthetic sender|Synthetic second sender|A disposable .*test message/);
 }
 assert.equal(submissions.length,3);assert.deepEqual(unexpected,[]);
});

for (const colorScheme of ['light','dark']) test('Native retention preview keeps exact counts and readable controls ('+colorScheme+')', {timeout:120000}, async t=>{
 for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
  const {page,fixture,controls,unexpected}=await environment(t,{width,javascript:false,colorScheme});
  const seeded=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedInboxDates:true,seedAlertAttention:true});
  controls.enlargeText=scale===2;
  for(const [stage,query] of [['fresh',''],['counted','?before=2026-12-06'],['empty','?before=2026-11-01'],['invalid','?before=2099-12-06']]){
   assert.equal((await page.goto(inbox+'/retention-preview'+query)).status(),stage==='invalid'?422:200);
   assert.equal(await page.getByRole('heading',{name:'Preview older messages',exact:true}).count(),1);
   assert.equal(await page.locator('.site-workspace form[method=post]').count(),0);
   if(stage==='empty'){
    assert.deepEqual(await page.locator('.site-workspace dd').allTextContents(),['0','0','0','0','0','0','0']);
    assert.equal(await page.getByRole('link',{name:'View older inbox messages',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'View older archived messages',exact:true}).count(),0);
   }
   if(stage==='invalid'){
    assert.match(await page.locator('.site-workspace [role=alert]').innerText(),/Choose a valid cutoff date/);
    assert.equal(await page.locator('#retention-counts').count(),0);
   }
   if(stage==='counted')assert.deepEqual(await page.locator('.site-workspace dd').allTextContents(),['27','26','1','1','26','26','0']);
   const data=await page.locator('.site-workspace').evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const p=node.parentElement;if(!p?.getClientRects().length||p.closest('[hidden],script,style,option,.visually-hidden'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      const edge=(p.closest('h1,h2,h3,h4,dt,dd,.card,button,a,.alert')||root).getBoundingClientRect();
      if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||r.left<0||r.right>innerWidth))words.push([m[0],p.tagName,p.className,Math.round(p.getBoundingClientRect().width),parseFloat(getComputedStyle(p).fontSize),Math.round(edge.width)]);
     }
    }
    for(const el of root.querySelectorAll('input:not([type=hidden]),select,button,a')){
     const r=el.getBoundingClientRect(),edge=(el.closest('.card')||root).getBoundingClientRect();
     if(r.width&&(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1))outside.push([el.id||el.className,Math.round(r.width),Math.round(edge.width)]);
    }
    return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth};
   });
   assert.deepEqual(data,{words:[],outside:[],overflow:0},JSON.stringify({stage,width,scale,colorScheme}));
   const observed=await fixture({method:'GET',path:'/services/10/forms/retention-preview',customer:1,queryString:query.slice(1)});
   assert.deepEqual(observed.state,seeded.state);
  }
  await page.locator('#retention-before').fill('2026-12-06');
  const button=page.getByRole('button',{name:'Preview message counts',exact:true});
  await button.focus();
  assert.equal(await button.evaluate(el=>el===document.activeElement),true);
  await Promise.all([page.waitForURL(inbox+'/retention-preview?before=2026-12-06'),page.keyboard.press('Enter')]);
  assert.deepEqual(await page.locator('.site-workspace dd').allTextContents(),['27','26','1','1','26','26','0']);
  assert.equal(await page.getByRole('link',{name:'View older archived messages',exact:true}).getAttribute('href'),'/services/10/forms?view=archived&received_through=2026-12-05');
  assert.deepEqual((await fixture({method:'GET',path:'/services/10/forms/retention-preview',queryString:'before=2026-12-06',customer:1})).state,seeded.state);
  assert.equal((await fixture({method:'GET',path:'/services/10/forms/retention-preview',queryString:'before=2026-12-06',customer:2})).status,404);
  assert.deepEqual(unexpected,[]);
 }
});

for(const theme of ['light','dark'])test('Owner retention preview keeps exact grouped counts and ordinary words readable at enlarged text '+theme,{timeout:30000},async t=>{
 const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
 const seeded=await fixture({method:'GET',path:'/services/10/forms',customer:1,seedInbox:true,seedInboxDates:true,seedAlertAttention:true});
 const failures=[],posts=[];page.on('request',r=>{if(r.method()==='POST')posts.push(r.url());});
 await page.emulateMedia({colorScheme:theme});
 const audit=async state=>{
  for(const [width,scale] of [[320,200],[390,200],[768,200],[1440,200],[320,100],[390,100],[1440,100]]){
   await page.setViewportSize({width,height:950});await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await page.locator('.site-messages').evaluate(root=>{
    const outer=root.getBoundingClientRect(),words=[],controls=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent||!parent.getClientRects().length||parent.closest('[hidden],script,style,.visually-hidden,option,.site-navigation')||parent.closest('details:not([open])')&&!parent.closest('summary'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push({word:m[0],tag:parent.tagName});
     }
    }
    for(const el of root.querySelectorAll('a,button,input:not([type=hidden]),select,summary')){
     if(!el.getClientRects().length||el.closest('.site-navigation')||el.closest('details:not([open])')&&!el.closest('summary'))continue;
     const r=el.getBoundingClientRect();if(r.left<outer.left-1||r.right>outer.right+1||r.right>innerWidth+1)controls.push({text:el.innerText||el.id,left:r.left,right:r.right});
    }
    const heading=root.querySelector('h1'),header=root.querySelector('header'),child=header.firstElementChild.getBoundingClientRect(),back=header.querySelector('a').getBoundingClientRect();
    const folder=root.querySelector('[aria-labelledby="retention-folder-counts"]')?.getBoundingClientRect(),alert=root.querySelector('[aria-labelledby="retention-alert-counts"]')?.getBoundingClientRect();
    return{contentWidth:outer.width,words,controls,pageOverflow:document.documentElement.scrollWidth-innerWidth,
      headingFont:parseFloat(getComputedStyle(heading).fontSize),cardPadding:parseFloat(getComputedStyle(root.querySelector('.card-body')).paddingInlineStart),
      stacked:back.top>=child.bottom-1,headerTextWidth:child.width,
      groupsSideBySide:folder&&alert&&folder.x<alert.x&&Math.abs(folder.y-alert.y)<1};
   });
   if(report.words.length||report.controls.length||report.pageOverflow>1)failures.push({state,width,scale,...report});
   assert.ok(Math.abs(report.headingFont-(scale===200?52.8:width===1440?36:26.4))<.1,'Heading font stays unchanged');
   const expectedStack=width===320||scale===200&&width<=768;
   assert.equal(report.stacked,expectedStack,'Header wraps only when the title needs the space');
   if(!expectedStack){const originalWidth=scale===200?382.375:width===390?124.203125:910.203125;assert.ok(Math.abs(report.headerTextWidth-originalWidth)<1,'Existing side-by-side header width stays unchanged');}
   if(scale===100||width!==320)assert.ok(Math.abs(report.cardPadding-(scale===200?(width<768?35.2:44.8):width===1440?22.4:17.6))<.1,'Ordinary count card gutters unchanged');
   if(state!=='cutoff')assert.equal(report.groupsSideBySide,width===1440,'Two count groups retain their normal layout');
  }
 };
 await page.goto(inbox);
 await page.locator('summary[aria-label="Message tools"]').press('Enter');
 await page.getByRole('link',{name:'Preview older messages',exact:true}).press('Enter');
 await page.waitForURL(inbox+'/retention-preview');
 await audit('cutoff');
 const date=page.getByLabel('Count messages received before',{exact:true});
 await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await date.fill('2026-12-06');
 await Promise.all([page.waitForURL(inbox+'/retention-preview?before=2026-12-06'),page.getByRole('button',{name:'Preview message counts',exact:true}).press('Enter')]);
 const counts=page.getByRole('region',{name:'Saved messages before 2026-12-06'});
 await counts.waitFor();
 assert.deepEqual(await counts.locator('dd').allTextContents(),['27','26','1','1','26','26','0']);
 assert.match(await counts.innerText(),/Two views of the same older messages/);
 assert.doesNotMatch(await counts.innerText(),/Sample visitor|sample-visitor|555-0100|LongMessageWord/);
 assert.equal(await counts.getByRole('link',{name:'View older archived messages'}).getAttribute('href'),'/services/10/forms?view=archived&received_through=2026-12-05');
 await audit('counts');
 await date.fill('2026-11-01');
 await Promise.all([page.waitForURL(inbox+'/retention-preview?before=2026-11-01'),page.getByRole('button',{name:'Preview message counts',exact:true}).press('Enter')]);
 const zero=page.getByRole('region',{name:'Saved messages before 2026-11-01'});
 await zero.waitFor();assert.deepEqual(await zero.locator('dd').allTextContents(),['0','0','0','0','0','0','0']);
 assert.equal(await zero.getByRole('link',{name:/View older/}).count(),0);
 await audit('zero');
 assert.match(await page.locator('main').innerText(),/Nothing is deleted/);
 assert.deepEqual((await fixture({method:'GET',path:'/services/10/forms/retention-preview',customer:1,queryString:'before=2026-11-01'})).state,seeded.state);
 assert.deepEqual(posts,[]);assert.deepEqual(unexpected,[]);
 assert.deepEqual(failures,[]);
});
