import {test, before, after} from 'node:test';
import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL, fileURLToPath} from 'node:url';

const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS);
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const productCss=readFileSync(new URL('../../public/assets/panel-product.css',import.meta.url));
const css=readFileSync(new URL('../../public/assets/app.css',import.meta.url));
const origin='https://sidebar.example.test';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{await browser?.close();});

async function environment(t,{mode='customer',width=390,javascript=true,path='/dashboard',colorScheme='light',...data}={}){
    const rendered=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./panel-sidebar-fixture.php',import.meta.url))],{encoding:'utf8',input:JSON.stringify({mode,path,...data})+'\n'});
    assert.equal(rendered.status,0,rendered.stderr);
    const html=JSON.parse(rendered.stdout.trim()).html;
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme});
    t.after(()=>context.close());
    await context.route('**/*',route=>{
        const url=new URL(route.request().url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No external traffic');
        if (/^\/assets\/scenes\/sitecritter-(?:builder|guide|workshop)-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        if(url.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:css});
        if(url.pathname==='/assets/panel-product.css')return route.fulfill({contentType:'text/css',body:productCss});
        if(url.pathname==='/assets/dashboard-billing.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/dashboard-billing.css',import.meta.url))});
        if(url.pathname==='/assets/sitecritter-guide-mascot.webp')return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public/assets/sitecritter-guide-mascot.webp',import.meta.url))});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        assert.equal(route.request().method(),'GET','No form submissions');
        assert.equal(url.pathname,path);
        let body=html;
        if(data.invoiceFilterJourney){
            const rendered=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./panel-sidebar-fixture.php',import.meta.url))],{encoding:'utf8',input:JSON.stringify({mode,path:url.pathname+url.search,...data})+'\n'});
            assert.equal(rendered.status,0,rendered.stderr);body=JSON.parse(rendered.stdout.trim()).html;
        }
        return route.fulfill({contentType:'text/html',body});
    });
    const page=await context.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));
    t.after(()=>assert.deepEqual(errors,[]));
    await page.goto(origin+path);await page.waitForLoadState('networkidle');
    return {page,context,menu:page.locator('[data-panel-menu]'),navigation:page.getByRole('navigation',{name:'Main navigation',exact:true})};
}

