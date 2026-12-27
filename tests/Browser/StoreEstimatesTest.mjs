import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync} from 'node:fs';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {resolve} from 'node:path';

const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8');
const root=new URL('../../',import.meta.url);
const origin='https://estimates.example.test',base='/services/10/store',estimates=base+'/estimates';
const csrf={_csrf:'store-fixture-token'};
const product={...csrf,name:'Office mug',sku:'MUG',description:'Private product',price:'19.90',available:'1',revision:'0'};
const option={...csrf,name:'Blue',sku:'BLUE',stock_quantity:'8',available:'1',revision:'0'};
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN});});
after(async()=>{await browser?.close();});

async function environment(t,width=390,javascript=true,dark=false){
    const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./store-estimates-fixture.php',import.meta.url))]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    let errors='';child.stderr.on('data',bytes=>errors+=bytes);const completed=once(child,'exit');
    t.after(async()=>{child.stdin.end();const [code]=await completed;assert.equal(code,0,errors);});
    assert.equal(JSON.parse((await lines.next()).value).ready,true,errors);
    let pending=Promise.resolve();
    const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,errors);return JSON.parse(line.value);});pending=next.catch(()=>{});return next;};
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme:dark?'dark':'light'});
    t.after(()=>context.close());const responses=[];const posts=[];
    await context.route('**/*',async route=>{
        const req=route.request(),url=new URL(req.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No external requests or provider handoffs');
        if(/^\/assets\/[a-z0-9-]+\.(css|js)$/.test(url.pathname))return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body:readFileSync(new URL('public'+url.pathname,root),'utf8')});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        assert.match(url.pathname,/^\/services\/(10|11)\/store(?:\/[a-z0-9/-]+)?$/);
        const input={method:req.method(),path:url.pathname+url.search,formEncoded:req.postData()||''};
        if(req.method()==='POST')posts.push(input);
        const result=await fixture(input);responses.push(result);
        if(result.headers.Location){const target=new URL(result.headers.Location,url);assert.equal(target.origin,origin);return route.fulfill({status:200,contentType:'text/html',headers:{refresh:`0; url=${target.href}`},body:''});}
        return route.fulfill({status:result.status,headers:result.headers,body:result.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(6000);
    return {page,context,fixture,responses,posts};
}
async function keyboard(page,target){
    await target.focus();assert.equal(await target.evaluate(el=>el===document.activeElement),true);
    assert.ok(await target.evaluate(el=>{const s=getComputedStyle(el);return el.getBoundingClientRect().height>=44&&((s.outlineStyle!=='none'&&parseFloat(s.outlineWidth)>0)||s.boxShadow!=='none');}),'Large target with visible keyboard focus');
    await page.keyboard.press('Enter');
}
async function fits(page){assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No horizontal page overflow');}
async function seed(fixture){
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:product})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/1/variants/new',form:option})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...product,name:'Pen',sku:'PEN',price:'0.10'}})).status,302);
}
async function create(page,title='Office kit'){
    await page.goto(origin+estimates);await keyboard(page,page.getByRole('link',{name:'Start an estimate',exact:true}));
    await page.getByRole('heading',{name:'Start a private estimate'}).waitFor();
    await page.getByLabel('Estimate name',{exact:true}).fill(title);
    await keyboard(page,page.getByRole('button',{name:'Create working estimate'}));
    await page.getByRole('heading',{name:'Working estimate 1',exact:true}).waitFor();
}
async function add(page,name,variant=null,quantity='1'){
    await keyboard(page,page.getByRole('link',{name:'Add an item',exact:true}));
    await page.getByRole('heading',{name:'Choose a saved product',exact:true}).waitFor();
    await keyboard(page,page.getByRole('link',{name,exact:true}));
    if(variant!==null){await page.getByRole('heading',{name:'Choose an available option',exact:true}).waitFor();await keyboard(page,page.getByRole('link',{name:variant,exact:true}));}
    await page.getByLabel('Quantity',{exact:true}).fill(quantity);
    await keyboard(page,page.getByRole('button',{name:'Add item to estimate'}));
    await page.getByRole('heading',{name:'Working estimate 1',exact:true}).waitFor();
}
function noCommerce(state){
    assert.equal(state.website_store_checkout_drafts.length,0);assert.equal(state.jobs.length,0);assert.deepEqual(state.published,['.','..']);
    assert.equal(Number(state.website_store_variants[0].stock_quantity),8);
}

test('quantity preview keeps exact cents separate from saved totals and performs no write',{timeout:45000},async t=>{
    const {page,fixture,posts}=await environment(t,320,true,true);
    await seed(fixture); await create(page);
    await add(page,'Office mug','Blue','2'); await add(page,'Pen',null,'3');
    const counter=posts.length;
    const preview=page.locator('#estimate-quantity-preview');
    const saved=page.getByRole('region',{name:'Saved working item total',exact:true});
    await saved.getByText('40.10 USD',{exact:true}).waitFor();
    const mug=page.getByLabel('Quantity for Office mug · Blue',{exact:true});
    const pen=page.getByLabel('Quantity for Pen',{exact:true});
    await mug.fill('3'); await pen.fill('4');
    await preview.getByText(/Unsaved quantity preview: 60.10 USD/).waitFor();
    await saved.getByText('40.10 USD',{exact:true}).waitFor();
    assert.equal(posts.length,counter);
    await pen.fill('1.5');
    assert.match(await preview.innerText(),/positive whole quantity/);
    const max=BigInt(await page.locator('[data-estimate-preview]').getAttribute('data-maximum-quantity'));
    await pen.fill((max + 1n).toString());
    assert.match(await preview.innerText(),/within the supported limits/);
    await mug.fill('0003'); await pen.fill('4');
    await preview.getByText(/Unsaved quantity preview: 60.10 USD/).waitFor();
    await mug.fill('2'); await pen.fill('3');
    assert.ok(await preview.isHidden());
    await fits(page);
    const savedCatalog=await fixture({method:'POST',path:base+'/products/2',form:{...product,name:'Pen',sku:'PEN',price:'0.20',revision:'1'}});
    assert.equal(savedCatalog.status,302);
    await page.reload();
    await pen.fill('4');
    assert.match(await preview.innerText(),/Review changed or unavailable item terms/);
    assert.equal(posts.length,counter);
});
for(const [width,javascript,dark] of [[390,false,false],[1440,true,true]])test(`guided multi-item working and immutable copy workflow at ${width}px JS ${javascript}`,{timeout:90000},async t=>{
    const {page,fixture,responses}=await environment(t,width,javascript,dark);await seed(fixture);await create(page);
    await add(page,'Office mug','Blue','2');await add(page,'Pen',null,'3');
    await page.getByLabel('Estimate name',{exact:true}).fill('Saved <script> office kit');
    await page.getByLabel('Private notes (optional)',{exact:true}).fill('Keep this note\n'+ 'LongText'.repeat(100));
    await page.getByLabel('Quantity for Office mug · Blue',{exact:true}).fill('3');
    await page.getByLabel('Quantity for Pen',{exact:true}).fill('4');
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));
    await page.getByRole('heading',{name:'Fixed estimate copy 1',exact:true}).waitFor();
    await page.getByRole('region',{name:'Saved item total',exact:true}).getByText('60.10 USD',{exact:true}).waitFor();
    assert.equal(await page.locator('.store-estimate-copy form,.store-estimate-copy button').count(),0);
    assert.equal(await page.getByRole('heading',{name:'Saved <script> office kit',exact:true}).count(),1);
    assert.equal(await page.locator('.store-estimate-copy script').count(),1,'Only existing navigation guard script');
    assert.equal(await page.evaluate(()=>document.querySelector('.store-estimate-copy script')?.hasAttribute('data-workspace-navigation')),true);
    const saved=responses.at(-1).state;noCommerce(saved);await fits(page);
    const textLink=page.getByRole('link',{name:'Download fixed estimate (.txt)',exact:true});
    const [receipt]=await Promise.all([page.waitForEvent('download'),keyboard(page,textLink)]);
    assert.equal(receipt.suggestedFilename(),'sitecritter-estimate-1.txt');
    const exactText=readFileSync(await receipt.path(),'utf8');
    assert.match(exactText,/Office mug \/ Blue\n  Quantity: 3\n  Unit price: 19[.]90 USD/);
    assert.match(exactText,/Fixed item total: 60[.]10 USD/);
    assert.doesNotMatch(exactText,/Keep this note|Saved <script>|\bPEN\b/);
    assert.deepEqual(responses.at(-1).state,saved);
    await page.emulateMedia({media:'print'});assert.equal(await page.getByRole('navigation',{name:'Main navigation',exact:true}).isVisible(),false);
    assert.match(await page.locator('.store-estimate-copy').innerText(),/not an order or a payment receipt/);
    const pdf=await page.pdf({format:'A4'});assert.equal(pdf.subarray(0,5).toString(),'%PDF-');
    await page.emulateMedia({media:'screen'});
    if(process.env.STORE_ESTIMATE_SCREENSHOTS)await page.screenshot({path:resolve(process.env.STORE_ESTIMATE_SCREENSHOTS,`fixed-${width}.png`),fullPage:true});
    await keyboard(page,page.getByRole('link',{name:'Back to working estimate',exact:true}));
    await page.getByRole('heading',{name:'Working estimate 1',exact:true}).waitFor();
    await page.getByLabel('Quantity for Office mug · Blue',{exact:true}).fill('2');
    await keyboard(page,page.getByRole('button',{name:'Save working estimate',exact:true}));
    await page.getByText('Saved working version 5.',{exact:false}).waitFor();
    await keyboard(page,page.getByRole('link',{name:/^Remove item\s*:\s*Pen$/}));
    await page.getByRole('heading',{name:'Remove an estimate item'}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Keep item',exact:true}));await page.getByRole('heading',{name:'Working estimate 1'}).waitFor();
    await keyboard(page,page.getByRole('link',{name:/^Remove item\s*:\s*Pen$/}));
    await keyboard(page,page.getByRole('button',{name:'Remove item from working estimate',exact:true}));
    await page.getByRole('heading',{name:'Working estimate 1'}).waitFor();assert.equal(await page.getByLabel('Quantity for Pen',{exact:true}).count(),0);
    await page.goto(origin+estimates+'/1/copies/1');
    await page.getByRole('region',{name:'Saved item total',exact:true}).getByText('60.10 USD',{exact:true}).waitFor();
    assert.deepEqual(responses.at(-1).state.website_store_estimate_copy_lines,saved.website_store_estimate_copy_lines);
    const [laterFile]=await Promise.all([page.waitForEvent('download'),keyboard(page,page.getByRole('link',{name:'Download fixed estimate (.txt)',exact:true}))]);
    assert.equal(readFileSync(await laterFile.path(),'utf8'),exactText);
    noCommerce(responses.at(-1).state);await fits(page);
});

