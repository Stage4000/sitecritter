import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync,mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS),origin='https://panel.example.invalid',path='/services/10/store/publication';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{await browser?.close();});
async function environment(t,width,javascript,theme) {
    const child=spawn('php',[fileURLToPath(new URL('./store-catalog-publication-fixture.php',import.meta.url))]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    let pending=Promise.resolve(),stderr='';child.stderr.on('data',data=>stderr+=data);const completed=once(child,'exit');
    assert.equal(JSON.parse((await lines.next()).value).ready,true,stderr);
    const fixture=input=>{const result=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=result.catch(()=>{});return result;};
    const context=await browser.newContext({viewport:{width,height:1000},javaScriptEnabled:javascript,colorScheme:theme});
    if(javascript)await context.addInitScript(theme=>{try{localStorage.setItem('sitecritter:appearance',theme);}catch{/* Opaque initial popup document. */}},theme);
    const responses=[],errors=[],posts=[];context.on('page',page=>page.on('pageerror',error=>errors.push(error.message)));
    t.after(async()=>{for(const page of context.pages())await page.close();await context.unrouteAll({behavior:'wait'});await context.close();await pending;child.stdin.end();assert.equal((await completed)[0],0,stderr);assert.equal(stderr,'');assert.deepEqual(errors,[]);});
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No provider, upload URL or external fetch.');
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/'))return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':'image/webp'});
        assert.match(url.pathname,/^\/(?:services\/10\/store\/publication(?:\/preview(?:\/media\/[a-f0-9]{64}\.(?:png|jpg|gif|webp))?)?|store\/[a-f0-9]{32}(?:\/list|\/products\/[1-9][0-9]*|\/media\/[a-f0-9]{64}\.(?:png|jpg|gif|webp))?)$/);
        if(request.method()==='POST')posts.push(new URLSearchParams(request.postData()).get('action'));
        const result=await fixture({method:request.method(),path:url.pathname+url.search,formEncoded:request.postData()||'',actor:url.pathname.startsWith('/store/')?null:1});responses.push(result);
        if(result.headers.Location)return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+new URL(result.headers.Location,origin).href},body:''});
        return route.fulfill({status:result.status,headers:{'content-type':'text/html',...result.headers},body:result.bodyBase64!==null?Buffer.from(result.bodyBase64,'base64'):result.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(7000);return{page,context,fixture,responses,posts};
}
async function activate(page,target) {
    await page.keyboard.press('Tab');await target.focus();assert.equal(await target.evaluate(el=>el===document.activeElement),true);
    assert.ok(await target.evaluate(el=>{const css=getComputedStyle(el);return el.getBoundingClientRect().height>=44&&(css.outlineStyle!=='none'||css.boxShadow!=='none');}),'Large named action has visible keyboard focus.');
    if(await target.evaluate(el=>el.tagName==='A'&&el.target==='_blank'))await page.keyboard.press('Enter');
    else await Promise.all([page.waitForNavigation({waitUntil:'load'}),page.keyboard.press('Enter')]);
}
async function capture(page,name,width,theme) {
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No horizontal overflow.');
    if(process.env.STORE_CATALOG_SCREENSHOTS){mkdirSync(process.env.STORE_CATALOG_SCREENSHOTS,{recursive:true});const stem=name+'-'+width+'-'+theme;await page.screenshot({path:resolve(process.env.STORE_CATALOG_SCREENSHOTS,stem+'.png'),fullPage:true});writeFileSync(resolve(process.env.STORE_CATALOG_SCREENSHOTS,stem+'.html'),await page.content());}
}
async function confirmPublish(page) {
    await page.getByRole('checkbox',{name:/I have reviewed these details, photos/}).check();
    await activate(page,page.getByRole('button',{name:'Publish public catalog',exact:true}));
    await page.getByRole('heading',{name:'Current public copy',exact:true}).waitFor();
}
async function imageLoaded(page) {
    const image=page.getByRole('img',{name:'Authored <bowl> photo',exact:true});await image.scrollIntoViewIfNeeded();
    await page.waitForFunction(()=>{const image=document.querySelector('img[alt="Authored <bowl> photo"]');return image?.complete&&image.naturalWidth>0;});
    return image.getAttribute('src');
}
async function publicPrivacy(page) {
    const html=await page.content();assert.equal(await page.locator('script,form[method="post"],[data-panel-menu]').count(),0);
    assert.equal(await page.locator('a[href^="/services/"],img[src*="/uploads/"],img[src^="/services/"]').count(),0);
    for(const secret of ['PRIVATE_SKU','PRIVATE_OPTION_SKU','PRIVATE_UNAVAILABLE','PRIVATE_LIBRARY','PRIVATE_QUOTE','PRIVATE_SITE_SETTING','owner@example.invalid','Synthetic customer'])assert.ok(!html.includes(secret),secret);
    await page.getByText('Product catalog · Online ordering is unavailable',{exact:true}).waitFor();
}

for(const [width,javascript,theme]of[[390,false,'light'],[1440,true,'dark']])test('native catalog approval preview search product photos replacement and withdrawal '+width+'px '+theme+' JS '+javascript,{timeout:120000},async t=>{
    const{page,context,fixture,responses}=await environment(t,width,javascript,theme);await fixture({seedMany:true});await page.goto(origin+path);
    assert.deepEqual(responses.at(-1).publications,[]);
    for(const choice of (await page.locator('input[name="checked[]"]').all()).slice(0,13))await choice.check();
    await activate(page,page.getByRole('button',{name:'Older products',exact:true}));
    await page.getByText('13 of 50 selected',{exact:true}).waitFor();
    for(const id of[100,101,102])await page.locator('input[name="checked[]"][value="'+id+'"]').check();
    await page.getByLabel('Find product names',{exact:true}).fill('Hand');
    await activate(page,page.getByRole('button',{name:'Search products',exact:true}));
    await page.getByText('16 of 50 selected',{exact:true}).waitFor();assert.deepEqual(responses.at(-1).publications,[]);
    await capture(page,'owner-selection',width,theme);
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    await page.getByRole('heading',{name:'Visitor address',exact:true}).waitFor();
    const state=responses.findLast(r=>r.publications.length>0),key=state.publications[0].public_key,publicUrl=origin+'/store/'+key;
    assert.equal(await page.getByRole('link',{name:publicUrl,exact:true}).getAttribute('href'),publicUrl);
    await page.getByText('0.00 USD',{exact:true}).waitFor();await page.getByText('99999999.99 USD',{exact:true}).waitFor();
    assert.equal(await page.locator('.catalog-review-options>li').count(),31);
    assert.equal(await page.locator('img[alt=""]').count(),1);
    await imageLoaded(page);await capture(page,'owner-review',width,theme);
    const popup=context.waitForEvent('page');await activate(page,page.getByRole('link',{name:'Open private catalog preview (new tab)',exact:true}));
    const preview=await popup;await preview.getByRole('heading',{name:'Product catalog',exact:true}).waitFor();
    assert.equal(await preview.evaluate(()=>window.opener),null);
    const before=responses.at(-1).publications;
    assert.equal(await preview.getByRole('link',{name:'Plan a shopping list'}).count(),0);
    await preview.getByLabel('Search product names',{exact:true}).fill('<bowl>');
    await preview.getByLabel('Sort products',{exact:true}).selectOption('price-high');
    await activate(preview,preview.getByRole('button',{name:'Search catalog',exact:true}));
    const previewSearch=new URL(preview.url());assert.equal(previewSearch.searchParams.get('q'),'<bowl>');assert.equal(previewSearch.searchParams.get('selection_q'),'Hand');assert.equal(previewSearch.searchParams.get('sort'),'price-high');
    assert.equal(previewSearch.searchParams.getAll('selected[]').length+([...previewSearch.searchParams.keys()].filter(k=>/^selected\[\d+\]$/.test(k)).length),16);
    await activate(preview,preview.getByRole('link',{name:'Handmade <bowl>',exact:true}));
    assert.equal(await preview.getByRole('list',{name:'Published options',exact:true}).getByRole('listitem').count(),31);
    const privatePhoto=await imageLoaded(preview);
    assert.ok(privatePhoto.startsWith(path+'/preview/media/'));
    const photoHead=await fixture({method:'HEAD',path:privatePhoto});assert.equal(photoHead.status,200);assert.equal(photoHead.bodyBase64,'');
    assert.deepEqual(responses.at(-1).publications,before);
    await capture(preview,'private-product-preview',width,theme);await preview.close();
    await confirmPublish(page);
    const visitor=await context.newPage();await visitor.goto(publicUrl);await publicPrivacy(visitor);
    assert.equal(await visitor.getByRole('list',{name:'Published products',exact:true}).getByRole('listitem').count(),12);
    await capture(visitor,'public-index',width,theme);
    const beforeList=responses.at(-1).publications;
    await activate(visitor,visitor.getByRole('link',{name:'Plan a shopping list',exact:true}));
    await visitor.getByRole('heading',{name:'Shopping list',exact:true}).waitFor();
    assert.equal(await visitor.locator('script,form[method="post"]').count(),0);
    const quantity100=visitor.locator('#qty-100'),quantity102=visitor.locator('#qty-102');
    await quantity100.fill('1');await quantity102.fill('2');
    const calculate=visitor.getByRole('button',{name:'Calculate list',exact:true});
    await activate(visitor,calculate);
    assert.equal(responses.at(-1).status,422);
    await visitor.getByRole('alert').getByRole('link',{name:'Choose an option for Handmade <bowl>'}).waitFor();
    assert.equal(await quantity102.inputValue(),'2');
    const option=visitor.getByLabel('Option',{exact:true});
    await option.selectOption('200');
    await activate(visitor,calculate);
    const estimate=visitor.getByRole('region',{name:'Your merchandise estimate',exact:true});
    await estimate.getByText('Merchandise subtotal: 200000012.32 USD',{exact:true}).waitFor();
    await estimate.getByText('Quantity: 1 · Option <200>',{exact:true}).waitFor();
    await estimate.getByText('12.34 USD',{exact:true}).waitFor();
    assert.equal(await option.inputValue(),'200');
    assert.deepEqual(responses.at(-1).publications,beforeList);
    const savedListUrl=visitor.url();
    await capture(visitor,'public-shopping-list',width,theme);
    await activate(visitor,visitor.getByRole('link',{name:'Back to products',exact:true}));

    assert.equal(await visitor.getByText('Page 1 of 2',{exact:true}).isVisible(),true);
    const products=visitor.getByRole('list',{name:'Published products',exact:true});
    const sort=visitor.getByLabel('Sort products',{exact:true});
    assert.equal(await sort.evaluate(el=>el.getBoundingClientRect().height>=44),true);
    await sort.selectOption('price-high');
    await activate(visitor,visitor.getByRole('button',{name:'Search catalog',exact:true}));
    assert.equal(await products.locator('.price').first().innerText(),'99999999.99 USD');
    await sort.selectOption('price-low');
    await activate(visitor,visitor.getByRole('button',{name:'Search catalog',exact:true}));
    assert.equal(await products.locator('.price').first().innerText(),'0.00 USD');
    assert.equal((await fixture({path:'/store/'+key+'?sort%5B%5D=price-low',actor:null})).status,422);
    await visitor.getByLabel('Search product names',{exact:true}).fill('No such synthetic product');
    await activate(visitor,visitor.getByRole('button',{name:'Search catalog',exact:true}));
    const empty=visitor.getByRole('region',{name:'No matching products',exact:true});
    await empty.waitFor();
    await activate(visitor,empty.getByRole('link',{name:'See all products',exact:true}));
    assert.equal(await visitor.getByRole('list',{name:'Published products',exact:true}).getByRole('listitem').count(),12);
    await activate(visitor,visitor.getByRole('link',{name:'More products',exact:true}));assert.equal(new URL(visitor.url()).searchParams.get('page'),'2');
    assert.equal(new URL(visitor.url()).searchParams.get('sort'),'price-low');
    assert.equal(await products.locator('.price').last().innerText(),'99999999.99 USD');
    await visitor.getByLabel('Search product names',{exact:true}).fill('<bowl>');await activate(visitor,visitor.getByRole('button',{name:'Search catalog',exact:true}));
    assert.equal(new URL(visitor.url()).searchParams.get('page'),'1');
    assert.equal(new URL(visitor.url()).searchParams.get('sort'),'price-low');
    const clear=visitor.getByRole('link',{name:'Clear search',exact:true});
    assert.equal(new URL(await clear.getAttribute('href'),origin).searchParams.get('sort'),'price-low');
    await activate(visitor,visitor.getByRole('link',{name:'Handmade <bowl>',exact:true}));
    const approvedPhoto=await imageLoaded(visitor),photoResponse=await fixture({path:approvedPhoto,actor:null});
    assert.equal(photoResponse.status,200);assert.ok(photoResponse.bodyBase64.length>0);
    const back=visitor.getByRole('link',{name:'Back to products',exact:true});assert.equal(new URL(await back.getAttribute('href'),origin).searchParams.get('q'),'<bowl>');assert.equal(new URL(await back.getAttribute('href'),origin).searchParams.get('sort'),'price-low');
    await publicPrivacy(visitor);await capture(visitor,'public-product',width,theme);
    await fixture({privateEdit:{name:'New private bowl',description:'Changed private description'},removeSourcePhoto:true});
    await visitor.reload();await visitor.getByRole('heading',{name:'Handmade <bowl>',exact:true}).waitFor();await imageLoaded(visitor);
    const frozenPhoto=await fixture({path:approvedPhoto,actor:null});assert.equal(frozenPhoto.bodyBase64,photoResponse.bodyBase64);
    await fixture({clearPhotoBinding:true});
    await page.goto(origin+path);await page.getByLabel('Find product names',{exact:true}).fill('New private');
    await activate(page,page.getByRole('button',{name:'Search products',exact:true}));
    await page.locator('.store-catalog-help>summary').filter({hasText:'Review or remove selected products'}).press('Enter');
    await activate(page,page.getByRole('button',{name:'Clear selection',exact:true}));
    await page.locator('input[name="checked[]"][value="100"]').check();await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    await page.getByRole('heading',{name:'New private bowl',exact:true}).waitFor();assert.equal(await page.locator('.catalog-review-photo').count(),0);
    await confirmPublish(page);await visitor.reload();await visitor.getByRole('heading',{name:'New private bowl',exact:true}).waitFor();
    assert.equal(await visitor.locator('img').count(),0);assert.equal((await fixture({path:approvedPhoto,actor:null})).status,404);
    const replacedList=await fixture({path:savedListUrl.replace(origin,''),actor:null});
    assert.equal(replacedList.status,409);assert.match(replacedList.body,/catalog version changed/);
    assert.doesNotMatch(replacedList.body,/Your merchandise estimate|200000012\.32/);

    await page.locator('.store-catalog-help>summary').filter({hasText:'Withdraw public catalog'}).press('Enter');
    await page.getByRole('checkbox',{name:/Remove this public copy from visitor access/}).check();
    await activate(page,page.getByRole('button',{name:'Withdraw public catalog',exact:true}));
    await page.getByText(/Withdrawn\. The public address no longer/).waitFor();await visitor.reload();
    assert.equal(responses.at(-1).status,404);assert.equal((await fixture({path:approvedPhoto,actor:null})).status,404);
    await capture(page,'owner-withdrawn',width,theme);
});

test('stale photo source and committed unknown outcome retain selection and require a fresh review',{timeout:60000},async t=>{
    const{page,context,fixture,responses,posts}=await environment(t,390,true,'dark');await page.goto(origin+path);
    await page.locator('input[name="checked[]"][value="100"]').check();await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    await fixture({removeSourcePhoto:true});await page.getByRole('checkbox',{name:/I have reviewed these details/}).check();
    await activate(page,page.getByRole('button',{name:'Publish public catalog',exact:true}));
    await page.getByRole('alert').filter({hasText:'changed'}).waitFor();assert.equal(responses.at(-1).status,409);
    assert.equal(await page.locator('input[name="selected[]"][value="100"]').count(),1);assert.equal(await page.getByRole('button',{name:'Review public copy',exact:true}).isDisabled(),true);
    await fixture({clearPhotoBinding:true});const popup=context.waitForEvent('page');
    await activate(page,page.getByRole('link',{name:'Open a fresh selection copy (new tab)',exact:true}));const fresh=await popup;
    await fresh.getByRole('heading',{name:'Public catalog',exact:true}).waitFor();await activate(fresh,fresh.getByRole('button',{name:'Review public copy',exact:true}));
    await fresh.getByRole('heading',{name:'Visitor address',exact:true}).waitFor();await fixture({commitFault:'after'});
    await fresh.getByRole('checkbox',{name:/I have reviewed these details/}).check();await activate(fresh,fresh.getByRole('button',{name:'Publish public catalog',exact:true}));
    await fresh.getByRole('alert').filter({hasText:'outcome could not be confirmed'}).waitFor();assert.equal(responses.at(-1).status,503);
    assert.equal(responses.at(-1).publications[0].state,'published');assert.equal(await fresh.getByRole('button',{name:'Review public copy',exact:true}).isDisabled(),true);
    assert.equal(posts.filter(x=>x==='publish').length,2,'No automatic retry.');
    await capture(fresh,'unknown-outcome',390,'dark');
});

test('held sites permit private review and de-enrolled owners can withdraw without inaccessible Store navigation',{timeout:60000},async t=>{
    const{page,fixture,responses}=await environment(t,390,false,'light');await page.goto(origin+path);
    await page.locator('input[name="checked[]"][value="100"]').check();await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));await confirmPublish(page);
    await fixture({held:true});await page.goto(origin+path);await page.getByText(/Public reading is paused/).waitFor();
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));assert.equal(await page.getByRole('button',{name:'Publish public catalog',exact:true}).isDisabled(),true);
    await fixture({enrolled:false});await page.goto(origin+path);assert.equal(await page.getByRole('navigation',{name:'Store navigation',exact:true}).count(),0);
    assert.equal(await page.locator('input[name="checked[]"]').count(),0);
    await page.locator('.store-catalog-help>summary').filter({hasText:'Withdraw public catalog'}).press('Enter');
    await page.getByRole('checkbox',{name:/Remove this public copy from visitor access/}).check();await activate(page,page.getByRole('button',{name:'Withdraw public catalog',exact:true}));
    await page.getByText(/Withdrawn\. The public address no longer/).waitFor();
    assert.equal(responses.at(-1).publications[0].state,'withdrawn');await capture(page,'de-enrolled-withdrawn',390,'light');
});

