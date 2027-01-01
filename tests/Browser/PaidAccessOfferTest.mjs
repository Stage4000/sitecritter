import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
const { chromium } = await import(pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE || 'node_modules/playwright-core/index.mjs')).href);
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const appCss = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const origin = 'https://offers.example.test', base = '/services/10/paid-access';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });
async function environment(t, width, javaScriptEnabled = true, builder = false) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./paid-offer-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let errors = ''; child.stderr.on('data', bytes => { errors += bytes; });
    let pending = Promise.resolve(), context;
    const completion = once(child, 'exit');
    t.after(async () => {
        if (context) { for (const page of context.pages()) await page.close(); await context.unrouteAll({ behavior: 'wait' }); await context.close(); }
        await pending; child.stdin.end(); const [code] = await completion; assert.equal(code, 0, errors);
    });
    const ready = JSON.parse((await lines.next()).value); assert.equal(ready.ready, true, errors);
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); const line = await lines.next(); assert.equal(line.done, false, errors); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled });
    const responses = [], controls = { failAudit: false };
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: css });
        assert.equal(url.origin, origin, 'No external/provider requests');
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: appCss });
        if (url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
        if (url.pathname === '/assets/paid-access-workspace.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/paid-access-workspace.css', import.meta.url)) });
        if (url.pathname === '/assets/paid-offer-draft.js') return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/paid-offer-draft.js', import.meta.url), 'utf8') });
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        const editedPage = '/services/10/builder/pages/' + ready.home;
        if (builder && req.method() === 'GET' && url.pathname === editedPage + '/preview') {
            const preview = await fixture({method: 'GET', path: url.pathname + url.search});
            assert.equal(preview.status, 200);
            return route.fulfill({status: preview.status, contentType: 'text/html', body: preview.body});
        }
        // Firefox requests the collapsed studio's local CSS and thumbnails
        // even with JavaScript off. Keep these resources in the fixture.
        if (builder && req.method() === 'GET' && [
            '/assets/block-studio.css', '/assets/sitecritter-guide-mascot.webp',
            '/assets/builder-page-copy.css',
            '/assets/builder-layout-comparison.css', '/assets/builder-canvas-store.css',
            '/assets/builder-gallery-comparison.css',
            '/assets/builder-listing-editor.css',
            '/assets/media-photo-queue.css', '/assets/builder-canvas-inspect.css',
            '/assets/builder-canvas-footer.css', '/assets/builder-canvas-history-text.css',
            '/assets/builder-canvas-web-photo.css',
            '/assets/builder-canvas-framing.css', '/assets/builder-demos/studio-hero-thumb.webp',
            '/assets/builder-demos/table-detail-thumb.webp', '/assets/builder-demos/stay-hero-thumb.webp',
            '/assets/scenes/sitecritter-release-scene-v1-640.webp', '/assets/scenes/sitecritter-guide-red-v2-512.webp',
        ].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'image/webp',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (!builder || url.pathname !== editedPage) {
            assert.ok(/^\/services\/(10|11)\/paid-access(?:\/[a-z0-9/]+)?$/.test(url.pathname), url.pathname);
        }
        const params = new URLSearchParams(req.postData() || '');
        const form = Object.fromEntries(params);
        // Match PHP's normal pages[] form decoding; keep every selected page.
        if (params.has('pages[]')) { form.pages = params.getAll('pages[]'); delete form['pages[]']; }
        const r = await fixture({ method: req.method(), path: url.pathname + url.search, form, failAudit: req.method() === 'POST' && controls.failAudit });
        responses.push(r);
        if (r.headers.Location) {
            assert.equal(r.status, 302); const destination = new URL(r.headers.Location, url); assert.equal(destination.origin, origin);
            return route.fulfill({ status: 200, contentType: 'text/html', headers: { refresh: `0; url=${destination.href}` }, body: '' });
        }
        return route.fulfill({ status: r.status, contentType: 'text/html', body: r.body });
    });
    const page = await context.newPage(); page.setDefaultTimeout(5000);
    return { page, context, fixture, ready, responses, controls };
}
async function keyboard(page, target) {
    for (let i = 0; i < 40 && !(await target.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
    assert.ok(await target.evaluate(el => el === document.activeElement));
    assert.ok(await target.evaluate(el => { const s = getComputedStyle(el); return el.getBoundingClientRect().height >= 44 && (s.outlineStyle !== 'none' || s.boxShadow !== 'none'); }));
    await page.keyboard.press('Enter');
}
async function fits(page) { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); }
async function cancelLeave(page, link) {
    const dialog = page.waitForEvent('dialog').then(async d => { assert.equal(d.type(), 'beforeunload'); await d.dismiss(); });
    await keyboard(page, link); await dialog;
}
for (const width of [390, 1440]) {
    test(`private offer validation and retained edits at ${width}px`, { timeout: 90000 }, async t => {
        const { page, context, fixture, ready, responses, controls } = await environment(t, width);
        const name = page.getByLabel('Offer name', { exact: true }), price = page.getByLabel('Price in USD', { exact: true });
        const term = page.getByLabel('How often members pay', { exact: true });
        const choice = id => page.locator(`input[name="pages[]"][value="${id}"]`);
        const save = page.getByRole('button', { name: 'Save and review draft', exact: true });
        const csrf = { _csrf: 'paid-access-fixture' };
        await page.goto(origin + base + '/new');
        await name.fill('Private <script> offer'); await price.fill('19.999'); await term.selectOption('monthly'); await choice(ready.contact).check();
        for (let i = 0; i < 2; i++) await cancelLeave(page, page.getByRole('link', { name: 'Cancel', exact: true }));
        const key = await page.locator('[name="create_key"]').inputValue();
        await keyboard(page, save); await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 422);
        assert.equal(await name.inputValue(), 'Private <script> offer'); assert.equal(await price.inputValue(), '19.999');
        assert.equal(await term.inputValue(), 'monthly'); assert.ok(await choice(ready.contact).isChecked());
        assert.equal(await page.locator('[name="create_key"]').inputValue(), key);
        await price.fill('1.01'); await keyboard(page, save); await page.waitForURL(origin + base + '/1/review');
        await page.getByText('1.01 USD', { exact: true }).waitFor();
        assert.equal(await page.locator('article script').count(), 0); await page.getByText(/Checkout is unavailable/).waitFor();
        await keyboard(page, page.getByRole('link', { name: 'Edit draft', exact: true }));
        await choice(ready.home).check(); await cancelLeave(page, page.getByRole('link', { name: 'Cancel', exact: true }));
        await term.selectOption('yearly'); await name.fill('Unsaved offer title');
        const [preview] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Preview saved draft (new tab)', exact: true }))]);
        await preview.getByRole('heading', { name: 'Private <script> offer', exact: true }).waitFor();
        assert.equal(await name.inputValue(), 'Unsaved offer title'); assert.equal(await term.inputValue(), 'yearly'); await preview.close();
        const leave = page.waitForEvent('dialog').then(d => d.accept());
        await keyboard(page, page.getByRole('link', { name: 'Cancel', exact: true })); await leave;
        await page.waitForURL(origin + base + '/1/review');
        await keyboard(page, page.getByRole('link', { name: 'Edit draft', exact: true }));
        await name.fill('Keep stale offer'); await price.fill('2.00');
        const update = { ...csrf, revision: '1', name: 'Saved in another tab', price: '3.00', term: 'once', pages: [String(ready.home)] };
        assert.equal((await fixture({ method: 'POST', path: base + '/1', form: update })).status, 302);
        await fixture({ path: base + '/1/review' });
        await keyboard(page, save); await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 409);
        assert.equal(await name.inputValue(), 'Keep stale offer'); assert.equal(await price.inputValue(), '2.00'); assert.equal(await save.count(), 0);
        const [fresh] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Check saved offers (new tab)', exact: true }))]);
        await fresh.getByRole('heading', { name: 'Saved in another tab', exact: true }).waitFor(); await fresh.close();
        await cancelLeave(page, page.getByRole('link', { name: 'Back to offer drafts', exact: true })); await fits(page);
        if (process.env.PAID_OFFER_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.PAID_OFFER_SCREENSHOT_DIR, `offer-recovery-${width}.png`), fullPage: true });
        const discard = page.waitForEvent('dialog').then(d => d.accept());
        await keyboard(page, page.getByRole('link', { name: 'Back to offer drafts', exact: true })); await discard;
        await page.waitForURL(origin + base); await page.goto(origin + base + '/1');
        await name.fill('Keep unconfirmed offer'); controls.failAudit = true;
        await keyboard(page, save); await page.getByRole('alert').waitFor(); assert.equal(responses.at(-1).status, 503);
        assert.equal(await name.inputValue(), 'Keep unconfirmed offer'); assert.equal(await save.count(), 0); controls.failAudit = false;
        const snapshot = responses.at(-1).state;
        assert.equal(snapshot.revisions.length, 2); assert.ok(!(await page.content()).includes('synthetic offer audit failure'));
        const [recovery] = await Promise.all([context.waitForEvent('page'), keyboard(page, page.getByRole('link', { name: 'Check saved offers (new tab)', exact: true }))]);
        await recovery.getByRole('heading', { name: 'Saved in another tab', exact: true }).waitFor(); await recovery.close();
        for (const input of [{ path: '/services/11/paid-access/1/review' }, { path: base + '/1/review', customer: 2 }, { path: base + '/1/review', role: 'support' }]) {
            const denied = await fixture(input); assert.equal(denied.status, 404); assert.deepEqual(denied.state, snapshot);
        }
        assert.equal((await fixture({ method: 'POST', path: base + '/1/checkout', form: {} })).status, 404);
        const revoked = await fixture({ method: 'POST', path: base + '/1', actor: 'revoke', form: { ...update, revision: '2' } });
        assert.equal(revoked.status, 409); assert.deepEqual(revoked.state, snapshot);
    });
}
test('offer saving and review work without JavaScript', { timeout: 30000 }, async t => {
    const { page, ready, responses } = await environment(t, 390, false);
    await page.goto(origin + base);
    const start = page.getByRole('region', { name: 'Create your first offer draft' });
    await start.getByText(/Choose pages, a price and a payment term/).waitFor();
    await page.getByText(/Creating a draft does not collect a payment/).waitFor();
    assert.equal(await page.getByRole('link', { name: 'Create offer draft', exact: true }).count(), 2);
    assert.equal(responses.at(-1).state.revisions.length, 0);
    const newOffer = start.getByRole('link', { name: 'Create offer draft', exact: true });
    assert.equal(await newOffer.getAttribute('href'), base + '/new');
    await fits(page);
    await keyboard(page, newOffer);
    await page.waitForURL(origin + base + '/new');
    await page.getByLabel('Offer name', { exact: true }).fill('No script offer');
    await page.getByLabel('Price in USD', { exact: true }).fill('5.00');
    await page.locator(`input[name="pages[]"][value="${ready.home}"]`).check();
    await keyboard(page, page.getByRole('button', { name: 'Save and review draft', exact: true }));
    await page.waitForURL(origin + base + '/1/review'); await page.getByText('5.00 USD', { exact: true }).waitFor();
    assert.equal(responses.at(-1).state.revisions.length, 1); await page.getByText(/Checkout is unavailable/).waitFor(); await fits(page);
    await page.goto(origin + base);
    await page.getByRole('link', { name: 'No script offer', exact: true }).waitFor();
    assert.equal(await start.count(), 0);
    assert.equal(await page.getByRole('link', { name: 'New draft', exact: true }).count(), 1);
});