test('native validation preserves the complete form and another tab cannot overwrite it',async t=>{
    const {page,context,fixture,responses}=await environment(t,390,false);await seed(fixture);await create(page);await add(page,'Office mug','Blue','2');await add(page,'Pen',null,'3');
    const before=responses.at(-1).state;
    await page.getByLabel('Estimate name',{exact:true}).fill('Retained new title');await page.getByLabel('Private notes (optional)',{exact:true}).fill('Retained note');
    await page.getByLabel('Quantity for Office mug · Blue',{exact:true}).fill('4');await page.getByLabel('Quantity for Pen',{exact:true}).fill('bad');
    await keyboard(page,page.getByRole('button',{name:'Save working estimate',exact:true}));await page.getByRole('alert').waitFor();
    assert.equal(responses.at(-1).status,422);assert.deepEqual(responses.at(-1).state,before);
    assert.equal(await page.getByLabel('Estimate name',{exact:true}).inputValue(),'Retained new title');assert.equal(await page.getByLabel('Quantity for Office mug · Blue',{exact:true}).inputValue(),'4');
    assert.equal(await page.getByLabel('Quantity for Pen',{exact:true}).inputValue(),'bad');
    const other=await context.newPage();await other.goto(origin+estimates+'/1');await other.getByLabel('Estimate name',{exact:true}).fill('Saved elsewhere');
    const submit=async (tab,name)=>{
        const control=tab.getByRole('button',{name,exact:true});
        const path=await control.evaluate(button=>new URL(button.getAttribute('formaction')||button.form.getAttribute('action'),location.href).pathname);
        const [response]=await Promise.all([
            tab.waitForResponse(event=>event.request().method()==='POST'&&new URL(event.url()).pathname===path),
            keyboard(tab,control),
        ]);
        return response;
    };
    // The old editor and its replacement have the same heading. Capture the
    // committed state only after the actual competing POST has finished.
    assert.equal((await submit(other,'Save working estimate')).status(),200);
    const current=(await fixture({method:'GET',path:estimates+'/1'})).state;
    assert.equal(current.website_store_estimates[0].title,'Saved elsewhere');
    assert.equal(Number(current.website_store_estimates[0].revision),Number(before.website_store_estimates[0].revision)+1);
    await page.getByLabel('Quantity for Pen',{exact:true}).fill('5');
    assert.equal((await submit(page,'Save fixed copy')).status(),409);
    await page.getByRole('link',{name:'Open current saved estimate (new tab)',exact:true}).waitFor();
    assert.deepEqual((await fixture({method:'GET',path:estimates+'/1'})).state,current);
    assert.match(await page.locator('main').innerText(),/Retained new title[\s\S]*Retained note[\s\S]*Item line 1: 4[\s\S]*Item line 2: 5/);
    assert.equal(await page.getByRole('button',{name:/Save/}).count(),0);
    const [fresh]=await Promise.all([context.waitForEvent('page'),keyboard(page,page.getByRole('link',{name:'Open current saved estimate (new tab)',exact:true}))]);
    await fresh.getByRole('heading',{name:'Working estimate 1'}).waitFor();assert.equal(await fresh.getByLabel('Estimate name',{exact:true}).inputValue(),'Saved elsewhere');
    assert.equal(await fresh.evaluate(()=>window.opener),null);await fits(page);await fits(fresh);
});

