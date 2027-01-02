import {test,before,after} from 'node:test';
import {registerCatalogHistory} from './catalog-rate-history-cases.mjs';
import assert from 'node:assert/strict';
import {spawn,spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS),origin='https://admin-catalog.example.test';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>browser?.close());
async function environment(t,width=390,javascript=true,scale=1){
    const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./admin-catalog-fixture.php',import.meta.url))]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='',pending=Promise.resolve();child.stderr.on('data',b=>stderr+=b);const completed=once(child,'exit');
    const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=next.catch(()=>{});return next;};
    const context=await browser.newContext({viewport:{width,height:1000},javaScriptEnabled:javascript,colorScheme:width===390?'dark':'light'});
    // Apply text scaling before the document focuses an invalid form, including without JavaScript.
    const styles = scale === 1 ? bootstrap
        : Buffer.concat([bootstrap, Buffer.from(`\n:root {font-size: ${100 * scale}% !important}`)]);
    const responses=[];
    t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await completed)[0],0,stderr);assert.equal(stderr,'');});
    // Surface fixture bootstrap errors before Chromium starts waiting for a document.
    assert.ok((await fixture({})).state, 'Catalog fixture did not return its startup state.');
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({body:styles,contentType:'text/css'});
        assert.equal(url.origin,origin,'No provider or external request is allowed.');
        if(url.pathname.startsWith('/assets/'))return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript'});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        const response=await fixture({method:request.method(),path:url.pathname+url.search,form:Object.fromEntries(new URLSearchParams(request.postData()||''))});responses.push({...response,method:request.method()});
        if (response.headers.Location) {
            assert.ok([302,303].includes(response.status));
            const destination=new URL(response.headers.Location,url);assert.equal(destination.origin,origin);
            // Preserve the real controller redirect in responses; a fresh navigation
            // keeps its follow-up intercepted, matching the existing native Store harness.
            return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+destination.href},body:''});
        }
        return route.fulfill({status:response.status,headers:response.headers,body:response.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(6000);return{page,context,fixture,responses};
}
async function keyboard(locator){await locator.focus();await locator.press('Enter');}
async function canceledLeave(page,link){
    const dialog=page.waitForEvent('dialog').then(async dialog=>{assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();});
    await Promise.all([dialog,keyboard(link)]);
}
async function fits(page){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);}
registerCatalogHistory({environment, keyboard, fits, origin});
for (const [width, javascript, scale] of [[320, false, 2], [390, true, 1], [768, false, 1], [1440, true, 1]]) {
    test(`Catalog quota correction keeps the draft and saves once at ${width}px`, async t => {
        const {page, fixture, responses} = await environment(t, width, javascript, scale);
        await page.goto(origin + '/admin/products');
        const before = (await fixture({})).state;
        await keyboard(page.locator('.staff-plan-add > summary'));
        const form = page.getByRole('form', {name: 'Create Website hosting plan', exact: true});
        const save = form.getByRole('button', {name: 'Create website hosting plan', exact: true});
        const storage = form.getByLabel('Storage (GB)', {exact: true});
        const accounts = form.getByLabel('Included email accounts', {exact: true});
        const price = form.getByLabel('Monthly hosting price (USD)', {exact: true});
        await form.getByLabel('Product name', {exact: true}).fill('Studio hosting');
        await form.getByLabel('Plan name', {exact: true}).fill('Quarterly exhibits');
        await price.fill('24.50');
        await storage.fill('0');
        await accounts.fill('4294967296');
        assert.ok(await storage.evaluate(el => el.validity.rangeUnderflow));
        assert.ok(await accounts.evaluate(el => el.validity.rangeOverflow));
        await keyboard(save);
        assert.equal(responses.filter(r => r.method === 'POST').length, 0);

        // Native number controls also accept exponents. The server requires whole decimal digits.
        await storage.fill('1e2');
        await accounts.fill('1e1');
        const rejected = page.waitForResponse(r => r.request().method() === 'POST' && r.status() === 422);
        await keyboard(save);
        await rejected;
        const feedback = form.getByRole('alert');
        await feedback.waitFor();
        await feedback.getByRole('heading', {name: 'Plan not saved', exact: true}).and(page.locator(':focus')).waitFor();
        assert.deepEqual(responses.at(-1).state, before);
        assert.equal(await storage.inputValue(), '1e2');
        assert.equal(await accounts.inputValue(), '1e1');
        assert.equal(await price.inputValue(), '24.50');
        const box = await feedback.boundingBox();
        assert.ok(box && box.y >= -1 && box.y < 1000, 'The correction summary must be in the viewport.');
        if (scale > 1) {
            assert.equal(await page.locator('html').evaluate(el => getComputedStyle(el).fontSize), '32px');
        }
        await fits(page);
        await capture(page, 'quota-recovery-' + width);
        for (const [field, value] of [[storage, '12'], [accounts, '0']]) {
            const id = await field.getAttribute('id');
            assert.equal(await field.getAttribute('aria-invalid'), 'true');
            assert.equal(await field.getAttribute('aria-describedby'), id + '-error');
            await keyboard(feedback.locator('a[href="#' + id + '"]'));
            await page.locator('#' + id + ':focus').waitFor();
            assert.ok(await field.evaluate(el => el === document.activeElement));
            await field.fill(value);
        }
        await keyboard(save);
        await page.getByRole('heading', {name: 'Existing plans', exact: true}).waitFor();
        const posts = responses.filter(r => r.method === 'POST');
        assert.deepEqual(posts.map(r => r.status), [422, 302]);
        const saved = (await fixture({})).state;
        assert.equal(saved.plans.length, before.plans.length + 1);
        assert.equal(saved.audit_logs.length, before.audit_logs.length + 1);
        const plan = saved.plans.at(-1);
        assert.equal(plan.name, 'Quarterly exhibits');
        assert.equal(plan.storage_gb, 12);
        assert.equal(plan.email_accounts, 0);
        assert.equal(plan.price_monthly, '24.50');
    });
}
async function focusedRecovery(page){
    await page.waitForLoadState('load');
    const feedback=page.locator('[autofocus]');assert.equal(await feedback.count(),1,'Only the rejected form receives recovery focus.');
    assert.equal(await feedback.evaluate(element=>element===document.activeElement),true,'Native recovery autofocus must work without JavaScript.');
    const box=await feedback.boundingBox();assert.ok(box&&box.y>=-1&&box.y<1000,'Recovery feedback must be in the first viewport: '+JSON.stringify(box));
}
async function capture(page,name){if(!process.env.ADMIN_CATALOG_SCREENSHOTS)return;mkdirSync(process.env.ADMIN_CATALOG_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.ADMIN_CATALOG_SCREENSHOTS,name+'.png')});}
for(const width of [390,1440])test(`catalog records lead to deliberate creation and rejected price recovery at ${width}px`,{timeout:40000},async t=>{
    const{page,fixture,responses}=await environment(t,width);
    await page.goto(origin+'/admin/products');const before=(await fixture({})).state;
    const create=page.getByRole('form',{name:'Create Website hosting plan',exact:true});
    assert.equal(await create.isVisible(),false);assert.equal(await page.getByRole('heading',{name:'Existing plans',exact:true}).isVisible(),true);
    await keyboard(page.getByRole('link',{name:'Add product',exact:true}));await create.waitFor({state:'visible'});
    await create.getByLabel('Product name',{exact:true}).fill('Unsaved <script>offer</script>');
    await create.getByLabel('Plan name',{exact:true}).fill('Retained plan');
    await create.getByLabel('Monthly hosting price (USD)',{exact:true}).fill('1e2');
    await create.getByLabel('Enable website builder',{exact:true}).uncheck();
    await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.status()===422),keyboard(create.getByRole('button',{name:'Create website hosting plan',exact:true}))]);
    await page.getByText('Your entered product is not confirmed saved.',{exact:true}).waitFor();
    await focusedRecovery(page);
    const recovered=page.getByRole('form',{name:'Create Website hosting plan',exact:true});
    assert.equal(await recovered.getByLabel('Monthly hosting price (USD)',{exact:true}).inputValue(),'1e2');
    assert.equal(await recovered.getByLabel('Monthly hosting price (USD)',{exact:true}).getAttribute('type'),'text');
    assert.equal(await recovered.getByLabel('Product name',{exact:true}).inputValue(),'Unsaved <script>offer</script>');
    assert.equal(await recovered.getByLabel('Enable website builder',{exact:true}).isChecked(),false);
    assert.deepEqual(responses.at(-1).state,before);assert.equal(responses.filter(r=>r.method==='POST').length,1);
    await capture(page,'product-recovery-'+width);
    await canceledLeave(page,page.getByRole('navigation',{name:'Catalog sections',exact:true}).getByRole('link',{name:'Starter templates',exact:true}));
    assert.equal(await recovered.getByLabel('Product name',{exact:true}).inputValue(),'Unsaved <script>offer</script>');await fits(page);
    await recovered.getByLabel('Monthly hosting price (USD)',{exact:true}).fill('19.99');
    await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.status()===200),keyboard(recovered.getByRole('button',{name:'Create website hosting plan',exact:true}))]);
    assert.equal(responses.filter(r=>r.method==='POST').at(-1).status,302);
    assert.equal(responses.filter(r=>r.method==='POST').at(-1).headers.Location,'/admin/products');
    try { await page.getByRole('heading',{name:'Existing plans',exact:true}).waitFor(); }
    catch(error) { console.error(JSON.stringify({url:page.url(),body:(await page.locator('body').innerText()).slice(0,700),responses:responses.map(r=>({status:r.status,method:r.method,location:r.headers?.Location}))})); throw error; }
    assert.equal((await fixture({})).state.products.length,before.products.length+1);
});
for(const width of [390,1440])test(`native template validation and server rejection retain exact fields without JavaScript at ${width}px`,{timeout:30000},async t=>{
    const{page,fixture,responses}=await environment(t,width,false);await page.goto(origin+'/admin/templates#add-template');
    const form=page.locator('form[action="/admin/templates"]');await form.waitFor({state:'visible'});
    const json='</textarea><script>window.catalogLeak=1</script>';
    await form.getByLabel('Template pages JSON',{exact:true}).fill(json);
    await keyboard(form.getByRole('button',{name:'Create template',exact:true}));assert.equal(responses.filter(r=>r.method==='POST').length,0);
    assert.equal(await form.getByLabel('Template pages JSON',{exact:true}).inputValue(),json);
    await form.getByLabel('Template name',{exact:true}).fill('Native retained template');await form.getByLabel('Category',{exact:true}).fill('Local');await form.getByLabel('Active',{exact:true}).uncheck();
    const before=(await fixture({})).state;
    await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.status()===422),keyboard(form.getByRole('button',{name:'Create template',exact:true}))]);
    await page.getByText('Your entered template is not confirmed saved.',{exact:true}).waitFor();
    await focusedRecovery(page);
    const recovered=page.locator('form[action="/admin/templates"]');assert.equal(await recovered.getByLabel('Template pages JSON',{exact:true}).inputValue(),json);
    assert.equal(await recovered.getByLabel('Template name',{exact:true}).inputValue(),'Native retained template');assert.equal(await recovered.getByLabel('Active',{exact:true}).isChecked(),false);
    assert.deepEqual(responses.at(-1).state,before);await fits(page);await capture(page,'template-native-recovery-'+width);
    await page.goto(origin+'/admin/products#edit-product-1');await page.locator('form[action="/admin/products/1/edit"]').waitFor({state:'visible'});
});
test('native invalid and canceled submits keep the leave guard armed; unconfirmed outcome cannot resubmit',{timeout:45000},async t=>{
    const{page,fixture,responses}=await environment(t);await page.goto(origin+'/admin/templates#add-template');const form=page.locator('form[action="/admin/templates"]');
    await form.getByLabel('Template name',{exact:true}).fill('Retained draft');await form.getByLabel('Template name',{exact:true}).press('End');await form.getByLabel('Template name',{exact:true}).press('!');
    await keyboard(form.getByRole('button',{name:'Create template',exact:true}));assert.equal(responses.filter(r=>r.method==='POST').length,0);
    const products=page.getByRole('navigation',{name:'Catalog sections',exact:true}).getByRole('link',{name:'Products and plans',exact:true});
    await canceledLeave(page,products);
    await form.getByLabel('Category',{exact:true}).fill('Business');await form.evaluate(f=>f.addEventListener('submit',event=>event.preventDefault(),{once:true}));
    await keyboard(form.getByRole('button',{name:'Create template',exact:true}));assert.equal(responses.filter(r=>r.method==='POST').length,0);await canceledLeave(page,products);
    const hostile='</textarea><script>window.catalogLeak=1</script>';await form.getByLabel('Template pages JSON',{exact:true}).fill(hostile);const before=(await fixture({fault:'unknown'})).state;
    await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.status()===503),keyboard(form.getByRole('button',{name:'Create template',exact:true}))]);
    const retained=page.getByRole('group',{name:'Retained template draft',exact:true});await retained.waitFor();await focusedRecovery(page);
    assert.equal(await retained.getByLabel('Template pages JSON',{exact:true}).inputValue(),hostile);assert.equal(await retained.locator('form,button[type="submit"]').count(),0);
    assert.equal(await page.evaluate(()=>window.catalogLeak),undefined);assert.equal(await page.getByText('PRIVATE template failure').count(),0);
    await capture(page,'template-unconfirmed-phone');
    await retained.getByLabel('Template name',{exact:true}).press('Enter');assert.equal(responses.filter(r=>r.method==='POST').length,1);assert.deepEqual(responses.at(-1).state,before);
    await canceledLeave(page,page.getByRole('navigation',{name:'Catalog sections',exact:true}).getByRole('link',{name:'Products and plans',exact:true}));
    await fits(page);
});

