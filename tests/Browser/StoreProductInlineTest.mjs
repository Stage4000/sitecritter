import {registerProductCardCases} from './store-product-card-cases.mjs';
import { submitAtSaveDeadline } from './save-deadline-clock.mjs';
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {environment as mediaEnvironment, fits, png} from './media-workspace-environment.mjs';
const path='/services/10/store/products/1';
const form=page=>page.locator('[data-store-product-form]');
const name=page=>page.getByLabel('Product name',{exact:true});
const version=page=>form(page).locator('[name=revision]');
const save=page=>page.getByRole('button',{name:'Save draft',exact:true}).click();
const idle=page=>page.waitForFunction(()=>document.querySelector('[data-store-product-form]').getAttribute('aria-busy')==='false');
const paused=page=>page.locator('[data-store-product-form][data-save-paused=true]').waitFor();
const stable=(a,b)=>{for(const key of ['jobs','revisions','articles','article_revisions','published'])assert.deepEqual(b[key],a[key],key);};
async function until(check){const end=Date.now()+7000;while(Date.now()<end){if(check())return;await new Promise(resolve=>setTimeout(resolve,20));}assert.fail('The pending save did not reach its controlled acknowledgement.');}

async function environment(t,{width=390,theme='light',javascript=true,fetch=true,asset=true,defer=false,query='',beforePost,clock = false, intercept}={}){
    const e=await mediaEnvironment(t,{viewport:{width,height:950},colorScheme:theme,javaScriptEnabled:javascript});
    const {page,context,origin}=e;const initial=await e.control({op:'state'});const requests=[],posts=[],dialogs=[],errors=[];let documents=0;
    let release;const gate=new Promise(resolve=>release=resolve);t.after(()=>release());
    if(!fetch)await context.addInitScript(()=>window.fetch=undefined);
    if(!asset||defer)await context.route('**/assets/store-product-save.js*',async route=>{if(!asset)return route.abort();await gate;return route.continue();});
    page.on('pageerror',error=>errors.push(error.message));
    page.on('dialog',async dialog=>{dialogs.push(dialog.type());await dialog.dismiss();});
    page.on('request',request=>{if(request.isNavigationRequest()&&request.method()==='GET'&&new URL(request.url()).pathname===path)++documents;});
    await context.route('**/store/products/1',async route=>{
        if(route.request().method()!=='POST')return route.continue();
        const submitted=Object.fromEntries(new URLSearchParams(route.request().postData()||''));
        requests.push(submitted);
        if(beforePost)await beforePost(requests.length);
        const response=await route.fetch({maxRedirects:0});const text=await response.text();
        const record={submitted,status:response.status(),headers:response.headers(),body:text};posts.push(record);
        if(intercept)return intercept(route,response,record,posts.length);
        return route.fulfill({response});
    });
    t.after(()=>assert.deepEqual(errors,[]));
    if (clock) await page.clock.install();
    await page.goto(origin+path+query,{waitUntil:defer?'commit':'load'});
    if(javascript&&fetch&&asset&&!defer)await page.locator('[data-store-product-form][data-inline-active=true]').waitFor();
    return {...e,requests,posts,dialogs,initial,release,documents:()=>documents};
}

registerProductCardCases({test, environment, fits, save, idle, until});

