import {test, before, after} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync,mkdirSync} from 'node:fs';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {resolve} from 'node:path';
import {setTimeout as pause} from 'node:timers/promises';
import {registerDraftComparison} from './blog-draft-comparison-cases.mjs';

const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Use the local production Bootstrap stylesheet.');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const origin='https://blog-polish.example.test';
const list='/services/10/articles';
const fixture=fileURLToPath(new URL('./article-list-return-fixture.php', import.meta.url));
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>browser?.close());
registerDraftComparison(() => browser, bootstrap);

async function open(t,width,theme){
    const context=await browser.newContext({viewport:{width,height:1000},javaScriptEnabled:false,colorScheme:theme});
    t.after(()=>context.close());
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(request.method(),'GET','The polished Blog journey does not write or publish.');
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No real site or provider is contacted.');
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(['/assets/app.css','/assets/panel-product.css'].includes(url.pathname))return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        const result=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',[fixture,url.pathname+url.search],{encoding:'utf8'}));
        const head='<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css">';
        return route.fulfill({status:result.status,contentType:'text/html',body:'<!doctype html><html lang="en" data-bs-theme="'+theme+'"><head>'+head+'</head><body class="site-product-panel"><div class="site-panel-shell"><aside aria-hidden="true"></aside><main id="sitecritter-app-main">'+result.html+'</main></div></body></html>'});
    });
    const page=await context.newPage();page.setDefaultTimeout(5000);return page;
}
async function fits(page){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'The real Blog workspace fits the viewport.');}
async function capture(page,name){
    if(!process.env.BLOG_WORKSPACE_POLISH_SCREENSHOTS)return;
    mkdirSync(process.env.BLOG_WORKSPACE_POLISH_SCREENSHOTS,{recursive:true});
    await page.screenshot({path:resolve(process.env.BLOG_WORKSPACE_POLISH_SCREENSHOTS,name+'.png'),fullPage:true});
}


test('an exact article number finds an older private draft and preserves the return filter',async t=>{
    const page=await open(t,320,'dark');
    await page.goto(origin+list+'?topic=Tips%20%26%20Tools');
    assert.equal(await page.getByRole('heading',{name:'Tip 1',exact:true}).count(),0);
    const form=page.getByRole('search',{name:'Filter article drafts',exact:true});
    const search=form.getByRole('searchbox',{name:'Search saved titles or summaries',exact:true});
    assert.equal(await search.getAttribute('aria-describedby'),'article-reference-help');
    await search.fill('#1');
    await Promise.all([page.waitForURL(url=>url.searchParams.get('q')==='#1'),form.getByRole('button',{name:'Filter drafts',exact:true}).press('Enter')]);
    assert.equal(new URL(page.url()).searchParams.get('topic'),'Tips & Tools');
    assert.deepEqual(await page.locator('.message-card h3').allTextContents(),['Tip 1']);
    assert.equal(await page.getByText('Article #1',{exact:true}).count(),1);
    const preview=page.getByRole('link',{name:'Preview saved draft: Tip 1',exact:true});
    const url=new URL(await preview.getAttribute('href'),origin);
    assert.equal(url.pathname,list+'/1/preview');
    assert.equal(url.searchParams.get('q'),'#1');
    assert.equal(url.searchParams.get('topic'),'Tips & Tools');
    await fits(page);
    await page.goto(origin+list+'?topic=News&q=%231');
    assert.equal(await page.locator('.message-card').count(),0);
    assert.equal(await page.getByRole('heading',{name:'No drafts match your filters',exact:true}).count(),1);
});