for(const choice of ['focused recovery','new keyboard focus','already scrolled away'])test('A delayed template toolbar reveals without displacing '+choice,{timeout:30000},async t=>{
    const {page,fixture,responses}=await environment(t,390);
    await page.goto(origin+'/admin/templates#add-template');
    const form=page.locator('form[action="/admin/templates"]');
    const hostile='</textarea><script>window.catalogLeak=1</script>';
    await form.getByLabel('Template name',{exact:true}).fill('Retained toolbar draft');
    await form.getByLabel('Category',{exact:true}).fill('Business');
    await form.getByLabel('Template pages JSON',{exact:true}).fill(hostile);
    const before=(await fixture({fault:'unknown'})).state;
    await page.addInitScript(()=>{
        const nativeScroll=Element.prototype.scrollIntoView;
        window.recoveryScrolls=0;
        Element.prototype.scrollIntoView=function(...args){
            if(this.matches('[autofocus]'))window.recoveryScrolls++;
            return nativeScroll.apply(this,args);
        };
    });
    let release,arrived;
    const gate=new Promise(resolve=>release=resolve);
    const waiting=new Promise(resolve=>arrived=resolve);
    t.after(()=>release());
    await page.route(/\/assets\/staff-template-library\.js(?:\?|$)/,async route=>{
        arrived();await gate;
        return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/staff-template-library.js',import.meta.url))});
    },{times:1});
    await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&r.status()===503),keyboard(form.getByRole('button',{name:'Create template',exact:true}))]);
    await waiting;
    const feedback=page.locator('[autofocus]');
    await feedback.waitFor({state:'attached'});
    await page.waitForFunction(()=>document.querySelector('[autofocus]')===document.activeElement);
    const tools=page.locator('.staff-template-tools');
    assert.equal(await tools.isHidden(),true);
    assert.ok(await feedback.evaluate(el=>{const rect=el.getBoundingClientRect();return rect.top>=0&&rect.top<innerHeight;}));
    const compare=feedback.getByRole('link',{name:'Open latest saved templates (new tab)',exact:true});
    if(choice==='new keyboard focus'){
        await page.keyboard.press('Tab');
        assert.equal(await compare.evaluate(el=>el===document.activeElement),true);
    }else if(choice==='already scrolled away'){
        await page.mouse.wheel(0,4000);
        await page.waitForFunction(()=>document.querySelector('[autofocus]').getBoundingClientRect().bottom<=0);
        assert.equal(await feedback.evaluate(el=>el===document.activeElement),true);
    }
    release();
    await page.waitForLoadState('load');
    await tools.waitFor({state:'visible'});
    if(choice==='focused recovery'){
        await focusedRecovery(page);
        assert.ok(await feedback.evaluate(el=>el.getBoundingClientRect().bottom<=innerHeight+1),'The whole recovery feedback remains visible');
        assert.equal(await page.evaluate(()=>window.recoveryScrolls),1);
    }else{
        assert.equal(await page.evaluate(()=>window.recoveryScrolls),0);
        assert.equal(await (choice==='new keyboard focus'?compare:feedback).evaluate(el=>el===document.activeElement),true);
    }
    const retained=page.getByRole('group',{name:'Retained template draft',exact:true});
    assert.equal(await retained.getByLabel('Template pages JSON',{exact:true}).inputValue(),hostile);
    assert.equal(await retained.getByLabel('Template name',{exact:true}).inputValue(),'Retained toolbar draft');
    assert.equal(await retained.locator('form,button[type="submit"]').count(),0);
    assert.equal(await page.evaluate(()=>window.catalogLeak),undefined);
    assert.equal(responses.filter(r=>r.method==='POST').length,1);
    assert.deepEqual(responses.at(-1).state,before);
    await canceledLeave(page,page.getByRole('navigation',{name:'Catalog sections',exact:true}).getByRole('link',{name:'Products and plans',exact:true}));
    await fits(page);
});