for(const width of [390,1440])for(const theme of ['light','dark'])test(`Store product saves canonical fields in place at ${width}px ${theme}`,async t=>{
    const e=await environment(t,{width,theme});const {page,posts,context,control,initial}=e;
    assert.equal(await page.locator('script[src="/assets/store-draft.js?v=store-draft-undo-20261225"]').count(),1);
    const token=await page.evaluate(()=>window.productDocumentToken=crypto.randomUUID());
    await name(page).fill('  Studio mug  ');await page.getByLabel('SKU',{exact:true}).fill(' calm-mug ');
    await page.getByLabel('Price in USD',{exact:true}).fill('14.5');await page.getByLabel('Description (optional)',{exact:true}).fill(' First paragraph.\n\nSecond paragraph. ');
    await save(page);await idle(page);assert.equal(e.documents(),1);assert.equal(await page.evaluate(()=>window.productDocumentToken),token);
    assert.equal(await version(page).inputValue(),'2');assert.equal(await name(page).inputValue(),'Studio mug');
    assert.equal(await page.getByLabel('SKU',{exact:true}).inputValue(),'CALM-MUG');assert.equal(await page.getByLabel('Price in USD',{exact:true}).inputValue(),'14.50');
    assert.equal(await page.getByLabel('Description (optional)',{exact:true}).inputValue(),'First paragraph.\n\nSecond paragraph.');
    assert.equal(await form(page).getAttribute('data-unsaved'),'false');assert.equal(posts.length,1);assert.equal(posts[0].status,200);
    assert.equal(posts[0].headers['cache-control'],'private, no-store');stable(initial,await control({op:'state'}));
    assert.equal(await page.locator('[data-product-recovery]').isVisible(),false);await fits(page);
    const button=page.getByRole('button',{name:'Save draft',exact:true});await button.focus();await page.keyboard.press('Tab');await page.keyboard.press('Shift+Tab');
    assert.equal(await button.evaluate(el=>el===document.activeElement),true);assert.ok((await button.boundingBox()).height>=44);assert.notEqual(await button.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
    if(process.env.STORE_PRODUCT_SCREENSHOTS){mkdirSync(process.env.STORE_PRODUCT_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.STORE_PRODUCT_SCREENSHOTS,`product-${width}-${theme}.png`),fullPage:true});}
    const popup=context.waitForEvent('page');await page.getByRole('link',{name:'Preview saved product (new tab)',exact:true}).click();const preview=await popup;await preview.waitForLoadState();
    assert.equal(await preview.evaluate(()=>window.opener),null);assert.ok((await preview.locator('body').textContent()).includes('14.50 USD'));
    await page.reload();assert.deepEqual(e.dialogs,[],'Confirmed saves release the native and inline leave guards');
});

test('Store keeps newer name price description and photo choices while saving the submitted snapshot',async t=>{
    let release,releaseBackend,e;const gate=new Promise(resolve=>release=resolve),backend=new Promise(resolve=>releaseBackend=resolve);
    // Release both holds and drain routes before the underlying fixture stops,
    // including when an assertion fails while a request is still outstanding.
    t.after(async()=>{releaseBackend();release();if(e){await e.context.unrouteAll({behavior:'wait'});await e.context.close();}});
    e=await environment(t,{beforePost:async count=>{if(count===1)await backend;},intercept:async(route,response,_,count)=>{if(count===1)await gate;return route.fulfill({response});}});
    const {page,control,posts}=e;const asset=await control({op:'seed',service:10,name:'Newer photo.png'});
    await page.evaluate(()=>{const nativeFetch=window.fetch;window.productSaveFetches=0;window.fetch=function(...args){++window.productSaveFetches;return nativeFetch.apply(this,args);};});
    await name(page).fill('Submitted mug');await page.getByLabel('Price in USD',{exact:true}).fill('12.5');await save(page);
    await page.waitForFunction(()=>document.querySelector('[data-store-product-form]').getAttribute('aria-busy')==='true');
    await until(()=>e.requests.length===1);
    await name(page).fill('Newer mug');await page.getByLabel('Price in USD',{exact:true}).fill('19.7');await page.getByLabel('Description (optional)',{exact:true}).fill('Newer authored description.');
    await page.getByText('Product photo (optional)',{exact:true}).click();
    await page.getByLabel('Photo from this website',{exact:true}).evaluate((select,id)=>{select.add(new Option('Newer photo',String(id)));select.value=String(id);select.dispatchEvent(new Event('change',{bubbles:true}));},asset.id);
    await page.getByLabel('Photo description (optional)',{exact:true}).fill('Newer photo description');
    await form(page).evaluate(el=>el.requestSubmit());
    assert.equal(await page.evaluate(()=>window.productSaveFetches),1,'A pending save blocks another fetch before the server responds');
    assert.equal(e.requests.length,1);assert.equal(posts.length,0,'The backend is deliberately held before its response');
    releaseBackend();await until(()=>posts.length===1);assert.equal(await form(page).getAttribute('aria-busy'),'true');
    release();await idle(page);
    assert.equal(await name(page).inputValue(),'Newer mug');assert.equal(await page.getByLabel('Price in USD',{exact:true}).inputValue(),'19.7');
    assert.equal(await page.getByLabel('Photo from this website',{exact:true}).inputValue(),String(asset.id));assert.equal(await form(page).getAttribute('data-unsaved'),'true');
    assert.match(await page.locator('[data-product-message]').textContent(),/newer edits are still unsaved/);
    const before=await control({op:'state'});assert.equal(before.products[0].name,'Submitted mug');assert.equal(before.products[0].image_asset_id,null);
    await save(page);await idle(page);assert.equal(await page.evaluate(()=>window.productSaveFetches),2);assert.equal(e.requests.length,2);assert.equal(posts.length,2);
    const after=await control({op:'state'});assert.equal(after.products[0].name,'Newer mug');assert.equal(after.products[0].price_usd,'19.70');
    assert.equal(Number(after.products[0].image_asset_id),Number(asset.id));assert.equal(after.products[0].image_alt_text,'Newer photo description');stable(e.initial,after);
});

