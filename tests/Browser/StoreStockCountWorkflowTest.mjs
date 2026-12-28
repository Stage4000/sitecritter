import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {mkdirSync,readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {createInterface} from 'node:readline';
import {before,after,test} from 'node:test';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const root=fileURLToPath(new URL('../../',import.meta.url)),origin='https://stock-count.example.test';
const base='/services/10/store/products/1/stock-count',variants='/services/10/store/products/1/variants';
const note='棚卸し — café ✅\nCounted by the fixture owner.';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',headless:true});});
after(async()=>{await browser?.close();});

async function environment(t,width=390,dark=false,javascript=false,seedOptions=3){
    const child=spawn(process.env.PHP_BINARY||'php',[resolve(root,'tests/Browser/store-stock-count-fixture.php'),String(seedOptions)],{stdio:['pipe','pipe','pipe']});
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='',pending=Promise.resolve();
    child.stderr.setEncoding('utf8').on('data',value=>stderr+=value);const complete=once(child,'exit');
    assert.equal(JSON.parse((await lines.next()).value).ready,true,stderr);
    const fixture=input=>{const result=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);const value=JSON.parse(line.value);return{...value,body:Buffer.from(value.bodyBase64,'base64').toString('utf8')};});pending=result.catch(()=>{});return result;};
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme:dark?'dark':'light'});
    const responses=[],posts=[],unexpected=[],controls={commitFault:null};
    t.after(async()=>{await context.close();await pending;child.stdin.end();const[code]=await complete;assert.equal(code,0,stderr);assert.equal(stderr,'');assert.deepEqual(unexpected,[]);});
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        if(url.origin!==origin){unexpected.push(url.href);return route.abort();}
        if(/^\/assets\/(app\.css|panel-product\.css|sitecritter-guide-mascot\.webp)$/.test(url.pathname))return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'image/webp',body:readFileSync(resolve(root,'public','.'+url.pathname))});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(!/^\/services\/(10|11|12)\/store\/products\/1\/(?:stock-count(?:\/apply|\/receipts\/[a-f0-9]{64})?|variants(?:\/[1-3]\/stock-history)?)$/.test(url.pathname)){unexpected.push(url.href);return route.abort();}
        const input={method:request.method(),path:url.pathname+url.search,formEncoded:request.postData()||''};
        if(input.method==='POST'&&url.pathname===base+'/apply'&&controls.commitFault){input.commitFault=controls.commitFault;controls.commitFault=null;}
        const response=await fixture(input),record={...input,response};responses.push(record);if(input.method==='POST')posts.push(record);
        // Preserve the actual 302/Location in records. Refresh transports a redirected
        // routed fixture document without route.fulfill redirect interception gaps.
        if(response.headers.Location){const target=new URL(response.headers.Location,url);assert.equal(target.origin,origin);return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+target.href},body:''});}
        return route.fulfill({status:response.status,headers:response.headers,body:response.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(7000);
    return{page,context,fixture,responses,posts,controls,width,dark};
}
async function tabTo(page,target,large=true){
    await target.scrollIntoViewIfNeeded();for(let i=0;i<180&&!await target.evaluate(element=>element===document.activeElement);i++)await page.keyboard.press('Tab');
    assert.equal(await target.evaluate(element=>element===document.activeElement),true,'native Tab reaches the actual control');
    if(large){const box=await target.boundingBox();assert.ok(box.height>=44,`new task target is at least44px tall: ${await target.innerText()} has height ${box.height}`);}
}
async function keyboard(page,target){await tabTo(page,target);await page.keyboard.press('Enter');}
async function fits(page){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'native count workflow has no horizontal page overflow');}
async function capture(e,name,page=e.page){if(process.env.STORE_STOCK_COUNT_SCREENSHOTS){mkdirSync(process.env.STORE_STOCK_COUNT_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.STORE_STOCK_COUNT_SCREENSHOTS,`${name}-${e.width}-${e.dark?'dark':'light'}.png`),fullPage:true});}}
function unchangedSideEffects(before,after){for(const key of ['products','publication','jobs','checkoutDrafts'])assert.deepEqual(after[key],before[key],key+' stays unchanged');}
function stock(state){return state.variants.map(row=>[Number(row.id),Number(row.stock_quantity),Number(row.revision),Number(row.available)]);}
async function enter(e){await e.page.goto(origin+base);await e.page.getByRole('heading',{name:'Enter stock counts',exact:true}).waitFor();assert.match(await e.page.locator('.site-navigation-compact>summary').textContent(),/Products/,'Website navigation keeps the current Store context');return e.responses.at(-1).response.state;}
async function review(e,values={1:'0',2:'5'},privateNote=note){
    for(const[id,value]of Object.entries(values))await e.page.getByLabel('Counted units for Option '+id,{exact:true}).fill(value);
    await e.page.locator('#count-note').fill(privateNote);
    await keyboard(e.page,e.page.getByRole('button',{name:'Review counts',exact:true}));
    await e.page.getByRole('heading',{name:'Review stock counts',exact:true}).waitFor();
}
test('stock count with no saved options explains setup without JavaScript at 320px', async t=>{
    const e=await environment(t,320,true,false,0);
    const initial=await enter(e);
    assert.equal(initial.variants.length,0);
    const empty=e.page.getByText(/This product has no saved options to count/);
    await empty.waitFor();
    assert.equal(await e.page.getByRole('link',{name:'Back to variants and stock',exact:true}).getAttribute('href'),variants);
    assert.equal(await e.page.getByRole('button',{name:'Review counts',exact:true}).count(),0);
    assert.equal(await e.page.getByRole('link',{name:'Clear stock count filters',exact:true}).count(),0);
    await e.page.goto(origin+base+'?q=+++');
    await empty.waitFor();
    await fits(e.page);
    assert.deepEqual(e.responses.at(-1).response.state,initial);
    assert.deepEqual(e.posts,[]);
});