const links={
    owner:['/admin','/admin/customers','/admin/services','/admin/support','/admin/products','/admin/templates','/admin/staff','/admin/jobs','/admin/audit','/admin/platform-settings'],
    staff:['/admin/customers','/admin/services','/admin/support'],
    customer:['/dashboard','/catalog','/account'],
    preview:['/dashboard','/catalog','/account'],
    support:['/dashboard'],
};
async function widthCheck(page){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No horizontal overflow');}
async function openPanelMenu(menu){
    if(!await menu.evaluate(el=>el.open))await menu.locator('summary').press('Enter');
    assert.equal(await menu.evaluate(el=>el.open),true,'Open the native Menu before using its controls');
}
async function chooseAppearance(page,menu,theme){
    const wasOpen=await menu.evaluate(el=>el.open);
    await openPanelMenu(menu);
    const choice=page.getByRole('radiogroup',{name:'Appearance'}).locator('input[value="'+theme+'"]');
    await choice.press('Space');
    assert.ok(await choice.isChecked());
    if(!wasOpen)await menu.locator('summary').press('Enter');
}

for(const mode of Object.keys(links))for(const width of [390,1440]){
    test(`${mode} keeps its permitted navigation and session action at ${width}px`,async t=>{
        const {page,menu,navigation}=await environment(t,{mode,width});
        const desktop=width>=1024;
        assert.equal(await menu.evaluate(el=>el.open),desktop);
        const summary=menu.locator('summary');
        assert.equal(await summary.isVisible(),!desktop);
        assert.equal(await page.getByLabel('Appearance',{exact:true}).isVisible(),desktop);
        if(!desktop){
            assert.equal(await menu.locator('.navbar-nav a').first().isVisible(),false);
            assert.equal(await page.getByRole('button',{name:mode==='support'?'End support session':'Sign out',exact:true}).isVisible(),false,'Session controls stay inside the closed mobile Menu');
            await summary.focus();assert.equal(await summary.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
            await summary.press('Enter');assert.equal(await menu.evaluate(el=>el.open),true);
        }
        assert.equal(await page.getByLabel('Appearance',{exact:true}).isVisible(),true);
        assert.deepEqual(await menu.locator('.navbar-nav a').evaluateAll(nodes=>nodes.map(el=>el.getAttribute('href'))),links[mode]);
        assert.equal(await menu.locator('nav[aria-label="Customer management"]').count(),['customer','preview'].includes(mode)?1:0);
        assert.equal(await menu.getByRole('link', {name: 'Saved pages', exact: true}).count(), mode === 'customer' ? 1 : 0);
        if (mode === 'preview') assert.equal(await menu.getByRole('link', {name: 'Websites'}).getAttribute('href'), '/dashboard#websites');
        assert.ok((await menu.locator('.navbar-nav a').evaluateAll(nodes=>nodes.map(el=>el.getBoundingClientRect().height))).every(n=>n>=44));
        const form=navigation.locator('form');
        assert.equal(await form.getAttribute('method'),'post');assert.equal(await form.getAttribute('action'),mode==='support'?'/admin/customer-support/end':'/logout');
        assert.equal(await form.locator('[name="_csrf"]').inputValue(),'synthetic-sidebar-token');
        assert.equal(await page.getByRole('button',{name:mode==='support'?'End support session':'Sign out',exact:true}).isVisible(),true);
        if(desktop){
            const rail=await navigation.boundingBox(),main=await page.getByRole('main').boundingBox();assert.ok(main.x>=rail.x+rail.width-1);
            const brand=await navigation.locator('.site-brand').boundingBox(),first=await menu.locator('.navbar-nav a').first().boundingBox(),action=await form.locator('button').boundingBox();
            assert.ok(Math.abs(brand.x-first.x)<=1&&Math.abs(first.x-action.x)<=1,'Brand, destinations and session action share one alignment');
        }else{
            await menu.locator('.navbar-nav a').first().focus();await page.keyboard.press('Escape');
            assert.equal(await menu.evaluate(el=>el.open),false);assert.equal(await summary.evaluate(el=>el===document.activeElement),true);
            await page.keyboard.press('Tab');
            assert.equal(await menu.evaluate(el=>el.contains(document.activeElement)),false,'Closed Menu controls are removed from the tab order');
            assert.equal(await page.getByLabel('Appearance',{exact:true}).isVisible(),false);
            await summary.focus();await openPanelMenu(menu);
            const appearance=page.getByRole('radiogroup',{name:'Appearance'}).locator('input:checked');
            for(let i=0;i<30&&!await appearance.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
            assert.equal(await appearance.evaluate(el=>el===document.activeElement),true,'Appearance remains keyboard reachable inside the reopened Menu');
        }
        await widthCheck(page);
        if(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR,`${mode}-${width}.png`)});
    });
}

for(const width of [390,1440]){
    test(`guests retain the public header without a sidebar at ${width}px`,async t=>{
        const {page,menu}=await environment(t,{mode:'guest',width,path:'/login'});
        assert.equal(await menu.count(),0);assert.equal(await page.locator('.site-panel-shell').count(),0);
        assert.equal(await page.getByRole('link',{name:'Sign in',exact:true}).isVisible(),true);
        assert.equal(await page.getByRole('link',{name:'Create account',exact:true}).isVisible(),true);await widthCheck(page);
    });
    test(`native disclosure and session controls work without JavaScript at ${width}px`,async t=>{
        const {page,menu}=await environment(t,{width,javascript:false});
        assert.equal(await menu.evaluate(el=>el.open),false,'Menu starts compact without depending on JavaScript');
        assert.equal(await menu.getByRole('link',{name:'Dashboard',exact:true}).isVisible(),false);
        await menu.locator('summary').press('Enter');
        assert.equal(await menu.evaluate(el=>el.open),true);
        assert.equal(await menu.getByRole('link',{name:'Dashboard',exact:true}).isVisible(),true);
        assert.equal(await page.getByLabel('Appearance',{exact:true}).isVisible(),false);
        if(width===390){
            await menu.locator('summary').press('Enter');assert.equal(await menu.evaluate(el=>el.open),false);
            await page.setViewportSize({width:1440,height:950});
            assert.equal(await menu.locator('summary').isVisible(),true,'Closed native menu retains a way to reopen after resize');
            await menu.locator('summary').press('Enter');assert.equal(await menu.getByRole('link',{name:'Dashboard',exact:true}).isVisible(),true);
        }
        assert.equal(await page.getByRole('button',{name:'Sign out',exact:true}).isVisible(),true);await widthCheck(page);
    });
}

test('responsive disclosure opens on desktop and returns keyboard focus on phones',async t=>{
    const {page,menu}=await environment(t);
    await menu.locator('summary').press('Space');assert.equal(await menu.evaluate(el=>el.open),true);
    await page.setViewportSize({width:1440,height:950});await page.waitForFunction(()=>document.querySelector('[data-panel-menu]').open);
    assert.equal(await menu.locator('summary').isVisible(),false);
    await page.setViewportSize({width:390,height:950});await page.waitForFunction(()=>!document.querySelector('[data-panel-menu]').open);
    await menu.locator('summary').press('Enter');await menu.locator('a').first().focus();await page.keyboard.press('Escape');
    assert.equal(await menu.locator('summary').evaluate(el=>el===document.activeElement),true);
});

for(const width of [390,1440])for(const mode of ['owner','support']){
    test(`${mode} wraps large text and preserves system colors at ${width}px`,async t=>{
        const {page,navigation,menu}=await environment(t,{mode,width,name:'Long synthetic account '.repeat(6),brand:'A long synthetic platform name'});
        await page.locator('html').evaluate(el=>el.style.fontSize='200%');await page.emulateMedia({forcedColors:'active'});
        await openPanelMenu(menu);
        const action=page.getByRole('button',{name:mode==='support'?'End support session':'Sign out',exact:true});
        await navigation.locator('.site-brand').focus();
        for(let i=0;i<20&&!await action.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
        assert.equal(await action.evaluate(el=>el===document.activeElement),true,'Session action remains keyboard reachable');
        await page.waitForFunction(()=>{const el=document.activeElement,rect=el.getBoundingClientRect();return rect.top>=0&&rect.bottom<=innerHeight;});
        const rect=await action.boundingBox();assert.ok(rect.y>=0&&rect.y+rect.height<=950,JSON.stringify(rect));
        assert.equal(await navigation.evaluate(el=>getComputedStyle(el).scrollbarColor),'auto');await widthCheck(page);
        if(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR,`${mode}-${width}-large-forced.png`)});
    });
}

