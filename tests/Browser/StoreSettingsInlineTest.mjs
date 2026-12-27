import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {readFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {createInterface} from 'node:readline';
import {test,before,after} from 'node:test';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const origin='https://settings.example.test',path='/services/10/store/settings';
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8');assert.match(bootstrap.slice(0,250),/Bootstrap[ \t]+v5\.3\.3\b/);
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{await browser?.close();});
async function until(check,message='Condition did not become true'){
    const end=Date.now()+7000;
    while(Date.now()<end){if(await check())return;await new Promise(r=>setTimeout(r,30));}
    assert.fail(message);
}
async function environment(t,{width=1200,theme='light',javascript=true,enhancement=true,textScale=1,largeRevision=false}={}){
    const child=spawn('php',[fileURLToPath(new URL('./store-workflow-fixture.php',import.meta.url))]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    const completion=once(child,'exit');let stderr='',pending=Promise.resolve();child.stderr.on('data',b=>stderr+=b);
    assert.equal(JSON.parse((await lines.next()).value).ready,true,stderr);
    const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify({path,method:'GET',...input})+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=next.catch(()=>{});return next;};
    await fixture({method:'POST',path:'/services/10/store/products/new',form:{_csrf:'store-fixture-token',revision:'0',name:'Studio mug',sku:'mug',description:'Private product',price:'19.90',available:'1'}});
    await fixture({method:'POST',path:'/services/10/store/products/1/variants/new',form:{_csrf:'store-fixture-token',revision:'0',name:'Blue',sku:'blue',stock_quantity:'3',available:'1'}});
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
        if(url.pathname==='/assets/store-settings-save.js'&&!enhancement)return route.abort();
        if(/^\/assets\/(app\.css|panel-product\.css|store-draft-list\.css|store-settings-save\.js|store-draft\.js|sitecritter-guide-mascot\.webp)$/.test(url.pathname))return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':'image/webp',body:url.pathname.endsWith('.css')?readFileSync(new URL('../../public'+url.pathname,import.meta.url),'utf8')+'\nhtml {font-size:'+(textScale*100)+'%;}':readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        assert.ok(url.pathname===path||/^\/services\/10\/store\/products(?:\/1\/variants)?$/.test(url.pathname),url.pathname);
        if(req.isNavigationRequest())controls.documents++;
        const isPost=req.method()==='POST',mode=controls.mode;
        const form=Object.fromEntries(new URLSearchParams(req.postData()||''));
        if(isPost&&mode==='validation')form.low_stock_threshold='2147483648';
        const result=await fixture({method:req.method(),path:url.pathname,query:Object.fromEntries(url.searchParams),form,customer:controls.customer,actor:controls.actor,signedOut:controls.signedOut,failAudit:isPost&&controls.failAudit,server:{HTTP_ACCEPT:req.headers().accept||''}});
        if(isPost){
            controls.posts.push(result);if(controls.hold)await controls.hold;
            if(mode==='lost')return route.abort();
            if(mode==='malformed')return route.fulfill({contentType:'application/json',body:'{"ok":true}'});
            if(mode==='html')return route.fulfill({contentType:'text/html',body:'<p>Sign in</p>'});
            if(['wrong-scope','wrong-values','wrong-revision','null-value'].includes(mode)){
                const value=JSON.parse(result.body);
                if(mode==='wrong-scope')value.snapshot.identity='2:1:10:20';
                if(mode==='wrong-values')value.snapshot.values.low_stock_threshold='9';
                if(mode==='null-value')value.snapshot.values.low_stock_threshold=null;
                if(mode==='wrong-revision')value.snapshot.revision='0';
                result.body=JSON.stringify(value);
            }
        }
        if(result.headers.Location)return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+new URL(result.headers.Location,origin).href},body:''});
        return route.fulfill({status:result.status,headers:{'content-type':'text/html',...result.headers},body:result.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(6000);await page.goto(origin+path);
    const field=page.getByLabel('Low-stock threshold',{exact:true}),save=page.getByRole('button',{name:'Save settings',exact:true});
    if(javascript&&enhancement)await page.waitForSelector('form[data-inline-active=true]');
    const saved=async(text='Store settings are saved. Stock, prices and checkout are unchanged.')=>{await until(async()=>await page.locator('#store-save-status').textContent()===text);};
    return {page,context,controls,fixture,field,save,saved};
}
async function readable(page){
    const ratios=await page.evaluate(()=>{
        const rgb=s=>{const n=s.match(/[\d.]+/g).map(Number);return [n[0],n[1],n[2],n[3]??1];};
        const blend=(a,b)=>a.slice(0,3).map((n,i)=>n*a[3]+b[i]*(1-a[3]));
        const bg=el=>{if(!el)return [255,255,255];const c=rgb(getComputedStyle(el).backgroundColor);return c[3]===1?c.slice(0,3):blend(c,bg(el.parentElement));};
        const lum=c=>{const n=c.map(x=>x/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return n[0]*.2126+n[1]*.7152+n[2]*.0722;};
        return [...document.querySelectorAll('.site-store-settings h1,.site-store-settings input,.site-store-settings label,.site-store-settings button,[data-stock-preview] h2,[data-stock-preview] p,[data-stock-preview] dt,[data-stock-preview] dd,#store-save-status,[data-store-settings-feedback]:not([hidden])')].map(el=>{const b=bg(el),a=lum(b),c=lum(blend(rgb(getComputedStyle(el).color),b));return {text:el.textContent,ratio:(Math.max(a,c)+.05)/(Math.min(a,c)+.05)};});
    });
    for(const value of ratios)assert.ok(value.ratio>=4.5,JSON.stringify(value));
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
}

const unsaved='You have an unsaved threshold. Choose Save settings when ready.';
async function paused(page){await page.waitForSelector('[data-store-settings][data-save-paused=true]');assert.equal(await page.getByRole('button',{name:'Save settings',exact:true}).isDisabled(),true);assert.equal(await page.locator('[data-store-settings-recovery]').isVisible(),true);}
async function posts(e,n){await until(()=>e.controls.posts.length===n,'Expected '+n+' save requests');}

for(const outcome of ['saved','paused','paused-while-editing'])test('Store settings preserves pending keyboard focus and intentional recovery: '+outcome,{timeout:30000},async t=>{
    const e=await environment(t,{width:390,theme:'dark'});let release;e.controls.hold=new Promise(r=>release=r);
    if(outcome!=='saved')e.controls.mode='lost';
    try{
        await e.field.fill('5');
        await e.save.press('Enter');await posts(e,1);
        assert.equal(await e.save.isDisabled(),true);
        assert.equal(await e.save.evaluate(el=>el===document.activeElement),true,'Pending Save retains focus');
        assert.equal(await e.save.getAttribute('aria-disabled'),'true');
        assert.ok(await e.save.evaluate(el=>getComputedStyle(el).outlineStyle!=='none'));
        await e.page.keyboard.press('Enter');
        await e.page.locator('[data-store-settings-form]').evaluate(form=>form.requestSubmit());
        assert.equal(e.controls.posts.length,1);
        if(outcome==='paused-while-editing')await e.field.focus();
    }finally{release();}
    if(outcome==='saved'){
        await e.saved();assert.equal(await e.save.isDisabled(),false);
        assert.equal(await e.save.evaluate(el=>el===document.activeElement),true);
    }else{
        await paused(e.page);
        const expected=outcome==='paused-while-editing'?e.field:e.page.locator('[data-store-settings-recovery] a');
        assert.equal(await expected.evaluate(el=>el===document.activeElement),true,'Recovery follows only the Save control, not a later edit');
        await e.page.locator('[data-store-settings-form]').evaluate(form=>form.requestSubmit());
        assert.equal(e.controls.posts.length,1);
    }
    assert.equal(e.controls.posts.length,1);
});
function privateState(state){assert.equal(state.website_store_products.length,1);assert.equal(state.website_store_variants[0].stock_quantity,3);assert.equal(state.website_store_checkout_drafts.length,0);assert.equal(state.jobs,0);assert.deepEqual(state.published,['.','..']);}
for(const [width,theme] of [[360,'light'],[1440,'dark']])test(`Store settings explicit save and stock labels at ${width}px ${theme}`,{timeout:30000},async t=>{
    const e=await environment(t,{width,theme});const token=await e.page.evaluate(()=>window.settingsDocumentToken=crypto.randomUUID());
    await e.field.fill('0005');await e.field.press('Tab');assert.equal(await e.save.evaluate(el=>el===document.activeElement),true);await e.save.press('Enter');await e.saved();assert.equal(await e.field.inputValue(),'5');
    assert.equal(await e.page.evaluate(()=>window.settingsDocumentToken),token);assert.equal(e.controls.documents,1);assert.equal(e.controls.posts.length,1);privateState(e.controls.posts[0].state);
    await e.save.focus();assert.notEqual(await e.save.evaluate(el=>getComputedStyle(el).outlineStyle),'none');await readable(e.page);
    if(process.env.STORE_SETTINGS_SCREENSHOT_DIR){mkdirSync(process.env.STORE_SETTINGS_SCREENSHOT_DIR,{recursive:true});await e.page.screenshot({path:resolve(process.env.STORE_SETTINGS_SCREENSHOT_DIR,`${width}-${theme}.png`),fullPage:true});}
    await e.page.getByRole('link',{name:'Back to products',exact:true}).press('Enter');await e.page.getByRole('heading',{name:'Product drafts',exact:true}).waitFor();assert.deepEqual(e.controls.dialogs,[]);
    await e.page.goto(origin+'/services/10/store/products/1/variants');
    assert.equal(await e.page.getByLabel('Show variants by stock status').locator('option[value=low]').textContent(),'Low stock');
    assert.equal(await e.page.getByRole('listitem').getByText('Low stock',{exact:true}).isVisible(),true);
});
test('Typing during a no-op save stays dirty and a duplicate submit is suppressed',{timeout:30000},async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try{await e.save.click();await posts(e,1);await e.field.fill('9');await e.page.locator('[data-store-settings-form]').evaluate(form=>form.requestSubmit());assert.equal(e.controls.posts.length,1);}finally{release();}
    await e.saved(unsaved);assert.equal(await e.field.inputValue(),'9');assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
    await e.save.click();await e.saved();assert.equal(e.controls.posts[1].state.settingsAudits,1);privateState(e.controls.posts[1].state);
});
test('Returning to the original value during a changed save remains unsaved and warns on navigation',{timeout:30000},async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try{await e.field.fill('5');await e.save.click();await posts(e,1);await e.field.fill('0');}finally{release();}
    await e.saved(unsaved);await e.page.getByRole('link',{name:'Back to products',exact:true}).press('Enter');assert.ok(e.controls.dialogs.includes('beforeunload'));assert.equal(await e.field.inputValue(),'0');
});
test('A competing tab pauses the old revision and applies the remainder only in fresh settings',{timeout:30000},async t=>{
    const e=await environment(t);await e.field.fill('9');
    await e.fixture({method:'POST',form:{_csrf:'store-fixture-token',settings_identity:'1:1:10:20',revision:'0',low_stock_threshold:'5'}});
    await e.save.click();await paused(e.page);assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');assert.equal(await e.field.inputValue(),'9');assert.match(await e.page.locator('[data-store-settings-current]').innerText(),/threshold: 5/);await readable(e.page);
    const popup=e.page.waitForEvent('popup');await e.page.getByRole('link',{name:'fresh settings (new tab)',exact:true}).click();const fresh=await popup;await fresh.waitForSelector('form[data-inline-active=true]');assert.equal(await fresh.evaluate(()=>window.opener),null);assert.equal(await fresh.getByLabel('Low-stock threshold',{exact:true}).inputValue(),'5');
    await fresh.getByLabel('Low-stock threshold',{exact:true}).fill('9');await fresh.getByRole('button',{name:'Save settings',exact:true}).click();await until(async()=>await fresh.locator('[name=revision]').inputValue()==='2');assert.equal(await e.save.isDisabled(),true);assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
});
for(const mode of ['lost','malformed','wrong-scope','wrong-values','wrong-revision','null-value','html'])test(`Unconfirmed ${mode} receipt retains the threshold and pauses retries`,{timeout:30000},async t=>{
    const e=await environment(t,{theme:mode==='wrong-values'?'dark':'light'});e.controls.mode=mode;await e.field.fill('5');await e.save.click();await paused(e.page);await readable(e.page);assert.equal(await e.field.inputValue(),'5');assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
    await e.page.locator('[data-store-settings-form]').evaluate(form=>form.requestSubmit());assert.equal(e.controls.posts.length,1);const fresh=await e.fixture({});assert.equal(fresh.state.settingsAudits,1);privateState(fresh.state);
    if(mode==='lost'){const popup=e.page.waitForEvent('popup');await e.page.getByRole('link',{name:'fresh settings (new tab)',exact:true}).click();const page=await popup;await page.waitForSelector('form[data-inline-active=true]');assert.equal(await page.getByLabel('Low-stock threshold',{exact:true}).inputValue(),'5');assert.equal(e.controls.posts.length,1,'Already desired values need no second save');}
});
test('A rejected threshold allows correction and one further explicit save',{timeout:30000},async t=>{
    const e=await environment(t);e.controls.mode='validation';await e.field.fill('5');await e.save.click();await posts(e,1);await e.page.locator('[aria-invalid=true]').waitFor();assert.equal(e.controls.posts[0].status,422);assert.equal(e.controls.posts[0].state.website_store_settings.length,0);assert.equal(await e.save.isEnabled(),true);
    e.controls.mode='normal';await e.field.fill('9');await e.save.click();await e.saved();assert.equal(e.controls.posts.length,2);privateState(e.controls.posts[1].state);
});
test('Audit failure retains typing and rolls back the setting',{timeout:30000},async t=>{
    const e=await environment(t);e.controls.failAudit=true;await e.field.fill('5');await e.save.click();await paused(e.page);assert.equal(e.controls.posts[0].status,503);assert.equal(e.controls.posts[0].state.website_store_settings.length,0);assert.equal(await e.field.inputValue(),'5');
});
for(const change of ['actor','signedOut'])test(`A changed ${change} pauses the original form without writes`,{timeout:30000},async t=>{
    const e=await environment(t);e.controls[change]=change==='actor'?2:true;await e.field.fill('5');await e.save.click();await paused(e.page);assert.equal(e.controls.posts[0].status,change==='actor'?403:401);assert.equal(e.controls.posts[0].state.website_store_settings.length,0);
});
test('A synthetic restored-page event retires a pending callback without replacing newer typing',{timeout:30000},async t=>{
    const e=await environment(t);let release;e.controls.hold=new Promise(r=>release=r);
    try{await e.field.fill('5');await e.save.click();await posts(e,1);await e.field.fill('9');await e.page.evaluate(()=>dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await paused(e.page);}finally{release();}
    assert.equal(await e.field.inputValue(),'9');assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
});
test('Browser settings receipts retain exact 64-bit revisions',{timeout:30000},async t=>{
    const e=await environment(t,{largeRevision:true});assert.equal(await e.page.locator('[name=revision]').inputValue(),'9007199254740993');await e.field.fill('9');await e.save.click();await e.saved();assert.equal(await e.page.locator('[name=revision]').inputValue(),'9007199254740994');
});
for(const options of [{javascript:false,width:320,theme:'dark',textScale:2},{enhancement:false,width:1200}])test(`Native Store settings fallback ${JSON.stringify(options)}`,{timeout:30000},async t=>{
    const e=await environment(t,options);assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await e.field.fill('5');
    if(options.enhancement===false){await e.page.getByRole('link',{name:'Back to products',exact:true}).press('Enter');assert.ok(e.controls.dialogs.includes('beforeunload'));assert.equal(await e.field.inputValue(),'5');}
    await e.save.click();await until(async()=>await e.page.locator('[name=revision]').inputValue()==='1');assert.equal(e.controls.posts[0].status,302);privateState(e.controls.posts[0].state);
});
test('Forced colors retain a named input and visible large keyboard action',{timeout:30000},async t=>{
    const e=await environment(t,{width:390});await e.page.emulateMedia({forcedColors:'active'});await e.field.focus();assert.notEqual(await e.field.evaluate(el=>getComputedStyle(el).outlineStyle),'none');await e.save.focus();assert.notEqual(await e.save.evaluate(el=>getComputedStyle(el).outlineStyle),'none');assert.equal(await e.save.evaluate(el=>el.getBoundingClientRect().height>=44),true);
});

test('Illustrative stock labels follow the entered threshold without changing products or saving', {timeout:30000}, async t=>{
    const e=await environment(t,{width:320,theme:'dark',textScale:2});
    const preview=e.page.getByRole('region',{name:'Preview stock labels'});
    const labels=()=>preview.locator('[data-stock-preview-label]').allTextContents();
    const expected=async(value,values)=>{
        await e.field.fill(value);
        assert.deepEqual(await labels(),values);
        assert.equal(e.controls.posts.length,0);
        assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    };
    assert.match(await preview.innerText(),/Illustrative.*not.*products/);
    await readable(e.page);
    await expected('0',['Out of stock','Available','Available']);
    await expected('3',['Out of stock','Low stock','Available']);
    await expected('10',['Out of stock','Low stock','Low stock']);
    await expected('0003',['Out of stock','Low stock','Available']);
    await expected('2147483647',['Out of stock','Low stock','Low stock']);
    await e.field.fill('2147483648');
    assert.equal(await preview.locator('[data-stock-preview-examples]').isVisible(),false);
    assert.match(await preview.getByRole('status').innerText(),/Enter a whole number/);
    await e.field.fill('');
    assert.equal(await preview.locator('[data-stock-preview-examples]').isVisible(),false);
    await expected('2',['Out of stock','Available','Available']);
    await e.field.fill('3');
    await e.save.click();await e.saved();
    assert.equal(e.controls.posts.length,1);privateState(e.controls.posts[0].state);
    await e.page.goto(origin+'/services/10/store/products/1/variants');
    assert.equal(await e.page.getByRole('listitem').getByText('Low stock',{exact:true}).isVisible(),true);
});

test('Native settings show honest rendered examples and refresh only after saving', {timeout:30000}, async t=>{
    const e=await environment(t,{javascript:false,width:320,theme:'dark',textScale:2});
    const preview=e.page.getByRole('region',{name:'Preview stock labels'});
    assert.match(await preview.innerText(),/after saving and reloading/);
    const labels=()=>preview.locator('[data-stock-preview-label]').allTextContents();
    assert.deepEqual(await labels(),['Out of stock','Available','Available']);
    await e.field.fill('3');
    assert.deepEqual(await labels(),['Out of stock','Available','Available']);
    assert.equal(e.controls.posts.length,0);
    await e.save.click();await until(async()=>await e.page.locator('[name=revision]').inputValue()==='1');
    assert.deepEqual(await labels(),['Out of stock','Low stock','Available']);
    assert.equal(e.controls.posts.length,1);privateState(e.controls.posts[0].state);
});

test('A paused receipt keeps the illustrative preview distinct from saved settings', {timeout:30000}, async t=>{
    const e=await environment(t,{width:1440,theme:'light'});
    const preview=e.page.getByRole('region',{name:'Preview stock labels'});
    e.controls.mode='lost';await e.field.fill('0003');await e.save.click();await paused(e.page);
    assert.match(await preview.innerText(),/Compare fresh settings before saving/);
    assert.deepEqual(await preview.locator('[data-stock-preview-label]').allTextContents(),['Out of stock','Low stock','Available']);
    await e.field.fill('10');
    assert.deepEqual(await preview.locator('[data-stock-preview-label]').allTextContents(),['Out of stock','Low stock','Low stock']);
    assert.equal(e.controls.posts.length,1);
    assert.equal(await e.field.inputValue(),'10');privateState(e.controls.posts[0].state);
    await readable(e.page);
});

for (const theme of ['light','dark']) test('Native settings and stale recovery keep complete words at enlarged text '+theme,{timeout:30000},async t=>{
    for (const [width,textScale] of [[320,2],[360,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]) {
        const e=await environment(t,{width,textScale,theme,javascript:false});
        const preview=e.page.getByRole('region',{name:'Preview stock labels'});
        const labels=()=>preview.locator('[data-stock-preview-label]').allTextContents();
        const inspect=async stage=>{
            const issues=await e.page.locator('.site-store-settings').evaluate(root=>{
                const issues=[];
                const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
                let node;
                while((node=walker.nextNode())){
                    const el=node.parentElement;
                    if(!el?.getClientRects().length||el.closest('[hidden],script,style,option,.visually-hidden,nav'))continue;
                    const edge=(el.closest('.card,[data-stock-preview],button,a')||root).getBoundingClientRect();
                    for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();
                        range.setStart(node,match.index);
                        range.setEnd(node,match.index+match[0].length);
                        const rects=[...range.getClientRects()].filter(rect=>rect.width&&rect.height);
                        if(new Set(rects.map(rect=>Math.round(rect.y))).size>1||rects.some(rect=>rect.left<edge.left-1||rect.right>edge.right+1))
                            issues.push(match[0]);
                    }
                }
                for(const el of root.querySelectorAll('input:not([type=hidden]),button,[data-stock-preview]')){
                    const rect=el.getBoundingClientRect(),edge=(el.closest('.card')||root).getBoundingClientRect();
                    if(rect.width&&(rect.left<edge.left-1||rect.right>edge.right+1||rect.right>innerWidth+1))
                        issues.push(el.id||el.className);
                }
                if(document.documentElement.scrollWidth>innerWidth)issues.push('document overflow');
                return issues;
            });
            assert.deepEqual(issues,[],width+'px / '+textScale+' / '+stage);
            if(textScale===2)assert.ok(await preview.getByRole('heading').evaluate(el=>parseFloat(getComputedStyle(el).fontSize)>=32));
        };
        assert.equal(await e.field.inputValue(),'0');
        assert.equal(await e.page.locator('[name=revision]').inputValue(),'0');
        assert.deepEqual(await labels(),['Out of stock','Available','Available']);
        assert.equal(await preview.getByRole('status').innerText(),'Low-stock labels are off.');
        assert.equal(e.controls.posts.length,0);
        await inspect('fresh');
        if(width===320&&textScale===2){
            await e.field.fill('');
            await e.save.press('Enter');
            assert.ok(await e.field.evaluate(el=>document.activeElement===el&&el.validity.valueMissing));
            assert.equal(e.controls.posts.length,0);
            const changed=await e.fixture({method:'POST',form:{_csrf:'store-fixture-token',settings_identity:'1:1:10:20',revision:'0',low_stock_threshold:'5'}});
            assert.equal(changed.status,302);
            privateState(changed.state);
            await e.field.fill('9');
            await Promise.all([e.page.waitForNavigation(),e.save.press('Enter')]);
            assert.equal(e.controls.posts.length,1);
            assert.equal(e.controls.posts[0].status,409);
            assert.deepEqual(e.controls.posts[0].state,changed.state);
            assert.equal(await e.field.inputValue(),'9');
            assert.equal(await e.page.getByRole('button',{name:'Save settings'}).count(),0);
            assert.match(await e.page.locator('[data-store-settings-current]').innerText(),/Currently saved threshold: 5/);
            assert.deepEqual(await labels(),['Out of stock','Low stock','Available']);
            assert.equal(await preview.getByRole('status').innerText(),'Low-stock labels apply to 1 through 9 units.');
            assert.match(await preview.innerText(),/Examples reflect the retained entry only. Compare fresh settings before saving./);
            assert.equal(await e.page.getByRole('link',{name:'Open saved settings (new tab)'}).getAttribute('href'),path);
            await inspect('stale');
            const fresh=await e.fixture({});
            assert.deepEqual(fresh.state,changed.state);
        }
    }
});
