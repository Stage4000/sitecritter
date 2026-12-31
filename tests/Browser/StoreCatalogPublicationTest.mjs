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
        assert.match(url.pathname,/^\/(?:services\/10\/store\/(?:publication(?:\/preview(?:\/media\/[a-f0-9]{64}\.(?:png|jpg|gif|webp))?)?|products\/100)|store\/[a-f0-9]{32}(?:\/list|\/products\/[1-9][0-9]*|\/media\/[a-f0-9]{64}\.(?:png|jpg|gif|webp))?)$/);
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
async function responsiveFit(page,originalWidth) {
    for(const width of[320,768,1200]){
        await page.setViewportSize({width,height:1000});
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),`No horizontal overflow at ${width}px.`);
    }
    await page.setViewportSize({width:originalWidth,height:1000});
}
async function privateAddress(page) {
    const region = page.getByRole('region', {name: 'Visitor address', exact: true});
    assert.equal(await region.getByRole('link').count(), 0, 'Private reviews do not send visitors to an unavailable catalog');
    const address = (await region.locator('.store-catalog-publication-url').textContent()).trim();
    assert.match(address, /^https:\/\/panel\.example\.invalid\/store\/[a-f0-9]{32}$/);
    return address;
}

async function confirmPublish(page) {
    const address = (await page.locator('.store-catalog-publication-url').textContent()).trim();
    await page.getByRole('checkbox',{name:/I have reviewed these details, photos/}).check();
    await activate(page,page.getByRole('button',{name:'Publish public catalog',exact:true}));
    await page.getByRole('heading',{name:'Current public copy',exact:true}).waitFor();
    const live = page.getByRole('region', {name: 'Current public copy', exact: true});
    assert.equal(await live.getByRole('link', {name: address, exact: true}).getAttribute('href'), address);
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

test('the publication chooser distinguishes no drafts, unavailable drafts and filtered choices without changing them',async t=>{
    const {page,fixture,responses,posts}=await environment(t,320,false,'light');
    const state=await fixture({path});
    await page.goto(origin+path+'?q=Nothing-matches&selected%5B%5D=100');
    assert.equal(await page.getByRole('heading',{name:'No products in this view',exact:true}).isVisible(),true);
    assert.equal(await page.getByText('1 of 50 selected',{exact:true}).isVisible(),true);
    await page.getByRole('link',{name:'Change or clear the product name',exact:true}).press('Enter');
    assert.equal(await page.locator(':focus').getAttribute('id'),'publication-search');
    await page.goto(origin+path+'?before=1');
    assert.equal(await page.getByRole('heading',{name:'No products in this view',exact:true}).isVisible(),true);
    assert.equal(await page.getByRole('button',{name:'Newest products',exact:true}).isVisible(),true);
    assert.equal(await page.getByRole('link',{name:'Add a product draft',exact:true}).count(),0);
    const unchanged = expected => {
        const saved = responses.at(-1);
        for(const key of ['drafts','publications','media','audit']) assert.deepEqual(saved[key],expected[key],key);
    };
    unchanged(state);
    const unavailable=await fixture({path,chooserDraftState:'unavailable'});
    await page.goto(origin+path);
    assert.equal(await page.getByRole('heading',{name:'No saved products are available to select',exact:true}).isVisible(),true);
    assert.equal(await page.getByRole('link',{name:'Review unavailable product drafts',exact:true}).getAttribute('href'),'/services/10/store/products?availability=unavailable');
    await responsiveFit(page,320);
    unchanged(unavailable);
    const empty=await fixture({path,chooserDraftState:'empty'});
    assert.ok(empty.drafts.length>0,'Other websites still have their own synthetic drafts');
    await page.goto(origin+path);
    assert.equal(await page.getByRole('heading',{name:'No product drafts yet',exact:true}).isVisible(),true);
    assert.equal(await page.getByRole('link',{name:'Add a product draft',exact:true}).getAttribute('href'),'/services/10/store/products/new');
    await responsiveFit(page,320);
    unchanged(empty);
    const support=await fixture({path,actor:5});
    assert.equal(support.status,403);
    assert.doesNotMatch(support.body,/No product drafts yet|No saved products are available/);
    assert.deepEqual(posts,[]);
});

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
    assert.equal(await privateAddress(page), publicUrl);
    assert.equal((await fixture({path: new URL(publicUrl).pathname, actor: null})).status, 404);
    await page.getByText('0.00 USD',{exact:true}).waitFor();await page.getByText('99999999.99 USD',{exact:true}).waitFor();
    assert.equal(await page.locator('.catalog-review-options>li').count(),31);
    assert.equal(await page.locator('img[alt=""]').count(),1);
    await imageLoaded(page);await capture(page,'owner-review',width,theme);
    const popup=context.waitForEvent('page');await activate(page,page.getByRole('link',{name:'Open private catalog preview (new tab)',exact:true}));
    const preview=await popup;await preview.getByRole('heading',{name:'Product catalog',exact:true}).waitFor();
    assert.equal(await preview.evaluate(()=>window.opener),null);
    const before=responses.at(-1).publications;
    assert.equal(await preview.getByRole('link',{name:'Plan a shopping list'}).count(),0);
    assert.equal(await preview.locator('.plan-switch, #results-plan, [name^="qty["]').count(),0);
    await preview.getByLabel('Search product names',{exact:true}).fill('<bowl>');
    await preview.getByLabel('Sort products',{exact:true}).selectOption('price-high');
    await activate(preview,preview.getByRole('button',{name:'Search catalog',exact:true}));
    const previewSearch=new URL(preview.url());assert.equal(previewSearch.searchParams.get('q'),'<bowl>');assert.equal(previewSearch.searchParams.get('selection_q'),'Hand');assert.equal(previewSearch.searchParams.get('sort'),'price-high');
    assert.equal(previewSearch.searchParams.getAll('selected[]').length+([...previewSearch.searchParams.keys()].filter(k=>/^selected\[\d+\]$/.test(k)).length),16);
    await activate(preview,preview.getByRole('link',{name:'Handmade <bowl>',exact:true}));
    assert.equal(await preview.getByRole('list',{name:'Published options',exact:true}).getByRole('listitem').count(),31);
    assert.equal(await preview.getByRole('form',{name:'Estimate this product'}).count(),0);
    const privatePhoto=await imageLoaded(preview);
    assert.ok(privatePhoto.startsWith(path+'/preview/media/'));
    const photoHead=await fixture({method:'HEAD',path:privatePhoto});assert.equal(photoHead.status,200);assert.equal(photoHead.bodyBase64,'');
    assert.deepEqual(responses.at(-1).publications,before);
    await capture(preview,'private-product-preview',width,theme);await preview.close();
    await confirmPublish(page);
    const visitor=await context.newPage();await visitor.goto(publicUrl);await publicPrivacy(visitor);
    assert.equal(await visitor.getByRole('list',{name:'Published products',exact:true}).getByRole('listitem').count(),12);
    await capture(visitor,'public-index',width,theme);
    await responsiveFit(visitor,width);
    const beforeList=responses.at(-1).publications;
    await activate(visitor,visitor.getByRole('link',{name:'Plan a shopping list',exact:true}));
    await visitor.getByRole('heading',{name:'Shopping list',exact:true}).waitFor();
    assert.equal(await visitor.locator('script,form[method="post"]').count(),0);
    const estimatePhoto=visitor.getByRole('img',{name:'Authored <bowl> photo',exact:true});
    await imageLoaded(visitor);
    assert.match(await estimatePhoto.getAttribute('src'),/^\/store\/[a-f0-9]{32}\/media\/[a-f0-9]{64}\.png$/);
    const quantity100=visitor.locator('#qty-100'),quantity102=visitor.locator('#qty-102');
    await quantity100.fill('1');await quantity102.fill('2');
    const calculate=visitor.getByRole('button',{name:'Calculate list',exact:true});
    const invalidEstimate=visitor.waitForResponse(response=>new URL(response.url()).pathname==='/store/'+key+'/list'&&response.status()===422);
    await activate(visitor,calculate);
    assert.equal((await invalidEstimate).status(),422);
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
    await responsiveFit(visitor,width);
    const downloadLink=estimate.getByRole('link',{name:'Download estimate (text)',exact:true});
    await downloadLink.focus();
    assert.ok(await downloadLink.evaluate(el=>el===document.activeElement&&el.getBoundingClientRect().height>=44));
    assert.equal(await downloadLink.getAttribute('download'),'sitecritter-shopping-estimate.txt');
    const exportUrl=new URL(await downloadLink.getAttribute('href'),origin);
    assert.equal(exportUrl.searchParams.get('download'),'1');
    assert.equal(exportUrl.searchParams.get('qty[100]'),'1');
    assert.equal(exportUrl.searchParams.get('choice[100]'),'200');
    // The test browser's intercepted HTTPS origin cannot save files to disk.
    // Send the rendered URL to the real fixture route to check the attachment.
    const receipt=await fixture({method:'GET',path:exportUrl.pathname+exportUrl.search,actor:null});
    assert.equal(receipt.status,200);
    assert.match(receipt.headers['Content-Disposition'],/sitecritter-shopping-estimate\.txt/);
    assert.match(receipt.body,/Merchandise subtotal: 200000012.32 USD/);
    assert.match(receipt.body,/Option: Option <200>/);
    assert.deepEqual(receipt.publications,beforeList);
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
    await activate(visitor,products.getByRole('link').last());
    const forward=visitor.getByRole('link',{name:/^Next product:/});
    const forwardUrl=new URL(await forward.getAttribute('href'),origin);
    assert.equal(forwardUrl.searchParams.get('page'),'2');
    assert.equal(forwardUrl.searchParams.get('sort'),'price-low');
    await activate(visitor,forward);
    assert.equal(new URL(visitor.url()).searchParams.get('page'),'2');
    const returnList=visitor.getByRole('link',{name:'Back to products',exact:true});
    assert.equal(new URL(await returnList.getAttribute('href'),origin).searchParams.get('page'),'2');
    assert.equal(new URL(await returnList.getAttribute('href'),origin).searchParams.get('sort'),'price-low');
    await activate(visitor,visitor.getByRole('link',{name:/^Previous product:/}));
    assert.equal(new URL(visitor.url()).searchParams.get('page'),null);
    await activate(visitor,returnList);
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
    assert.equal(await visitor.getByRole('link',{name:/^(Previous|Next) product:/}).count(),0,
        'Adjacent product links never escape the current matching catalog list.');
    const approvedPhoto=await imageLoaded(visitor),photoResponse=await fixture({path:approvedPhoto,actor:null});
    assert.equal(photoResponse.status,200);assert.ok(photoResponse.bodyBase64.length>0);
    const back=visitor.getByRole('link',{name:'Back to products',exact:true});assert.equal(new URL(await back.getAttribute('href'),origin).searchParams.get('q'),'<bowl>');assert.equal(new URL(await back.getAttribute('href'),origin).searchParams.get('sort'),'price-low');
    await publicPrivacy(visitor);await capture(visitor,'public-product',width,theme);
    const estimateForm=visitor.getByRole('form',{name:'Estimate this product',exact:true});
    const estimateOption=estimateForm.getByLabel('Option for estimate',{exact:true});
    const estimateQuantity=estimateForm.getByLabel('Quantity for estimate',{exact:true});
    assert.equal(await estimateOption.inputValue(),'');
    assert.equal(await estimateQuantity.inputValue(),'1');
    assert.ok(await estimateQuantity.evaluate(el=>el.getBoundingClientRect().height>=44));
    await estimateOption.selectOption('225');
    await estimateQuantity.fill('3');
    await activate(visitor,estimateForm.getByRole('button',{name:'Start shopping estimate',exact:true}));
    await visitor.getByRole('region',{name:'Your merchandise estimate'}).getByText('Merchandise subtotal: 37.02 USD',{exact:true}).waitFor();
    await visitor.getByText('Quantity: 3 · Option <225>',{exact:true}).waitFor();
    assert.deepEqual(responses.at(-1).publications,beforeList);
    await visitor.goBack();
    await visitor.getByRole('heading',{name:'Handmade <bowl>',exact:true}).waitFor();
    await fixture({privateEdit:{name:'New private bowl',description:'Changed private description'},removeSourcePhoto:true});
    await visitor.reload();await visitor.getByRole('heading',{name:'Handmade <bowl>',exact:true}).waitFor();await imageLoaded(visitor);
    const frozenPhoto=await fixture({path:approvedPhoto,actor:null});assert.equal(frozenPhoto.bodyBase64,photoResponse.bodyBase64);
    await fixture({clearPhotoBinding:true});
    await activate(visitor,visitor.getByRole('link',{name:'Back to products',exact:true}));
    const optionSearch=visitor.getByLabel('Search product names',{exact:true});
    assert.equal(await optionSearch.getAttribute('aria-describedby'),'catalog-search-help');
    assert.match(await visitor.locator('#catalog-search-help').textContent(),/Published option names work/);
    await optionSearch.fill('option <225>');
    await activate(visitor,visitor.getByRole('button',{name:'Search catalog',exact:true}));
    const matching=visitor.getByRole('list',{name:'Published products',exact:true});
    await matching.getByText('Matching option: Option <225>',{exact:true}).waitFor();
    assert.equal(await matching.getByRole('listitem').count(),1);
    await activate(visitor,matching.getByRole('link',{name:'Handmade <bowl>',exact:true}));
    await visitor.getByRole('region',{name:'Published options',exact:true}).getByText('Option <225>',{exact:true}).waitFor();
    await activate(visitor,visitor.getByRole('link',{name:'Back to products',exact:true}));
    assert.equal(new URL(visitor.url()).searchParams.get('q'),'option <225>');
    assert.equal(new URL(visitor.url()).searchParams.get('sort'),'price-low', 'Option search and its return link preserve the chosen sort');
    await matching.getByText('Matching option: Option <225>',{exact:true}).waitFor();
    await activate(visitor,matching.getByRole('link',{name:'Handmade <bowl>',exact:true}));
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

for (const [width, theme] of [[320, 'light'], [768, 'dark'], [1200, 'light']]) {
    test('catalog visitors can estimate several visible products with no scripts at ' + width, async t => {
        const {page, fixture, responses, posts} = await environment(t, width, false, theme);
        await page.goto(origin + path);
        for (const id of [100, 101, 102]) await page.locator('input[name="checked[]"][value="' + id + '"]').check();
        await activate(page, page.getByRole('button', {name: 'Review public copy', exact: true}));
        const key = responses.at(-1).publications[0].public_key;
        await confirmPublish(page);
        const baseline = await fixture({privatePrice: '27.81', privateOptionChanges: true});
        const priorPosts = posts.slice();
        const url = origin + '/store/' + key;
        await page.goto(url + '?sort=price-low');
        await publicPrivacy(page);
        const toggle = page.getByRole('checkbox', {name: 'Estimate this page'});
        const form = page.getByRole('form', {name: 'Estimate products on this page'});
        const quantity = form.getByRole('spinbutton', {name: 'Quantity for Handmade <bowl>'});
        const choice = form.getByRole('combobox', {name: 'Option for Handmade <bowl>'});
        const second = form.locator('input[name="qty[102]"]');
        const submit = form.getByRole('button', {name: 'Review estimate'});
        assert.ok(await quantity.isHidden());
        await toggle.press('Space');
        assert.equal(await form.getByRole('spinbutton').count(), 3);
        assert.equal(await choice.locator('option').count(), 32);
        assert.doesNotMatch(await choice.innerText(), /Daylight|Soft glow/);
        await quantity.fill('3');
        await choice.selectOption('200');
        await toggle.press('Space');
        assert.ok(await quantity.isHidden());
        await toggle.press('Space');
        assert.equal(await quantity.inputValue(), '3');
        await form.getByRole('button', {name: 'Clear all quantities and options'}).press('Enter');
        assert.equal(await choice.inputValue(), '');
        assert.equal(await quantity.inputValue(), '');
        assert.ok(await toggle.isChecked());
        for (const invalid of ['0', '100', '1.5']) {
            await quantity.fill(invalid);
            assert.equal(await quantity.evaluate(el => el.checkValidity()), false);
        }
        await quantity.fill('2');
        await second.fill('1');
        await choice.selectOption('225');
        await capture(page, 'results-plan', width, theme);
        async function checkControls() {
            for (const control of [second, choice, quantity]) {
                await control.focus();
                await control.evaluate(el => el.scrollIntoView({block: 'end'}));
                assert.ok(await control.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    const bar = document.querySelector('.plan-actions').getBoundingClientRect();
                    return box.top >= 0 && box.bottom <= bar.top &&
                        document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === el;
                }), 'Estimate controls remain clear of the action bar');
            }
        }
        await checkControls();
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await page.emulateMedia({forcedColors: 'active'});
        await responsiveFit(page, width);
        await page.setViewportSize({width, height: 650});
        await checkControls();
        await page.evaluate(() => document.documentElement.style.removeProperty('font-size'));
        await page.emulateMedia({forcedColors: 'none'});
        await activate(page, submit);
        const submitted = new URL(page.url());
        assert.equal(submitted.pathname, '/store/' + key + '/list');
        assert.equal(submitted.searchParams.get('qty[100]'), '2');
        assert.equal(submitted.searchParams.get('qty[102]'), '1');
        assert.equal(submitted.searchParams.get('choice[100]'), '225');
        assert.equal(submitted.searchParams.get('version'), String(baseline.publications[0].revision));
        assert.ok([...submitted.searchParams.keys()].every(name => /^(?:version|qty\[10[012]\]|choice\[100\])$/.test(name)));
        const estimate = page.getByRole('region', {name: 'Your merchandise estimate'});
        await estimate.getByText('Merchandise subtotal: 100000024.67 USD', {exact: true}).waitFor();
        await estimate.getByText('Quantity: 2 · Option <225>', {exact: true}).waitFor();
        await page.goto(url + '?q=option+%3C225%3E');
        await toggle.press('Space');
        assert.equal(await form.getByRole('spinbutton').count(), 1);
        assert.equal(await choice.inputValue(), '');
        await quantity.fill('1');
        const invalid = page.waitForResponse(response => response.url().startsWith(url + '/list?') && response.request().isNavigationRequest());
        await activate(page, submit);
        await page.getByRole('alert').getByRole('link', {name: 'Choose an option for Handmade <bowl>'}).waitFor();
        assert.equal(await page.locator('#qty-100').inputValue(), '1');
        assert.equal((await invalid).status(), 422);
        assert.deepEqual(posts, priorPosts);
        assert.deepEqual(responses.at(-1).publications, baseline.publications);
        assert.deepEqual(responses.at(-1).audit, baseline.audit);
    });
}

