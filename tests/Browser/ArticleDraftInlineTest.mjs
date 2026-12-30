import { submitAtSaveDeadline } from './save-deadline-clock.mjs';
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, existsSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL, fileURLToPath } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin = 'https://draft.example.test', path = '/services/10/articles/1';
const publicRoot = fileURLToPath(new URL('../../public', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS); let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });
async function environment(t, { width = 390, theme = 'light', javascript = true, fetch = true, asset = true, blocks = true, deferEnhancement = false, textEncoder = true, clock = false, intercept } = {}) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./article-inline-fixture.php', import.meta.url))]);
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
    if (!textEncoder) await context.addInitScript(() => { window.TextEncoder = undefined; });
    let documents = 0; const posts = [], responses = [], errors = [];
    let releaseEnhancement; const enhancementGate = new Promise(resolve => releaseEnhancement = resolve);
    t.after(() => releaseEnhancement());
    t.after(async () => {
        await context.close(); await pending; child.stdin.end(); assert.equal((await completed)[0], 0, stderr); assert.deepEqual(errors, []);
    });
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
        if (url.origin !== origin) return route.abort(); // No external requests or provider effects.
        if (url.pathname === '/assets/article-draft.js' && !asset) return route.abort();
        if (url.pathname === '/assets/article-draft.js' && deferEnhancement) await enhancementGate;
        if (url.pathname === '/assets/block-studio.js' && !blocks) return route.abort();
        if (url.pathname.startsWith('/assets/')) {
            const file = resolve(publicRoot, '.' + url.pathname); assert.ok(file.startsWith(publicRoot + '/assets/') && existsSync(file), file);
            return route.fulfill({ contentType: file.endsWith('.js') ? 'text/javascript' : file.endsWith('.css') ? 'text/css' : file.endsWith('.svg') ? 'image/svg+xml' : 'image/webp', body: readFileSync(file) });
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        const form = Object.fromEntries(new URLSearchParams(req.postData() || ''));
        if (req.method() === 'POST') posts.push(form);
        else if (req.isNavigationRequest() && url.pathname === path) ++documents;
        const r = await fixture({ method: req.method(), path: url.pathname, form, headers: { HTTP_ACCEPT: req.headers().accept || '' } }); responses.push(r);
        assert.deepEqual(r.state.published, initial.state.published, 'Draft saves never alter published file bytes');
        assert.deepEqual(r.state.plans,initial.state.plans,'Saving never changes a publication plan');
        assert.equal(JSON.stringify(r.state.session).includes('Inline authored article'), false);
        if (req.method() === 'POST' && intercept) return intercept(route, r, form, posts.length);
        // Follow the real controller's Location using the same deterministic
        // synthetic navigation transport as the existing settings fixtures.
        if (r.headers.Location) return route.fulfill({ status: 200, headers: { refresh: '0; url=' + new URL(r.headers.Location, url).href }, body: '' });
        return deliver(route, r);
    });
    const page = await context.newPage(); page.setDefaultTimeout(5000); page.on('pageerror', error => errors.push(error.message));
    if (clock) await page.clock.install();
    await page.goto(origin + path, { waitUntil: deferEnhancement ? 'commit' : 'load' });
    return { page, context, fixture, posts, responses, releaseEnhancement, documents: () => documents };
}
const deliver = (route, result) => route.fulfill({ status: result.status, headers: result.headers, body: result.body });
const form = page => page.locator('form[data-article-draft]');
const save = page => page.getByRole('button',{name:'Save draft',exact:true}).click();
const title = page => page.getByRole('textbox',{name:'Article title',exact:true});
const version = page => page.locator('[name=revision]');
const waitIdle = page => page.waitForFunction(() => document.querySelector('form[data-article-draft]').getAttribute('aria-busy') === 'false');
const waitPaused = page => page.locator('form[data-save-paused=true]').waitFor();
for (const width of [390,1440]) for (const theme of ['light','dark']) test(`Article saves and previews a private draft in place at ${width}px ${theme}`,async t => {
    const {page,posts,responses,documents} = await environment(t,{width,theme});
    assert.equal(await page.locator('.article-implicit-save').evaluate(button => {
        const bounds = button.getBoundingClientRect();
        return bounds.width <= 1 && bounds.height <= 1 && getComputedStyle(button).clipPath !== 'none';
    }),true,'The implicit Enter submit is visually hidden; the explicit Save draft action stays visible.');
    const token = await page.evaluate(() => window.articleDocumentToken = crypto.randomUUID());
    await title(page).fill('Inline saved article'); await page.getByLabel('Your article',{exact:true}).fill('Inline authored article');
    await save(page); await waitIdle(page);
    assert.equal(documents(),1); assert.equal(await page.evaluate(() => window.articleDocumentToken),token);
    assert.equal(posts.length,1); assert.equal(await version(page).inputValue(),'2');
    assert.equal(responses.at(-1).state.content.body,'Inline authored article');
    assert.match(await page.locator('#article-save-status').textContent(),/Draft saved.*not published/);
    assert.equal(await page.locator('[data-article-recovery]').isVisible(),false);
    assert.equal(await page.locator('[data-article-loaded-guidance]').isVisible(),true);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true);
    const button = page.getByRole('button',{name:'Save draft',exact:true}); await button.focus(); await page.keyboard.press('Tab'); await page.keyboard.press('Shift+Tab');
    assert.equal(await button.evaluate(el=>el===document.activeElement),true);
    assert.ok((await button.boundingBox()).height>=44); assert.notEqual(await button.evaluate(el => getComputedStyle(el).outlineStyle),'none');
    if (process.env.ARTICLE_DRAFT_SCREENSHOTS) { mkdirSync(process.env.ARTICLE_DRAFT_SCREENSHOTS,{recursive:true}); await page.screenshot({path:resolve(process.env.ARTICLE_DRAFT_SCREENSHOTS,`article-${width}-${theme}.png`),fullPage:true}); }
    const popup = page.waitForEvent('popup'); await page.getByRole('link',{name:'Preview saved draft (new tab)',exact:true}).click();
    const preview = await popup; await preview.waitForLoadState(); assert.equal(await preview.evaluate(() => window.opener),null);
    assert.ok((await preview.locator('body').textContent()).includes('Inline authored article'));
});
test('Article canonical values update only unchanged submitted fields and retain newer body and media edits',async t => {
    let release; const gate = new Promise(resolve => release=resolve); t.after(() => release());
    const {page,posts,responses} = await environment(t,{intercept:async(route,r,_,count) => {if(count===1)await gate;return deliver(route,r);}});
    await title(page).fill('  Canonical title  '); await page.getByText('Web address and search appearance',{exact:true}).click();
    await page.getByLabel('Article web address',{exact:true}).fill('');
    await page.getByLabel('Your article',{exact:true}).fill('  Submitted body  ');
    await save(page); await page.waitForFunction(() => document.querySelector('form[data-article-draft]').getAttribute('aria-busy')==='true');
    await page.getByLabel('Your article',{exact:true}).fill('Newer local body');
    await page.getByText('Photo and article details',{exact:true}).click();
    await page.getByLabel('Photo from this website',{exact:true}).selectOption('1');
    await form(page).evaluate(el => el.requestSubmit()); assert.equal(posts.length,1); release(); await waitIdle(page);
    assert.equal(await title(page).inputValue(),'Canonical title'); assert.equal(await page.getByLabel('Article web address',{exact:true}).inputValue(),'canonical-title');
    assert.equal(await page.getByLabel('Your article',{exact:true}).inputValue(),'Newer local body');
    assert.equal(await page.getByLabel('Photo from this website',{exact:true}).inputValue(),'1');
    assert.equal(await form(page).getAttribute('data-unsaved'),'true'); assert.match(await page.locator('[data-article-message]').textContent(),/newer edits are still unsaved/);
    assert.equal(responses.at(-1).state.content.body,'Submitted body'); assert.equal(responses.at(-1).state.content.asset_id,null);
    await save(page); await waitIdle(page); assert.equal(posts.length,2); assert.equal(responses.at(-1).state.content.body,'Newer local body');
    assert.equal(responses.at(-1).state.content.asset_id,1); assert.equal(await form(page).getAttribute('data-unsaved'),'false');
});
test('Article detects edits made before its deferred asset arrives from native defaults',async t => {
    const {page,releaseEnhancement} = await environment(t,{deferEnhancement:true});
    await title(page).fill('Early article typing'); releaseEnhancement();
    await page.waitForFunction(() => document.querySelector('form[data-article-draft]').dataset.inlineActive === 'true');
    assert.equal(await form(page).getAttribute('data-unsaved'),'true');
    assert.match(await page.locator('#article-save-status').textContent(),/unsaved changes/);
    const prompt=page.waitForEvent('dialog'); const leave=page.reload(); const dialog=await prompt;
    assert.equal(dialog.type(),'beforeunload'); await dialog.dismiss(); await leave.catch(()=>{});
    assert.equal(await title(page).inputValue(),'Early article typing');
});
test('Article validation keeps text and help then accepts an explicit correction',async t => {
    const {page,responses,posts} = await environment(t);
    await page.getByText('Web address and search appearance',{exact:true}).click(); await page.getByLabel('Article web address',{exact:true}).fill('../invalid');
    await title(page).fill('Retained validation draft'); await save(page); await waitIdle(page);
    assert.equal(responses.at(-1).status,422); assert.equal(await version(page).inputValue(),'1');
    assert.equal(await title(page).inputValue(),'Retained validation draft');
    assert.ok((await page.getByLabel('Article web address',{exact:true}).getAttribute('aria-describedby')).split(/\s+/).includes('slug-help'));
    await page.getByLabel('Article web address',{exact:true}).fill('corrected'); await save(page); await waitIdle(page); assert.equal(posts.length,2);
    assert.equal(await form(page).getAttribute('data-unsaved'),'false');
});
test('Article byte limits prevent oversized Unicode submission while retaining it for correction',async t=>{
    const {page,posts}=await environment(t);
    const body=page.getByLabel('Your article',{exact:true});await body.fill('é'.repeat(25001));await save(page);
    assert.equal(posts.length,0);assert.equal((await body.inputValue()).length,25001);assert.equal(await version(page).inputValue(),'1');
    assert.equal(await body.evaluate(el=>el.validity.customError),true);
    assert.match(await page.locator('[data-article-text-size=body]').textContent(),/50,002 of 50,000 bytes.*2 bytes over/);
    assert.equal(await body.evaluate(el=>el===document.activeElement),true);
    await body.fill('Corrected short body');await save(page);await waitIdle(page);assert.equal(posts.length,1);assert.equal(await form(page).getAttribute('data-unsaved'),'false');
});
test('Article expired CSRF keeps entries and pauses the old tab',async t=>{
    const {page,responses,posts}=await environment(t);await form(page).locator('[name=_csrf]').evaluate(el=>el.value='expired');
    await title(page).fill('Retained expired-session article');await save(page);await waitPaused(page);
    assert.equal(responses.at(-1).status,419);assert.equal(await version(page).inputValue(),'1');assert.equal(posts.length,1);
});
test('Article keeps topic previews bound to the saved topic and reflows enlarged phone text',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark'});await page.addStyleTag({content:'html{font-size:200%}'});
    await page.getByText('Photo and article details',{exact:true}).click();await page.getByLabel('Topic (optional)',{exact:true}).fill('Coast & Garden');
    await save(page);await waitIdle(page);const topic=page.locator('[data-article-topic-preview]');
    assert.equal(await topic.getAttribute('href'),'/services/10/builder/blog-layout/preview?topic=Coast%20%26%20Garden');
    await page.getByLabel('Topic (optional)',{exact:true}).fill('Newer unsaved topic');
    assert.equal(await topic.getAttribute('href'),'/services/10/builder/blog-layout/preview?topic=Coast%20%26%20Garden');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    await page.getByLabel('Topic (optional)',{exact:true}).fill('');await save(page);await waitIdle(page);assert.equal(await topic.isVisible(),false);
});
test('Article conflict keeps the original revision and opens a fresh saved copy without an opener',async t => {
    const {page,fixture,posts} = await environment(t); await fixture({control:'peer'});
    await title(page).fill('My conflicting draft'); await save(page); await waitPaused(page);
    assert.equal(await version(page).inputValue(),'1'); assert.equal(await title(page).inputValue(),'My conflicting draft');
    await form(page).evaluate(el => el.requestSubmit()); assert.equal(posts.length,1);
    const popup=page.waitForEvent('popup'); await page.locator('[data-article-recovery]').click(); const fresh=await popup; await fresh.waitForLoadState();
    assert.equal(await title(fresh).inputValue(),'Peer saved article'); assert.equal(await fresh.evaluate(() => window.opener),null);
    await title(fresh).fill('Compared and reapplied'); await save(fresh); await waitIdle(fresh); assert.equal(await version(fresh).inputValue(),'3');
    assert.equal(await version(page).inputValue(),'1'); assert.equal(await title(page).inputValue(),'My conflicting draft');
});
for (const control of ['signed-out','admin','other-customer','revoked','moved','fail-audit']) test(`Article pauses after ${control} while keeping authored text`,async t => {
    const {page,fixture,posts,responses} = await environment(t); await fixture({control});
    await title(page).fill('Keep this authored article'); await save(page); await waitPaused(page);
    assert.ok([401,403,404,503].includes(responses.at(-1).status)); assert.equal(await version(page).inputValue(),'1');
    assert.equal(await title(page).inputValue(),'Keep this authored article'); assert.equal(posts.length,1);
    assert.equal((await page.locator('body').textContent()).includes('PRIVATE-DB-DETAIL'),false);
});
for (const field of ['request_id','identity','service_id','article_id','previous_revision','revision','values']) test(`Article rejects an unbound ${field} receipt`,async t => {
    const {page,posts} = await environment(t,{intercept:(route,r) => {
        const body=JSON.parse(r.body); if(field==='request_id'||field==='identity')body[field]='wrong';else body.receipt[field]=field==='values'?{}:'0';
        return route.fulfill({status:r.status,headers:r.headers,body:JSON.stringify(body)});
    }});
    await title(page).fill('Unconfirmed receipt draft'); await save(page); await waitPaused(page);
    assert.equal(await version(page).inputValue(),'1'); assert.equal(await title(page).inputValue(),'Unconfirmed receipt draft');
    await form(page).evaluate(el=>el.requestSubmit()); assert.equal(posts.length,1);
});
for (const reply of ['html','invalid-json','network']) test(`Article retains a possibly committed draft after ${reply}`,async t => {
    const {page,posts,responses} = await environment(t,{intercept:(route,r)=>reply==='network'?route.abort():route.fulfill({status:200,contentType:reply==='html'?'text/html':'application/json',body:reply==='html'?'<p>Unknown</p>':'{broken'})});
    await title(page).fill('Possibly committed article'); await save(page); await waitPaused(page);
    assert.equal(responses.at(-1).state.content.title,'Possibly committed article'); assert.equal(await version(page).inputValue(),'1');assert.equal(posts.length,1);
});
test('Article aborts at its actual timeout without replaying a possibly committed save',{timeout:20000},async t => {
    let release, reached;
    const gate = new Promise(resolve => release = resolve);
    const entered = new Promise(resolve => reached = resolve);
    t.after(() => release());
    const {page,posts} = await environment(t,{clock:true,intercept:async(route,r)=>{reached();await gate;try{await deliver(route,r);}catch{}}});
    await title(page).fill('Timed out article');
    await submitAtSaveDeadline(page, page.getByRole('button',{name:'Save draft',exact:true}), entered, 'form[data-save-paused=true]');
    assert.equal(await version(page).inputValue(),'1');assert.equal(await title(page).inputValue(),'Timed out article');assert.equal(posts.length,1);release();
});
test('Article history restoration ignores a late response and keeps restored edits paused',async t => {
    let release;const gate=new Promise(resolve=>release=resolve);t.after(()=>release());
    const {page,posts} = await environment(t,{intercept:async(route,r)=>{await gate;try{await deliver(route,r);}catch{}}});
    await title(page).fill('Submitted before history'); await save(page);
    await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
    await title(page).fill('Restored newer typing');release();await waitPaused(page);
    assert.equal(await version(page).inputValue(),'1');assert.equal(await title(page).inputValue(),'Restored newer typing');assert.equal(posts.length,1);
});
for (const options of [{javascript:false},{fetch:false},{asset:false}]) test(`Article native save remains available with ${JSON.stringify(options)}`,async t => {
    const {page,posts,responses,documents} = await environment(t,options);
    assert.equal(await page.locator('[data-article-discard]').isVisible(),false);
    await title(page).fill('Native saved article');await save(page);
    await page.locator('form[data-article-draft][data-unsaved=false] [name=title][value="Native saved article"]').waitFor();
    assert.equal(posts.length,1);assert.ok(documents()>=2);assert.equal(responses.find(r=>r.status===302)?.headers.Location,path);
});

