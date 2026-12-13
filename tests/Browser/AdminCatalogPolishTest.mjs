import {test,before,after} from 'node:test';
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
async function environment(t,width=390,javascript=true){
    const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./admin-catalog-fixture.php',import.meta.url))]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='',pending=Promise.resolve();child.stderr.on('data',b=>stderr+=b);const completed=once(child,'exit');
    const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=next.catch(()=>{});return next;};
    const context=await browser.newContext({viewport:{width,height:1000},javaScriptEnabled:javascript,colorScheme:width===390?'dark':'light'});
    const responses=[];
    t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await completed)[0],0,stderr);assert.equal(stderr,'');});
    // Surface fixture bootstrap errors before Chromium starts waiting for a document.
    assert.ok((await fixture({})).state, 'Catalog fixture did not return its startup state.');
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({body:bootstrap,contentType:'text/css'});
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
        await page.locator('[data-site-appearance]').selectOption('dark');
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
    const preview = entries.getByRole('link', {name:'Preview ' + chosen.name + ' (opens in a new tab)', exact:true});
    const [popup] = await Promise.all([page.waitForEvent('popup'), keyboard(preview)]);
    await popup.waitForLoadState();
    assert.equal(popup.url(), origin + '/templates/' + chosen.id + '/preview');
    assert.equal(responses.at(-1).status, 200);
    assert.equal(await popup.evaluate(() => window.opener === null), true);
    assert.equal(await draft.inputValue(), 'My unsaved template');
    assert.deepEqual((await fixture({})).state, initial);
    assert.ok(responses.every(r => r.method === 'GET'));
});

test('the native template library shows every saved record and preview without scripts', async t => {
    const {page, fixture} = await environment(t, 320, false);
    await fixture({control:'starter-library'});
    const initial = (await fixture({control:'library-edge-cases'})).state;
    await page.goto(origin + '/admin/templates');
    assert.equal(await page.locator('.staff-template-tools').isVisible(), false);
    assert.equal(await page.locator('.staff-template:visible').count(), initial.templates.length);
    assert.equal(await page.locator('.staff-template a:visible').count(), initial.templates.length - 1);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await fits(page);
});