test('catalog photo review opens the exact private draft without changing the saved public copy',{timeout:45000},async t=>{
    const {page,context,fixture,responses,posts}=await environment(t,320,false,'dark');
    await fixture({clearPhotoBinding:true});
    await page.goto(origin+path);
    await page.locator('input[name="checked[]"][value="100"]').check();
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    const before=responses.at(-1).publications;
    const photoReview=page.getByRole('region',{name:'Products without photos',exact:true});
    assert.match(await photoReview.innerText(),/Photos are optional[.] Missing photos: 1 of 1 selected[.]/);
    const jump=photoReview.getByRole('link',{name:'Review the first product without a photo',exact:true});
    await jump.focus();
    assert.ok((await jump.boundingBox()).height>=44);
    await Promise.all([page.waitForURL(/#catalog-review-product-100$/),jump.press('Enter')]);
    const heading=page.getByRole('heading',{name:'Handmade <bowl>',exact:true});
    assert.equal(await heading.evaluate(el=>el===document.activeElement),true);
    const product=page.getByRole('article',{name:'Handmade <bowl>',exact:true});
    const edit=product.getByRole('link',{name:'Edit draft: Handmade <bowl> (new tab)',exact:true});
    assert.equal(await edit.getAttribute('href'),'/services/10/store/products/100');
    const popup=context.waitForEvent('page');await activate(page,edit);const editor=await popup;
    await editor.waitForURL(origin+'/services/10/store/products/100');
    await editor.getByRole('heading',{name:'Edit product draft',exact:true}).waitFor();
    assert.equal(await editor.evaluate(()=>window.opener),null);
    assert.ok(await page.getByRole('heading',{name:'Review public catalog',exact:true}).isVisible());
    assert.deepEqual(responses.at(-1).publications,before);
    assert.deepEqual(posts,['review']);
    await capture(page,'photo-review-missing',320,'dark');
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
    const url = origin + '/store/' + responses.at(-1).publications[0].public_key;
    await fixture({held:true});await page.goto(origin+path);await page.getByText(/Public reading is paused/).waitFor();
    assert.equal(await page.getByRole('link', {name:url,exact:true}).count(), 0);
    assert.equal(await page.getByRole('link', {name:/Get catalog and product links/}).count(), 0);
    assert.equal((await fixture({path:new URL(url).pathname,actor:null})).status, 404);
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));assert.equal(await page.getByRole('button',{name:'Publish public catalog',exact:true}).isDisabled(),true);
    assert.equal(await privateAddress(page), url);
    assert.equal(await page.getByRole('link',{name:/^Edit draft:/}).count(),0);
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

for (const [width, javascript, theme] of [[320, false, 'light'], [1440, true, 'dark']]) {
    test('Builder hands off only approved product and shopping list links at ' + width, {timeout: 45000}, async t => {
        const {page, context, fixture, responses, posts} = await environment(t, width, javascript, theme);
        if (javascript) await context.addInitScript(() => {
            // Keep the system clipboard untouched, including the permission-denied path.
            // Chromium may run the init script again in the same popup document.
            Object.defineProperty(navigator, 'clipboard', {configurable: true, value: {writeText: async value => {
                if (window.refuseCopy) throw new Error('Unavailable');
                window.copied = value;
            }}});
        });
        await page.goto(origin + path);
        for (const id of [100, 101, 102]) await page.locator('input[name="checked[]"][value="' + id + '"]').check();
        await activate(page, page.getByRole('button', {name: 'Review public copy', exact: true}));
        const url = await privateAddress(page);
        await confirmPublish(page);
        const saved = await fixture({privateName: 'Private new title', privatePrice: '42.01'});
        const owner = page.waitForEvent('popup');
        await activate(page, page.getByRole('link', {name: 'Get catalog and product links (new tab)'}));
        const links = await owner;
        await links.waitForURL(origin + path + '?for=builder-link', {waitUntil: 'load'});
        assert.equal(await links.evaluate(() => window.opener), null);
        const products = links.getByRole('region', {name: 'Published product links'});
        assert.equal(await products.getByRole('listitem').count(), 3);
        assert.doesNotMatch(await links.content(), /Private new title|42\.01 USD|PRIVATE_SKU|PRIVATE_LIBRARY/);
        const bowl = products.locator('details').filter({hasText: 'Handmade <bowl>'});
        assert.match(await bowl.innerText(), /12\.34 USD/);
        assert.equal(await bowl.locator('bowl').count(), 0);
        if (javascript) {
            const search = links.getByRole('searchbox', {name: 'Find a published product'});
            await search.fill('nothing like this');
            await products.getByText(/No published products match/).waitFor();
            await products.getByRole('button', {name: 'Clear search'}).press('Enter');
            assert.ok(await search.evaluate(el => document.activeElement === el));
            await search.fill('#100 bowl');
            assert.equal(await products.getByRole('listitem').count(), 1);
        } else {
            assert.equal(await products.getByRole('searchbox').count(), 0);
            assert.equal(await links.getByRole('button', {name: /^Copy/}).count(), 0);
        }
        await bowl.locator('summary').press('Enter');
        const product = bowl.getByRole('textbox', {name: 'Product address for Handmade <bowl> #100'});
        assert.equal(await product.inputValue(), url + '/products/100');
        assert.equal(await product.getAttribute('readonly'), '');
        assert.equal(await links.getByLabel('Shopping list address', {exact: true}).inputValue(), url + '/list');
        await responsiveFit(links, width);
        // Let the popup paint its restored viewport first. WebKit can otherwise
        // keep the desktop sidebar when text and the next resize land together.
        // The no-script popup starts at phone width. Firefox also suspends
        // animation callbacks there, so exercise that path without a script.
        if (javascript) {
            await links.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve()))));
        }
        await links.evaluate(() => document.documentElement.style.fontSize = '200%');
        await responsiveFit(links, width);
        await links.evaluate(() => document.documentElement.style.removeProperty('font-size'));
        if (javascript) {
            const copy = bowl.getByRole('button', {name: 'Copy address for Handmade <bowl> #100'});
            await copy.press('Enter');
            await bowl.getByRole('status').filter({hasText: 'Address copied'}).waitFor();
            assert.equal(await links.evaluate(() => window.copied), url + '/products/100');
            await links.evaluate(() => window.refuseCopy = true);
            await copy.press('Enter');
            await bowl.getByRole('status').filter({hasText: 'Address selected'}).waitFor();
            assert.ok(await product.evaluate(el => document.activeElement === el &&
                el.selectionStart === 0 && el.selectionEnd === el.value.length));
        }
        for (const [target, suffix, title] of [
            [bowl.getByRole('link', {name: /^Open product/}), '/products/100', 'Handmade <bowl>'],
            [links.getByRole('link', {name: 'Open shopping list (new tab)'}), '/list', 'Shopping list'],
        ]) {
            const pending = links.waitForEvent('popup');
            await activate(links, target);
            const visitor = await pending;
            await visitor.waitForURL(url + suffix, {waitUntil: 'load'});
            await visitor.getByRole('heading', {name: title, exact: true}).waitFor();
            assert.equal(await visitor.evaluate(() => window.opener), null);
            assert.equal(await visitor.locator('form[method="post"],script,a[href^="/services/"]').count(), 0);
            await visitor.close();
        }
        for (const key of ['drafts', 'publications', 'media', 'audit']) assert.deepEqual(responses.at(-1)[key], saved[key]);
        assert.deepEqual(posts, ['review', 'publish']);
        await fixture({held: true});
        await links.reload();
        assert.equal(await links.locator('[data-destination]').count(), 0);
        assert.ok(!(await links.content()).includes(url));
        assert.equal((await fixture({path:new URL(url).pathname + '/products/100', actor:null})).status, 404);
    });
}