test('stock count no-match resets filters by keyboard and keeps zero/unavailable options at 320px', async t=>{
    const e=await environment(t,320,true,false);
    const initial=await enter(e);
    assert.equal(initial.variants.length,3);
    const query=e.page.getByLabel('Find options by name or SKU');
    await query.fill('not a saved option');
    await e.page.getByLabel('Stock status').selectOption('out');
    await Promise.all([
        e.page.waitForURL(url=>url.searchParams.get('stock')==='out'),
        e.page.getByRole('button',{name:'Find options',exact:true}).press('Enter'),
    ]);
    await e.page.getByText('No saved options match these filters.',{exact:true}).waitFor();
    assert.equal(await e.page.getByText(/This product has no saved options to count/).count(),0);
    assert.equal(await e.page.getByRole('button',{name:'Review counts',exact:true}).count(),0);
    await fits(e.page);
    await Promise.all([
        e.page.waitForURL(origin+base),
        keyboard(e.page,e.page.getByRole('link',{name:'Clear stock count filters',exact:true})),
    ]);
    assert.equal(await query.inputValue(),'');
    assert.equal(await e.page.getByLabel('Stock status').inputValue(),'');
    await e.page.getByLabel('Counted units for Option 3',{exact:true}).waitFor();
    const zeroUnavailable=e.page.locator('section.card').filter({has:e.page.getByRole('heading',{name:'Option 3',exact:true})});
    assert.match(await zeroUnavailable.innerText(),/Captured stock 0.*Unavailable/);
    assert.deepEqual(e.responses.at(-1).response.state,initial);
    assert.deepEqual(e.posts,[]);
    await fits(e.page);
});

async function retainedCounts(e){
    const region=e.page.getByRole('region',{name:'Retained count entries',exact:true});await region.waitFor();
    assert.ok((await region.innerText()).includes(note));
    const items=region.getByRole('listitem');assert.equal(await items.count(),2);
    assert.match(await items.nth(0).innerText(),/Option 1[\s\S]*Captured stock: 7[\s\S]*Entered count: 0/);
    assert.match(await items.nth(1).innerText(),/Option 2[\s\S]*Captured stock: 3[\s\S]*Entered count: 5/);
    const form=e.page.locator('form[action="'+base+'/apply"]');
    assert.equal(await form.locator('input[name="rows[1][count]"]').inputValue(),'0');
    assert.equal(await form.locator('input[name="rows[2][count]"]').inputValue(),'5');
    assert.equal(await form.locator('input[name="rows[1][recorded]"]').inputValue(),'7');
    assert.equal(await form.locator('input[name="rows[2][recorded]"]').inputValue(),'3');
    assert.equal((await form.locator('input[name=note]').inputValue()).replaceAll('\r\n','\n'),note);
    assert.doesNotMatch(await e.page.locator('main').innerText(),/operation_key|fingerprint|product_revision/,'retained entries have human labels instead of raw request JSON');
}
async function apply(e){
    const checkbox=e.page.getByRole('checkbox',{name:'I approve applying these reviewed stock counts.'});
    await tabTo(e.page,checkbox,false);await e.page.keyboard.press('Space');assert.equal(await checkbox.isChecked(),true);
    await keyboard(e.page,e.page.getByRole('button',{name:'Apply reviewed counts',exact:true}));
}

