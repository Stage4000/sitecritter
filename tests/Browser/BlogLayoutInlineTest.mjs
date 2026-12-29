import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {readFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {createInterface} from 'node:readline';
import {test,before,after} from 'node:test';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const origin='https://layout.example.test',path='/services/10/builder/blog-layout';
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8');assert.match(bootstrap.slice(0,250),/Bootstrap[ \t]+v5\.3\.3\b/);
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{await browser?.close();});
async function until(check,message='Condition did not become true'){
    const end=Date.now()+7000;
    while(Date.now()<end){if(await check())return;await new Promise(r=>setTimeout(r,30));}
    assert.fail(message);
}
async function environment(t,{width=1200,theme='light',javascript=true,enhancement=true,textScale=1,largeRevision=false,catalog='single'}={}){
    const child=spawn('php',[fileURLToPath(new URL('./blog-layout-inline-fixture.php',import.meta.url)),catalog]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    const completion=once(child,'exit');let stderr='',pending=Promise.resolve();child.stderr.on('data',b=>stderr+=b);
    assert.equal(JSON.parse((await lines.next()).value).ready,true,stderr);
    const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify({path,method:'GET',...input})+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=next.catch(()=>{});return next;};
    if(largeRevision)await fixture({largeRevision:true});
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme:javascript?(theme==='dark'?'light':'dark'):theme});
    await context.addInitScript(theme=>localStorage.setItem('sitecritter:appearance',theme),theme);
    const controls={customer:1,actor:1,signedOut:false,mode:'normal',hold:null,posts:[],documents:0,dialogs:[],failAudit:false};
    const pages=new Set();
    context.on('page',page=>{pages.add(page);page.on('dialog',async dialog=>{controls.dialogs.push(dialog.type());await dialog.dismiss();});});
    t.after(async()=>{for(const page of pages)await page.close();await context.unrouteAll({behavior:'wait'});await context.close();await pending;child.stdin.end();const [code]=await completion;assert.equal(code,0,stderr);assert.equal(stderr,'');});
    await context.route('**/*',async route=>{
        const req=route.request(),url=new URL(req.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin);
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname==='/assets/blog-layout-save.js'&&!enhancement)return route.abort();
        if (req.method() === 'GET' && (url.pathname === '/assets/builder-demos/cover-stoneware-hero.webp'
            || (catalog === 'studio' && url.pathname === '/uploads/service-10/photo.jpg'))) {
            return route.fulfill({contentType: 'image/webp',
                body: readFileSync(new URL('../../public/assets/builder-demos/cover-stoneware-hero.webp', import.meta.url))});
        }
        if(/^\/assets\/(app\.css|panel-product\.css|blog-layout-save\.js|sitecritter-guide-mascot\.webp)$/.test(url.pathname))return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':'image/webp',body:url.pathname.endsWith('.css')?readFileSync(new URL('../../public'+url.pathname,import.meta.url),'utf8')+'\nhtml {font-size:'+(textScale*100)+'%;}':readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        assert.ok(url.pathname===path||url.pathname===path+'/preview' ||
            (catalog === 'studio' && req.method() === 'GET' && /^\/services\/10\/articles\/[123]\/preview$/.test(url.pathname)), url.pathname);
        if(req.isNavigationRequest())controls.documents++;
        const isPost=req.method()==='POST',mode=controls.mode;
        const form=Object.fromEntries(new URLSearchParams(req.postData()||''));
        if(isPost&&mode==='validation')form.layout='unavailable-choice';
        const result=await fixture({method:req.method(),path:url.pathname,query:Object.fromEntries(url.searchParams),form,customer:controls.customer,actor:controls.actor,signedOut:controls.signedOut,failAudit:isPost&&controls.failAudit,server:{HTTP_ACCEPT:req.headers().accept||''}});
        if(isPost){
            controls.posts.push(result);if(controls.hold)await controls.hold;
            if(mode==='lost')return route.abort();
            if(mode==='malformed')return route.fulfill({contentType:'application/json',body:'{"ok":true}'});
            if(mode==='html')return route.fulfill({contentType:'text/html',body:'<p>Sign in</p>'});
            if(['wrong-scope','wrong-values','wrong-revision'].includes(mode)){
                const value=JSON.parse(result.body);
                if(mode==='wrong-scope')value.snapshot.identity='2:1:10:20';
                if(mode==='wrong-values')value.snapshot.values.layout='reading';
                if(mode==='wrong-revision')value.snapshot.revision='0';
                result.body=JSON.stringify(value);
            }
        }
        if(result.headers.Location)return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+new URL(result.headers.Location,origin).href},body:''});
        return route.fulfill({status:result.status,headers:{'content-type':'text/html',...result.headers},body:result.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(6000);await page.goto(origin+path);
    const reading=page.locator('[name=layout][value=reading]'),feature=page.locator('[name=layout][value=feature]'),details=page.getByLabel('Show author and topic',{exact:true}),save=page.getByRole('button',{name:'Save layout',exact:true});
    if(javascript&&enhancement)await page.waitForSelector('form[data-inline-active=true]');
    const saved=async(text='Blog layout is saved. Open a saved preview to check it.')=>{await until(async()=>await page.locator('#blog-layout-status').textContent()===text);};
    return {page,context,controls,fixture,reading,feature,details,save,saved};
}
const unsaved='You have unsaved layout choices. Choose Save layout when ready.';
test('a competing Magazine layout is named exactly while the original enhanced choices stay editable',{timeout:30000},async t=>{
    const e=await environment(t);
    const peer=await e.fixture({method:'POST',form:{_csrf:'fixture-blog-layout',layout_identity:'1:1:10:20',revision:'0',layout:'magazine',show_details:'1'}});
    assert.equal(peer.status,303);
    await e.feature.check();await e.save.press('Enter');
    await e.page.locator('[data-blog-save-paused=true]').waitFor();
    assert.match(await e.page.locator('[data-blog-current]').innerText(),/^Currently saved: Magazine;/);
    assert.equal(await e.feature.isChecked(),true);assert.equal(await e.save.isDisabled(),true);
});
async function paused(page){await page.waitForSelector('[data-blog-save-paused=true]');assert.equal(await page.getByRole('button',{name:'Save layout',exact:true}).isDisabled(),true);assert.equal(await page.locator('[data-blog-recovery]').isVisible(),true);}
async function posts(e,n){await until(()=>e.controls.posts.length===n,'Expected '+n+' saved requests');}

for(const outcome of ['saved','paused','paused-while-editing'])test('Blog layout preserves pending keyboard focus and intentional recovery: '+outcome,{timeout:30000},async t=>{
    const e=await environment(t,{width:390,theme:'dark'});let release;e.controls.hold=new Promise(r=>release=r);
    if(outcome!=='saved')e.controls.mode='lost';
    try{
        await e.feature.check();
        await e.save.press('Enter');await posts(e,1);
        assert.equal(await e.save.isDisabled(),true);
        assert.equal(await e.save.evaluate(el=>el===document.activeElement),true,'Pending Save retains focus');
        assert.equal(await e.save.getAttribute('aria-disabled'),'true');
        assert.ok(await e.save.evaluate(el=>getComputedStyle(el).outlineStyle!=='none'));
        await e.page.keyboard.press('Enter');
        await e.page.locator('[data-blog-layout-form]').evaluate(form=>form.requestSubmit());
        assert.equal(e.controls.posts.length,1);
        if(outcome==='paused-while-editing')await e.details.focus();
    }finally{release();}
    if(outcome==='saved'){
        await e.saved();assert.equal(await e.save.isDisabled(),false);
        assert.equal(await e.save.evaluate(el=>el===document.activeElement),true);
    }else{
        await paused(e.page);
        const expected=outcome==='paused-while-editing'?e.details:e.page.locator('[data-blog-recovery] a');
        assert.equal(await expected.evaluate(el=>el===document.activeElement),true,'Recovery follows only the Save control, not a later edit');
        await e.page.locator('[data-blog-layout-form]').evaluate(form=>form.requestSubmit());
        assert.equal(e.controls.posts.length,1);
    }
    assert.equal(e.controls.posts.length,1);
});
function privateState(state){assert.equal(state.articleRevisions,1);assert.equal(state.jobs,0);assert.deepEqual(state.published,['.','..']);}
async function readable(page){
    const ratios=await page.evaluate(()=>{
        const rgb=s=>{const n=s.match(/[\d.]+/g).map(Number);return [n[0],n[1],n[2],n[3]??1];};
        const blend=(a,b)=>a.slice(0,3).map((n,i)=>n*a[3]+b[i]*(1-a[3]));
        const bg=el=>{if(!el)return [255,255,255];const c=rgb(getComputedStyle(el).backgroundColor);return c[3]===1?c.slice(0,3):blend(c,bg(el.parentElement));};
        const lum=c=>{const n=c.map(x=>x/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return n[0]*.2126+n[1]*.7152+n[2]*.0722;};
        return [...document.querySelectorAll('.site-blog-layout h1,.site-blog-layout legend,.site-blog-layout label,.site-blog-layout button,#blog-layout-status,[data-blog-feedback]:not([hidden])')].map(el=>{const b=bg(el),a=lum(b),c=lum(blend(rgb(getComputedStyle(el).color),b));return {text:el.textContent,ratio:(Math.max(a,c)+.05)/(Math.min(a,c)+.05)};});
    });
    for(const value of ratios)assert.ok(value.ratio>=4.5,JSON.stringify(value));
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
}
for(const [width,theme] of [[360,'light'],[1440,'dark']])test(`Blog layout save and saved preview keep the document at ${width}px ${theme}`,{timeout:30000},async t=>{
    const e=await environment(t,{width,theme});
    const token=await e.page.evaluate(()=>window.layoutDocumentToken=crypto.randomUUID());
    await e.feature.check();await e.details.uncheck();await e.save.press('Enter');await e.saved();
    assert.equal(await e.page.evaluate(()=>window.layoutDocumentToken),token);assert.equal(e.controls.documents,1);
    assert.equal(await e.page.locator('[name=revision]').inputValue(),'1');assert.equal(e.controls.posts.length,1);privateState(e.controls.posts[0].state);
    await e.save.focus();assert.notEqual(await e.save.evaluate(el=>getComputedStyle(el).outlineStyle),'none');await readable(e.page);
    if(process.env.BLOG_LAYOUT_SCREENSHOT_DIR){mkdirSync(process.env.BLOG_LAYOUT_SCREENSHOT_DIR,{recursive:true});await e.page.screenshot({path:resolve(process.env.BLOG_LAYOUT_SCREENSHOT_DIR,`${width}-${theme}.png`),fullPage:true});}
    await e.page.getByRole('link',{name:'Preview article list',exact:true}).press('Enter');await e.page.getByRole('heading',{name:'Article list preview',exact:true}).waitFor();
    assert.deepEqual(e.controls.dialogs,[],'A confirmed save releases the dirty warning');assert.equal(await e.page.getByText('Private preview.',{exact:true}).isVisible(),true);
});
test('Radio and checkbox choices made during a no-op save stay dirty and duplicate submit is suppressed',{timeout:30000},async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try{await e.save.click();await posts(e,1);await e.feature.check();await e.details.uncheck();await e.page.locator('[data-blog-layout-form]').evaluate(form=>form.requestSubmit());assert.equal(e.controls.posts.length,1);}finally{release();}
    await e.saved(unsaved);assert.equal(await e.feature.isChecked(),true);assert.equal(await e.details.isChecked(),false);assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
    await e.save.click();await e.saved();assert.equal(e.controls.posts.length,2);assert.equal(e.controls.posts[1].state.layouts.length,1);privateState(e.controls.posts[1].state);
});
test('Returning to the original radio defaults during a changed save remains an unsaved draft',{timeout:30000},async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try{await e.feature.check();await e.details.uncheck();await e.save.click();await posts(e,1);await e.reading.check();await e.details.check();}finally{release();}
    await e.saved(unsaved);assert.equal(await e.reading.isChecked(),true);assert.equal(await e.details.isChecked(),true);
    await e.page.getByRole('link',{name:'Preview article list',exact:true}).press('Enter');assert.ok(e.controls.dialogs.includes('beforeunload'));assert.equal(await e.reading.isChecked(),true);
});
test('A competing tab pauses the original revision and applies only the remaining edit in a fresh tab',{timeout:30000},async t=>{
    const e=await environment(t);await e.details.uncheck();
    await e.fixture({method:'POST',form:{_csrf:'fixture-blog-layout',layout_identity:'1:1:10:20',revision:'0',layout:'feature'}});
    await e.save.click();await paused(e.page);assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');assert.equal(await e.reading.isChecked(),true);
    assert.match(await e.page.locator('[data-blog-current]').innerText(),/Photo feature/);
    const popup=e.page.waitForEvent('popup');await e.page.getByRole('link',{name:'Open saved layout in a new tab',exact:true}).click();const fresh=await popup;await fresh.waitForSelector('form[data-inline-active=true]');
    assert.equal(await fresh.evaluate(()=>window.opener),null);assert.equal(await fresh.locator('[name=layout][value=feature]').isChecked(),true);assert.equal(await fresh.getByLabel('Show author and topic',{exact:true}).isChecked(),false);
    await fresh.locator('[name=layout][value=reading]').check();await fresh.getByRole('button',{name:'Save layout',exact:true}).click();await until(async()=>await fresh.locator('[name=revision]').inputValue()==='2');
    assert.equal(await e.save.isDisabled(),true);assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
});
for(const mode of ['lost','malformed','wrong-scope','wrong-values','wrong-revision','html'])test(`Unconfirmed ${mode} receipt retains choices and pauses old-tab retries`,{timeout:30000},async t=>{
    const e=await environment(t);e.controls.mode=mode;await e.feature.check();await e.details.uncheck();await e.save.click();await paused(e.page);
    assert.equal(await e.feature.isChecked(),true);assert.equal(await e.details.isChecked(),false);assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
    await e.page.locator('[data-blog-layout-form]').evaluate(form=>form.requestSubmit());assert.equal(e.controls.posts.length,1);
    const fresh=await e.fixture({});assert.equal(fresh.state.layouts.length,1);assert.equal(fresh.state.layoutAudits,1);privateState(fresh.state);
    if(mode==='lost'){
        const popup=e.page.waitForEvent('popup');await e.page.getByRole('link',{name:'Open saved layout in a new tab',exact:true}).click();const page=await popup;await page.waitForSelector('form[data-inline-active=true]');
        assert.equal(await page.locator('[name=layout][value=feature]').isChecked(),true);assert.equal(await page.getByLabel('Show author and topic',{exact:true}).isChecked(),false);assert.equal(e.controls.posts.length,1,'A fresh matching layout needs no second save');
    }
});
test('Rejected choices allow a corrected explicit save without claiming publication',{timeout:30000},async t=>{
    const e=await environment(t);e.controls.mode='validation';await e.feature.check();await e.save.click();await posts(e,1);await e.page.locator('[data-blog-feedback]:not([hidden])').waitFor();
    assert.equal(e.controls.posts[0].status,422);assert.equal(e.controls.posts[0].state.layouts.length,0);assert.equal(await e.save.isEnabled(),true);
    e.controls.mode='normal';await e.reading.check();await e.save.click();await e.saved();privateState(e.controls.posts[1].state);
});
test('Audit failure retains the chosen layout and leaves version history unchanged',{timeout:30000},async t=>{
    const e=await environment(t);e.controls.failAudit=true;await e.feature.check();await e.save.click();await paused(e.page);assert.equal(e.controls.posts[0].status,503);assert.equal(e.controls.posts[0].state.layouts.length,0);assert.equal(await e.feature.isChecked(),true);
});
test('An account change while the form is open rejects the original identity',{timeout:30000},async t=>{
    const e=await environment(t);e.controls.actor=2;await e.feature.check();await e.save.click();await paused(e.page);assert.equal(e.controls.posts[0].status,403);assert.equal(e.controls.posts[0].state.layouts.length,0);
});
test('A restored-page event retires the pending callback and keeps newer choices',{timeout:30000},async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try{await e.feature.check();await e.save.click();await posts(e,1);await e.reading.check();await e.details.uncheck();await e.page.evaluate(()=>dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await paused(e.page);}finally{release();}
    assert.equal(await e.reading.isChecked(),true);assert.equal(await e.details.isChecked(),false);assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
});
test('Browser receipts and subsequent saves retain full 64-bit revision precision',{timeout:30000},async t=>{
    const e=await environment(t,{largeRevision:true});assert.equal(await e.page.locator('[name=revision]').inputValue(),'9007199254740993');await e.reading.check();await e.save.click();await e.saved();
    assert.equal(await e.page.locator('[name=revision]').inputValue(),'9007199254740994');assert.equal(JSON.parse(e.controls.posts[0].body).snapshot.revision,'9007199254740994');
});
for(const options of [{javascript:false,width:320,theme:'dark',textScale:2},{enhancement:false,width:1200}])test(`Native Blog layout fallback ${JSON.stringify(options)} saves without the enhancement`,{timeout:30000},async t=>{
    const e=await environment(t,options);assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await e.feature.check();await e.details.uncheck();
    if(options.enhancement===false){await e.page.getByRole('link',{name:'Preview article list',exact:true}).press('Enter');assert.ok(e.controls.dialogs.includes('beforeunload'));assert.equal(await e.feature.isChecked(),true);}
    await e.save.click();
    await until(async()=>await e.page.locator('[name=revision]').inputValue()==='1');assert.equal(e.controls.posts[0].status,303);privateState(e.controls.posts[0].state);
});
test('Forced-color keyboard focus and the named choice group remain available',{timeout:30000},async t=>{
    const e=await environment(t,{width:390});await e.page.emulateMedia({forcedColors:'active'});await e.feature.press('Space');await e.save.focus();assert.notEqual(await e.save.evaluate(el=>getComputedStyle(el).outlineStyle),'none');assert.equal(await e.page.getByRole('group',{name:'Article style'}).count(),1);assert.equal(await e.save.evaluate(el=>el.getBoundingClientRect().height>=44),true);
});