test('price changes are compared and accepted explicitly before a new copy while old copies stay fixed',async t=>{
    const {page,context,fixture,responses}=await environment(t,390,true);await seed(fixture);await create(page);await add(page,'Office mug','Blue','2');
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));await page.getByRole('heading',{name:'Fixed estimate copy 1'}).waitFor();
    const original=responses.at(-1).state.website_store_estimate_copy_lines;
    assert.equal((await fixture({method:'POST',path:base+'/products/1',form:{...product,revision:'1',price:'25.00',name:'Renamed mug'}})).status,302);
    await page.goto(origin+estimates+'/1');await page.getByText('Catalog terms changed.',{exact:true}).waitFor();
    const [review]=await Promise.all([context.waitForEvent('page'),keyboard(page,page.getByRole('link',{name:/^Review current terms \(new tab\)/}))]);
    await review.getByRole('heading',{name:'Review current item terms'}).waitFor();
    await review.getByRole('region',{name:'Saved working terms',exact:true}).getByText('19.90 USD',{exact:true}).waitFor();
    await review.getByRole('region',{name:'Current catalog terms',exact:true}).getByText('25.00 USD',{exact:true}).waitFor();
    const impact=review.getByRole('region',{name:'Compare item totals for the saved quantity',exact:true});
    assert.equal(await impact.count(),1,'Show what the price change means for the units already saved');
    assert.match(await impact.innerText(),/2 units[\s\S]*39\.80 USD[\s\S]*50\.00 USD[\s\S]*10\.20 USD more/);
    await review.getByLabel('Quantity with current terms',{exact:true}).fill('3');
    assert.match(await impact.innerText(),/2 units[\s\S]*50\.00 USD/,'A same-quantity comparison must not be presented as the new form total');
    await keyboard(review,review.getByRole('button',{name:'Accept current terms for this item',exact:true}));await review.getByRole('heading',{name:'Working estimate 1'}).waitFor();
    await keyboard(review,review.getByRole('button',{name:'Save fixed copy',exact:true}));await review.getByRole('heading',{name:'Fixed estimate copy 2'}).waitFor();
    await review.getByRole('region',{name:'Saved item total',exact:true}).getByText('75.00 USD',{exact:true}).waitFor();
    await page.goto(origin+estimates+'/1/copies/1');await page.getByRole('region',{name:'Saved item total',exact:true}).getByText('39.80 USD',{exact:true}).waitFor();
    assert.deepEqual(responses.at(-1).state.website_store_estimate_copy_lines.filter(line=>Number(line.copy_id)===1),original);
    noCommerce(responses.at(-1).state);await fits(review);
});