function renderCustomerDirectory(query={},empty=false) {
    const source='require "tests/bootstrap.php"; require "tests/Unit/AdminCustomerSearchTest.php"; [$app]=admin_customer_search_fixture(); $_SESSION=[]; if($argv[2]==="empty")$app->db()->pdo()->exec("DELETE FROM customers"); $response=admin_customer_search_request($app,json_decode($argv[1],true,32,JSON_THROW_ON_ERROR)); echo json_encode(["status"=>admin_customer_search_result($response,"status"),"body"=>admin_customer_search_result($response,"body")],JSON_THROW_ON_ERROR);';
    const result=spawnSync(process.env.PHP_BINARY||'php',['-r',source,JSON.stringify(query),empty?'empty':'full'],{cwd:fileURLToPath(new URL('../..',import.meta.url)),encoding:'utf8'});
    assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');return JSON.parse(result.stdout);
}
async function openCustomerDirectory(t,{width,theme,textScale=1,empty=false}) {
    const origin='https://customer-directory.example.test';
    const context=await browser.newContext({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled:false});
    t.after(()=>context.close());
    await context.route('**/*',route=>{
        const req=route.request(),url=new URL(req.url());assert.equal(req.method(),'GET');
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin);
        if(url.pathname.startsWith('/assets/'))return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),contentType:url.pathname.endsWith('.css')?'text/css':'image/webp'});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        assert.equal(url.pathname,'/admin/customers');
        const response=renderCustomerDirectory(Object.fromEntries(url.searchParams),empty||url.searchParams.has('empty'));
        const html='<!doctype html><html data-bs-theme="'+theme+'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css"><style>html{font-size:'+(textScale*100)+'%}</style></head><body class="site-product-panel"><main id="sitecritter-app-main">'+response.body+'</main></body></html>';
        return route.fulfill({status:response.status,contentType:'text/html',body:html});
    });
    const page=await context.newPage();await page.goto(origin+'/admin/customers'+(empty?'?empty=1':''));return page;
}
test('customer directory reads and searches saved accounts from phone to desktop', {timeout:20000},async t=>{
    for(const options of [{width:320,theme:'dark'},{width:320,theme:'dark',textScale:2},{width:768,theme:'light'},{width:1200,theme:'dark'}]){
        const page=await openCustomerDirectory(t,options);
        const accounts=page.getByRole('list',{name:'Customer accounts'}).getByRole('listitem');
        assert.equal(await accounts.count(),4);
        assert.match(await accounts.first().innerText(),/AlphaXYZ Studio/);
        assert.match(await accounts.nth(1).innerText(),/Other Shop[\s\S]*inactive/i);
        const open=accounts.nth(2).getByRole('link',{name:'Open Alpha_%! Paper & Ink'});
        assert.equal(await open.getAttribute('href'),'/admin/customers/2');
        await open.focus();assert.equal(await open.evaluate(el=>el===document.activeElement),true);
        assert.ok((await open.boundingBox()).height>=44);await fits(page);
        if(process.env.ADMIN_CATALOG_SCREENSHOTS&&!options.textScale){
            mkdirSync(process.env.ADMIN_CATALOG_SCREENSHOTS,{recursive:true});
            await page.screenshot({path:resolve(process.env.ADMIN_CATALOG_SCREENSHOTS,'customer-directory-'+options.width+'-'+options.theme+'.png'),fullPage:true});
        }
        if(options.width===320&&!options.textScale){
            const search=page.getByRole('searchbox',{name:'Search by name, billing email, or account ID'});
            await search.fill('Alpha_%!');
            await Promise.all([page.waitForURL(url=>url.searchParams.get('q')==='Alpha_%!'),search.press('Enter')]);
            assert.equal(await accounts.count(),1);
            assert.match(await page.getByRole('status').innerText(),/1 matching customer/);
            await fits(page);
            await page.getByRole('link',{name:'Clear search'}).press('Enter');
            await page.waitForURL('https://customer-directory.example.test/admin/customers');
            assert.equal(await accounts.count(),4);
            await search.fill('#2');
            await Promise.all([page.waitForURL(url=>url.searchParams.get('q')==='#2'),search.press('Enter')]);
            assert.equal(await accounts.count(),1);
            assert.match(await accounts.first().innerText(),/Alpha_%! Paper & Ink/);
            await fits(page);
        }
        await page.context().close();
    }
});
test('customer directory keeps management actions out of a read-only empty account list', {timeout:10000},async t=>{
    const page=await openCustomerDirectory(t,{width:320,theme:'light',empty:true});
    assert.equal(await page.getByRole('heading',{name:'No customers yet.'}).isVisible(),true);
    assert.equal(await page.getByRole('link',{name:'Add customer'}).count(),0);
    await fits(page);
});