for(const [width,theme] of [[390,'light'],[1440,'dark']]){
    test(`one native Blog toolbar combines saved titles and custom topics at ${width}px`,async t=>{
        const page=await open(t,width,theme);
        await page.goto(origin+list+'?topic=Tips%20%26%20Tools&q=Tip&before=3');
        await capture(page,'article-list-'+width);
        const form=page.getByRole('search',{name:'Filter article drafts',exact:true});
        assert.equal(await page.locator('form[method="get"]').count(),1);
        assert.equal(await form.getByRole('searchbox',{name:'Search saved titles or summaries',exact:true}).inputValue(),'Tip');
        const topic=form.getByLabel('Topic',{exact:true});
        assert.equal(await topic.inputValue(),'Tips & Tools');
        const currentTab=new URL(await page.getByRole('navigation',{name:'Article workspace',exact:true}).getByRole('link',{name:'Saved drafts',exact:true}).getAttribute('href'),origin);
        assert.equal(currentTab.searchParams.get('before'),'3');assert.equal(currentTab.searchParams.get('q'),'Tip');
        assert.equal(await topic.getAttribute('list'),'article-filter-topics');
        assert.deepEqual(await page.locator('#article-filter-topics option').evaluateAll(options=>options.map(option=>option.value)),['News','Tips & Tools']);
        assert.equal(await form.locator('[name="before"]').count(),0,'Applying different filters starts on the newest matching page.');
        const submit = form.getByRole('button', {name: 'Filter drafts', exact: true});
        async function filterDrafts(matches) {
            await submit.focus();
            await submit.and(page.locator(':focus')).waitFor({state: 'visible'});
            await Promise.all([
                page.waitForURL(matches, {waitUntil: 'load'}),
                page.keyboard.press('Enter'),
            ]);
            // The browser can still move focus after load. Finish native fragment
            // navigation before editing a field in the new document.
            await page.locator('#draft-results:focus').waitFor({state: 'attached'});
        }
        await form.getByRole('searchbox').fill('Tip 2');
        await filterDrafts(url => url.searchParams.get('q') === 'Tip 2'
            && !url.searchParams.has('before') && url.hash === '#draft-results');
        assert.equal(new URL(page.url()).searchParams.get('topic'),'Tips & Tools');
        assert.equal(await page.locator('article.message-card').count(),9);
        await topic.fill('Unlisted <topic>');
        await filterDrafts(url => url.searchParams.get('topic') === 'Unlisted <topic>'
            && url.hash === '#draft-results');
        await page.getByRole('heading',{name:'No drafts match your filters',exact:true}).waitFor();
        assert.equal(await topic.inputValue(),'Unlisted <topic>');
        assert.equal(await page.locator('topic').count(),0,'Free-entry topic text stays escaped.');
        const clear=form.getByRole('link',{name:'Clear filters',exact:true});
        assert.equal(await clear.getAttribute('href'),list);
        // Native fragment focus can arrive after the filtered document's content.
        // Wait for that focus before the keyboard takes over the Clear link.
        await page.waitForLoadState('load');
        await page.locator('#draft-results:focus').waitFor({state:'attached'});
        await clear.waitFor({state:'visible'});
        await clear.focus();
        assert.equal(await clear.evaluate(link=>link===document.activeElement),true);
        await Promise.all([
            page.waitForURL(origin+list, {waitUntil:'domcontentloaded'}),
            page.keyboard.press('Enter'),
        ]);
        const filterSummary=page.locator('summary').getByText('Filter articles',{exact:true});
        assert.equal(await filterSummary.count(),1,'Only one named disclosure controls the article filters.');
        assert.equal(await filterSummary.locator('..').evaluate(el=>el.open),false);
        await filterSummary.press('Enter');
        assert.equal(await topic.inputValue(),'');
        assert.equal(await form.getByRole('searchbox').inputValue(),'');
        await fits(page);
    });

    test(`saved Blog preview keeps return context and deliberate secondary tools at ${width}px`,async t=>{
        const page=await open(t,width,theme);
        await page.goto(origin+list+'?topic=Tips%20%26%20Tools&q=Tip&before=3');
        await page.getByRole('link',{name:'Preview saved draft: Tip 2',exact:true}).press('Enter');
        await page.getByRole('heading',{name:'Preview saved draft',exact:true}).waitFor();
        await capture(page,'article-preview-'+width);
        const back=page.getByRole('link',{name:'Back to saved drafts',exact:true});
        const target=new URL(await back.getAttribute('href'),origin);
        assert.equal(target.searchParams.get('q'),'Tip');assert.equal(target.searchParams.get('topic'),'Tips & Tools');
        assert.equal(target.searchParams.get('before'),'3');assert.equal(target.hash,'#article-draft-2');
        assert.equal(await page.getByRole('link',{name:'Back to draft',exact:true}).isVisible(),true);
        assert.equal(await page.locator('.site-module-header .btn-primary').count(),1,'Preview offers one primary next action.');
        await page.getByText('This preview does not publish your article.',{exact:false}).waitFor();
        for(const label of ['Plan and review publication','Export, reuse and saved versions','Blog appearance']){
            const summary=page.locator('summary').filter({hasText:label});
            assert.equal(await summary.locator('..').evaluate(el=>el.open),false);
            assert.ok((await summary.boundingBox()).height>=44);
            await summary.focus();assert.notEqual(await summary.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
            await summary.press('Enter');assert.equal(await summary.locator('..').evaluate(el=>el.open),true);
        }
        assert.equal(await page.getByRole('link',{name:'Recorded release approvals',exact:true}).getAttribute('href'),list+'?view=approvals');
        assert.equal(await page.getByRole('link',{name:'Download latest saved text',exact:true}).getAttribute('href'),list+'/2/download');
        const copy=page.getByRole('link',{name:'Start another article from this saved draft (new tab)',exact:true});
        assert.equal(await copy.getAttribute('href'),list+'/new?from_article=2&from_version=1');assert.equal(await copy.getAttribute('target'),'_blank');
        assert.equal(await page.getByRole('link',{name:'Review saved versions',exact:true}).getAttribute('href'),list+'/2?versions=latest#article-saved-versions');
        assert.equal(await page.getByRole('link',{name:'Preview article list',exact:true}).isVisible(),true);
        await fits(page);
        await Promise.all([
            page.waitForURL(url=>url.hash==='#article-draft-2', {waitUntil:'domcontentloaded'}),
            back.press('Enter'),
        ]);
        // Check DOM focus from the test runner: this page disables JavaScript, so
        // an in-page polling loop can stall even after Chromium moves focus.
        const expires=performance.now()+5000;
        let active;
        do {
            active=await page.evaluate(()=>({id:document.activeElement?.id,tag:document.activeElement?.tagName}));
            if(active.id==='article-draft-2'||performance.now()>=expires)break;
            await pause(30);
        } while(true);
        assert.equal(active.id,'article-draft-2','Native fragment focus: '+JSON.stringify(active));
        assert.equal(await page.locator('#article-draft-2').evaluate(el=>el===document.activeElement),true);
        await page.keyboard.press('Tab');
        assert.equal(await page.evaluate(()=>document.activeElement?.getAttribute('aria-label')),'Edit draft: Tip 2');
        assert.equal(await page.locator('article.message-card').count(),2);await fits(page);
    });
}

for(const width of [390,768,1024,1440])test(`unfiltered Blog prioritizes articles and the responsive website menu at ${width}px`,async t=>{
    const page=await open(t,width,'light');await page.goto(origin+list);
    const filterSummary=page.locator('summary').getByText('Filter articles',{exact:true});
    assert.equal(await filterSummary.count(),1,'Only one named disclosure controls the article filters.');
    assert.equal(await filterSummary.locator('..').evaluate(el=>el.open),false);
    assert.equal(await page.getByRole('search',{name:'Filter article drafts',exact:true}).count(),0,'Unfiltered reading starts with a named native filter disclosure.');
    const first=await page.locator('article.message-card').first().boundingBox();assert.ok(first.y<1000,'A first article is visible before scrolling the task frame.');
    const navigation=page.getByRole('navigation',{name:'Website navigation',exact:true});
    const wide=navigation.locator('.site-navigation-wide');
    if(width<768){assert.equal(await wide.isVisible(),false);assert.equal(await navigation.locator('.site-navigation-compact').isVisible(),true);}
    else if(width<1280){
        const grid=await wide.evaluate(el=>({display:getComputedStyle(el).display,columns:getComputedStyle(el).gridTemplateColumns.split(/\s+/).length}));
        assert.deepEqual(grid,{display:'grid',columns:4},'Tablet navigation stays grouped in four columns instead of a long in-flow link stack.');
    }else{
        assert.equal(await wide.evaluate(el=>getComputedStyle(el).display),'flex');
        const rail=await navigation.boundingBox();assert.ok(first.x>=rail.x+rail.width,'The desktop website rail remains beside the article task.');
    }
    await filterSummary.press('Enter');
    assert.equal(await page.getByRole('search',{name:'Filter article drafts',exact:true}).isVisible(),true);
    const sourceSummary=page.locator('summary').getByText('Import draft',{exact:true});
    assert.equal(await sourceSummary.locator('..').evaluate(el=>el.open),false,'Opening the filter does not open the separate article recovery tool.');
    await fits(page);
});

test('Blog draft navigation preserves scope and offers a direct return to website tools at 320px', async t=>{
    const page=await open(t,320,'dark');
    await page.goto(origin+list+'?q=Tip&topic=Tips%20%26%20Tools');
    const dashboard=page.getByRole('link',{name:'Back to website tools',exact:true});
    assert.equal(await dashboard.getAttribute('href'),'/services/10#site-content-hub-heading');
    assert.ok((await dashboard.boundingBox()).height>=44);
    await dashboard.focus();
    assert.equal(await dashboard.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
    const shortcuts=page.getByRole('navigation',{name:'Draft list shortcuts',exact:true});
    const older=shortcuts.getByRole('link',{name:'Browse older drafts',exact:true});
    assert.ok((await older.boundingBox()).y<(await page.locator('article.message-card').first().boundingBox()).y);
    await older.press('Enter');
    await page.waitForURL(url=>url.searchParams.has('before'));
    assert.equal(new URL(page.url()).searchParams.get('topic'),'Tips & Tools');
    assert.equal(new URL(page.url()).searchParams.get('q'),'Tip');
    await shortcuts.getByRole('link',{name:'Back to newest drafts',exact:true}).press('Enter');
    await page.waitForURL(url=>!url.searchParams.has('before'));
    await page.goto(origin+list+'?q=not-a-saved-title&topic=Tips%20%26%20Tools');
    await page.getByRole('region',{name:'Article results'}).getByRole('link',{name:'Browse this topic without the search',exact:true}).press('Enter');
    await page.waitForURL(url=>!url.searchParams.has('q'));
    assert.equal(new URL(page.url()).searchParams.get('topic'),'Tips & Tools');
    assert.equal(await page.locator('article.message-card').count(),25);
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    await fits(page);
});

test('a phone owner recovers an empty older Blog cursor without losing topic or search',async t=>{
    const page=await open(t,320,'dark');
    await page.goto(origin+list+'?q=Tip&topic=Tips%20%26%20Tools&before=1');
    const empty=page.getByRole('region',{name:'Article results',exact:true});
    await empty.getByRole('heading',{name:'No older matching drafts',exact:true}).waitFor();
    const back=empty.getByRole('link',{name:'Back to newest drafts',exact:true});
    const target=new URL(await back.getAttribute('href'),origin);
    assert.equal(target.pathname,list);
    assert.deepEqual(Object.fromEntries(target.searchParams),{topic:'Tips & Tools',q:'Tip'});
    assert.equal(target.hash,'#draft-results');
    await back.focus();
    assert.equal(await back.evaluate(link=>document.activeElement===link),true);
    await Promise.all([page.waitForURL(target.href),page.keyboard.press('Enter')]);
    await page.getByRole('heading',{name:'Saved drafts for Tips & Tools',exact:true}).waitFor();
    assert.ok(await page.locator('article.message-card').count()>0);
    assert.equal(await page.locator('#draft-results').evaluate(el=>document.activeElement===el),true);
    await fits(page);
});