async function checkLayoutFit(page) {
    const issues = await page.evaluate(() => {
        const checks = [document.documentElement, ...document.querySelectorAll(
            '.blog-layout-links, .blog-layout-saved, .blog-example-picker, .blog-layout-workbench, .blog-layout-option, .blog-example-switches, .blog-example-item, .blog-example-paper, .blog-layout-actions, .blog-example-meta, .blog-example-copy'
        )];
        return checks.filter(node => node.clientWidth && node.scrollWidth > node.clientWidth + 1)
            .map(node => [node.className, node.clientWidth, node.scrollWidth]);
    });
    assert.deepEqual(issues, []);
}

test('Design choices use real saved drafts before saving and undo returns to the latest receipt', async t => {
    const e = await environment(t, {width: 1440, catalog: 'studio'});
    const {page, controls, details, save} = e;
    const preview = page.getByRole('region', {name: 'Layout preview'});
    const undo = page.getByRole('button', {name: 'Undo layout changes'});
    assert.equal(await preview.getByRole('article').count(), 3);
    assert.deepEqual(await preview.locator('h3').allTextContents(), ['A brush of cobalt', 'The quiet shelf', 'Before the wheel']);
    assert.doesNotMatch(await page.content(), /Private draft body|Blue on clay|foreign\.jpg|external\.test\/x/);
    assert.equal(await undo.count(), 0);
    assert.equal(await page.getByRole('link', {name: 'See this layout'}).count(), 0);
    const magazine = page.locator('[name=layout][value=magazine]');
    await magazine.press('Space');
    await preview.getByText('Magazine', {exact:true}).waitFor();
    const photo = preview.getByRole('img', {name: 'Blue ceramic pitcher beside a bowl'});
    await photo.scrollIntoViewIfNeeded();
    await until(() => photo.evaluate(img => img.naturalWidth > 0));
    assert.equal(await photo.getAttribute('src'), '/uploads/service-10/photo.jpg');
    await details.uncheck();
    assert.equal(await preview.getByText('Lin & Ari', {exact:true}).first().isVisible(), false);
    await preview.getByLabel('Story opening').press('Space');
    assert.equal(await preview.getByRole('article').count(), 1);
    await preview.getByLabel('Phone width').press('Space');
    assert.ok((await preview.locator('.blog-example-paper').boundingBox()).width <= 390);
    assert.equal(controls.documents, 1);
    assert.deepEqual(controls.posts, []);
    await save.press('Enter');
    await e.saved();
    assert.equal(controls.posts.length, 1);
    assert.equal(controls.posts[0].state.articleRevisions, 3);
    assert.equal(controls.posts[0].state.layoutAudits, 1);
    await e.reading.press('Space');
    await details.check();
    await undo.press('Enter');
    assert.ok(await magazine.isChecked());
    assert.ok(await magazine.evaluate(el => document.activeElement === el));
    assert.equal(await details.isChecked(), false);
    assert.equal(await undo.count(), 0);
    assert.equal(controls.posts.length, 1);
    await page.getByRole('link',{name: 'Preview article list', exact: true}).press('Enter');
    await page.locator('.blog-index-magazine').waitFor();
    assert.equal(await page.locator('article').count(), 3);
    assert.doesNotMatch(await page.locator('article').first().innerText(), /Lin & Ari|Studio notes/);
    assert.deepEqual(controls.dialogs, []);
});