for (const width of [320, 390, 768, 1200, 1440]) test(`browse the installed starter library at ${width}px`, async t => {
    const {page, fixture, responses} = await environment(t, width);
    const initial = (await fixture({control: 'starter-library'})).state;
    await page.goto(origin + '/admin/templates');
    const library = page.getByRole('region', {name:'Template library'});
    const entries = library.getByRole('article');
    const layouts = library.getByRole('group', {name:'Template layout'});
    const previews = library.getByRole('link', {name:/^Preview /});
    assert.equal(await entries.count(), initial.templates.length);
    assert.equal(await previews.count(), initial.templates.length);
    assert.equal(await entries.locator('.starter-art:visible').count(), initial.templates.length);
    const previewFits = link => link.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
        el.getBoundingClientRect().height >= 44 && el.getBoundingClientRect().height < 60);
    assert.ok(await previewFits(previews.first()), 'the preview action fits on one line');
    await fits(page);
    await capture(page, 'library-' + width);
    if (width === 1440) {
        await page.getByRole('radio', {name: 'Dark', exact: true}).check();
        await capture(page, 'library-dark-1440');
    }
    await keyboard(layouts.getByRole('button', {name:'List'}));
    assert.equal(await layouts.getByRole('button', {name:'List'}).getAttribute('aria-pressed'), 'true');
    assert.equal(await entries.count(), initial.templates.length);
    await fits(page);
    await capture(page, 'library-list-' + width);
    await keyboard(layouts.getByRole('button', {name:'Grid'}));
    assert.equal(await layouts.getByRole('button', {name:'Grid'}).getAttribute('aria-pressed'), 'true');
    assert.ok(responses.every(r => r.method === 'GET'));
    if (width === 320) {
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await fits(page);
        await keyboard(layouts.getByRole('button', {name:'List'}));
        await fits(page);
    }
});

