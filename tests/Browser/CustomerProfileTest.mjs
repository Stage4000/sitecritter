import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const mascot = readFileSync(new URL('../../public/assets/sitecritter-guide-mascot.webp', import.meta.url));
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true }); });
after(async () => { await browser?.close(); });
async function profile(t, mode = 'profile') {
    const context = await browser.newContext(); t.after(() => context.close());
    await context.addInitScript(() => { window.fetch = undefined; });
    const page = await context.newPage(); page.setDefaultTimeout(5000);
    const posts = [];
    await context.route('**/*', route => {
        const request = route.request(); const url = new URL(request.url());
        assert.equal(url.origin, 'http://profile.test');
        if (url.pathname === '/assets/sitecritter-guide-mascot.webp') return route.fulfill({ contentType: 'image/webp', body: mascot });
        if (request.method() === 'POST') {
            posts.push(new URLSearchParams(request.postData()));
            return route.fulfill({ contentType: 'text/html', body: '<p>Saved synthetic account</p>' });
        }
        return route.fulfill({ contentType: 'text/html', body: readFileSync(resolve(process.env.BUILDER_TEST_HTML_DIR, mode + '.html'), 'utf8') });
    });
    await page.goto('http://profile.test/account');
    return { page, posts };
}
test('profile native validation and Enter submit send only scoped names and form tokens', { timeout: 20000 }, async t => {
    const { page, posts } = await profile(t);
    await page.locator('[name=full_name]').fill('');
    await page.getByRole('button', { name: 'Save names', exact: true }).click();
    assert.equal(posts.length, 0);
    await page.locator('[name=full_name]').fill('Edited Owner');
    await page.locator('[name=company_name]').press('Enter');
    await page.getByText('Saved synthetic account').waitFor();
    assert.equal(posts.length, 1);
    assert.deepEqual([...posts[0].keys()].sort(), ['_csrf', 'company_name', 'full_name', 'profile_identity', 'profile_version'].sort());
    assert.equal(posts[0].get('full_name'), 'Edited Owner');
    assert.equal(posts[0].get('profile_identity'), '1:1');
});
test('account password action opens the existing recovery route by keyboard without saving names', async t => {
    const { page, posts } = await profile(t);
    const link = page.getByRole('link', { name: 'Request a password reset link' });
    assert.equal(await link.getAttribute('href'), '/forgot-password');
    await link.focus();
    await page.keyboard.press('Enter');
    await page.waitForURL('http://profile.test/forgot-password');
    assert.equal(posts.length, 0);
});
for (const mode of ['profile', 'profile-failed']) {
    test(`${mode} canceled navigation preserves edits and explicit save suppresses the leave prompt`, { timeout: 20000 }, async t => {
        const { page, posts } = await profile(t, mode);
        if (mode === 'profile') await page.locator('[name=full_name]').fill('Unsaved Owner');
        else await page.locator('[name=full_name]').click();
        const dialogs = [];
        const canceled = new Promise(resolve => page.once('dialog', async dialog => { dialogs.push(dialog.type()); await dialog.dismiss(); resolve(); }));
        await page.getByRole('link', { name: 'Reload saved names' }).click({ noWaitAfter: true });
        await canceled;
        await page.waitForFunction(() => document.getElementById('profile-save-status').textContent.includes('Unsaved'));
        assert.equal(await page.locator('[name=full_name]').inputValue(), mode === 'profile' ? 'Unsaved Owner' : 'Synthetic Owner');
        assert.deepEqual(dialogs, ['beforeunload']);
        page.on('dialog', async dialog => { dialogs.push(dialog.type()); await dialog.dismiss(); });
        await page.getByRole('button', { name: 'Save names', exact: true }).click();
        await page.getByText('Saved synthetic account').waitFor();
        assert.equal(posts.length, 1); assert.equal(dialogs.length, 1);
    });
}