test('Design choices keep later edits pending and undo only those edits after a verified save', async t => {
    const e = await environment(t, {catalog:'studio', width:390});
    const undo = e.page.getByRole('button', {name: 'Undo layout changes'});
    const chronicle = e.page.locator('[name=layout][value=chronicle]');
    let release;
    e.controls.hold = new Promise(done => {release = done;});
    try {
        await chronicle.press('Space');
        await e.save.press('Enter');
        await posts(e, 1);
        await e.details.uncheck();
        await e.feature.check();
        assert.equal(await undo.count(), 0);
    } finally {
        release();
    }
    await e.saved(unsaved);
    assert.ok(await e.feature.isChecked());
    assert.equal(await e.details.isChecked(), false);
    await undo.press('Enter');
    await e.saved();
    assert.ok(await chronicle.isChecked());
    assert.ok(await e.details.isChecked());
    assert.equal(await e.page.locator('[name=revision]').inputValue(), '1');
    assert.equal(e.controls.posts.length, 1);
    const {state} = await e.fixture({});
    assert.equal(state.layouts[0].layout, 'chronicle');
    assert.equal(state.layoutAudits, 1);
    assert.equal(state.articleRevisions, 3);
    assert.equal(state.jobs, 0);
    assert.deepEqual(state.published, ['.','..']);
});