test('template search respects availability, resets by keyboard and opens the original preview without changing drafts', async t => {
    const {page, fixture, responses} = await environment(t, 1200);
    await fixture({control:'starter-library'});
    const initial = (await fixture({control:'library-edge-cases'})).state;
    await page.goto(origin + '/admin/templates');
    const search = page.getByRole('searchbox', {name:'Find a template'});
    const filter = page.getByLabel('Availability', {exact:true});
    const entries = page.locator('.staff-template:visible');
    const clear = page.getByRole('button', {name:'Clear filters'});
    await keyboard(page.getByRole('link', {name:'Add template', exact:true}));
    const draft = page.getByLabel('Template name', {exact:true});
    await draft.fill('My unsaved template');
    await filter.selectOption('empty');
    assert.equal(await entries.count(), 1);
    assert.equal(await entries.locator('img, a').count(), 0);
    assert.match(await entries.innerText(), /No pages to preview/);
    await filter.selectOption('inactive');
    assert.equal(await entries.count(), 2);
    await search.fill('CAFÉ studio illustrator');
    assert.equal(await entries.count(), 1);
    await filter.selectOption('active');
    assert.equal(await entries.count(), 0);
    assert.equal(await page.getByRole('heading', {name:'No matching templates'}).isVisible(), true);
    await keyboard(clear);
    assert.ok(await search.evaluate(el => document.activeElement === el));
    assert.equal(await entries.count(), initial.templates.length);
    await search.fill('cafe weekend');
    assert.equal(await entries.count(), 1);
    const chosen = initial.templates.find(row => row.name === 'Café <weekend> & Co.');
    const preview = entries.getByRole('link', {name:'Preview ' + chosen.name + ' · Template #' + chosen.id + ' (opens in a new tab)', exact:true});
    const [popup] = await Promise.all([page.waitForEvent('popup'), keyboard(preview)]);
    await popup.waitForLoadState();
    assert.equal(popup.url(), origin + '/templates/' + chosen.id + '/preview');
    assert.equal(responses.at(-1).status, 200);
    assert.equal(await popup.evaluate(() => window.opener === null), true);
    assert.equal(await draft.inputValue(), 'My unsaved template');
    assert.deepEqual((await fixture({})).state, initial);
    assert.ok(responses.every(r => r.method === 'GET'));
});