test('a mobile keyboard can copy offer pricing into a separate private draft', { timeout: 45000 }, async t => {
    const { page, ready, fixture, responses } = await environment(t, 390, false);
    const original = await fixture({ method: 'POST', path: base + '/new', form: {
        _csrf: 'paid-access-fixture', revision: '0', create_key: 'a'.repeat(32), name: 'Original <offer>',
        price: '24.50', term: 'monthly', pages: [String(ready.contact)],
    } });
    assert.equal(original.status, 302);
    await page.goto(origin + base + '/1/review');
    const start = page.getByRole('link', { name: 'Make a copy', exact: true });
    await keyboard(page, start);
    await page.getByRole('heading', { name: 'Copy offer draft', exact: true }).waitFor();
    assert.deepEqual(responses.at(-1).state, original.state);
    assert.equal(await page.getByRole('link', { name: 'Cancel', exact: true }).getAttribute('href'), base + '/1/review');
    const name = page.getByLabel('Offer name', { exact: true });
    const price = page.getByLabel('Price in USD', { exact: true });
    const term = page.getByLabel('How often members pay', { exact: true });
    assert.equal(await name.inputValue(), 'Copy of Original <offer>');
    assert.equal(await price.inputValue(), '24.50');
    assert.equal(await term.inputValue(), 'monthly');
    assert.ok(await page.locator('input[name="pages[]"][value="' + ready.contact + '"]').isChecked());
    await name.fill('A separate yearly offer');
    await price.fill('30.75');
    await term.selectOption('yearly');
    await fits(page);
    await keyboard(page, page.getByRole('button', { name: 'Save and review draft', exact: true }));
    await page.waitForURL(origin + base + '/2/review');
    await page.getByText('30.75 USD', { exact: true }).waitFor();
    await page.getByText('Yearly subscription', { exact: true }).waitFor();
    await page.getByText(/Checkout is unavailable/).waitFor();
    const state = responses.at(-1).state;
    assert.equal(state.offers.length, 2);
    assert.equal(state.revisions.length, 2);
    assert.deepEqual(state.offers[0], original.state.offers[0]);
    assert.deepEqual(state.revisions[0], original.state.revisions[0]);
    assert.deepEqual(state.publication, original.state.publication);
});