test('A newer photo keeps its caption when an earlier No photo save clears the old caption',async t=>{
    let release;const gate=new Promise(resolve=>release=resolve);t.after(()=>release());
    const e=await environment(t,{intercept:async(route,response)=>{await gate;return route.fulfill({response});}});const {page}=e;
    const asset=await e.control({op:'seed',service:10});await page.getByText('Product photo (optional)',{exact:true}).click();
    await page.getByLabel('Photo description (optional)',{exact:true}).fill('Retain this caption');await save(page);
    await page.waitForFunction(()=>document.querySelector('[data-store-product-form]').getAttribute('aria-busy')==='true');
    await page.getByLabel('Photo from this website',{exact:true}).evaluate((select,id)=>{select.add(new Option('New photo',String(id)));select.value=String(id);select.dispatchEvent(new Event('change',{bubbles:true}));},asset.id);
    release();await idle(page);assert.equal(await page.getByLabel('Photo description (optional)',{exact:true}).inputValue(),'Retain this caption');
    assert.equal(await form(page).getAttribute('data-unsaved'),'true');
});

test('Store photo picker uploads and selects without losing product edits before an inline save',async t=>{
    const e=await environment(t);const {page,context,control}=e;await name(page).fill('Keep my authored product');
    await page.getByText('Product photo (optional)',{exact:true}).click();
    const popup=context.waitForEvent('page');await page.getByRole('link',{name:'Choose or upload a photo (new tab)',exact:true}).click();const library=await popup;await library.waitForLoadState();
    await library.getByLabel('Image file',{exact:true}).setInputFiles({name:'Inline product photo.png',mimeType:'image/png',buffer:png});
    await library.getByLabel('Image description (optional)',{exact:true}).fill('A chosen product photo.');await library.getByRole('button',{name:'Upload image',exact:true}).click();
    await library.getByRole('heading',{name:'Inline product photo.png',exact:true}).waitFor();
    const asset=(await control({op:'state'})).assets.find(asset=>asset.original_name==='Inline product photo.png');assert.ok(asset);
    await library.getByRole('button',{name:/^Choose this image/}).first().click();await page.getByLabel('Photo from this website',{exact:true}).waitFor();
    await page.waitForFunction(id=>document.querySelector('[name=image_asset_id]').value===String(id),asset.id);
    assert.equal(await name(page).inputValue(),'Keep my authored product');await save(page);await idle(page);
    const state=await control({op:'state'});assert.equal(state.products[0].name,'Keep my authored product');assert.equal(Number(state.products[0].image_asset_id),Number(asset.id));
});

test('Store keeps filtered return context and removes only a confirmed native photo-prefill hint',async t=>{
    const e=await environment(t);const asset=await e.control({op:'seed',service:10});const {page,origin}=e;
    await page.goto(origin+path+'?q=MUG&availability=available&before=2&photo='+asset.id);assert.equal(await form(page).getAttribute('data-unsaved'),'true');
    await save(page);await idle(page);const current=new URL(page.url());assert.equal(current.searchParams.has('photo'),false);assert.equal(current.searchParams.get('q'),'MUG');
    assert.equal(await page.getByRole('link',{name:'Back to filtered products',exact:true}).getAttribute('href'),'/services/10/store/products?q=MUG&availability=available&before=2');
    assert.equal(await form(page).getAttribute('data-unsaved'),'false');
});