test('exact template references distinguish same-name designs without touching the draft',async t=>{
    const {page,fixture,responses}=await environment(t,390);
    const initial=(await fixture({control:'duplicate-templates'})).state;
    const duplicates=initial.templates.filter(row=>row.name==='Same saved design');
    assert.equal(duplicates.length,2);
    const active=duplicates.find(row=>Number(row.is_active)===1);
    const inactive=duplicates.find(row=>Number(row.is_active)===0);
    await page.goto(origin+'/admin/templates');
    const search=page.getByRole('searchbox',{name:'Find a template'});
    const filter=page.getByLabel('Availability',{exact:true});
    const entries=page.locator('.staff-template:visible');
    await keyboard(page.getByRole('link',{name:'Add template',exact:true}));
    const draft=page.getByLabel('Template name',{exact:true});
    await draft.fill('Keep this unsaved design');
    await search.fill('Same saved design');
    assert.equal(await entries.count(),2);
    for(const row of [active,inactive]) {
        assert.equal(await entries.getByText('Template #'+row.id,{exact:true}).count(),1);
        assert.equal(await entries.getByRole('link',{name:'Preview Same saved design · Template #'+row.id+' (opens in a new tab)',exact:true}).getAttribute('href'),'/templates/'+row.id+'/preview');
    }
    await search.fill('#'+inactive.id);
    assert.equal(await entries.count(),1);
    assert.match(await entries.innerText(),/Studio/i);
    await filter.selectOption('active');
    assert.equal(await entries.count(),0);
    assert.match(await page.locator('[data-template-no-results]').innerText(),/outside the selected availability/);
    await filter.selectOption('');
    assert.equal(await entries.count(),1);
    await search.fill('#'+inactive.id+'0000000');
    assert.equal(await entries.count(),0);
    assert.match(await page.locator('[data-template-no-results]').innerText(),/No saved template with that reference/);
    await search.fill('Template #'+active.id);
    assert.equal(await entries.count(),1);
    const preview=entries.getByRole('link',{name:'Preview Same saved design · Template #'+active.id+' (opens in a new tab)',exact:true});
    const [popup]=await Promise.all([page.waitForEvent('popup'),keyboard(preview)]);
    await popup.waitForLoadState();
    assert.equal(popup.url(),origin+'/templates/'+active.id+'/preview');
    assert.equal(await draft.inputValue(),'Keep this unsaved design');
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
    assert.deepEqual((await fixture({})).state,initial);
    assert.ok(responses.every(response=>response.method==='GET'));
});

test('the native template library shows every saved record and preview without scripts', async t => {
    const {page, fixture} = await environment(t, 320, false);
    await fixture({control:'starter-library'});
    const initial = (await fixture({control:'library-edge-cases'})).state;
    await page.goto(origin + '/admin/templates');
    assert.equal(await page.locator('.staff-template-tools').isVisible(), false);
    assert.equal(await page.locator('.staff-template:visible').count(), initial.templates.length);
    assert.equal(await page.locator('.staff-template a:visible').count(), initial.templates.length - 1);
    for (const row of initial.templates) {
        const card=page.locator('[data-template-reference="'+row.id+'"]');
        assert.equal(await card.getByText('Template #'+row.id,{exact:true}).isVisible(),true);
        if (await card.getByRole('link').count()) {
            assert.equal(await card.getByRole('link',{name:'Preview '+row.name+' · Template #'+row.id+' (opens in a new tab)',exact:true}).getAttribute('href'),'/templates/'+row.id+'/preview');
        }
    }
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await fits(page);
});

for (const width of [320, 390, 768, 1440]) test(`annual domain registration and renewal stay distinct at ${width}px`, async t => {
    const {page, fixture, responses} = await environment(t, width, width !== 320);
    await fixture({control: 'plan-directory'});
    const before = (await fixture({control: 'domain-rates'})).state;
    await page.goto(origin + '/admin/products');
    const row = page.getByRole('listitem').filter({has: page.getByRole('heading', {name: 'Standard domain'})});
    const facts = row.locator('.staff-plan-facts');
    assert.match(await facts.innerText(), /\$16\.50\s+registration · first year/);
    assert.match(await facts.innerText(), /\.studio renewal\s+\$28\.75 per year/);
    await fits(page);

    await keyboard(row.locator('summary').first());
    const price = row.getByLabel('First-year registration (USD)', {exact: true});
    assert.equal(await price.inputValue(), '16.50');
    const noteId = await price.getAttribute('aria-describedby');
    const note = row.locator('#' + noteId);
    assert.match(await note.innerText(), /\.studio renewal stays at \$28\.75 USD per year/);
    assert.match(await note.innerText(), /does not change renewals or enable domain sales/);
    await price.fill('24.00');
    assert.match(await note.innerText(), /\$28\.75/);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await fits(page);
    for (const item of [facts, price, note]) {
        assert.equal(await item.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true);
    }
    assert.ok(responses.every(response => response.method === 'GET'));
    assert.deepEqual((await fixture({})).state, before);
});

test('annual domain terms stay within product editor access and missing prices are not inferred', async t => {
    const {page, fixture} = await environment(t);
    await fixture({control: 'plan-directory'});
    await page.goto(origin + '/admin/products');
    const row = page.locator('[data-plan="12"]');
    assert.match(await row.innerText(), /Renewal price unconfirmed/);
    await keyboard(row.locator('summary').first());
    assert.match(await row.innerText(), /separate renewal price could not be verified/);
    // Exercise the view's separate read-only fallback. CatalogProductEditTest
    // verifies the real router rejects non-owners before rendering this page.
    const other = await fixture({control: 'domain-rates', actor: 3, path: '/admin/products'});
    assert.equal(other.status, 200);
    assert.match(other.body, /Standard domain/);
    assert.doesNotMatch(other.body, /28\.75|\.studio|First-year registration|name="edit_version"/);
});

