import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin = 'https://blog-approvals.test';
const root = fileURLToPath(new URL('../../public', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const inbox='/services/10/articles?view=approvals';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, { width=390, theme='light', empty=false, javascript=false }={}) {
    const args=[fileURLToPath(new URL('./blog-approvals-fixture.php',import.meta.url))];
    if(empty) args.push('--empty');
    const child=spawn(process.env.PHP_BINARY||'php',args);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    const done=once(child,'exit');let stderr='';child.stderr.on('data',data=>stderr+=data);
    const initial=JSON.parse((await lines.next()).value);assert.equal(initial.ready,true);
    let pending=Promise.resolve();
    const fixture=input=>{
        const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const row=await lines.next();assert.equal(row.done,false,stderr);const result=JSON.parse(row.value);return result;});
        pending=next.catch(()=>{});return next;
    };
    const context=await browser.newContext({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled:javascript});
    const errors=[],posts=[],responses=[];let latest=initial.state;
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No provider or foreign network request');
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/uploads/'))return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/')){
            const file=resolve(root,'.'+url.pathname);assert.ok(file.startsWith(root+'/assets/')&&existsSync(file),file);
            return route.fulfill({contentType:file.endsWith('.css')?'text/css':file.endsWith('.js')?'text/javascript':'image/svg+xml',body:readFileSync(file)});
        }
        if(url.pathname==='/login')return route.fulfill({contentType:'text/html',body:'<h1>Sign in</h1>'});
        if(request.method()==='POST')posts.push({url:url.pathname,body:request.postData()});
        const result=await fixture({method:request.method(),url:url.pathname+url.search,body:request.postData()||'',accept:request.headers().accept||''});
        responses.push({method:request.method(),url:url.pathname+url.search,status:result.response.status,location:result.response.headers.Location});
        if(request.method()==='GET')assert.deepEqual(result.state,latest,'Approval mode GETs do not mutate saved state');
        latest=result.state;assert.equal(latest.public,initial.state.public,'Public bytes stay unchanged');
        // Match the existing Article fixture's deterministic redirect transport.
        // The real controller status/Location remain recorded and independently asserted in PHP.
        if(result.response.headers.Location)return route.fulfill({status:200,headers:{refresh:'0; url='+new URL(result.response.headers.Location,url).href},body:''});
        return route.fulfill({status:result.response.status,headers:result.response.headers,body:result.response.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(7000);page.on('pageerror',error=>errors.push(error.message));
    t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await done)[0],0,stderr);assert.equal(stderr,'');assert.deepEqual(errors,[]);});
    const control=async name=>{const result=await fixture({control:name});latest=result.state;return result;};
    return {page,context,control,posts,responses,initial,state:()=>latest};
}