test('Design choices never offer an old undo target during a pending or uncertain save', async t => {
    const e = await environment(t, {catalog:'studio'});
    const undo = e.page.locator('[data-blog-restore]');
    let release;
    e.controls.hold = new Promise(done => {release = done;});
    e.controls.mode = 'lost';
    try {
        await e.feature.check();
        assert.ok(await undo.isVisible());
        await e.save.press('Enter');
        await posts(e, 1);
        await e.reading.check();
        assert.ok(await undo.isHidden());
    } finally {
        release();
    }
    await paused(e.page);
    assert.ok(await undo.isHidden());
    assert.equal(await e.reading.isChecked(), true);
    assert.equal(e.controls.posts.length, 1);
});

for (const catalog of ['studio', 'long', 'empty']) {
    test('Design choices work by keyboard without scripts and keep ' + catalog + ' content inside the panel', async t => {
        const {page, controls, fixture, details} = await environment(t, {catalog, width:320, theme:'dark', javascript:false});
        const preview = page.getByRole('region', {name:'Layout preview'});
        assert.equal(await preview.getByLabel('Phone width').isVisible(), false);
        await page.getByRole('link', {name:'See this layout'}).press('Enter');
        await page.waitForURL(origin + path + '#blog-layout-example');
        if (catalog === 'empty') {
            await preview.getByText(/Sample stories only/).waitFor();
            assert.equal(await preview.locator('h3').first().innerText(), 'Blue on clay');
        } else {
            assert.doesNotMatch(await preview.innerText(), /Blue on clay/);
        }
        const expected = catalog === 'empty' ? 0 : catalog === 'studio' ? 3 : 1;
        for (const layout of ['reading', 'feature', 'magazine', 'chronicle', 'lookbook']) {
            await page.locator('[name=layout][value=' + layout + ']').press('Space');
            await preview.locator('[data-style=' + layout + ']').waitFor();
            await details.press('Space');
            for (const width of [320, 390, 768, 1440]) {
                await page.setViewportSize({width, height: 840});
                for (const textScale of [100, 200]) {
                    await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', textScale);
                    await checkLayoutFit(page);
                }
            }
        }
        assert.equal(controls.documents, 1);
        assert.equal(controls.posts.length, 0);
        const state = (await fixture({})).state;
        assert.equal(state.articleRevisions, expected);
        assert.equal(state.layoutAudits, 0);
        assert.equal(state.jobs, 0);
        const other = await fixture({customer:2,actor:2});
        assert.equal(other.status, 404);
        assert.doesNotMatch(other.body, /A brush of cobalt|Blue on clay|Irises|Lin &amp; Ari/);
    });
}