test('a fixed-copy readiness summary locates both item blockers without changing saved estimates',{timeout:45000},async t=>{
    const {page,fixture,responses,posts}=await environment(t,320,false);
    await seed(fixture);await create(page);
    await add(page,'Office mug','Blue','2');await add(page,'Pen',null,'3');
    const readiness=page.getByRole('region',{name:'Review items before creating a new fixed copy',exact:true});
    assert.equal(await readiness.count(),0);
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));
    await page.getByRole('heading',{name:'Fixed estimate copy 1'}).waitFor();
    const original=responses.at(-1).state.website_store_estimate_copy_lines;

    await page.goto(origin+estimates+'/1');
    await page.getByLabel('Private notes (optional)').fill('Save this working note');
    assert.equal((await fixture({method:'POST',path:base+'/products/2',form:{...product,name:'Pen',sku:'PEN',price:'0.25',revision:'1'}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/1/variants/1',form:{...option,stock_quantity:'0',revision:'1'}})).status,302);
    const saved=(await fixture({path:estimates+'/1'})).state;
    // Submit the older, clean page after the catalog changed. The transaction must still reject and roll back.
    assert.equal(await readiness.count(),0);
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));
    await page.getByRole('alert').waitFor();
    assert.equal(responses.at(-1).status,409);
    assert.deepEqual(responses.at(-1).state,saved);

    await page.goto(origin+estimates+'/1');
    await page.getByLabel('Private notes (optional)').fill('Save this working note');
    const count=posts.length;
    const links=readiness.getByRole('link');
    assert.deepEqual((await links.allTextContents()).map(s=>s.trim().replace(/\s+/g,' ')),
        ['Needs attention: Office mug · Blue','Changed terms: Pen']);
    for(const [link,heading] of [[links.nth(0),'Office mug · Blue'],[links.nth(1),'Pen']]){
        const fragment=await link.getAttribute('href');
        await Promise.all([page.waitForURL(url=>url.hash===fragment),keyboard(page,link)]);
        assert.equal(await page.evaluate(()=>document.activeElement.textContent.trim()),heading);
        assert.equal(await page.getByLabel('Private notes (optional)').inputValue(),'Save this working note');
    }
    assert.equal(posts.length,count);
    assert.deepEqual((await fixture({path:estimates+'/1'})).state,saved);
    await fits(page);

    const denied=await fixture({path:estimates+'/1',roles:['support']});
    assert.equal(denied.status,404);
    assert.doesNotMatch(denied.body,/Review items before creating a new fixed copy/);
    await keyboard(page,page.getByRole('button',{name:'Save working estimate',exact:true}));
    await page.getByText('Saved working version 4.',{exact:false}).waitFor();
    assert.equal(await page.getByLabel('Private notes (optional)').inputValue(),'Save this working note');
    assert.equal(responses.at(-1).state.website_store_estimate_copies.length,1);
    assert.deepEqual(responses.at(-1).state.website_store_estimate_copy_lines,original);
});

test('terms review does not compare an item total for more units than recorded stock',async t=>{
    const {page,context,fixture}=await environment(t,320,false);
    await seed(fixture);await create(page);await add(page,'Office mug','Blue','2');
    assert.equal((await fixture({method:'POST',path:base+'/products/1/variants/1',form:{...option,revision:'1',stock_quantity:'1'}})).status,302);
    const before=(await fixture({method:'GET',path:estimates+'/1'})).state;
    await page.goto(origin+estimates+'/1');
    const [review]=await Promise.all([context.waitForEvent('page'),keyboard(page,page.getByRole('link',{name:/^Review current terms/}))]);
    await review.getByRole('heading',{name:'Review current item terms'}).waitFor();
    await review.getByRole('alert').filter({hasText:/saved quantity exceeds recorded stock/}).waitFor();
    assert.equal(await review.getByRole('region',{name:'Compare item totals for the saved quantity',exact:true}).count(),0);
    assert.equal(await review.getByLabel('Quantity with current terms',{exact:true}).inputValue(),'2');
    assert.deepEqual((await fixture({method:'GET',path:estimates+'/1'})).state,before);
    await fits(review);
});

test('a real commit with a lost acknowledgement pauses and a matching replay cannot duplicate it',async t=>{
    const {page,context,fixture,responses,posts}=await environment(t,390,false);await seed(fixture);await create(page);await add(page,'Office mug','Blue','2');
    await page.getByLabel('Estimate name',{exact:true}).fill('Committed despite missing acknowledgement');
    await fixture({control:'lose-next-commit'});await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));
    await page.getByRole('heading',{name:'Check the saved estimate before retrying'}).waitFor();assert.equal(responses.at(-1).status,503);
    const committed=responses.at(-1).state;assert.equal(committed.website_store_estimate_copies.length,1);assert.equal(committed.website_store_estimate_copies[0].title,'Committed despite missing acknowledgement');
    const count=posts.length;await page.getByRole('alert').filter({hasText:'could not confirm'}).waitFor();assert.equal(posts.length,count);
    const [fresh]=await Promise.all([context.waitForEvent('page'),keyboard(page,page.getByRole('link',{name:'Open current saved estimate (new tab)',exact:true}))]);
    await fresh.getByRole('heading',{name:'Working estimate 1'}).waitFor();assert.equal(await fresh.getByLabel('Estimate name',{exact:true}).inputValue(),'Committed despite missing acknowledgement');
    const replay=await fixture(posts.at(-1));assert.equal(replay.status,302);assert.deepEqual(replay.state,committed);noCommerce(replay.state);
    assert.equal(await page.getByRole('button',{name:/Save/}).count(),0);await fits(page);
});

test('new source unavailability and source scope errors cannot freeze or alter a working estimate',async t=>{
    const {page,fixture,responses}=await environment(t,1440,false);await seed(fixture);await create(page);await add(page,'Office mug','Blue','2');
    assert.equal((await fixture({method:'POST',path:base+'/products/1/variants/1',form:{...option,revision:'1',stock_quantity:'0'}})).status,302);
    const before=(await fixture({path:estimates+'/1'})).state;
    await page.goto(origin+estimates+'/1');await page.getByText('The current item needs attention.',{exact:true}).waitFor();
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));await page.getByRole('alert').waitFor();
    assert.equal(responses.at(-1).status,409);assert.deepEqual(responses.at(-1).state,before);
    for(const input of [{path:estimates+'/1',customer:2},{path:estimates+'/1/items/1/review',roles:['support']},{path:'/services/11/store/estimates/1'},{path:estimates+'/1/copies/999'}]){
        const result=await fixture(input);assert.equal(result.status,404);assert.deepEqual(result.state,before);
    }
    await page.goto(origin+estimates+'/1/items/1/review');assert.equal(await page.getByRole('button',{name:'Accept current terms for this item'}).count(),0);
    await keyboard(page,page.getByRole('link',{name:'Remove this item instead',exact:true}));await keyboard(page,page.getByRole('button',{name:'Remove item from working estimate',exact:true}));
    await page.getByRole('heading',{name:'Working estimate 1'}).waitFor();assert.equal(responses.at(-1).state.website_store_estimate_lines.length,0);
    assert.equal(Number(responses.at(-1).state.website_store_variants[0].stock_quantity),0);await fits(page);
});