for (const width of [390,1440]) test(`Article discards only confirmed unsaved edits after explicit confirmation at ${width}px`,async t => {
    const {page,posts,documents} = await environment(t,{width});
    const discard=page.getByRole('button',{name:'Discard unsaved edits',exact:true});
    assert.equal(await discard.isDisabled(),true);
    await title(page).fill('Unsaved local title');
    await page.getByLabel('Your article',{exact:true}).fill('Unsaved local body');
    assert.equal(await discard.isEnabled(),true);
    assert.ok((await discard.boundingBox()).height>=44);
    await discard.focus();
    assert.notEqual(await discard.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
    page.once('dialog',async dialog=>{assert.equal(dialog.type(),'confirm');await dialog.dismiss();});
    await discard.press('Enter');
    assert.equal(await title(page).inputValue(),'Unsaved local title');
    assert.equal(posts.length,0);
    page.once('dialog',async dialog=>{assert.match(dialog.message(),/last saved values confirmed in this tab/);await dialog.accept();});
    await discard.press('Enter');
    assert.equal(await title(page).inputValue(),'Saved article');
    assert.equal(await page.getByLabel('Your article',{exact:true}).inputValue(),'Saved article body');
    assert.equal(await version(page).inputValue(),'1');
    assert.equal(await form(page).getAttribute('data-unsaved'),'false');
    assert.equal(await discard.isDisabled(),true);
    assert.equal(posts.length,0);assert.equal(documents(),1);
    assert.match(await page.locator('[data-article-message]').textContent(),/Nothing was saved/);
    assert.equal(await title(page).evaluate(el=>el===document.activeElement),true);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});
for (const width of [390,1440]) test(`Article discard follows the latest acknowledged receipt without resetting revision at ${width}px`,async t=>{
    let release;const gate=new Promise(resolve=>release=resolve);t.after(()=>release());
    const {page,posts,responses}=await environment(t,{width,intercept:async(route,r,_,count)=>{if(count===1)await gate;return deliver(route,r);}});
    const discard=page.locator('[data-article-discard]');
    await title(page).fill('  Saved new title  ');
    await page.getByLabel('Your article',{exact:true}).fill('  Submitted body  ');
    await page.getByText('Photo and article details',{exact:true}).click();
    await page.getByLabel('Photo from this website',{exact:true}).selectOption('1');
    await page.getByLabel('Topic (optional)',{exact:true}).fill('Saved topic');
    const csrf=await form(page).locator('[name=_csrf]').inputValue();
    await save(page);await page.waitForFunction(()=>document.querySelector('form[data-article-draft]').getAttribute('aria-busy')==='true');
    assert.equal(await discard.isDisabled(),true);
    await page.getByLabel('Your article',{exact:true}).fill('Newer unsaved body');
    await discard.dispatchEvent('click');assert.equal(await page.getByLabel('Your article',{exact:true}).inputValue(),'Newer unsaved body');
    release();await waitIdle(page);
    const receipt=JSON.parse(responses.at(-1).body).receipt;
    assert.equal(await discard.isEnabled(),true);
    await title(page).fill('Newer unsaved title');
    await page.getByLabel('Photo from this website',{exact:true}).selectOption('');
    await page.getByLabel('Topic (optional)',{exact:true}).fill('Newer unsaved topic');
    page.once('dialog',dialog=>dialog.accept());await discard.click();
    for(const [field,value]of Object.entries(receipt.values)) assert.equal(await form(page).locator(`[name=${field}]`).inputValue(),value,field);
    assert.equal(await version(page).inputValue(),'2');
    assert.equal(await form(page).locator('[name=_csrf]').inputValue(),csrf);
    assert.equal(posts.length,1);
    assert.equal(await page.locator('[data-article-topic-preview]').getAttribute('href'),'/services/10/builder/blog-layout/preview?topic=Saved%20topic');
    await title(page).fill('Next explicit save');await save(page);await waitIdle(page);
    assert.equal(posts.length,2);assert.equal(await version(page).inputValue(),'3');
    assert.equal(responses.at(-1).state.content.body,'Submitted body');
    assert.equal(responses.at(-1).state.content.asset_id,1);
});
test('Article discard stays unavailable after a possibly committed unconfirmed save',async t=>{
    const {page,posts,responses}=await environment(t,{intercept:route=>route.abort()});
    await title(page).fill('Possibly saved newer title');await save(page);await waitPaused(page);
    const discard=page.locator('[data-article-discard]');
    assert.equal(await discard.isDisabled(),true);
    await discard.dispatchEvent('click');
    assert.equal(await title(page).inputValue(),'Possibly saved newer title');
    assert.equal(posts.length,1);assert.equal(responses.at(-1).state.content.title,'Possibly saved newer title');
});
test('Article discard does not trust native error defaults until a bound receipt confirms them',async t=>{
    const {page,releaseEnhancement}=await environment(t,{deferEnhancement:true});
    await form(page).evaluate(el=>{el.dataset.unsaved='true';el.elements.namedItem('title').defaultValue='Retained native error title';});
    releaseEnhancement();await page.waitForFunction(()=>document.querySelector('form[data-article-draft]').dataset.inlineActive==='true');
    assert.equal(await page.locator('[data-article-discard]').isVisible(),false);
    assert.equal(await title(page).inputValue(),'Retained native error title');
    await save(page);await waitIdle(page);
    assert.equal(await page.locator('[data-article-discard]').isVisible(),true);
    assert.equal(await page.locator('[data-article-discard]').isDisabled(),true);
    await title(page).fill('New unsaved edit');page.once('dialog',dialog=>dialog.accept());await page.locator('[data-article-discard]').click();
    assert.equal(await title(page).inputValue(),'Retained native error title');assert.equal(await version(page).inputValue(),'2');
});
test('Article discard preserves text if a confirmed photo option is no longer available in the editor',async t=>{
    const {page,posts}=await environment(t);
    await page.getByText('Photo and article details',{exact:true}).click();
    await page.getByLabel('Photo from this website',{exact:true}).selectOption('1');await save(page);await waitIdle(page);
    await page.getByLabel('Photo from this website',{exact:true}).evaluate(el=>el.querySelector('option[value="1"]').remove());
    await title(page).fill('Keep this unsaved title');
    await page.locator('[data-article-discard]').click();await waitPaused(page);
    assert.equal(await title(page).inputValue(),'Keep this unsaved title');assert.equal(await version(page).inputValue(),'2');
    assert.equal(posts.length,1);assert.match(await page.locator('[data-article-message]').textContent(),/saved photo choice is no longer listed/);
});

test('Article byte counters accept the exact Unicode boundary and refresh canonical receipts',async t=>{
    const {page,posts,responses}=await environment(t);
    const body=page.getByLabel('Your article',{exact:true});
    await body.fill('é'.repeat(25000));
    assert.equal(await body.evaluate(el=>el.validity.customError),false);
    assert.equal(await page.locator('[data-article-text-size=body]').textContent(),'50,000 of 50,000 bytes.');
    await save(page);await waitIdle(page);assert.equal(posts.length,1);assert.equal(responses.at(-1).state.content.body.length,25000);
    await body.fill('  Canonical short body  ');await save(page);await waitIdle(page);
    assert.equal(await body.inputValue(),'Canonical short body');
    assert.equal(await page.locator('[data-article-text-size=body]').textContent(),'20 of 50,000 bytes.');
    assert.match(await body.getAttribute('aria-describedby'),/body-help.*article-body-text-size/);
});
test('Article text limits reveal oversized optional fields inside closed details before focusing them',async t=>{
    const {page,posts}=await environment(t);
    const details=page.locator('details').filter({has:page.locator('#article-seo-description')});
    await details.locator('summary').click();
    const description=page.getByLabel('Search description (optional)',{exact:true});
    await description.fill('界'.repeat(167));
    await details.locator('summary').click();
    assert.equal(await details.evaluate(el=>el.open),false);
    await save(page);
    assert.equal(posts.length,0);assert.equal(await details.evaluate(el=>el.open),true);
    assert.equal(await description.evaluate(el=>el===document.activeElement),true);
    assert.match(await description.evaluate(el=>el.validationMessage),/501 of 500 bytes/);
    await description.fill('Corrected description');await save(page);await waitIdle(page);assert.equal(posts.length,1);
});
test('Article native fallback still enforces the server byte limit without JavaScript',async t=>{
    const {page,posts,responses}=await environment(t,{javascript:false});
    const body=page.getByLabel('Your article',{exact:true});await body.fill('é'.repeat(25001));await save(page);
    await page.locator('form[data-article-draft][data-unsaved=true]').waitFor();
    assert.equal(posts.length,1);assert.equal(responses.at(-1).status,422);
    assert.equal((await body.inputValue()).length,25001);assert.equal(await version(page).inputValue(),'1');
    assert.equal(responses.at(-1).state.content.body,'Saved article body');
    assert.equal(await page.locator('[data-article-text-size]').count(),0);
});

test('Article native text budgets include submitted CRLF bytes when inline saving is unavailable',async t=>{
    const {page,posts,responses}=await environment(t,{fetch:false});
    const body=page.getByLabel('Your article',{exact:true});
    await body.fill('line\n'.repeat(100)+'x'.repeat(49400));
    assert.equal(await page.locator('[data-article-text-size=body]').textContent(),'50,000 of 50,000 bytes.');
    assert.equal(await body.evaluate(el=>el.validity.customError),false);
    await save(page);await page.locator('form[data-article-draft][data-unsaved=false] [name=revision][value="2"]').waitFor({state:'attached'});
    assert.equal(posts.length,1);assert.equal(Buffer.byteLength(responses.at(-1).state.content.body,'utf8'),50000);
});

test('Article size feedback gracefully defers to server validation when TextEncoder is unavailable',async t=>{
    const {page,posts,responses}=await environment(t,{textEncoder:false});
    const body=page.getByLabel('Your article',{exact:true});await body.fill('é'.repeat(25001));await save(page);await waitIdle(page);
    assert.equal(posts.length,1);assert.equal(responses.at(-1).status,422);
    assert.equal(await page.locator('[data-article-text-size]').count(),0);assert.equal((await body.inputValue()).length,25001);
    await body.fill('Corrected short body');await save(page);await waitIdle(page);assert.equal(posts.length,2);
});

test('Article keeps the discard pointer target stable when newer body edits outlive a save',async t=>{
    let release;const gate=new Promise(resolve=>release=resolve);t.after(()=>release());
    const {page,posts}=await environment(t,{intercept:async(route,r,_,count)=>{if(count===1)await gate;return deliver(route,r);}});
    const body=page.getByLabel('Your article',{exact:true});
    await body.fill('Submitted saved body');await save(page);
    await page.waitForFunction(()=>document.querySelector('form[data-article-draft]').getAttribute('aria-busy')==='true');
    await body.fill('Newer unsaved body');release();await waitIdle(page);
    assert.equal(await version(page).inputValue(),'2');
    const confirmation=page.waitForEvent('dialog');const click=page.locator('[data-article-discard]').click();
    const dialog=await confirmation;assert.equal(dialog.type(),'confirm');await dialog.accept();await click;
    await page.waitForFunction(()=>document.querySelector('form[data-article-draft]').dataset.unsaved==='false');
    assert.equal(await body.inputValue(),'Submitted saved body');assert.equal(await version(page).inputValue(),'2');assert.equal(posts.length,1);
});


for (const outcome of ['saved','validation','conflict','lost','lost while editing']) test(`Article keyboard Save retains focus through held ${outcome} acknowledgement`, {timeout:30000}, async t=>{
    let release,arrived;
    const gate=new Promise(resolve=>release=resolve);
    const started=new Promise(resolve=>arrived=resolve);
    const {page,fixture,posts,responses}=await environment(t,{width:320,theme:'dark',intercept:async(route,r,_,count)=>{
        if(count===1){arrived();await gate;}
        if(outcome.startsWith('lost')) return route.abort();
        return deliver(route,r);
    }});
    const primary=page.getByRole('button',{name:'Save draft',exact:true});
    const implicit=form(page).locator('.article-implicit-save');
    await title(page).fill('Held article draft');
    if(outcome==='validation'){
        await page.getByText('Web address and search appearance',{exact:true}).click();
        await page.getByLabel('Article web address',{exact:true}).fill('../invalid');
    }
    if(outcome==='conflict') await fixture({control:'peer'});
    try{
        await primary.press('Enter');
        await started;
        assert.equal(await primary.evaluate(el=>document.activeElement===el),true,'Pending Save retains focus on the visible primary action.');
        assert.equal(await primary.getAttribute('aria-disabled'),'true');
        assert.equal(await primary.isDisabled(),true);
        assert.equal(await implicit.evaluate(el=>el.disabled),true);
        assert.match(await page.locator('#article-save-status').innerText(),/Saving draft/);
        await page.keyboard.press('Enter');
        await form(page).evaluate(el=>el.requestSubmit());
        assert.equal(posts.length,1);
        if(outcome==='lost while editing') await title(page).fill('Newer article text');
    }finally{release();}
    if(outcome==='saved'){
        await waitIdle(page);
        assert.equal(await version(page).inputValue(),'2');
        assert.equal(await primary.evaluate(el=>document.activeElement===el),true);
        assert.equal(await primary.isEnabled(),true);
    }else if(outcome==='validation'){
        await waitIdle(page);
        assert.equal(responses.at(-1).status,422);
        assert.equal(await primary.evaluate(el=>document.activeElement===el),true);
        assert.equal(await primary.isEnabled(),true);
    }else{
        await waitPaused(page);
        const recovery=page.locator('[data-article-recovery]');
        assert.equal(await(primary.isDisabled()),true);
        assert.equal(await(outcome==='lost while editing'?title(page):recovery).evaluate(el=>document.activeElement===el),true);
        if(outcome==='lost while editing') assert.equal(await title(page).inputValue(),'Newer article text');
        assert.equal(await version(page).inputValue(),'1');
    }
    assert.equal(posts.length,1);
    assert.equal(await primary.getAttribute('aria-disabled'),null);
});

for (const [width,fetch] of [[390,true],[1440,false]]) test('Native history-restored article text keeps its exact byte validation at '+width+'px',async t=>{
 const {page,fixture,posts}=await environment(t,{width,fetch});
 const body=page.getByLabel('Your article',{exact:true});
 const meter=page.locator('[data-article-text-size=body]');
 const baseline=(await fixture({path})).state;
 const text='é'.repeat(24999)+'\n🙂';
 const bytes=new TextEncoder().encode(fetch?text:text.replace(/\n/g,'\r\n')).length;
 const expected=bytes.toLocaleString('en-US')+' of 50,000 bytes — '+(bytes-50000)+' bytes over the limit.';
 await body.fill(text);
 assert.equal(await meter.textContent(),expected);
 assert.equal(await body.evaluate(el=>el.validity.customError),true);
 page.on('dialog',async dialog=>await dialog.accept());
 await page.getByRole('link',{name:'Back to saved drafts',exact:true}).press('Enter');
 await page.waitForURL(origin+'/services/10/articles');
 await page.goBack();
 await page.waitForURL(origin+path);
 await page.waitForLoadState('load');
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await page.evaluate(()=>performance.getEntriesByType('navigation')[0]?.type),'back_forward');
 assert.equal(await body.inputValue(),text);
 assert.equal(await meter.textContent(),expected);
 assert.equal(await body.evaluate(el=>el.validity.customError),true);
 await page.getByRole('button',{name:'Save draft',exact:true}).press('Enter');
 assert.equal(await body.evaluate(el=>el===document.activeElement),true);
 assert.equal(posts.length,0);
 assert.equal(await version(page).inputValue(),'1');
 assert.deepEqual((await fixture({path})).state,baseline);
 await body.fill('Corrected native history draft');
 assert.equal(await body.evaluate(el=>el.validity.customError),false);
 assert.equal(await meter.textContent(),'30 of 50,000 bytes.');
 await page.getByRole('button',{name:'Save draft',exact:true}).press('Enter');
 await page.locator('form[data-article-draft][data-unsaved=false] [name=revision][value="2"]').waitFor({state:'attached'});
 assert.equal(posts.length,1);
 assert.equal(posts[0].body,'Corrected native history draft');
 assert.equal((await fixture({path})).state.content.body,'Corrected native history draft');
});