test('private previous offer comparison is keyboard readable without changing saved data', {timeout:30000}, async t=>{
    const {page,fixture,ready}=await environment(t,320,false);
    const baseForm={_csrf:'paid-access-fixture',name:'Intro class',price:'3.50',term:'once',pages:[String(ready.home)]};
    assert.equal((await fixture({method:'POST',path:base+'/new',form:{...baseForm,revision:'0',create_key:'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'}})).status,302);
    const first=await page.goto(origin+base+'/1/review');
    assert.equal(first.status(),200);
    assert.equal(await page.getByText('Compare with saved version 1',{exact:true}).count(),0);
    assert.equal((await fixture({method:'POST',path:base+'/1',form:{...baseForm,revision:'1',term:'monthly',price:'5.00',pages:[String(ready.contact)]}})).status,302);
    const before=await fixture({path:base+'/1/review'});
    await page.goto(origin+base+'/1/review');
    const compare=page.getByText('Compare with saved version 1',{exact:true});
    assert.ok((await compare.boundingBox()).height>=44);
    await keyboard(page,compare);
    await page.getByText('Before: 3.50 USD',{exact:false}).waitFor();
    await page.getByRole('heading',{name:'Added pages',exact:true}).waitFor();
    await page.getByRole('heading',{name:'Removed pages',exact:true}).waitFor();
    await page.getByText('Saved version 2',{exact:true}).waitFor();
    await fits(page);
    const after=await fixture({path:base+'/1/review'});
    assert.deepEqual(after.state,before.state);
});