test('native product and option searches keep older choice context after a quantity error',async t=>{
    const {page,fixture,responses}=await environment(t,390,false);await seed(fixture);
    for(let i=2;i<=28;i++)assert.equal((await fixture({method:'POST',path:base+'/products/1/variants/new',form:{...option,name:'Finish '+i,sku:'FIN-'+i}})).status,302);
    for(const form of [{...option,name:'Finish hidden stock',sku:'HIDDEN-STOCK',stock_quantity:'0'},{...option,name:'Finish disabled',sku:'HIDDEN-FLAG',available:'0'}])assert.equal((await fixture({method:'POST',path:base+'/products/1/variants/new',form})).status,302);
    for(let i=3;i<=28;i++)assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...product,name:'Supply '+i,sku:'SUPPLY-'+i}})).status,302);
    await create(page);await keyboard(page,page.getByRole('link',{name:'Add an item',exact:true}));
    await page.getByRole('heading',{name:'Choose a saved product'}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Office mug',exact:true}).count(),0);
    await page.getByLabel('Find an item by name or SKU',{exact:true}).fill('MUG');
    await keyboard(page,page.getByRole('button',{name:'Search items',exact:true}));await page.getByRole('link',{name:'Office mug',exact:true}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Office mug',exact:true}));await page.getByRole('heading',{name:'Choose an available option'}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Finish hidden stock',exact:true}).count(),0);assert.equal(await page.getByRole('link',{name:'Finish disabled',exact:true}).count(),0);
    await page.getByLabel('Find an item by name or SKU',{exact:true}).fill('Finish');await keyboard(page,page.getByRole('button',{name:'Search items',exact:true}));
    await page.waitForURL(url=>url.searchParams.get('q')==='Finish');
    await keyboard(page,page.getByRole('link',{name:'Older choices',exact:true}));await page.waitForURL(url=>url.searchParams.get('before')==='4');
    await keyboard(page,page.getByRole('link',{name:'Finish 2',exact:true}));await page.getByLabel('Quantity',{exact:true}).fill('9');
    const before=responses.at(-1).state;await keyboard(page,page.getByRole('button',{name:'Add item to estimate',exact:true}));await page.getByRole('alert').waitFor();
    assert.equal(responses.at(-1).status,422);assert.equal(await page.getByLabel('Quantity',{exact:true}).inputValue(),'9');assert.deepEqual(responses.at(-1).state,before);
    const back=page.getByRole('link',{name:'Back to these option choices',exact:true});const url=new URL(await back.getAttribute('href'),origin);
    assert.equal(url.searchParams.get('product'),'1');assert.equal(url.searchParams.get('q'),'Finish');assert.equal(url.searchParams.get('before'),'4');
    await keyboard(page,back);await page.getByRole('link',{name:'Finish 2',exact:true}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Finish 2',exact:true}));await page.getByLabel('Quantity',{exact:true}).fill('1');
    await keyboard(page,page.getByRole('button',{name:'Add item to estimate'}));await page.getByRole('heading',{name:'Working estimate 1'}).waitFor();
    assert.equal(await page.getByLabel('Quantity for Office mug · Finish 2',{exact:true}).inputValue(),'1');await fits(page);noCommerce(responses.at(-1).state);
});

for(const [width,javascript,dark] of [[320,false,false],[1440,true,true]]) test(`a fixed copy recovers removed lines into a new private estimate without changing either original at ${width}px`,async t=>{
    const {page,fixture,responses,posts}=await environment(t,width,javascript,dark);await seed(fixture);await create(page);await add(page,'Office mug','Blue','2');await add(page,'Pen',null,'3');
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));await page.getByRole('heading',{name:'Fixed estimate copy 1'}).waitFor();
    const fixed=responses.at(-1).state.website_store_estimate_copy_lines;
    await keyboard(page,page.getByRole('link',{name:'Back to working estimate',exact:true}));await page.getByRole('heading',{name:'Working estimate 1'}).waitFor();
    await keyboard(page,page.getByRole('link',{name:/^Remove item\s*:\s*Pen$/}));await keyboard(page,page.getByRole('button',{name:'Remove item from working estimate'}));await page.getByRole('heading',{name:'Working estimate 1'}).waitFor();
    assert.equal((await fixture({method:'POST',path:base+'/products/2',form:{...product,name:'Pen',sku:'PEN',price:'0.20',revision:'1'}})).status,302);
    const beforeReuse=posts.length;
    await page.goto(origin+estimates+'/1/copies/1');await keyboard(page,page.getByRole('link',{name:'Use this copy for a new estimate',exact:true}));
    await page.getByRole('heading',{name:'Use a fixed copy for a new estimate'}).waitFor();
    const recorded=page.getByRole('region',{name:'Recorded items from this fixed copy',exact:true});
    await recorded.waitFor();
    assert.deepEqual(await recorded.locator('li h3').allInnerTexts(),['Office mug · Blue','Pen']);
    assert.deepEqual(await recorded.locator('li').first().locator('dd').allInnerTexts(),['BLUE','2','19.90 USD','39.80 USD']);
    assert.deepEqual(await recorded.locator('li').nth(1).locator('dd').allInnerTexts(),['PEN','3','0.10 USD','0.30 USD']);
    const disclosure=recorded.locator('summary');
    await keyboard(page,disclosure);assert.equal(await recorded.locator('details').evaluate(el=>el.open),false);
    await keyboard(page,disclosure);assert.equal(await recorded.locator('details').evaluate(el=>el.open),true);
    assert.equal(posts.length,beforeReuse,'opening or collapsing this review never creates a copy');
    assert.deepEqual(responses.at(-1).state.website_store_estimate_copy_lines,fixed);
    if(dark) await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
    await page.getByLabel('New estimate name',{exact:true}).fill('Recovered office kit');
    await keyboard(page,page.getByRole('button',{name:'Create separate working estimate',exact:true}));await page.getByRole('heading',{name:'Working estimate 2'}).waitFor();
    assert.equal(await page.getByLabel('Estimate name',{exact:true}).inputValue(),'Recovered office kit');assert.equal(await page.getByLabel('Quantity for Pen',{exact:true}).inputValue(),'3');
    const state=responses.at(-1).state;assert.deepEqual(state.website_store_estimate_copy_lines,fixed);
    assert.equal(state.website_store_estimate_lines.filter(line=>Number(line.estimate_id)===1).length,1);assert.equal(state.website_store_estimate_lines.filter(line=>Number(line.estimate_id)===2).length,2);
    assert.equal(state.website_store_estimate_copies.length,1);noCommerce(state);await fits(page);
});