for(const[width,dark]of[[320,false],[390,false],[1440,true]])test(`native count review confirmation receipt and history ${width}px ${dark?'dark':'light'}`,async t=>{
    const e=await environment(t,width,dark),before=await enter(e);assert.deepEqual(stock(before),[[1,7,1,1],[2,3,1,1],[3,0,1,0]]);
    assert.equal(await e.page.getByLabel('Counted units for Option 3',{exact:true}).inputValue(),'');
    await review(e);assert.deepEqual(e.responses.at(-1).response.state,before,'review saves no quantities, audits or receipt');
    const reviewSummary=e.page.getByRole('region',{name:'Reviewed count overview'});
    assert.deepEqual(await reviewSummary.locator('dt').allTextContents(),['Counted options','Increases','Decreases','Unchanged']);
    assert.deepEqual(await reviewSummary.locator('dd').allTextContents(),['2','1','1','0']);
    assert.match(await reviewSummary.innerText(),/option records, not total units/);

    assert.match(await e.page.locator('main').innerText(),/Saved 7\s*→\s*Counted 0\s*·\s*Difference -7/);
    assert.equal(await e.page.getByRole('heading',{name:'Option 3',exact:true}).count(),0,'blank option is absent from the reviewed change list');
    assert.ok((await e.page.locator('main').innerText()).includes(note));
    const postCount=e.posts.length;await keyboard(e.page,e.page.getByRole('button',{name:'Apply reviewed counts',exact:true}));
    assert.equal(e.posts.length,postCount,'native required confirmation prevents an apply POST');
    assert.equal(await e.page.getByRole('checkbox',{name:'I approve applying these reviewed stock counts.'}).evaluate(element=>element.validity.valueMissing),true);
    if(dark)await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');await fits(e.page);await capture(e,'review');
    await apply(e);await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
    const operation=e.posts.at(-1);assert.equal(operation.response.status,302);assert.match(operation.response.headers.Location,/\/receipts\/[a-f0-9]{64}$/);
    const after=e.responses.at(-1).response.state;assert.deepEqual(stock(after),[[1,0,2,1],[2,5,2,1],[3,0,1,0]]);
    assert.equal(after.operations,1);assert.equal(after.stockAudits.length-before.stockAudits.length,2);unchangedSideEffects(before,after);
    const receiptSummary=e.page.getByRole('region',{name:'Recorded count overview'});
    assert.deepEqual(await receiptSummary.locator('dd').allTextContents(),['2','1','1','0']);
    assert.equal(await reviewSummary.count(),0);

    assert.ok((await e.page.locator('main').innerText()).includes(note));assert.equal(await e.page.getByRole('button',{name:'Apply reviewed counts',exact:true}).count(),0);
    if(dark)await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');await fits(e.page);await capture(e,'receipt');
    const history=e.page.getByRole('link',{name:'View this option’s saved stock history',exact:true}).first();assert.equal(await history.getAttribute('href'),variants+'/1/stock-history');
    await keyboard(e.page,history);await e.page.getByRole('heading',{name:'Saved stock history',exact:true}).waitFor();assert.equal(e.responses.at(-1).response.status,200);
    const afterHistory=e.responses.at(-1).response.state;assert.deepEqual(afterHistory,after,'history is read-only');await fits(e.page);
    await e.page.goto(origin+base);const saved=e.page.locator('#saved-stock-counts');assert.equal(await saved.evaluate(element=>element.open),false,'saved history is a native secondary task');
    await keyboard(e.page,saved.locator(':scope>summary'));assert.equal(await saved.evaluate(element=>element.open),true);
    const savedLink=saved.getByRole('link',{name:'Open saved stock count #1',exact:true});assert.equal(await savedLink.getAttribute('href'),base+'?receipt=1');
    await keyboard(e.page,savedLink);await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
    assert.ok((await e.page.locator('main').innerText()).includes(note));assert.deepEqual(e.responses.at(-1).response.state,after,'rediscovering a stored receipt is read-only');
    await fits(e.page);await capture(e,'rediscovered');
    for(const scope of [{customer:2,path:base+'?receipt=1'},{customer:1,path:base.replace('/services/10/','/services/11/')+'?receipt=1'}]){const denied=await e.fixture(scope);assert.equal(denied.status,404);assert.equal(denied.body.includes(note),false);assert.deepEqual(denied.state,after);}
});