// The real MariaDB/controller test verifies this wire contract; these requests
// isolate browser state while replies are delayed, rejected or lost.
async function inlineProfile(t, respond, options = {}) {
    const context = await browser.newContext({ viewport: { width: options.width || 390, height: 844 } });
    t.after(() => context.close());
    const page = await context.newPage(); page.setDefaultTimeout(5000);
    const posts = []; let documents = 0;
    await context.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        assert.equal(url.origin, 'http://profile.test');
        if (url.pathname === '/assets/sitecritter-guide-mascot.webp') return route.fulfill({ contentType: 'image/webp', body: mascot });
        if (request.method() === 'POST') {
            assert.equal(request.headers().accept, 'application/json');
            const raw = request.postData();
            const values = Object.fromEntries([...raw.matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g)].map(match => [match[1], match[2]]));
            posts.push(values);
            if (respond) return respond(route, values, posts.length);
            return jsonReply(route, 200, { ok: true, profile: receipt(values) });
        }
        ++documents;
        const html = readFileSync(resolve(process.env.BUILDER_TEST_HTML_DIR, (options.mode || 'profile') + '.html'), 'utf8');
        return route.fulfill({ contentType: 'text/html; charset=utf-8', body: '<!doctype html><meta charset="utf-8"><span class="site-account-name">Synthetic Owner</span>' + html });
    });
    await page.goto('http://profile.test/account');
    await page.evaluate(() => { window.documentMarker = 'same document'; });
    return { page, posts, documents: () => documents };
}
const receipt = (values, version = 'b'.repeat(64)) => ({ identity: '1:1', version,
    full_name: values.full_name.trim(), company_name: values.company_name.trim() });
const jsonReply = (route, status, json) => route.fulfill({ status, contentType: 'application/json; charset=utf-8', body: JSON.stringify(json) });
const statusText = async page => page.locator('#profile-save-status').textContent();
const waitStatus = (page, text) => page.waitForFunction(text => document.getElementById('profile-save-status').textContent.includes(text), text);
const save = page => page.getByRole('button', { name: 'Save names', exact: true }).click();

for (const width of [390, 1440]) {
    test(`inline names save at ${width}px keeps document and acknowledges normalized names and next revision`, async t => {
        const { page, posts, documents } = await inlineProfile(t, undefined, { width });
        await page.locator('[name=full_name]').fill('  Saved Owner  ');
        await page.locator('[name=company_name]').press('Enter');
        await waitStatus(page, 'Account names saved.');
        assert.equal(documents(), 1);
        assert.equal(await page.evaluate(() => window.documentMarker), 'same document');
        assert.equal(await page.locator('[name=full_name]').inputValue(), 'Saved Owner');
        assert.equal(await page.locator('.site-account-name').textContent(), 'Saved Owner');
        assert.equal(await page.locator('[name=profile_version]').inputValue(), 'b'.repeat(64));
        assert.deepEqual(Object.keys(posts[0]).sort(), ['_csrf', 'company_name', 'full_name', 'profile_identity', 'profile_version'].sort());
        assert.equal(posts[0]._csrf, 'synthetic-profile-browser-token');
        await page.locator('[name=company_name]').fill('Next Business'); await save(page);
        await waitStatus(page, 'Account names saved.');
        assert.equal(posts[1].profile_version, 'b'.repeat(64));
        assert.equal(documents(), 1);
        assert.equal(await page.locator('#account-profile').getAttribute('aria-busy'), null);
    });
}

for (const outcome of ['confirmed','invalid']) {
    test('Keyboard save remains focused and unavailable during '+outcome+' acknowledgement', async t => {
        let release; const held = new Promise(resolve=>{release=resolve;});
        let entered; const started = new Promise(resolve=>{entered=resolve;});
        const {page,posts,documents}=await inlineProfile(t,async(route,values)=>{
            entered(); await held;
            return outcome==='confirmed' ? jsonReply(route,200,{ok:true,profile:receipt(values)})
                : jsonReply(route,422,{ok:false,errors:{full_name:'Use a valid name.'}});
        }, {width:320});
        await page.locator('[name=full_name]').fill('Edited Owner');
        const button=page.getByRole('button',{name:'Save names',exact:true});
        try {
            await button.press('Enter');
            await waitStatus(page,'Saving names');
            await started;
            assert.equal(await button.evaluate(el=>el===document.activeElement),true,'Keyboard focus must not jump back to the document while saving');
            assert.equal(await button.isDisabled(),true);
            await page.keyboard.press('Enter');
            await page.keyboard.press('Space');
            assert.equal(posts.length,1,'Pending saves never issue duplicate requests');
        } finally {release();}
        await waitStatus(page,outcome==='confirmed'?'Account names saved.':'Your edits are unsaved.');
        await page.waitForFunction(()=>document.getElementById('account-profile').getAttribute('aria-busy')===null);
        assert.equal(await button.isDisabled(),false);
        assert.equal(await button.evaluate(el=>el===document.activeElement),true);
        assert.equal(documents(),1);
        assert.equal(posts.length,1);
        assert.equal(await page.locator('[name=full_name]').inputValue(),'Edited Owner');
    });
}