test('Store quote shortcut follows saved availability while enlarged phone text reflows',async t=>{
    const {page}=await environment(t,{theme:'dark'});await page.addStyleTag({content:'html{font-size:200%}'});
    const available=page.getByLabel('Availability shown in preview',{exact:true}),quote=page.locator('[data-product-quote]');
    await available.selectOption('0');assert.equal(await quote.isVisible(),true);await save(page);await idle(page);assert.equal(await quote.isVisible(),false);
    await available.selectOption('1');assert.equal(await quote.isVisible(),false);await save(page);await idle(page);assert.equal(await quote.isVisible(),true);await fits(page);
});

test('Store retains edits typed before its deferred enhancement arrives',async t=>{
    const e=await environment(t,{defer:true});await name(e.page).fill('Before the download');e.release();await e.page.locator('[data-store-product-form][data-inline-active=true]').waitFor();
    assert.equal(await form(e.page).getAttribute('data-unsaved'),'true');await e.page.reload().catch(()=>{});assert.ok(e.dialogs.includes('beforeunload'));
    assert.equal(await name(e.page).inputValue(),'Before the download');
});

for(const change of ['price','sku','bytes'])test(`Store retains a rejected ${change} entry and accepts explicit correction`,async t=>{
    const e=await environment(t);const {page,posts}=e;
    const field=page.getByLabel(change==='price'?'Price in USD':change==='sku'?'SKU':'Description (optional)',{exact:true});
    const bad=change==='price'?'1.001':change==='sku'?'../unsafe':'é'.repeat(2001);await field.fill(bad);await save(page);await idle(page);
    assert.equal(posts[0].status,422);assert.equal(await field.inputValue(),bad);assert.equal(await version(page).inputValue(),'1');
    if(change==='sku')assert.equal(await field.getAttribute('aria-describedby'),'store-product-sku-help');
    await field.fill(change==='price'?'19.90':change==='sku'?'CORRECTED-SKU':'Short corrected description.');await save(page);await idle(page);assert.equal(posts.length,2);assert.equal(await form(page).getAttribute('data-unsaved'),'false');
});

test('Store conflict keeps the old revision and compares with a fresh saved product',async t=>{
    const e=await environment(t);const {page,context,origin}=e;const csrf=await form(page).locator('[name=_csrf]').inputValue();
    const result=await context.request.post(origin+path,{maxRedirects:0,form:{_csrf:csrf,revision:'1',name:'Peer saved product',sku:'PEER',price:'25.00',description:'Peer details',available:'0'}});assert.equal(result.status(),302);
    await name(page).fill('Keep my conflicting product');await save(page);await paused(page);assert.equal(await version(page).inputValue(),'1');
    const popup=context.waitForEvent('page');await page.locator('[data-product-recovery]').click();const fresh=await popup;await fresh.waitForLoadState();
    assert.equal(await name(fresh).inputValue(),'Peer saved product');assert.equal(await fresh.evaluate(()=>window.opener),null);
    await name(fresh).fill('Compared and reapplied');await save(fresh);await idle(fresh);assert.equal(await version(fresh).inputValue(),'3');assert.equal(await name(page).inputValue(),'Keep my conflicting product');
});

for(const fault of ['audit-fault','commit-fault'])test(`Store pauses after ${fault} and never replays an unconfirmed save`,async t=>{
    const e=await environment(t);await e.control({op:fault,enabled:true});await name(e.page).fill('Unconfirmed product');await save(e.page);await paused(e.page);
    assert.equal(e.posts[0].status,503);assert.equal(await version(e.page).inputValue(),'1');assert.equal(await name(e.page).inputValue(),'Unconfirmed product');
    await form(e.page).evaluate(el=>el.requestSubmit());assert.equal(e.posts.length,1);
    const state=await e.control({op:'state'});assert.equal(state.products[0].name,fault==='commit-fault'?'Unconfirmed product':'Synthetic mug');stable(e.initial,state);
    await e.control({op:fault,enabled:false});
});