test('working text and quantities keep their leave warning until an explicit successful save',async t=>{
    const {page,fixture,responses}=await environment(t,390,true);await seed(fixture);await create(page);await add(page,'Pen',null,'2');
    await page.getByLabel('Estimate name',{exact:true}).fill('Unsaved name');await page.getByLabel('Quantity for Pen',{exact:true}).fill('5');
    const before=responses.at(-1).state;
    const pending=page.waitForEvent('dialog');const navigation=keyboard(page,page.getByRole('link',{name:'Add an item',exact:true}));
    const dialog=await pending;assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();await navigation;
    assert.equal(await page.getByLabel('Estimate name',{exact:true}).inputValue(),'Unsaved name');assert.equal(await page.getByLabel('Quantity for Pen',{exact:true}).inputValue(),'5');
    assert.deepEqual(responses.at(-1).state,before);
    await keyboard(page,page.getByRole('button',{name:'Save working estimate',exact:true}));await page.getByRole('heading',{name:'Working estimate 1'}).waitFor();
    assert.equal(await page.getByLabel('Quantity for Pen',{exact:true}).inputValue(),'5');
    await keyboard(page,page.getByRole('link',{name:'Add an item',exact:true}));await page.getByRole('heading',{name:'Choose a saved product'}).waitFor();
    assert.equal(responses.at(-1).state.website_store_estimate_copies.length,0);await fits(page);
});

test('reviewing a fixed estimate copy keeps the filtered list and its older page',async t=>{
    const {page,fixture,responses,posts}=await environment(t,320,false);
    await seed(fixture);
    await create(page);
    await add(page,'Pen');
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));
    await page.getByRole('heading',{name:'Fixed estimate copy 1',exact:true}).waitFor();
    const saved=responses.at(-1).state, postCount=posts.length;
    const query='?q=Office&before=2';
    await page.goto(origin+estimates+query);
    const fixed=page.getByRole('link',{name:'View fixed copy',exact:true});
    assert.equal(await fixed.getAttribute('href'),estimates+'/1/copies/1'+query);
    await keyboard(page,fixed);
    await page.waitForURL(origin+estimates+'/1/copies/1'+query);
    const list=page.getByRole('link',{name:'Back to estimate results',exact:true});
    assert.equal(await list.getAttribute('href'),estimates+query);
    await keyboard(page,page.getByRole('link',{name:'Back to working estimate',exact:true}));
    await page.waitForURL(origin+estimates+'/1'+query);
    await page.getByRole('link',{name:'View that fixed copy',exact:true}).press('Enter');
    await page.waitForURL(origin+estimates+'/1/copies/1'+query);
    await keyboard(page,list);
    await page.waitForURL(origin+estimates+query);
    assert.equal(await page.getByRole('searchbox').inputValue(),'Office');
    assert.equal(posts.length,postCount);
    assert.deepEqual(responses.at(-1).state,saved);
    await fits(page);
});