test('one in-flight save preserves newer typing, focus and navigation warning until a later explicit save', async t => {
    let release; const held = new Promise(resolve => { release = resolve; });
    const { page, posts } = await inlineProfile(t, async (route, values, count) => {
        if (count === 1) await held;
        return jsonReply(route, 200, { ok: true, profile: receipt(values) });
    });
    await page.locator('[name=full_name]').fill('Earlier Owner'); await save(page);
    await page.waitForFunction(() => document.getElementById('account-profile').getAttribute('aria-busy') === 'true');
    assert.equal(await page.getByRole('button', { name: 'Save names', exact: true }).isDisabled(), true);
    await page.locator('[name=full_name]').fill('Newer Owner');
    await page.locator('[name=full_name]').press('Enter');
    assert.equal(posts.length, 1);
    release(); await waitStatus(page, 'newer edits are unsaved');
    assert.equal(await page.locator('[name=full_name]').inputValue(), 'Newer Owner');
    assert.equal(await page.locator('[name=full_name]').evaluate(el => el === document.activeElement), true);
    assert.equal(await page.locator('.site-account-name').textContent(), 'Earlier Owner');
    const dialog = new Promise(resolve => page.once('dialog', async dialog => { await dialog.dismiss(); resolve(); }));
    await page.getByRole('link', { name: 'Reload saved names' }).click({ noWaitAfter: true });
    await dialog;
    assert.equal(await page.locator('[name=full_name]').inputValue(), 'Newer Owner');
    await save(page); await waitStatus(page, 'Account names saved.');
    assert.equal(posts.length, 2); assert.equal(posts[1].full_name, 'Newer Owner');
});

test('conflict displays escaped current names without changing the draft; only a second explicit save uses the compared revision', async t => {
    const { page, posts } = await inlineProfile(t, (route, values, count) => count === 1
        ? jsonReply(route, 409, { ok: false, current: receipt({ full_name: 'Other tab', company_name: '<img src=x onerror=alert(1)>' }, 'c'.repeat(64)) })
        : jsonReply(route, 200, { ok: true, profile: receipt(values) }));
    await page.locator('[name=full_name]').fill('My Draft'); await save(page);
    await waitStatus(page, 'Review the saved names');
    assert.equal(await page.locator('[name=full_name]').inputValue(), 'My Draft');
    assert.equal(await page.locator('#profile-comparison').textContent(), 'Currently saved: Other tab · <img src=x onerror=alert(1)>.');
    assert.equal(await page.locator('#profile-comparison img').count(), 0); assert.equal(posts.length, 1);
    assert.equal(await page.locator('[name=profile_version]').inputValue(), 'c'.repeat(64));
    await save(page); await waitStatus(page, 'Account names saved.');
    assert.equal(posts[1].profile_version, 'c'.repeat(64));
});

test('validation attaches field errors without adopting a newer revision or discarding names', async t => {
    const { page } = await inlineProfile(t, route => jsonReply(route, 422, { ok: false, errors: { full_name: 'Use a valid name.' } }));
    await page.locator('[name=full_name]').fill('Invalid draft'); await save(page);
    await waitStatus(page, 'Your edits are unsaved.');
    assert.equal(await page.locator('[name=full_name]').getAttribute('aria-invalid'), 'true');
    assert.equal(await page.locator('#error-full_name').textContent(), 'Use a valid name.');
    assert.equal(await page.locator('[name=full_name]').inputValue(), 'Invalid draft');
    assert.equal(await page.locator('[name=profile_version]').inputValue(), 'a'.repeat(64));
});