test('native blank-count validation retains the note and explicit unchanged zero count records no stock edit',async t=>{
    const e=await environment(t),before=await enter(e);
    await e.page.locator('#count-note').fill(note);await keyboard(e.page,e.page.getByRole('button',{name:'Review counts',exact:true}));await e.page.getByRole('alert').waitFor();
    assert.equal(e.responses.at(-1).response.status,422);assert.deepEqual(e.responses.at(-1).response.state,before);
    assert.equal(await e.page.locator('#count-note').inputValue(),note);assert.match(await e.page.getByRole('alert').innerText(),/Zero is a valid count/);
    const boundaryNote='界'.repeat(500);await review(e,{3:'0'},boundaryNote);
    assert.deepEqual(await e.page.getByRole('region',{name:'Reviewed count overview'}).locator('dd').allTextContents(),['1','0','0','1']);
    assert.ok((await e.page.locator('main').innerText()).includes(boundaryNote));await keyboard(e.page,e.page.getByRole('button',{name:'Edit these counts',exact:true}));
    await e.page.getByRole('heading',{name:'Enter stock counts',exact:true}).waitFor();assert.equal(await e.page.getByLabel('Counted units for Option 3',{exact:true}).inputValue(),'0');assert.equal(await e.page.locator('#count-note').inputValue(),boundaryNote);
    await keyboard(e.page,e.page.getByRole('button',{name:'Review counts',exact:true}));await apply(e);await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
    const after=e.responses.at(-1).response.state;assert.deepEqual(stock(after),stock(before));assert.equal(after.stockAudits.length,before.stockAudits.length);assert.equal(after.operations,1);unchangedSideEffects(before,after);
    assert.deepEqual(await e.page.getByRole('region',{name:'Recorded count overview'}).locator('dd').allTextContents(),['1','0','0','1']);
    assert.match(await e.page.locator('main').innerText(),/Unchanged; no stock edit was needed/);assert.ok((await e.page.locator('main').innerText()).includes(boundaryNote),'all500 Unicode note characters survive the native entry, review and receipt');await fits(e.page);
});

test('stale stock refuses the complete apply while retaining entered quantities and private Unicode note',async t=>{
    const e=await environment(t);await enter(e);await review(e);
    const changed=await e.fixture({control:'drift',id:2,quantity:9});await apply(e);await e.page.getByRole('heading',{name:'Check your stock count',exact:true}).waitFor();
    assert.equal(e.responses.at(-1).response.status,409);assert.deepEqual(e.responses.at(-1).response.state,changed.state);
    await retainedCounts(e);
    assert.equal(await e.page.getByRole('button',{name:'Apply reviewed counts',exact:true}).count(),0);assert.equal(e.posts.filter(record=>record.path===base+'/apply').length,1);await fits(e.page);await capture(e,'stale');
});