for(const [width,javascript,theme]of[[320,false,'light'],[1440,true,'dark']])test('Builder catalog address is selectable only after real Store publication '+width+'px',{timeout:45000},async t=>{
    const {page,context,responses,posts}=await environment(t,width,javascript,theme);
    const address=await context.newPage();address.setDefaultTimeout(7000);
    await address.goto(origin+path+'?for=builder-link');
    await address.getByText(/No published catalog link is available/).waitFor();
    assert.equal(await address.getByLabel('Published catalog address').count(),0);
    assert.deepEqual(responses.at(-1).publications,[]);
    assert.equal(posts.length,0);
    await activate(address,address.getByRole('link',{name:'Manage Store publication',exact:true}));
    await address.locator('input[name="checked[]"][value="100"]').check();
    await activate(address,address.getByRole('button',{name:'Review public copy',exact:true}));
    await page.goto(origin+path+'?for=builder-link');
    assert.equal(await page.getByLabel('Published catalog address').count(),0);
    await confirmPublish(address);
    await page.reload();
    const saved=responses.at(-1).publications,priorPosts=posts.length;
    const field=page.getByLabel('Published catalog address',{exact:true});
    const publicUrl=await field.inputValue();
    assert.equal(await field.getAttribute('readonly'),'');
    assert.match(publicUrl,/^https:\/\/panel\.example\.invalid\/store\/[a-f0-9]{32}$/);
    await field.focus();
    await field.press('Control+A');
    assert.equal(await field.evaluate(el=>el.selectionEnd-el.selectionStart),publicUrl.length);
    const popup=page.waitForEvent('popup');
    await activate(page,page.getByRole('link',{name:'Open visitor catalog (new tab)',exact:true}));
    const catalog=await popup;
    await catalog.getByRole('heading',{name:'Product catalog',exact:true}).waitFor();
    assert.equal(catalog.url(),publicUrl);
    assert.equal(await catalog.evaluate(()=>window.opener),null);
    assert.deepEqual(responses.at(-1).publications,saved);
    assert.equal(posts.length,priorPosts);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});