test('new offers without pages give setup guidance and reopen normally once a page exists', {timeout:30000}, async t=>{
    const {page,fixture,ready,responses}=await environment(t,320,false);
    const empty=await fixture({path:base+'/new',removeFixtureHomePage:true,removeFixtureContactPage:true});
    assert.equal(empty.status,200);
    await page.goto(origin+base+'/new');
    const setup=page.getByRole('region',{name:'Add a page before creating an offer'});
    assert.equal(await setup.count(),1);
    assert.match(await setup.innerText(),/return to Paid Access and choose New offer/);
    const edit=setup.getByRole('link',{name:'Edit website',exact:true});
    assert.equal(await edit.getAttribute('href'),'/services/10/builder');
    assert.ok((await edit.boundingBox()).height>=44);
    assert.equal(await page.locator('form[action$="/paid-access/new"][method="post"]').count(),0);
    assert.equal(await page.getByLabel('Offer name',{exact:true}).count(),0);
    assert.deepEqual(responses.at(-1).state,empty.state);
    await fits(page);
    const refused=await fixture({method:'POST',path:base+'/new',form:{
        _csrf:'paid-access-fixture',revision:'0',create_key:'d'.repeat(32),
        name:'Keep these edits',price:'6.00',term:'monthly',pages:[],
    }});
    assert.equal(refused.status,422);
    assert.match(refused.body,/value="Keep these edits"/);
    assert.deepEqual(refused.state,empty.state);
    await fixture({path:base+'/new',restoreFixtureHomePage:true});
    await page.goto(origin+base+'/new');
    assert.equal(await setup.count(),0);
    assert.equal(await page.getByLabel('Offer name',{exact:true}).inputValue(),'');
    assert.equal(await page.locator(`input[name="pages[]"][value="${ready.home}"]`).count(),1);
    assert.equal(await page.getByRole('button',{name:'Save and review draft',exact:true}).count(),1);
    assert.deepEqual(responses.at(-1).state,empty.state);
    await fits(page);
});