for(const change of ['role','admin','customer'])test(`Store access loss through ${change} keeps local edits`,async t=>{
    const e=await environment(t);await e.control({op:'actor',change});await name(e.page).fill('Retained after access loss');await save(e.page);await paused(e.page);
    assert.ok([401,403,404].includes(e.posts[0].status));assert.equal(await version(e.page).inputValue(),'1');assert.equal(await name(e.page).inputValue(),'Retained after access loss');
});

test('Store expired CSRF retains entries and pauses the old form',async t=>{
    const e=await environment(t);await form(e.page).locator('[name=_csrf]').evaluate(el=>el.value='expired');await name(e.page).fill('Expired session product');await save(e.page);await paused(e.page);assert.equal(e.posts[0].status,419);
});

for(const field of ['request_id','identity','service_id','product_id','previous_revision','revision','values'])test(`Store rejects an unbound ${field} receipt`,async t=>{
    const e=await environment(t,{intercept:(route,response,r)=>{const body=JSON.parse(r.body);if(field==='request_id'||field==='identity')body[field]='wrong';else body.receipt[field]=field==='values'?{}:'0';return route.fulfill({response,body:JSON.stringify(body)});}});
    await name(e.page).fill('Unconfirmed response product');await save(e.page);await paused(e.page);assert.equal(await version(e.page).inputValue(),'1');
    await form(e.page).evaluate(el=>el.requestSubmit());assert.equal(e.posts.length,1);
});

for(const reply of ['html','invalid-json','network'])test(`Store keeps a possibly committed product after ${reply}`,async t=>{
    const e=await environment(t,{intercept:(route,response)=>reply==='network'?route.abort():route.fulfill({status:200,contentType:reply==='html'?'text/html':'application/json',body:reply==='html'?'<p>Unknown</p>':'{broken'})});
    await name(e.page).fill('Possibly committed product');await save(e.page);await paused(e.page);const state=await e.control({op:'state'});
    assert.equal(state.products[0].name,'Possibly committed product');assert.equal(await version(e.page).inputValue(),'1');assert.equal(e.posts.length,1);
});

test('Store aborts at its actual timeout without replaying a possibly committed product save',{timeout:20000},async t=>{
    let release, reached;
    const gate = new Promise(resolve => release = resolve);
    const entered = new Promise(resolve => reached = resolve);
    t.after(() => release());
    const e=await environment(t,{clock:true,intercept:async(route,response)=>{reached();await gate;try{await route.fulfill({response});}catch{}}});
    await name(e.page).fill('Timed out product');
    await submitAtSaveDeadline(e.page, e.page.getByRole('button',{name:'Save draft',exact:true}), entered, '[data-store-product-form][data-save-paused=true]');
    assert.equal(await version(e.page).inputValue(),'1');assert.equal(await name(e.page).inputValue(),'Timed out product');assert.equal(e.posts.length,1);release();
});

test('Store history restoration ignores a late receipt and protects restored edits',async t=>{
    let release;const gate=new Promise(resolve=>release=resolve);t.after(()=>release());
    const e=await environment(t,{intercept:async(route,response)=>{await gate;try{await route.fulfill({response});}catch{}}});await name(e.page).fill('Submitted before history');await save(e.page);
    await until(()=>e.posts.length===1);await e.page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await name(e.page).fill('Restored newer product');release();await paused(e.page);
    assert.equal(await version(e.page).inputValue(),'1');assert.equal(await name(e.page).inputValue(),'Restored newer product');assert.equal(e.posts.length,1);
});

for(const options of [{javascript:false},{fetch:false},{asset:false}])test(`Store native save remains available with ${JSON.stringify(options)}`,async t=>{
    const e=await environment(t,options);await name(e.page).fill('Native saved product');await save(e.page);await form(e.page).locator('[name=revision][value="2"]').waitFor({state:'attached'});
    assert.equal(e.posts[0].status,302);assert.ok(e.documents()>=2);assert.equal(await name(e.page).inputValue(),'Native saved product');
});


