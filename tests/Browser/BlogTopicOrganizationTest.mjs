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
const origin = 'https://article-topics.test';
const root = fileURLToPath(new URL('../../public', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const topics = '/services/10/articles/topics';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, { width=390, theme='light', empty=false, javascript=false }={}) {
    const args=[fileURLToPath(new URL('./blog-topics-fixture.php',import.meta.url))];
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
        if(url.pathname.startsWith('/assets/')){
            const file=resolve(root,'.'+url.pathname);assert.ok(file.startsWith(root+'/assets/')&&existsSync(file),file);
            return route.fulfill({contentType:file.endsWith('.css')?'text/css':file.endsWith('.js')?'text/javascript':'image/svg+xml',body:readFileSync(file)});
        }
        if(url.pathname==='/login')return route.fulfill({contentType:'text/html',body:'<h1>Sign in</h1>'});
        if(request.method()==='POST')posts.push({url:url.pathname,body:request.postData()});
        const result=await fixture({method:request.method(),url:url.pathname+url.search,body:request.postData()||'',accept:request.headers().accept||''});
        responses.push({method:request.method(),url:url.pathname+url.search,status:result.response.status,location:result.response.headers.Location});
        if(request.method()==='GET')assert.deepEqual(result.state,latest,'Topic directory and preview GETs do not mutate saved state');
        latest=result.state;assert.equal(latest.published_sha256,initial.state.published_sha256,'Public bytes stay unchanged');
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

async function reviewTopics(page, labels, target='Café & Garden') {
    for (const title of labels) await page.getByRole('checkbox',{name:'Select '+title+' to organize',exact:true}).check();
    await page.getByLabel('Exact new topic',{exact:true}).fill(target);
    await page.getByRole('button',{name:'Review topic changes',exact:true}).click();
    await page.getByRole('heading',{name:/Review [0-9]+ topic changes/}).waitFor();
}
async function confirmTopics(page) {
    await page.getByRole('checkbox',{name:'Save these topic changes as new draft versions, cancel their active private time plans and hold pending release approvals for review.',exact:true}).check();
    await page.getByRole('button',{name:'Confirm topic changes',exact:true}).click();
}

for (const width of [390,1440]) for (const theme of ['light','dark']) {
    test(`native topic organization reviews and saves a coherent batch at ${width}px ${theme}`,async t=>{
        const {page,posts,state,initial}=await environment(t,{width,theme,javascript:theme==='dark'});
        await page.goto(origin+topics);
        await page.getByRole('heading',{name:'Organize article topics',exact:true}).waitFor();
        await reviewTopics(page,['Garden & Guide','Workshop how-to']);
        assert.equal(posts.length,1);assert.deepEqual(state(),initial.state);
        assert.match(await page.locator('.topic-review').textContent(),/No draft has changed yet/);
        assert.equal(await page.getByText('This private time plan will be cancelled.',{exact:true}).count(),2);
        assert.equal(await page.getByText('A pending release approval will need review.',{exact:true}).count(),1);
        await confirmTopics(page);
        await page.waitForURL(url=>url.pathname===topics&&url.searchParams.get('topic')==='Café & Garden');
        await page.getByText('2 saved drafts organized. 2 private time plans cancelled. 1 pending release approvals need review.',{exact:false}).waitFor();
        assert.equal(posts.length,2);
        const changed=state().website_articles.filter(a=>[initial.ids.garden,initial.ids.workshop].includes(a.id));
        assert.ok(changed.every(a=>a.revision===2));
        assert.ok(state().website_blog_publication_plans.every(p=>p.cancelled===1&&p.plan_version===2));
        assert.equal(state().website_blog_scheduled_releases[0].status,'needs_review');
        assert.equal(state().website_article_revisions.length,initial.state.website_article_revisions.length+2);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        const control=page.getByRole('button',{name:'Review topic changes',exact:true});
        await control.focus();assert.ok((await control.boundingBox()).height>=44);
        assert.notEqual(await control.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
    });
}

test('native topic directory pages exact labels and drafts independently with recoverable filters',async t=>{
    const {page,control,posts}=await environment(t);await control('busy');
    await page.goto(origin+topics);
    assert.equal(await page.locator('.topic-catalog li').count(),50);
    assert.equal(await page.locator('.topic-draft').count(),25);
    const first=await page.locator('.topic-catalog a span:first-child').allTextContents();
    await Promise.all([
        page.waitForURL(url => url.pathname === topics && url.searchParams.has('topic_after'), {waitUntil: 'domcontentloaded'}),
        page.getByRole('link',{name:'More saved topics',exact:true}).click(),
    ]);
    assert.equal(await page.locator('.topic-catalog li').count(),6);
    const next=await page.locator('.topic-catalog a span:first-child').allTextContents();
    assert.equal(next.some(label=>first.includes(label)),false);
    await Promise.all([
        page.waitForURL(url => url.pathname === topics && url.searchParams.has('topic_after') && url.searchParams.has('before'), {waitUntil: 'domcontentloaded'}),
        page.getByRole('link',{name:'Older saved drafts',exact:true}).click(),
    ]);
    assert.equal(await page.locator('.topic-draft').count(),25);
    assert.equal(await page.locator('.topic-catalog li').count(),6);
    await page.getByLabel('Open an exact topic',{exact:true}).fill('garden');
    await page.getByRole('button',{name:'Show exact topic',exact:true}).click();
    await page.getByRole('heading',{name:'Drafts for garden',exact:true}).waitFor();
    assert.deepEqual(await page.locator('.topic-draft h3').allTextContents(),['Lowercase garden']);
    await page.getByRole('link',{name:'Drafts without a topic (1)',exact:true}).click();
    await page.getByRole('heading',{name:'Drafts without a topic',exact:true}).waitFor();
    assert.deepEqual(await page.locator('.topic-draft h3').allTextContents(),['Unclassified notes']);
    assert.equal(posts.length,0);
});

test('removing the last use of a topic preserves the draft and lets the owner plan it again',async t=>{
    const {page,state,initial}=await environment(t);
    await page.goto(origin+topics+'?topic=garden');
    await page.getByRole('checkbox',{name:'Select Lowercase garden to organize',exact:true}).check();
    await page.getByRole('radio',{name:'Remove topics from the selected drafts',exact:true}).check();
    await page.getByRole('button',{name:'Review topic changes',exact:true}).click();
    await page.getByRole('heading',{name:'Review 1 topic changes',exact:true}).waitFor();
    await confirmTopics(page);
    await page.waitForURL(url=>url.searchParams.get('unclassified')==='1');
    assert.equal(state().website_articles.length,initial.state.website_articles.length);
    assert.ok((await page.locator('.topic-draft h3').allTextContents()).includes('Lowercase garden'));
    assert.equal(await page.locator('.topic-catalog a span:first-child').filter({hasText:/^garden$/}).count(),0);
    const popup=page.waitForEvent('popup');
    await page.locator('.topic-draft').filter({has:page.getByRole('heading',{name:'Lowercase garden',exact:true})}).getByRole('link',{name:'Open draft editor (new tab)',exact:true}).click();
    const editor=await popup;await editor.waitForLoadState();assert.equal(await editor.evaluate(()=>window.opener),null);
    assert.equal(await editor.getByLabel('Topic (optional)',{exact:true}).inputValue(),'');
    assert.ok(await editor.getByRole('link',{name:'Check a publication time (new tab)',exact:true}).isVisible());
});

for (const control of ['peer','fail-audit','foreign','revoked','signed-out']) {
    test(`native topic confirmation handles ${control} without partial saved versions`,async t=>{
        const {page,control:change,state,responses}=await environment(t);
        await page.goto(origin+topics);await reviewTopics(page,['Garden & Guide','Workshop how-to']);
        const result=await change(control),before=result.state;
        await confirmTopics(page);
        if(control==='signed-out') await page.getByRole('heading',{name:'Sign in',exact:true}).waitFor();
        else if(['foreign','revoked'].includes(control)) {
            await page.getByRole('heading',{name:'Articles unavailable',exact:true}).waitFor();
            assert.equal(responses.at(-1).status,404);
            assert.equal(await page.getByRole('heading',{name:'Garden & Guide',exact:true}).count(),0);
        } else {
            await page.getByRole('alert').waitFor();
            assert.equal(responses.at(-1).status,control==='peer'?409:503);
            if(control==='fail-audit') {
                assert.equal(await page.getByRole('button',{name:'Review topic changes',exact:true}).isDisabled(),true);
                assert.equal((await page.locator('body').textContent()).includes('PRIVATE-TOPIC-ERROR'),false);
                const popup=page.waitForEvent('popup');await page.getByRole('link',{name:'Open current topics in a new tab',exact:true}).click();
                const fresh=await popup;await fresh.waitForLoadState();assert.equal(await fresh.evaluate(()=>window.opener),null);
                assert.equal(await fresh.getByRole('button',{name:'Review topic changes',exact:true}).isDisabled(),false);
            }
        }
        assert.deepEqual(state(),before);
    });
}

test('a beginner writes a first draft then assigns its first topic using native forms',async t=>{
    const {page,state}=await environment(t,{empty:true});
    await page.goto(origin+topics);
    await page.getByText('No named topics yet.',{exact:false}).waitFor();
    const popup=page.waitForEvent('popup');await page.getByRole('link',{name:'Write an article (new tab)',exact:true}).click();
    const editor=await popup;await editor.waitForLoadState();
    await editor.getByLabel('Article title',{exact:true}).fill('My first story');
    await editor.getByLabel('Your article',{exact:true}).fill('A saved private story.');
    await editor.getByRole('button',{name:'Save draft',exact:true}).click();
    await editor.getByRole('heading',{name:'Edit article draft',exact:true}).waitFor();
    await page.reload();await reviewTopics(page,['My first story'],'First stories');await confirmTopics(page);
    await page.waitForURL(url=>url.searchParams.get('topic')==='First stories');
    assert.equal(state().website_articles.length,1);assert.equal(state().website_article_revisions.length,2);
    assert.equal(state().website_blog_publication_plans.length,0);
});

test('native topic controls retain enlarged phone text and exact Unicode validation recovery',async t=>{
    const {page,posts,responses}=await environment(t,{theme:'dark',javascript:true});
    await page.goto(origin+topics);await page.addStyleTag({content:'html{font-size:200%}'});
    await page.getByRole('checkbox',{name:'Select Garden & Guide to organize',exact:true}).check();
    await page.getByLabel('Exact new topic',{exact:true}).fill('é'.repeat(41));
    await page.getByRole('button',{name:'Review topic changes',exact:true}).click();
    await page.getByRole('alert').waitFor();assert.equal(responses.at(-1).status,422);
    assert.equal(await page.getByLabel('Exact new topic',{exact:true}).inputValue(),'é'.repeat(41));
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.equal(posts.length,1);
    await page.getByLabel('Exact new topic',{exact:true}).fill('é'.repeat(40));
    await page.getByRole('button',{name:'Review topic changes',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Review 1 topic changes',exact:true}).waitFor();
    assert.equal(posts.length,2);
});


for (const theme of ['light','dark']) test('Native topic directory and review keep exact headings and consent readable at enlarged text '+theme,async t=>{
    const {page,posts,responses,state,initial}=await environment(t,{width:320,theme});
    await page.goto(origin+topics);
    await page.getByRole('heading',{name:'Organize article topics',exact:true}).waitFor();
    const problems=[];
    const inspect=async stage=>{
        for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[320,100],[390,100],[1440,100]]){
            await page.setViewportSize({width,height:950});
            await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
            const report=await page.locator('.article-topics-workspace').evaluate(workspace=>{
                const words=[],outside=[],walker=document.createTreeWalker(workspace,NodeFilter.SHOW_TEXT);let node;
                while(node=walker.nextNode()){
                    const parent=node.parentElement;
                    const card=parent?.closest('.topic-catalog, .topic-draft, .topic-destination, .topic-review');
                    if(!card||!parent.getClientRects().length||parent.closest('[hidden],script,style,option'))continue;
                    for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
                        const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
                        if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
                        const edge=card.getBoundingClientRect();
                        if(rects.some(r=>r.left<edge.left-1||r.right>edge.right+1))outside.push(m[0]);
                    }
                }
                for(const el of workspace.querySelectorAll('.topic-draft :is(button,input,a), .topic-destination :is(button,input,a), .topic-review :is(button,input,a)')){
                    if(!el.getClientRects().length||el.closest('[hidden]'))continue;
                    const r=el.getBoundingClientRect(),edge=el.closest('.topic-draft,.topic-destination,.topic-review').getBoundingClientRect();
                    if(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1)outside.push(el.textContent||el.getAttribute('name'));
                }
                const draft=workspace.querySelector('.topic-draft'),label=draft.querySelector('.topic-check');
                return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,
                    draftPadding:parseFloat(getComputedStyle(draft).paddingInlineStart),titleSize:parseFloat(getComputedStyle(draft.querySelector('h3')).fontSize),
                    labelSize:parseFloat(getComputedStyle(label).fontSize),labelDisplay:getComputedStyle(label).display,
                    columns:getComputedStyle(workspace.querySelector('.topic-drafts')).gridTemplateColumns.split(' ').length,
                    reviewPadding:workspace.querySelector('.topic-review-card')?parseFloat(getComputedStyle(workspace.querySelector('.topic-review-card')).paddingInlineStart):null,
                    asset:!!document.querySelector('link[href="/assets/article-topics.css?v=article-topics-2"]')?.sheet};
            });
            if(report.words.length||report.outside.length||report.overflow>1)problems.push({stage,width,scale,...report});
            assert.equal(report.titleSize,scale===200?40:20);
            assert.equal(report.labelSize,scale===200?32:16);
            if(scale===100){
                assert.equal(report.draftPadding,20);
                assert.equal(report.labelDisplay,'flex');
                assert.equal(report.columns,width>=768?2:1);
                if(stage==='review')assert.equal(report.reviewPadding,20);
            }
        }
    };
    await inspect('directory');
    assert.equal(posts.length,0);
    await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    for(const title of ['Garden & Guide','Workshop how-to']){
        const choice=page.getByRole('checkbox',{name:'Select '+title+' to organize',exact:true});
        await choice.press('Space');assert.equal(await choice.isChecked(),true);
        assert.ok(await choice.evaluate(el=>el===document.activeElement));
    }
    await page.getByLabel('Exact new topic',{exact:true}).fill('Café & Garden');
    await page.getByRole('button',{name:'Review topic changes',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Review 2 topic changes',exact:true}).waitFor();
    assert.equal(posts.length,1);assert.deepEqual(state(),initial.state);
    assert.deepEqual(await page.locator('.topic-review-card h3').allTextContents(),['Garden & Guide','Workshop how-to']);
    assert.equal(await page.getByText('This private time plan will be cancelled.',{exact:true}).count(),2);
    assert.equal(await page.getByText('A pending release approval will need review.',{exact:true}).count(),1);
    await inspect('review');
    await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    const consent=page.getByRole('checkbox',{name:'Save these topic changes as new draft versions, cancel their active private time plans and hold pending release approvals for review.',exact:true});
    assert.equal(await consent.isChecked(),false);
    await page.getByRole('button',{name:'Confirm topic changes',exact:true}).press('Enter');
    assert.equal(await consent.evaluate(el=>el===document.activeElement&&!el.validity.valid),true);
    assert.equal(posts.length,1);
    await page.getByRole('link',{name:'Keep the current topics',exact:true}).press('Enter');
    await page.waitForURL(origin+topics);
    assert.equal(await page.locator('.topic-review-card').count(),0);
    assert.deepEqual(state(),initial.state);assert.equal(posts.length,1);
    assert.equal(responses.filter(r=>r.method==='POST').length,1);
    assert.deepEqual(problems,[]);
    assert.equal(await page.locator('link[href="/assets/article-topics.css?v=article-topics-2"]').evaluate(el=>!!el.sheet),true);
});
