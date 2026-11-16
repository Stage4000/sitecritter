import {test, before, after} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync, mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {tmpdir} from 'node:os';
import {pathToFileURL} from 'node:url';

const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture=new URL('../Fixtures/ContextGuide/',import.meta.url);
const html=readFileSync(new URL('demo.html',fixture),'utf8');
const moduleSource=readFileSync(new URL('guide.mjs',fixture),'utf8');
const screenshots=process.env.CONTEXT_GUIDE_SCREENSHOTS || resolve(tmpdir(),'sitecritter-context-guide');
let browser;
before(async()=>{
    mkdirSync(screenshots,{recursive:true});
    browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN || '/usr/bin/chromium',headless:true});
});
after(async()=>{await browser?.close();});

async function open(t,options={}) {
    const {denyStorage=false,...contextOptions}=options;
    const context=await browser.newContext(contextOptions);
    t.after(()=>context.close());
    const requests=[], errors=[];
    if(denyStorage) await context.addInitScript(()=>{
        Object.defineProperty(window,'localStorage',{get(){throw new DOMException('Denied','SecurityError');}});
    });
    await context.route('**/*',route=>{
        const {origin,pathname}=new URL(route.request().url());
        requests.push({origin,pathname,method:route.request().method()});
        if(origin!=='http://context-guide.test') return route.abort();
        if(pathname==='/') return route.fulfill({contentType:'text/html',body:html});
        if(pathname==='/guide.mjs') return route.fulfill({contentType:'text/javascript',body:moduleSource});
        return route.abort();
    });
    const page=await context.newPage();page.setDefaultTimeout(5000);
    page.on('pageerror',error=>errors.push(error.message));
    await page.goto('http://context-guide.test/');
    if(contextOptions.javaScriptEnabled!==false) await page.getByRole('button',{name:'Hide this tip'}).waitFor();
    return {page,context,requests,errors};
}

for(const width of [320,1440]) for(const colorScheme of ['light','dark']) {
    test(`guide keyboard practice workflow ${width}px ${colorScheme}`,async t=>{
        const {page,requests,errors}=await open(t,{viewport:{width,height:900},colorScheme,reducedMotion:'reduce'});
        const panel=page.getByRole('complementary',{name:'Start with a clear title'});
        assert.equal(await page.getByLabel('Page title',{exact:true}).count(),1);
        assert.equal(await page.locator('#title').getAttribute('aria-describedby'),'instruction');
        assert.equal(await page.getByRole('status').count(),1);
        await page.keyboard.press('Tab');
        assert.equal(await page.getByRole('link',{name:'Go to the next step'}).evaluate(e=>e===document.activeElement),true);
        assert.notEqual(await page.getByRole('link').evaluate(e=>getComputedStyle(e).outlineStyle),'none');
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('#title').evaluate(e=>e===document.activeElement),true);
        await page.keyboard.press('Tab');await page.keyboard.press('Enter');
        assert.match(await page.locator('#status').innerText(),/Enter a title/);
        await page.keyboard.type('About our garden');
        await page.keyboard.press('Tab');await page.keyboard.press('Enter');
        assert.equal(await page.locator('#preview').innerText(),'About our garden');
        assert.match(await page.getByRole('status').innerText(),/Nothing has been saved or published/);
        await page.locator('#title').fill('Updated title');assert.match(await page.getByRole('status').innerText(),/Review it again/);
        await page.screenshot({path:resolve(screenshots,`guide-${width}-${colorScheme}.png`),fullPage:true});
        await page.getByRole('button',{name:'Hide this tip'}).focus();await page.keyboard.press('Enter');
        assert.equal(await panel.isVisible(),false);assert.equal(await page.locator('#instruction').isVisible(),true);
        assert.equal(await page.locator('#title').inputValue(),'Updated title');
        const restore=page.getByRole('button',{name:'Show this tip'});
        assert.equal(await restore.evaluate(e=>e===document.activeElement),true);
        await page.keyboard.press('Tab');assert.equal(await page.locator('#title').evaluate(e=>e===document.activeElement),true);
        await page.reload();assert.equal(await panel.isVisible(),false);
        await restore.focus();await page.keyboard.press('Enter');
        assert.equal(await panel.isVisible(),true);
        assert.equal(await page.getByRole('button',{name:'Hide this tip'}).evaluate(e=>e===document.activeElement),true);
        await page.keyboard.press('Tab');assert.equal(await page.locator('#title').evaluate(e=>e===document.activeElement),true);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        assert.equal(await panel.evaluate(e=>getComputedStyle(e).position),'static');
        assert.equal(await panel.evaluate(e=>getComputedStyle(e).animationName),'none');
        const boxes=await page.evaluate(()=>['aside','#title','#review'].map(s=>{const b=document.querySelector(s).getBoundingClientRect();return {top:b.top,bottom:b.bottom,height:b.height};}));
        assert.ok(boxes[0].bottom<=boxes[1].top);assert.ok(boxes[1].height>=44);assert.ok(boxes[2].height>=44);
        assert.equal(await page.locator('img,svg,iframe,[role=dialog]').count(),0);
        assert.deepEqual(errors,[]);assert.ok(requests.every(r=>r.origin==='http://context-guide.test'&&r.method==='GET'));
    });
}

test('denied storage leaves current-page dismissal, restoration and editor usable',async t=>{
    const {page,errors}=await open(t,{denyStorage:true});
    await page.getByRole('button',{name:'Hide this tip'}).click();assert.equal(await page.locator('aside').isVisible(),false);
    await page.getByRole('button',{name:'Show this tip'}).click();assert.equal(await page.locator('aside').isVisible(),true);
    await page.locator('#title').fill('Still editable');await page.getByRole('button',{name:'Review practice title'}).click();
    assert.equal(await page.locator('#preview').innerText(),'Still editable');assert.deepEqual(errors,[]);
});

test('untrusted guide and editor text stays literal; other context remains visible',async t=>{
    const {page,errors}=await open(t);
    const payload='<img src=x onerror="window.injected=true"><script>window.injected=true</script>';
    await page.getByRole('button',{name:'Hide this tip'}).click();
    await page.evaluate(async payload=>{
        const {mountGuide}=await import('/guide.mjs');
        const host=document.createElement('div');host.id='other-guide';document.body.append(host);
        mountGuide(host,{id:'other-context',title:payload,text:payload,target:'title',preferences:localStorage});
    },payload);
    assert.equal(await page.locator('#other-guide aside').isVisible(),true);
    assert.equal(await page.locator('#other-guide h2').textContent(),payload);
    assert.equal(await page.locator('#other-guide p').textContent(),payload);
    await page.locator('#title').fill(payload);await page.getByRole('button',{name:'Review practice title'}).click();
    assert.equal(await page.locator('#preview').textContent(),payload);
    assert.equal(await page.locator('img').count(),0);assert.equal(await page.evaluate(()=>window.injected),undefined);assert.deepEqual(errors,[]);
});

test('essential instruction survives JavaScript being disabled',async t=>{
    const {page}=await open(t,{javaScriptEnabled:false});
    assert.equal(await page.locator('#instruction').isVisible(),true);
    assert.equal(await page.getByLabel('Page title',{exact:true}).isVisible(),true);
    assert.equal(await page.locator('noscript').isVisible(),true);
});