test('Find private working estimates by name or exact reference and return without JavaScript', async t=>{
    const {page,fixture,responses,posts}=await environment(t,320,false);
    for(const [i,title,site] of [[1,'On-site estimate','10'],[2,'Office plan 1','10'],[3,'On-site private estimate','11']]){
        const result=await fixture({method:'POST',path:'/services/'+site+'/store/estimates/new',
            form:{...csrf,title,notes:'Private notes',operation_key:String(i).repeat(64)}});
        assert.equal(result.status,302);
    }
    await page.goto(origin+estimates);
    const saved=responses.at(-1).state;
    await page.getByRole('searchbox',{name:'Find by estimate name or reference'}).fill('On-site');
    await keyboard(page,page.getByRole('button',{name:'Search estimates'}));
    await page.waitForURL('**/estimates?q=On-site');
    const link=page.getByRole('link',{name:'On-site estimate',exact:true});
    assert.equal(await page.getByRole('link',{name:'Office plan 1',exact:true}).count(),0);
    assert.equal(await page.getByText('On-site private estimate',{exact:true}).count(),0);
    await keyboard(page,link);
    await page.getByRole('heading',{name:'Working estimate 1',exact:true}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Back to estimate results'}));
    await page.waitForURL('**/estimates?q=On-site');
    assert.equal(await page.getByRole('searchbox').inputValue(),'On-site');
    await fits(page);
    await keyboard(page,page.getByRole('link',{name:'Clear search'}));
    await page.getByRole('link',{name:'Office plan 1',exact:true}).waitFor();
    await page.getByRole('searchbox').fill('#1');
    await keyboard(page,page.getByRole('button',{name:'Search estimates'}));
    await page.waitForURL('**/estimates?q=%231');
    const exactEstimate = page.getByRole('listitem').filter({
        has: page.getByRole('link',{name:'On-site estimate',exact:true}),
    });
    assert.equal(await exactEstimate.count(),1);
    assert.equal(await exactEstimate.getByText('Estimate #1',{exact:true}).count(),1);
    assert.equal(await exactEstimate.getByText('Working version 1',{exact:true}).count(),1);
    assert.equal(await exactEstimate.getByText('0 items',{exact:true}).count(),1);
    assert.equal(await page.getByRole('link',{name:'Office plan 1',exact:true}).count(),0);
    await keyboard(page,page.getByRole('link',{name:'On-site estimate',exact:true}));
    await keyboard(page,page.getByRole('link',{name:'Back to estimate results'}));
    await page.waitForURL('**/estimates?q=%231');
    assert.equal(await page.getByRole('searchbox').inputValue(),'#1');
    await fits(page);
    await page.goto(origin+estimates+'?q=%23001&before=1');
    assert.equal(await page.getByRole('link',{name:'On-site estimate',exact:true}).getAttribute('href'),estimates+'/1?q=%23001');
    assert.equal(await page.getByRole('navigation',{name:'Working estimate pages'}).count(),0);
    for (const value of ['#3','#0','#9223372036854775808']) {
        await page.goto(origin+estimates+'?q='+encodeURIComponent(value));
        await page.getByRole('heading',{name:'No matching estimates',exact:true}).waitFor();
    }
    await page.goto(origin+estimates+'?q=1');
    assert.equal(await page.getByRole('link',{name:'Office plan 1',exact:true}).count(),1);
    assert.equal(await page.getByRole('link',{name:'On-site estimate',exact:true}).count(),0);
    assert.deepEqual(responses.at(-1).state,saved);
    assert.equal(posts.length,0);
});
test('uncertain creation keeps private entries and checks the estimates list without submitting again',async t=>{
    const {page,context,fixture,responses,posts}=await environment(t,320,false);
    await seed(fixture);
    const title='Office parts awaiting confirmation',notes='Private measurements to keep';
    await page.goto(origin+estimates);
    await keyboard(page,page.getByRole('link',{name:'Start an estimate',exact:true}));
    await page.getByLabel('Estimate name',{exact:true}).fill(title);
    await page.getByLabel('Private notes (optional)',{exact:true}).fill(notes);
    await fixture({control:'lose-next-commit'});
    await keyboard(page,page.getByRole('button',{name:'Create working estimate',exact:true}));
    await page.getByRole('heading',{name:'Check the saved estimate before retrying',exact:true}).waitFor();
    assert.equal(responses.at(-1).status,503);
    const committed=responses.at(-1).state;
    assert.equal(committed.website_store_estimates.length,1);
    assert.equal(committed.website_store_estimates[0].title,title);
    assert.equal(committed.website_store_estimate_copies.length,0);
    await page.getByText(title,{exact:true}).waitFor();
    await page.getByText(notes,{exact:true}).waitFor();
    await page.getByText(/does not confirm whether an estimate was saved/).waitFor();
    assert.equal(await page.getByRole('link',{name:'Open current saved estimate (new tab)',exact:true}).count(),0);
    assert.equal(await page.getByRole('button',{name:/create|save/i}).count(),0);
    const list=page.getByRole('link',{name:'Check all saved estimates (new tab)',exact:true});
    assert.equal(await list.getAttribute('href'),estimates);
    assert.equal(await list.getAttribute('rel'),'noopener');
    const count=posts.length;
    await fits(page);
    const [fresh]=await Promise.all([context.waitForEvent('page'),keyboard(page,list)]);
    await fresh.getByText(title,{exact:true}).waitFor();
    assert.equal(await fresh.getByText(notes,{exact:true}).count(),0);
    assert.equal(posts.length,count);
    assert.deepEqual(responses.at(-1).state,committed);
    noCommerce(committed);
});

test('a longer fixed copy keeps the new estimate form easy to reach while every recorded line remains available',{timeout:90000},async t=>{
    const {page,fixture,posts}=await environment(t,320,false);
    await seed(fixture);
    for(let n=1;n<=4;n++) assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...product,name:'Part <saved> '+n,sku:'PART-'+n,price:'1.01'}})).status,302);
    await create(page);await add(page,'Office mug','Blue','1');await add(page,'Pen',null,'1');
    for(let n=1;n<=4;n++) await add(page,'Part <saved> '+n,null,'1');
    await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));
    await page.getByRole('heading',{name:'Fixed estimate copy 1'}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Use this copy for a new estimate',exact:true}));
    await page.getByRole('heading',{name:'Use a fixed copy for a new estimate',exact:true}).waitFor();
    const review=page.getByRole('region',{name:'Recorded items from this fixed copy',exact:true});
    const disclosure=review.locator('summary');
    assert.equal(await review.locator('details').evaluate(el=>el.open),false);
    assert.equal(await page.getByLabel('New estimate name',{exact:true}).isVisible(),true);
    const count=posts.length;
    await keyboard(page,disclosure);
    assert.equal(await review.locator('details').evaluate(el=>el.open),true);
    assert.equal(await review.locator('li').count(),6);
    assert.equal(await review.getByRole('heading',{name:'Part <saved> 4',exact:true}).count(),1);
    assert.equal(await review.locator('saved').count(),0);
    assert.equal(posts.length,count);
    await fits(page);
});