for (const javascript of [true, false]) {
    test('Design choices compare three stories without changing saved data, scripts=' + javascript, async t => {
        const {page, controls, fixture} = await environment(t, {width:390, catalog:'studio', javascript});
        const preview = page.getByRole('region', {name:'Layout preview'});
        const story = preview.locator('.blog-example-picker');
        const before = (await fixture({})).state;
        assert.equal(await story.isVisible(), false);
        await preview.getByLabel('Story opening').press('Space');
        await story.waitFor();
        assert.equal(await story.getByRole('radio').count(), 3);
        const titles = ['A brush of cobalt', 'The quiet shelf', 'Before the wheel'];
        for (const index of [1,2,0,1]) {
            await story.getByRole('radio', {name:titles[index], exact:true}).press('Space');
            const heading = preview.getByRole('heading', {level:3});
            assert.equal(await heading.count(), 1);
            assert.equal(await heading.innerText(), titles[index]);
            await checkLayoutFit(page);
        }
        await preview.getByLabel('Article list').press('Space');
        assert.equal(await story.isVisible(), false);
        assert.equal(await preview.getByRole('article').count(), 3);
        await preview.getByLabel('Story opening').press('Space');
        assert.equal(await preview.getByRole('heading', {level:3}).innerText(), titles[1]);
        assert.deepEqual((await fixture({})).state, before);
        assert.equal(controls.documents, 1);
        assert.deepEqual(controls.posts, []);
        const link = page.getByRole('link', {name:'Preview The quiet shelf', exact:true});
        await link.press('Enter');
        await page.waitForURL(origin + '/services/10/articles/2/preview', {timeout:5000});
        await page.getByRole('heading', {name:titles[1],exact:true}).waitFor();
        assert.deepEqual(controls.dialogs, []);
        assert.deepEqual((await fixture({})).state, before);
    });
}