for (const width of [390,1440]) test('History-restored draft exposes its actual unsaved status and discard at '+width+'px',async t=>{
 const {page,fixture,posts}=await environment(t,{width});
 const baseline=(await fixture({path})).state;
 const body=page.getByLabel('Your article',{exact:true});
 const discard=page.locator('[data-article-discard]');
 const originalTitle=await title(page).inputValue();
 const originalBody=await body.inputValue();
 const revision=await version(page).inputValue();
 await title(page).fill('Restored title');
 await body.fill('Restored text, never saved');
 assert.equal(await form(page).getAttribute('data-unsaved'),'true');
 assert.equal(await discard.isEnabled(),true);
 const dialogs=[];page.on('dialog',async dialog=>{dialogs.push(dialog.type());await dialog.accept();});
 await page.getByRole('link',{name:'Back to saved drafts',exact:true}).press('Enter');
 await page.waitForURL(origin+'/services/10/articles');
 await page.goBack();
 await page.waitForURL(origin+path);
 await page.waitForLoadState('load');
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await page.evaluate(()=>performance.getEntriesByType('navigation')[0]?.type),'back_forward');
 assert.equal(await title(page).inputValue(),'Restored title');
 assert.equal(await body.inputValue(),'Restored text, never saved');
 assert.equal(await form(page).getAttribute('data-unsaved'),'true');
 assert.match(await page.locator('#article-save-status').textContent(),/unsaved changes/i);
 assert.equal(await discard.isEnabled(),true);
 assert.equal(await version(page).inputValue(),revision);
 await discard.press('Enter');
 assert.equal(await title(page).inputValue(),originalTitle);
 assert.equal(await body.inputValue(),originalBody);
 assert.equal(await form(page).getAttribute('data-unsaved'),'false');
 assert.equal(await discard.isDisabled(),true);
 assert.equal(await title(page).evaluate(el=>el===document.activeElement),true);
 assert.equal(await version(page).inputValue(),revision);
 assert.equal(posts.length,0);
 assert.deepEqual((await fixture({path})).state,baseline);
 assert.deepEqual(dialogs,['beforeunload','confirm']);
 await page.getByRole('link',{name:'Back to saved drafts',exact:true}).press('Enter');
 await page.waitForURL(origin+'/services/10/articles');
 await page.goBack();
 await page.waitForLoadState('load');
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await form(page).getAttribute('data-unsaved'),'false');
 assert.equal(await discard.isDisabled(),true);
 assert.equal(await title(page).inputValue(),originalTitle);
 assert.equal(await body.inputValue(),originalBody);
 assert.equal(posts.length,0);
 assert.deepEqual(dialogs,['beforeunload','confirm']);
 assert.deepEqual((await fixture({path})).state,baseline);
});

