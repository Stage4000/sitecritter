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
const origin = 'https://article-copy.test';
const root = fileURLToPath(new URL('../../public', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const editorPath='/services/10/articles/1';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, { width=390, theme='light', empty=false, javascript=false }={}) {
    const args=[fileURLToPath(new URL('./article-copy-fixture.php',import.meta.url))];
    if(empty) args.push('--empty');
    const child=spawn(process.env.PHP_BINARY||'php',args);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    const done=once(child,'exit');let stderr='';child.stderr.on('data',data=>stderr+=data);
    const initial=JSON.parse((await lines.next()).value);assert.equal(initial.ready,true);
    let pending=Promise.resolve();
    const fixture=input=>{
        const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const row=await lines.next();assert.equal(row.done,false,stderr);return JSON.parse(row.value);});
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
        if(request.method()==='GET')assert.deepEqual(result.state,latest,'Copy preview GETs do not mutate saved state');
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

for(const [width,javascript,theme] of [[390,false,'light'],[1440,true,'dark']]) {
    test(`starting another article keeps source edits and saves a separate private draft at ${width}px`,async t=>{
        const {page,posts,state,initial}=await environment(t,{width,javascript,theme});
        await page.goto(origin+editorPath);
        await page.getByLabel('Article title',{exact:true}).fill('Keep my unsaved original title');
        const popup=page.waitForEvent('popup');
        await page.getByRole('link',{name:'Start another article from saved text (new tab)',exact:true}).click();
        const copy=await popup;await copy.waitForLoadState();
        assert.equal(await copy.evaluate(()=>window.opener),null);
        assert.equal(await copy.getByLabel('Article title',{exact:true}).inputValue(),'Copy of Reusable guide');
        assert.equal(await copy.getByLabel('Your article',{exact:true}).inputValue(),'Reusable saved body');
        assert.equal(await copy.locator('[name=revision]').inputValue(),'0');
        assert.equal(await copy.locator('[data-article-draft]').getAttribute('data-unsaved'),'true');
        assert.equal(posts.length,0);assert.deepEqual(state(),initial.state);
        await copy.getByText('Web address and search appearance',{exact:true}).click();
        assert.equal(await copy.getByLabel('Article web address',{exact:true}).inputValue(),'');
        await copy.getByLabel('Article web address',{exact:true}).fill('new-independent-guide');
        await copy.getByLabel('Article title',{exact:true}).fill('My separate guide');
        await copy.getByRole('button',{name:'Save draft',exact:true}).click();
        await copy.waitForURL(url=>url.pathname==='/services/10/articles/2');
        await copy.getByRole('heading',{name:'Edit article draft',exact:true}).waitFor();
        assert.equal(posts.length,1);assert.equal(state().articles.length,2);
        assert.deepEqual(state().articles.find(a=>a.id===1),initial.state.articles[0]);
        assert.deepEqual(state().revisions.filter(r=>r.article_id===1),initial.state.revisions);
        assert.deepEqual(state().plans,initial.state.plans);
        const saved=JSON.parse(state().revisions.find(r=>r.article_id===2).content_json);
        assert.equal(saved.body,'Reusable saved body');assert.equal(saved.category,'Workshop');assert.equal(saved.asset_id,1);
        assert.equal(await page.getByLabel('Article title',{exact:true}).inputValue(),'Keep my unsaved original title');
        assert.equal(await copy.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    });
}

test('an older saved version starts a private copy after the source receives newer edits',async t=>{
    const {page,control,state,posts}=await environment(t);await control('peer');
    const before=state();
    await page.goto(origin+'/services/10/articles/1/versions/1');
    const popup=page.waitForEvent('popup');
    await page.getByRole('link',{name:'Start another article from this saved version (new tab)',exact:true}).click();
    const copy=await popup;await copy.waitForLoadState();
    assert.equal(await copy.getByLabel('Your article',{exact:true}).inputValue(),'Saved article body');
    assert.equal(await copy.getByLabel('Article title',{exact:true}).inputValue(),'Copy of Saved article');
    await copy.getByText('Unsaved copy of saved version 1:',{exact:false}).waitFor();
    assert.deepEqual(state(),before);assert.equal(posts.length,0);
});

test('missing source photos are disclosed and the copied form remains editable with enlarged phone text',async t=>{
    const {page,control,state,posts}=await environment(t,{theme:'dark',javascript:true});await control('missing-photo');
    const before=state();
    await page.goto(origin+'/services/10/articles/new?from_article=1&from_version=2');
    await page.getByText('The saved photo is no longer available.',{exact:false}).waitFor();
    await page.addStyleTag({content:'html{font-size:200%}'});
    await page.getByText('Photo and article details',{exact:true}).click();
    assert.equal(await page.getByLabel('Photo from this website',{exact:true}).inputValue(),'');
    assert.equal(await page.getByLabel('Describe the photo for someone who cannot see it',{exact:true}).inputValue(),'');
    const save=page.getByRole('button',{name:'Save draft',exact:true});await save.focus();await page.keyboard.press('Tab');await page.keyboard.press('Shift+Tab');
    assert.equal(await save.evaluate(el=>el===document.activeElement),true);
    assert.ok((await save.boundingBox()).height>=44);assert.notEqual(await save.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(state(),before);assert.equal(posts.length,0);
});


test('copy link follows an acknowledged save but excludes newer unsaved typing',async t=>{
    const {page,posts,state}=await environment(t,{javascript:true});
    await page.goto(origin+editorPath);
    const link=page.locator('[data-article-copy-link]');
    assert.equal(await link.getAttribute('href'),'/services/10/articles/new?from_article=1&from_version=2');
    const body=page.getByLabel('Your article',{exact:true});
    await body.fill('Confirmed newest saved body');
    await page.getByRole('button',{name:'Save draft',exact:true}).click();
    await page.waitForFunction(()=>document.querySelector('form[data-article-draft]').getAttribute('aria-busy')==='false'
        && document.querySelector('[name=revision]').value==='3');
    assert.equal(await link.getAttribute('href'),'/services/10/articles/new?from_article=1&from_version=3');
    assert.equal(posts.length,1);
    await body.fill('Later unsaved typing must stay here');
    assert.equal(await link.getAttribute('href'),'/services/10/articles/new?from_article=1&from_version=3');
    const popup=page.waitForEvent('popup');
    await link.click();
    const copy=await popup;await copy.waitForLoadState();
    assert.equal(await copy.getByLabel('Your article',{exact:true}).inputValue(),'Confirmed newest saved body');
    assert.equal(await body.inputValue(),'Later unsaved typing must stay here');
    assert.equal(posts.length,1);
    assert.equal(state().articles.length,1);
});
