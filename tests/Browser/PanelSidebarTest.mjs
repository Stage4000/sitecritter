import {test, before, after} from 'node:test';
import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL, fileURLToPath} from 'node:url';

const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS);
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const css=readFileSync(new URL('../../public/assets/app.css',import.meta.url));
const origin='https://sidebar.example.test';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{await browser?.close();});

async function environment(t,{mode='customer',width=390,javascript=true,path='/dashboard',...data}={}){
    const rendered=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./panel-sidebar-fixture.php',import.meta.url))],{encoding:'utf8',input:JSON.stringify({mode,path,...data})+'\n'});
    assert.equal(rendered.status,0,rendered.stderr);
    const html=JSON.parse(rendered.stdout.trim()).html;
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript});
    t.after(()=>context.close());
    await context.route('**/*',route=>{
        const url=new URL(route.request().url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No external traffic');
        if(url.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:css});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        assert.equal(route.request().method(),'GET','No form submissions');
        assert.equal(url.pathname,path);
        return route.fulfill({contentType:'text/html',body:html});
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

for(const mode of Object.keys(links))for(const width of [390,1440]){
    test(`${mode} keeps its permitted navigation and session action at ${width}px`,async t=>{
        const {page,menu,navigation}=await environment(t,{mode,width});
        const desktop=width>=1024;
        assert.equal(await menu.evaluate(el=>el.open),desktop);
        const summary=menu.locator('summary');
        assert.equal(await summary.isVisible(),!desktop);
        assert.equal(await page.getByLabel('Appearance',{exact:true}).isVisible(),true);
        if(!desktop){
            assert.equal(await menu.locator('.navbar-nav a').first().isVisible(),false);
            await summary.focus();assert.equal(await summary.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
            await summary.press('Enter');assert.equal(await menu.evaluate(el=>el.open),true);
        }
        assert.deepEqual(await menu.locator('.navbar-nav a').evaluateAll(nodes=>nodes.map(el=>el.getAttribute('href'))),links[mode]);
        assert.equal(await menu.locator('nav[aria-label="Customer management"]').count(),['customer','preview'].includes(mode)?1:0);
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
            await page.keyboard.press('Tab');assert.equal(await page.getByLabel('Appearance',{exact:true}).evaluate(el=>el===document.activeElement),true);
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
        const {page,navigation}=await environment(t,{mode,width,name:'Long synthetic account '.repeat(6),brand:'A long synthetic platform name'});
        await page.locator('html').evaluate(el=>el.style.fontSize='200%');await page.emulateMedia({forcedColors:'active'});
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

for(const [mode,path,label]of [['owner','/admin/products/42','Products'],['staff','/admin/customers/12','Customers'],['customer','/account','Account']]){
    test(`${mode} marks the current navigation destination`,async t=>{
        const {page,menu}=await environment(t,{mode,path,width:1440});
        assert.equal(await menu.locator('[aria-current="page"]').count(),1);
        assert.equal(await menu.getByRole('link',{name:label,exact:true}).getAttribute('aria-current'),'page');
        await page.getByRole('link',{name:'Skip to main content',exact:true}).focus();await page.keyboard.press('Enter');
        assert.equal(await page.getByRole('main').evaluate(el=>el===document.activeElement),true);
    });
}