for(const mode of ['customer','owner','staff','support'])test(`${mode} keeps the brand readable and Menu operable at 320px with 200% text`,async t=>{
    const {page,menu,navigation}=await environment(t,{mode,width:320});
    await page.locator('html').evaluate(el=>{el.style.fontSize='200%';});
    const brand=navigation.locator('.site-brand > span:last-child');
    assert.equal(await brand.evaluate(el=>{const range=document.createRange();range.selectNodeContents(el);return range.getClientRects().length;}),1,'SiteCritter remains one readable word');
    const breadcrumb=page.getByRole('navigation',{name:'Breadcrumbs'});
    assert.equal(await breadcrumb.getByRole('link').isVisible(),true,'A direct route back remains visible');
    assert.equal(await breadcrumb.locator('span:visible').count(),0,'The page heading supplies the current title at this width');
    if(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR,`${mode}-320-large-closed.png`)});
    await widthCheck(page);
    await menu.locator('summary').press('Enter');
    assert.equal(await menu.evaluate(el=>el.open),true);
    assert.equal(await menu.locator('.navbar-nav a').first().isVisible(),true);
    const choices = menu.getByRole('radio');
    assert.equal(await choices.count(), 3);
    for (const choice of await choices.all()) {
        const box = await choice.boundingBox();
        assert.ok(box.width >= 44 && box.height >= 44, 'Each appearance icon keeps its touch target');
    }
    const clipped = await menu.locator('.nav-link, .site-nav-heading, button, input').evaluateAll(items => items.filter(item => {
        const rect = item.getBoundingClientRect();
        const parent = item.closest('.site-sidebar-links').getBoundingClientRect();
        return rect.width && (rect.left < parent.left - 1 || rect.right > parent.right + 1 || item.scrollWidth > item.clientWidth + 1);
    }).map(item => item.textContent.trim() || item.getAttribute('aria-label')));
    assert.deepEqual(clipped, [], 'The open menu keeps links, appearance and session actions inside its content area');
    await widthCheck(page);
    if(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR,`${mode}-320-large.png`)});
});

for(const [mode,path,label]of [['owner','/admin/products/42','Products'],['staff','/admin/customers/12','Customers'],['customer','/account','Account']]){
    test(`${mode} marks the current navigation destination`,async t=>{
        const {page,menu}=await environment(t,{mode,path,width:1440});
        assert.equal(await menu.locator('[aria-current="page"]').count(),1);
        assert.equal(await menu.getByRole('link',{name:label,exact:true}).getAttribute('aria-current'),'page');
        await page.getByRole('link',{name:'Skip to main content',exact:true}).focus();await page.keyboard.press('Enter');
        assert.equal(await page.getByRole('main').evaluate(el=>el===document.activeElement),true);
    });
}

for(const surface of ['dashboard','catalog'])for(const width of [390,1440])for(const theme of ['light','dark'])for(const javascript of [true,false]){
    test(`${surface} palette and focus survive the sidebar at ${width}px in ${theme} with JavaScript ${javascript}`,async t=>{
        const {page,menu}=await environment(t,{surface,width,javascript,path:surface==='dashboard'?'/dashboard':'/catalog',colorScheme:javascript?(theme==='dark'?'light':'dark'):theme});
        if(javascript)await chooseAppearance(page,menu,theme);
        const palette=await page.locator('body').evaluate(el=>{
            const css=getComputedStyle(el);
            return {background:css.backgroundColor,scheme:css.colorScheme,variables:['canvas','surface','ink','muted','edge','action','action-hover','on-action','next','scroll-thumb'].map(name=>css.getPropertyValue('--dash-'+name).trim())};
        });
        assert.ok(palette.variables.every(Boolean),'Every customer palette token remains defined in the real shell');
        const dark=theme==='dark';
        assert.equal(palette.background,dark?'rgb(24, 23, 26)':'rgb(247, 247, 248)');assert.equal(palette.scheme,theme);
        const card=await page.getByRole('main').locator('.card:not(.site-dashboard-next)').first().evaluate(el=>({background:getComputedStyle(el).backgroundColor,border:getComputedStyle(el).borderTopColor}));
        assert.deepEqual(card,{background:dark?'rgb(36, 34, 39)':'rgb(255, 255, 255)',border:dark?'rgb(101, 92, 104)':'rgb(216, 211, 218)'});
        if(surface==='dashboard'){
            const focus=await page.locator('.site-dashboard-focus').evaluate(el=>({background:getComputedStyle(el).backgroundColor,accent:getComputedStyle(el).borderLeftColor}));
            assert.deepEqual(focus,{background:dark?'rgb(36, 34, 39)':'rgb(255, 255, 255)',accent:dark?'rgb(255, 155, 168)':'rgb(180, 35, 50)'});
        }
        const accent=dark?'rgb(255, 155, 168)':'rgb(180, 35, 50)';
        await page.waitForFunction(color=>getComputedStyle(document.querySelector('main .btn-primary')).backgroundColor===color,accent);
        const action=page.getByRole('main').locator('.btn-primary').first();await action.focus();
        const button=await action.evaluate(el=>{
            const c=getComputedStyle(el),rgb=s=>s.match(/[\d.]+/g).slice(0,3).map(Number);
            const luminance=values=>values.map(v=>{const s=v/255;return s<=.04045?s/12.92:((s+.055)/1.055)**2.4;}).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
            const ink=luminance(rgb(c.color)),paper=luminance(rgb(c.backgroundColor));
            return {background:c.backgroundColor,outline:c.outlineColor,style:c.outlineStyle,contrast:(Math.max(ink,paper)+.05)/(Math.min(ink,paper)+.05)};
        });
        assert.equal(button.background,accent);assert.equal(button.outline,accent);assert.equal(button.style,'solid');assert.ok(button.contrast>=4.5);
        await widthCheck(page);
        if(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR,`${surface}-${width}-${theme}-${javascript?'js':'native'}.png`)});
    });
}

test('staff pages retain their own canvas without customer palette tokens',async t=>{
    const {page}=await environment(t,{mode:'staff',width:1440,path:'/admin/customers'});
    assert.equal(await page.locator('body').evaluate(el=>getComputedStyle(el).getPropertyValue('--dash-action').trim()),'');
});