test('post-commit uncertainty recovers through the original receipt and explicit exact replay never reapplies stock',async t=>{
    const e=await environment(t);const before=await enter(e);await review(e);e.controls.commitFault='after';await apply(e);
    await e.page.getByRole('heading',{name:'Check your stock count',exact:true}).waitFor();assert.equal(e.responses.at(-1).response.status,503);
    const original=e.posts.at(-1),committed=original.response.state;assert.deepEqual(stock(committed),[[1,0,2,1],[2,5,2,1],[3,0,1,0]]);assert.equal(committed.operations,1);unchangedSideEffects(before,committed);
    await retainedCounts(e);assert.equal(e.posts.filter(record=>record.path===base+'/apply').length,1);
    const recovery=e.page.getByRole('link',{name:'Check this request’s receipt',exact:true});const receiptUrl=await recovery.getAttribute('href');
    const[popup]=await Promise.all([e.context.waitForEvent('page'),keyboard(e.page,recovery)]);await popup.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();assert.equal(await popup.evaluate(()=>window.opener),null);assert.ok((await popup.locator('main').innerText()).includes(note));await fits(popup);
    const checked=await e.fixture({path:receiptUrl});assert.deepEqual(checked.state,committed,'reading uncertain request receipt changes no stock');
    const changed=await e.fixture({control:'drift',id:1,quantity:11});
    const retry=e.page.getByRole('checkbox',{name:'I have checked the receipt and want to retry this exact request.'});await tabTo(e.page,retry,false);await e.page.keyboard.press('Space');
    await keyboard(e.page,e.page.getByRole('button',{name:'Retry this exact reviewed request',exact:true}));await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
    const replay=e.responses.at(-1).response;assert.deepEqual(replay.state,changed.state,'same-key replay returns its historical receipt without reverting a later count');assert.equal(e.posts.filter(record=>record.path===base+'/apply').length,2);
    assert.match(await e.page.locator('main').innerText(),/Recorded before 7\s*→\s*Counted 0/);assert.match(await e.page.locator('main').innerText(),/Current stock may have changed/);await fits(e.page);await capture(e,'recovered');
    for(const scope of [{customer:2,path:receiptUrl},{customer:1,path:receiptUrl.replace('/services/10/','/services/11/')},{roles:['admin'],path:receiptUrl}]){
        const denied=await e.fixture(scope);assert.ok([403,404].includes(denied.status));assert.equal(denied.body.includes(note),false);assert.deepEqual(denied.state,changed.state);
    }
});


test('enhanced entry keeps unsaved counts after canceled leaving and native invalid submission',async t=>{
    const e=await environment(t,390,false,true);const before=await enter(e);
    const count=e.page.getByLabel('Counted units for Option 1',{exact:true});await count.fill('2');await e.page.locator('#count-note').fill(note);
    const cancelLeaving=async()=>{const waiting=e.page.waitForEvent('dialog');const click=e.page.getByRole('link',{name:'Back to variants and stock',exact:true}).click();const dialog=await waiting;assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();await click;assert.equal(new URL(e.page.url()).pathname,base);};
    await cancelLeaving();assert.equal(await count.inputValue(),'2');assert.equal(await e.page.locator('#count-note').inputValue(),note);
    await count.fill('-1');await keyboard(e.page,e.page.getByRole('button',{name:'Review counts',exact:true}));
    assert.equal(e.posts.length,0,'native count pattern prevents a rejected value from posting');assert.equal(await count.evaluate(element=>element.validity.patternMismatch),true);
    await cancelLeaving();assert.equal(await count.inputValue(),'-1');assert.equal(await e.page.locator('#count-note').inputValue(),note);
    await count.fill('0');await keyboard(e.page,e.page.getByRole('button',{name:'Review counts',exact:true}));await e.page.getByRole('heading',{name:'Review stock counts',exact:true}).waitFor();
    assert.equal(e.posts.length,1);assert.deepEqual(e.responses.at(-1).response.state,before);assert.ok((await e.page.locator('main').innerText()).includes(note));await fits(e.page);await capture(e,'enhanced-review');
});