test('catalog selection explains which products would change without publishing again',{timeout:45000},async t=>{
    const width=320,theme='light';
    const {page,responses,posts}=await environment(t,width,false,theme);
    await page.goto(origin+path);
    const original=page.locator('input[name="checked[]"][value="100"]');
    const replacement=page.locator('input[name="checked[]"][value="102"]');
    await original.check();
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    await confirmPublish(page);
    const changes=page.getByRole('region',{name:'Products changing in this selection',exact:true});
    await changes.getByText('The same products are selected as in the saved public copy.',{exact:true}).waitFor();
    await original.locator('..').getByText('In the saved public copy',{exact:true}).waitFor();
    assert.equal(await replacement.locator('..').getByText('In the saved public copy',{exact:true}).count(),0);
    const before=responses.at(-1).publications;
    await original.uncheck();
    await replacement.check();
    await activate(page,page.getByRole('button',{name:'Search products',exact:true}));
    await changes.getByText('1 to add · 1 to remove.',{exact:true}).waitFor();
    assert.match(await changes.innerText(),/not edits to prices, names, photos, or options/);
    assert.deepEqual(responses.at(-1).publications,before);
    assert.equal(posts.filter(v=>v==='publish').length,1);
    await capture(page,'owner-membership-change',width,theme);

    const published = JSON.parse(before[0].snapshot_json);
    const removedName = published.products.find(item=>item.id===100).name;
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    const reviewChanges = page.getByRole('region',{name:'Products added or removed',exact:true});
    const added = reviewChanges.getByRole('list',{name:'Products to add',exact:true});
    const removed = reviewChanges.getByRole('list',{name:'Products to remove',exact:true});
    await removed.getByText(removedName,{exact:true}).waitFor({timeout:1500});
    assert.equal(await removed.getByRole('listitem').count(),1);
    const addedLink = added.getByRole('link');
    assert.equal(await addedLink.getAttribute('href'),'#catalog-review-product-102');
    assert.equal(await addedLink.innerText(),await page.locator('#catalog-review-product-102').innerText());
    await activate(page,addedLink);
    assert.equal(await page.locator('#catalog-review-product-102').evaluate(el=>el===document.activeElement),true);
    assert.match(await reviewChanges.innerText(),/Nothing changes for visitors until you publish/);
    assert.deepEqual(responses.at(-1).publications,before);
    assert.equal(posts.filter(v=>v==='publish').length,1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
});


test('replacement review shows exact changed prices without changing the published catalog', {timeout:45000}, async t=>{
    const {page,context,fixture,responses,posts}=await environment(t,320,false,'dark');
    await page.goto(origin+path);
    for(const id of [100,102]) await page.locator('input[name="checked[]"][value="'+id+'"]').check();
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    assert.equal(await page.getByRole('region',{name:'Price changes',exact:true}).count(),0);
    const publicUrl = await privateAddress(page);
    await confirmPublish(page);
    const baseline=responses.at(-1).publications;
    const published=JSON.parse(baseline[0].snapshot_json);
    const oldPrice=published.products.find(product=>product.id===100).price;
    const newPrice='46.57';
    assert.notEqual(oldPrice,newPrice);
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    assert.match(await page.getByRole('region',{name:'Price changes',exact:true}).innerText(),/No prices changed for products kept in both copies/);
    assert.match(await page.getByRole('region',{name:'Products added or removed',exact:true}).innerText(),/No products are being added or removed/);
    assert.match(await page.getByRole('region',{name:'Changes to product options',exact:true}).innerText(),/No option names changed/);
    await activate(page,page.getByRole('link',{name:'Back to selection',exact:true}));
    await fixture({privatePrice:newPrice});
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    const changes=page.getByRole('region',{name:'Price changes',exact:true});
    assert.equal(await changes.getByRole('listitem').count(),1);
    assert.match(await changes.innerText(),/Published price/);
    assert.ok((await changes.innerText()).includes(oldPrice+' USD'));
    assert.ok((await changes.innerText()).includes(newPrice+' USD'));
    const product=changes.getByRole('link',{name:published.products.find(item=>item.id===100).name,exact:true});
    assert.ok((await product.boundingBox()).height>=44);
    await activate(page,product);
    assert.equal(await page.locator('#catalog-review-product-100').evaluate(el=>el===document.activeElement),true);
    assert.deepEqual(responses.at(-1).publications,baseline);
    const visitor=await context.newPage();
    await visitor.goto(publicUrl);
    assert.ok(!(await visitor.locator('body').innerText()).includes(newPrice+' USD'));
    assert.equal(posts.filter(v=>v==='publish').length,1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
});


test('replacement review names shopper-visible option changes before search results change', {timeout:45000}, async t=>{
    const {page,context,fixture,responses,posts}=await environment(t,320,false,'light');
    await page.goto(origin+path);
    for (const id of [100,102]) await page.locator('input[name="checked[]"][value="'+id+'"]').check();
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    const publicUrl = await privateAddress(page);
    assert.equal(await page.getByRole('region',{name:'Changes to product options',exact:true}).count(),0);
    await confirmPublish(page);
    const before=responses.at(-1).publications;
    await fixture({privateOptionChanges:true});
    await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    assert.equal(await page.getByRole('region',{name:'Visitor address',exact:true}).getByRole('link',{name:publicUrl,exact:true}).getAttribute('href'),publicUrl);
    const changes=page.getByRole('region',{name:'Changes to product options',exact:true});
    await changes.getByText('Renamed: Option <200> to Daylight <shade>',{exact:true}).waitFor({timeout:1500});
    assert.equal(await changes.getByText('Removed: Option <201>',{exact:true}).count(),1);
    assert.equal(await changes.getByText('Added: Soft glow',{exact:true}).count(),1);
    assert.equal(await changes.getByRole('listitem').count(),3);
    assert.doesNotMatch(await changes.innerText(),/Option <202>|PRIVATE_|99999999/);
    const reviewed=changes.getByRole('link',{name:'Handmade <bowl>',exact:true});
    assert.ok((await reviewed.boundingBox()).height>=44);
    await activate(page,reviewed);
    assert.equal(await page.locator('#catalog-review-product-100').evaluate(el=>el===document.activeElement),true);
    assert.match(await page.getByRole('region',{name:'Products added or removed',exact:true}).innerText(),/No products are being added or removed/);
    assert.match(await page.getByRole('region',{name:'Price changes',exact:true}).innerText(),/No prices changed/);
    assert.deepEqual(responses.at(-1).publications,before);
    const visitor=await context.newPage();
    const matches=async term=>{
        const url=new URL(publicUrl);url.searchParams.set('q',term);
        await visitor.goto(url.href);
        return visitor.getByRole('link',{name:'Handmade <bowl>',exact:true}).count();
    };
    assert.equal(await matches('Option <200>'),1);
    assert.equal(await matches('Option <201>'),1);
    assert.equal(await matches('Daylight <shade>'),0);
    assert.equal(await matches('Soft glow'),0);
    assert.deepEqual(responses.at(-1).publications,before);
    assert.equal(posts.filter(v=>v==='publish').length,1);
    await capture(page,'owner-option-change',320,'light');
    await confirmPublish(page);
    assert.equal(await matches('Option <200>'),0);
    assert.equal(await matches('Option <201>'),0);
    assert.equal(await matches('Daylight <shade>'),1);
    assert.equal(await matches('Soft glow'),1);
    assert.equal(await matches('Option <202>'),1);
    assert.equal(posts.filter(v=>v==='publish').length,2);
});

test('replacement review shows a retained product rename before visitor search changes', {timeout:45000}, async t=>{
    const {page,context,fixture,responses,posts}=await environment(t,320,false,'light');
    await page.goto(origin+path);
    for (const id of [100,102]) await page.locator('input[name="checked[]"][value="'+id+'"]').check();
    const review=()=>activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
    const area=page.getByRole('region',{name:'Product name changes',exact:true});
    await review();
    assert.equal(await area.count(),0);
    const publicUrl = await privateAddress(page);
    await confirmPublish(page);
    const before=responses.at(-1).publications;
    const oldName=JSON.parse(before[0].snapshot_json).products.find(item=>item.id===100).name;
    const newName='Moonstone <vessel>';
    await review();
    assert.match(await area.innerText({timeout:1500}),/No product names changed/);
    await activate(page,page.getByRole('link',{name:'Back to selection',exact:true}));
    await fixture({privateName:newName});
    await review();
    assert.equal(await area.getByRole('listitem').count(),1);
    assert.match(await area.innerText(),/Old names may stop matching searches/);
    assert.ok((await area.innerText()).includes(oldName));
    assert.equal(await area.locator('vessel').count(),0);
    const reviewed=area.getByRole('link',{name:newName,exact:true});
    assert.ok((await reviewed.boundingBox()).height>=44);
    await activate(page,reviewed);
    assert.equal(await page.locator('#catalog-review-product-100').evaluate(el=>el===document.activeElement),true);
    assert.match(await page.getByRole('region',{name:'Products added or removed',exact:true}).innerText(),/No products are being added or removed/);
    assert.match(await page.getByRole('region',{name:'Price changes',exact:true}).innerText(),/No prices changed/);
    assert.match(await page.getByRole('region',{name:'Changes to product options',exact:true}).innerText(),/No option names changed/);
    const visitor=await context.newPage();
    const matches=async (term,displayName)=>{
        const url=new URL(publicUrl); url.searchParams.set('q',term);
        await visitor.goto(url.href);
        return visitor.getByRole('link',{name:displayName,exact:true}).count();
    };
    assert.equal(await matches(oldName,oldName),1);
    assert.equal(await matches(newName,newName),0);
    assert.deepEqual(responses.at(-1).publications,before);
    assert.equal(posts.filter(v=>v==='publish').length,1);
    await capture(page,'owner-product-name-change',320,'light');
    await confirmPublish(page);
    assert.equal(await matches(oldName,newName),0);
    assert.equal(await matches(newName,newName),1);
    assert.equal(posts.filter(v=>v==='publish').length,2);
    await fixture({invalidatePriorCatalog:true});
    await review();
    assert.equal(await privateAddress(page), publicUrl);
    assert.ok(await page.getByText(/We couldn’t verify the current copy/).isVisible());
    assert.match(await area.innerText(),/prior published copy could not be verified for product name comparison/);
    assert.equal(await area.getByRole('listitem').count(),0);
    assert.equal(posts.filter(v=>v==='publish').length,2);
});

for(const [width,theme,scale,columns] of [[320,'dark','200%',1],[390,'light','200%',1],[390,'light','100%',2],[768,'dark','200%',2],[1200,'light','100%',2]])test('Script-free shopping estimate keeps quantity labels and amounts readable at '+width+'px '+scale+' text',async t=>{
 const {page,fixture,responses,posts}=await environment(t,width,false,theme);
 await page.goto(origin+path);
 for(const id of [100,101,102])await page.locator('input[name="checked[]"][value="'+id+'"]').check();
 await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
 const key=responses.at(-1).publications[0].public_key;
 await confirmPublish(page);
 const before=responses.at(-1),priorPosts=posts.slice();
 const url=origin+'/store/'+key+'/list?'+new URLSearchParams({version:String(before.publications[0].revision),'qty[100]':'2','choice[100]':'200','qty[101]':'1','qty[102]':'99'});
 await page.goto(url);
 await page.evaluate(scale=>document.documentElement.style.fontSize=scale,scale);
 await page.evaluate(()=>document.fonts.ready);
 const estimate=page.getByRole('region',{name:'Your merchandise estimate'});
 await estimate.getByText('Merchandise subtotal: 9900000023.69 USD',{exact:true}).waitFor();
 assert.match(await estimate.innerText(),/Quantity: 2 · Option <200>/);
 assert.match(await estimate.innerText(),/Quantity: 99/);
 assert.match(await estimate.innerText(),/9899999999.01 USD/);
 assert.equal(await page.locator('script,form[method=post]').count(),0);
 const measure=()=>estimate.evaluate(region=>Array.from(region.querySelectorAll('.summary-list li')).map(row=>{
  const quantity=row.querySelector('span'),amount=row.querySelector('span:last-child'),bounds=row.getBoundingClientRect();
  const label=document.createRange();label.setStart(quantity.firstChild,0);label.setEnd(quantity.firstChild,9);
  const range=document.createRange();range.selectNodeContents(amount);
  return {quantity:quantity.textContent,amount:amount.textContent,quantityBox:quantity.clientWidth,rowWidth:row.clientWidth,
   quantityRects:Array.from(label.getClientRects()).map(r=>({width:r.width,left:r.left,right:r.right,top:r.top})),
   amountRects:Array.from(range.getClientRects()).map(r=>({width:r.width,left:r.left,right:r.right,top:r.top})),left:bounds.left,right:bounds.right,columns:getComputedStyle(row).gridTemplateColumns.split(' ').length};
 }));
 const verify=async expectedColumns=>{for(const row of await measure()){
  if(expectedColumns)assert.equal(row.columns,expectedColumns,'only narrow actual content needs stacking');
  assert.equal(row.quantityRects.length,1,'Quantity label should not be forced into fragments: '+JSON.stringify(row));
  for(const rect of [...row.quantityRects,...row.amountRects])assert.ok(rect.width>0&&rect.left>=row.left-1&&rect.right<=row.right+1,'All exact saved text must fit within its row: '+JSON.stringify(row));
 }};
 await verify(columns);
 await capture(page,'public-shopping-large-text',width,theme);
 const download=estimate.getByRole('link',{name:'Download estimate (text)'});
 const exportUrl=new URL(await download.getAttribute('href'),origin);
 const receipt=await fixture({method:'GET',path:exportUrl.pathname+exportUrl.search,actor:null});
 assert.equal(receipt.status,200);assert.match(receipt.headers['Content-Disposition'],/sitecritter-shopping-estimate\.txt/);
 assert.match(receipt.body,/Merchandise subtotal: 9900000023\.69 USD/);
 assert.match(receipt.body,/Quantity: 99/);
 assert.deepEqual(receipt.publications,before.publications);assert.deepEqual(receipt.audit,before.audit);
 await page.setViewportSize({width:816,height:1056});
 await page.evaluate(()=>document.documentElement.style.fontSize='100%');
 await page.emulateMedia({media:'print'});
 await verify(2);
 assert.equal(await download.isVisible(),false);
 assert.equal(await page.locator('form').isVisible(),false);
 assert.match(await estimate.innerText(),/Merchandise subtotal: 9900000023\.69 USD/);
 assert.match(await estimate.innerText(),/No payment is taken/);
 const pdf=await page.pdf({format:'Letter'});assert.ok(pdf.subarray(0,5).equals(Buffer.from('%PDF-')));
 const saved=responses.at(-1);
 assert.deepEqual(saved.publications,before.publications);assert.deepEqual(saved.audit,before.audit);
 assert.deepEqual(posts,priorPosts);
});

for(const theme of ['light','dark'])test('Printed public merchandise estimate keeps exact store identity and no-payment guidance legible in '+theme,async t=>{
 const {page,fixture,responses,posts}=await environment(t,390,false,theme);
 await page.goto(origin+path);
 for(const id of [100,102])await page.locator('input[name="checked[]"][value="'+id+'"]').check();
 await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
 const key=responses.at(-1).publications[0].public_key;
 await confirmPublish(page);
 const before=responses.at(-1),priorPosts=posts.slice();
 await page.goto(origin+'/store/'+key+'/list?'+new URLSearchParams({version:String(before.publications[0].revision),'qty[100]':'2','choice[100]':'200','qty[102]':'99'}));
 const estimate=page.getByRole('region',{name:'Your merchandise estimate'});
 await estimate.getByText('Merchandise subtotal: 9900000023.69 USD',{exact:true}).waitFor();
 const kicker=page.locator('.intro .kicker'),guidance=estimate.locator('.muted');
 const identity=await kicker.textContent();
 assert.ok(identity.trim().length>0);
 assert.match(await guidance.innerText(),/Prices shown are from the approved catalog. No payment is taken./);
 const signals=()=>page.evaluate(()=>{
  const luminance=color=>color.match(/[\d.]+/g).slice(0,3).map(Number).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);
  return [...document.querySelectorAll('.intro .kicker,.intro h1,.intro p:not(.kicker),.results h2,.results .subtotal,.results .muted')].map(el=>{
   const color=getComputedStyle(el).color;
   const background=getComputedStyle(el.closest('.intro,.results')).backgroundColor;
   const [light,dark]=[luminance(color),luminance(background)].sort((a,b)=>b-a);
   return {tag:el.tagName,classes:el.className,color,background,ratio:(light+.05)/(dark+.05)};
  });
 });
 const screen=await signals();
 assert.equal(screen.length,6);
 for(const row of screen)assert.ok(row.ratio>=4.5,'Screen text contrast '+JSON.stringify(row));
 await page.setViewportSize({width:816,height:1056});
 await page.emulateMedia({media:'print'});
 const printed=await signals();
 for(const row of printed){
  assert.equal(row.background,'rgb(255, 255, 255)');
 }
 assert.ok(printed.every(row=>row.ratio>=4.5),'Printed text contrast '+JSON.stringify(printed));
 assert.equal(await kicker.textContent(),identity);
 assert.match(await guidance.innerText(),/No payment is taken/);
 assert.match(await estimate.innerText(),/Merchandise subtotal: 9900000023.69 USD/);
 assert.equal(await page.locator('form').isVisible(),false);
 assert.equal(await estimate.getByRole('link',{name:'Download estimate (text)'}).isVisible(),false);
 const pdf=await page.pdf({format:'Letter'});assert.ok(pdf.subarray(0,5).equals(Buffer.from('%PDF-')));
 await page.emulateMedia({media:'screen'});
 assert.deepEqual(await signals(),screen,'Screen theme is unchanged after printing');
 assert.equal(await estimate.getByRole('link',{name:'Download estimate (text)'}).isVisible(),true);
 const saved=responses.at(-1);assert.deepEqual(saved.publications,before.publications);assert.deepEqual(saved.audit,before.audit);assert.deepEqual(posts,priorPosts);
});

for (const theme of ['light', 'dark']) {
    test('Public catalog estimate controls have discernible boundaries in ' + theme, async t => {
        const {page, context, responses, posts} = await environment(t, 390, false, theme);
        await page.goto(origin + path);
        for (const id of [100, 101, 102]) await page.locator('input[name="checked[]"][value="' + id + '"]').check();
        await activate(page, page.getByRole('button', {name: 'Review public copy', exact: true}));
        const key = responses.at(-1).publications[0].public_key;
        await confirmPublish(page);
        const visitor = await context.newPage(), url = origin + '/store/' + key;
        const originalPosts = [...posts], baseline = responses.at(-1);
        await visitor.goto(url);
        await publicPrivacy(visitor);
        async function boundaries(ids) {
            const metrics = await visitor.evaluate(ids => {
                const luminance = css => {
                    const rgb = css.match(/^rgb\((\d+), (\d+), (\d+)\)$/);
                    if (!rgb) throw new Error('Expected an opaque RGB color: ' + css);
                    return rgb.slice(1).map(Number).map(x => x / 255)
                        .map(x => x <= .04045 ? x / 12.92 : Math.pow((x + .055) / 1.055, 2.4))
                        .reduce((sum, x, i) => sum + x * [.2126, .7152, .0722][i], 0);
                };
                const ratio = (a, b) => {
                    const [x, y] = [a, b].map(luminance);
                    return (Math.max(x, y) + .05) / (Math.min(x, y) + .05);
                };
                return ids.map(id => {
                    const el = document.getElementById(id), style = getComputedStyle(el);
                    if (!el.getBoundingClientRect().width) throw new Error('Missing visible control: ' + id);
                    const panel = el.closest('.search, .card');
                    const outside = getComputedStyle(panel).backgroundColor;
                    return {id, inner: ratio(style.borderTopColor, style.backgroundColor),
                        outer: ratio(style.borderTopColor, outside)};
                });
            }, ids);
            assert.equal(metrics.length, ids.length);
            assert.ok(metrics.every(x => x.inner >= 3 && x.outer >= 3), JSON.stringify(metrics));
        }
        await boundaries(['catalog-search', 'catalog-sort']);
        await activate(visitor, visitor.getByRole('link', {name: 'Handmade <bowl>', exact: true}));
        await boundaries(['estimate-option', 'estimate-quantity']);
        await visitor.goto(url + '/list');
        const listIds = ['choice-100', 'qty-100', 'qty-101', 'qty-102'];
        await boundaries(listIds);
        await visitor.locator('#qty-100').fill('1');
        await activate(visitor, visitor.getByRole('button', {name: 'Calculate list', exact: true}));
        await visitor.getByRole('alert').waitFor();
        await boundaries(listIds);
        const recovery = visitor.getByRole('alert').getByRole('link', {name: 'Choose an option for Handmade <bowl>'});
        await recovery.focus();
        await visitor.keyboard.press('Enter');
        const option = visitor.getByLabel('Option', {exact: true});
        assert.ok(await option.evaluate(el => el === document.activeElement && getComputedStyle(el).outlineWidth === '3px'));
        await option.selectOption('200');
        await activate(visitor, visitor.getByRole('button', {name: 'Calculate list', exact: true}));
        await visitor.getByRole('region', {name: 'Your merchandise estimate'}).waitFor();
        await boundaries(listIds);
        assert.deepEqual(posts, originalPosts);
        assert.deepEqual(responses.at(-1).publications, baseline.publications);
        assert.deepEqual(responses.at(-1).audit, baseline.audit);
    });
}

for (const [width, theme, size] of [[320, 'dark', '200%'], [1200, 'light', '100%']]) {
    test('Visitors can edit and remove estimate items without losing other choices at ' + width, async t => {
        const {page, fixture, responses, posts} = await environment(t, width, false, theme);
        await page.goto(origin + path);
        for (const id of [100, 102]) await page.locator('input[name="checked[]"][value="' + id + '"]').check();
        await activate(page, page.getByRole('button', {name: 'Review public copy', exact: true}));
        const key = responses.at(-1).publications[0].public_key;
        await confirmPublish(page);
        const before = responses.at(-1), priorPosts = posts.slice();
        await page.goto(origin + '/store/' + key + '/list');
        const qty = page.locator('#qty-100'), option = page.locator('#choice-100');
        await qty.fill('1');
        await option.selectOption('200');
        await page.locator('#qty-102').fill('2');
        await activate(page, page.getByRole('button', {name: 'Calculate list', exact: true}));
        const estimate = page.getByRole('region', {name: 'Your merchandise estimate'});
        await estimate.getByText('Merchandise subtotal: 200000012.32 USD', {exact: true}).waitFor();
        await page.evaluate(size => document.documentElement.style.fontSize = size, size);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.ok(await estimate.evaluate(box => {
            const nodes = box.querySelectorAll('h2,.subtotal strong,.summary-list li > span:last-child');
            return nodes.length === 4 && Array.from(nodes).every(el => {
                const range = document.createRange();
                return Array.from(el.textContent.matchAll(/[a-z]+|\d+\.\d+/gi)).every(match => {
                    range.setStart(el.firstChild, match.index);
                    range.setEnd(el.firstChild, match.index + match[0].length);
                    return range.getClientRects().length === 1;
                });
            });
        }), 'summary labels and prices stay readable at the chosen text size');
        await activate(page, estimate.getByRole('link', {name: 'Edit Handmade <bowl>', exact: true}));
        assert.equal(await option.evaluate(el => document.activeElement === el), true);
        await page.keyboard.press('Tab');
        assert.equal(await qty.evaluate(el => document.activeElement === el), true);
        await qty.fill('3');
        await activate(page, page.getByRole('button', {name: 'Update list for Handmade <bowl>'}));
        await estimate.getByText('Merchandise subtotal: 200000037.00 USD', {exact: true}).waitFor();

        // A removal must submit other edits too, even before an explicit recalculation.
        await qty.fill('4');
        const remove = estimate.locator('button[name="remove"][value="102"]');
        assert.match(await remove.getAttribute('aria-label'), /^Remove .+ from list$/);
        await activate(page, remove);
        await estimate.getByText('Merchandise subtotal: 49.36 USD', {exact: true}).waitFor();
        assert.equal(await option.inputValue(), '200');
        assert.equal(await qty.inputValue(), '4');
        assert.equal(await page.locator('#qty-102').inputValue(), '0');
        const url = new URL(await estimate.getByRole('link', {name: 'Download estimate (text)'}).getAttribute('href'), origin);
        assert.equal(url.searchParams.has('remove'), false);
        assert.equal(url.searchParams.has('qty[102]'), false);
        const file = await fixture({method: 'GET', path: url.pathname + url.search, actor: null});
        assert.equal(file.status, 200);
        assert.match(file.body, /Merchandise subtotal: 49\.36 USD/);

        await qty.fill('2');
        await Promise.all([page.waitForNavigation(), qty.press('Enter')]);
        await estimate.getByText('Merchandise subtotal: 24.68 USD', {exact: true}).waitFor();
        assert.equal(new URL(page.url()).searchParams.has('remove'), false);
        await activate(page, estimate.getByRole('button', {name: 'Remove Handmade <bowl> from list'}));
        await page.getByRole('alert').getByText(/Your list is empty/).waitFor();
        assert.equal(await estimate.count(), 0);
        assert.equal(await option.inputValue(), '');
        assert.equal(await page.locator('script,form[method=post]').count(), 0);
        assert.deepEqual(responses.at(-1).publications, before.publications);
        assert.deepEqual(responses.at(-1).audit, before.audit);
        assert.deepEqual(posts, priorPosts);
    });
}