test('a draft with a removed page leads directly to its page choices without saving', {timeout:30000}, async t=>{
    const {page,fixture,ready,responses}=await environment(t,320,false);
    const waitForEntryFocus=async id=>{
        try {
            // The browser can focus the fragment before a new animation frame is delivered.
            await page.locator(`#${id}:focus`).waitFor({state:'attached'});
        } catch (error) {
            console.error('PAID_OFFER_ENTRY_FOCUS',await page.evaluate(target=>({
                hash:location.hash, active:document.activeElement?.tagName, activeId:document.activeElement?.id,
                target:!!document.getElementById(target), ready:document.readyState,
            }),id));
            throw error;
        }
    };
    const original=await fixture({method:'POST',path:base+'/new',form:{
        _csrf:'paid-access-fixture',revision:'0',create_key:'b'.repeat(32),
        name:'Two-page offer',price:'6.00',term:'once',pages:[String(ready.home),String(ready.contact)],
    }});
    assert.equal(original.status,302);
    await page.goto(origin+base+'/1/review');
    assert.equal(await page.getByRole('link',{name:'Review page choices',exact:true}).count(),0);
    const removed=await fixture({path:base+'/1/review',removeFixtureContactPage:true});
    assert.equal(removed.status,200);
    await page.goto(origin+base+'/1/review');
    await page.getByText('Unavailable page',{exact:true}).waitFor();
    await page.getByRole('heading',{name:'A saved page is unavailable',exact:true}).waitFor({timeout:4000});
    const next=page.getByRole('link',{name:'Review page choices',exact:true});
    assert.equal(await next.getAttribute('href'),base+'/1#paid-offer-pages');
    await keyboard(page,next);
    await page.waitForURL(origin+base+'/1#paid-offer-pages');
    // The native fragment may receive focus after the new URL becomes observable.
    await waitForEntryFocus('paid-offer-pages');
    assert.equal(await page.locator('#paid-offer-pages').evaluate(el=>el===document.activeElement),true);
    assert.equal(await page.locator(`input[name="pages[]"][value="${ready.contact}"]`).count(),0);
    assert.ok(await page.locator(`input[name="pages[]"][value="${ready.home}"]`).isChecked());
    assert.deepEqual(responses.at(-1).state,removed.state);
    const denied=await fixture({path:base+'/1/review',customer:2});
    assert.equal(denied.status,404);
    assert.doesNotMatch(denied.body,/Two-page offer|Review page choices/);
    await fits(page);

    const empty=await fixture({path:base+'/1/review',removeFixtureHomePage:true});
    assert.equal(empty.status,200);
    await page.goto(origin+base+'/1/review');
    await page.getByRole('heading',{name:'Some saved pages are unavailable',exact:true}).waitFor();
    assert.equal(await next.getAttribute('href'),base+'/1#paid-offer-add-page');
    await keyboard(page,next);
    await page.waitForURL(origin+base+'/1#paid-offer-add-page');
    // The native fragment may receive focus after the new URL becomes observable.
    await waitForEntryFocus('paid-offer-add-page');
    const addPage=page.getByRole('link',{name:'Edit website',exact:true});
    assert.equal(await addPage.evaluate(el=>el.id==='paid-offer-add-page'&&el===document.activeElement),true,
        'Focus the actionable link when there are no pages to choose');
    const description=await addPage.getAttribute('aria-describedby');
    assert.equal(description,'paid-offer-empty-pages');
    assert.match(await page.locator('#paid-offer-empty-pages').innerText(),/Add a page to this website/);
    assert.equal(await addPage.getAttribute('href'),'/services/10/builder');
    assert.equal(await page.getByRole('button',{name:'Save and review draft',exact:true}).count(),0);
    assert.deepEqual(responses.at(-1).state,empty.state);
});

