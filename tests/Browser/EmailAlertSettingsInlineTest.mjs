import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { EventEmitter, once } from 'node:events';
import { readFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { test, before, after } from 'node:test';
import { fileURLToPath, pathToFileURL } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin = 'https://platform.example.test';
const path = '/services/10/forms/email-settings';
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
assert.match(bootstrap.slice(0,250), /Bootstrap[ \t]+v5\.3\.3\b/);
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, { width = 1200, theme = 'light', javascript = true, enhancement = true, textScale = 1 } = {}) {
    const child = spawn('php', [fileURLToPath(new URL('./forms-receipt-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    const completion = once(child, 'exit');
    let stderr = '', pending = Promise.resolve();
    child.stderr.on('data', bytes => { stderr += bytes; });
    const fixture = input => {
        const next = pending.then(async () => {
            child.stdin.write(JSON.stringify({ method:'GET', path, customer:1, ...input }) + '\n');
            const line = await lines.next(); assert.equal(line.done, false, stderr); return JSON.parse(line.value);
        });
        pending = next.catch(() => {}); return next;
    };
    await fixture({});
    const context = await browser.newContext({ viewport:{width,height:950}, javaScriptEnabled:javascript, colorScheme: javascript ? (theme === 'dark' ? 'light' : 'dark') : theme });
    await context.addInitScript(theme => localStorage.setItem('sitecritter:appearance', theme), theme);
    const controls = { customer:1, failAudit:false, hold:null, mode:'normal', posts:[], postEvents:new EventEmitter(), documents:0 };
    const pages = new Set();
    context.on('page', page => { pages.add(page); page.on('dialog', dialog => dialog.dismiss()); });
    t.after(async () => {
        for (const page of pages) await page.close();
        await context.unrouteAll({behavior:'wait'});
        await context.close(); await pending;
        child.stdin.end(); const [code] = await completion; assert.equal(code,0,stderr);
    });
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin, origin, 'Only routed fixture requests');
        if (url.pathname === '/favicon.ico') return route.fulfill({status:204});
        if (url.pathname === '/assets/email-alert-save.js' && !enhancement) return route.abort();
        if (/^\/assets\/(app\.css|panel-product\.css|forms-settings\.js|email-alert-save\.js|sitecritter-guide-mascot\.webp)$/.test(url.pathname)) {
            return route.fulfill({contentType:url.pathname.endsWith('.js')?'text/javascript':url.pathname.endsWith('.css')?'text/css':'image/webp',body:url.pathname === '/assets/app.css' ? readFileSync(new URL('../../public'+url.pathname,import.meta.url),'utf8') + '\nhtml { font-size: ' + (textScale*100) + '%; }' : readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        }
        assert.equal(url.pathname,path);
        if(req.isNavigationRequest()) controls.documents++;
        const isPost=req.method()==='POST';
        const mode=controls.mode;
        const result=await fixture({method:req.method(),form:Object.fromEntries(new URLSearchParams(req.postData()||'')),customer:controls.customer,failAudit:isPost&&controls.failAudit,server:{HTTP_ACCEPT:req.headers().accept||''}});
        if(isPost) {
            controls.posts.push(result);
            controls.postEvents.emit('recorded');
            if(controls.hold) await controls.hold;
            if(mode==='lost') return route.abort();
            if(mode==='malformed') return route.fulfill({contentType:'application/json',body:'{"ok":true}'});
            if(mode==='wrong-scope') { const value=JSON.parse(result.body);value.snapshot.identity='2:2:10:20';result.body=JSON.stringify(value); }
            if(mode==='html') return route.fulfill({contentType:'text/html',body:'<p>Sign in</p>'});
        }
        if(result.location) return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+new URL(result.location,origin).href},body:''});
        return route.fulfill({status:result.status,headers:{'content-type':'text/html',...result.headers},body:result.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(6000);await page.goto(origin+path);
    const recipient=page.getByRole('textbox',{name:'Where should email alerts go?'});
    const save=page.getByRole('button',{name:'Save email settings'});
    const status=page.locator('#forms-settings-status');
    if(javascript&&enhancement) await page.waitForSelector('form[data-inline-active=true]');
    const saved=async(text='Email settings are saved.')=>{await page.waitForFunction(text=>document.querySelector('#forms-settings-status').textContent===text,text);};
    return {page,context,fixture,controls,recipient,save,status,saved};
}
async function waitPosts(controls, count) {
    const signal = AbortSignal.timeout(12000);
    while (controls.posts.length < count) {
        try {
            await once(controls.postEvents, 'recorded', {signal});
        } catch (error) {
            if (!signal.aborted) throw error;
            assert.fail(`Fixture received ${controls.posts.length} of ${count} expected POSTs.`);
        }
    }
    assert.equal(controls.posts.length, count);
}
async function paused(page) { await page.waitForSelector('[data-save-paused=true]'); assert.equal(await page.getByRole('button',{name:'Save email settings'}).isDisabled(),true);assert.equal(await page.locator('[data-settings-recovery]').isVisible(),true); }

for(const [width,theme] of [[360,'light'],[1200,'dark']]) test(`Explicit inline save at ${width}px in ${theme} retains document and announces confirmation`,async t=>{
    const e=await environment(t,{width,theme});
    const token=await e.page.evaluate(()=>window.fixtureDocumentToken=crypto.randomUUID());
    await e.recipient.fill('  owner@example.invalid  ');await e.save.click();await e.saved();
    assert.equal(await e.page.evaluate(()=>window.fixtureDocumentToken),token);
    assert.equal(e.controls.documents,1);assert.equal(e.controls.posts.length,1);
    assert.equal(await e.recipient.inputValue(),'owner@example.invalid');
    assert.equal(await e.page.locator('[name=revision]').inputValue(),'1');
    assert.equal(await e.page.locator('[data-sending-inactive]').isVisible(),true);
    assert.equal(e.controls.posts[0].state.jobs,0);
    await e.page.keyboard.press('Tab');await e.save.focus();
    const style=await e.save.evaluate(el=>{const c=getComputedStyle(el);return {color:c.color,bg:c.backgroundColor,height:el.getBoundingClientRect().height,outline:c.outlineWidth};});
    assert.ok(style.height>=44);assert.notEqual(style.color,style.bg);assert.notEqual(style.outline,'0px');
    const contrasts=await e.page.evaluate(()=>{
        const rgb=s=>{const n=s.match(/[\d.]+/g).map(Number);return [n[0],n[1],n[2],n[3]??1];};
        const blend=(a,b)=>a.slice(0,3).map((n,i)=>n*a[3]+b[i]*(1-a[3]));
        const bg=el=>{if(!el)return [255,255,255];const c=rgb(getComputedStyle(el).backgroundColor);return c[3]===1?c.slice(0,3):blend(c,bg(el.parentElement));};
        const lum=c=>{const n=c.map(x=>x/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return n[0]*.2126+n[1]*.7152+n[2]*.0722;};
        return [...document.querySelectorAll('.site-alert-settings h1,.email-alert-summary span,.email-alert-summary strong,.email-settings-form label,.email-settings-form input[type=email],.email-settings-form button,.settings-notice:not([hidden]),#forms-settings-status')].map(el=>{const b=bg(el),a=lum(b),c=lum(blend(rgb(getComputedStyle(el).color),b));return {text:el.textContent,ratio:(Math.max(a,c)+.05)/(Math.min(a,c)+.05)};});
    });
    for(const c of contrasts) assert.ok(c.ratio>=4.5,JSON.stringify(c));

    if(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR) { mkdirSync(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR,{recursive:true});await e.page.screenshot({path:resolve(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR,`${width}-${theme}.png`),fullPage:true}); }
});
test('Typing during a save remains unsaved; duplicate submit is suppressed',async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try {
        await e.recipient.fill('first@example.invalid');await e.save.click();await waitPosts(e.controls,1);
        await e.recipient.fill('newer@example.invalid');await e.page.locator('form.email-settings-form').evaluate(form=>form.requestSubmit());
        assert.equal(e.controls.posts.length,1);assert.equal(await e.save.isDisabled(),true);
    } finally { release(); }
    await e.saved('You have unsaved email settings. Choose Save email settings when ready.');
    assert.equal(await e.recipient.inputValue(),'newer@example.invalid');
    await e.save.click();await e.saved();assert.equal(e.controls.posts.length,2);assert.equal(e.controls.posts[1].settings[0].revision,2);
});
test('Validation identifies the address without a reload and permits a corrected explicit save',async t=>{
    const e=await environment(t);await e.page.getByLabel('Request email alerts for new messages').check();await e.save.click();
    await e.page.waitForSelector('#alert-recipient[aria-invalid=true]');assert.equal(e.controls.posts[0].status,422);assert.equal(e.controls.documents,1);
    await e.recipient.fill('owner@example.invalid');await e.save.click();await e.saved();assert.equal(e.controls.posts[1].settings[0].enabled,1);
});
for (const javascript of [true, false]) {
    test(`Rejected alert settings offer keyboard correction beside Save at 320px with double text (${javascript ? 'inline' : 'native'})`, async t => {
        const {page, recipient, save, controls} = await environment(t, {width:320, textScale:2, javascript});
        await page.setViewportSize({width:320, height:671});
        const requested = page.getByRole('checkbox', {name:'Request email alerts for new messages'});
        await requested.press('Space');
        await save.press('Enter');
        const problem = page.locator('[data-settings-feedback]');
        await problem.waitFor();
        assert.equal(controls.posts[0].status,422);
        assert.equal(controls.posts[0].settingsAudits,0);
        assert.equal(controls.posts[0].state.jobs,0);
        assert.equal(await requested.isChecked(),true);
        assert.equal(await recipient.getAttribute('aria-invalid'),'true');
        assert.match(await problem.innerText(),/Enter an email address/);
        const focus = javascript ? save : problem;
        await focus.and(page.locator(':focus')).waitFor();
        const correction = problem.getByRole('link',{name:'Edit address'});
        await page.waitForFunction(() => {
            const notice = document.querySelector('[data-settings-feedback]').getBoundingClientRect();
            const focus = document.activeElement.getBoundingClientRect();
            return notice.top >= 0 && notice.bottom <= innerHeight && focus.top >= 0 && focus.bottom <= innerHeight;
        });
        assert.ok(await correction.evaluate(link => link.getBoundingClientRect().height >= 44));
        assert.ok(await page.locator('.email-checkbox span').evaluate(label => {
            const text=label.firstChild;
            const word=document.createRange();
            return [...text.data.matchAll(/[a-z]+/gi)].every(match => {
                word.setStart(text,match.index);
                word.setEnd(text,match.index+match[0].length);
                return word.getClientRects().length===1;
            });
        }), 'The request label can wrap below its checkbox without breaking words');
        await page.keyboard.press('Tab');
        assert.equal(await correction.evaluate(link => link === document.activeElement),true);
        await page.keyboard.press('Enter');
        await recipient.and(page.locator(':focus')).waitFor();
        await page.waitForFunction(() => {
            const field = document.querySelector('#alert-recipient').getBoundingClientRect();
            return field.top >= 0 && field.bottom <= innerHeight;
        });
        assert.equal(controls.posts.length,1);
        await page.keyboard.type('frontdesk@example.invalid');
        await save.press('Enter');
        await page.locator('[data-confirmed-alert-recipient]').filter({hasText:'frontdesk@example.invalid'}).waitFor();
        assert.equal(controls.posts.length,2);
        assert.equal(controls.posts[1].settings[0].enabled,1);
        assert.equal(controls.posts[1].settingsAudits,1);
        assert.equal(controls.posts[1].state.jobs,0);
        assert.equal(await problem.isVisible(),false);
        assert.equal(await recipient.getAttribute('aria-invalid'),null);
    });
}

test('A competing tab pauses the stale draft and requires applying the remaining edit in a fresh tab',async t=>{
    const e=await environment(t);await e.recipient.fill('my-edit@example.invalid');
    await e.fixture({method:'POST',form:{_csrf:'fixture-forms-token',settings_identity:'1:1:10:20',revision:'0',recipient:'other-tab@example.invalid'}});
    await e.save.click();await paused(e.page);assert.equal(await e.recipient.inputValue(),'my-edit@example.invalid');assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
    assert.match(await e.page.locator('[data-settings-comparison]').innerText(),/other-tab@example.invalid/);
    const popupPromise=e.page.waitForEvent('popup');await e.page.getByRole('link',{name:'Open a fresh copy in a new tab'}).click();const fresh=await popupPromise;await fresh.waitForSelector('form[data-inline-active=true]');
    assert.equal(await fresh.evaluate(()=>window.opener),null);assert.equal(await fresh.locator('#alert-recipient').inputValue(),'other-tab@example.invalid');
    await fresh.locator('#alert-recipient').fill('my-edit@example.invalid');await fresh.getByRole('button',{name:'Save email settings'}).click();await fresh.waitForFunction(()=>document.querySelector('#forms-settings-status').textContent==='Email settings are saved.');
    assert.equal(await e.save.isDisabled(),true);assert.equal(await e.recipient.inputValue(),'my-edit@example.invalid');
});
for(const mode of ['lost','malformed','wrong-scope','html']) test(`Unconfirmed ${mode} response retains draft and pauses retries`,async t=>{
    const e=await environment(t);e.controls.mode=mode;await e.recipient.fill('saved-on-server@example.invalid');await e.save.click();await paused(e.page);
    assert.equal(await e.recipient.inputValue(),'saved-on-server@example.invalid');assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
    await e.page.locator('form.email-settings-form').evaluate(form=>form.requestSubmit());assert.equal(e.controls.posts.length,1);
    const fresh=await e.fixture({});assert.equal(fresh.settings[0].recipient,'saved-on-server@example.invalid');assert.equal(fresh.settingsAudits,1);
});
test('An audit failure or changed customer does not overwrite the draft or claim success',async t=>{
    const e=await environment(t);e.controls.failAudit=true;await e.recipient.fill('retained@example.invalid');await e.save.click();await paused(e.page);
    assert.equal(e.controls.posts[0].status,503);assert.deepEqual(e.controls.posts[0].settings,[]);assert.equal(await e.recipient.inputValue(),'retained@example.invalid');
});
test('Switching accounts while the page is open rejects the original form scope',async t=>{
    const e=await environment(t);await e.recipient.fill('old-account@example.invalid');e.controls.customer=2;await e.save.click();await paused(e.page);
    assert.equal(e.controls.posts[0].status,404);assert.deepEqual(e.controls.posts[0].settings,[]);
});
test('A restored-page event invalidates a pending callback without replacing the draft',async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try {await e.recipient.fill('first@example.invalid');await e.save.click();await waitPosts(e.controls,1);await e.recipient.fill('restored-draft@example.invalid');await e.page.evaluate(()=>dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await paused(e.page);}finally{release();}
    assert.equal(await e.recipient.inputValue(),'restored-draft@example.invalid');assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
});
for(const options of [{javascript:false,width:320},{enhancement:false,width:1200}]) test(`Native form fallback ${JSON.stringify(options)} still saves and retains recovery`,async t=>{
    const e=await environment(t,options);await e.recipient.fill('native@example.invalid');await e.save.click();await e.page.waitForFunction(()=>document.querySelector('#alert-recipient')?.value==='native@example.invalid'&&document.querySelector('[name=revision]')?.value==='1');
    assert.equal(e.controls.posts[0].status,302);assert.ok(e.controls.documents>=3);
    const state=await e.fixture({});assert.equal(state.settings[0].recipient,'native@example.invalid');
});

for (const theme of ['light','dark']) test(`Native ${theme} settings and recovery fit 320px with 200 percent text`,async t=>{
    const e=await environment(t,{width:320,javascript:false,theme,textScale:2});
    assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    await e.recipient.fill('native-large@example.invalid');await e.save.click();
    await e.page.waitForFunction(()=>document.querySelector('[name=revision]')?.value==='1');
    assert.equal(await e.recipient.inputValue(),'native-large@example.invalid');
});
test('A delayed validation result does not mark a newer address invalid',async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try {await e.page.getByLabel('Request email alerts for new messages').check();await e.save.click();await waitPosts(e.controls,1);await e.recipient.fill('newer-valid@example.invalid');}finally{release();}
    await e.saved('You have unsaved email settings. Choose Save email settings when ready.');
    assert.equal(await e.recipient.getAttribute('aria-invalid'),null);assert.equal(await e.recipient.inputValue(),'newer-valid@example.invalid');
    assert.equal(await e.page.locator('[data-settings-feedback]').isVisible(),false,'A delayed error for the old address stays hidden');
    await e.save.click();await e.saved();
});


test('Discarding alert edits restores only the last confirmed settings and does not submit',async t=>{
    const e=await environment(t,{width:390});
    const checkbox=e.page.getByRole('checkbox',{name:'Request email alerts for new messages'});
    const discard=e.page.getByRole('button',{name:'Discard unsaved edits',exact:true});
    assert.equal(await discard.count(),0);
    await e.recipient.fill('confirmed@example.invalid');await checkbox.check();
    assert.equal(await discard.isVisible(),true);
    let release;e.controls.hold=new Promise(resolve=>release=resolve);
    try {
        await e.save.click();await waitPosts(e.controls,1);
        assert.equal(await discard.count(),0,'Discarding is unavailable while saving');
    } finally { release();e.controls.hold=null; }
    await e.saved();
    await e.recipient.fill('unsaved@example.invalid');await checkbox.uncheck();
    const width=await discard.evaluate(el=>el.getBoundingClientRect().height);
    assert.ok(width>=44);
    await discard.press('Enter');
    await e.saved('Unsaved edits discarded. Your saved settings did not change.');
    assert.equal(await e.recipient.inputValue(),'confirmed@example.invalid');
    assert.equal(await checkbox.isChecked(),true);
    assert.equal(await e.recipient.evaluate(el=>document.activeElement===el),true);
    assert.equal(await discard.count(),0);
    assert.equal(e.controls.posts.length,1);
    assert.equal(e.controls.posts[0].state.jobs,0);

    e.controls.mode='lost';await e.recipient.fill('unconfirmed@example.invalid');await e.save.click();
    await paused(e.page);
    assert.equal(await discard.count(),0,'Keep recovery available rather than resetting an uncertain save');
    assert.equal(await e.recipient.inputValue(),'unconfirmed@example.invalid');
});

test('Only confirmed saves update the displayed alert preference while sending is off',async t=>{
    const e=await environment(t,{width:390});
    const preference=e.page.locator('[data-confirmed-alert-preference]');
    const checkbox=e.page.getByRole('checkbox',{name:'Request email alerts for new messages'});
    assert.equal(await preference.innerText(),'Email alerts off');
    await e.recipient.fill('owner@example.invalid');await checkbox.check();
    assert.equal(await preference.innerText(),'Email alerts off');
    let release;e.controls.hold=new Promise(resolve=>release=resolve);
    try {
        await e.save.click();await waitPosts(e.controls,1);
        assert.equal(await preference.innerText(),'Email alerts off');
        await checkbox.uncheck();
        assert.equal(await preference.innerText(),'Email alerts off');
    } finally { release(); e.controls.hold=null; }
    await e.saved('You have unsaved email settings. Choose Save email settings when ready.');
    assert.equal(await preference.innerText(),'Email alerts requested');
    assert.equal(await checkbox.isChecked(),false);
    assert.equal(await e.page.locator('[data-sending-inactive]').isVisible(),true);
    assert.equal(e.controls.posts[0].state.jobs,0);
    e.controls.mode='lost';
    await e.save.click();await paused(e.page);
    assert.equal(await preference.innerText(),'Email alerts requested');
    assert.equal(e.controls.posts[1].state.jobs,0);
});

test('Native settings show the confirmed preference after reloading without JavaScript',async t=>{
    const e=await environment(t,{javascript:false,width:390});
    const preference=e.page.locator('[data-confirmed-alert-preference]');
    const checkbox=e.page.getByRole('checkbox',{name:'Request email alerts for new messages'});
    assert.equal(await preference.innerText(),'Email alerts off');
    await e.recipient.fill('owner@example.invalid');await checkbox.check();
    assert.equal(await preference.innerText(),'Email alerts off');
    const navigation=e.page.waitForEvent('framenavigated',frame=>frame===e.page.mainFrame()&&frame.url()===origin+path);
    await e.save.click();await navigation;
    await e.page.getByText('Email alerts requested',{exact:true}).waitFor();
    assert.equal(await e.page.locator('[data-sending-inactive]').isVisible(),true);
    assert.equal(e.controls.posts[0].state.jobs,0);
});


test('A delayed required-address error cannot contradict returning alerts to their saved off state',async t=>{
    const e=await environment(t,{width:390,theme:'light'});
    const checkbox=e.page.getByRole('checkbox',{name:'Request email alerts for new messages'});
    let release;e.controls.hold=new Promise(resolve=>release=resolve);
    try {
        await checkbox.check();await e.save.click();await waitPosts(e.controls,1);
        assert.equal(e.controls.posts[0].status,422);assert.equal(await e.save.isDisabled(),true);
        assert.equal(await checkbox.isEnabled(),true,'newer preference changes remain possible while saving');
        await checkbox.uncheck();
    } finally {release();e.controls.hold=null;}
    await e.saved();
    assert.equal(await checkbox.isChecked(),false);assert.equal(await e.recipient.inputValue(),'');
    assert.equal(await e.page.locator('[data-settings-feedback]').isVisible(),false,'validation for the former enabled preference cannot describe the current off preference');
    assert.equal(await e.recipient.getAttribute('aria-invalid'),null);
    assert.equal(await e.page.locator('[data-settings-recovery]').isVisible(),false);
    assert.equal(await e.page.locator('[data-forms-settings]').getAttribute('data-unsaved'),'false');
    assert.equal(await e.page.locator('[data-confirmed-alert-preference]').innerText(),'Email alerts off');
    assert.equal(await e.save.isEnabled(),true);assert.equal(e.controls.posts.length,1);
    assert.equal(e.controls.posts[0].settingsAudits,0);assert.equal(e.controls.posts[0].state.jobs,0);
    const current=await e.fixture({});assert.deepEqual(current.settings,[]);assert.equal(current.settingsAudits,0);
    assert.match(await e.page.locator('script[src^="/assets/email-alert-save.js"]').getAttribute('src'),/\?v=8$/,'HTML requests the current receipt and validation script');
    if(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR){mkdirSync(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR,{recursive:true});await e.page.screenshot({path:resolve(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR,'delayed-checkbox-off-390.png'),fullPage:true});}
});

test('A delayed validation response preserves a newer address and off preference until their explicit save',async t=>{
    const e=await environment(t,{width:1200,theme:'dark'});
    const checkbox=e.page.getByRole('checkbox',{name:'Request email alerts for new messages'});
    let release;e.controls.hold=new Promise(resolve=>release=resolve);
    try {
        await checkbox.check();await e.save.click();await waitPosts(e.controls,1);
        assert.equal(e.controls.posts[0].status,422);
        await e.recipient.fill('newer-off@example.invalid');await checkbox.uncheck();
    } finally {release();e.controls.hold=null;}
    await e.saved('You have unsaved email settings. Choose Save email settings when ready.');
    assert.equal(await e.recipient.inputValue(),'newer-off@example.invalid');assert.equal(await checkbox.isChecked(),false);
    assert.equal(await e.page.locator('[data-settings-feedback]').isVisible(),false);
    assert.equal(await e.recipient.getAttribute('aria-invalid'),null);
    assert.equal(await e.page.locator('[data-forms-settings]').getAttribute('data-unsaved'),'true');
    assert.equal(e.controls.posts.length,1);assert.equal(e.controls.posts[0].settingsAudits,0);
    await e.save.click();await e.saved();
    assert.equal(e.controls.posts.length,2);assert.equal(e.controls.posts[1].status,200);
    assert.equal(e.controls.posts[1].settings[0].recipient,'newer-off@example.invalid');assert.equal(e.controls.posts[1].settings[0].enabled,0);
    assert.equal(e.controls.posts[1].settingsAudits,1);assert.equal(e.controls.posts[1].state.jobs,0);
    assert.equal(await e.recipient.inputValue(),'newer-off@example.invalid');assert.equal(await checkbox.isChecked(),false);
    assert.equal(await e.page.locator('[data-forms-settings]').getAttribute('data-unsaved'),'false');
    if(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR){mkdirSync(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR,{recursive:true});await e.page.screenshot({path:resolve(process.env.EMAIL_SETTINGS_SCREENSHOT_DIR,'delayed-fields-off-1200-dark.png'),fullPage:true});}
});

test('A keyboard-only sample email preview is read-only and fits 320px with 200 percent text',async t=>{
    const e=await environment(t,{width:320,javascript:false,theme:'dark',textScale:2});
    const summary=e.page.locator('.email-alert-preview summary');
    const sample=e.page.getByRole('group',{name:'Sample email message'});
    const before=await e.fixture({});
    assert.equal(await sample.isVisible(),false);
    await e.recipient.fill('private-draft@example.invalid');
    await summary.focus();
    await summary.press('Enter');
    assert.equal(await sample.isVisible(),true);
    assert.match(await sample.innerText(),/Subject: New website contact message/);
    assert.match(await sample.locator('pre').innerText(),/Email: visitor@example\.invalid/);
    assert.doesNotMatch(await sample.innerText(),/private-draft@example\.invalid/);
    assert.match(await e.page.locator('#email-alert-preview-note').innerText(),/does not send mail or save settings/);
    assert.equal(await e.recipient.inputValue(),'private-draft@example.invalid');
    assert.equal(e.controls.posts.length,0);
    assert.equal(e.controls.documents,1);
    assert.deepEqual((await e.fixture({})).settings,before.settings);
    assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    await summary.press('Enter');
    assert.equal(await sample.isVisible(),false);
});

test('Saved alert address is distinct from pending edits and uncertain receipts',async t=>{
    const e=await environment(t,{width:320,theme:'dark',textScale:2});
    const summary=e.page.getByRole('region',{name:'Saved alert state'});
    const address=summary.locator('[data-confirmed-alert-recipient]');
    const heading=summary.locator('[data-confirmed-alert-heading]');
    const first='a'.repeat(63)+'@example.invalid';
    assert.equal(await address.innerText(),'No address saved');
    await e.recipient.fill(first);
    const checkbox=e.page.getByRole('checkbox',{name:'Request email alerts for new messages'});
    await checkbox.check();
    let release;e.controls.hold=new Promise(resolve=>release=resolve);
    try {
        await e.save.click();await waitPosts(e.controls,1);
        assert.equal(await address.innerText(),'No address saved');
        await e.recipient.fill('newer@example.invalid');
    } finally {release();e.controls.hold=null;}
    await e.saved('You have unsaved email settings. Choose Save email settings when ready.');
    assert.equal(await address.innerText(),first);
    assert.equal(await e.recipient.inputValue(),'newer@example.invalid');
    assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    e.controls.mode='lost';await e.save.click();await paused(e.page);
    assert.equal(await heading.textContent(),'Last confirmed in this tab');
    assert.equal(await summary.locator('[data-confirmed-alert-recipient-heading]').textContent(),'Last confirmed recipient');
    assert.equal(await address.innerText(),first);
    assert.equal(await e.recipient.inputValue(),'newer@example.invalid');
    assert.equal(e.controls.posts[1].state.jobs,0);
    assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('Native alert summary retains the saved address until reloading after explicit save',async t=>{
    const e=await environment(t,{width:320,theme:'light',javascript:false,textScale:2});
    const address=e.page.locator('[data-confirmed-alert-recipient]');
    assert.equal(await address.innerText(),'No address saved');
    await e.recipient.fill('owner@example.invalid');
    assert.equal(await address.innerText(),'No address saved');
    const navigation=e.page.waitForEvent('framenavigated',frame=>frame===e.page.mainFrame()&&frame.url()===origin+path);
    await e.save.click();await navigation;
    await e.page.locator('[data-confirmed-alert-recipient]').filter({hasText:'owner@example.invalid'}).waitFor();
    assert.equal(e.controls.posts[0].state.jobs,0);
});


for (const outcome of ['saved','validation','conflict','lost','lost while editing']) test(`Email alert keyboard focus stays useful during held ${outcome} save`, async t => {
    const e = await environment(t, {width:320, theme:'dark'});
    if (outcome === 'validation') {
        await e.page.getByLabel('Request email alerts for new messages').check();
    } else {
        await e.recipient.fill('owner@example.invalid');
    }
    if (outcome === 'conflict') await e.fixture({method:'POST',form:{_csrf:'fixture-forms-token',settings_identity:'1:1:10:20',revision:'0',recipient:'other-tab@example.invalid'}});
    if (outcome.startsWith('lost')) e.controls.mode='lost';
    let release;
    e.controls.hold = new Promise(resolve => release=resolve);
    try {
        await e.save.focus();
        await e.page.keyboard.press('Enter');
        await waitPosts(e.controls,1);
        assert.equal(await e.save.evaluate(button => document.activeElement === button),true,'Pending Save retains keyboard focus.');
        assert.equal(await e.save.getAttribute('aria-disabled'),'true');
        assert.equal(await e.save.isDisabled(),true);
        assert.match(await e.status.innerText(),/Saving email settings/);
        assert.notEqual(await e.save.evaluate(button=>getComputedStyle(button).outlineWidth),'0px');
        await e.page.keyboard.press('Enter');
        await e.page.locator('.email-settings-form').evaluate(form => form.requestSubmit());
        assert.equal(e.controls.posts.length,1);
        if (outcome === 'lost while editing') {
            await e.recipient.fill('newer@example.invalid');
            await e.recipient.focus();
        }
    } finally { release(); }
    if (outcome === 'saved') {
        await e.saved();
        assert.equal(await e.save.evaluate(button=>document.activeElement===button),true);
        assert.equal(await e.save.isDisabled(),false);
    } else if (outcome === 'validation') {
        await e.page.waitForSelector('#alert-recipient[aria-invalid=true]');
        assert.equal(await e.save.evaluate(button=>document.activeElement===button),true);
        assert.equal(await e.save.isDisabled(),false);
    } else {
        await paused(e.page);
        const link=e.page.getByRole('link',{name:'Open a fresh copy in a new tab'});
        assert.equal(await (outcome==='lost while editing'?e.recipient:link).evaluate(control=>document.activeElement===control),true);
        if(outcome==='lost while editing') assert.equal(await e.recipient.inputValue(),'newer@example.invalid');
    }
    assert.equal(e.controls.posts.length,1);
    assert.equal(await e.save.getAttribute('aria-disabled'),null);
});