const webAddress = page => page.locator('#article-slug');
const addressPanel = page => page.locator('[data-article-address]');
const addressSummary = page => page.locator('#article-web-address');
const addressPath = page => page.locator('[data-article-path]');
const snippet = page => page.locator('.article-listing-copy');
async function articlePreview(page, context) {
    const [preview] = await Promise.all([
        context.waitForEvent('page'),
        page.getByRole('link', {name: 'Preview saved draft (new tab)', exact: true}).press('Enter'),
    ]);
    preview.setDefaultTimeout(5000);
    await preview.getByText('Search appearance preview', {exact: true}).press('Enter');
    await snippet(preview).waitFor();
    return preview;
}
for (const javascript of [true, false]) {
    test('Article address recovery keeps a Japanese title through a native refusal, correction and saved preview · scripts ' + javascript, async t => {
        const {page, context, responses, posts} = await environment(t, {width: 320, javascript});
        await page.goto(origin + '/services/10/articles/new');
        await title(page).fill('季節の庭');
        await page.locator('#article-summary').fill('花の季節が始まります。');
        await page.getByLabel('Your article', {exact: true}).fill('春の花');
        if (javascript) assert.match(await addressPath(page).innerText(), /Enter a web address/);
        assert.equal(await webAddress(page).inputValue(), '');
        await page.getByRole('button', {name: 'Save draft', exact: true}).press('Enter');
        const recovery = page.getByRole('link', {name: 'Correct the article address', exact: true});
        await recovery.waitFor();
        assert.equal(responses.at(-1).status, 422);
        assert.equal(responses.at(-1).state.revisions, 1);
        assert.equal(await version(page).inputValue(), '0');
        assert.equal(await title(page).inputValue(), '季節の庭');
        assert.equal(await page.getByLabel('Your article', {exact: true}).inputValue(), '春の花');
        assert.ok(await webAddress(page).isVisible());
        assert.equal(await webAddress(page).getAttribute('aria-invalid'), 'true');
        assert.match(await webAddress(page).getAttribute('aria-describedby'), /article-address-note/);
        await recovery.press('Enter');
        if (!javascript) {
            await page.locator('#article-correct-slug:focus').waitFor();
            await page.keyboard.press('Tab');
        }
        await page.locator('#article-slug:focus').waitFor();
        await page.keyboard.type('seasonal-garden');
        assert.equal(await webAddress(page).inputValue(), 'seasonal-garden');
        await page.getByRole('button', {name: 'Save draft', exact: true}).press('Enter');
        await page.waitForURL(origin + '/services/10/articles/2');
        assert.equal(posts.length, 2);
        assert.equal(responses.at(-1).state.revisions, 2);
        assert.equal(await webAddress(page).inputValue(), 'seasonal-garden');
        assert.equal(await webAddress(page).getAttribute('aria-invalid'), null);
        const preview = await articlePreview(page, context);
        assert.equal(await snippet(preview).locator('bdi').innerText(), '/blog/seasonal-garden/');
        assert.equal(await snippet(preview).locator('strong').innerText(), '季節の庭');
        assert.equal(await snippet(preview).locator('p').innerText(), '花の季節が始まります。');
        assert.ok(await preview.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    });
}

test('Article address follows the server on automatic paths, retains a chosen address and restores the saved listing', async t => {
    const {page, posts, responses, context} = await environment(t);
    await addressSummary(page).press('Enter');
    await webAddress(page).fill('');
    const original = '  École + Tea ２０２７ / 42 ' + 'a'.repeat(134) + ' - skyline';
    await title(page).fill(original);
    const automatic = '/blog/cole-tea-42-' + 'a'.repeat(134) + '-sky/';
    assert.equal(await addressPath(page).innerText(), automatic);
    assert.equal(await webAddress(page).inputValue(), '');
    await page.locator('#article-summary').fill('Short introduction');
    await page.locator('#article-seo-title').fill('  Studio <spring> & tea  ');
    await page.locator('#article-seo-description').fill('  Find the terrace  ');
    const card = snippet(page);
    assert.equal(await card.locator('strong').innerText(), 'Studio <spring> & tea');
    assert.equal(await card.locator('spring').count(), 0);
    assert.equal(await card.locator('p').innerText(), 'Find the terrace');
    assert.equal(posts.length, 0);
    await save(page);
    await waitIdle(page);
    assert.equal(await webAddress(page).inputValue(), automatic.split('/')[2]);
    assert.equal(responses.at(-1).state.content.slug, automatic.split('/')[2]);
    await title(page).fill('A different title');
    assert.equal(await addressPath(page).innerText(), automatic);
    await webAddress(page).fill('another-address');
    await page.locator('#article-seo-title').fill('');
    await page.locator('#article-seo-description').fill('0');
    assert.equal(await card.locator('strong').innerText(), 'A different title');
    assert.equal(await card.locator('p').innerText(), 'Short introduction');
    page.once('dialog', dialog => dialog.accept());
    await page.locator('[data-article-discard]').press('Enter');
    assert.equal(await addressPath(page).innerText(), automatic);
    const preview = await articlePreview(page, context);
    for (const field of ['bdi','strong','p']) {
        assert.equal(await card.locator(field).innerText(), await snippet(preview).locator(field).innerText());
    }
    assert.equal(posts.length, 1);
});

test('Article address checks include the reserved photo directory and return to the actual editor field', async t => {
    const {page, context, posts} = await environment(t, {width: 768});
    await addressSummary(page).press('Enter');
    for (const name of ['index', 'manifest', 'media']) {
        await webAddress(page).fill(name);
        assert.match(await page.locator('#article-address-note').innerText(), /reserved/);
        assert.equal(await snippet(page).locator('bdi').isVisible(), false);
    }
    await save(page);
    await waitIdle(page);
    assert.equal(await version(page).inputValue(), '2', 'a reserved address remains an editable private draft');
    const preview = await articlePreview(page, context);
    assert.equal(await snippet(preview).locator('bdi').count(), 0);
    const warning = preview.locator('li').filter({hasText: /web address media is reserved/});
    assert.ok(await warning.isVisible());
    await warning.getByRole('link').press('Enter');
    await preview.waitForURL(origin + path + '#article-web-address');
    await preview.locator('#article-slug:focus').waitFor();
    await preview.keyboard.press('ControlOrMeta+a');
    await preview.keyboard.type('studio-media');
    assert.equal(await webAddress(preview).inputValue(), 'studio-media');
    await save(preview);
    await waitIdle(preview);
    assert.equal(await version(preview).inputValue(), '3');
    const corrected = await articlePreview(preview, context);
    assert.equal(await snippet(corrected).locator('bdi').innerText(), '/blog/studio-media/');
    assert.equal(await corrected.getByText(/web address studio-media is reserved/).count(), 0);
    assert.equal(posts.length, 2);
});

test('Article address correction is keyboard reachable after a closed-panel save without redirecting newer edits', async t => {
    let release;
    const gate = new Promise(resolve => release = resolve);
    t.after(() => release());
    const {page, responses, posts} = await environment(t, {intercept: async (route, result, _, n) => {
        if (n === 2) await gate;
        return deliver(route, result);
    }});
    await addressSummary(page).press('Enter');
    await webAddress(page).fill('not a path');
    await addressSummary(page).press('Enter');
    const button = page.getByRole('button', {name: 'Save draft', exact: true});
    await button.press('Enter');
    await waitIdle(page);
    assert.ok(await button.evaluate(el => document.activeElement === el));
    assert.ok(await webAddress(page).isVisible());
    await page.keyboard.press('Shift+Tab');
    const correct = page.getByRole('button', {name: 'Go to Article web address', exact: true});
    assert.ok(await correct.evaluate(el => document.activeElement === el));
    await page.keyboard.press('Enter');
    await page.locator('#article-slug:focus').waitFor();
    assert.equal(responses.at(-1).status, 422);
    assert.equal(await version(page).inputValue(), '1');
    assert.equal(await webAddress(page).getAttribute('aria-invalid'), 'true');
    await button.press('Enter');
    await page.locator('form[aria-busy=true]').waitFor();
    await webAddress(page).fill('corrected-address');
    await addressSummary(page).press('Enter');
    await title(page).fill('A later edit');
    release();
    await waitIdle(page);
    assert.equal(await title(page).evaluate(el => el === document.activeElement), true);
    assert.equal(await webAddress(page).isVisible(), false);
    assert.equal(await webAddress(page).getAttribute('aria-invalid'), null);
    assert.equal(await addressPath(page).innerText(), '/blog/corrected-address/');
    assert.equal(await correct.count(), 0);
    await save(page);
    await waitIdle(page);
    assert.equal(posts.length, 3);
    assert.equal(responses.at(-1).state.content.slug, 'corrected-address');
    assert.equal(responses.at(-1).state.content.title, 'A later edit');
});

test('Article address and listing keep long copy in both themes at double text size without posting', async t => {
    const {page, posts} = await environment(t);
    await addressSummary(page).press('Enter');
    await webAddress(page).fill('s'.repeat(150));
    await title(page).fill('t'.repeat(200));
    await page.locator('#article-summary').fill('w'.repeat(500));
    for (const [width, theme] of [[320,'light'], [390,'dark'], [768,'light'], [1440,'dark']]) {
        await page.setViewportSize({width, height: 820});
        await page.emulateMedia({colorScheme: theme});
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        for (const scope of [addressPanel(page), snippet(page)]) {
            assert.ok(await scope.evaluate(el => el.scrollWidth <= el.clientWidth + 1), width + ' ' + theme);
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), width + ' viewport');
    }
    assert.equal(posts.length, 0);
});