for(const width of [390,1280])test(`dashboard payment-needed invoices precede history without JavaScript at ${width}px`,async t=>{
    const {page}=await environment(t,{surface:'dashboard',width,javascript:false,invoiceFixture:true});
    const payment=page.getByRole('region',{name:'Needs payment',exact:true});
    const history=page.getByRole('region',{name:'Invoice history',exact:true});
    assert.deepEqual(await payment.locator('[id^="invoice-"]').evaluateAll(rows=>rows.map(row=>row.id)),['invoice-5','invoice-3']);
    assert.deepEqual(await history.locator('[id^="invoice-"]').evaluateAll(rows=>rows.map(row=>row.id)),['invoice-6','invoice-4']);
    assert.equal(await payment.getByRole('button',{name:'Pay with Stripe',exact:true}).count(),2);
    assert.deepEqual(await payment.locator('input[name="invoice_review"]').evaluateAll(inputs=>inputs.map(input=>input.value)),['5:USD:1900','3:USD:1900']);
    assert.equal(await history.getByRole('button',{name:'Pay with Stripe',exact:true}).count(),0);
    await page.getByRole('navigation',{name:'Dashboard shortcuts'}).getByRole('link',{name:'Invoices',exact:true}).press('Enter');
    await page.waitForURL(origin+'/dashboard#invoices');
    await page.goto(origin+'/dashboard#invoice-4');
    assert.equal(await page.locator(':target').getAttribute('id'),'invoice-4');
    assert.match(await page.locator(':target').textContent(),/Payment waived/);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for(const [width,colorScheme] of [[390,'dark'],[1280,'light']])test('dashboard invoice filters retain saved statuses without submitting payment at '+width+'px',async t=>{
    const {page}=await environment(t,{surface:'dashboard',width,colorScheme,javascript:false,invoiceFixture:true,invoiceFilterJourney:true});
    const filter=page.getByRole('form',{name:'Filter invoices',exact:true});
    const type=filter.getByLabel('Invoice status',{exact:true});
    await type.selectOption('needs_payment');
    const apply=filter.getByRole('button',{name:'Filter invoices',exact:true});
    await page.keyboard.press('Tab');await apply.focus();
    assert.equal(await apply.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
    assert.ok((await apply.boundingBox()).height>=44);
    await apply.press('Enter');await page.waitForURL(url=>url.pathname==='/dashboard'&&url.searchParams.get('invoice_status')==='needs_payment'&&url.hash==='#invoices');
    const rows=()=>page.locator('[id^="invoice-"]').filter({has:page.getByText(/^Invoice #/)});
    assert.deepEqual(await rows().evaluateAll(items=>items.map(el=>el.id)),['invoice-5','invoice-3']);
    assert.equal(await page.getByRole('button',{name:'Pay with Stripe',exact:true}).count(),2);
    await type.selectOption('paid');await apply.press('Enter');
    await page.waitForURL(url=>url.pathname==='/dashboard'&&url.searchParams.get('invoice_status')==='paid'&&url.hash==='#invoices');
    assert.deepEqual(await rows().evaluateAll(items=>items.map(el=>el.id)),['invoice-6']);
    assert.equal(await page.getByRole('button',{name:'Pay with Stripe',exact:true}).count(),0);
    await type.selectOption('waived');await apply.press('Enter');
    await page.waitForURL(url=>url.pathname==='/dashboard'&&url.searchParams.get('invoice_status')==='waived'&&url.hash==='#invoices');
    assert.deepEqual(await rows().evaluateAll(items=>items.map(el=>el.id)),['invoice-4']);
    await page.getByText('No payment was collected for this invoice.',{exact:false}).waitFor();
    await filter.getByRole('link',{name:'Show all invoices',exact:true}).press('Enter');
    await page.waitForURL(origin+'/dashboard#invoices');
    assert.equal(await rows().count(),4);
    await page.goto(origin+'/dashboard?invoice_status[]=paid#invoices');
    await page.getByRole('alert').filter({hasText:'Showing all invoices'}).waitFor();
    assert.equal(await rows().count(),4);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('invoice search by exact number or billed service combines with status on a phone without JavaScript',async t=>{
    const {page}=await environment(t,{surface:'dashboard',width:390,colorScheme:'dark',javascript:false,invoiceFixture:true,invoiceFilterJourney:true});
    const form=page.getByRole('form',{name:'Filter invoices',exact:true});
    const search=form.getByRole('searchbox',{name:'Find by invoice number or billed service',exact:true});
    const type=form.getByLabel('Invoice status',{exact:true});
    const apply=form.getByRole('button',{name:'Filter invoices',exact:true});
    await search.fill('workshop');
    await type.selectOption('paid');
    await apply.press('Enter');
    await page.waitForURL(url=>url.searchParams.get('invoice_search')==='workshop'&&url.searchParams.get('invoice_status')==='paid');
    assert.equal(await page.locator('#invoice-6').count(),1);
    assert.equal(await page.locator('#invoice-5').count(),0);
    assert.equal(await page.getByRole('button',{name:'Pay with Stripe',exact:true}).count(),0);
    await page.getByText('Showing 1 of 4 saved invoices.',{exact:true}).waitFor();
    await search.fill('#3');
    await type.selectOption('needs_payment');
    await apply.press('Enter');
    await page.waitForURL(url=>url.searchParams.get('invoice_search')==='#3');
    assert.equal(await page.locator('#invoice-3').count(),1);
    assert.equal(await page.getByRole('button',{name:'Pay with Stripe',exact:true}).count(),1);
    const showAll=form.getByRole('link',{name:'Show all invoices',exact:true});
    assert.equal(await showAll.getAttribute('href'),'/dashboard#invoices');
    // Exercise the native link; later appearance and asset loads are unrelated.
    await Promise.all([
        page.waitForURL(url=>url.href===origin+'/dashboard#invoices',{waitUntil:'commit'}),
        showAll.evaluate(anchor=>anchor.click()),
    ]);
    await page.locator('#invoice-5').waitFor({state:'attached'});
    assert.equal(await page.locator('.site-dashboard-record[id^="invoice-"]').count(),4);
    await widthCheck(page);
});

test('invoice due dates retain search and status without JavaScript or payment actions',async t=>{
    const {page}=await environment(t,{surface:'dashboard',width:390,colorScheme:'dark',javascript:false,invoiceFixture:true,invoiceFilterJourney:true});
    await page.goto(origin+'/dashboard?service_search=tools&invoice_search=workshop&invoice_status=paid#invoices');
    const form=page.getByRole('form',{name:'Filter invoices',exact:true});
    await form.getByText('Filter by due date',{exact:true}).press('Enter');
    await form.getByLabel('Due from',{exact:true}).fill('2026-04-24');
    await form.getByLabel('Due through',{exact:true}).fill('2026-04-24');
    await form.getByRole('button',{name:'Filter invoices',exact:true}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('invoice_due_through')==='2026-04-24'&&url.hash==='#invoices');
    await page.locator('#invoice-6').waitFor();
    assert.equal(await page.locator('.site-dashboard-record[id^="invoice-"]').count(),1);
    assert.equal(await page.getByRole('button',{name:'Pay with Stripe',exact:true}).count(),0);
    await widthCheck(page);
    await form.getByLabel('Due through',{exact:true}).fill('2026-04-23');
    await form.getByRole('button',{name:'Filter invoices',exact:true}).press('Enter');
    await page.getByRole('alert').filter({hasText:'No due-date filter was applied'}).waitFor();
    assert.equal(await page.locator('#invoice-6').count(),1);
    await page.goto(origin+'/dashboard?service_search=tools&invoice_search=workshop&invoice_status=paid&invoice_due_from=2026-04-25#invoices');
    await page.getByText('No invoices match this filter.',{exact:true}).waitFor();
    const clearDates=form.getByRole('link',{name:'Clear due dates',exact:true});
    const resetHref=await clearDates.getAttribute('href');
    assert.ok(resetHref);
    const expectedReset=new URL(resetHref,origin);
    assert.equal(expectedReset.pathname,'/dashboard');
    assert.equal(expectedReset.hash,'#invoices');
    assert.equal(expectedReset.searchParams.has('invoice_due_from'),false);
    assert.equal(expectedReset.searchParams.has('invoice_due_through'),false);
    // This is a cross-document reset. Keep the native anchor and assert the
    // destination and rendered filter, without waiting on unrelated resources.
    await Promise.all([
        page.waitForURL(url=>url.href===expectedReset.href,{waitUntil:'commit'}),
        clearDates.evaluate(anchor=>anchor.click()),
    ]);
    await page.locator('#invoice-6').waitFor({state:'attached'});
    const query=new URL(page.url()).searchParams;
    assert.equal(query.get('service_search'),'tools');
    assert.equal(query.get('invoice_search'),'workshop');
    assert.equal(query.get('invoice_status'),'paid');
    assert.equal(await page.locator('#invoice-6').count(),1);
});

test('service-scoped invoice history keeps the exact service through native filters',async t=>{
    const {page}=await environment(t,{surface:'dashboard',width:390,colorScheme:'dark',javascript:false,invoiceFixture:true,invoiceFilterJourney:true});
    await page.goto(origin+'/dashboard?invoice_service=11&invoice_search=workshop#invoices');
    const form=page.getByRole('form',{name:'Filter invoices',exact:true});
    await page.locator('#invoice-6').waitFor();
    await page.waitForFunction(()=>document.activeElement?.id==='invoices');
    assert.equal(await page.locator('#invoice-5').count(),0);
    await form.getByLabel('Invoice status',{exact:true}).selectOption('paid');
    await Promise.all([
        page.waitForURL(url=>url.origin===origin&&url.pathname==='/dashboard'&&url.hash==='#invoices'
            &&url.searchParams.get('invoice_status')==='paid'&&url.searchParams.get('invoice_service')==='11'
            &&url.searchParams.get('invoice_search')==='workshop',{waitUntil:'load'}),
        form.getByRole('button',{name:'Filter invoices',exact:true}).press('Enter'),
    ]);
    await page.locator('#invoice-6').waitFor({state:'attached'});
    assert.equal(await page.locator('#invoice-5').count(),0);
    // After native GET submission Chromium can restore control focus rather than
    // focus the heading. Verify the exact fragment above and use a real key on the
    // newly loaded control; do not gate activation on the heading owning focus.
    const clearService=form.getByRole('link',{name:'Clear service filter',exact:true});
    await clearService.waitFor();
    const scopedReset=await clearService.getAttribute('href');
    assert.ok(scopedReset);
    const expectedReset=new URL(scopedReset,origin);
    assert.equal(expectedReset.pathname,'/dashboard');
    assert.equal(expectedReset.hash,'#invoices');
    assert.equal(expectedReset.searchParams.has('invoice_service'),false);
    await Promise.all([
        page.waitForURL(url=>url.href===expectedReset.href,{waitUntil:'domcontentloaded'}),
        clearService.press('Enter'),
    ]);
    await clearService.waitFor({state:'hidden'});
    await page.locator('#invoice-6').waitFor({state:'attached'});
    assert.equal(new URL(page.url()).searchParams.get('invoice_search'),'workshop');
    assert.equal(new URL(page.url()).searchParams.get('invoice_status'),'paid');
    await widthCheck(page);
});

for(const [width,javascript] of [[390,false],[390,true],[1440,true]]){
    test(`a customer without services can open billing directly from the sidebar at ${width}px with JavaScript ${javascript}`,async t=>{
        const {page,menu}=await environment(t,{mode:'customer',surface:'dashboard',width,javascript});
        await openPanelMenu(menu);
        const management=menu.getByRole('navigation',{name:'Customer management',exact:true});
        assert.equal(await management.getByRole('link',{name:'Websites',exact:true}).getAttribute('href'),'/websites');
        const billing=page.locator('.site-dashboard-account-records');
        assert.equal(await billing.evaluate(el=>el.open),true,'First-time billing targets are available to direct links.');
        assert.equal(await billing.getByRole('link',{name:'Explore plans',exact:true}).getAttribute('href'),'/catalog');
        assert.ok((await billing.locator('summary').boundingBox()).height>=44);
        for(const [label,fragment,emptyText] of [
            ['Subscriptions','#subscriptions','No subscriptions yet.'],
            ['Invoices','#invoices','No invoices yet.'],
        ]){
            const link=management.getByRole('link',{name:label,exact:true});
            assert.equal(await link.getAttribute('href'),'/dashboard'+fragment);
            assert.ok((await link.boundingBox()).height>=44);
            await link.press('Enter');
            await page.waitForURL(url=>url.hash===fragment);
            assert.equal(await page.getByRole('heading',{name:label,exact:true}).isVisible(),true);
            assert.equal(await page.getByText(emptyText,{exact:true}).isVisible(),true);
        }
        await widthCheck(page);
        if(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.PANEL_SIDEBAR_SCREENSHOT_DIR,`empty-billing-${width}-${javascript}.png`),fullPage:true});
    });
}

for (const mode of ['customer','preview','owner','staff']) {
    test(`tool finder mirrors only the ${mode} menu, with keyboard search and focus return`,async t=>{
        const width = mode==='customer'?320:1440;
        const {page,menu}=await environment(t,{mode,width,path:links[mode][0],colorScheme:mode==='owner'?'dark':'light'});
        const trigger=page.getByRole('button',{name:'Find a tool',exact:true});
        await trigger.press('Enter');
        const dialog=page.getByRole('dialog',{name:'Find a tool'});
        const search=dialog.getByRole('searchbox');
        const hrefs=locator=>locator.evaluateAll(nodes=>nodes.map(a=>a.getAttribute('href')));
        assert.deepEqual(await hrefs(dialog.getByRole('link')),await hrefs(menu.locator('.nav-link')));
        assert.equal(await search.evaluate(input=>input===document.activeElement),true);
        await search.fill('<not a link>');
        assert.equal(await dialog.getByRole('link').count(),0);
        assert.match(await dialog.getByRole('status').textContent(),/No matching/);
        await search.fill(mode==='staff'||mode==='owner'?'CUSTOMERS':'plans');
        const target=dialog.getByRole('link');
        assert.equal(await target.count(),1);
        await search.press('ArrowDown');
        assert.equal(await target.evaluate(a=>document.activeElement===a),true);
        await page.keyboard.press('ArrowUp');
        assert.equal(await search.evaluate(input=>input===document.activeElement),true);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state:'detached'});
        assert.equal(await trigger.evaluate(button=>button===document.activeElement),true);
        await trigger.press('Control+k');
        assert.equal(await search.inputValue(),'');
        if (width===320) await page.addStyleTag({content:'html{font-size:200%}'});
        assert.equal(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth),true);
        await widthCheck(page);
        await dialog.getByRole('button',{name:'Close tool finder'}).click();
        await dialog.waitFor({state:'detached'});
    });
}
test('tool finder stays out of support sessions and does not present a dead button without scripts',async t=>{
    for(const options of [{mode:'support'},{mode:'guest'},{mode:'customer',javascript:false}]) {
        const {page}=await environment(t,options);
        assert.equal(await page.getByRole('button',{name:'Find a tool'}).count(),0);
        await page.keyboard.press('Control+k');
        assert.equal(await page.getByRole('dialog').count(),0);
    }
});

for (const width of [320, 390, 768, 1440]) {
    test('tool finder scopes results to real website and workspace links at ' + width, async t => {
        const {page} = await environment(t, {surface: 'website', builder: true, width, path: '/services/10',
            colorScheme: width === 320 || width === 1440 ? 'dark' : 'light'});
        if (width === 320) await page.addStyleTag({content:'html{font-size:200%}'});
        const trigger = page.getByRole('button', {name: 'Find a tool'});
        const bounds = await trigger.boundingBox();
        assert.ok(bounds.width >= 44 && bounds.height >= 44);
        assert.equal((await trigger.locator('svg').boundingBox()).width, 18);
        await trigger.press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Find a tool'});
        const search = dialog.getByRole('searchbox');
        const links = dialog.getByRole('link');
        const hrefs = () => links.evaluateAll(items => items.map(a => a.getAttribute('href')));
        const all = await hrefs();
        const scope = dialog.getByRole('group', {name: 'Search in'});
        const site = scope.getByRole('button', {name: 'This website'});
        const workspace = scope.getByRole('button', {name: 'Workspace'});
        const fits = async () => {
            await widthCheck(page);
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
            assert.ok(await links.evaluateAll(items => items.every(el =>
                el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().height >= 44)));
        };
        await fits();
        // A name match in Workspace must outrank a partial match in This website.
        await search.fill('  EMAIL  ');
        assert.deepEqual(await hrefs(), ['/dashboard#email','/services/10/forms/email-settings','/services/10#business-email']);
        await search.press('ArrowDown');
        assert.equal(await links.first().evaluate(el => el === document.activeElement), true);
        await site.press('Enter');
        assert.equal(await site.getAttribute('aria-pressed'), 'true');
        assert.equal(await search.evaluate(el => el === document.activeElement), true);
        assert.deepEqual(await hrefs(), ['/services/10/forms/email-settings','/services/10#business-email']);
        for (const [query, destination] of [
            ['upload   photos', '/media'], ['publish', '/builder/releases'],
            ['edit pages', '/builder'], ['traffic', '/statistics'], ['blog posts', '/articles'],
            ['contact submissions', '/forms'], ['certificate', '#ssl'],
        ]) {
            await search.fill(query);
            assert.deepEqual(await hrefs(), ['/services/10' + destination], query);
            await fits();
        }
        await workspace.press('Enter');
        assert.equal(await links.count(), 0);
        assert.match(await dialog.getByRole('status').textContent(), /No matching/);
        await dialog.getByRole('button', {name: 'Show all tools'}).press('Enter');
        assert.deepEqual(await hrefs(), all);
        assert.equal(await search.inputValue(), '');
        assert.equal(await search.evaluate(el => el === document.activeElement), true);
        await search.fill('ssl');
        await search.press('Enter');
        await page.waitForURL(origin + '/services/10#ssl');
        await dialog.waitFor({state: 'detached'});
    });
}

for (const [width, colorScheme] of [[320, 'light'], [390, 'dark'], [1440, 'light']]) {
    test('task questions keep their search across website and account tools at ' + width, async t => {
        const {page} = await environment(t, {surface: 'website', builder: true, width, colorScheme, path: '/services/10'});
        const menu = page.getByRole('navigation', {name: 'Website navigation'});
        const icons = await menu.locator('.site-navigation-wide .site-link').evaluateAll(links => links.map(link =>
            link.querySelector('svg[aria-hidden="true"] path')?.getAttribute('d')));
        assert.ok(icons.length > 10 && icons.every(Boolean));
        assert.equal(new Set(icons).size, icons.length);
        if (width === 320) await page.addStyleTag({content: 'html { font-size: 200% }'});
        const trigger = page.getByRole('button', {name: 'Find a tool', exact: true});
        await trigger.press('Enter');
        const dialog = page.getByRole('dialog');
        const search = dialog.getByRole('searchbox');
        const scope = dialog.getByRole('group', {name: 'Search in'});
        const checkSize = async () => {
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
            assert.ok(await dialog.locator('a:visible, button:visible').evaluateAll(elements =>
                elements.every(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().height >= 44)));
            await widthCheck(page);
        };
        for (const [query, name, destination] of [
            ['How do I see who visited my website?', 'Statistics', '/statistics'],
            ['Where can I write a blog post?', 'Articles', '/articles'],
            ['How do I change my primary domain?', 'Connect domain', '#primary-domain'],
            ['How can I publish my site?', 'Publish & redirects', '/builder/releases'],
            ['Where do I add a picture?', 'Media', '/media'],
        ]) {
            await search.fill(query);
            const match = dialog.getByRole('link', {name, exact: true});
            assert.equal(await dialog.getByRole('link').count(), 1, query);
            assert.equal(await match.getAttribute('href'), '/services/10' + destination);
            assert.ok(await match.evaluate(el => document.getElementById(el.getAttribute('aria-describedby'))?.innerText.length > 8));
            await checkSize();
        }
        const query = await search.inputValue();
        const workspace = scope.getByRole('button', {name: 'Workspace', exact: true});
        await workspace.press('Enter');
        assert.equal(await dialog.getByRole('link').count(), 0);
        assert.match(await dialog.getByRole('status').innerText(), /No matching tools in .*Workspace/);
        const recover = dialog.getByRole('button', {name: /Show 1 match in .*This website/});
        await checkSize();
        await search.press('Enter');
        assert.equal(page.url(), origin + '/services/10');
        await recover.press('Enter');
        assert.equal(await search.inputValue(), query);
        assert.ok(await search.evaluate(el => el === document.activeElement));
        assert.equal(await scope.getByRole('button', {name: 'This website'}).getAttribute('aria-pressed'), 'true');
        await search.press('ArrowDown');
        assert.ok(await dialog.getByRole('link', {name: 'Media'}).evaluate(el => el === document.activeElement));
        await page.keyboard.press('ArrowUp');
        await search.fill('How do I change my password?');
        await dialog.getByRole('button', {name: /Show 1 match in .*Workspace/}).press('Enter');
        assert.equal(await dialog.getByRole('link').getAttribute('href'), '/account');
        await search.fill('unpublished changes');
        assert.equal(await dialog.getByRole('link', {name: 'Saved pages', exact: true}).count(), 1);
        await search.fill('no such destination');
        assert.equal(await dialog.getByRole('button', {name: /match in/}).count(), 0);
        await search.press('Escape');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await trigger.evaluate(el => el === document.activeElement));
    });
}

test('search recovery cannot offer website tools omitted from this account', async t => {
    const {page} = await environment(t, {surface: 'website', path: '/services/10', builder: false});
    await page.getByRole('button', {name: 'Find a tool'}).press('Enter');
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', {name: 'Workspace', exact: true}).press('Enter');
    for (const query of ['How do I add a photo?', 'How can I publish my site?', 'Where can I write a blog post?']) {
        await dialog.getByRole('searchbox').fill(query);
        assert.equal(await dialog.getByRole('link').count(), 0, query);
        assert.equal(await dialog.getByRole('button', {name: /match in/}).count(), 0, query);
    }
});

test('tool finder aliases respect customer, staff, owner and Builder availability', async t => {
    for (const [options, queries, missing] of [
        [{mode: 'staff', path: '/admin/services'}, [['tickets','/admin/support'],['clients','/admin/customers']], ['photos','plans','team','password']],
        [{mode: 'owner', path: '/admin'}, [['pricing','/admin/products'],['queue','/admin/jobs']], ['media','password']],
        [{mode: 'customer', surface: 'website', path: '/services/10', builder: false},
            [['reset password','/account'],['receipts','/dashboard#invoices']], ['upload photos','edit pages','tickets','clients']],
    ]) {
        const {page} = await environment(t, options);
        await page.getByRole('button', {name: 'Find a tool'}).press('Enter');
        const dialog = page.getByRole('dialog');
        const search = dialog.getByRole('searchbox');
        for (const [query, href] of queries) {
            await search.fill(query);
            assert.equal(await dialog.getByRole('link').getAttribute('href'), href);
        }
        for (const query of missing) {
            await search.fill(query);
            assert.equal(await dialog.getByRole('link').count(), 0, query);
        }
    }
});

for (const [width, javascript] of [[320, false], [390, true], [1200, false]]) {
    test(`first visit keeps native setup answers and all service destinations at ${width}px`, async t => {
        const {page, menu} = await environment(t, {surface: 'dashboard', width, javascript});
        const focus = page.locator('.site-dashboard-focus');
        assert.equal(await focus.getByRole('link', {name: 'Browse plans'}).getAttribute('href'), '/catalog');
        assert.ok((await focus.getByRole('link').boundingBox()).y < 600);
        assert.equal(await page.locator('main form').count(), 0);
        assert.equal(await page.locator('.dashboard-guide details[open]').count(), 0);
        for (const [name, id] of [['Websites', 'websites'], ['Domains', 'domains'], ['Email', 'email']]) {
            if (!await menu.evaluate(el => el.open)) await openPanelMenu(menu);
            const link = menu.getByRole('navigation', {name: 'Customer management'}).getByRole('link', {name, exact: true});
            if (id === 'websites') {
                assert.equal(await link.getAttribute('href'), '/websites');
                // The directory's All services link still targets the native setup answer.
                await page.goto(origin + '/dashboard#websites');
            } else {
                await link.press('Enter');
                await page.waitForURL(origin + '/dashboard#' + id);
            }
            const answer = page.locator('summary#' + id);
            await page.locator('summary#' + id + ':focus').waitFor({timeout: 3000});
            assert.ok((await answer.boundingBox()).height >= 44);
            await page.keyboard.press('Enter');
            assert.equal(await answer.evaluate(el => el.parentElement.open), true);
            await page.keyboard.press('Space');
            assert.equal(await answer.evaluate(el => el.parentElement.open), false);
        }
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        for (const summary of await page.locator('.dashboard-guide summary').all()) await summary.press('Enter');
        await widthCheck(page);
    });
}

for (const [width, javascript] of [[320, false], [390, true], [1200, false], [1440, true]]) {
    test(`owner can follow a matching alias to its website and return with filters at ${width}px`, async t => {
        const {page} = await environment(t, {
            surface: 'dashboard', width, javascript, websiteFixture: true, invoiceFixture: true, invoiceFilterJourney: true,
        });
        const search = page.getByRole('search', {name: 'Find a service'});
        assert.ok((await search.boundingBox()).y < 810, 'Search is close to the first action');
        await page.goto(origin + '/dashboard?invoice_search=Workshop&website_status=active');
        const field = search.getByRole('searchbox');
        await field.fill('STUDIO.example');
        await field.press('Enter');
        await page.waitForURL(url => url.searchParams.get('service_search') === 'STUDIO.example' && url.hash === '#services');
        await page.locator('#services:focus').waitFor({timeout: 3000});
        assert.equal(await page.locator('#dashboard-service-13').count(), 0);
        const destination = page.getByRole('link', {name: /studio\.example\.test.*domain tools/});
        assert.equal(await destination.getAttribute('href'), '#service-domains-10');
        await destination.press('Enter');
        await page.locator('#service-domains-10:focus').waitFor({timeout: 3000});
        const record = page.locator('article:has(#service-domains-10)');
        assert.equal(await record.getByRole('link', {name: 'Manage connected domains'}).getAttribute('href'), '/services/10#domains');
        await record.getByRole('link', {name: /Back to website/}).press('Enter');
        await page.locator('#dashboard-service-10:focus').waitFor({timeout: 3000});
        assert.equal(await field.inputValue(), 'STUDIO.example');
        const query = new URL(page.url()).searchParams;
        assert.equal(query.get('invoice_search'), 'Workshop');
        assert.equal(query.get('website_status'), 'active');
        await field.fill('archive.example');
        await field.press('Enter');
        const reset = page.getByRole('link', {name: 'Clear search and show all websites'});
        await reset.waitFor({timeout: 4000});
        assert.equal(await reset.getAttribute('href'), '/dashboard?invoice_search=Workshop#websites');
        await reset.press('Enter');
        await page.waitForURL(origin + '/dashboard?invoice_search=Workshop#websites');
        await page.locator('#dashboard-service-13').waitFor({timeout: 3000});
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        await widthCheck(page);
        const filter = page.getByRole('form', {name: 'Filter invoices', exact: true});
        await filter.getByText('Filter by due date', {exact: true}).press('Enter');
        await widthCheck(page);
        for (const element of await filter.locator('input:visible,select,button').all()) {
            const box = await element.boundingBox();
            assert.ok(box.x >= -1 && box.x + box.width <= width + 1, 'Each invoice filter fits at 200% text');
        }
    });
}

// The navigation must fit wide system fonts, including when scripts are blocked.
for (const [mode, javascript] of [['customer', false], ['owner', true]]) {
    test(`Panel brand and keyboard menu fit wide text on a narrow screen for ${mode}`, async t => {
        const {page, menu, navigation} = await environment(t, {mode, width: 320, javascript});
        const brand = navigation.locator('.site-brand');
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        await brand.evaluate(el => el.style.fontFamily = '"DejaVu Sans", sans-serif');
        const name = brand.locator('span:last-child');
        assert.equal(await name.innerText(), 'SiteCritter');
        const summary = menu.locator('summary');
        for (const width of [320, 568, 320]) {
            await page.setViewportSize({width, height: 790});
            const bounds = await name.boundingBox();
            assert.ok(bounds.width > 0 && bounds.x >= 0 && bounds.x + bounds.width <= width + 1);
            assert.ok(await name.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await navigation.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await brand.focus();
            await page.keyboard.press('Tab');
            assert.ok(await summary.evaluate(el => el === document.activeElement));
            await summary.press('Enter');
            assert.ok(await menu.evaluate(el => el.open));
            assert.ok(await navigation.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await summary.press('Space');
        }
    });
}