test('Store product sheet checks exact rows and conflicts without saving or exposing another service', {timeout:30000}, async t=>{
    const {page,context,origin,control}=await mediaEnvironment(t,{viewport:{width:320,height:950},colorScheme:'dark',javaScriptEnabled:false});
    const initial=await control({op:'state'});
    assert.ok(initial.products[0].sku);
    await page.goto(origin+'/services/10/store/products');
    const link=page.getByRole('link',{name:'Check a draft product sheet',exact:true});
    assert.ok((await link.boundingBox()).height>=44);
    await Promise.all([page.waitForURL('**/store/products/sheet-preview'),link.press('Enter')]);
    const csv=page.getByLabel('Product sheet (CSV text)',{exact:true});
    const sheet=['name,sku,price_usd,description','"New mug, blue",NEW-SKU,0.00,"Quoted, plain"',
        'Existing copy,'+initial.products[0].sku+',12.34,','A,DUP,9,','B,dup,10,','Invalid price,BAD,1.123,'].join(String.fromCharCode(10));
    await csv.fill(sheet);
    const button=page.getByRole('button',{name:'Check product sheet',exact:true});
    const [review]=await Promise.all([page.waitForNavigation({waitUntil:'load'}),button.press('Enter')]);
    assert.equal(review.status(),422);
    assert.equal(review.headers()['cache-control'],'private, no-store, max-age=0');
    const result=page.getByRole('region',{name:'Private check results',exact:true});
    assert.match(await result.innerText(),/New mug, blue[\s\S]*0\.00 USD/);
    assert.match(await result.innerText(),/A saved product or option in this Store already uses this SKU/);
    assert.equal(await result.getByText('This SKU appears more than once in the sheet.',{exact:false}).count(),2);
    assert.match(await result.innerText(),/valid USD price/);
    assert.equal(await csv.inputValue(),sheet);
    const multiline = ['name,sku,price_usd,description','Clean mug,CLEAN,12.5,"Handmade mug',
        'Wash by hand."','Clean tray,CLEAN-TRAY,4.25,Made locally'].join(String.fromCharCode(10));
    await csv.fill(multiline);
    const [clean]=await Promise.all([page.waitForNavigation({waitUntil:'load'}),button.press('Enter')]);
    assert.equal(clean.status(),200);
    assert.match(await result.innerText(),/No products were saved or published/);
    assert.match(await result.innerText(),/12\.50 USD/);
    assert.equal(await result.getByRole('heading',{name:'Line 2: Clean mug',exact:true}).count(),1);
    assert.equal(await result.getByRole('heading',{name:'Line 4: Clean tray',exact:true}).count(),1);
    assert.match(await result.innerText(),/Handmade mug\nWash by hand\./);
    assert.equal(await csv.inputValue(),multiline);
    const csrfFailure=await context.request.post(origin+'/services/10/store/products/sheet-preview',{form:{sheet}});
    assert.equal(csrfFailure.status(),419);
    const denied=await context.request.get(origin+'/services/999/store/products/sheet-preview');
    assert.equal(denied.status(),404);
    assert.equal((await denied.text()).includes('Product sheet (CSV text)'),false);
    assert.deepEqual(await control({op:'state'}),initial);
    await fits(page);
    await control({op:'actor',change:'admin'});
    const wrongRole=await context.request.get(origin+'/services/10/store/products/sheet-preview',{maxRedirects:0});
    assert.ok([302,403,404].includes(wrongRole.status()));
    assert.equal((await wrongRole.text()).includes('Product sheet (CSV text)'),false);
});