test('Article address details identify every oversized field on a native save, then accept exact UTF-8 limits', async t => {
    const {page, responses, posts} = await environment(t, {width: 320, javascript: false});
    const search = page.locator('#article-seo-title');
    const topic = page.locator('#article-category');
    const details = page.getByText('Photo and article details', {exact: true});
    const button = page.getByRole('button', {name: 'Save draft', exact: true});
    await title(page).fill('Morning lilies');
    await addressSummary(page).press('Enter');
    await search.fill('庭'.repeat(67));
    await addressSummary(page).press('Enter');
    await details.press('Enter');
    await topic.fill('春'.repeat(27));
    await details.press('Enter');
    await button.press('Enter');

    const errors = page.locator('[data-article-native-notice][role=alert]');
    await errors.waitFor();
    assert.equal(responses.at(-1).status, 422);
    assert.equal(responses.at(-1).state.revisions, 1);
    assert.equal(await title(page).inputValue(), 'Morning lilies');
    assert.equal(await errors.getByRole('link').count(), 2);
    assert.equal(await search.inputValue(), '庭'.repeat(67));
    assert.equal(await topic.inputValue(), '春'.repeat(27));
    for (const [field, name] of [[search, /Search title · 201 of 200 bytes/], [topic, /Topic · 81 of 80 bytes/]]) {
        assert.ok(await field.isVisible());
        assert.equal(await field.getAttribute('aria-invalid'), 'true');
        const link = errors.getByRole('link', {name});
        assert.equal(await field.getAttribute('aria-errormessage'), await link.getAttribute('id'));
        await link.press('Enter');
        await page.locator('label[tabindex="-1"]:focus').waitFor();
        assert.equal(await page.locator('label:focus').getAttribute('for'), await field.getAttribute('id'));
        await page.keyboard.press('Tab');
        await field.and(page.locator(':focus')).waitFor();
        await page.keyboard.type('x');
        assert.ok((await field.inputValue()).includes('x'));
    }
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    const shorterTitle = '庭'.repeat(66) + '12';
    const shorterTopic = '春'.repeat(26) + '12';
    await topic.fill(shorterTopic);
    await search.fill(shorterTitle);
    await button.press('Enter');
    await page.locator('form[data-article-draft] [name=revision][value="2"]').waitFor({state: 'attached'});
    assert.equal(posts.length, 2);
    assert.equal(responses.at(-1).state.revisions, 2);
    assert.equal(await errors.count(), 0);
    assert.equal(await search.getAttribute('aria-invalid'), null);
    assert.equal(await search.inputValue(), shorterTitle);
    assert.equal(await topic.inputValue(), shorterTopic);
});