for (const failure of ['401', '403', '419', '503', 'network', 'html', 'wrong-identity', 'bad-version']) {
    test(`inline ${failure} response retains draft and revision without retry or raw server details`, async t => {
        const { page, posts } = await inlineProfile(t, (route, values) => {
            if (failure === 'network') return route.abort('failed');
            if (failure === 'html') return route.fulfill({ contentType: 'text/html', body: '<p>PRIVATE DATABASE DETAIL</p>' });
            if (failure === 'wrong-identity' || failure === 'bad-version') {
                const snapshot = receipt(values); snapshot[failure === 'wrong-identity' ? 'identity' : 'version'] = 'invalid';
                return jsonReply(route, 200, { ok: true, profile: snapshot });
            }
            return jsonReply(route, Number(failure), { ok: false, message: 'PRIVATE DATABASE DETAIL' });
        });
        await page.locator('[name=full_name]').fill('Retained Draft'); await save(page);
        await page.waitForFunction(() => !document.getElementById('account-profile').hasAttribute('aria-busy'));
        assert.equal(await page.locator('[name=full_name]').inputValue(), 'Retained Draft');
        assert.equal(await page.locator('[name=profile_version]').inputValue(), 'a'.repeat(64));
        assert.equal(await page.locator('#profile-feedback').isVisible(), true);
        assert.equal((await page.locator('body').textContent()).includes('PRIVATE DATABASE DETAIL'), false);
        assert.equal(await page.locator('.site-account-name').textContent(), 'Synthetic Owner');
        assert.equal(posts.length, 1);
    });
}

const freshToken = 'e'.repeat(64);
const accountConfirmed = { ok: true, identity: '1:1', csrf: freshToken };

test('keyboard reconnection preserves the revision, checks once and waits for an explicit save', async t => {
    const { page, posts, documents } = await inlineProfile(t, (route, values, count) => {
        if (count === 1) return jsonReply(route, 401, { ok: false });
        if (count === 2) return jsonReply(route, 409, { ok: false, current: receipt({
            full_name: 'Other tab', company_name: 'Saved Company',
        }) });
        return jsonReply(route, 200, { ok: true, profile: receipt(values) });
    }, { width: 320 });
    await page.evaluate(() => document.body.insertAdjacentHTML('afterbegin',
        '<nav class="site-header"><form method="post" action="/logout"><input type="hidden" name="_csrf" value="old"></form></nav>'));
    const owner = page.locator('[name=full_name]');
    const signIn = page.getByRole('link', { name: 'Sign in (new tab)' });
    const check = page.getByRole('button', { name: 'Check account' });
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const requests = [];
    await page.route('http://profile.test/account', async route => {
        if (route.request().method() !== 'GET') return route.fallback();
        requests.push(route.request());
        await gate;
        return jsonReply(route, 200, accountConfirmed);
    });
    await owner.fill('Kept draft');
    await page.getByRole('button', { name: 'Save names' }).press('Enter');
    await signIn.waitFor();
    assert.equal(await page.locator('#profile-resume-title').evaluate(el => el === document.activeElement), true);
    await page.keyboard.press('Tab');
    assert.equal(await signIn.evaluate(el => el === document.activeElement), true);
    assert.equal(await signIn.getAttribute('href'), '/login');
    assert.equal(await signIn.getAttribute('target'), '_blank');
    assert.equal(await signIn.getAttribute('rel'), 'noopener noreferrer');
    await page.keyboard.press('Tab');
    assert.equal(await check.evaluate(el => el === document.activeElement), true);
    try {
        await page.keyboard.press('Space');
        await page.locator('#profile-check[aria-disabled=true]').waitFor();
        await page.keyboard.press('Enter');
        await owner.fill('Still typing');
        await owner.press('Enter');
        assert.equal(await page.locator('#profile-actions').isHidden(), true);
    } finally { release(); }
    await waitStatus(page, 'Account confirmed');
    assert.equal(requests.length, 1);
    assert.equal(requests[0].headers()['x-sitecritter-profile'], '1:1');
    assert.equal(requests[0].headers().accept, 'application/json');
    assert.equal(requests[0].postData(), null);
    assert.equal(await owner.evaluate(el => el === document.activeElement), true);
    assert.equal(await owner.inputValue(), 'Still typing');
    assert.equal(await page.locator('nav [name=_csrf]').inputValue(), freshToken);
    assert.equal(posts.length, 1);
    assert.equal(await page.locator('[data-profile-discard]').isDisabled(), true);
    await save(page);
    await waitStatus(page, 'Review the saved names');
    assert.equal(posts[1].profile_version, posts[0].profile_version);
    assert.equal(posts[1]._csrf, freshToken);
    assert.match(await page.locator('#profile-comparison').innerText(), /Saved Company/);
    assert.equal(await owner.inputValue(), 'Still typing');
    await save(page);
    await waitStatus(page, 'Account names saved.');
    assert.equal(posts[2].profile_version, 'b'.repeat(64));
    assert.equal(documents(), 1);
});