for (const width of [320, 390, 768, 1200, 1440]) test(`saved plan terms and limits fit at ${width}px`, async t => {
    const {page, fixture, responses} = await environment(t, width);
    const before = (await fixture({control:'plan-directory'})).state;
    await page.goto(origin + '/admin/products');
    const list = page.getByRole('list', {name:'Existing plans'});
    assert.equal(await list.getByRole('listitem').count(), before.plans.length);
    for (const [name, pricing, features] of [
        ['Nonprofit', /\$0\.00\s+Free by approval/, /5 GB storage\s+0 email accounts/],
        ['Team inbox', /\$4\.75\s+per inbox \/ month/, /Up to 20 inboxes per order/],
        ['Mail essentials', /\$12\.00\s+Legacy flat \/ month/, /3 mailbox slots/],
        ['Standard domain', /\$16\.50\s+per year/, /Catalog only/],
        ['Professional', /\$32\.00\s+per month/, /50 GB storage\s+5 email accounts\s+Builder included/],
    ]) {
        const row = list.getByRole('listitem').filter({has: page.getByRole('heading', {name, exact:true})});
        const text = await row.innerText();
        assert.match(text, pricing);
        assert.match(text, features);
        if (name === 'Team inbox') {
            assert.match(text, /1,024 MB per inbox/);
            assert.doesNotMatch(text, /15 GB storage/);
        }
        if (name === 'Mail essentials') assert.match(text, /10 GB storage/);
        if (name === 'Standard domain') assert.doesNotMatch(text, /GB storage|email accounts/);
        const edit = row.locator('.staff-plan-editor > summary');
        assert.ok(await edit.isVisible());
        // Read the layout box in the document. Firefox's protocol can round a
        // 44px target down when subtracting fractional page coordinates.
        assert.ok(await edit.evaluate(el => {
            const box = el.getBoundingClientRect();
            return box.width >= 44 && box.height >= 44;
        }), name + ' edit target must be at least 44 × 44 CSS pixels');
    }
    await fits(page);
    await capture(page, 'plans-' + width);
    if (width === 1440) {
        await page.getByRole('radio', {name: 'Dark', exact: true}).check();
        await capture(page, 'plans-dark-1440');
    }
    if (width === 320 || width === 768) {
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await fits(page);
        await keyboard(list.locator('.staff-plan-editor > summary').first());
        await fits(page);
        await keyboard(page.getByRole('link', {name:'Add product', exact:true}));
        await fits(page);
    }
    assert.ok(responses.every(r => r.method === 'GET'));
});

test('plan filters use saved values, preserve open drafts and reach the shared removal confirmation', async t => {
    const {page, fixture, responses} = await environment(t, 390);
    const before = (await fixture({control:'plan-directory'})).state;
    await page.goto(origin + '/admin/products');
    const list = page.getByRole('list', {name:'Existing plans'});
    const query = page.getByRole('searchbox', {name:'Find a plan'});
    const service = page.getByLabel('Service', {exact:true});
    const billing = page.getByLabel('Billing', {exact:true});
    const clear = page.getByRole('button', {name:'Clear filters'});
    await service.selectOption('email_service');
    assert.equal(await list.getByRole('listitem').count(), 2);
    await billing.selectOption('inbox');
    await query.fill('CAFE team');
    assert.match(await list.innerText(), /Team inbox/);
    assert.equal(await list.getByRole('listitem').count(), 1);
    await query.fill('<script>');
    assert.ok(await page.getByRole('heading', {name:'No matching plans'}).isVisible());
    await keyboard(clear);
    assert.ok(await query.evaluate(el => el === document.activeElement));
    await query.fill('#1');
    assert.equal(await list.getByRole('listitem').count(), 1, '#1 must not match #10');
    await keyboard(list.locator('.staff-plan-editor > summary:visible'));
    const name = list.getByRole('textbox', {name:'Plan name', exact:true});
    await name.fill('Unsaved revision');
    await query.fill('Unsaved revision');
    assert.ok(await page.getByText(/Filters are hiding an open editor/).isVisible());
    await query.fill('Professional');
    await keyboard(list.locator('.staff-plan-editor > summary:visible'));
    await keyboard(list.getByRole('link', {name:'Remove Studio hosting from sale'}));
    const remove = list.locator('form[action="/admin/products/1/remove-from-sale"]');
    await remove.waitFor({state:'visible'});
    assert.equal(await list.getByRole('listitem').count(), before.plans.length);
    assert.equal(await list.locator('form[action="/admin/products/1/edit"] [name=plan_name]').inputValue(), 'Unsaved revision');
    assert.equal(await remove.getByRole('checkbox').isChecked(), false);
    await keyboard(remove.getByRole('button', {name:'Remove from sale'}));
    assert.ok(responses.every(r => r.method === 'GET'));
    assert.deepEqual((await fixture({})).state, before);
    await fits(page);
});