for(const dark of [false,true])test('Native estimate terms comparison keeps exact saved and current amounts readable at enlarged text '+(dark?'dark':'light'),async t=>{
 const {page,context,fixture,posts}=await environment(t,320,false,dark);
 await seed(fixture);await create(page);await add(page,'Office mug','Blue','2');
 await keyboard(page,page.getByRole('button',{name:'Save fixed copy',exact:true}));
 await page.getByRole('heading',{name:'Fixed estimate copy 1',exact:true}).waitFor();
 const original=(await fixture({method:'GET',path:estimates+'/1'})).state.website_store_estimate_copy_lines;
 assert.equal((await fixture({method:'POST',path:base+'/products/1',form:{...product,revision:'1',price:'25.00',name:'Renamed mug'}})).status,302);
 const before=(await fixture({method:'GET',path:estimates+'/1'})).state,count=posts.length;
 await page.goto(origin+estimates+'/1');await page.getByText('Catalog terms changed.',{exact:true}).waitFor();
 const [review]=await Promise.all([context.waitForEvent('page'),keyboard(page,page.getByRole('link',{name:/^Review current terms \(new tab\)/}))]);
 await review.getByRole('heading',{name:'Review current item terms',exact:true}).waitFor();
 const saved=review.getByRole('region',{name:'Saved working terms',exact:true}),current=review.getByRole('region',{name:'Current catalog terms',exact:true});
 assert.deepEqual(await saved.locator('dt').allTextContents(),['Recorded SKU','Saved unit price','Saved quantity']);
 assert.deepEqual(await saved.locator('dd').allTextContents(),['BLUE','19.90 USD','2']);
 assert.deepEqual(await current.locator('dt').allTextContents(),['Current SKU','Current unit price','Recorded stock']);
 assert.deepEqual(await current.locator('dd').allTextContents(),['BLUE','25.00 USD','8']);
 assert.match(await saved.innerText(),/Office mug · Blue/);assert.match(await current.innerText(),/Renamed mug · Blue/);
 const impact=review.getByRole('region',{name:'Compare item totals for the saved quantity',exact:true});
 assert.deepEqual(await impact.locator('dd').allTextContents(),['39.80 USD','50.00 USD']);
 assert.match(await impact.innerText(),/2 units[\s\S]*10\.20 USD more/);
 const quantity=review.getByLabel('Quantity with current terms',{exact:true});
 const problems=[],compact=[];
 const inspect=async stage=>{
  const revisions=()=>review.locator('form input[type=hidden]').evaluateAll(fields=>Object.fromEntries(fields.map(el=>[el.name,el.value])));
  const checked=await revisions();
  for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[320,100],[390,100],[1440,100]]){
   await review.setViewportSize({width,height:950});await review.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await review.locator('.store-estimates').evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent?.getClientRects().length||parent.closest('[hidden],script,style,nav,option,code'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
      const edge=(parent.closest('.card,.alert,button,a')||root).getBoundingClientRect();
      if(rects.some(r=>r.left<edge.left-1||r.right>edge.right+1))outside.push(m[0]);
     }
    }
    for(const control of root.querySelectorAll('form :is(button,input:not([type=hidden])),.card a')){
     if(!control.getClientRects().length)continue;
     const r=control.getBoundingClientRect(),edge=(control.closest('.card')||root).getBoundingClientRect();
     if(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1)outside.push(control.tagName);
    }
    const compare=root.querySelector('.estimate-comparison'),card=compare.querySelector('.card');
    return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,
     padding:parseFloat(getComputedStyle(card).paddingInlineStart),
     titleSize:parseFloat(getComputedStyle(card.querySelector('h2')).fontSize),
     labelSize:parseFloat(getComputedStyle(card.querySelector('dt')).fontSize),
     columns:getComputedStyle(compare).gridTemplateColumns.split(' ').length};
   });
   if(report.words.length||report.outside.length||report.overflow>1)problems.push({stage,width,scale,...report});
   assert.equal(report.labelSize,scale===200?32:16);
   if(scale===100){
    assert.ok(Math.abs(report.padding-(width<768?17.6:22.4))<.1);assert.equal(report.columns,width>=768?2:1);
   }
   if(width===768&&scale===200)assert.equal(report.columns,2);
   if(width===1024&&scale===200){assert.ok(Math.abs(report.titleSize-43.872)<.1);compact.push(report.columns);}
   assert.deepEqual(await revisions(),checked);
  }
 };
 await inspect('terms');
 await quantity.fill('3');assert.deepEqual(await impact.locator('dd').allTextContents(),['39.80 USD','50.00 USD']);
 assert.equal(posts.length,count);assert.deepEqual((await fixture({method:'GET',path:estimates+'/1'})).state,before);
 assert.equal((await fixture({method:'POST',path:base+'/products/1/variants/1',form:{...option,revision:'1',stock_quantity:'1'}})).status,302);
 const changed=(await fixture({method:'GET',path:estimates+'/1'})).state;
 await review.reload();
 await review.getByRole('alert').filter({hasText:/saved quantity exceeds recorded stock/}).waitFor();
 assert.equal(await impact.count(),0);
 assert.deepEqual(await saved.locator('dd').allTextContents(),['BLUE','19.90 USD','2']);
 assert.deepEqual(await current.locator('dd').allTextContents(),['BLUE','25.00 USD','1']);
 assert.equal(await quantity.inputValue(),'2');
 await inspect('insufficient');
 const denied=await fixture({method:'GET',path:new URL(review.url()).pathname,roles:['support']});
 assert.equal(denied.status,404);assert.doesNotMatch(denied.body,/Office mug|Renamed mug/);
 assert.deepEqual((await fixture({method:'GET',path:estimates+'/1'})).state,changed);
 assert.deepEqual(changed.website_store_estimate_copy_lines,original);
 assert.equal(posts.length,count);
 assert.deepEqual(problems,[]);
 assert.deepEqual(compact,[1,1]);
});