test('stale session checks reject other accounts and malformed replies without exposing data or sending edits', async t => {
    const { page, posts } = await inlineProfile(t, route => jsonReply(route, 419, { ok: false }));
    const replies = [
        [401, { ok: false }], [403, { ok: false }], [503, { ok: false }],
        [200, { ...accountConfirmed, identity: '2:1' }], [200, { ...accountConfirmed, csrf: 'bad' }],
    ];
    await page.route('http://profile.test/account', route => {
        if (route.request().method() !== 'GET') return route.fallback();
        if (!replies.length) return route.fulfill({ contentType: 'text/html', body: 'PRIVATE RESPONSE' });
        const [code, result] = replies.shift();
        return jsonReply(route, code, { ...result, message: 'PRIVATE RESPONSE' });
    });
    await page.locator('[name=company_name]').fill('Never replay');
    await save(page);
    const check = page.getByRole('button', { name: 'Check account' });
    await check.waitFor();
    for (const hint of ['Sign in to the same', 'original account', ...Array(4).fill('Couldn’t check')]) {
        await check.press('Enter');
        await page.locator('#profile-check:not([aria-disabled])').waitFor();
        assert.ok((await page.locator('#profile-resume-help').innerText()).includes(hint));
        assert.equal(await page.locator('#profile-actions').isHidden(), true);
        assert.equal(await page.locator('#account-profile [name=_csrf]').inputValue(), posts[0]._csrf);
        assert.equal(await page.locator('[name=company_name]').inputValue(), 'Never replay');
        assert.doesNotMatch(await page.locator('body').innerText(), /PRIVATE RESPONSE/);
    }
    assert.equal(replies.length, 0);
    assert.equal(posts.length, 1);
});

test('restored pages reject an account check that was pending before navigation', async t => {
    const { page, posts } = await inlineProfile(t, route => jsonReply(route, 403, { ok: false }));
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('http://profile.test/account', async route => {
        if (route.request().method() !== 'GET') return route.fallback();
        await gate;
        try { await jsonReply(route, 200, accountConfirmed); } catch { /* Aborted on history restoration. */ }
    });
    await page.locator('[name=full_name]').fill('Kept');
    await save(page);
    await page.getByRole('button', { name: 'Check account' }).press('Enter');
    try {
        await page.locator('#profile-check[aria-disabled=true]').waitFor();
        await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
    } finally { release(); }
    await page.getByText(/account check stopped/).waitFor();
    assert.equal(await page.locator('#profile-check').getAttribute('aria-disabled'), null);
    assert.equal(await page.locator('#account-profile [name=_csrf]').inputValue(), posts[0]._csrf);
    assert.equal(await page.locator('#profile-actions').isHidden(), true);
    assert.equal(posts.length, 1);
});

test('lost acknowledgement allows an explicit identical retry using the original revision', async t => {
    const { page, posts } = await inlineProfile(t, (route, values, count) => count === 1
        ? route.abort('failed') : jsonReply(route, 200, { ok: true, profile: receipt(values) }));
    await page.locator('[name=full_name]').fill('Possibly Committed'); await save(page);
    await waitStatus(page, 'Save unconfirmed');
    await save(page); await waitStatus(page, 'Account names saved.');
    assert.deepEqual(posts[0], posts[1]);
});

test('simulated persisted pageshow cannot adopt a delayed acknowledgement from before restoration', async t => {
    let release; const held = new Promise(resolve => { release = resolve; });
    const { page } = await inlineProfile(t, async (route, values) => {
        await held;
        try { await jsonReply(route, 200, { ok: true, profile: receipt(values) }); } catch { /* restored page aborted the old request */ }
    });
    await page.locator('[name=full_name]').fill('Pending Owner'); await save(page);
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
    await page.locator('[name=full_name]').fill('Restored Draft'); release();
    await page.waitForFunction(() => !document.getElementById('account-profile').hasAttribute('aria-busy'));
    assert.equal(await page.locator('[name=full_name]').inputValue(), 'Restored Draft');
    assert.equal(await page.locator('[name=profile_version]').inputValue(), 'a'.repeat(64));
    assert.equal((await statusText(page)).includes('Unsaved'), true);
});