test('native filtered Edit keeps both reviewed counts and original baselines when saved stock leaves the filter',async t=>{
    const e=await environment(t);await enter(e);
    await e.fixture({control:'drift',id:1,quantity:0});await e.fixture({control:'drift',id:2,quantity:0});
    await e.page.getByLabel('Stock status',{exact:true}).selectOption('out');
    // The old and filtered documents use the same heading. Wait for the
    // filter's navigation, not a heading that is already on screen.
    await Promise.all([
        e.page.waitForURL(url=>url.pathname===base && url.searchParams.get('stock')==='out'),
        keyboard(e.page,e.page.getByRole('button',{name:'Find options',exact:true})),
    ]);
    await e.page.getByRole('heading',{name:'Enter stock counts',exact:true}).waitFor();
    assert.equal(new URL(e.page.url()).searchParams.get('stock'),'out');
    await review(e,{1:'2',2:'4'});
    const reviewed=e.posts.at(-1),original=new URLSearchParams(reviewed.formEncoded);
    for(const id of [1,2]){assert.equal(original.get(`rows[${id}][recorded]`),'0');assert.equal(original.get(`rows[${id}][revision]`),'2');}
    const changed=await e.fixture({control:'drift',id:1,quantity:6});
    await keyboard(e.page,e.page.getByRole('button',{name:'Edit these counts',exact:true}));
    await e.page.getByRole('heading',{name:'Enter stock counts',exact:true}).waitFor();
    await capture(e,'filtered-retained-edit');
    const form=e.page.locator('form[data-stock-count-entry]');
    assert.equal(await form.locator('[name="rows[1][count]"]').count(),1,'the reviewed option leaving the current out-of-stock filter remains in the editable request');
    for(const[id,value]of[[1,'2'],[2,'4']]){
        const count=form.locator(`[name="rows[${id}][count]"]`);assert.equal(await count.inputValue(),value);assert.equal(await count.isVisible(),true);
        assert.equal(await form.locator(`[name="rows[${id}][recorded]"]`).inputValue(),'0','fresh comparison never rebases the captured stock');
        assert.equal(await form.locator(`[name="rows[${id}][revision]"]`).inputValue(),'2','fresh comparison never rebases the captured revision');
    }
    assert.equal(await form.locator('#count-note').inputValue(),note);
    for(const id of [1,2]){const row=form.locator('section').filter({has:e.page.locator(`[name="rows[${id}][count]"]`)});assert.match(await row.innerText(),/Captured stock 0/,'the original stock baseline is human-readable for both retained counts');if(id===1)assert.match(await row.innerText(),/Currently saved 6/);}
    assert.deepEqual(e.responses.at(-1).response.state,changed.state,'editing writes no stock, receipt or audit');
    await keyboard(e.page,e.page.getByRole('button',{name:'Review counts',exact:true}));
    await e.page.getByRole('alert').waitFor();
    const retried=e.posts.at(-1),submitted=new URLSearchParams(retried.formEncoded);assert.equal(retried.response.status,409,'stale retained row prevents a smaller replacement review');
    for(const id of [1,2])for(const field of ['count','recorded','revision'])assert.equal(submitted.get(`rows[${id}][${field}]`),original.get(`rows[${id}][${field}]`),'the next native POST keeps every reviewed row and its baseline');
    assert.equal(submitted.get('note').replaceAll('\r\n','\n'),note);assert.deepEqual(retried.response.state,changed.state);
    assert.equal(e.posts.filter(record=>record.path===base+'/apply').length,0,'neither editing nor stale review confirms stock');await fits(e.page);await capture(e,'filtered-retained-stale');
});


test('an unavailable stock count stays visible without hiding other receipts or the native worksheet',async t=>{
    const e=await environment(t,390,false,false);
    for(const noteText of ['Verified private count', 'Unverified private count']){
        await enter(e);
        await review(e,{1:'7'},noteText);
        await apply(e);
        await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
    }
    const after=await e.fixture({control:'invalidate-latest-receipt', path:base});
    await enter(e);
    const saved=e.page.locator('#saved-stock-counts');
    await keyboard(e.page,saved.getByText('Saved stock count receipts',{exact:true}));
    const warning=saved.getByText(/This receipt could not be verified/);
    await warning.waitFor({state:'visible'});
    assert.equal(await saved.getByRole('heading',{name:'Stock count #2',exact:true}).count(),1);
    assert.equal(await saved.getByRole('link',{name:'Open saved stock count #2',exact:true}).count(),0);
    assert.doesNotMatch(await saved.innerText(),/Unverified private count/);
    const valid=saved.getByRole('link',{name:'Open saved stock count #1',exact:true});
    await keyboard(e.page,valid);
    await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
    assert.match(await e.page.locator('main').innerText(),/Verified private count/);
    assert.deepEqual(e.responses.at(-1).response.state,after.state);
    await fits(e.page);
});