for (const [width,js] of [[320,false],[1440,true]]) test(`duplicate and unavailable page titles retain exact saved page references in offer choices and comparisons at ${width}px`,{timeout:30000},async t=>{
    const {page,fixture,ready,responses}=await environment(t,width,js);
    if(js) await page.emulateMedia({colorScheme:'dark'});
    const home=String(ready.home),contact=String(ready.contact);
    await fixture({path:base+'/new',duplicateFixturePageTitles:true});
    await page.goto(origin+base+'/new');
    const first=page.getByRole('checkbox',{name:new RegExp('Shared lesson title.*Page #'+home+'\\b')});
    const second=page.getByRole('checkbox',{name:new RegExp('Shared lesson title.*Page #'+contact+'\\b')});
    assert.equal(await first.getAttribute('value'),home);
    assert.equal(await second.getAttribute('value'),contact);
    assert.match(await first.locator('..').innerText(),/\/.*Page #/s);
    assert.match(await second.locator('..').innerText(),/\/contact.*Page #/s);
    assert.doesNotMatch(await page.locator('main').innerText(),/Another site page|External page/);
    await page.getByLabel('Offer name',{exact:true}).fill('Exact pages');
    await page.getByLabel('Price in USD',{exact:true}).fill('3.50');
    await first.check();await second.check();
    await keyboard(page,page.getByRole('button',{name:'Save and review draft',exact:true}));
    await page.getByRole('heading',{name:'Review offer draft',exact:true}).waitFor();
    const included=page.getByRole('list',{name:'Included saved pages',exact:true});
    assert.equal(await included.getByRole('listitem').count(),2);
    assert.match(await included.getByRole('listitem').filter({hasText:'Page #'+home}).innerText(),/Shared lesson title/);
    assert.match(await included.getByRole('listitem').filter({hasText:'Page #'+contact}).innerText(),/\/contact/);
    assert.equal((await fixture({method:'POST',path:base+'/1',form:{_csrf:'paid-access-fixture',name:'Exact pages',term:'once',price:'3.50',revision:'1',pages:[contact]}})).status,302);
    await page.goto(origin+base+'/1/review');
    await keyboard(page,page.getByText('Compare with saved version 1',{exact:true}));
    const removed=page.getByRole('list',{name:'Removed pages',exact:true});
    assert.match(await removed.innerText(),new RegExp('Page #'+home+'\\b'));
    assert.doesNotMatch(await removed.innerText(),new RegExp('Page #'+contact+'\\b'));
    const expected=await fixture({path:base+'/1/review',removeFixtureContactPage:true});
    await page.goto(origin+base+'/1/review');
    const unavailable=included.getByRole('listitem');
    assert.match(await unavailable.innerText(),new RegExp('Unavailable page.*Saved page #'+contact,'s'));
    assert.doesNotMatch(await unavailable.innerText(),/Shared lesson title|\/contact/);
    assert.deepEqual(responses.at(-1).state,expected.state);
    assert.equal((await fixture({path:base+'/1/review',customer:2})).status,404);
    if(js) await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
});

for(const theme of ['light','dark'])test('Native paid access home keeps all task labels and saved offer links readable at enlarged text '+theme,async t=>{
 const {page,fixture,ready,responses}=await environment(t,320,false);
 await page.emulateMedia({colorScheme:theme});
 const posts=[];page.on('request',req=>{if(req.method()==='POST')posts.push(new URL(req.url()).pathname);});
 await page.goto(origin+base);
 const tasks=page.locator('.paid-access-task');
 const labels=['Offer drafts','Members and access','Private pages','Member downloads'];
 const descriptions=['Review a saved price and the pages it includes.','Add members and manage their current access.','Prepare the content members can read.','Manage files available through member access.'];
 const paths=[base+'#paid-access-offers',base+'/members',base+'/private-pages',base+'/member-downloads'];
 const assertTasks=async()=>{
  assert.deepEqual(await tasks.locator('strong').allTextContents(),labels);
  assert.deepEqual(await tasks.locator('small').allTextContents(),descriptions);
  assert.deepEqual(await tasks.evaluateAll(nodes=>nodes.map(node=>new URL(node.href).pathname+new URL(node.href).hash)),paths);
  assert.deepEqual(await tasks.locator('.paid-access-task-number').allTextContents(),['01','02','03','04']);
  assert.deepEqual(await tasks.locator('.paid-access-task-arrow').allTextContents(),['↗','↗','↗','↗']);
  assert.match(await page.getByRole('status').innerText(),/Offer drafts stay private\.[\s\S]*Checkout is unavailable/);
 };
 const problems=[],compact=[];
 const inspect=async stage=>{
  for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[320,100],[390,100],[1440,100]]){
   await page.setViewportSize({width,height:950});await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await page.locator('.paid-access-home').evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent?.getClientRects().length||parent.closest('[hidden],script,style,option,nav,.visually-hidden'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
      const edge=(parent.closest('.paid-access-task,.paid-access-state,.paid-access-offer,.paid-access-empty,button,a')||root).getBoundingClientRect();
      if(rects.some(r=>r.left<edge.left-1||r.right>edge.right+1))outside.push(m[0]);
     }
    }
    for(const el of root.querySelectorAll('.paid-access-task-number,.paid-access-task-arrow,.paid-access-task strong,.paid-access-task small,.paid-access-offer .btn')){
     const r=el.getBoundingClientRect(),edge=el.closest('.paid-access-task,.paid-access-offer').getBoundingClientRect();
     if(!r.width||!r.height||r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1)outside.push(el.className||el.tagName);
    }
    const task=root.querySelector('.paid-access-task'),number=task.querySelector('.paid-access-task-number'),arrow=task.querySelector('.paid-access-task-arrow');
    return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,
     textWidth:task.querySelector('strong').getBoundingClientRect().width,
     titleSize:parseFloat(getComputedStyle(task.querySelector('strong')).fontSize),
     descriptionSize:parseFloat(getComputedStyle(task.querySelector('small')).fontSize),
     markerWidth:number.getBoundingClientRect().width,arrowSize:parseFloat(getComputedStyle(arrow).fontSize),
     padding:parseFloat(getComputedStyle(task).paddingInlineStart),
     columns:getComputedStyle(root.querySelector('.paid-access-task-grid')).gridTemplateColumns.split(' ').length};
   });
   if(report.words.length||report.outside.length||report.overflow>1)problems.push({stage,width,scale,...report});
   assert.equal(report.titleSize,scale===200?32:16);
   assert.ok(Math.abs(report.descriptionSize-(scale===200?27.2:13.6))<.1);
   assert.ok(Math.abs(report.markerWidth-(scale===200?73.6:36.8))<.1);
   assert.ok(Math.abs(report.arrowSize-(scale===200?35.2:17.6))<.1);
   if(scale===100){assert.equal(report.padding,width<640?16:20);assert.equal(report.columns,width<640?1:2);}
   if(scale===200&&[768,1024].includes(width))compact.push(report.columns);
  }
 };
 const empty=responses.at(-1).state;
 await assertTasks();await page.getByRole('heading',{name:'Create your first offer draft',exact:true}).waitFor();
 await inspect('empty');assert.equal(posts.length,0);assert.deepEqual((await fixture({path:base})).state,empty);
 await page.goto(origin+base+'/new');
 await page.getByLabel('Offer name',{exact:true}).fill('Professional workshop membership');
 await page.getByLabel('Price in USD',{exact:true}).fill('19.90');
 await page.getByLabel('How often members pay',{exact:true}).selectOption('monthly');
 await page.locator('input[name="pages[]"][value="'+ready.home+'"]').check();
 await keyboard(page,page.getByRole('button',{name:'Save and review draft',exact:true}));
 await page.getByRole('heading',{name:'Review offer draft',exact:true}).waitFor();
 await page.goto(origin+base);await page.getByRole('link',{name:'Professional workshop membership',exact:true}).waitFor();
 const saved=responses.at(-1).state;assert.equal(posts.length,1);assert.equal(saved.offers.length,1);
 await assertTasks();assert.equal(await page.getByRole('heading',{name:'Create your first offer draft',exact:true}).count(),0);
 const offer=page.locator('.paid-access-offer');
 assert.equal(await offer.locator('.paid-access-offer-label').innerText(),'PRIVATE DRAFT · VERSION 1');
 assert.equal(await offer.locator('p').last().innerText(),'19.90 USD · Monthly subscription');
 assert.equal(await offer.getByRole('link',{name:'Professional workshop membership',exact:true}).getAttribute('href'),base+'/1/review');
 await inspect('populated');assert.deepEqual((await fixture({path:base})).state,saved);
 await page.setViewportSize({width:1024,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 for(const task of await tasks.all()){
  for(let i=0;i<50&&!await task.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
  assert.ok(await task.evaluate(el=>el===document.activeElement&&el.getBoundingClientRect().height>=44&&getComputedStyle(el).outlineStyle!=='none'));
 }
 await keyboard(page,offer.getByRole('link',{name:'Review draft : Professional workshop membership',exact:true}));
 await page.getByRole('heading',{name:'Review offer draft',exact:true}).waitFor();
 await page.getByText('19.90 USD',{exact:true}).waitFor();await page.getByText(/Checkout is unavailable/).waitFor();
 assert.equal(posts.length,1);assert.deepEqual(responses.at(-1).state,saved);
 const denied=await fixture({path:base,customer:2});assert.equal(denied.status,404);
 assert.doesNotMatch(denied.body,/Professional workshop membership/);assert.deepEqual(denied.state,saved);
 assert.deepEqual(problems,[]);assert.deepEqual(compact,[1,1,1,1]);
});

for (const width of [320, 1200]) {
    test('A repriced offer requires a fresh choice in Builder without losing private edits at ' + width, async t => {
        const {page, context, fixture, ready, responses} = await environment(t, width, false, true);
        const created = await fixture({method: 'POST', path: base + '/new', form: {
            _csrf: 'paid-access-fixture', revision: '0', create_key: 'a'.repeat(32), name: 'Studio drawing',
            term: 'once', price: '5.00', pages: [String(ready.home)],
        }});
        assert.equal(created.status, 302);
        const url = origin + '/services/10/builder/pages/' + ready.home;
        await page.goto(url);
        const choice = page.getByLabel('Offer draft', {exact: true});
        const visibility = page.getByLabel('Who can see this?', {exact: true});
        // Private drafts must be text only. Remove the sample button and
        // inquiry form with the native editor before choosing member access.
        await page.locator('[name=button_label]').fill('');
        await page.locator('[name=button_url]').fill('');
        await page.locator('#form_enabled').uncheck();
        await visibility.selectOption('members');
        await choice.selectOption({label: 'Studio drawing · version 1'});
        await page.locator('#builder-access-copy').fill('Join the drawing club');
        await page.locator('#builder-page-title').fill('A private lesson');
        const pricing = await context.newPage();
        await pricing.goto(origin + base + '/1');
        await pricing.getByLabel('Price in USD', {exact: true}).fill('18.00');
        await pricing.getByLabel('How often members pay', {exact: true}).selectOption('monthly');
        await pricing.getByRole('button', {name: 'Save and review draft'}).press('Enter');
        await pricing.waitForURL(origin + base + '/1/review');
        const before = responses.at(-1).state;
        const save = page.locator('#builder-save-button');
        await save.press('Enter');
        await page.getByText(/The offer changed/).first().waitFor();
        assert.equal(responses.at(-1).status, 422);
        assert.deepEqual(responses.at(-1).state, before);
        assert.equal(await visibility.inputValue(), 'members');
        assert.equal(await choice.inputValue(), '');
        assert.equal(await page.locator('#builder-page-title').inputValue(), 'A private lesson');
        assert.equal(await page.locator('#builder-access-copy').inputValue(), 'Join the drawing club');
        if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.ok(await choice.evaluate(el => el.getBoundingClientRect().right <= innerWidth && el.offsetHeight >= 44));
        await choice.selectOption({label: 'Studio drawing · version 2'});
        await save.press('Enter');
        await page.getByRole('navigation', {name: 'Saved page access preview'}).waitFor();
        assert.equal(await choice.inputValue(), '1:2');
        assert.equal(await page.locator('#builder-page-title').inputValue(), 'A private lesson');
        const current = responses.at(-1).state;
        assert.deepEqual(current.revisions, before.revisions);
        assert.deepEqual(current.publication, before.publication);
    });
}