test('validation of an earlier submission does not mark newer typing invalid', async t => {
    let release; const held = new Promise(resolve => { release = resolve; });
    const { page } = await inlineProfile(t, async route => {
        await held;
        return jsonReply(route, 422, { ok: false, errors: { full_name: 'Earlier name was invalid.' } });
    });
    await page.locator('[name=full_name]').fill('Earlier invalid'); await save(page);
    await page.locator('[name=full_name]').fill('Newer valid'); release();
    await waitStatus(page, 'Your edits are unsaved.');
    assert.equal(await page.locator('[name=full_name]').inputValue(), 'Newer valid');
    assert.equal(await page.locator('[name=full_name]').getAttribute('aria-invalid'), null);
    assert.equal(await page.locator('#error-full_name').isVisible(), false);
    assert.equal(await page.locator('[name=profile_version]').inputValue(), 'a'.repeat(64));
});

test('billing cards keep each service link and payment action attached to the matching invoice', async t => {
    const { page, posts } = await profile(t, 'billing-context');
    const unpaid = page.locator('#invoice-201');
    const history = page.locator('#invoice-202');
    const unresolved = page.locator('#invoice-203');
    const destination = unpaid.getByRole('link', { name: 'Studio <North>', exact: true });
    assert.equal(await destination.getAttribute('href'), '/services/10');
    await destination.focus();
    assert.equal(await destination.evaluate(el => document.activeElement === el), true);
    assert.equal(await history.getByRole('link', { name: 'Workshop mail', exact: true }).getAttribute('href'), '/services/11');
    assert.equal(await history.getByRole('button', { name: 'Pay with Stripe' }).count(), 0);
    assert.equal(await unresolved.locator('a[href^="/services/"]').count(), 0, 'An ambiguous invoice has no guessed service link');
    assert.equal(await unresolved.getByRole('link', {name:'Review charges for invoice #203',exact:true}).getAttribute('href'),'/billing/invoices/203');
    assert.equal(await unpaid.getByRole('button', { name: 'Pay with Stripe' }).evaluate(el => el.form.elements.invoice_id.value), '201');
    assert.equal(await unresolved.getByRole('button', { name: 'Pay with Stripe' }).evaluate(el => el.form.elements.invoice_id.value), '203');
    assert.equal(posts.length, 0);
});

for(const width of [390,1280])test('discarding account-name edits restores confirmed fields locally at '+width+'px',async t=>{
    const {page,posts,documents}=await inlineProfile(t,null,{width});
    const discard=page.locator('[data-profile-discard]');
    assert.equal(await discard.isHidden(),true);
    assert.equal(await discard.isDisabled(),true);
    const original=await page.locator('[name=full_name]').inputValue();
    await page.locator('[name=full_name]').fill('New draft');
    await page.locator('[name=company_name]').fill('Another business');
    assert.equal(await discard.isVisible(),true);
    await page.keyboard.press('Tab');await discard.focus();
    assert.ok((await discard.boundingBox()).height>=44);
    await discard.press('Enter');await waitStatus(page,'No changes were saved.');
    assert.equal(await page.locator('[name=full_name]').inputValue(),original);
    assert.equal(await page.locator('[name=company_name]').inputValue(),'Synthetic Business');
    assert.equal(await discard.isHidden(),true);
    assert.equal(await discard.isDisabled(),true);
    assert.equal(posts.length,0);assert.equal(documents(),1);
    assert.equal(await page.locator('[name=profile_version]').inputValue(),'a'.repeat(64));
});