for(const [width,javascript,theme] of [[390,false,'light'],[390,true,'dark'],[1440,true,'dark']]){
    test(`recorded approvals filter known review states without writes at ${width}px ${theme}`,async t=>{
        const {page,state,initial,posts}=await environment(t,{width,javascript,theme});
        await page.goto(origin+inbox);
        await page.getByRole('heading',{name:'Recorded release approvals',exact:true}).waitFor();
        await page.getByText('These are saved approval records, not proof of live publication.',{exact:true}).waitFor();
        assert.equal(await page.locator('article.message-card').count(),6);
        await page.getByRole('link',{name:'Time reached (1)',exact:true}).press('Enter');
        await page.waitForURL(url=>url.searchParams.get('state')==='due',{waitUntil:'commit'});
        await page.getByText('These records are still pending and their recorded time has been reached.',{exact:false}).waitFor();
        assert.deepEqual(await page.locator('article.message-card h2').allTextContents(),['Due approval']);
        await page.getByRole('link',{name:'Needs review (2)',exact:true}).click();
        await page.waitForURL(url=>url.searchParams.get('state')==='needs_review');
        await page.getByRole('heading',{name:'Held approval',exact:true}).waitFor();
        assert.equal(await page.locator('article.message-card').count(),2);
        await page.getByLabel('Recorded state',{exact:true}).selectOption('all');
        await page.getByLabel('Saved title contains',{exact:true}).fill('%_!');
        await page.getByLabel('Exact saved topic (optional)',{exact:true}).fill('Garden');
        await page.getByRole('button',{name:'Show approval records',exact:true}).click();
        await page.getByRole('heading',{name:'Garden %_! approval',exact:true}).waitFor();
        assert.equal(await page.locator('article.message-card').count(),1);
        assert.equal(await page.locator('form[action*="/articles"][method=post]').count(),0);
        await page.getByRole('link',{name:'Clear filters',exact:true}).click();
        await page.getByRole('heading',{name:'Due approval',exact:true}).waitFor();
        await page.getByText('The recorded time has been reached.',{exact:false}).waitFor();
        if(width===390&&javascript)await page.addStyleTag({content:'html{font-size:200%}'});
        const button=page.getByRole('button',{name:'Show approval records',exact:true});await button.focus();await page.keyboard.press('Tab');await page.keyboard.press('Shift+Tab');
        assert.equal(await button.evaluate(el=>el===document.activeElement),true);
        assert.ok((await button.boundingBox()).height>=44);assert.notEqual(await button.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        assert.equal(posts.length,0);assert.deepEqual(state(),initial.state);
    });
}

test('recorded approval paging stays bounded and resets the cursor when filtering',async t=>{
    const {page,control,state,posts}=await environment(t);await control('busy');const before=state();
    await page.goto(origin+inbox);
    assert.equal(await page.locator('article.message-card').count(),50);
    const first=await page.locator('article.message-card h2').allTextContents();
    await page.getByRole('link',{name:'More approval records',exact:true}).click();
    await page.waitForURL(url=>url.searchParams.has('after'));
    assert.equal(await page.locator('article.message-card').count(),11);
    assert.equal((await page.locator('article.message-card h2').allTextContents()).some(title=>first.includes(title)),false);
    await page.getByLabel('Recorded state',{exact:true}).selectOption('needs_review');
    await page.getByRole('button',{name:'Show approval records',exact:true}).click();
    await page.getByRole('heading',{name:'Held approval',exact:true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.has('after'),false);
    assert.equal(await page.locator('article.message-card').count(),2);
    assert.deepEqual(state(),before);assert.equal(posts.length,0);
});

test('an empty approvals inbox explains private plans and returns to saved drafts',async t=>{
    const {page,state,initial,posts}=await environment(t,{empty:true});await page.goto(origin+inbox);
    await page.getByText('A private time plan alone does not create a release approval.',{exact:false}).waitFor();
    await page.getByRole('link',{name:'Back to saved drafts',exact:true}).click();
    await page.getByRole('heading',{name:'Articles',exact:true}).waitFor();
    await page.getByRole('link',{name:'Preview saved draft: Saved article',exact:true}).click();
    const publicationTools=page.locator('summary').filter({hasText:'Plan and review publication'});
    await publicationTools.press('Enter');
    await page.getByRole('link',{name:'Recorded release approvals',exact:true}).click();
    await page.getByRole('heading',{name:'Recorded release approvals',exact:true}).waitFor();
    assert.deepEqual(state(),initial.state);assert.equal(posts.length,0);
});

for(const access of ['foreign','revoked','signed-out']){
    test(`approval inbox refuses ${access} access without showing previous private labels`,async t=>{
        const {page,control,state,posts}=await environment(t);await page.goto(origin+inbox);
        await control(access);const before=state();await page.reload();
        await page.getByRole('heading',{name:access==='signed-out'?'Sign in':'Articles unavailable',exact:true}).waitFor();
        assert.equal((await page.locator('body').textContent()).includes('Garden %_! approval'),false);
        assert.deepEqual(state(),before);assert.equal(posts.length,0);
    });
}