test('Article address opens rejected search details without client counters and clears the error on discard', async t => {
    const {page, posts, responses} = await environment(t, {textEncoder: false});
    const field = page.locator('#article-seo-description');
    const original = await field.inputValue();
    await addressSummary(page).press('Enter');
    await field.fill('朝'.repeat(167));
    await addressSummary(page).press('Enter');
    const button = page.getByRole('button', {name: 'Save draft', exact: true});
    await button.press('Enter');
    await waitIdle(page);
    assert.ok(await button.evaluate(el => document.activeElement === el));
    await page.getByRole('button', {name: 'Go to Search description (optional)'}).press('Enter');
    await field.and(page.locator(':focus')).waitFor();
    assert.equal(responses.at(-1).status, 422);
    assert.equal(responses.at(-1).state.revisions, 1);
    assert.equal(await field.getAttribute('aria-invalid'), 'true');
    assert.equal(await field.getAttribute('aria-errormessage'), 'article-save-message');
    assert.match(await page.locator('#article-save-message').innerText(), /Search description uses 501 of 500 bytes/);
    page.once('dialog', dialog => dialog.accept());
    await page.locator('[data-article-discard]').press('Enter');
    assert.equal(await field.inputValue(), original);
    assert.equal(await field.getAttribute('aria-invalid'), null);
    assert.equal(await field.getAttribute('aria-errormessage'), null);
    assert.equal(posts.length, 1);
});