for (const javascript of [false, true]) test(`native service selection keeps draft values and isolated rates, scripts ${javascript}`, async t => {
    const {page, fixture, responses} = await environment(t, 320, javascript);
    const before = (await fixture({actor:3})).state;
    await page.goto(origin + '/admin/products');
    assert.equal(await page.locator('.staff-plan-editor, #hosting-free-signup, a[href="/admin/trial-offers"]').count(), 0);
    await keyboard(page.getByRole('link', {name:'Add product', exact:true}));
    const hosting = page.getByRole('radio', {name:/Website hosting/});
    const email = page.getByRole('radio', {name:/Business email/});
    const domain = page.getByRole('radio', {name:/Domain service/});
    await page.waitForURL(origin + '/admin/products#add-product');
    await hosting.waitFor({state:'visible'});
    // The enhancement focuses the heading on hashchange. Let it finish
    // before sending a key intended for the native radio group.
    if (javascript) await page.waitForFunction(() => document.activeElement?.id === 'add-product');
    await hosting.press('ArrowRight');
    assert.ok(await email.isChecked());
    const form = page.getByRole('form', {name:'Create Business email plan'});
    const reference = form.getByLabel('Catalog reference (GB)', {exact: true});
    assert.equal(await reference.inputValue(), '10');
    assert.match(await page.locator('#' + await reference.getAttribute('aria-describedby')).innerText(), /1,024 MB per inbox/);
    await reference.fill('26');
    await form.getByLabel('Product name').fill('Studio mail');
    await form.getByLabel('Plan name').fill('Dedicated inbox');
    await form.getByLabel('Price per inbox per month (USD)').fill('1e2');
    await form.getByLabel('Maximum inboxes per order').fill('17');
    await email.press('ArrowRight');
    assert.ok(await domain.isChecked());
    assert.equal(await page.getByLabel('Annual domain rate (USD)').inputValue(), '');
    await domain.press('ArrowLeft');
    const submit = form.getByRole('button', {name:'Create business email plan'});
    await Promise.all([page.waitForResponse(r => r.request().method() === 'POST' && r.status() === 422), keyboard(submit)]);
    await page.getByText('Your entered product is not confirmed saved.', {exact:true}).waitFor();
    await focusedRecovery(page);
    assert.ok(await email.isChecked());
    assert.equal(await form.getByLabel('Price per inbox per month (USD)').inputValue(), '1e2');
    assert.equal(await form.getByLabel('Maximum inboxes per order').inputValue(), '17');
    assert.equal(await reference.inputValue(), '26');
    assert.deepEqual(responses.at(-1).state, before);
    await form.getByLabel('Price per inbox per month (USD)').fill('3.25');
    await Promise.all([page.waitForResponse(r => r.request().method() === 'POST' && r.status() === 200), keyboard(submit)]);
    await page.getByRole('heading', {name:'Dedicated inbox'}).waitFor();
    const saved = (await fixture({})).state.plans.at(-1);
    assert.equal(saved.billing_model, 'email_per_inbox_month');
    assert.equal(saved.billing_unit_amount, '3.25');
    assert.equal(saved.email_accounts, 17);
    assert.equal(saved.storage_gb, 26);
    const row = page.getByRole('listitem').filter({has: page.getByRole('heading', {name:'Dedicated inbox'})});
    assert.match(await row.innerText(), /1,024 MB per inbox/);
    assert.doesNotMatch(await row.innerText(), /26 GB storage/);
    assert.equal(saved.price_monthly, '0.00');
    assert.equal(await page.locator('.staff-plan-tools').isVisible(), javascript);
    await fits(page);
    await keyboard(page.getByRole('link', {name:'Add product', exact:true}));
    await domain.check();
    const annual = page.getByRole('form', {name:'Create Domain service plan'});
    await annual.getByLabel('Product name').fill('Domains');
    await annual.getByLabel('Plan name').fill('Catalog domain');
    await annual.getByLabel('Annual domain rate (USD)').fill('21.00');
    await keyboard(annual.getByRole('button', {name:'Create domain service plan'}));
    await page.getByRole('heading', {name:'Catalog domain'}).waitFor();
    const savedDomain = (await fixture({})).state.plans.at(-1);
    assert.equal(savedDomain.billing_model, 'domain_annual');
    assert.equal(savedDomain.billing_unit_amount, '21.00');
    assert.equal(savedDomain.email_accounts, 0);
    assert.equal(responses.filter(r => r.method === 'POST').length, 3);
});

test('a stale plan reopens with a copyable draft and no submit action', async t => {
    const {page, fixture, responses} = await environment(t, 768);
    const before = (await fixture({control:'plan-directory', fault:'stale'})).state;
    await page.goto(origin + '/admin/products#edit-product-11');
    const edit = page.locator('form[action="/admin/products/11/edit"]');
    await edit.getByLabel('Price per inbox per month (USD)').fill('6.25');
    await Promise.all([page.waitForResponse(r => r.status() === 409), keyboard(edit.getByRole('button', {name:'Save changes'}))]);
    await page.getByText('Your edits are not confirmed saved.', {exact:true}).waitFor();
    await focusedRecovery(page);
    const retained = page.getByRole('group', {name:'Retained product edit'});
    assert.equal(await retained.getByLabel('Price per inbox per month (USD)').inputValue(), '6.25');
    assert.equal(await retained.locator('button[type="submit"]').count(), 0);
    assert.equal(await edit.count(), 0);
    assert.equal(responses.filter(r => r.method === 'POST').length, 1);
    assert.deepEqual((await fixture({})).state, before);
    await fits(page);
});