for (const javascript of [true, false]) {
    test('Design choices keep the selected story from draft preview through save and back, scripts=' + javascript, {timeout:30000}, async t => {
        const {page, controls, fixture, save} = await environment(t, {width:320, catalog:'studio', javascript, textScale:2});
        const open = page.getByRole('link', {name:'Preview The quiet shelf', exact:true});
        await open.press('Enter');
        const storyURL = origin + '/services/10/articles/2/preview';
        const exampleURL = origin + path + '?story=2';
        await page.waitForURL(storyURL);
        await page.getByRole('link', {name:'Try layouts with this story'}).press('Enter');
        await page.waitForURL(exampleURL);
        if (javascript) await page.locator('form[data-inline-active=true]').waitFor();
        const preview = page.getByRole('region', {name:'Layout preview'});
        await preview.getByRole('heading', {name:'The quiet shelf', exact:true}).waitFor();
        assert.equal(await preview.getByLabel('Story opening').isChecked(), true);
        assert.equal(await preview.getByRole('article').count(), 1);
        const selector = preview.getByRole('group', {name:'Story to preview'});
        assert.equal(await selector.getByRole('radio').count(), 2);
        assert.ok(await selector.getByRole('radio', {name:'The quiet shelf'}).isChecked());
        assert.doesNotMatch(await page.content(), /A brush of cobalt|Private draft body/);
        await checkLayoutFit(page);
        const area = await preview.boundingBox();
        for (const label of await selector.locator('label').all()) {
            const box = await label.boundingBox();
            assert.ok(box.width > 0 && box.height >= 44 && box.x >= area.x && box.x + box.width <= area.x + area.width + 1);
        }
        await page.locator('input[value=lookbook]').press('Space');
        assert.equal(controls.posts.length, 0);
        await save.press('Enter');
        await page.locator('input[name=revision][value="1"]').waitFor({state:'attached'});
        assert.equal(page.url(), exampleURL);
        assert.equal(controls.posts.length, 1);
        assert.equal(controls.posts[0].status, javascript ? 200 : 303);
        await preview.getByRole('heading', {name:'The quiet shelf', exact:true}).waitFor();
        await page.getByRole('link', {name:'Back to story preview'}).press('Enter');
        await page.waitForURL(storyURL);
        await page.locator('.blog-lookbook-intro').getByRole('heading', {name:'The quiet shelf', exact:true}).waitFor();
        assert.deepEqual(controls.dialogs, []);
        const state = (await fixture({})).state;
        assert.equal(state.articleRevisions, 3);
        assert.equal(state.layoutAudits, 1);
        assert.equal(state.jobs, 0);
        assert.deepEqual(state.published, ['.', '..']);
    });
}