for(const dark of [false,true])test('Native stock counts keep exact overview and review words readable at enlarged text '+(dark?'dark':'light'),{timeout:30000},async t=>{
 const e=await environment(t,320,dark),before=await enter(e),failures=[];
 const audit=async state=>{
  for(const [width,scale] of [[320,200],[390,200],[768,200],[320,100],[390,100],[1440,100]]){
   await e.page.setViewportSize({width,height:950});await e.page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await e.page.locator('.store-stock-count').evaluate(root=>{
    const outer=root.getBoundingClientRect(),words=[],controls=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent||!parent.getClientRects().length||parent.closest('[hidden],script,style,.visually-hidden,option,.site-navigation')||parent.closest('details:not([open])')&&!parent.closest('summary'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push({word:m[0],tag:parent.tagName});
     }
    }
    for(const el of root.querySelectorAll('a,button,input:not([type=hidden]),select,textarea,summary')){
     if(!el.getClientRects().length||el.closest('.site-navigation')||el.closest('details:not([open])')&&!el.closest('summary'))continue;
     const r=el.getBoundingClientRect();if(r.left<outer.left-1||r.right>outer.right+1||r.right>innerWidth+1)controls.push({text:el.innerText||el.id,left:r.left,right:r.right});
    }
    const overview=root.querySelector('.stock-count-overview'),card=overview?.querySelector('.card-body');
    return{contentWidth:outer.width,words,controls,pageOverflow:document.documentElement.scrollWidth-innerWidth,
      overview:overview&&{cardPadding:parseFloat(getComputedStyle(card).paddingInlineStart),labelFont:parseFloat(getComputedStyle(overview.querySelector('dt')).fontSize),countFont:parseFloat(getComputedStyle(overview.querySelector('dd')).fontSize),columns:getComputedStyle(overview).gridTemplateColumns.split(' ').length}};
   });
   if(report.words.length||report.controls.length||report.pageOverflow>1)failures.push({state,width,scale,...report});
   if(report.overview){
    assert.equal(report.overview.labelFont,scale===200?32:16);
    const expectedFont=scale===200?({320:41.76,390:41.97,768:43.104})[width]:({320:21.36,390:21.57,1440:24})[width];
    assert.ok(Math.abs(report.overview.countFont-expectedFont)<.05,'Saved numeric type stays full size');
    const columns=scale===200?({320:1,390:1,768:2})[width]:({320:1,390:2,1440:6})[width];
    assert.equal(report.overview.columns,columns,'Existing grid tracks stay unchanged');
    if(scale===100||width!==320)assert.ok(Math.abs(report.overview.cardPadding-(scale===200?(width<768?35.2:44.8):width===1440?22.4:17.6))<.1,'Ordinary summary gutters stay unchanged');
   }
  }
 };
 assert.deepEqual(stock(before),[[1,7,1,1],[2,3,1,1],[3,0,1,0]]);
 await keyboard(e.page,e.page.locator('#saved-stock-counts > summary'));
 await audit('entry');
 await review(e,{1:'0',2:'5',3:'0'});
 assert.deepEqual(e.responses.at(-1).response.state,before);
 const overview=e.page.getByRole('region',{name:'Reviewed count overview'});
 assert.deepEqual(await overview.locator('dt').allTextContents(),['Counted options','Increases','Decreases','Unchanged']);
 assert.deepEqual(await overview.locator('dd').allTextContents(),['3','1','1','1']);
 assert.match(await overview.innerText(),/option records, not total units/);
 await audit('review');
 const count=e.posts.length;await keyboard(e.page,e.page.getByRole('button',{name:'Apply reviewed counts',exact:true}));assert.equal(e.posts.length,count);
 await apply(e);await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
 const after=e.responses.at(-1).response.state;
 assert.deepEqual(stock(after),[[1,0,2,1],[2,5,2,1],[3,0,1,0]]);
 assert.equal(after.operations,1);assert.equal(after.stockAudits.length-before.stockAudits.length,2);unchangedSideEffects(before,after);
 const receipt=e.page.getByRole('region',{name:'Recorded count overview'});
 assert.deepEqual(await receipt.locator('dd').allTextContents(),['3','1','1','1']);
 assert.ok((await e.page.locator('main').innerText()).includes(note));
 await audit('receipt');
 assert.equal(e.posts.filter(p=>p.path===base+'/apply').length,1);
 assert.deepEqual(failures,[]);
});

