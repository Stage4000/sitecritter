import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync,existsSync,mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const root=fileURLToPath(new URL('../..',import.meta.url)),origin='https://batches.example.test';let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN});});after(async()=>{await browser?.close();});
async function environment(t,width=390,javascript=false){
 const child=spawn(process.env.PHP_BINARY||'php',[resolve(root,'tests/Browser/store-variant-batch-fixture.php')]);const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let errors='',pending=Promise.resolve();child.stderr.on('data',value=>errors+=value);const ended=once(child,'exit');
 const ready=JSON.parse((await lines.next()).value);assert.equal(ready.ready,true,errors);
 const fixture=input=>{const request=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,errors);return JSON.parse(line.value);});pending=request.catch(()=>{});return request;};
 const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme:javascript?'dark':'light'}),posts=[],pageErrors=[];
 t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await ended)[0],0,errors);assert.deepEqual(pageErrors,[]);});
 await context.route('**/*',async route=>{const request=route.request(),url=new URL(request.url());if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});assert.equal(url.origin,origin,'Only isolated fixture routes');
  if(url.pathname.startsWith('/assets/')){const file=resolve(root,'public','.'+url.pathname);assert.ok(file.startsWith(resolve(root,'public/assets')+'/')&&existsSync(file));return route.fulfill({contentType:file.endsWith('.js')?'text/javascript':file.endsWith('.css')?'text/css':file.endsWith('.png')?'image/png':file.endsWith('.svg')?'image/svg+xml':'image/webp',body:readFileSync(file)});}
  if(url.pathname==='/favicon.ico')return route.fulfill({status:204});const response=await fixture({method:request.method(),path:url.pathname+url.search,formEncoded:request.postData()||''});if(request.method()==='POST')posts.push({form:request.postData(),...response});
  if(response.headers.Location){const next=new URL(response.headers.Location,url);assert.equal(next.origin,origin);return route.fulfill({status:200,headers:{refresh:'0; url='+next.href},body:''});}return route.fulfill({status:response.status,headers:response.headers,body:Buffer.from(response.bodyBase64,'base64')});
 });
 const page=await context.newPage();page.setDefaultTimeout(7000);page.on('pageerror',error=>pageErrors.push(error.message));return {page,context,fixture,posts,ids:ready.ids,width};
}
async function keyboard(page,locator){await locator.scrollIntoViewIfNeeded();for(let i=0;i<160&&!await locator.evaluate(e=>e===document.activeElement);i++)await page.keyboard.press('Tab');assert.equal(await locator.evaluate(e=>e===document.activeElement),true);assert.ok((await locator.boundingBox()).height>=44);await page.keyboard.press('Enter');}
async function submit(page,button){const loaded=page.waitForEvent('domcontentloaded');await keyboard(page,button);await loaded;}
async function fillRows(page,count=6){if(count>5)await submit(page,page.getByRole('button',{name:'Add 5 more rows',exact:true}));for(let i=0;i<count;i++){await page.locator('#batch-name-'+i).fill('Option '+i+' <authored>');await page.locator('#batch-sku-'+i).fill('BATCH-'+i);}}
async function geometry(e,label){if(e.width===1440)await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');const data=await e.page.evaluate(()=>({viewport:innerWidth,width:document.documentElement.scrollWidth,font:parseFloat(getComputedStyle(document.querySelector('.store-variant-batch')).fontSize)}));if(e.width===1440)assert.ok(data.font>=32,'actual 200 percent text is applied after each navigation');assert.ok(data.width<=data.viewport,'No document overflow');for(const button of await e.page.locator('.store-variant-batch').getByRole('button').all())if(await button.isVisible())assert.ok((await button.boundingBox()).height>=44);for(const link of await e.page.locator('.store-variant-batch .site-link').all())if(await link.isVisible())assert.ok((await link.boundingBox()).height>=44,'recovery and navigation links remain full-height targets');if(process.env.STORE_VARIANT_BATCH_SCREENSHOTS){mkdirSync(process.env.STORE_VARIANT_BATCH_SCREENSHOTS,{recursive:true});await e.page.screenshot({path:resolve(process.env.STORE_VARIANT_BATCH_SCREENSHOTS,label+'-'+e.width+'.png'),fullPage:true});}return data;}
for(const[width,javascript]of[[390,false],[1440,true]])test(`reviewed variant batch through saved option and private quote at ${width}px`,{timeout:60000},async t=>{
 const e=await environment(t,width,javascript),{page,ids,posts}=e,product='/services/10/store/products/'+ids.product,base=product+'/variant-batches';
 await page.goto(origin+product+'/variants/new');await page.getByLabel('Variant name',{exact:true}).fill('Unsaved single option');const popup=page.waitForEvent('popup');await keyboard(page,page.getByRole('link',{name:'Add several variants (new tab)',exact:true}));const batch=await popup;e.page=batch;await batch.waitForLoadState();assert.equal(await page.getByLabel('Variant name',{exact:true}).inputValue(),'Unsaved single option');assert.equal(await batch.evaluate(()=>window.opener===null),true);
 if(javascript)await batch.evaluate(()=>document.documentElement.style.fontSize='200%');await fillRows(batch);await geometry(e,'entry');if(javascript){const dialogPromise=batch.waitForEvent('dialog');const leaving=batch.getByRole('link',{name:'Back to variants and stock',exact:true}).click();const dialog=await dialogPromise;assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();await leaving;assert.equal(await batch.locator('#batch-name-0').inputValue(),'Option 0 <authored>');}const before=await e.fixture({method:'GET',path:base+'/new'});await submit(batch,batch.getByRole('button',{name:'Review variants',exact:true}));assert.equal(posts.at(-1).status,200);assert.deepEqual(posts.at(-1).state,before.state);await geometry(e,'review');
 const reviewed=batch.getByRole('region',{name:'Reviewed product and initial state'});
 assert.match(await reviewed.innerText(),new RegExp('Product #'+ids.product));
 assert.match(await reviewed.innerText(),/Workshop shirt/);
 assert.match(await reviewed.innerText(),/SHIRT/);
 assert.match(await reviewed.innerText(),/12\.50 USD per unit/);
 assert.match(await reviewed.innerText(),/Product version\s+1/);
 assert.match(await reviewed.innerText(),/Zero stock|0 units/);
 assert.match(await reviewed.innerText(),/Unavailable/);
 assert.match(await reviewed.innerText(),/later product price changes apply/);
 assert.equal(await batch.getByRole('button',{name:'Add these variants',exact:true}).count(),1);const countBeforeConfirm=posts.length;await keyboard(batch,batch.getByRole('button',{name:'Add these variants',exact:true}));assert.equal(await batch.locator('input[name=confirm]').evaluate(input=>input.validity.valueMissing),true);assert.equal(posts.length,countBeforeConfirm,'native confirmation blocks unconfirmed submission');await batch.getByLabel('I reviewed every row and want to add these unavailable variants.').check();await submit(batch,batch.getByRole('button',{name:'Add these variants',exact:true}));await batch.getByRole('heading',{name:'Saved variant batch',exact:true}).waitFor();assert.equal(posts.at(-1).status,303);await batch.getByRole('status').filter({hasText:/^6 variants were added at /}).waitFor({state:'visible',timeout:7000});await geometry(e,'receipt');
 const saved=posts.at(-1).state,newRows=saved.website_store_variants.filter(row=>row.sku.startsWith('BATCH-'));assert.equal(newRows.length,6);assert.ok(newRows.every(row=>Number(row.stock_quantity)===0&&Number(row.available)===0));assert.equal(Number(saved.website_store_variants.find(row=>Number(row.id)===ids.variant).stock_quantity),7);
 const receiptPath=new URL(batch.url()).pathname,receiptId=receiptPath.split('/').at(-1);
 const evidence=batch.getByRole('region',{name:'Receipt details'});
 assert.match(await evidence.innerText(),new RegExp('Batch receipt #'+receiptId));
 assert.match(await evidence.innerText(),new RegExp('Product #'+ids.product));
 assert.match(await evidence.innerText(),/Reviewed product version\s+1/);
 assert.match(await evidence.innerText(),/not a saved price record/);
 assert.doesNotMatch(await evidence.innerText(),/12\.50 USD/);
 await batch.goto(origin+base+'/new');await keyboard(batch,batch.getByRole('link',{name:new RegExp('6 variants ·.*Receipt #'+receiptId)}));await batch.waitForURL(origin+receiptPath);assert.equal(new URL(batch.url()).pathname,receiptPath);
 await keyboard(batch,batch.getByRole('link',{name:'Open saved variant Option 0 <authored>',exact:true}));await batch.getByLabel('Stock on hand',{exact:true}).fill('2');await batch.getByLabel('Availability',{exact:true}).selectOption('1');await submit(batch,batch.getByRole('button',{name:'Save variant draft',exact:true}));await batch.getByRole('link',{name:'Prepare quote',exact:true}).waitFor();const quoteLink=batch.getByRole('link',{name:'Prepare quote',exact:true});
 const quotePath=product+'/variants/'+newRows.find(row=>row.sku==='BATCH-0').id+'/quote';
 assert.equal(await quoteLink.getAttribute('href'),quotePath);
 const quoteReady=batch.waitForURL(origin+quotePath,{waitUntil:'domcontentloaded',timeout:7000});
 await keyboard(batch,quoteLink);await quoteReady;
 await batch.getByRole('heading',{name:'Prepare checkout quote',exact:true}).waitFor({state:'visible',timeout:7000});
 await batch.getByText('12.50 USD per unit · SKU BATCH-0',{exact:true}).waitFor({state:'visible',timeout:7000});
 assert.match(await batch.locator('main').innerText(),/12\.50/);assert.equal(await page.getByLabel('Variant name',{exact:true}).inputValue(),'Unsaved single option');
});
test('stale batch keeps every original row baseline and key without adding options',{timeout:45000},async t=>{
 const e=await environment(t),base='/services/10/store/products/'+e.ids.product+'/variant-batches/new';await e.page.goto(origin+base);await fillRows(e.page);const key=await e.page.locator('[name=operation_key]').inputValue();await submit(e.page,e.page.getByRole('button',{name:'Review variants',exact:true}));const before=await e.fixture({control:'source-change'});await e.page.getByLabel('I reviewed every row and want to add these unavailable variants.').check();await submit(e.page,e.page.getByRole('button',{name:'Add these variants',exact:true}));assert.equal(e.posts.at(-1).status,409);assert.deepEqual(e.posts.at(-1).state,before.state);for(let i=0;i<6;i++){assert.equal(await e.page.locator('#batch-name-'+i).inputValue(),'Option '+i+' <authored>');assert.equal(await e.page.locator('#batch-sku-'+i).inputValue(),'BATCH-'+i);}assert.equal(await e.page.locator('[name=product_revision]').inputValue(),'1');assert.equal(await e.page.locator('[name=operation_key]').inputValue(),key);await geometry(e,'stale');assert.equal(await e.page.getByRole('button',{name:'Add these variants',exact:true}).count(),0);
});
test('actual lost commit acknowledgement offers original receipt and exact replay after later edits',{timeout:45000},async t=>{
 const e=await environment(t),base='/services/10/store/products/'+e.ids.product+'/variant-batches/new';await e.page.goto(origin+base);await fillRows(e.page);await submit(e.page,e.page.getByRole('button',{name:'Review variants',exact:true}));await e.page.getByLabel('I reviewed every row and want to add these unavailable variants.').check();await e.fixture({control:'lose-create-commit'});await submit(e.page,e.page.getByRole('button',{name:'Add these variants',exact:true}));const uncertain=e.posts.at(-1);assert.equal(uncertain.status,503);assert.match(await e.page.locator('main').innerText(),/Do not assume nothing was added/);assert.equal(uncertain.state.website_store_variant_batch_operations.length,1);await geometry(e,'unknown');
 const original=uncertain.form;await e.fixture({control:'edit-created'});await e.fixture({control:'edit-product-after-batch'});const before=await e.fixture({method:'GET',path:base});const retry=await e.fixture({method:'POST',path:base,formEncoded:original});assert.equal(retry.status,303);assert.deepEqual(retry.state,before.state);await submit(e.page,e.page.getByRole('button',{name:'Check original batch receipt',exact:true}));await e.page.getByRole('heading',{name:'Saved variant batch',exact:true}).waitFor();const receipt=e.page.getByRole('main');const originalName=receipt.getByText('Option 0 <authored>',{exact:true});await originalName.waitFor({state:'visible',timeout:7000});await originalName.scrollIntoViewIfNeeded();assert.match(await receipt.innerText(),/Option 0 <authored>/);assert.doesNotMatch(await receipt.innerText(),/Later saved name/);
 const evidence=e.page.getByRole('region',{name:'Receipt details'});
 assert.match(await evidence.innerText(),/Current product name\s+Renamed source/);
 assert.match(await evidence.innerText(),/Reviewed product version\s+1/);
 assert.doesNotMatch(await evidence.innerText(),/99\.99 USD|12\.50 USD/);
});
test('invalid native row retains text and role revocation prevents even a prepared request',{timeout:45000},async t=>{
 const e=await environment(t),base='/services/10/store/products/'+e.ids.product+'/variant-batches/new';await e.page.goto(origin+base);await e.page.locator('#batch-name-0').fill('Keep this authored name');await e.page.locator('#batch-sku-0').fill('bad code');await submit(e.page,e.page.getByRole('button',{name:'Review variants',exact:true}));assert.equal(e.posts.at(-1).status,422);assert.equal(await e.page.locator('#batch-name-0').inputValue(),'Keep this authored name');assert.equal(await e.page.locator('#batch-sku-0').getAttribute('aria-invalid'),'true');await e.page.locator('#batch-sku-0').fill('SAFE-1');await submit(e.page,e.page.getByRole('button',{name:'Review variants',exact:true}));await e.page.getByLabel('I reviewed every row and want to add these unavailable variants.').check();const before=await e.fixture({control:'revoke-role'});await submit(e.page,e.page.getByRole('button',{name:'Add these variants',exact:true}));assert.equal(e.posts.at(-1).status,403);assert.deepEqual(e.posts.at(-1).state,before.state);await geometry(e,'access-unavailable');
});

test('reviewed variant source evidence remains readable at 320px and in forced colors',{timeout:45000},async t=>{
    const e=await environment(t,320,false),base='/services/10/store/products/'+e.ids.product+'/variant-batches/new';
    await e.page.goto(origin+base);
    await fillRows(e.page,1);
    const before=await e.fixture({method:'GET',path:base});
    await submit(e.page,e.page.getByRole('button',{name:'Review variants',exact:true}));
    assert.deepEqual(e.posts.at(-1).state,before.state);
    const evidence=e.page.getByRole('region',{name:'Reviewed product and initial state'});
    await evidence.waitFor();
    assert.match(await evidence.innerText(),/12\.50 USD per unit/);
    assert.match(await evidence.innerText(),/0 units in stock/);
    await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await e.page.emulateMedia({forcedColors:'active'});
    await geometry(e,'narrow-review');
    assert.equal(await evidence.isVisible(),true);
    assert.equal(await e.page.getByRole('button',{name:'Add these variants',exact:true}).isEnabled(),true);
    assert.equal(await e.page.locator('input[name=confirm]').isChecked(),false);
});