test('discard uses a confirmed conflict snapshot and clears validated field errors without saving',async t=>{
    const {page,posts}=await inlineProfile(t,route=>jsonReply(route,409,{ok:false,current:receipt({full_name:'Other tab',company_name:'Saved Company'},'c'.repeat(64))}));
    await page.locator('[name=full_name]').fill('My draft');await save(page);await waitStatus(page,'Review the saved names');
    await page.getByRole('button',{name:'Discard unsaved edits',exact:true}).click();
    assert.equal(await page.locator('[name=full_name]').inputValue(),'Other tab');
    assert.equal(await page.locator('[name=company_name]').inputValue(),'Saved Company');
    assert.equal(await page.locator('[name=profile_version]').inputValue(),'c'.repeat(64));
    assert.equal(posts.length,1);
});
test('discard after a rejected validation clears its errors and retains the confirmed baseline',async t=>{
    const {page,posts}=await inlineProfile(t,route=>jsonReply(route,422,{ok:false,errors:{full_name:'Invalid name.'}}));
    await page.locator('[name=full_name]').fill('Rejected draft');await save(page);await waitStatus(page,'Your edits are unsaved.');
    await page.getByRole('button',{name:'Discard unsaved edits',exact:true}).click();
    assert.equal(await page.locator('[name=full_name]').inputValue(),'Synthetic Owner');
    assert.equal(await page.locator('[name=full_name]').getAttribute('aria-invalid'),null);
    assert.equal(await page.locator('#error-full_name').textContent(),'');
    assert.equal(posts.length,1);
});
test('discard cannot race a pending save and later restores its confirmed receipt rather than original page data',async t=>{
    let release;const gate=new Promise(resolve=>release=resolve);
    const {page,posts}=await inlineProfile(t,async(route,values)=>{await gate;return jsonReply(route,200,{ok:true,profile:receipt(values)});});
    await page.locator('[name=full_name]').fill('Sent names');await save(page);
    const discard=page.getByRole('button',{name:'Discard unsaved edits',exact:true});
    try {
        await waitStatus(page,'Saving names');
        assert.equal(await discard.isDisabled(),true);
        await discard.evaluate(el=>el.click());
        await page.locator('[name=full_name]').fill('Newer unsaved names');
    } finally {release();}
    await waitStatus(page,'Earlier names saved');
    await discard.click();
    assert.equal(await page.locator('[name=full_name]').inputValue(),'Sent names');
    assert.equal(await page.locator('[name=profile_version]').inputValue(),'b'.repeat(64));
    assert.equal(posts.length,1);
});
test('unconfirmed account saves keep discard fenced through validation until a confirmed snapshot returns',async t=>{
    const {page,posts}=await inlineProfile(t,(route,values,count)=>count===1?route.abort('failed'):count===2
        ?jsonReply(route,422,{ok:false,errors:{full_name:'Review names.'}})
        :jsonReply(route,409,{ok:false,current:receipt({full_name:'Confirmed Owner',company_name:'Confirmed Company'},'c'.repeat(64))}));
    await page.locator('[name=full_name]').fill('Keep uncertain draft');await save(page);await waitStatus(page,'Save unconfirmed.');
    const discard=page.getByRole('button',{name:'Discard unsaved edits',exact:true});
    assert.equal(await discard.isDisabled(),true);
    assert.equal(await page.locator('#profile-discard-help').isVisible(),true);
    await save(page);await waitStatus(page,'Your edits are unsaved.');
    assert.equal(await discard.isDisabled(),true);
    await save(page);await waitStatus(page,'Review the saved names');
    await discard.click();
    assert.equal(await page.locator('[name=full_name]').inputValue(),'Confirmed Owner');
    assert.equal(posts.length,3);
});
test('native unconfirmed renders require reload and no-JavaScript keeps the existing reload link',async t=>{
    const {page}=await inlineProfile(t,null,{mode:'profile-failed'});
    assert.equal(await page.getByRole('button',{name:'Discard unsaved edits',exact:true}).isDisabled(),true);
    const context=await browser.newContext({javaScriptEnabled:false});t.after(()=>context.close());
    const native=await context.newPage();
    await context.route('**/*',route=>new URL(route.request().url()).pathname==='/assets/sitecritter-guide-mascot.webp'
        ?route.fulfill({contentType:'image/webp',body:mascot})
        :route.fulfill({contentType:'text/html',body:readFileSync(resolve(process.env.BUILDER_TEST_HTML_DIR,'profile.html'),'utf8')}));
    await native.goto('http://profile.test/account');
    assert.equal(await native.getByRole('button',{name:'Discard unsaved edits',exact:true}).count(),0);
    assert.equal(await native.getByRole('link',{name:'Reload saved names',exact:true}).getAttribute('href'),'/account');
    assert.equal(await native.getByRole('link',{name:'Request a password reset link'}).getAttribute('href'),'/forgot-password');
});