for(const dark of [false,true])test('Saved stock chronology keeps exact recorded counts readable at enlarged text '+(dark?'dark':'light'),async t=>{
 const e=await environment(t,320,dark,false),before=await enter(e);
 await review(e);await apply(e);
 await e.page.getByRole('heading',{name:'Recorded stock count',exact:true}).waitFor();
 const counted=e.responses.at(-1).response.state;
 assert.deepEqual(stock(counted),[[1,0,2,1],[2,5,2,1],[3,0,1,0]]);
 unchangedSideEffects(before,counted);
 const postCount=e.posts.length;
 const history=e.page.getByRole('link',{name:'View this option’s saved stock history',exact:true}).first();
 await keyboard(e.page,history);await e.page.getByRole('heading',{name:'Saved stock history',exact:true}).waitFor();
 assert.equal(new URL(e.page.url()).pathname,variants+'/1/stock-history');
 const row=e.page.getByRole('list',{name:'Saved stock records',exact:true}).getByRole('listitem');
 assert.equal(await row.count(),1);
 assert.equal(await row.getByRole('heading',{name:'Stock changed',exact:true}).count(),1);
 assert.match(await row.innerText(),/2026-12-04 12:00:00 · Sample owner/);
 assert.deepEqual(await row.locator('dt').allTextContents(),['Previous stock on hand','Saved stock on hand','Quantity change','Saved variant version']);
 assert.deepEqual(await row.locator('dd').allTextContents(),['7','0','-7','2']);
 assert.ok(await e.page.getByText('Currently saved stock on hand: 0',{exact:true}).isVisible());
 assert.match(await e.page.locator('main').innerText(),/SKU MUG-1/);
 const download=e.page.getByRole('link',{name:'Download these stock records',exact:true});
 const href=await download.getAttribute('href'),pinned=new URL(href,origin);
 assert.equal(pinned.pathname,variants+'/1/stock-history');
 assert.ok(Number(pinned.searchParams.get('through'))>0);
 assert.match(pinned.searchParams.get('page'),/^[0-9a-f]{64}$/);
 const problems=[];
 for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[320,100],[390,100],[1440,100]]){
  await e.page.setViewportSize({width,height:950});await e.page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
  const report=await row.evaluate(card=>{
   const words=[],outside=[],walker=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);let node;
   while(node=walker.nextNode()){
    const parent=node.parentElement;if(!parent?.getClientRects().length||parent.closest('[hidden],script,style'))continue;
    for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
     const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
     const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
     if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
     const edge=card.getBoundingClientRect();
     if(rects.some(r=>r.left<edge.left-1||r.right>edge.right+1))outside.push(m[0]);
    }
   }
   const dl=card.querySelector('dl'),dt=card.querySelector('dt');
   return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,
    padding:parseFloat(getComputedStyle(card).paddingInlineStart),
    headingSize:parseFloat(getComputedStyle(card.querySelector('h3')).fontSize),
    labelSize:parseFloat(getComputedStyle(dt).fontSize),
    ratio:dt.getBoundingClientRect().width/dl.getBoundingClientRect().width};
  });
  if(report.words.length||report.outside.length||report.overflow>1)problems.push({width,scale,...report});
  assert.equal(report.headingSize,scale===200?40:20);
  assert.equal(report.labelSize,scale===200?32:16);
  if(scale===100){
   assert.equal(report.padding,24);assert.ok(Math.abs(report.ratio-(width<576?1:.5))<.01);
  }
  assert.equal(await download.getAttribute('href'),href);
 }
 await e.page.setViewportSize({width:320,height:950});await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await tabTo(e.page,download);assert.equal(await download.evaluate(el=>el===document.activeElement),true);
 assert.equal(e.posts.length,postCount);
 assert.deepEqual(e.responses.at(-1).response.state,counted);
 for(const route of [{path:variants+'/1/stock-history',customer:2},{path:variants.replace('/services/10/','/services/11/')+'/1/stock-history',customer:1}]){
  const denied=await e.fixture(route);assert.equal(denied.status,404);
  assert.doesNotMatch(denied.body.toString('utf8'),/Sample owner|MUG-1/);
 }
 assert.deepEqual((await e.fixture({path:variants+'/1/stock-history'})).state,counted);
 assert.deepEqual(problems,[]);
});
