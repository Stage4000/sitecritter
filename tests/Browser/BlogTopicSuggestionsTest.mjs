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
const origin = 'https://article-topic-suggestions.test';
const root = fileURLToPath(new URL('../../public', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const editorPath='/services/10/articles/1';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, { width=390, theme='light', empty=false, javascript=false }={}) {
    const args=[fileURLToPath(new URL('./article-topic-suggestions-fixture.php',import.meta.url))];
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
    test(`article topic suggestions preserve exact labels and custom native saving at ${width}px`,async t=>{
        const {page,posts,state,initial}=await environment(t,{width,javascript,theme});
        await page.goto(origin+editorPath);
        await page.getByText('Photo and article details',{exact:true}).click();
        const topic=page.getByLabel('Topic (optional)',{exact:true});
        assert.equal(await topic.getAttribute('list'),'article-saved-topics');
        assert.deepEqual(await page.locator('#article-saved-topics option').evaluateAll(options=>options.map(o=>o.value)),['Café & Coast','Garden','Workshop','garden']);
        assert.deepEqual(state(),initial.state);assert.equal(posts.length,0);
        await topic.fill('Café & Coast');
        await page.getByRole('button',{name:'Save draft',exact:true}).click();
        await page.locator('[name=revision][value="2"]').waitFor({state:'attached'});
        assert.equal(JSON.parse(state().revisions.find(r=>r.article_id===1&&r.revision===2).content_json).category,'Café & Coast');
        if(!javascript)await page.getByText('Photo and article details',{exact:true}).click();
        await page.getByLabel('Topic (optional)',{exact:true}).fill('Fresh custom topic');
        await page.getByRole('button',{name:'Save draft',exact:true}).click();
        await page.locator('[name=revision][value="3"]').waitFor({state:'attached'});
        assert.equal(JSON.parse(state().revisions.find(r=>r.article_id===1&&r.revision===3).content_json).category,'Fresh custom topic');
        assert.deepEqual(state().plans,initial.state.plans);
        assert.equal(posts.length,2);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    });
}