test('profile guide is optional and the real workspace CSS reflows at 320px with 200% text', async t => {
    const context = await browser.newContext({ viewport: { width: 320, height: 900 } });
    t.after(() => context.close());
    const html = readFileSync(resolve(process.env.BUILDER_TEST_HTML_DIR, 'profile.html'), 'utf8');
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        assert.equal(url.origin, 'http://profile.test');
        if (url.pathname === '/assets/sitecritter-guide-mascot.webp')
            return route.fulfill({ contentType: 'image/webp', body: mascot });
        return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><meta name="viewport" content="width=device-width, initial-scale=1"><main id="sitecritter-app-main">' + html + '</main>' });
    });
    const page = await context.newPage();
    await page.goto('http://profile.test/account');
    for (const path of [process.env.FORMS_BOOTSTRAP_CSS,
        new URL('../../public/assets/app.css', import.meta.url),
        new URL('../../public/assets/panel-product.css', import.meta.url)]) {
        await page.addStyleTag({ content: readFileSync(path, 'utf8') });
    }
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    assert.equal(await page.getByRole('button', { name: 'Save names', exact: true }).isVisible(), true);
    assert.equal(await page.locator('[data-profile-discard]').isHidden(), true);
    const guide = page.locator('.site-account-guide');
    assert.equal(await guide.getAttribute('open'), null);
    await guide.locator('summary').focus();
    await guide.locator('summary').press('Enter');
    assert.notEqual(await guide.getAttribute('open'), null);
    assert.match(await guide.textContent(), /sign-in and billing email stay as shown above/);
});

for (const width of [390,1280]) test('Native Back restores exact unsaved names and their discard state at '+width+'px',async t=>{
    const {page,posts}=await inlineProfile(t,null,{width});
    // Route the existing password recovery link to a separate document.
    await page.route('http://profile.test/forgot-password',route=>route.fulfill({contentType:'text/html',body:'<h1>Other account page</h1>'}));
    const owner=page.locator('[name=full_name]'),company=page.locator('[name=company_name]');
    const reset=page.getByRole('link',{name:'Request a password reset link'});
    const discard=page.locator('[data-profile-discard]');
    const dialogs=[];
    let dismissNext=false, canceled;
    const canceledLeave=new Promise(resolve=>canceled=resolve);
    page.on('dialog',async dialog=>{
        dialogs.push(dialog.type());
        if (dismissNext) {await dialog.dismiss();canceled();} else await dialog.accept();
    });
    await owner.fill('Unsaved restored owner');
    await company.fill('Unsaved restored business');
    await reset.focus();await page.keyboard.press('Enter');
    await page.getByRole('heading',{name:'Other account page'}).waitFor();
    assert.deepEqual(dialogs,['beforeunload']);
    await page.goBack();
    await page.waitForLoadState('load');
    await page.waitForFunction(()=>document.querySelector('[name=company_name]').value==='Unsaved restored business');
    assert.equal(await page.evaluate(()=>window.documentMarker),undefined,'A newly loaded history document, not BFCache');
    assert.equal(await owner.inputValue(),'Unsaved restored owner');
    assert.equal(await company.inputValue(),'Unsaved restored business');
    assert.equal(await page.locator('[name=profile_version]').inputValue(),'a'.repeat(64));
    assert.equal(await page.locator('.site-account-name').textContent(),'Synthetic Owner');
    assert.match(await statusText(page),/Unsaved account edits/);
    assert.equal(await discard.isVisible(),true);
    assert.equal(await discard.isDisabled(),false);
    assert.equal(posts.length,0);
    dismissNext=true;
    await reset.focus();await page.keyboard.press('Enter');
    await canceledLeave;
    assert.equal(page.url(),'http://profile.test/account');
    assert.deepEqual(dialogs,['beforeunload','beforeunload']);
    assert.equal(await owner.inputValue(),'Unsaved restored owner');
    assert.equal(await company.inputValue(),'Unsaved restored business');
    dismissNext=false;
    await discard.focus();await page.keyboard.press('Enter');
    await waitStatus(page,'No changes were saved.');
    assert.equal(await owner.inputValue(),'Synthetic Owner');
    assert.equal(await company.inputValue(),'Synthetic Business');
    assert.equal(await owner.evaluate(el=>el===document.activeElement),true);
    assert.equal(await discard.isHidden(),true);
    assert.equal(posts.length,0);
    await reset.focus();await page.keyboard.press('Enter');
    await page.getByRole('heading',{name:'Other account page'}).waitFor();
    assert.deepEqual(dialogs,['beforeunload','beforeunload']);
    await page.goBack();
    await page.waitForLoadState('load');
    assert.equal(await owner.inputValue(),'Synthetic Owner');
    assert.equal(await company.inputValue(),'Synthetic Business');
    assert.equal(await statusText(page),'No unsaved account edits.');
    assert.equal(await discard.isHidden(),true);
    assert.equal(posts.length,0);
});