for(const [width,outcome,moved] of [[390,'saved',false],[1440,'saved',true],[390,'conflict',false],[1440,'unconfirmed',true],[390,'validation',false]])test('Store product keyboard focus survives pending '+outcome+' at '+width+'px, moved: '+moved,async t=>{
    let release;
    const gate=new Promise(resolve=>release=resolve);
    t.after(()=>release());
    const e=await environment(t,{width,intercept:async(route,response)=>{
        await gate;
        if(outcome==='unconfirmed')return route.abort('failed');
        return route.fulfill({response});
    }});
    const {page,posts,requests,context,origin,control}=e;
    const button=page.getByRole('button',{name:'Save draft',exact:true});
    const recovery=page.locator('[data-product-recovery]');
    const oldRevision=await version(page).inputValue();
    if(outcome==='conflict'){
        const csrf=await form(page).locator('[name=_csrf]').inputValue();
        const result=await context.request.post(origin+path,{maxRedirects:0,form:{_csrf:csrf,revision:'1',name:'Peer saved item',sku:'PEER',price:'25.00',description:'Peer details',available:'0'}});
        assert.equal(result.status(),302);
    }
    const before=await control({op:'state'});
    await form(page).evaluate(el=>{window.productInvalid=0;el.addEventListener('invalid',()=>++window.productInvalid,true);});
    const submitted='Keyboard submitted product';
    await name(page).fill(submitted);
    if(outcome==='validation')await page.getByLabel('Price in USD',{exact:true}).fill('1.001');
    await button.press('Enter');
    await page.waitForFunction(()=>document.querySelector('[data-store-product-form]').getAttribute('aria-busy')==='true');
    await until(()=>requests.length===1);
    assert.equal(await button.evaluate(el=>el===document.activeElement),true);
    assert.equal(await button.getAttribute('aria-disabled'),'true');
    assert.equal(await button.isDisabled(),true);
    assert.ok(await button.evaluate(el=>getComputedStyle(el).outlineStyle!=='none'));
    assert.equal(await button.evaluate(el=>getComputedStyle(el).pointerEvents),'none');
    await page.keyboard.press('Space');
    await button.evaluate(el=>el.click());
    if(moved){
        await name(page).focus();
        await name(page).fill('');
        await name(page).press('Enter');
        assert.equal(await page.evaluate(()=>window.productInvalid),0);
        await name(page).fill('Newer keyboard edit');
        await name(page).press('Enter');
    }
    release();
    await idle(page);
    assert.equal(posts.length,1);
    assert.equal(requests.length,1);
    assert.equal(posts[0].submitted.name,submitted);
    assert.equal(await button.getAttribute('aria-disabled'),null);
    assert.equal(await name(page).inputValue(),moved?'Newer keyboard edit':submitted);
    const state=await control({op:'state'});
    stable(e.initial,state);
    assert.equal(state.product_audits,before.product_audits+(['saved','unconfirmed'].includes(outcome)?1:0));
    if(outcome==='conflict'||outcome==='unconfirmed'){
        await paused(page);
        assert.equal(await version(page).inputValue(),oldRevision);
        assert.equal(await button.isDisabled(),true);
        assert.equal(await (moved?name(page):recovery).evaluate(el=>el===document.activeElement),true);
        await form(page).evaluate(el=>el.requestSubmit());
        assert.equal(requests.length,1);
        assert.equal(state.products[0].name,outcome==='conflict'?'Peer saved item':submitted);
    }else{
        assert.equal(await button.isEnabled(),true);
        assert.equal(await (moved?name(page):button).evaluate(el=>el===document.activeElement),true);
        assert.equal(posts[0].status,outcome==='validation'?422:200);
        assert.equal(await version(page).inputValue(),outcome==='validation'?oldRevision:'2');
        assert.equal(state.products[0].name,outcome==='validation'?before.products[0].name:submitted);
        if(outcome==='validation'){
            await name(page).fill('');
            await button.press('Enter');
            assert.equal(await name(page).evaluate(el=>el===document.activeElement&&el.validity.valueMissing),true);
            assert.equal(requests.length,1);
            assert.equal(await page.evaluate(()=>window.productInvalid),1);
            await name(page).fill('Corrected keyboard draft');
            await page.getByLabel('Price in USD',{exact:true}).fill('19.90');
            await button.press('Enter');
            await idle(page);
            assert.equal(posts.length,2);
            assert.equal(await version(page).inputValue(),'2');
            assert.equal(await button.evaluate(el=>el===document.activeElement),true);
            const corrected=await control({op:'state'});
            assert.equal(corrected.product_audits,before.product_audits+1);
            assert.equal(corrected.products[0].name,'Corrected keyboard draft');
            stable(before,corrected);
        }
    }
    assert.equal(e.documents(),1);
});
